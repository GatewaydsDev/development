import PaginationNav, { type Paginator } from '@/Components/PaginationNav';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import CreateContactButton from '@/Components/ContactDirectory/CreateContactButton';
import RecordActionLink from '@/Components/ContactDirectory/RecordActionLink';
import { formatPhoneDisplay } from '@/lib/phoneFormatting';
import { BuildingIcon, ChevronDownIcon, MailIcon, PhoneIcon, SearchIcon, UserRoundIcon } from 'lucide-react';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import { Link, router } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { Fragment } from 'react';
import { useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import SimpleSelect from '@/Components/ContactDirectory/SimpleSelect';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { cn } from '@/lib/utils';
import { type PageProps } from '@/types';

type ContactDirectoryUser = {
    id: number;
    name: string;
};

type ContactDirectoryContact = {
    id: number;
    uuid: string;
    first_name: string;
    last_name: string | null;
    job_title: string | null;
    contact_type: string;
    supplier_name?: string | null;
    website?: string | null;
    is_active: boolean;
    company?: { id: number; name: string } | null;
    owner?: { id: number; name: string } | null;
    primary_phone?: {
        country?: string | null;
        phone_number: string;
        extension: string | null;
        label: string;
    } | null;
    primary_email?: { email_address: string; label: string } | null;
    phone_numbers?: {
        id: number;
        country?: string | null;
        phone_number: string;
        extension: string | null;
        label: string;
        is_primary: boolean;
    }[];
    email_addresses?: {
        id: number;
        email_address: string;
        label: string;
        is_primary: boolean;
    }[];
    offerings?: { id: number; kind: string; name: string }[];
    pending_follow_ups_count: number;
    last_activity_at: string | null;
    next_follow_up_at: string | null;
};

type Paginated<T> = Paginator & { data: T[] };

type IndexProps = PageProps & {
    filters: {
        search?: string;
        contact_type?: string;
        owner_id?: string;
        is_active?: string;
        overdue_follow_ups?: boolean;
    };
    contacts: Paginated<ContactDirectoryContact>;
    users: ContactDirectoryUser[];
    contactTypes?: { id: string; name: string }[];
};

const CONTACT_TYPE_LABELS: Record<string, string> = {
    supplier: 'Supplier',
    customer: 'Customer',
    subcontractor: 'Subcontractor',
    other: 'Other',
};

const OFFERING_LABELS: Record<string, string> = {
    product: 'Product',
    service: 'Service',
    other: 'Other',
};

function supplierDetail(value: ReactNode) {
    return value || '—';
}

function Collapse({ open, children }: { open: boolean; children: ReactNode }) {
    return (
        <div
            inert={!open}
            aria-hidden={!open}
            className={cn(
                'grid motion-safe:transition-[grid-template-rows,opacity] motion-safe:duration-300 motion-safe:ease-out',
                open ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0',
            )}
        >
            <div className="overflow-hidden">
                <div
                    className={cn(
                        'motion-safe:transition-transform motion-safe:duration-300 motion-safe:ease-out',
                        open ? 'translate-y-0' : '-translate-y-1',
                    )}
                >
                    {children}
                </div>
            </div>
        </div>
    );
}

function ExpandableRow({
    defaultOpen = false,
    children,
}: {
    defaultOpen?: boolean;
    children: (open: boolean, toggle: () => void) => ReactNode;
}) {
    const [open, setOpen] = useState(defaultOpen);

    return children(open, () => setOpen((value) => !value));
}

function ConnectedGroup({
    title,
    items,
    collapsible = false,
    after,
}: {
    title: string;
    items: { key: string; label: string; value: ReactNode }[];
    collapsible?: boolean;
    after?: ReactNode;
}) {
    const [open, setOpen] = useState(true);

    return (
        <div>
            <div className="relative py-4 pl-10">
                <span
                    aria-hidden="true"
                    className="absolute left-5 top-1/2 size-2 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-emerald-600 bg-card"
                />
                <span
                    aria-hidden="true"
                    className={cn(
                        'absolute bottom-0 left-5 top-1/2 border-l-2 border-emerald-600/55 motion-safe:transition-opacity motion-safe:duration-300',
                        open ? 'opacity-100' : 'opacity-0',
                    )}
                />
                <div className="flex items-center gap-3">
                    <p className="text-sm font-medium text-foreground">{title}</p>
                    {collapsible ? (
                        <ShowHideButton open={open} label={title} onClick={() => setOpen((value) => !value)} />
                    ) : null}
                </div>
            </div>
            <Collapse open={open}>
                <ul>
                    {items.map((item, index) => {
                        const isLast = index === items.length - 1 && !after;

                        return (
                            <li key={item.key} className="relative py-3.5 pl-12 sm:pl-14">
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'absolute left-5 top-0 border-l-2 border-emerald-600/55',
                                        isLast ? 'h-1/2' : 'h-full',
                                    )}
                                />
                                <span
                                    aria-hidden="true"
                                    className="absolute left-5 top-1/2 w-5 border-t-2 border-emerald-600/55 sm:w-7"
                                />
                                <span
                                    aria-hidden="true"
                                    className="absolute left-10 top-1/2 size-1.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-emerald-600/70 sm:left-12"
                                />
                                <div className="flex min-w-0 items-baseline gap-4 pr-4">
                                    <span className="w-44 shrink-0 text-sm text-muted-foreground">{item.label}</span>
                                    <span className="min-w-0 text-sm text-foreground">{item.value}</span>
                                </div>
                            </li>
                        );
                    })}
                    {after ? <li>{after}</li> : null}
                </ul>
            </Collapse>
        </div>
    );
}

