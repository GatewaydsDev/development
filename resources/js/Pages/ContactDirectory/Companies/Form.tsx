import ContactMethodFields, { contactMethodsPayload, emailRows, phoneRow, withPrimary, type PhoneRecord, type EmailRecord } from '@/Components/ContactDirectory/ContactMethodFields';
import FormActionFab from '@/Components/FormActionFab';
import AddressAutocomplete from '@/Components/AddressAutocomplete';
import { formatAddress, houseNumberFirst } from '@/lib/addressFormatting';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import CreatableSelect from '@/Components/CreatableSelect';
import TextInput from '@/Components/TextInput';
import FormSection, { FormAddButton, FormRemoveButton } from '@/Components/ContactDirectory/FormSection';
import RichTextEditor from '@/Components/RichTextEditor';
import { notesToHtml } from '@/lib/notesHtml';
import NdaFields, { emptyNda, ndaDate, type NdaUserOption } from '@/Components/NdaFields';
import { OverrideSwitch } from '@/Pages/Admin/Users/Partials/UserPermissionOverrides';
import { Switch } from '@/Components/ui/switch';
import { Building2Icon, ChevronDownIcon, Eye, EyeOff, HandshakeIcon, KeyRoundIcon, MapPinIcon, NotebookPenIcon, UsersIcon } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PageProps } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent, useEffect, useState } from 'react';

export type AddressRecord = {
    id: number; name: string | null; address_type_id: number | null; type?: { id: number; name: string } | null; is_headquarters: boolean;
    address_line_1: string | null; address_line_2: string | null;
    city: string | null; state: string | null; postal_code: string | null; country: string | null;
};

type AddressRow = {
    id?: number; name: string; address_type_id: string; is_headquarters: boolean;
    address_line_1: string; address_line_2: string; city: string; state: string; postal_code: string; country: string;
};

const ADDRESS_FIELDS = [
    ['address_line_1', 'Address line 1', 'street-address'],
    ['address_line_2', 'Address line 2', 'address-line2'],
    ['city', 'City', 'address-level2'],
    ['state', 'State / province', 'address-level1'],
    ['postal_code', 'Postal code', 'postal-code'],
    ['country', 'Country', 'country-name'],
] as const;

const blankAddress = (isHeadquarters: boolean, typeId: string): AddressRow => ({
    name: '', address_type_id: typeId, is_headquarters: isHeadquarters,
    address_line_1: '', address_line_2: '', city: '', state: '', postal_code: '', country: '',
});

type Company = {
    id: number; uuid: string; name: string; website: string | null;
    addresses: AddressRecord[];
    notes: string | null; is_active: boolean; phone_numbers: PhoneRecord[]; email_addresses: EmailRecord[];
    is_client?: boolean; client_portal_enabled?: boolean; company_type?: string | null;
    is_nda?: boolean; nda_signed_at?: string | null; nda_expires_at?: string | null; nda_notes?: string | null;
    nda_users?: { id: number }[];
};

type ClientLevel = { id: number; name: string; description?: string | null; scope?: string; permissions?: Record<string, boolean>; mobile_permissions?: Record<string, boolean> };
type ClientPermission = { key: string; name: string; description: string };
type OverrideValue = boolean | null;
type PortalUserRow = {
    employee_uuid: string;
    uuid: string;
    name: string;
    email: string;
    level_id: string;
    password: string;
    password_confirmation: string;
    is_master: boolean;
    permission_overrides: Record<string, OverrideValue>;
    mobile_permission_overrides: Record<string, OverrideValue>;
};

const blankPortalUser = (levelId: string, password = ''): PortalUserRow => ({
    employee_uuid: '', uuid: '', name: '', email: '', level_id: levelId, password, password_confirmation: password, is_master: false, permission_overrides: {}, mobile_permission_overrides: {},
});

type SelectableEmployee = { uuid: string; name: string; email: string; user_uuid?: string | null; user_id?: number | null; user_email?: string | null };

