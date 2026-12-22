import { ManagementHeader } from '@/Components/ManagementIndex';
import PaginationNav, { type Paginator } from '@/Components/PaginationNav';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import { Link, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import SimpleSelect from '@/Components/ContactDirectory/SimpleSelect';
import { BuildingIcon, CheckCircle2Icon, HandshakeIcon, MailIcon, MapPinIcon, PhoneIcon, PlusIcon, SearchIcon, UsersIcon, BanIcon } from 'lucide-react';
import RecordActionLink from '@/Components/ContactDirectory/RecordActionLink';
import { formatPhoneDisplay } from '@/lib/phoneFormatting';
import { formatAddress } from '@/lib/addressFormatting';
import { NdaBadge } from '@/Components/NdaFields';
import type { PageProps } from '@/types';

type Company = {
    id: number;
    uuid: string;
    name: string;
    website: string | null;
    address_line_1?: string | null;
    address_line_2?: string | null;
    city: string | null;
    state: string | null;
    postal_code?: string | null;
    country: string | null;
    headquarters?: { address_line_1?: string | null; address_line_2?: string | null; city: string | null; state: string | null; postal_code?: string | null; country: string | null } | null;
    is_active: boolean;
    is_client?: boolean;
    company_type?: string | null;
    is_nda?: boolean;
    contacts_count: number;
    primary_phone?: { phone_number: string; extension: string | null; country?: string | null } | null;
    primary_email?: { email_address: string } | null;
    employees?: { name: string; email: string; level_name: string | null; skills?: string[] }[];
};

type Paginated<T> = Paginator & { data: T[] };

type Props = PageProps<{
    filters: { search?: string; is_active?: string };
    companies: Paginated<Company>;
}>;

export default function CompaniesIndex({ filters, companies, auth }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');

    const applyFilters = (updates: Record<string, string | undefined>) => {
        router.get(
            route('contact-directory.companies.index'),
            { ...filters, ...updates },
            { preserveState: true, replace: true },
        );
    };

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        applyFilters({ search });
    };

    return (
        <AuthenticatedLayout fullWidth header={(
            <ManagementHeader
                section="Contacts & follow-ups"
                title="Companies"
                action={auth.can.manageContactsDirectory ? (
                    <Button asChild variant="create">
                        <Link href={route('contact-directory.companies.create')}><PlusIcon className="size-4" aria-hidden="true" />Add new</Link>
                    </Button>
                ) : null}
            />
        )}>
            <div className="space-y-6 px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
                <form onSubmit={submitSearch} className="flex flex-wrap items-end gap-3 rounded-lg border border-sky-200 bg-sky-50/70 p-4 dark:border-sky-900 dark:bg-sky-950/30">
                    <ListSearchInput
                        value={search}
                        onChange={setSearch}
                        onClear={() => applyFilters({ search: '' })}
                        placeholder="Search companies, phone numbers or emails"
                        ariaLabel="Search companies"
                    />
                    <SimpleSelect
                        label="Active status"
                        value={filters.is_active ?? ''}
                        options={[
                            { value: '1', label: 'Active only' },
                            { value: '0', label: 'Inactive only' },
                        ]}
                        placeholder="All statuses"
                        onChange={(value) => applyFilters({ is_active: value })}
                        className="w-[170px]"
                    />
                    <Button type="submit" className={`${listSearchButtonClassName} bg-emerald-600 text-white hover:bg-emerald-700`}><SearchIcon className="size-4" aria-hidden="true" />Search</Button>
                </form>

                <div className="overflow-hidden rounded-lg border border-emerald-200 bg-card dark:border-emerald-900">
                    <div className="flex items-center justify-between gap-2 border-b border-emerald-200 bg-emerald-50 px-4 py-3 dark:border-emerald-900 dark:bg-emerald-950/40">
                        <h3 className="flex items-center gap-2 text-sm font-semibold text-emerald-800 dark:text-emerald-200">
                            <BuildingIcon className="size-4" aria-hidden="true" />
                            Companies
                        </h3>
                        <span className="text-xs text-emerald-800 dark:text-emerald-300">{companies.total} total</span>
                    </div>

                    {companies.data.length === 0 ? (
                        <p className="px-4 py-10 text-center text-sm text-muted-foreground">
                            No companies match these filters.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            <li className="hidden grid-cols-[minmax(0,1.8fr)_5.5rem_6.5rem_minmax(0,1.3fr)_minmax(0,1.2fr)_minmax(0,1.4fr)_6rem_7rem] gap-4 bg-muted/40 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground lg:grid">
                                <span>Company</span>
                                <span>Type</span>
                                <span>Status</span>
                                <span>Headquarters</span>
                                <span>Phone</span>
                                <span>Email</span>
                                <span>Contacts</span>
                                <span className="text-right">Actions</span>
                            </li>
                            {companies.data.map((company) => {
                                const place = company.headquarters ?? company;
                                const location = formatAddress(place);
                                const phone = company.primary_phone;
                                const isClient = Boolean(company.is_client || company.company_type === 'client');
                                const employees = company.employees ?? [];

                                return (
                                    <li
                                        key={company.id}
                                        className="grid min-w-0 items-start gap-x-4 gap-y-2 px-4 py-3 hover:bg-emerald-50/40 dark:hover:bg-emerald-950/20"
                                    >
                                        <div className="grid min-w-0 items-start gap-x-4 gap-y-2 [overflow-wrap:anywhere] lg:col-span-full lg:grid-cols-[minmax(0,1.8fr)_5.5rem_6.5rem_minmax(0,1.3fr)_minmax(0,1.2fr)_minmax(0,1.4fr)_6rem_7rem]">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Link
                                                    href={route('contact-directory.companies.show', company.uuid)}
                                                    className="inline-flex items-center gap-1.5 text-sm font-semibold text-foreground underline-offset-4 hover:underline"
                                                >
                                                    {isClient ? (
                                                        <HandshakeIcon className="size-4 shrink-0 text-amber-600 dark:text-amber-300" aria-hidden="true" />
                                                    ) : (
                                                        <BuildingIcon className="size-4 shrink-0 text-emerald-600 dark:text-emerald-300" aria-hidden="true" />
                                                    )}
                                                    {company.name}
                                                </Link>
                                                {company.is_nda ? <NdaBadge /> : null}
                                            </div>
                                            {company.website && (
                                                <p className="mt-0.5 truncate text-xs text-muted-foreground">{company.website}</p>
                                            )}
                                        </div>
                                        <div>
                                            <Badge
                                                variant={isClient ? 'warning' : 'success'}
                                                className={`h-4 gap-0.5 px-1.5 text-[10px] leading-none ${isClient ? 'bg-amber-500 text-white dark:bg-amber-400 dark:text-amber-950' : 'bg-emerald-600 text-white dark:bg-emerald-500 dark:text-emerald-950'}`}
                                            >
                                                {isClient ? (
                                                    <HandshakeIcon className="size-2.5" aria-hidden="true" />
                                                ) : (
                                                    <BuildingIcon className="size-2.5" aria-hidden="true" />
                                                )}
                                                {isClient ? 'Client' : 'Company'}
                                            </Badge>
                                        </div>
                                        <div>
                                            <Badge
                                                variant={company.is_active ? 'success' : 'destructive'}
                                                className="h-4 gap-0.5 px-1.5 text-[10px] leading-none"
                                            >
                                                {company.is_active ? (
                                                    <CheckCircle2Icon className="size-2.5" aria-hidden="true" />
                                                ) : (
                                                    <BanIcon className="size-2.5" aria-hidden="true" />
                                                )}
                                                {company.is_active ? 'Active' : 'Deactivated'}
                                            </Badge>
                                        </div>
                                        <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                                            <MapPinIcon className="size-3.5 shrink-0 text-sky-600 dark:text-sky-300" aria-hidden="true" />
                                            {location || '—'}
                                        </p>
                                        <div className="text-sm">
                                            {phone ? (
                                                <a className="flex items-center gap-1.5 text-muted-foreground hover:underline" href={`tel:${phone.phone_number}${phone.extension ? `;ext=${phone.extension}` : ''}`}>
                                                    <PhoneIcon className="size-3.5 shrink-0 text-emerald-600 dark:text-emerald-300" aria-hidden="true" />
                                                    {formatPhoneDisplay(phone.phone_number, phone.country)}{phone.extension ? ` ext. ${phone.extension}` : ''}
                                                </a>
                                            ) : (
                                                <span className="inline-flex items-center gap-1.5 text-muted-foreground">
                                                    <PhoneIcon className="size-3.5 shrink-0 text-emerald-600/50 dark:text-emerald-300/50" aria-hidden="true" />
                                                    —
                                                </span>
                                            )}
                                        </div>
                                        <div className="min-w-0 text-sm">
                                            {company.primary_email ? (
                                                <a className="flex items-center gap-1.5 break-all text-muted-foreground hover:underline" href={`mailto:${company.primary_email.email_address}`}>
                                                    <MailIcon className="size-3.5 shrink-0 text-violet-600 dark:text-violet-300" aria-hidden="true" />
                                                    {company.primary_email.email_address}
                                                </a>
                                            ) : (
                                                <span className="inline-flex items-center gap-1.5 text-muted-foreground">
                                                    <MailIcon className="size-3.5 shrink-0 text-violet-600/50 dark:text-violet-300/50" aria-hidden="true" />
                                                    —
                                                </span>
                                            )}
                                        </div>
                                        <div>
                                            <Badge variant="secondary" className="inline-flex items-center gap-1 bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200">
                                                <UsersIcon className="size-3" aria-hidden="true" />
                                                {company.contacts_count} contact{company.contacts_count === 1 ? '' : 's'}
                                            </Badge>
                                        </div>
                                        <div className="flex justify-start gap-2 lg:justify-end">
                                            <RecordActionLink href={route('contact-directory.companies.show', company.uuid)} label={`View ${company.name}`} action="view" />
                                            {auth.can.manageContactsDirectory && <RecordActionLink href={route('contact-directory.companies.edit', company.uuid)} label={`Edit ${company.name}`} action="edit" />}
                                        </div>
                                        </div>
                                        {isClient ? (
                                            <div className="min-w-0 lg:col-span-full">
                                                {employees.length > 0 ? (
                                                    <div className="overflow-x-auto rounded-md border border-sky-200 bg-sky-50/50 px-3 py-2 dark:border-sky-900 dark:bg-sky-950/20">
                                                        <p className="mb-1 flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-sky-800 dark:text-sky-200">
                                                            <UsersIcon className="size-3.5 shrink-0" aria-hidden="true" />
                                                            Employees
                                                        </p>
                                                        <table className="w-full min-w-[48rem] border-0 bg-transparent text-left text-sm">
                                                            <thead>
                                                                <tr className="border-0 bg-transparent text-xs uppercase tracking-wide text-muted-foreground">
                                                                    <th className="w-[22%] border-0 bg-transparent px-3 py-1.5 font-medium">Employee</th>
                                                                    <th className="w-[18%] border-0 bg-transparent px-3 py-1.5 font-medium">Level</th>
                                                                    <th className="w-[28%] border-0 bg-transparent px-3 py-1.5 font-medium">Username</th>
                                                                    <th className="border-0 bg-transparent px-3 py-1.5 font-medium">Skills</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                {employees.map((employee) => (
                                                                    <tr key={`${employee.email}-${employee.name}`} className="border-0 bg-transparent">
                                                                        <td className="border-0 bg-transparent px-3 py-1.5 text-foreground">{employee.name}</td>
                                                                        <td className="border-0 bg-transparent px-3 py-1.5 text-muted-foreground">{employee.level_name || '—'}</td>
                                                                        <td className="border-0 bg-transparent px-3 py-1.5 text-muted-foreground">{employee.email || '—'}</td>
                                                                        <td className="border-0 bg-transparent px-3 py-1.5 text-muted-foreground">
                                                                            {(employee.skills ?? []).length > 0
                                                                                ? (employee.skills ?? []).join(', ')
                                                                                : '—'}
                                                                        </td>
                                                                    </tr>
                                                                ))}
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1.5 text-sm text-muted-foreground">
                                                        <UsersIcon className="size-3.5 shrink-0 text-sky-600 dark:text-sky-300" aria-hidden="true" />
                                                        No employees
                                                    </span>
                                                )}
                                            </div>
                                        ) : null}
                                    </li>
                                );
                            })}
                        </ul>
                    )}

                    <div className="px-4 pb-1">
                        <PaginationNav paginator={companies} itemLabel="companies" />
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
