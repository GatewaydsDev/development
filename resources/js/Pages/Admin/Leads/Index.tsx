import ActionHint from '@/Components/ActionHint';
import { EntityMark, ManagementCard, ManagementHeader, ManagementPage, managementCell, managementHeadCell } from '@/Components/ManagementIndex';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import PaginationNav, { type Paginator } from '@/Components/PaginationNav';
import { Button } from '@/Components/ui/button';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { EyeIcon, PencilIcon, PlusIcon, SearchIcon, Trash2Icon } from 'lucide-react';
import { FormEvent, useState } from 'react';

type Choice = { value: string; label: string };

type LeadRow = {
    uuid: string;
    sender_name?: string | null;
    company_name?: string | null;
    contact_name?: string | null;
    phone?: string | null;
    job_name?: string | null;
    status: string;
    status_label: string;
    received_on: string;
    project_name?: string | null;
    project_uuid?: string | null;
};

type Props = {
    filters: { search?: string; status?: string };
    statuses: Choice[];
    leads: Paginator & { data: LeadRow[] };
};

function clip(value?: string | null): string {
    return value?.trim() ? value : '—';
}

function Detail({ value }: { value?: string | null }) {
    const text = value?.trim() ?? '';

    return (
        <p className="truncate text-xs leading-4 text-muted-foreground" title={text || undefined}>
            {text || '—'}
        </p>
    );
}

