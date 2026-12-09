import ActionHint from '@/Components/ActionHint';
import FormSection from '@/Components/ContactDirectory/FormSection';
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
import { EyeIcon, PencilIcon, PlusIcon, SearchIcon, Trash2Icon, UserPlusIcon } from 'lucide-react';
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
        }, { preserveState: true, replace: true });
    };

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        visit({ search });
    };

    return (
        <AuthenticatedLayout
            stickyTitle="Leads"
            header={(
                <div>
                    <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:gap-2 sm:text-sm">
                        <span>Work</span>
                        <span>/</span>
                        <span className="text-foreground">Leads</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">Leads</h2>
                </div>
            )}
        >
            <Head title="Leads" />
            <div className="py-3 sm:py-6">
                <div className="mx-auto max-w-screen-2xl space-y-3 px-3 sm:space-y-4 sm:px-6 lg:px-8">
                    <FormSection
                        title="Leads received"
                        icon={UserPlusIcon}
                        tone="sky"
                        description="Record a lead when it arrives. Then send the introduction email and ask for the drawings and addendums."
                        action={(
                            <Button asChild className="w-full sm:w-auto">
                                <Link href={route('admin.leads.create')}>
                                    <PlusIcon className="size-4" />
                                    New lead
                                </Link>
                            </Button>
                        )}
                    >
                        <div className="space-y-3">
                            <form onSubmit={submitSearch} className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                <ListSearchInput value={search} onChange={setSearch} placeholder="Search sender, company, contact, or job" className="min-w-0 flex-1" />
                                <Button type="submit" className={listSearchButtonClassName}>
                                    <SearchIcon className="size-4" />
                                    Search
                                </Button>
                            </form>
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
                                                <p className="truncate text-xs text-muted-foreground">{lead.company_name || lead.contact_name || lead.job_name || 'No company yet'}</p>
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
                                        <p className="text-xs text-muted-foreground">{received(lead.received_on)} · {lead.status_label}</p>
                                    </article>
                                ))}
                            </div>
                            <div className="hidden lg:block">
                                <table className="w-full table-fixed text-sm">
                                    <colgroup>
                                        <col className="w-[8.25rem]" />
                                        <col />
                                        <col />
                                        <col className="w-[12%]" />
                                        <col className="w-[9rem]" />
                                        <col />
                                        <col className="w-[11.75rem]" />
                                        <col className="w-[12%]" />
                                        <col className="w-[6.75rem]" />
                                    </colgroup>
                                    <thead>
                                        <tr className="border-b text-left text-muted-foreground">
                                            <th className="whitespace-nowrap px-2 py-2 font-medium">Received</th>
                                            <th className="whitespace-nowrap px-2 py-2 font-medium">Sent by</th>
                                            <th className="whitespace-nowrap px-2 py-2 font-medium">Company</th>
                                            <th className="whitespace-nowrap px-2 py-2 font-medium">Contact</th>
                                            <th className="whitespace-nowrap px-2 py-2 font-medium">Phone</th>
                                            <th className="whitespace-nowrap px-2 py-2 font-medium">Job</th>
                                            <th className="whitespace-nowrap px-2 py-2 font-medium">Status</th>
                                            <th className="whitespace-nowrap px-2 py-2 font-medium">Project</th>
                                            <th className="whitespace-nowrap px-1 py-2 text-right font-medium">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {leads.data.length === 0 ? (
                                            <tr>
                                                <td colSpan={9} className="px-2 py-8 text-center text-muted-foreground">No leads yet.</td>
                                            </tr>
                                        ) : leads.data.map((lead) => (
                                            <tr key={lead.uuid} className="border-b last:border-0">
                                                <td className="overflow-hidden whitespace-nowrap px-2 py-2">{received(lead.received_on)}</td>
                                                <td className="max-w-0 px-2 py-2 font-medium">
                                                    <span className="block truncate" title={lead.sender_name || undefined}>{clip(lead.sender_name)}</span>
                                                </td>
                                                <td className="max-w-0 px-2 py-2 text-muted-foreground">
                                                    <span className="block truncate" title={lead.company_name || undefined}>{clip(lead.company_name)}</span>
                                                </td>
                                                <td className="max-w-0 px-2 py-2">
                                                    <span className="block truncate" title={lead.contact_name || undefined}>{clip(lead.contact_name)}</span>
                                                </td>
                                                <td className="overflow-hidden whitespace-nowrap px-2 py-2">
                                                    <span className="block truncate" title={lead.phone || undefined}>{clip(lead.phone)}</span>
                                                </td>
                                                <td className="max-w-0 px-2 py-2">
                                                    <span className="block truncate" title={lead.job_name || undefined}>{clip(lead.job_name)}</span>
                                                </td>
                                                <td className="overflow-hidden whitespace-nowrap px-2 py-2">
                                                    <span className="block truncate" title={lead.status_label}>{lead.status_label}</span>
                                                </td>
                                                <td className="max-w-0 px-2 py-2">
                                                    {lead.project_uuid ? (
                                                        <Link href={route('admin.projects.show', lead.project_uuid)} className="block truncate underline-offset-4 hover:underline" title={lead.project_name || undefined}>{clip(lead.project_name)}</Link>
                                                    ) : '—'}
                                                </td>
                                                <td className="whitespace-nowrap px-1 py-1">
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
                    </FormSection>
                </div>
            </div>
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
