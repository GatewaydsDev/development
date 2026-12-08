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
import { EyeIcon, FileSignatureIcon, PencilIcon, PlusIcon, SearchIcon, Trash2Icon } from 'lucide-react';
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
            stickyTitle="Contracts"
            header={(
                <div>
                    <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:text-sm">
                        <span>Work</span>
                        <span>/</span>
                        <span className="text-foreground">Contracts</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">Contracts</h2>
                </div>
            )}
        >
            <Head title="Contracts" />
            <div className="py-3 sm:py-6">
                <div className="mx-auto max-w-7xl space-y-3 px-3 sm:px-6 lg:px-8">
                    <FormSection
                        title="Project contracts"
                        icon={FileSignatureIcon}
                        tone="emerald"
                        description="A signed contract sends its payment terms to the client payments page."
                        action={(
                            <Button asChild className="w-full sm:w-auto">
                                <Link href={route('admin.contracts.create')}>
                                    <PlusIcon className="size-4" />
                                    New contract
                                </Link>
                            </Button>
                        )}
                    >
                        <div className="space-y-3">
                            <form onSubmit={submitSearch} className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                <ListSearchInput value={search} onChange={setSearch} placeholder="Search title, project, or company" className="min-w-0 flex-1" />
                                <Button type="submit" className={listSearchButtonClassName}>
                                    <SearchIcon className="size-4" />
                                    Search
                                </Button>
                            </form>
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
                                        <tr className="border-b text-left text-muted-foreground">
                                            <th className="px-3 py-2 font-medium">Contract</th>
                                            <th className="px-3 py-2 font-medium">Project</th>
                                            <th className="px-3 py-2 font-medium">Status</th>
                                            <th className="px-3 py-2 font-medium">Terms</th>
                                            <th className="px-3 py-2 text-right font-medium">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {contracts.data.length === 0 ? (
                                            <tr>
                                                <td colSpan={5} className="px-3 py-8 text-center text-muted-foreground">No contracts yet.</td>
                                            </tr>
                                        ) : contracts.data.map((contract) => (
                                            <tr key={contract.uuid} className="border-b last:border-0">
                                                <td className="px-3 py-3 font-medium">{contract.title}</td>
                                                <td className="px-3 py-3 text-muted-foreground">{projectLine(contract)}</td>
                                                <td className="px-3 py-3">{contract.status_label}</td>
                                                <td className="px-3 py-3 tabular-nums">{contract.term_count} · ${contract.term_total}</td>
                                                <td className="px-3 py-3">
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
                    </FormSection>
                </div>
            </div>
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
