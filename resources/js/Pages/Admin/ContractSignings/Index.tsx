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

type Signing = {
    uuid: string;
    title: string;
    recipient_name: string;
    recipient_email: string;
    status: string;
    status_label: string;
    job_code?: string | null;
    job_name?: string | null;
    customer?: string | null;
};

type Props = {
    filters: { search?: string };
    signings: Paginator & { data: Signing[] };
};

function jobLine(signing: Signing): string {
    return [signing.job_code, signing.job_name, signing.customer].filter(Boolean).join(' · ') || 'No job';
}

export default function Index({ filters, signings }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [pendingDelete, setPendingDelete] = useState<Signing | null>(null);

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        router.get(route('admin.contract-signings.index'), { search }, { preserveState: true, replace: true });
    };

    return (
        <AuthenticatedLayout
            header={(
                <ManagementHeader
                    section="Work"
                    title="Contract signing"
                    action={(
                        <Button asChild variant="create">
                            <Link href={route('admin.contract-signings.create')}>
                                <PlusIcon className="size-4" />
                                Add new
                            </Link>
                        </Button>
                    )}
                />
            )}
        >
            <Head title="Contract signing" />
            <ManagementPage>
                    <ManagementCard
                        title="Contract signing"
                        description="Search, review, and send contracts for an awarded job."
                        toolbar={(
                            <form onSubmit={submitSearch} className="flex w-full min-w-0 max-w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                                <ListSearchInput value={search} onChange={setSearch} placeholder="Search title, recipient, or job" className="min-w-0 flex-1" />
                                <Button type="submit" variant="outline" className={listSearchButtonClassName}>
                                    <SearchIcon className="size-4" />
                                    Search
                                </Button>
                            </form>
                        )}
                    >
                        <div className="space-y-3">
                            <div className="divide-y overflow-hidden rounded-md border bg-background lg:hidden">
                                {signings.data.length === 0 ? (
                                    <p className="px-3 py-6 text-center text-sm text-muted-foreground">No contracts yet.</p>
                                ) : signings.data.map((signing) => (
                                    <article key={signing.uuid} className="space-y-1 px-3 py-2.5">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium">{signing.title}</p>
                                                <p className="truncate text-xs text-muted-foreground">{jobLine(signing)}</p>
                                            </div>
                                            <div className="flex shrink-0">
                                                <Button variant="ghost" size="icon" asChild>
                                                    <Link href={route('admin.contract-signings.show', signing.uuid)} aria-label="View"><EyeIcon className="size-4" /></Link>
                                                </Button>
                                                {signing.status !== 'signed' ? (
                                                    <Button variant="ghost" size="icon" asChild>
                                                        <Link href={route('admin.contract-signings.edit', signing.uuid)} aria-label="Edit"><PencilIcon className="size-4" /></Link>
                                                    </Button>
                                                ) : null}
                                                {signing.status !== 'signed' ? (
                                                    <Button variant="ghost" size="icon" aria-label="Remove" onClick={() => setPendingDelete(signing)}>
                                                        <Trash2Icon className="size-4" />
                                                    </Button>
                                                ) : null}
                                            </div>
                                        </div>
                                        <p className="text-xs text-muted-foreground">{signing.status_label} · {signing.recipient_name}</p>
                                    </article>
                                ))}
                            </div>
                            <div className="hidden overflow-x-auto lg:block">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-left">
                                            <th className={managementHeadCell}>Contract</th>
                                            <th className={managementHeadCell}>Awarded job</th>
                                            <th className={managementHeadCell}>Recipient</th>
                                            <th className={managementHeadCell}>Status</th>
                                            <th className={`${managementHeadCell} text-right`}>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {signings.data.length === 0 ? (
                                            <tr>
                                                <td colSpan={5} className="px-3 py-8 text-center text-muted-foreground">No contracts yet.</td>
                                            </tr>
                                        ) : signings.data.map((signing) => (
                                            <tr key={signing.uuid}>
                                                <td className={managementCell}><EntityMark name={signing.title} subtitle={signing.recipient_name} seed={signing.uuid.length} /></td>
                                                <td className={`${managementCell} text-muted-foreground`}>{jobLine(signing)}</td>
                                                <td className={managementCell}>{signing.recipient_name}<span className="block text-xs text-muted-foreground">{signing.recipient_email}</span></td>
                                                <td className={managementCell}>{signing.status_label}</td>
                                                <td className={managementCell}>
                                                    <div className="flex justify-end gap-1">
                                                        <ActionHint hint="View">
                                                            <Button variant="ghost" size="icon" asChild>
                                                                <Link href={route('admin.contract-signings.show', signing.uuid)}><EyeIcon className="size-4" /></Link>
                                                            </Button>
                                                        </ActionHint>
                                                        {signing.status !== 'signed' ? (
                                                            <ActionHint hint="Edit">
                                                                <Button variant="ghost" size="icon" asChild>
                                                                    <Link href={route('admin.contract-signings.edit', signing.uuid)}><PencilIcon className="size-4" /></Link>
                                                                </Button>
                                                            </ActionHint>
                                                        ) : null}
                                                        {signing.status !== 'signed' ? (
                                                            <ActionHint hint="Remove">
                                                                <Button variant="ghost" size="icon" onClick={() => setPendingDelete(signing)}>
                                                                    <Trash2Icon className="size-4" />
                                                                </Button>
                                                            </ActionHint>
                                                        ) : null}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <PaginationNav paginator={signings} itemLabel="contracts" />
                        </div>
                    </ManagementCard>
            </ManagementPage>
            <AlertDialog open={pendingDelete !== null} onOpenChange={(open) => { if (!open) setPendingDelete(null); }}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove this contract?</AlertDialogTitle>
                        <AlertDialogDescription>{pendingDelete?.title} will be deleted. A signed contract stays on file.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={() => {
                            if (pendingDelete) {
                                router.delete(route('admin.contract-signings.destroy', pendingDelete.uuid));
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
