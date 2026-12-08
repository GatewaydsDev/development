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
import { EyeIcon, PencilIcon, PlusIcon, SearchIcon, SendIcon, Trash2Icon } from 'lucide-react';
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
            stickyTitle="Contract signing"
            header={(
                <div>
                    <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:text-sm">
                        <span>Work</span>
                        <span>/</span>
                        <span className="text-foreground">Contract signing</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">Contract signing</h2>
                </div>
            )}
        >
            <Head title="Contract signing" />
            <div className="py-3 sm:py-6">
                <div className="mx-auto max-w-7xl space-y-3 px-3 sm:px-6 lg:px-8">
                    <FormSection
                        title="Contracts to sign"
                        icon={SendIcon}
                        tone="emerald"
                        description="Send the payment terms and the terms and conditions for an awarded job."
                        action={(
                            <Button asChild className="w-full sm:w-auto">
                                <Link href={route('admin.contract-signings.create')}>
                                    <PlusIcon className="size-4" />
                                    New contract
                                </Link>
                            </Button>
                        )}
                    >
                        <div className="space-y-3">
                            <form onSubmit={submitSearch} className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                <ListSearchInput value={search} onChange={setSearch} placeholder="Search title, recipient, or job" className="min-w-0 flex-1" />
                                <Button type="submit" className={listSearchButtonClassName}>
                                    <SearchIcon className="size-4" />
                                    Search
                                </Button>
                            </form>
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
                                        <tr className="border-b text-left text-muted-foreground">
                                            <th className="px-3 py-2 font-medium">Contract</th>
                                            <th className="px-3 py-2 font-medium">Awarded job</th>
                                            <th className="px-3 py-2 font-medium">Recipient</th>
                                            <th className="px-3 py-2 font-medium">Status</th>
                                            <th className="px-3 py-2 text-right font-medium">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {signings.data.length === 0 ? (
                                            <tr>
                                                <td colSpan={5} className="px-3 py-8 text-center text-muted-foreground">No contracts yet.</td>
                                            </tr>
                                        ) : signings.data.map((signing) => (
                                            <tr key={signing.uuid} className="border-b last:border-0">
                                                <td className="px-3 py-3 font-medium">{signing.title}</td>
                                                <td className="px-3 py-3 text-muted-foreground">{jobLine(signing)}</td>
                                                <td className="px-3 py-3">{signing.recipient_name}<span className="block text-xs text-muted-foreground">{signing.recipient_email}</span></td>
                                                <td className="px-3 py-3">{signing.status_label}</td>
                                                <td className="px-3 py-3">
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
                    </FormSection>
                </div>
            </div>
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