function ShowHideButton({ open, onClick, label }: { open: boolean; onClick: () => void; label: string }) {
    return (
        <button
            type="button"
            className="inline-flex size-7 items-center justify-center rounded-md text-emerald-700 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950"
            aria-expanded={open}
            aria-label={open ? `Hide ${label}` : `Show ${label}`}
            onClick={onClick}
        >
            <ChevronDownIcon className={cn('size-4 transition-transform duration-300 ease-out motion-reduce:transition-none', open && 'rotate-180')} />
        </button>
    );
}

function ContactMethodsSection({ contact, startOpen = false }: { contact: ContactDirectoryContact; startOpen?: boolean }) {
    const [open, setOpen] = useState(startOpen);

    return (
        <div>
            <div className="relative py-3.5 pl-12 sm:pl-14">
                <span
                    aria-hidden="true"
                    className="absolute left-5 top-0 h-1/2 border-l-2 border-emerald-600/55"
                />
                <span
                    aria-hidden="true"
                    className="absolute left-5 top-1/2 w-5 border-t-2 border-emerald-600/55 sm:w-7"
                />
                <span
                    aria-hidden="true"
                    className="absolute left-10 top-1/2 size-1.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-emerald-600/70 sm:left-12"
                />
                <div className="flex items-center gap-3">
                    <p className="text-sm font-medium text-foreground">Phone(s) / Email(s) Contacts</p>
                    <ShowHideButton
                        open={open}
                        label="phone numbers and email addresses"
                        onClick={() => setOpen((value) => !value)}
                    />
                </div>
            </div>
            <Collapse open={open}>
                <div className="pb-2 pl-12 pr-4 sm:pl-14">
                    <ContactMethodsTable contact={contact} />
                </div>
            </Collapse>
        </div>
    );
}

