import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PaymentChangeWarning from '@/Components/PaymentChangeWarning';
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
import { cn } from '@/lib/utils';
import { MailIcon, PencilIcon, PlusIcon, SearchIcon, Trash2Icon } from 'lucide-react';
import { FormEvent, useState } from 'react';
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
    sends: { id: number; sent_at: string | null; recipient: string; subject: string | null; sender: string | null; mailbox: string | null }[];
    openings: { id?: number; label: string; decision: 'pending' | 'approved' | 'disapproved'; products?: string[] }[];
    item_count: number;
    total: string | null;
    updated_at: string | null;
};

function formatDate(value: string | null): string {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value ?? '');

    return match ? `${match[2]}/${match[3]}/${match[1]}` : '—';
}

function formatSent(value: string | null): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return formatDate(value);
    }

    return date.toLocaleString([], {
        month: '2-digit',
        day: '2-digit',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}

function openingGroups(openings: QuotationRow['openings']): { type: string; items: { id: number; label: string; decision: QuotationRow['openings'][number]['decision']; products: string[] }[] }[] {
    const groups = new Map<string, { id: number; label: string; decision: QuotationRow['openings'][number]['decision']; products: string[] }[]>();

    openings.forEach((opening, index) => {
        const split = opening.label.lastIndexOf(' · ');
        const type = split === -1 ? 'Opening' : opening.label.slice(split + 3);
        const label = split === -1 ? opening.label : opening.label.slice(0, split);
        const items = groups.get(type) ?? [];
        items.push({ id: opening.id ?? index, label, decision: opening.decision, products: opening.products ?? [] });
        groups.set(type, items);
    });

    return [...groups.entries()]
        .map(([type, items]) => ({
            type,
            items: [...items].sort((left, right) => left.id - right.id),
            firstId: Math.min(...items.map((item) => item.id)),
        }))
        .sort((left, right) => left.firstId - right.firstId)
        .map(({ type, items }) => ({ type, items }));
}

function productGroups(quotation: QuotationRow): { type: string; rows: { opening: string; product: string }[] }[] {
    const named = new Set<string>();
    const groups = openingGroups(quotation.openings)
        .map((group) => ({
            type: group.type,
            rows: group.items.flatMap((opening) => [...opening.products]
                .sort((left, right) => left.localeCompare(right))
                .map((product) => {
                    named.add(product);

                    return { opening: opening.label, product };
                })),
        }))
        .filter((group) => group.rows.length > 0);
    const loose = quotation.product_names
        .filter((name) => !named.has(name))
        .sort((left, right) => left.localeCompare(right))
        .map((product) => ({ opening: '—', product }));

    return loose.length > 0 ? [...groups, { type: 'Quote', rows: loose }] : groups;
}

function ProductList({ quotation }: { quotation: QuotationRow }) {
    const groups = productGroups(quotation);

    if (groups.length === 0) {
        return null;
    }

    return (
        <div className="mt-4">
            <div className="relative py-3 pl-12 sm:pl-14">
                <span aria-hidden="true" className="absolute left-5 top-0 h-1/2 border-l-2 border-emerald-600/55" />
                <span aria-hidden="true" className="absolute left-5 top-1/2 w-5 border-t-2 border-emerald-600/55 sm:w-7" />
                <span aria-hidden="true" className="absolute left-10 top-1/2 size-1.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-emerald-600/70 sm:left-12" />
                <p className="text-sm font-medium text-foreground">Products</p>
            </div>
            <div className="grid gap-3 pb-1 pl-12 pr-2 sm:pl-14">
                {groups.map((group) => (
                    <div key={group.type}>
                        <p className="mb-1 text-xs text-muted-foreground">{group.type}</p>
                        <table className="w-full border-0 text-sm">
                            <tbody>
                                {group.rows.map((row) => (
                                    <tr key={`${group.type}-${row.opening}-${row.product}`}>
                                        <td className="w-28 whitespace-nowrap py-1 pr-3 text-muted-foreground">{row.opening}</td>
                                        <td className="py-1">{row.product}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ))}
            </div>
        </div>
    );
}

function decisionLabel(decision: QuotationRow['openings'][number]['decision']): string {
    if (decision === 'approved') {
        return 'Approved';
    }

    if (decision === 'disapproved') {
        return 'Disapproved';
    }

    return 'Pending';
}

function SentEmails({ sends }: { sends: QuotationRow['sends'] }) {
    return (
        <div className="mt-4">
            <div className="relative py-3 pl-12 sm:pl-14">
                <span aria-hidden="true" className="absolute left-5 top-0 h-1/2 border-l-2 border-emerald-600/55" />
                <span aria-hidden="true" className="absolute left-5 top-1/2 w-5 border-t-2 border-emerald-600/55 sm:w-7" />
                <span aria-hidden="true" className="absolute left-10 top-1/2 size-1.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-emerald-600/70 sm:left-12" />
                <p className="text-sm font-medium text-foreground">Emails sent</p>
            </div>
            {sends.length === 0 ? (
                <p className="pb-1 pl-12 text-sm text-muted-foreground sm:pl-14">No emails sent.</p>
            ) : (
                <div className="overflow-x-auto pb-1 pl-12 pr-2 sm:pl-14">
                    <table className="w-full min-w-[36rem] border-0 text-sm">
                        <thead className="text-left text-xs text-muted-foreground">
                            <tr>
                                <th className="px-3 py-2 font-medium">Date sent</th>
                                <th className="px-3 py-2 font-medium">To</th>
                                <th className="px-3 py-2 font-medium">Subject</th>
                                <th className="px-3 py-2 font-medium">Sent by</th>
                            </tr>
                        </thead>
                        <tbody>
                            {sends.map((send) => (
                                <tr key={send.id}>
                                    <td className="whitespace-nowrap px-3 py-2 text-muted-foreground">{formatSent(send.sent_at)}</td>
                                    <td className="px-3 py-2">
                                        <a href={`mailto:${send.recipient}`} className="underline-offset-4 hover:underline">{send.recipient}</a>
                                    </td>
                                    <td className="px-3 py-2">{send.subject || '—'}</td>
                                    <td className="px-3 py-2">{send.sender || send.mailbox || '—'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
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
                <div className="mb-4">
                    <PaymentChangeWarning />
                </div>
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
                <div className="grid gap-4">
                    {takeoffs.data.map((group) => (
                        <section key={group.uuid} className="overflow-hidden rounded-lg border border-emerald-200 bg-background shadow-sm dark:border-emerald-900">
                            <div className="flex items-center justify-between gap-3 border-b border-emerald-200 bg-emerald-50 px-4 py-3 dark:border-emerald-900 dark:bg-emerald-950/40">
                                <div className="min-w-0">
                                    <Link className="font-medium text-emerald-950 underline-offset-4 hover:underline dark:text-emerald-100" href={route('admin.takeoffs.show', group.uuid)}>
                                        {group.title}
                                    </Link>
                                    <p className="text-sm text-emerald-800/80 dark:text-emerald-200/80">{group.quotes.length} {group.quotes.length === 1 ? 'quote' : 'quotes'}</p>
                                </div>
                                <ActionHint hint="Add quote">
                                    <Button asChild variant="create" size="icon" className="size-8 rounded-lg">
                                        <Link href={route('admin.supplier-quotations.create', { takeoff: group.uuid })} aria-label={`Add quote for ${group.title}`}>
                                            <PlusIcon className="size-4" />
                                        </Link>
                                    </Button>
                                </ActionHint>
                            </div>
                            <div className="divide-y">
                                {group.quotes.map((quotation) => (
                                    <article key={quotation.uuid} className="px-4 py-4">
                                        <div className="flex items-start justify-between gap-3">
                                            <dl className="grid min-w-0 flex-1 grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-3 xl:grid-cols-7">
                                                <div className="col-span-2 sm:col-span-1">
                                                    <dt className="text-xs text-muted-foreground">Supplier</dt>
                                                    <dd className="truncate font-medium">{quotation.supplier_name}</dd>
                                                </div>
                                                <div>
                                                    <dt className="text-xs text-muted-foreground">Quote number</dt>
                                                    <dd className="truncate">{quotation.quote_number || '—'}</dd>
                                                </div>
                                                <div>
                                                    <dt className="text-xs text-muted-foreground">Revision</dt>
                                                    <dd className="truncate">{quotation.revision_label || '—'}</dd>
                                                </div>
                                                <div>
                                                    <dt className="text-xs text-muted-foreground">Quote date</dt>
                                                    <dd className="whitespace-nowrap">{formatDate(quotation.quote_date)}</dd>
                                                </div>
                                                <div>
                                                    <dt className="text-xs text-muted-foreground">Expires</dt>
                                                    <dd className="flex flex-wrap items-center gap-1.5 whitespace-nowrap">
                                                        {formatDate(quotation.expires_at)}
                                                        {quotation.expired ? <Badge variant="outline">Expired</Badge> : null}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-xs text-muted-foreground">Items</dt>
                                                    <dd className="tabular-nums">{quotation.item_count}</dd>
                                                </div>
                                                <div>
                                                    <dt className="text-xs text-muted-foreground">Total</dt>
                                                    <dd className="whitespace-nowrap tabular-nums">{quotation.total === null ? '—' : money(quotation.total)}</dd>
                                                </div>
                                            </dl>
                                            <div className="flex shrink-0 gap-1">
                                                <ActionHint hint="Request for quote">
                                                    <Button asChild variant="outline" size="icon" className="size-8 rounded-lg">
                                                        <Link href={`${route('admin.supplier-quotations.edit', quotation.uuid)}#supplier-rfq`} aria-label={`Request a quote for ${quotation.supplier_name}`}>
                                                            <MailIcon className="size-4" />
                                                        </Link>
                                                    </Button>
                                                </ActionHint>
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
                                        </div>
                                        <div className="mt-4">
                                            <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">Openings · {quotation.openings.length}</p>
                                            {quotation.openings.length > 0 ? (
                                                <div className="mt-2 grid gap-3">
                                                    {openingGroups(quotation.openings).map((group) => (
                                                        <div key={group.type}>
                                                            <p className="mb-1.5 text-xs text-muted-foreground">{group.type}</p>
                                                            <div className="flex flex-wrap gap-1.5">
                                                                {group.items.map((opening, index) => (
                                                                    <div
                                                                        key={`${opening.label}-${index}`}
                                                                        className={cn(
                                                                            'flex h-12 w-36 shrink-0 flex-col justify-center rounded-md border px-2',
                                                                            opening.decision === 'approved' && 'border-emerald-600 bg-emerald-50 text-emerald-950 dark:border-emerald-700 dark:bg-emerald-950 dark:text-emerald-100',
                                                                            opening.decision === 'disapproved' && 'border-red-200 bg-destructive/10 text-red-800 dark:border-red-900 dark:text-red-200',
                                                                            opening.decision === 'pending' && 'border-input bg-background',
                                                                        )}
                                                                    >
                                                                        <span className="truncate text-sm font-medium">{opening.label}</span>
                                                                        <span className={cn('truncate text-[11px]', opening.decision === 'pending' ? 'text-muted-foreground' : undefined)}>{decisionLabel(opening.decision)}</span>
                                                                    </div>
                                                                ))}
                                                            </div>
                                                        </div>
                                                    ))}
                                                </div>
                                            ) : (
                                                <p className="mt-1 text-sm text-muted-foreground">No openings on this quote.</p>
                                            )}
                                        </div>
                                        <ProductList quotation={quotation} />
                                        <SentEmails sends={quotation.sends ?? []} />
                                    </article>
                                ))}
                            </div>
                        </section>
                    ))}
                    {takeoffs.data.length === 0 ? (
                        <div className="rounded-lg border bg-background px-4 py-8 text-center text-sm text-muted-foreground">No supplier quotations yet.</div>
                    ) : null}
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
