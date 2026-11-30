import FormActionFab from '@/Components/FormActionFab';
import CreatableSelect, { type CreatableOption } from '@/Components/CreatableSelect';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import ContactMethodFields, { contactMethodsPayload, emailRows, phoneRow, withPrimary } from '@/Components/ContactDirectory/ContactMethodFields';
import PhoneInput from '@/Components/PhoneInput';
import TextInput from '@/Components/TextInput';
import type { UserContactRow } from '@/Pages/Admin/Users/Partials/UserContactFields';
import FormSection from '@/Components/ContactDirectory/FormSection';
import { NotebookPenIcon, PackageIcon, PlusIcon, Trash2Icon, UserRoundIcon } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PageProps } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Option = { id: number; name: string };
type Contact = {
    id: number; uuid: string; first_name: string; last_name: string | null;
    company_id: number | null; job_title: string | null; contact_type: string; supplier_name: string | null;
    website: string | null;
    owner_id: number; notes: string | null; is_active: boolean;
    offerings?: { kind: 'product' | 'service' | 'other'; name: string }[];
    phone_numbers: { id: number; country: string | null; phone_number: string; label: string; extension: string | null; is_primary: boolean }[];
    email_addresses: { id: number; email_address: string; label: string; is_primary: boolean }[];
};