function ContactMethodsTable({ contact }: { contact: ContactDirectoryContact }) {
    const phones = [...(contact.phone_numbers ?? [])].sort((left, right) => Number(right.is_primary) - Number(left.is_primary));
    const emails = [...(contact.email_addresses ?? [])].sort((left, right) => Number(right.is_primary) - Number(left.is_primary));

    if (phones.length === 0 && emails.length === 0) {
        return <p className="text-sm text-muted-foreground">No phone numbers or email addresses.</p>;
    }

    return (
        <table className="w-full min-w-[24rem] text-sm">
            <thead className="text-left text-xs text-muted-foreground">
                <tr>
                    <th className="px-3 py-2 font-medium">Type</th>
                    <th className="px-3 py-2 font-medium">Label</th>
                    <th className="px-3 py-2 font-medium">Value</th>
                    <th className="px-3 py-2 font-medium">Primary</th>
                </tr>
            </thead>
            <tbody>
                {phones.map((phone) => (
                    <tr key={`phone-${phone.id}`}>
                        <td className="px-3 py-2 text-muted-foreground">Phone</td>
                        <td className="px-3 py-2">{phone.label || '—'}</td>
                        <td className="px-3 py-2">
                            <a href={`tel:${phone.phone_number}`} className="underline-offset-4 hover:underline">
                                {formatPhoneDisplay(phone.phone_number, phone.country)}
                                {phone.extension ? ` x${phone.extension}` : ''}
                            </a>
                        </td>
                        <td className="px-3 py-2">{phone.is_primary ? 'Yes' : '—'}</td>
                    </tr>
                ))}
                {emails.map((email) => (
                    <tr key={`email-${email.id}`}>
                        <td className="px-3 py-2 text-muted-foreground">Email</td>
                        <td className="px-3 py-2">{email.label || '—'}</td>
                        <td className="px-3 py-2">
                            <a href={`mailto:${email.email_address}`} className="underline-offset-4 hover:underline">
                                {email.email_address}
                            </a>
                        </td>
                        <td className="px-3 py-2">{email.is_primary ? 'Yes' : '—'}</td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

function SupplierDetails({ contact }: { contact: ContactDirectoryContact }) {
    const offerings = contact.offerings ?? [];

    return (
        <div className="grid gap-x-10 gap-y-4 text-sm text-foreground lg:grid-cols-2">
            <ConnectedGroup
                title="Supplier information"
                collapsible
                items={[
                    {
                        key: 'website',
                        label: 'Website',
                        value: contact.website ? (
                            <a href={contact.website} className="underline-offset-4 hover:underline" target="_blank" rel="noreferrer">
                                {contact.website}
                            </a>
                        ) : '—',
                    },
                    ...(offerings.length > 0
                        ? offerings.map((offering) => ({
                            key: `offering-${offering.id}`,
                            label: OFFERING_LABELS[offering.kind] ?? offering.kind,
                            value: offering.name,
                        }))
                        : [{ key: 'offerings', label: 'Products and services', value: '—' }]),
                ]}
            />
            <ConnectedGroup
                title="Contact information"
                items={[
                    { key: 'name', label: 'Name', value: supplierDetail([contact.first_name, contact.last_name].filter(Boolean).join(' ')) },
                    { key: 'job_title', label: 'Job title', value: supplierDetail(contact.job_title) },
                    { key: 'owner', label: 'Owner', value: supplierDetail(contact.owner?.name) },
                ]}
                after={<ContactMethodsSection contact={contact} />}
            />
        </div>
    );
}

const CONTACT_TYPE_STYLES: Record<string, string> = {
    supplier: 'border-sky-200 bg-sky-100 text-sky-800 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-200',
    customer: 'border-emerald-200 bg-emerald-100 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    subcontractor: 'border-amber-200 bg-amber-100 text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200',
    other: 'border-violet-200 bg-violet-100 text-violet-800 dark:border-violet-800 dark:bg-violet-950 dark:text-violet-200',
};

export default function ContactsIndex({ filters, contacts, users, contactTypes = [], auth }: IndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();

        router.get(
            route('contact-directory.contacts.index'),
            { search },
            { preserveState: true, replace: true },
        );
    };

    const applyFilter = (key: string, value: string | boolean) => {
        router.get(
            route('contact-directory.contacts.index'),
            {
                ...filters,
                [key]: value === '' ? undefined : value,
            },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AuthenticatedLayout
            fullWidth
            stickyTitle="Contacts"
            header={<div className="flex flex-wrap items-start justify-between gap-3"><div>
                <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">Contacts</h2>
                <p className="mt-1 text-sm text-muted-foreground">Add a contact, then schedule their next follow-up.</p>
            </div><CreateContactButton /></div>}
        >
            <div className="space-y-6 px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
                <form onSubmit={submitSearch} className="flex flex-wrap items-end gap-3 rounded-lg border border-sky-200 bg-sky-50/70 p-4 dark:border-sky-900 dark:bg-sky-950/30">
                    <ListSearchInput
                        value={search}
                        onChange={setSearch}
                        onClear={() => {
                            const next = { ...filters, search: '' };
                            router.get(route('contact-directory.contacts.index'), next, { preserveState: true, replace: true });
                        }}
                        placeholder="Search by name, company, email or phone"
                        ariaLabel="Search contacts"
                    />
                    <SimpleSelect
                        label="Contact type"
                        value={filters.contact_type ?? ''}
                        options={(contactTypes.length > 0 ? contactTypes : Object.entries(CONTACT_TYPE_LABELS).map(([id, name]) => ({ id, name }))).map((type) => ({
                            value: String(type.id),
                            label: type.name,
                        }))}
                        placeholder="All contact types"
                        onChange={(value) => applyFilter('contact_type', value)}
                        className="w-[160px]"
                    />
                    <SimpleSelect
                        label="Owner"
                        value={filters.owner_id ?? ''}
                        options={users.map((user) => ({
                            value: String(user.id),
                            label: user.name,
                        }))}
                        placeholder="All owners"
                        onChange={(value) => applyFilter('owner_id', value)}
                        className="w-[180px]"
                    />
                    <SimpleSelect
                        label="Active status"
                        value={filters.is_active ?? ''}
                        options={[
                            { value: '1', label: 'Active only' },
                            { value: '0', label: 'Inactive only' },
                        ]}
                        placeholder="All statuses"
                        onChange={(value) => applyFilter('is_active', value)}
                        className="w-[150px]"
                    />
                    <Button type="submit" className={`${listSearchButtonClassName} bg-emerald-600 text-white hover:bg-emerald-700`}><SearchIcon className="size-4" aria-hidden="true" />Search</Button>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            applyFilter(
                                'overdue_follow_ups',
                                filters.overdue_follow_ups ? '' : '1',
                            )
                        }
                    >
                        {filters.overdue_follow_ups
                            ? 'Clear overdue filter'
                            : 'Overdue follow-ups'}
                    </Button>
                </form>

                <div className="w-full rounded-lg border border-emerald-200 bg-background shadow-sm dark:border-emerald-900">
                    <Table containerClassName="max-h-[calc(100dvh-15rem)]">
                        <TableHeader>
                            <TableRow className="border-emerald-200 bg-emerald-50 hover:bg-emerald-50 dark:border-emerald-900 dark:bg-emerald-950 dark:hover:bg-emerald-950 [&>th]:sticky [&>th]:top-0 [&>th]:z-20 [&>th]:border-b [&>th]:border-emerald-200 [&>th]:bg-emerald-50 [&>th]:font-semibold [&>th]:text-emerald-800 dark:[&>th]:border-emerald-900 dark:[&>th]:bg-emerald-950 dark:[&>th]:text-emerald-200">
                                <TableHead>Name</TableHead>
                                <TableHead>Type</TableHead>
                                <TableHead>Company</TableHead>
                                <TableHead>Primary email</TableHead>
                                <TableHead>Primary phone</TableHead>
                                <TableHead>Owner</TableHead>
                                <TableHead>Last activity</TableHead>
                                <TableHead>Next follow-up</TableHead>
                                <TableHead className="text-right">Actions</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {contacts.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={9}
                                        className="px-4 py-10 text-center text-sm text-muted-foreground"
                                    >
                                        No contacts yet. Create a supplier company and contact
                                        to start logging quotes and follow-ups.
                                    </TableCell>
                                </TableRow>
                            )}
                            {contacts.data.map((contact) => {
                                const isSupplier = contact.contact_type === 'supplier';
                                const personName = `${contact.first_name} ${contact.last_name ?? ''}`.trim();
                                const supplierName = contact.supplier_name?.trim() || personName;
                                const typeLabel = contactTypes.find((type) => String(type.id) === contact.contact_type)?.name
                                    ?? CONTACT_TYPE_LABELS[contact.contact_type]
                                    ?? contact.contact_type;
                                const actions = (
                                    <div className="flex justify-end gap-1">
                                        <RecordActionLink href={route('contact-directory.contacts.show', contact.uuid)} label={`View ${personName}`} action="view" />
                                        {auth.can.manageContactsDirectory && <RecordActionLink href={route('contact-directory.contacts.edit', contact.uuid)} label={`Edit ${personName}`} action="edit" />}
                                    </div>
                                );

                                if (isSupplier) {
                                    return (
                                        <ExpandableRow key={contact.id} defaultOpen>
                                            {(open, toggle) => (
                                        <TableRow className="hover:bg-transparent">
                                            <TableCell colSpan={9} className="p-0">
                                                <div className="px-5 py-5">
                                                    <div className="flex flex-wrap items-center justify-between gap-4">
                                                        <div className="flex min-w-0 flex-wrap items-center gap-3">
                                                            <Link
                                                                href={route('contact-directory.contacts.show', contact.uuid)}
                                                                className="inline-flex items-center gap-2 text-base font-semibold text-foreground underline-offset-4 hover:underline"
                                                            >
                                                                <UserRoundIcon className="size-4 text-emerald-600 dark:text-emerald-300" aria-hidden="true" />
                                                                {supplierName}
                                                            </Link>
                                                            <Badge variant="outline" className={CONTACT_TYPE_STYLES[contact.contact_type] ?? CONTACT_TYPE_STYLES.other}>
                                                                {typeLabel}
                                                            </Badge>
                                                            <ShowHideButton open={open} label="supplier details" onClick={toggle} />
                                                        </div>
                                                        <div className="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm text-muted-foreground">
                                                            <span>
                                                                Last activity{' '}
                                                                <span className="text-foreground">
                                                                    {contact.last_activity_at
                                                                        ? new Date(contact.last_activity_at).toLocaleString([], {
                                                                            month: 'short',
                                                                            day: 'numeric',
                                                                            year: 'numeric',
                                                                            hour: 'numeric',
                                                                            minute: '2-digit',
                                                                        })
                                                                        : '—'}
                                                                </span>
                                                            </span>
                                                            <span>
                                                                Next follow-up{' '}
                                                                <span
                                                                    className={cn(
                                                                        'text-foreground',
                                                                        contact.next_follow_up_at && new Date(contact.next_follow_up_at) < new Date() && 'font-semibold text-destructive',
                                                                    )}
                                                                >
                                                                    {contact.next_follow_up_at
                                                                        ? new Date(contact.next_follow_up_at).toLocaleString([], {
                                                                            month: 'short',
                                                                            day: 'numeric',
                                                                            hour: 'numeric',
                                                                            minute: '2-digit',
                                                                        })
                                                                        : '—'}
                                                                </span>
                                                            </span>
                                                            {actions}
                                                        </div>
                                                    </div>
                                                    <Collapse open={open}>
                                                        <div className="mt-4">
                                                            <SupplierDetails contact={contact} />
                                                        </div>
                                                    </Collapse>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                            )}
                                        </ExpandableRow>
                                    );
                                }

                                return (
                                <ExpandableRow key={contact.id}>
                                {(open, toggle) => (
                                <Fragment>
                                <TableRow>
                                    <TableCell className="font-medium">
                                        <Link
                                            href={route('contact-directory.contacts.show', contact.uuid)}
                                            className="inline-flex items-center gap-2 text-foreground underline-offset-4 hover:underline"
                                        >
                                            <UserRoundIcon className="size-4 text-emerald-600 dark:text-emerald-300" aria-hidden="true" />
                                            {personName}
                                        </Link>
                                        {contact.job_title && (
                                            <div className="text-xs text-muted-foreground">
                                                {contact.job_title}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <Badge variant="outline" className={CONTACT_TYPE_STYLES[contact.contact_type] ?? CONTACT_TYPE_STYLES.other}>
                                            {typeLabel}
                                        </Badge>
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {contact.company?.name ? (
                                            <span className="inline-flex items-center gap-1.5">
                                                <BuildingIcon className="size-4 text-amber-600 dark:text-amber-300" aria-hidden="true" />
                                                {contact.company.name}
                                            </span>
                                        ) : '—'}
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {contact.primary_email ? (
                                            <a
                                                href={`mailto:${contact.primary_email.email_address}`}
                                                className="inline-flex items-center gap-1.5 text-foreground underline-offset-4 hover:underline"
                                            >
                                                <MailIcon className="size-4 text-sky-600 dark:text-sky-300" aria-hidden="true" />
                                                {contact.primary_email.email_address}
                                            </a>
                                        ) : (
                                            '—'
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {contact.primary_phone ? (
                                            <a
                                                href={`tel:${contact.primary_phone.phone_number}`}
                                                className="inline-flex items-center gap-1.5 text-foreground underline-offset-4 hover:underline"
                                            >
                                                <PhoneIcon className="size-4 text-violet-600 dark:text-violet-300" aria-hidden="true" />
                                                {formatPhoneDisplay(contact.primary_phone.phone_number, contact.primary_phone.country)}
                                                {contact.primary_phone.extension
                                                    ? ` x${contact.primary_phone.extension}`
                                                    : ''}
                                            </a>
                                        ) : (
                                            '—'
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {contact.owner?.name ?? '—'}
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {contact.last_activity_at
                                            ? new Date(contact.last_activity_at).toLocaleString(
                                                  [],
                                                  {
                                                      month: 'short',
                                                      day: 'numeric',
                                                      year: 'numeric',
                                                      hour: 'numeric',
                                                      minute: '2-digit',
                                                  },
                                              )
                                            : '—'}
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {contact.next_follow_up_at ? (
                                            <span
                                                className={cn(
                                                    new Date(contact.next_follow_up_at) <
                                                        new Date() &&
                                                        'font-semibold text-destructive',
                                                )}
                                            >
                                                {new Date(contact.next_follow_up_at).toLocaleString(
                                                    [],
                                                    {
                                                        month: 'short',
                                                        day: 'numeric',
                                                        hour: 'numeric',
                                                        minute: '2-digit',
                                                    },
                                                )}
                                            </span>
                                        ) : (
                                            '—'
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <div className="flex items-center justify-end gap-3">
                                            <ShowHideButton open={open} label="phone numbers and email addresses" onClick={toggle} />
                                            {actions}
                                        </div>
                                    </TableCell>
                                </TableRow>
                                <TableRow className={cn('hover:bg-transparent', !open && 'border-0')}>
                                    <TableCell colSpan={9} className="p-0">
                                        <Collapse open={open}>
                                            <div className="bg-muted/20 px-6 py-3">
                                                <ContactMethodsSection contact={contact} startOpen />
                                            </div>
                                        </Collapse>
                                    </TableCell>
                                </TableRow>
                                </Fragment>
                                )}
                                </ExpandableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                </div>

                <PaginationNav paginator={contacts} itemLabel="contacts" />
            </div>
        </AuthenticatedLayout>
    );
}