export default function CompanyForm({ company, addressTypes, ndaUsers = [], clientLevels = [], portalUsers = [], companyEmployees = [], selectableEmployees = [], userDefaults = { password: null }, clientPermissions = [], canManageClientUsers = false, auth }: PageProps<{ company: Company | null; addressTypes: { id: number; name: string }[]; ndaUsers?: NdaUserOption[]; clientLevels?: ClientLevel[]; portalUsers?: { uuid: string; name: string; email: string; level_id: number | null; is_master: boolean; permission_overrides?: Record<string, boolean>; mobile_permission_overrides?: Record<string, boolean> }[]; companyEmployees?: { employee_uuid?: string | null; uuid: string; name: string; email: string; level_id: number | null; is_master: boolean; permission_overrides?: Record<string, boolean>; mobile_permission_overrides?: Record<string, boolean> }[]; selectableEmployees?: SelectableEmployee[]; userDefaults?: { password?: string | null }; clientPermissions?: ClientPermission[]; canManageClientUsers?: boolean }>) {
    const loggedInCanManageClientUsers = canManageClientUsers || Boolean(auth.can?.manageClientUsers);
    const editing = company !== null;
    const cancelHref = company ? route('contact-directory.companies.show', company.uuid) : route('contact-directory.companies.index');
    const form = useForm({
        name: company?.name ?? '', website: company?.website ?? '',
        addresses: (company?.addresses ?? []).map((address): AddressRow => ({
            id: address.id, name: address.name ?? '', address_type_id: address.address_type_id ? String(address.address_type_id) : '', is_headquarters: address.is_headquarters,
            address_line_1: address.address_line_1 ?? '', address_line_2: address.address_line_2 ?? '',
            city: address.city ?? '', state: address.state ?? '', postal_code: address.postal_code ?? '', country: address.country ?? '',
        })),
        notes: company?.notes ?? '', is_active: company?.is_active ?? true,
        is_client: Boolean(company?.is_client || company?.company_type === 'client'),
        client_portal_enabled: Boolean(company?.client_portal_enabled ?? company?.is_client),
        ...emptyNda(),
        is_nda: Boolean(company?.is_nda),
        nda_signed_at: ndaDate(company?.nda_signed_at),
        nda_expires_at: ndaDate(company?.nda_expires_at),
        nda_notes: company?.nda_notes ?? '',
        nda_user_ids: (company?.nda_users ?? []).map((user) => user.id),
        phones: withPrimary(company?.phone_numbers.map(phoneRow) ?? []),
        emails: emailRows(company?.email_addresses ?? []),
        portal_users: (() => {
            const rows = (companyEmployees.length > 0 ? companyEmployees : portalUsers).map((user): PortalUserRow => {
                const matched = selectableEmployees.find((employee) => employee.uuid === ('employee_uuid' in user ? user.employee_uuid : '') || employee.email === user.email || employee.user_email === user.email);

                return {
                employee_uuid: ('employee_uuid' in user && user.employee_uuid ? String(user.employee_uuid) : '') || matched?.uuid || '',
                uuid: user.uuid || matched?.user_uuid || '',
                name: user.name,
                email: user.email,
                level_id: user.level_id ? String(user.level_id) : String(clientLevels.find((level) => level.name === 'Client Viewer')?.id ?? clientLevels[0]?.id ?? ''),
                password: '',
                password_confirmation: '',
                is_master: Boolean(user.is_master),
                permission_overrides: user.permission_overrides ?? {},
                mobile_permission_overrides: user.mobile_permission_overrides ?? {},
            };
            });
            return rows;
        })(),
    });
    const defaultPassword = userDefaults.password ?? '';
    const [emailStatus, setEmailStatus] = useState<Record<number, 'checking' | 'taken' | 'available' | ''>>({});
    const [showPasswords, setShowPasswords] = useState<Record<number, boolean>>({});
    const [showPasswordConfirmations, setShowPasswordConfirmations] = useState<Record<number, boolean>>({});
    const [employeesOpen, setEmployeesOpen] = useState(false);
    const errors = form.errors as Record<string, string | undefined>;
    const inputClass = 'h-11 w-full min-w-0 border-border bg-background text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring';
    const labelClass = 'text-foreground';
    const updateAddress = (index: number, changes: Partial<AddressRow>) => form.setData('addresses', form.data.addresses.map((row, i) => (i === index ? { ...row, ...changes } : row)));
    const setMainOffice = (index: number, checked: boolean) => form.setData('addresses', form.data.addresses.map((row, i) => ({ ...row, is_headquarters: i === index ? checked || form.data.addresses.length === 1 : checked ? false : row.is_headquarters })));
    const addAddress = () => form.setData('addresses', [...form.data.addresses, blankAddress(form.data.addresses.length === 0, String(addressTypes.find((type) => type.name === (form.data.addresses.length === 0 ? 'Office' : 'Branch office'))?.id ?? ''))]);
    const removeAddress = (index: number) => form.setData('addresses', form.data.addresses.filter((_, i) => i !== index));
    const defaultClientLevelId = String(clientLevels.find((level) => level.name === 'Client Viewer')?.id ?? clientLevels[0]?.id ?? '');
    const updatePortalUser = (index: number, changes: Partial<PortalUserRow>) => form.setData('portal_users', form.data.portal_users.map((row, i) => (i === index ? { ...row, ...changes } : row)));
    const addPortalUser = () => form.setData('portal_users', [...form.data.portal_users, blankPortalUser(defaultClientLevelId, defaultPassword)]);
    const removePortalUser = (index: number) => form.setData('portal_users', form.data.portal_users.filter((_, i) => i !== index));
    const chooseCompanyType = (client: boolean) => {
        form.setData({
            ...form.data,
            is_client: client,
            client_portal_enabled: client ? form.data.client_portal_enabled || true : false,
        });

        if (client) {
            setEmployeesOpen(false);
        }
    };
    const selectedEmployeeUuids = form.data.portal_users.map((user) => user.employee_uuid).filter(Boolean);
    const employeesForRow = (index: number) => selectableEmployees.filter((employee) => employee.uuid === form.data.portal_users[index]?.employee_uuid || !selectedEmployeeUuids.includes(employee.uuid));
    const assignedEmployees = form.data.portal_users.filter((user) => user.employee_uuid !== '' || user.uuid !== '');
    const employeeSummary = {
        total: assignedEmployees.length,
        withLogin: assignedEmployees.filter((user) => user.uuid !== '' || user.email.trim() !== '').length,
        masters: assignedEmployees.filter((user) => user.is_master).length,
        available: selectableEmployees.filter((employee) => !selectedEmployeeUuids.includes(employee.uuid)).length,
        levels: clientLevels.map((level) => ({
            name: level.name,
            count: assignedEmployees.filter((user) => user.level_id === String(level.id)).length,
        })).filter((level) => level.count > 0),
    };
    const chooseEmployee = (index: number, employeeUuid: string) => {
        const employee = selectableEmployees.find((row) => row.uuid === employeeUuid);
        updatePortalUser(index, {
            employee_uuid: employeeUuid,
            uuid: employee?.user_uuid ?? '',
            name: employee?.name ?? '',
            email: employee?.user_email || employee?.email || '',
            password: employee?.user_uuid ? '' : (form.data.portal_users[index]?.password || defaultPassword),
            password_confirmation: employee?.user_uuid ? '' : (form.data.portal_users[index]?.password_confirmation || defaultPassword),
        });
    };
    const applyDefaultPassword = (index: number) => {
        if (!defaultPassword) {
            return;
        }

        updatePortalUser(index, { password: defaultPassword, password_confirmation: defaultPassword });
    };
    useEffect(() => {
        const timers = form.data.portal_users.map((user, index) => window.setTimeout(async () => {
            const email = user.email.trim();

            if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                setEmailStatus((current) => ({ ...current, [index]: '' }));
                return;
            }

            setEmailStatus((current) => ({ ...current, [index]: 'checking' }));
            const params = new URLSearchParams({ email });

            if (user.uuid) {
                params.set('user', user.uuid);
            }

            if (user.employee_uuid) {
                params.set('employee', user.employee_uuid);
            }

            try {
                const response = await fetch(`${route('contact-directory.companies.email-availability')}?${params.toString()}`, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const result = response.ok ? await response.json() as { available: boolean } : { available: true };
                setEmailStatus((current) => ({ ...current, [index]: result.available ? 'available' : 'taken' }));
            } catch {
                setEmailStatus((current) => ({ ...current, [index]: '' }));
            }
        }, 400));

        return () => timers.forEach((timer) => window.clearTimeout(timer));
    }, [form.data.portal_users.map((user) => `${user.email}|${user.uuid}|${user.employee_uuid}`).join(',')]);
    useEffect(() => {
        if (Object.keys(form.errors).some((key) => key === 'portal_users' || key.startsWith('portal_users.'))) {
            setEmployeesOpen(true);
        }
    }, [form.errors]);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(({ phones, emails, portal_users, ...data }) => ({
            ...data,
            ...contactMethodsPayload(phones, emails),
            portal_users: data.is_client ? portal_users.filter((user) => user.employee_uuid !== '' || user.uuid !== '').map((user) => ({
                employee_uuid: user.employee_uuid || undefined,
                uuid: user.uuid || undefined,
                name: user.name,
                email: user.email,
                level_id: user.level_id ? Number(user.level_id) : null,
                password: user.password || undefined,
                password_confirmation: user.password_confirmation || undefined,
                is_master: user.is_master,
                permission_overrides: Object.fromEntries(Object.entries(user.permission_overrides).filter(([, value]) => value !== null)),
                mobile_permission_overrides: Object.fromEntries(Object.entries(user.mobile_permission_overrides).filter(([, value]) => value !== null)),
            })) : [],
        }));
        const options = { onError: () => requestAnimationFrame(() => document.querySelector('[role="alert"]')?.scrollIntoView({ block: 'center', behavior: 'smooth' })) };
        if (company) form.patch(route('contact-directory.companies.update', company.uuid), options);
        else form.post(route('contact-directory.companies.store'), options);
    };
    return (
        <AuthenticatedLayout fullWidth header={<div>
            <nav aria-label="Breadcrumb" className="flex flex-wrap items-center gap-2 text-sm font-medium text-muted-foreground">
                <span>People</span><span>/</span><Link href={route('contact-directory.companies.index')} className="hover:text-foreground">Companies</Link><span>/</span><span className="text-foreground">{editing ? 'Edit' : 'Add new'}</span>
            </nav>
            <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{editing ? 'Edit company' : 'Add new company'}</h2>
        </div>}>
            <Head title={company ? `Edit ${company.name}` : 'Add company'} />
            <div className="w-full px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
                        <form id="directory-company-form" onSubmit={submit} className="flex w-full min-w-0 max-w-full flex-col gap-6 pr-4 pb-28 sm:pr-20 lg:pb-6">
                            <FormActionFab form="directory-company-form" cancelHref={cancelHref} saveLabel={editing ? 'Save changes' : 'Create company'} disabled={form.processing} />
                            {Object.keys(errors).length > 0 && <div role="alert" className="rounded-lg border border-destructive/50 bg-destructive/5 p-4 text-sm text-destructive">Please correct the highlighted fields before saving.</div>}
                            <FormSection title="Company information" description="Save the company’s details, then add its phone numbers and email addresses below." icon={Building2Icon}>
                            <div className="mb-4 grid gap-3 md:grid-cols-2">
                                <div className="space-y-2">
                                    <InputLabel htmlFor="company-status" value="Status" className={labelClass} />
                                    <select
                                        id="company-status"
                                        value={form.data.is_active ? '1' : '0'}
                                        onChange={(event) => form.setData('is_active', event.target.value === '1')}
                                        className="h-11 w-full min-w-0 rounded-md border border-border bg-background px-3 text-foreground focus:border-ring focus:ring-ring"
                                    >
                                        <option value="1">Active</option>
                                        <option value="0">Deactivate</option>
                                    </select>
                                    <p className="text-xs text-muted-foreground">Active companies stay available in lists and employee selection. Deactivate hides the company from those pickers.</p>
                                    <InputError message={errors.is_active} />
                                </div>
                            </div>
                            <div className="grid min-w-0 gap-5 md:grid-cols-2">
                                <div className="space-y-2"><InputLabel htmlFor="company-name" value="Company name" className={labelClass} />
                                    <TextInput id="company-name" required maxLength={255} isFocused value={form.data.name} className={inputClass} onChange={(event) => form.setData('name', event.target.value)} /><InputError message={errors.name} />
                                </div>
                                <div className="space-y-2"><InputLabel htmlFor="company-website" value="Website (optional)" className={labelClass} />
                                    <TextInput id="company-website" type="url" maxLength={255} placeholder="https://example.com" value={form.data.website} className={inputClass} onChange={(event) => form.setData('website', event.target.value)} /><InputError message={errors.website} />
                                </div>
                            </div>
                            </FormSection>
                            {company?.company_type === 'parent' ? (
                                <FormSection title="Company type" description="This record is the parent company for Gateway Door Systems." icon={Building2Icon}>
                                    <p className="text-sm font-medium text-foreground">Parent company</p>
                                </FormSection>
                            ) : (
                                <FormSection title="This company is a client" description="Choose whether this directory company is a client. Client companies can open the portal and keep their employees with a controlled level." icon={HandshakeIcon} tone="amber">
                                    <div className="grid gap-3 md:grid-cols-2">
                                        {([
                                            [false, 'Company', 'A directory company that is not a client. Employees and portal access stay closed.'],
                                            [true, 'Client', 'This company is a client. Open the employees section and set each employee level.'],
                                        ] as const).map(([client, title, description]) => (
                                            <button
                                                key={title}
                                                type="button"
                                                onClick={() => chooseCompanyType(client)}
                                                className={`rounded-xl border p-4 text-left shadow-sm transition ${
                                                    form.data.is_client === client
                                                        ? 'border-amber-600 bg-amber-50 dark:bg-amber-950/40'
                                                        : 'border-border bg-card hover:bg-muted/40'
                                                }`}
                                            >
                                                <p className="text-sm font-semibold text-foreground">{title}</p>
                                                <p className="mt-1 text-xs text-muted-foreground">{description}</p>
                                            </button>
                                        ))}
                                    </div>
                                    <InputError message={errors.is_client} />
                                    <div className={`grid transition-[grid-template-rows] duration-300 ${form.data.is_client ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'}`}>
                                        <div className="overflow-hidden">
                                            {form.data.is_client ? (
                                                <div className="flex items-center justify-between gap-4 rounded-lg border border-amber-200 bg-background px-4 py-3 dark:border-amber-900">
                                                    <div>
                                                        <p className="text-sm font-medium text-foreground">Client portal</p>
                                                        <p className="text-xs text-muted-foreground">Turn this on so company employees can sign in with the level you set.</p>
                                                    </div>
                                                    <Switch
                                                        checked={form.data.client_portal_enabled}
                                                        onCheckedChange={(checked) => form.setData('client_portal_enabled', checked)}
                                                        aria-label="Client portal enabled"
                                                    />
                                                </div>
                                            ) : null}
                                        </div>
                                    </div>
                                    <InputError message={errors.client_portal_enabled} />
                                </FormSection>
                            )}
                            <NdaFields
                                value={{
                                    is_nda: form.data.is_nda,
                                    nda_signed_at: form.data.nda_signed_at,
                                    nda_expires_at: form.data.nda_expires_at,
                                    nda_notes: form.data.nda_notes,
                                    nda_user_ids: form.data.nda_user_ids,
                                }}
                                users={ndaUsers}
                                currentUserId={auth.user?.id ?? null}
                                errors={errors}
                                onChange={(next) => form.setData({ ...form.data, ...next })}
                            />
                            <ContactMethodFields phones={form.data.phones} emails={form.data.emails} setRows={(field, rows) => form.setData(field, rows)} errors={errors} />
                            <FormSection title="Company addresses" description="Add every office or location. Mark one location as the main office." icon={MapPinIcon} tone="violet" addScope>
                            <div data-add-list className="space-y-4">
                                {form.data.addresses.map((address, index) => <div key={index} data-add-row className="min-w-0 rounded-md border border-violet-200 bg-background p-4 dark:border-violet-900">
                                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                                        <div className="flex flex-wrap items-center gap-3">
                                            <div className="w-56"><CreatableSelect id={`company-address-${index}-type`} label="Office type" value={address.address_type_id} options={addressTypes} optionsProp="addressTypes" createRoute={route('contact-directory.address-types.store')} entityLabel="office type" placeholder="Select or add a type" compact error={errors[`addresses.${index}.address_type_id`]} onChange={(typeId) => updateAddress(index, { address_type_id: typeId })} /></div>
                                            <label className="flex items-center gap-2 text-sm font-medium text-foreground"><input type="checkbox" className="accent-violet-600" checked={address.is_headquarters} onChange={(event) => setMainOffice(index, event.target.checked)} />Main office</label>
                                        </div>
                                        <FormRemoveButton label={`Remove address ${index + 1}`} onClick={() => removeAddress(index)} />
                                    </div>
                                    <div className="mb-4 space-y-2"><InputLabel htmlFor={`company-address-${index}-name`} value="Office name" className={labelClass} /><TextInput id={`company-address-${index}-name`} maxLength={255} placeholder="e.g. East Coast Headquarters" value={address.name} className={inputClass} onChange={(event) => updateAddress(index, { name: event.target.value })} /><InputError message={errors[`addresses.${index}.name`]} /></div>
                                    <div className="grid min-w-0 gap-4 md:grid-cols-2 xl:grid-cols-3">
                                        {ADDRESS_FIELDS.map(([field, label, autoComplete]) => <div key={field} className={field === 'postal_code' ? 'space-y-2 md:col-span-1 md:max-w-40' : 'space-y-2'}>
                                            <InputLabel htmlFor={`company-address-${index}-${field}`} value={label} className={labelClass} />
                                            {field === 'address_line_1' ? (
                                                <AddressAutocomplete
                                                    id={`company-address-${index}-address_line_1`}
                                                    value={address.address_line_1}
                                                    className={inputClass}
                                                    autofill={{
                                                        street: `company-address-${index}-address_line_1`,
                                                        city: `company-address-${index}-city`,
                                                        state: `company-address-${index}-state`,
                                                        postcode: `company-address-${index}-postal_code`,
                                                        country: `company-address-${index}-country`,
                                                    }}
                                                    onChange={(value) => updateAddress(index, { address_line_1: value })}
                                                    onSelect={(suggestion) => updateAddress(index, {
                                                        address_line_1: houseNumberFirst(suggestion.address_line1 || suggestion.label),
                                                        city: suggestion.city || address.city,
                                                        state: suggestion.state || address.state,
                                                        postal_code: suggestion.postcode ? suggestion.postcode.replace(/[^0-9-]/g, '') : address.postal_code,
                                                        country: suggestion.country || address.country,
                                                    })}
                                                />
                                            ) : (
                                                <TextInput id={`company-address-${index}-${field}`} maxLength={255} autoComplete={autoComplete} value={address[field]} className={field === 'postal_code' ? `${inputClass} max-w-32` : inputClass} inputMode={field === 'postal_code' ? 'numeric' : undefined} onChange={(event) => updateAddress(index, { [field]: field === 'postal_code' ? event.target.value.replace(/[^0-9-]/g, '') : event.target.value })} />
                                            )}
                                            <InputError message={errors[`addresses.${index}.${field}`]} />
                                        </div>)}
                                    </div>
                                    {formatAddress(address) !== '' && <p className="mt-3 text-sm text-muted-foreground">{formatAddress(address)}</p>}
                                </div>)}
                                <FormAddButton onClick={addAddress}>Add address</FormAddButton>
                            </div>
                            </FormSection>
                            {form.data.is_client ? (
                            <FormSection
                                title="Employees"
                                description="Select employees who do not have a company yet, set each employee level, and add system access for the client portal."
                                icon={UsersIcon}
                                tone="sky"
                                addScope
                                action={(
                                    <button
                                        type="button"
                                        aria-expanded={employeesOpen}
                                        aria-controls="company-employees-panel"
                                        onClick={() => setEmployeesOpen((open) => !open)}
                                        className="inline-flex h-9 items-center gap-2 rounded-md border border-sky-300 bg-background px-3 text-sm font-medium text-sky-800 transition hover:bg-sky-50 dark:border-sky-800 dark:text-sky-200 dark:hover:bg-sky-950/40"
                                    >
                                        <ChevronDownIcon
                                            className={`size-4 motion-safe:transition-transform motion-safe:duration-300 motion-safe:ease-out ${employeesOpen ? 'rotate-180' : ''}`}
                                            aria-hidden="true"
                                        />
                                        {employeesOpen ? 'Close' : 'Open'}
                                    </button>
                                )}
                            >
                            <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                <div className="rounded-md border border-sky-200 bg-background px-3 py-2 dark:border-sky-900">
                                    <p className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">Employees</p>
                                    <p className="mt-0.5 text-lg font-semibold text-foreground">{employeeSummary.total}</p>
                                </div>
                                <div className="rounded-md border border-sky-200 bg-background px-3 py-2 dark:border-sky-900">
                                    <p className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">With login</p>
                                    <p className="mt-0.5 text-lg font-semibold text-foreground">{employeeSummary.withLogin}</p>
                                </div>
                                <div className="rounded-md border border-sky-200 bg-background px-3 py-2 dark:border-sky-900">
                                    <p className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">Master accounts</p>
                                    <p className="mt-0.5 text-lg font-semibold text-foreground">{employeeSummary.masters}</p>
                                </div>
                                <div className="rounded-md border border-sky-200 bg-background px-3 py-2 dark:border-sky-900">
                                    <p className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">Available to add</p>
                                    <p className="mt-0.5 text-lg font-semibold text-foreground">{employeeSummary.available}</p>
                                </div>
                            </div>
                            {employeeSummary.levels.length > 0 ? (
                                <div className="flex flex-wrap gap-2">
                                    {employeeSummary.levels.map((level) => (
                                        <span key={level.name} className="inline-flex items-center rounded-full border border-sky-200 bg-background px-2.5 py-1 text-xs font-medium text-sky-800 dark:border-sky-800 dark:text-sky-200">
                                            {level.name}: {level.count}
                                        </span>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">No employees are assigned to this company yet.</p>
                            )}
                            <div
                                id="company-employees-panel"
                                inert={!employeesOpen}
                                aria-hidden={!employeesOpen}
                                className={`grid motion-safe:transition-[grid-template-rows,opacity] motion-safe:duration-300 motion-safe:ease-out ${employeesOpen ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'}`}
                            >
                            <div className="overflow-hidden">
                            <div data-add-list className="space-y-4">
                                {selectableEmployees.length === 0 && form.data.portal_users.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">No unassigned employees are available. Add the employee first and keep Company as No company.</p>
                                ) : null}
                                {form.data.portal_users.map((user, index) => (
                                    <div key={user.employee_uuid || user.uuid || `new-${index}`} data-add-row className="min-w-0 rounded-md border border-sky-200 bg-background p-4 dark:border-sky-900">
                                        <div className="mb-4 flex items-center justify-between gap-3">
                                            <p className="text-sm font-medium text-foreground">{user.name || `Employee ${index + 1}`}</p>
                                            <FormRemoveButton label={`Remove employee ${index + 1}`} onClick={() => removePortalUser(index)} />
                                        </div>
                                        <div className="grid min-w-0 gap-4 md:grid-cols-2">
                                            <div className="space-y-2 md:col-span-2"><InputLabel htmlFor={`company-user-${index}-employee`} value="Employee" className={labelClass} />
                                                <select id={`company-user-${index}-employee`} required={employeesOpen} value={user.employee_uuid} className={`${inputClass} rounded-md px-3`} onChange={(event) => chooseEmployee(index, event.target.value)}>
                                                    <option value="">Select an employee</option>
                                                    {employeesForRow(index).map((employee) => <option key={employee.uuid} value={employee.uuid}>{employee.name}{employee.email ? ` · ${employee.email}` : ''}</option>)}
                                                </select>
                                                <p className="text-xs text-muted-foreground">Only employees without a company are listed.</p>
                                                <InputError message={errors[`portal_users.${index}.employee_uuid`]} />
                                            </div>
                                            <div className="space-y-2"><InputLabel htmlFor={`company-user-${index}-level`} value="Employee level" className={labelClass} />
                                                <select id={`company-user-${index}-level`} required={employeesOpen} value={user.level_id} className={`${inputClass} rounded-md px-3`} onChange={(event) => updatePortalUser(index, { level_id: event.target.value, is_master: ['Client Admin', 'Client Administrator'].includes(clientLevels.find((level) => String(level.id) === event.target.value)?.name ?? '') ? user.is_master : false })}>
                                                    <option value="">Select an employee level</option>
                                                    {clientLevels.map((level) => <option key={level.id} value={level.id}>{level.name}</option>)}
                                                </select>
                                                <p className="text-xs text-muted-foreground">{clientLevels.find((level) => String(level.id) === user.level_id)?.description || 'Client Viewer, Client Coordinator, or Client Admin controls this employee’s portal access.'}</p>
                                                <InputError message={errors[`portal_users.${index}.level_id`]} />
                                            </div>
                                            {['Client Admin', 'Client Administrator'].includes(clientLevels.find((level) => String(level.id) === user.level_id)?.name ?? '') ? (
                                                <label className="flex items-center gap-2 text-sm font-medium text-foreground"><input type="checkbox" className="accent-sky-600" checked={user.is_master} onChange={(event) => updatePortalUser(index, { is_master: event.target.checked })} />Master account of the company</label>
                                            ) : null}
                                        </div>
                                        <div className="mt-4 rounded-md border border-border bg-muted/20 p-4">
                                            <p className="text-sm font-medium text-foreground">System access</p>
                                            <p className="mt-1 text-xs text-muted-foreground">Enter the username and password this employee will use to sign in.</p>
                                            <div className="mt-4 grid min-w-0 gap-4 md:grid-cols-2">
                                                <div className="space-y-2 md:col-span-2"><InputLabel htmlFor={`company-user-${index}-email`} value="Username (email)" className={labelClass} /><TextInput id={`company-user-${index}-email`} type="email" required={employeesOpen} maxLength={255} value={user.email} className={inputClass} onChange={(event) => updatePortalUser(index, { email: event.target.value })} /><InputError message={errors[`portal_users.${index}.email`]} />
                                                    {emailStatus[index] === 'checking' ? <p className="text-sm text-muted-foreground">Checking username availability...</p> : null}
                                                    {emailStatus[index] === 'taken' ? <p className="text-sm text-destructive">This username is already in use.</p> : null}
                                                    {emailStatus[index] === 'available' ? <p className="text-sm text-emerald-700 dark:text-emerald-300">This username is available.</p> : null}
                                                </div>
                                                {defaultPassword ? (
                                                    <div className="md:col-span-2">
                                                        <button type="button" onClick={() => applyDefaultPassword(index)} className="inline-flex h-9 items-center gap-2 rounded-md bg-emerald-700 px-3 text-sm font-medium text-white transition hover:bg-emerald-800">
                                                            <KeyRoundIcon className="size-4" />
                                                            Use default password
                                                        </button>
                                                    </div>
                                                ) : null}
                                                <div className="space-y-2"><InputLabel htmlFor={`company-user-${index}-password`} value={user.uuid ? 'New password (optional)' : 'Password'} className={labelClass} />
                                                    <div className="relative">
                                                        <TextInput id={`company-user-${index}-password`} type={showPasswords[index] ? 'text' : 'password'} autoComplete="new-password" required={employeesOpen && user.uuid === ''} value={user.password} className={`${inputClass} pe-11`} onChange={(event) => updatePortalUser(index, { password: event.target.value })} />
                                                        <button type="button" onClick={() => setShowPasswords((current) => ({ ...current, [index]: !current[index] }))} className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground transition hover:text-foreground" aria-label={showPasswords[index] ? 'Hide password' : 'Show password'}>
                                                            {showPasswords[index] ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                                        </button>
                                                    </div>
                                                    <p className="text-xs text-muted-foreground">Use at least 12 characters with uppercase, lowercase, a number, and a symbol.</p>
                                                    <InputError message={errors[`portal_users.${index}.password`]} />
                                                </div>
                                                <div className="space-y-2"><InputLabel htmlFor={`company-user-${index}-password-confirmation`} value="Confirm password" className={labelClass} />
                                                    <div className="relative">
                                                        <TextInput id={`company-user-${index}-password-confirmation`} type={showPasswordConfirmations[index] ? 'text' : 'password'} autoComplete="new-password" required={employeesOpen && (user.uuid === '' || user.password !== '')} value={user.password_confirmation} className={`${inputClass} pe-11`} onChange={(event) => updatePortalUser(index, { password_confirmation: event.target.value })} />
                                                        <button type="button" onClick={() => setShowPasswordConfirmations((current) => ({ ...current, [index]: !current[index] }))} className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground transition hover:text-foreground" aria-label={showPasswordConfirmations[index] ? 'Hide password confirmation' : 'Show password confirmation'}>
                                                            {showPasswordConfirmations[index] ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                                        </button>
                                                    </div>
                                                    <InputError message={errors[`portal_users.${index}.password_confirmation`]} />
                                                </div>
                                            </div>
                                        </div>
                                        {user.level_id && loggedInCanManageClientUsers ? (
                                            <div className="mt-4 overflow-hidden rounded-md border border-border">
                                                <div className="border-b border-border bg-muted/40 px-3 py-2">
                                                    <p className="text-xs font-medium text-muted-foreground">Individual permission overrides</p>
                                                </div>
                                                <ul className="divide-y divide-border">
                                                    {clientPermissions.map((permission) => {
                                                        const selectedLevel = clientLevels.find((level) => String(level.id) === user.level_id);
                                                        const websiteInherited = Boolean(selectedLevel?.permissions?.[permission.key]);
                                                        const mobileInherited = Boolean(selectedLevel?.mobile_permissions?.[permission.key] ?? websiteInherited);

                                                        return (
                                                            <li key={permission.key} className="grid grid-cols-1 items-center gap-3 px-3 py-3 md:grid-cols-[minmax(12rem,1fr)_9rem_9rem]">
                                                                <div className="min-w-0">
                                                                    <p className="text-sm font-medium text-foreground">{permission.name}</p>
                                                                    <p className="text-xs text-muted-foreground">{permission.description}</p>
                                                                </div>
                                                                <OverrideSwitch
                                                                    label={`${permission.name} website permission`}
                                                                    value={user.permission_overrides[permission.key] ?? null}
                                                                    inherited={websiteInherited}
                                                                    onChange={(value) => updatePortalUser(index, { permission_overrides: { ...user.permission_overrides, [permission.key]: value } })}
                                                                />
                                                                <OverrideSwitch
                                                                    label={`${permission.name} mobile permission`}
                                                                    value={user.mobile_permission_overrides[permission.key] ?? null}
                                                                    inherited={mobileInherited}
                                                                    onChange={(value) => updatePortalUser(index, { mobile_permission_overrides: { ...user.mobile_permission_overrides, [permission.key]: value } })}
                                                                />
                                                            </li>
                                                        );
                                                    })}
                                                </ul>
                                            </div>
                                        ) : null}
                                    </div>
                                ))}
                                <FormAddButton onClick={() => {
                                    setEmployeesOpen(true);
                                    addPortalUser();
                                }}>Add employee</FormAddButton>
                                <InputError message={errors.portal_users} />
                            </div>
                            </div>
                            </div>
                            </FormSection>
                            ) : null}
                            <FormSection title="Notes" icon={NotebookPenIcon}>
                            <div className="space-y-2"><InputLabel htmlFor="company-notes" value="Notes (optional)" className={labelClass} />
                                <RichTextEditor id="company-notes" compact showPlaceholders={false} value={notesToHtml(form.data.notes)} onChange={(html) => form.setData('notes', html)} error={errors.notes} /><InputError message={errors.notes} />
                            </div>
                            </FormSection>
                        </form>
            </div>
        </AuthenticatedLayout>
    );
}