function received(value: string): string {
    if (!value) {
        return '';
    }

    const [year, month, day] = value.split('-').map(Number);
    if (!year || !month || !day) {
        return value;
    }

    return new Date(year, month - 1, day).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

export default function Index({ filters, statuses, leads }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [pendingDelete, setPendingDelete] = useState<LeadRow | null>(null);
    const status = filters.status ?? '';

    const visit = (next: { search?: string; status?: string }) => {
        router.get(route('admin.leads.index'), {
            search: next.search ?? search,
            status: next.status ?? status,
        }, { only: ['leads', 'filters'], preserveState: true, preserveScroll: true, replace: true });
    };

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        visit({ search });
    };

    return (
        <AuthenticatedLayout
            header={(
                <ManagementHeader
                    section="Work"
                    title="Leads"
                    action={(
                        <Button asChild variant="create">
                            <Link href={route('admin.leads.create')}>
                                <PlusIcon className="size-4" />
                                Add new
                            </Link>
                        </Button>
                    )}
                />
            )}
        >
            <Head title="Leads" />
            <ManagementPage>
                    <ManagementCard
                        title="Leads"
                        description="Search, review, and update leads as they arrive."
                        toolbar={(
                            <form onSubmit={submitSearch} className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                                <ListSearchInput value={search} onChange={setSearch} placeholder="Search sender, company, contact, or job" className="min-w-0 flex-1" />
                                <Button type="submit" variant="outline" className={listSearchButtonClassName}>
                                    <SearchIcon className="size-4" />
                                    Search
                                </Button>
                            </form>
                        )}
                    >
                        <div className="space-y-3">
                            <div className="flex flex-wrap gap-1.5">
                                <button
                                    type="button"
                                    className={status === '' ? 'rounded-full bg-foreground px-2.5 py-1 text-xs text-background' : 'rounded-full border px-2.5 py-1 text-xs text-muted-foreground'}
                                    onClick={() => visit({ status: '' })}
                                >
                                    All
                                </button>
                                {statuses.map((item) => (
                                    <button
                                        key={item.value}
                                        type="button"
                                        className={status === item.value ? 'rounded-full bg-foreground px-2.5 py-1 text-xs text-background' : 'rounded-full border px-2.5 py-1 text-xs text-muted-foreground'}
                                        onClick={() => visit({ status: item.value })}
                                    >
                                        {item.label}
                                    </button>
                                ))}
                            </div>
                            <div className="divide-y overflow-hidden rounded-md border bg-background lg:hidden">
                                {leads.data.length === 0 ? (
                                    <p className="px-3 py-6 text-center text-sm text-muted-foreground">No leads yet.</p>
                                ) : leads.data.map((lead) => (
                                    <article key={lead.uuid} className="space-y-1 px-3 py-2.5">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium">{lead.sender_name || 'No sender'}</p>
                                                <Detail value={lead.company_name} />
                                            </div>
                                            <div className="flex shrink-0">
                                                <Button variant="ghost" size="icon" asChild>
                                                    <Link href={route('admin.leads.show', lead.uuid)} aria-label="View"><EyeIcon className="size-4" /></Link>
                                                </Button>
                                                <Button variant="ghost" size="icon" asChild>
                                                    <Link href={route('admin.leads.edit', lead.uuid)} aria-label="Edit"><PencilIcon className="size-4" /></Link>
                                                </Button>
                                                <Button variant="ghost" size="icon" aria-label="Remove" onClick={() => setPendingDelete(lead)}>
                                                    <Trash2Icon className="size-4" />
                                                </Button>
                                            </div>
                                        </div>
                                        <div className="grid grid-cols-2 gap-x-3">
                                            <div className="min-w-0">
                                                <p className="truncate text-sm">{clip(lead.job_name)}</p>
                                                {lead.project_uuid ? (
                                                    <Link href={route('admin.projects.show', lead.project_uuid)} className="block truncate text-xs leading-4 text-muted-foreground underline-offset-4 hover:underline" title={lead.project_name || undefined}>{clip(lead.project_name)}</Link>
                                                ) : (
                                                    <Detail value={lead.project_name} />
                                                )}
                                            </div>
                                            <div className="min-w-0">
                                                <p className="truncate text-sm">{clip(lead.contact_name)}</p>
                                                <Detail value={lead.phone} />
                                            </div>
                                        </div>
                                        <p className="text-xs text-muted-foreground">{received(lead.received_on) || '—'} · {lead.status_label}</p>
                                    </article>
                                ))}
                            </div>
                            <div className="hidden lg:block">
                                <table className="w-full table-fixed text-sm">
                                    <colgroup>
                                        <col className="w-[9rem]" />
                                        <col />
                                        <col />
                                        <col className="w-[22%]" />
                                        <col className="w-[6.75rem]" />
                                    </colgroup>
                                    <thead>
                                        <tr className="border-b text-left">
                                            <th className={managementHeadCell}>Received</th>
                                            <th className={managementHeadCell}>Sent by</th>
                                            <th className={managementHeadCell}>Job</th>
                                            <th className={managementHeadCell}>Contact</th>
                                            <th className={`${managementHeadCell} text-right`}>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {leads.data.length === 0 ? (
                                            <tr>
                                                <td colSpan={5} className="px-2 py-8 text-center text-muted-foreground">No leads yet.</td>
                                            </tr>
                                        ) : leads.data.map((lead) => (
                                            <tr key={lead.uuid}>
                                                <td className={managementCell}>
                                                    <p className="truncate">{received(lead.received_on) || '—'}</p>
                                                    <p className="truncate text-xs leading-4 text-muted-foreground" title={lead.status_label}>{lead.status_label}</p>
                                                </td>
                                                <td className={managementCell}>
                                                    <EntityMark name={clip(lead.sender_name)} subtitle={clip(lead.company_name)} seed={lead.uuid.length} />
                                                </td>
                                                <td className={`${managementCell} max-w-0`}>
                                                    <p className="truncate" title={lead.job_name || undefined}>{clip(lead.job_name)}</p>
                                                    {lead.project_uuid ? (
                                                        <Link href={route('admin.projects.show', lead.project_uuid)} className="block truncate text-xs leading-4 text-muted-foreground underline-offset-4 hover:underline" title={lead.project_name || undefined}>{clip(lead.project_name)}</Link>
                                                    ) : (
                                                        <Detail value={lead.project_name} />
                                                    )}
                                                </td>
                                                <td className={`${managementCell} max-w-0`}>
                                                    <p className="truncate" title={lead.contact_name || undefined}>{clip(lead.contact_name)}</p>
                                                    <Detail value={lead.phone} />
                                                </td>
                                                <td className={`${managementCell} whitespace-nowrap`}>
                                                    <div className="flex justify-end">
                                                        <ActionHint hint="View">
                                                            <Button variant="ghost" size="icon" asChild>
                                                                <Link href={route('admin.leads.show', lead.uuid)}><EyeIcon className="size-4" /></Link>
                                                            </Button>
                                                        </ActionHint>
                                                        <ActionHint hint="Edit">
                                                            <Button variant="ghost" size="icon" asChild>
                                                                <Link href={route('admin.leads.edit', lead.uuid)}><PencilIcon className="size-4" /></Link>
                                                            </Button>
                                                        </ActionHint>
                                                        <ActionHint hint="Remove">
                                                            <Button variant="ghost" size="icon" onClick={() => setPendingDelete(lead)}>
                                                                <Trash2Icon className="size-4" />
                                                            </Button>
                                                        </ActionHint>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <PaginationNav paginator={leads} itemLabel="leads" />
                        </div>
                    </ManagementCard>
            </ManagementPage>
            <AlertDialog open={pendingDelete !== null} onOpenChange={(open) => { if (!open) setPendingDelete(null); }}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove this lead?</AlertDialogTitle>
                        <AlertDialogDescription>
                            {pendingDelete?.sender_name || 'This lead'} will be removed from the lead list.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>No, keep it</AlertDialogCancel>
                        <AlertDialogAction
                            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                            onClick={() => {
                                if (pendingDelete) {
                                    router.delete(route('admin.leads.destroy', pendingDelete.uuid));
                                }
                                setPendingDelete(null);
                            }}
                        >
                            Yes, remove
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
