import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import PaginationNav, { type Paginator } from '@/Components/PaginationNav';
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
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Head, Link, router } from '@inertiajs/react';
import { PencilIcon, PlusIcon, SearchIcon, Trash2Icon } from 'lucide-react';
import { FormEvent, Fragment, useState } from 'react';
import ActionHint from '@/Components/ActionHint';
import { money } from '@/Pages/Admin/Takeoffs/types';

type QuotationRow = {
    id: number;
    uuid: string;
    takeoff_uuid: string | null;
    takeoff_title: string | null;
    project_label: string | null;
    supplier_name: string;
    quote_number: string | null;
    revision_label: string | null;
    quote_date: string | null;
    expires_at: string | null;
    expired: boolean;
    product_names: string[];
    openings: { label: string; decision: 'pending' | 'approved' | 'disapproved' }[];
    item_count: number;
    total: string | null;
    updated_at: string | null;
};

function formatDate(value: string | null): string {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value ?? '');

    return match ? `${match[2]}/${match[3]}/${match[1]}` : '—';
}

type TakeoffGroup = {
    id: number;
    uuid: string;
    title: string;
    quotes: QuotationRow[];
};

export default function Index({ filters, takeoffs }: { filters: { search: string }; takeoffs: Paginator & { data: TakeoffGroup[] } }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [pending, setPending] = useState<QuotationRow | null>(null);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(route('admin.supplier-quotations.index'), { search }, { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav aria-label="Breadcrumb" className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                        <span>Administration</span>
                        <span>/</span>
                        <span className="text-foreground">Supplier quotations</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">Supplier quotations</h2>
                </div>
                <Button asChild variant="create">
                    <Link href={route('admin.supplier-quotations.create')}>
                        <PlusIcon data-icon="inline-start" />
                        New supplier quotation
                    </Link>
                </Button>
            </div>
        }>
            <Head title="Supplier quotations" />
            <div className="px-4 py-6 sm:px-6 lg:px-8">
                <p className="mb-4 max-w-2xl text-sm text-muted-foreground">
                    Each takeoff can hold quotations from different suppliers. An opening on that takeoff can choose one and bring those products in.
                </p>
                <form onSubmit={submit} className="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-sky-200 bg-sky-50/70 p-3 dark:border-sky-900 dark:bg-sky-950/30">
                    <ListSearchInput
                        value={search}
                        onChange={setSearch}
                        onClear={() => router.get(route('admin.supplier-quotations.index'), {}, { preserveState: true })}
                        placeholder="Search supplier, quote number, or takeoff"
                    />
                    <Button type="submit" className={`${listSearchButtonClassName} bg-emerald-600 text-white hover:bg-emerald-700`}>
                        <SearchIcon data-icon="inline-start" />
                        Search
                    </Button>
                </form>
                <div className="overflow-x-auto rounded-lg border border-emerald-200 bg-background shadow-sm dark:border-emerald-900">
                    <table className="min-w-full bg-background text-sm">
                        <thead className="sticky top-0 z-10 bg-emerald-50 text-left text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                            <tr>
                                <th className="bg-emerald-50 px-4 py-3 font-semibold dark:bg-emerald-950">Takeoff</th>
                                <th className="bg-emerald-50 px-4 py-3 font-semibold dark:bg-emerald-950">Quotes</th>
                                <th className="bg-emerald-50 px-4 py-3 text-right font-semibold dark:bg-emerald-950">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {takeoffs.data.map((group) => (
                                <Fragment key={group.uuid}>
                                    <tr className="bg-background">
                                        <td className="bg-background px-4 pt-5 pb-2 font-medium">
                                            <Link className="text-foreground underline-offset-4 hover:underline" href={route('admin.takeoffs.show', group.uuid)}>
                                                {group.title}
                                            </Link>
                                        </td>
                                        <td className="bg-background px-4 pt-5 pb-2 text-muted-foreground">{group.quotes.length}</td>
                                        <td className="bg-background px-4 pt-5 pb-2">
                                            <div className="flex justify-end">
                                                <ActionHint hint="Add quote">
                                                    <Button asChild variant="create" size="icon" className="size-8 rounded-lg">
                                                        <Link href={route('admin.supplier-quotations.create', { takeoff: group.uuid })} aria-label={`Add quote for ${group.title}`}>
                                                            <PlusIcon className="size-4" />
                                                        </Link>
                                                    </Button>
                                                </ActionHint>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr className="bg-background">
                                        <td colSpan={3} className="bg-background px-6 pt-1 pb-5">
                                            <table className="w-full bg-background text-sm">
                                                <colgroup>
                                                    <col className="w-52" />
                                                    <col className="w-40" />
                                                    <col />
                                                    <col />
                                                    <col />
                                                    <col />
                                                    <col />
                                                    <col />
                                                    <col />
                                                    <col className="w-24" />
                                                </colgroup>
                                                <thead>
                                                    <tr className="bg-background text-left text-muted-foreground">
                                                        <th className="bg-background px-3 py-2 font-normal">Supplier</th>
                                                        <th className="bg-background px-3 py-2 font-normal">Quote number</th>
                                                        {['Revision', 'Quote date', 'Expires', 'Items', 'Total', 'Openings', 'Products'].map((heading) => (
                                                            <th key={heading} className="bg-background px-3 py-2 font-normal">{heading}</th>
                                                        ))}
                                                        <th className="bg-background px-3 py-2 text-right font-normal">Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {group.quotes.map((quotation) => (
                                                        <tr key={quotation.uuid} className="bg-background">
                                                            <td className="min-w-52 bg-background px-3 py-2.5 font-medium">{quotation.supplier_name}</td>
                                                            <td className="min-w-40 bg-background px-3 py-2.5">{quotation.quote_number || '—'}</td>
                                                            <td className="bg-background px-3 py-2.5">{quotation.revision_label || '—'}</td>
                                                            <td className="bg-background px-3 py-2.5 whitespace-nowrap">{formatDate(quotation.quote_date)}</td>
                                                            <td className="bg-background px-3 py-2.5 whitespace-nowrap">
                                                                {formatDate(quotation.expires_at)}
                                                                {quotation.expired ? <Badge variant="outline" className="ml-2">Expired</Badge> : null}
                                                            </td>
                                                            <td className="bg-background px-3 py-2.5 tabular-nums">{quotation.item_count}</td>
                                                            <td className="bg-background px-3 py-2.5 whitespace-nowrap tabular-nums">{quotation.total === null ? '—' : money(quotation.total)}</td>
                                                            <td className="bg-background px-3 py-2.5">
                                                                {quotation.openings.length > 0 ? (
                                                                    <div className="flex flex-wrap gap-1">
                                                                        {quotation.openings.map((opening, index) => (
                                                                            <Badge key={`${opening.label}-${index}`} variant="outline" className={opening.decision === 'approved' ? 'border-emerald-600 bg-emerald-50 text-emerald-950' : undefined}>
                                                                                {opening.label}{opening.decision === 'approved' ? ' · Approved' : ''}
                                                                            </Badge>
                                                                        ))}
                                                                    </div>
                                                                ) : '—'}
                                                            </td>
                                                            <td className="bg-background px-3 py-2.5">{quotation.product_names.join(', ') || '—'}</td>
                                                            <td className="bg-background px-3 py-2.5">
                                                                <div className="flex justify-end gap-1">
                                                                    <ActionHint hint="Edit quote">
                                                                        <Button asChild variant="outline" size="icon" className="size-8 rounded-lg">
                                                                            <Link href={route('admin.supplier-quotations.edit', quotation.uuid)} aria-label={`Edit ${quotation.supplier_name}`}>
                                                                                <PencilIcon className="size-4" />
                                                                            </Link>
                                                                        </Button>
                                                                    </ActionHint>
                                                                    <ActionHint hint="Remove quote">
                                                                        <Button type="button" variant="ghost" size="icon" className="size-8 rounded-lg text-red-600 hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-950/40" aria-label={`Remove ${quotation.supplier_name}`} onClick={() => setPending(quotation)}>
                                                                            <Trash2Icon className="size-4" />
                                                                        </Button>
                                                                    </ActionHint>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </td>
                                    </tr>
                                </Fragment>
                            ))}
                            {takeoffs.data.length === 0 ? (
                                <tr><td className="bg-background px-4 py-8 text-center text-muted-foreground" colSpan={3}>No supplier quotations yet.</td></tr>
                            ) : null}
                        </tbody>
                    </table>
                </div>
                <div className="mt-4">
                    <PaginationNav paginator={takeoffs} itemLabel="takeoffs" />
                </div>
            </div>
            <AlertDialog open={pending !== null} onOpenChange={(open) => { if (!open) setPending(null); }}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove this supplier quotation?</AlertDialogTitle>
                        <AlertDialogDescription>
                            {pending ? `${pending.supplier_name}${pending.quote_number ? ` ${pending.quote_number}` : ''}` : 'This quotation'} will be taken off the list. Openings keep the products already added.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>No, keep it</AlertDialogCancel>
                        <AlertDialogAction
                            variant="destructive"
                            onClick={(event) => {
                                event.preventDefault();
                                if (!pending) return;
                                router.delete(route('admin.supplier-quotations.destroy', pending.uuid), {
                                    preserveScroll: true,
                                    onSuccess: () => setPending(null),
                                });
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