export default function ContactForm({ contact, companies, users, contactTypes = [], phoneLabels = [], auth }: PageProps<{
    contact: Contact | null; companies: Option[]; users: Option[];
    contactTypes?: CreatableOption[]; phoneLabels?: CreatableOption[];
}>) {
    const editing = contact !== null;
    const title = editing ? `Edit ${contact.first_name} ${contact.last_name ?? ''}`.trim() : 'Add contact';
    const cancelHref = contact ? route('contact-directory.contacts.show', contact.uuid) : route('contact-directory.contacts.index');
    const form = useForm({
        first_name: contact?.first_name ?? '',
        last_name: contact?.last_name ?? '',
        job_title: contact?.job_title ?? '',
        company_id: contact?.company_id ? String(contact.company_id) : '',
        contact_type: contact?.contact_type ?? 'supplier',
        supplier_name: contact?.supplier_name ?? '',
        website: contact?.website ?? '',
        owner_id: String(contact?.owner_id ?? auth.user.id),
        notes: contact?.notes ?? '',
        is_active: contact?.is_active ?? true,
        offerings: (contact?.offerings ?? []).map((item) => ({ kind: item.kind, name: item.name })),
        phones: withPrimary(contact?.phone_numbers.map(phoneRow) ?? []),
        emails: emailRows(contact?.email_addresses ?? []),
    });
    const errors = form.errors as Record<string, string | undefined>;
    const supplier = form.data.contact_type === 'supplier';
    const phoneIndex = Math.max(0, form.data.phones.findIndex((phone) => phone.is_primary));
    const emailIndex = Math.max(0, form.data.emails.findIndex((email) => email.is_primary));
    const supplierPhone = form.data.phones[phoneIndex] ?? { value: '', country: 'US', label: 'office', extension: '', is_primary: true };
    const supplierEmail = form.data.emails[emailIndex] ?? { value: '', label: 'main', is_primary: true };
    const contactName = [form.data.first_name, form.data.last_name].filter(Boolean).join(' ');
    const setMethodRow = (field: 'phones' | 'emails', index: number, row: UserContactRow) => {
        const rows = form.data[field].length > 0 ? [...form.data[field]] : [row];
        rows[Math.min(index, rows.length - 1)] = { ...rows[Math.min(index, rows.length - 1)], ...row, is_primary: rows.length === 1 ? true : row.is_primary };
        form.setData(field, rows);
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        // Keep row indexes aligned with server validation. Added rows must be
        // completed or removed rather than silently discarded.
        form.transform(({ phones, emails, ...data }) => {
            const supplierContact = data.contact_type === 'supplier';

            return {
                ...data,
                supplier_name: supplierContact ? data.supplier_name : '',
                website: supplierContact ? data.website : '',
                offerings: supplierContact ? data.offerings : [],
                company_id: supplierContact ? null : (data.company_id || null),
                ...contactMethodsPayload(
                    supplierContact ? phones.filter((phone) => phone.value.trim() !== '') : phones,
                    supplierContact ? emails.filter((email) => email.value.trim() !== '') : emails,
                ),
            };
        });
        const options = { onError: () => requestAnimationFrame(() => document.querySelector('[role="alert"]')?.scrollIntoView({ block: 'center', behavior: 'smooth' })) };
        if (contact) form.patch(route('contact-directory.contacts.update', contact.uuid), options);
        else form.post(route('contact-directory.contacts.store'), options);
    };
    const inputClass = 'h-11 w-full border-border bg-background text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring';
    const labelClass = 'text-foreground';

    return (
        <AuthenticatedLayout fullWidth header={<div>
            <nav aria-label="Breadcrumb" className="mb-2 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                <span>People</span><span>/</span><Link href={route('contact-directory.contacts.index')} className="hover:text-foreground">Contacts</Link><span>/</span><span className="text-foreground">{editing ? 'Edit' : 'Add new'}</span>
            </nav>
            <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{editing ? 'Edit contact' : 'Add new contact'}</h2>
        </div>}>
            <Head title={title} />
            <div className="w-full px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
                        <form id="directory-contact-form" onSubmit={submit} className="flex w-full min-w-0 max-w-full flex-col gap-6 pr-4 pb-28 sm:pr-20 lg:pb-6">
                            <FormActionFab form="directory-contact-form" cancelHref={cancelHref} saveLabel={editing ? 'Save changes' : 'Create contact'} disabled={form.processing} />
                            {Object.keys(errors).length > 0 && <div role="alert" className="rounded-lg border border-destructive/50 bg-destructive/5 p-4 text-sm text-destructive">Please correct the highlighted fields before saving.</div>}
                            <FormSection
                                title="Contact information"
                                description={supplier ? 'A supplier has a supplier name, website, and one contact: name, phone, and email.' : 'Save the person’s details, then add their phone numbers and email addresses below.'}
                                icon={UserRoundIcon}
                                action={(
                                    <label className="flex items-center gap-2 pt-1 text-sm text-foreground">
                                        <input type="checkbox" className="accent-emerald-600" checked={form.data.is_active} onChange={(event) => form.setData('is_active', event.target.checked)} />
                                        Active contact
                                    </label>
                                )}
                            >
                            <div className="grid min-w-0 gap-5 md:grid-cols-2 xl:grid-cols-3">
                                <CreatableSelect
                                    id="contact-type"
                                    label="Contact type"
                                    value={form.data.contact_type}
                                    options={contactTypes}
                                    optionsProp="contactTypes"
                                    createRoute={route('contact-directory.contact-types.store')}
                                    entityLabel="contact type"
                                    placeholder="Select or add a type"
                                    error={errors.contact_type}
                                    onChange={(id) => form.setData((data) => ({
                                        ...data,
                                        contact_type: id,
                                        phones: id === 'supplier' && data.phones.length === 0 ? [{ value: '', country: 'US', label: 'office', extension: '', is_primary: true }] : data.phones,
                                        emails: id === 'supplier' && data.emails.length === 0 ? [{ value: '', label: 'main', is_primary: true }] : data.emails,
                                    }))}
                                />
                                {supplier ? (
                                    <>
                                        <div className="space-y-2">
                                            <InputLabel htmlFor="contact-supplier-name" value="Supplier name" className={labelClass} />
                                            <TextInput id="contact-supplier-name" maxLength={255} value={form.data.supplier_name} className={inputClass} onChange={(event) => form.setData('supplier_name', event.target.value)} />
                                            <InputError message={errors.supplier_name} />
                                        </div>
                                        <div className="space-y-2">
                                            <InputLabel htmlFor="contact-website" value="Website" className={labelClass} />
                                            <TextInput id="contact-website" type="url" maxLength={255} placeholder="https://" value={form.data.website} className={inputClass} onChange={(event) => form.setData('website', event.target.value)} />
                                            <InputError message={errors.website} />
                                        </div>
                                    </>
                                ) : null}
                                {supplier ? (
                                    <div className="space-y-4 rounded-lg border border-border bg-background/60 p-4 md:col-span-2 xl:col-span-3">
                                        <h3 className="text-sm font-semibold text-foreground">Contact info</h3>
                                        <div className="grid min-w-0 gap-5 md:grid-cols-2 xl:grid-cols-3">
                                            <div className="space-y-2">
                                                <InputLabel htmlFor="contact-name" value="Name" className={labelClass} />
                                                <TextInput id="contact-name" required maxLength={255} value={contactName} className={inputClass} onChange={(event) => form.setData((data) => ({ ...data, first_name: event.target.value, last_name: '' }))} />
                                                <InputError message={errors.first_name} />
                                            </div>
                                            <div className="space-y-2">
                                                <InputLabel htmlFor="contact-job_title" value="Job title (optional)" className={labelClass} />
                                                <TextInput id="contact-job_title" maxLength={255} value={form.data.job_title} className={inputClass} onChange={(event) => form.setData('job_title', event.target.value)} />
                                                <InputError message={errors.job_title} />
                                            </div>
                                            <div className="space-y-2">
                                                <InputLabel htmlFor="contact-phone" value="Phone number" className={labelClass} />
                                                <PhoneInput
                                                    id="contact-phone"
                                                    value={supplierPhone.value}
                                                    country={supplierPhone.country || 'US'}
                                                    onValueChange={(value) => setMethodRow('phones', phoneIndex, { ...supplierPhone, value })}
                                                    onCountryChange={(country) => setMethodRow('phones', phoneIndex, { ...supplierPhone, country })}
                                                    stackOnMobile
                                                    className="sm:h-11"
                                                />
                                                <InputError message={errors['phone_numbers.0.phone_number'] || errors[`phone_numbers.${phoneIndex}.phone_number`]} />
                                            </div>
                                            <div className="space-y-2">
                                                <InputLabel htmlFor="contact-email" value="Email" className={labelClass} />
                                                <TextInput id="contact-email" type="email" maxLength={255} value={supplierEmail.value} className={inputClass} onChange={(event) => setMethodRow('emails', emailIndex, { ...supplierEmail, value: event.target.value })} />
                                                <InputError message={errors['email_addresses.0.email_address'] || errors[`email_addresses.${emailIndex}.email_address`]} />
                                            </div>
                                            <div className="space-y-2">
                                                <InputLabel htmlFor="contact-owner" value="Contact owner" className={labelClass} />
                                                <select id="contact-owner" required className={inputClass} value={form.data.owner_id} onChange={(event) => form.setData('owner_id', event.target.value)}>
                                                    {users.map((user) => <option key={user.id} value={user.id}>{user.name}</option>)}
                                                </select>
                                                <InputError message={errors.owner_id} />
                                            </div>
                                        </div>
                                    </div>
                                ) : ([
                                    ['first_name', 'First name'], ['last_name', 'Last name (optional)'],
                                ] as const).map(([field, label]) => <div key={field} className="space-y-2">
                                    <InputLabel htmlFor={`contact-${field}`} value={label} className={labelClass} />
                                    <TextInput id={`contact-${field}`} required={field === 'first_name'} maxLength={255} isFocused={field === 'first_name'} value={form.data[field]} className={inputClass} onChange={(event) => form.setData(field, event.target.value)} />
                                    <InputError message={errors[field]} />
                                </div>)}
                                {supplier ? null : (
                                    <>
                                        <div className="space-y-2">
                                            <InputLabel htmlFor="contact-job_title" value="Job title (optional)" className={labelClass} />
                                            <TextInput id="contact-job_title" maxLength={255} value={form.data.job_title} className={inputClass} onChange={(event) => form.setData('job_title', event.target.value)} />
                                            <InputError message={errors.job_title} />
                                        </div>
                                        <div className="space-y-2">
                                            <InputLabel htmlFor="contact-company" value="Company (optional)" className={labelClass} />
                                            <select id="contact-company" className={inputClass} value={form.data.company_id} onChange={(event) => form.setData('company_id', event.target.value)}>
                                                <option value="">No company</option>{companies.map((company) => <option key={company.id} value={company.id}>{company.name}</option>)}
                                            </select>
                                            <InputError message={errors.company_id} />
                                        </div>
                                        <div className="space-y-2">
                                            <InputLabel htmlFor="contact-owner" value="Contact owner" className={labelClass} />
                                            <select id="contact-owner" required className={inputClass} value={form.data.owner_id} onChange={(event) => form.setData('owner_id', event.target.value)}>
                                                {users.map((user) => <option key={user.id} value={user.id}>{user.name}</option>)}
                                            </select>
                                            <InputError message={errors.owner_id} />
                                        </div>
                                    </>
                                )}
                            </div>
                            </FormSection>
                            {supplier ? null : <ContactMethodFields phones={form.data.phones} emails={form.data.emails} setRows={(field, rows) => form.setData(field, rows)} errors={errors} phoneLabels={phoneLabels} />}
                            {supplier ? (
                                <FormSection
                                    title="Products and services"
                                    description="Add each product or service this supplier sells."
                                    icon={PackageIcon}
                                    tone="sky"
                                    action={(
                                        <Button type="button" variant="create" size="sm" className="rounded-lg" onClick={() => form.setData('offerings', [...form.data.offerings, { kind: 'product', name: '' }])}>
                                            <PlusIcon data-icon="inline-start" />
                                            Add
                                        </Button>
                                    )}
                                >
                                    <div className="grid gap-3">
                                        {form.data.offerings.length === 0 ? <p className="text-sm text-muted-foreground">No products or services yet.</p> : null}
                                        {form.data.offerings.map((offering, index) => (
                                            <div key={index} className="flex items-end gap-2">
                                                <div className="w-40">
                                                    <InputLabel htmlFor={`offering-kind-${index}`} value="Type" className={labelClass} />
                                                    <select
                                                        id={`offering-kind-${index}`}
                                                        className={inputClass}
                                                        value={offering.kind}
                                                        onChange={(event) => form.setData('offerings', form.data.offerings.map((item, itemIndex) => itemIndex === index ? { ...item, kind: event.target.value as 'product' | 'service' | 'other' } : item))}
                                                    >
                                                        <option value="product">Product</option>
                                                        <option value="service">Service</option>
                                                        <option value="other">Other</option>
                                                    </select>
                                                </div>
                                                <div className="min-w-0 flex-1">
                                                    <InputLabel htmlFor={`offering-name-${index}`} value={offering.kind === 'service' ? 'Service' : offering.kind === 'other' ? 'Other' : 'Product'} className={labelClass} />
                                                    <TextInput
                                                        id={`offering-name-${index}`}
                                                        maxLength={255}
                                                        value={offering.name}
                                                        className={inputClass}
                                                        onChange={(event) => form.setData('offerings', form.data.offerings.map((item, itemIndex) => itemIndex === index ? { ...item, name: event.target.value } : item))}
                                                    />
                                                    <InputError message={errors[`offerings.${index}.name`] || errors[`offerings.${index}.kind`]} />
                                                </div>
                                                <Button type="button" variant="outline" className="h-11" onClick={() => form.setData('offerings', form.data.offerings.filter((_, itemIndex) => itemIndex !== index))}>
                                                    <Trash2Icon className="size-4" />
                                                    Remove
                                                </Button>
                                            </div>
                                        ))}
                                    </div>
                                </FormSection>
                            ) : null}
                            <FormSection title="Notes" icon={NotebookPenIcon} tone="violet">
                            <div className="space-y-2">
                                <InputLabel htmlFor="contact-notes" value="Notes (optional)" className={labelClass} />
                                <textarea id="contact-notes" className={`${inputClass} min-h-24 py-3`} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                                <InputError message={errors.notes} />
                            </div>
                            <InputError message={errors.is_active} />
                            </FormSection>
                        </form>
            </div>
        </AuthenticatedLayout>
    );
}
