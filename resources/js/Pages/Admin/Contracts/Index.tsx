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

type Contract = {
    uuid: string;
    title: string;
    status: string;
    status_label: string;
    signed_on?: string | null;
    project_name?: string | null;
    project_number?: string | null;
    company?: string | null;
    term_count: number;
    term_total: string;
};

type Props = {
    filters: { search?: string };
    contracts: Paginator & { data: Contract[] };
};

function projectLine(contract: Contract): string {
    return [contract.project_number, contract.project_name].filter(Boolean).join(' · ') || 'No project';
}

export default function Index({ filters, contracts }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [pendingDelete, setPendingDelete] = useState<Contract | null>(null);

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        router.get(route('admin.contracts.index'), { search }, { preserveState: true, replace: true });
    };

    return (
        <AuthenticatedLayout
            header={(
                <ManagementHeader
                    section="Work"
                    title="Contracts"
                    action={(
                        <Button asChild variant="create">
                            <Link href={route('admin.contracts.create')}>
                                <PlusIcon className="size-4" />
                                Add new
                            </Link>
                        </Button>
                    )}
                />
            )}
        >
            <Head title="Contracts" />
            <ManagementPage>
                    <ManagementCard
                        title="Contracts"
                        description="Search, review, and update project contracts."
                        toolbar={(
                            <form onSubmit={submitSearch} className="flex w-full min-w-0 max-w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                                <ListSearchInput value={search} onChange={setSearch} placeholder="Search title, project, or company" className="min-w-0 flex-1" />
                                <Button type="submit" variant="outline" className={listSearchButtonClassName}>
                                    <SearchIcon className="size-4" />
                                    Search
                                </Button>
                            </form>
                        )}
                    >
                        <div className="space-y-3">
                            <div className="divide-y overflow-hidden rounded-md border bg-background lg:hidden">
                                {contracts.data.length === 0 ? (
                                    <p className="px-3 py-6 text-center text-sm text-muted-foreground">No contracts yet.</p>
                                ) : contracts.data.map((contract) => (
                                    <article key={contract.uuid} className="space-y-1 px-3 py-2.5">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium">{contract.title}</p>
                                                <p className="truncate text-xs text-muted-foreground">{projectLine(contract)}</p>
                                            </div>
                                            <div className="flex shrink-0">
                                                <Button variant="ghost" size="icon" asChild>
                                                    <Link href={route('admin.contracts.show', contract.uuid)} aria-label="View"><EyeIcon className="size-4" /></Link>
                                                </Button>
                                                <Button variant="ghost" size="icon" asChild>
                                                    <Link href={route('admin.contracts.edit', contract.uuid)} aria-label="Edit"><PencilIcon className="size-4" /></Link>
                                                </Button>
                                                <Button variant="ghost" size="icon" aria-label="Remove" onClick={() => setPendingDelete(contract)}>
                                                    <Trash2Icon className="size-4" />
                                                </Button>
                                            </div>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            {contract.status_label}
                                            {` · ${contract.term_count} term${contract.term_count === 1 ? '' : 's'}`}
                                            {` · $${contract.term_total}`}
                                        </p>
                                    </article>
                                ))}
                            </div>
                            <div className="hidden overflow-x-auto lg:block">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-left">
                                            <th className={managementHeadCell}>Contract</th>
                                            <th className={managementHeadCell}>Project</th>
                                            <th className={managementHeadCell}>Status</th>
                                            <th className={managementHeadCell}>Terms</th>
                                            <th className={`${managementHeadCell} text-right`}>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {contracts.data.length === 0 ? (
                                            <tr>
                                                <td colSpan={5} className="px-3 py-8 text-center text-muted-foreground">No contracts yet.</td>
                                            </tr>
                                        ) : contracts.data.map((contract) => (
                                            <tr key={contract.uuid}>
                                                <td className={managementCell}><EntityMark name={contract.title} subtitle={contract.company} seed={contract.uuid.length} /></td>
                                                <td className={`${managementCell} text-muted-foreground`}>{projectLine(contract)}</td>
                                                <td className={managementCell}>{contract.status_label}</td>
                                                <td className={`${managementCell} tabular-nums`}>{contract.term_count} · ${contract.term_total}</td>
                                                <td className={managementCell}>
                                                    <div className="flex justify-end gap-1">
                                                        <ActionHint hint="View">
                                                            <Button variant="ghost" size="icon" asChild>
                                                                <Link href={route('admin.contracts.show', contract.uuid)}><EyeIcon className="size-4" /></Link>
                                                            </Button>
                                                        </ActionHint>
                                                        <ActionHint hint="Edit">
                                                            <Button variant="ghost" size="icon" asChild>
                                                                <Link href={route('admin.contracts.edit', contract.uuid)}><PencilIcon className="size-4" /></Link>
                                                            </Button>
                                                        </ActionHint>
                                                        <ActionHint hint="Remove">
                                                            <Button variant="ghost" size="icon" onClick={() => setPendingDelete(contract)}>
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
                            <PaginationNav paginator={contracts} itemLabel="contracts" />
                        </div>
                    </ManagementCard>
            </ManagementPage>
            <AlertDialog open={pendingDelete !== null} onOpenChange={(open) => { if (!open) setPendingDelete(null); }}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove this contract?</AlertDialogTitle>
                        <AlertDialogDescription>
                            {pendingDelete?.title} and its unpaid terms will be deleted. A contract with a paid term stays on file.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={() => {
                            if (pendingDelete) {
                                router.delete(route('admin.contracts.destroy', pendingDelete.uuid));
                            }
                            setPendingDelete(null);
                        }}>
                            Remove
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
