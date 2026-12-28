import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import PaymentChangeWarning from '@/Components/PaymentChangeWarning';
import type { CreatableOption } from '@/Components/CreatableSelect';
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
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router } from '@inertiajs/react';
import { ChevronDownIcon, DownloadIcon, MoreHorizontalIcon, PlusIcon, RepeatIcon, SearchIcon } from 'lucide-react';
import { FormEvent, Fragment, useState } from 'react';
import { createPortal } from 'react-dom';
import ExpenseForm, { type ExpenseRecord } from './Partials/ExpenseForm';
import ShareExpensesDialog from './Partials/ShareExpensesDialog';

type ExpenseRow = ExpenseRecord & {
    category_label: string;
    amount: string;
    paid_amount: string;
    scheduled_amount: string;
    balance: string;
    expense_number: string | null;
    expense_date: string | null;
    vendor_name: string;
    payment_method: string;
    department_or_project: string;
    approval_status: string;
    payment_status: string;
    is_recurring: boolean;
    next_billing_date: string | null;
    recurring_label?: string | null;
    receipt_name: string | null;
    receipt_preview_url: string | null;
    receipt_url: string | null;
};

type EditorOptions = {
    people: CreatableOption[];
    categoryChoices: CreatableOption[];
    groups: CreatableOption[];
    payees: CreatableOption[];
    paymentStatuses: Record<string, string>;
    paymentMethods: Record<string, string>;
    projects: { id: number; name: string; project_number?: string | null }[];
    approvalStatuses: string[];
    ledgerMethods: string[];
    allocationChoices: string[];
};

type Props = {
    filters: {
        search: string;
        category: string;
        group: string;
        status: string;
        allocation: string;
        from: string;
        to: string;
    };
    categories: Record<string, string>;
    groups: { name: string; count: number; total: string }[];
    allocations: string[];
    summary: {
        recorded: string;
        count: number;
        paid: string;
        outstanding: string;
        recurring_monthly: string;
    };
    editor: EditorOptions;
    expenses: Paginator & { data: ExpenseRow[] };
};

const money = (value: string) =>
    new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
    }).format(Number(value || 0));

const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

const displayDate = (value: string | null | undefined) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value || '');

    if (!match) {
        return value || '—';
    }

    return `${months[Number(match[2]) - 1]} ${match[3]}, ${match[1]}`;
};

const cell = 'border-b border-border px-3 py-3 align-top';
const headCell = 'sticky top-0 z-20 border-b border-border bg-muted px-3 py-2 text-left text-[11px] font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase';

const statusTone = (status: string) => {
    if (status === 'Paid') {
        return 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200';
    }

    if (status === 'Scheduled') {
        return 'border-sky-300 bg-sky-50 text-sky-900 dark:border-sky-800 dark:bg-sky-950/50 dark:text-sky-100';
    }

    return 'border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-100';
};

const statusLabel = (status: string) => {
    if (status === 'Unpaid') {
        return 'Due';
    }

    return status || 'Due';
};

type HoverPreview = {
    src: string;
    name: string;
    top: number;
    left: number;
};

const statusPills = [
    { value: 'all', label: 'All' },
    { value: 'unpaid', label: 'Unpaid / Due' },
    { value: 'paid', label: 'Paid' },
    { value: 'recurring', label: 'Recurring' },
];

export default function Index({
    filters,
    categories,
    groups,
    allocations,
    summary,
    editor,
    expenses,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [category, setCategory] = useState(filters.category);
    const [group, setGroup] = useState(filters.group);
    const [confirming, setConfirming] = useState<number | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [hover, setHover] = useState<HoverPreview | null>(null);
    const [shareGroup, setShareGroup] = useState<string | null>(null);
    const [collapsed, setCollapsed] = useState<Record<string, boolean>>({});
    const [editorExpense, setEditorExpense] = useState<ExpenseRow | null>(null);
    const [editorOpen, setEditorOpen] = useState(false);

    const query = (overrides: Partial<Props['filters']> = {}) => ({
        search,
        category,
        group,
        status: filters.status,
        allocation: filters.allocation,
        from: filters.from,
        to: filters.to,
        ...overrides,
    });

    const visit = (overrides: Partial<Props['filters']> = {}) => {
        router.get(route('admin.expenses.index'), query(overrides), { preserveState: true, replace: true });
    };

    const showReceipt = (expense: ExpenseRow, row: HTMLTableRowElement) => {
        if (!expense.receipt_preview_url) {
            setHover(null);

            return;
        }

        const rect = row.getBoundingClientRect();
        const width = 320;
        let left = rect.right + 12;

        if (left + width > window.innerWidth - 8) {
            left = Math.max(8, rect.left - width - 12);
        }

        const top = Math.max(8, Math.min(rect.top, window.innerHeight - 300));

        setHover({
            src: expense.receipt_preview_url,
            name: expense.receipt_name || 'Receipt',
            top,
            left,
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        visit();
    };

    const openEditor = (expense: ExpenseRow | null) => {
        setEditorExpense(expense);
        setEditorOpen(true);
    };

    const exportHref = (format: 'csv' | 'pdf') => route('admin.expenses.export', { ...filters, format });
    const showGroups = expenses.data.length > 0;
    const pendingDelete = expenses.data.find((expense) => expense.id === confirming) ?? null;
    let previousGroup = '\u0000';

    const cards = [
        {
            title: 'Total Recorded',
            value: money(summary.recorded),
            note: `${summary.count} ${summary.count === 1 ? 'line item' : 'line items'}`,
        },
        {
            title: 'Cleared / Paid',
            value: money(summary.paid),
            note: 'Settled transactions',
        },
        {
            title: 'Outstanding / Payable',
            value: money(summary.outstanding),
            note: 'Due / Scheduled',
        },
        {
            title: 'Recurring Monthly Commitments',
            value: `${money(summary.recurring_monthly)}/mo`,
            note: 'Active subscriptions',
        },
    ];

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <nav className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <span>Administration</span>
                            <span>/</span>
                            <span className="text-foreground">Expenses</span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Expenses
                        </h2>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" asChild>
                            <a href={exportHref('csv')}>
                                <DownloadIcon className="size-4" />
                                Export CSV
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={exportHref('pdf')}>
                                <DownloadIcon className="size-4" />
                                Export PDF
                            </a>
                        </Button>
                        <Button type="button" variant="create" onClick={() => openEditor(null)}>
                            <PlusIcon className="size-4" />
                            Add expense
                        </Button>
                    </div>
                </div>
            }
        >
            <Head title="Expenses" />

            <div className="py-6 sm:py-8">
                <div className="flex w-full min-w-0 max-w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <PaymentChangeWarning />
                    <section className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        {cards.map((card) => (
                            <article key={card.title} className="min-w-0 rounded-xl bg-card px-4 py-3 ring-1 ring-foreground/10">
                                <h3 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{card.title}</h3>
                                <p className="mt-2 text-lg font-semibold tabular-nums text-foreground">{card.value}</p>
                                <p className="text-xs text-muted-foreground">{card.note}</p>
                            </article>
                        ))}
                    </section>

                    <Card className="min-w-0 shadow-sm">
                        <CardHeader className="gap-4">
                            <div className="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                                <div>
                                    <CardTitle>Expense ledger</CardTitle>
                                    <CardDescription>Purchases stay grouped, with the vendor, allocation, and balance on each line.</CardDescription>
                                </div>
                                <form onSubmit={submit} className="flex w-full min-w-0 max-w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
                                    <ListSearchInput
                                        value={search}
                                        onChange={setSearch}
                                        onClear={() => visit({ search: '' })}
                                        placeholder="Search expenses"
                                    />
                                    <Button type="submit" variant="outline" className={listSearchButtonClassName}>
                                        <SearchIcon data-icon="inline-start" />
                                        Search
                                    </Button>
                                </form>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {statusPills.map((pill) => (
                                    <Button
                                        key={pill.value}
                                        type="button"
                                        size="sm"
                                        variant={filters.status === pill.value ? 'default' : 'outline'}
                                        onClick={() => visit({ status: pill.value })}
                                    >
                                        {pill.label}
                                    </Button>
                                ))}
                                <select
                                    value={filters.allocation}
                                    onChange={(event) => visit({ allocation: event.target.value })}
                                    aria-label="Cost center or project"
                                    className="h-9 min-w-[12rem] shrink-0 rounded-md border border-border bg-background px-3 text-sm text-foreground"
                                >
                                    <option value="">All cost centers</option>
                                    {allocations.map((allocation) => (
                                        <option key={allocation} value={allocation}>{allocation}</option>
                                    ))}
                                </select>
                                <select
                                    value={group}
                                    onChange={(event) => {
                                        setGroup(event.target.value);
                                        visit({ group: event.target.value });
                                    }}
                                    aria-label="Filter by group"
                                    className="h-9 min-w-[12rem] shrink-0 rounded-md border border-border bg-background px-3 text-sm text-foreground"
                                >
                                    <option value="">All groups</option>
                                    {groups.filter((item) => item.name !== '').map((item) => (
                                        <option key={item.name} value={item.name}>{item.name}</option>
                                    ))}
                                </select>
                                <select
                                    value={category}
                                    onChange={(event) => {
                                        setCategory(event.target.value);
                                        visit({ category: event.target.value });
                                    }}
                                    aria-label="Filter by category"
                                    className="h-9 min-w-[12rem] shrink-0 rounded-md border border-border bg-background px-3 text-sm text-foreground"
                                >
                                    <option value="">All categories</option>
                                    {Object.entries(categories).map(([value, label]) => (
                                        <option key={value} value={value}>{label}</option>
                                    ))}
                                </select>
                                <label className="flex items-center gap-2 text-sm text-muted-foreground">
                                    From
                                    <input
                                        type="date"
                                        value={filters.from}
                                        onChange={(event) => visit({ from: event.target.value })}
                                        className="h-9 rounded-md border border-border bg-background px-2 text-sm text-foreground"
                                    />
                                </label>
                                <label className="flex items-center gap-2 text-sm text-muted-foreground">
                                    To
                                    <input
                                        type="date"
                                        value={filters.to}
                                        onChange={(event) => visit({ to: event.target.value })}
                                        className="h-9 rounded-md border border-border bg-background px-2 text-sm text-foreground"
                                    />
                                </label>
                            </div>
                        </CardHeader>
                        <CardContent className="min-w-0">
                            <div className="min-w-0 max-w-full overflow-x-auto rounded-lg border border-border">
                                <table className="w-full min-w-[72rem] border-collapse text-sm text-foreground">
                                    <thead>
                                        <tr>
                                            <th className={headCell}>Ref / Receipt</th>
                                            <th className={headCell}>Date</th>
                                            <th className={headCell}>Vendor & memo</th>
                                            <th className={headCell}>Allocation</th>
                                            <th className={headCell}>Category</th>
                                            <th className={headCell}>Method</th>
                                            <th className={headCell}>Status</th>
                                            <th className={`${headCell} text-right`}>Amount</th>
                                            <th className={`${headCell} text-right`}>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {expenses.data.length > 0 ? (
                                            expenses.data.map((expense) => {
                                                const groupName = (expense.group_name || '').trim();
                                                const heading = showGroups && groupName !== previousGroup;
                                                const summaryRow = groups.find((item) => item.name === groupName);
                                                const isCollapsed = collapsed[groupName] === true;
                                                previousGroup = groupName;

                                                return (
                                                    <Fragment key={expense.id}>
                                                        {heading ? (
                                                            <tr>
                                                                <td colSpan={9} className="border-y border-border bg-muted/60 px-3 py-2">
                                                                    <div className="flex items-center justify-between gap-3">
                                                                        <button
                                                                            type="button"
                                                                            className="flex min-w-0 items-center gap-2 text-left font-semibold text-foreground"
                                                                            onClick={() => setCollapsed((current) => ({
                                                                                ...current,
                                                                                [groupName]: !current[groupName],
                                                                            }))}
                                                                        >
                                                                            <ChevronDownIcon className={`size-4 shrink-0 text-muted-foreground transition ${isCollapsed ? '-rotate-90' : ''}`} />
                                                                            <span className="truncate">{groupName || 'No group'}</span>
                                                                            <span className="shrink-0 text-xs font-medium text-muted-foreground">
                                                                                {summaryRow ? `${summaryRow.count} ${summaryRow.count === 1 ? 'item' : 'items'}` : ''}
                                                                            </span>
                                                                        </button>
                                                                        <span className="flex shrink-0 items-center gap-3">
                                                                            <span className="text-sm font-medium tabular-nums whitespace-nowrap">
                                                                                {summaryRow ? money(summaryRow.total) : ''}
                                                                            </span>
                                                                            <DropdownMenu>
                                                                                <DropdownMenuTrigger asChild>
                                                                                    <Button type="button" variant="outline" size="icon-sm" aria-label={`Actions for ${groupName || 'this group'}`}>
                                                                                        <MoreHorizontalIcon className="size-4" />
                                                                                    </Button>
                                                                                </DropdownMenuTrigger>
                                                                                <DropdownMenuContent align="end">
                                                                                    <DropdownMenuItem onSelect={() => setShareGroup(groupName)}>
                                                                                        Share group
                                                                                    </DropdownMenuItem>
                                                                                </DropdownMenuContent>
                                                                            </DropdownMenu>
                                                                        </span>
                                                                    </div>
                                                                </td>
                                                            </tr>
                                                        ) : null}
                                                        {isCollapsed ? null : (
                                                            <tr
                                                                className="bg-background"
                                                                onMouseEnter={(event) => showReceipt(expense, event.currentTarget)}
                                                                onMouseLeave={() => setHover(null)}
                                                            >
                                                                <td className={cell}>
                                                                    <div className="flex items-center gap-2">
                                                                        {expense.receipt_url ? (
                                                                            <a href={expense.receipt_url} target="_blank" rel="noreferrer" className="shrink-0">
                                                                                {expense.receipt_preview_url ? (
                                                                                    <img
                                                                                        src={expense.receipt_preview_url}
                                                                                        alt={expense.receipt_name || 'Receipt'}
                                                                                        className="h-9 w-9 rounded border border-border bg-background object-cover"
                                                                                    />
                                                                                ) : (
                                                                                    <span className="inline-flex h-9 items-center rounded border border-border px-2 text-[11px] font-semibold tracking-wide">PDF</span>
                                                                                )}
                                                                            </a>
                                                                        ) : (
                                                                            <span className="inline-flex h-9 items-center text-xs text-muted-foreground">—</span>
                                                                        )}
                                                                        <span className="font-medium tabular-nums whitespace-nowrap">{expense.expense_number || '—'}</span>
                                                                    </div>
                                                                </td>
                                                                <td className={`${cell} whitespace-nowrap tabular-nums`}>{displayDate(expense.expense_date || expense.spent_on)}</td>
                                                                <td className={`${cell} max-w-64`}>
                                                                    <span className="block truncate font-semibold">{expense.vendor_name || expense.payee}</span>
                                                                    <span className="block truncate text-xs text-muted-foreground">{expense.description}</span>
                                                                </td>
                                                                <td className={cell}>
                                                                    {expense.department_or_project ? (
                                                                        <Badge variant="outline" className="max-w-40 truncate">{expense.department_or_project}</Badge>
                                                                    ) : (
                                                                        <span className="text-muted-foreground">—</span>
                                                                    )}
                                                                </td>
                                                                <td className={cell}>
                                                                    <Badge variant="outline" className="max-w-32 truncate">{expense.category_label}</Badge>
                                                                </td>
                                                                <td className={`${cell} whitespace-nowrap`}>{expense.payment_method}</td>
                                                                <td className={cell}>
                                                                    <div className="flex flex-col items-start gap-1">
                                                                        <Badge variant="outline" className={`whitespace-nowrap ${statusTone(expense.payment_status)}`}>
                                                                            {statusLabel(expense.payment_status)}
                                                                        </Badge>
                                                                        {expense.is_recurring ? (
                                                                            <Badge variant="outline" className="gap-1 whitespace-nowrap border-emerald-300 text-emerald-800 dark:border-emerald-800 dark:text-emerald-200">
                                                                                <RepeatIcon className="size-3" />
                                                                                Recurring
                                                                                {expense.next_billing_date ? ` · next ${displayDate(expense.next_billing_date)}` : ''}
                                                                            </Badge>
                                                                        ) : null}
                                                                    </div>
                                                                </td>
                                                                <td className={`${cell} whitespace-nowrap text-right tabular-nums`}>
                                                                    <div className="font-semibold">{money(expense.amount)}</div>
                                                                    <div className="text-xs text-muted-foreground">Paid {money(expense.paid_amount)}</div>
                                                                    <div className="text-xs text-muted-foreground">Due {money(expense.balance)}</div>
                                                                </td>
                                                                <td className={`${cell} text-right`}>
                                                                    <DropdownMenu>
                                                                        <DropdownMenuTrigger asChild>
                                                                            <Button type="button" variant="outline" size="icon-sm" aria-label={`Actions for ${expense.expense_number || expense.description}`}>
                                                                                <MoreHorizontalIcon className="size-4" />
                                                                            </Button>
                                                                        </DropdownMenuTrigger>
                                                                        <DropdownMenuContent align="end">
                                                                            {expense.receipt_url ? (
                                                                                <DropdownMenuItem asChild>
                                                                                    <a href={expense.receipt_url} target="_blank" rel="noreferrer">View receipt</a>
                                                                                </DropdownMenuItem>
                                                                            ) : null}
                                                                            <DropdownMenuItem onSelect={() => openEditor(expense)}>
                                                                                Edit
                                                                            </DropdownMenuItem>
                                                                            <DropdownMenuItem
                                                                                onSelect={() => router.post(route('admin.expenses.paid', expense.id), {}, { preserveScroll: true })}
                                                                            >
                                                                                Mark paid
                                                                            </DropdownMenuItem>
                                                                            <DropdownMenuItem onSelect={() => setConfirming(expense.id)}>
                                                                                Delete
                                                                            </DropdownMenuItem>
                                                                        </DropdownMenuContent>
                                                                    </DropdownMenu>
                                                                </td>
                                                            </tr>
                                                        )}
                                                    </Fragment>
                                                );
                                            })
                                        ) : (
                                            <tr>
                                                <td className="px-4 py-10 text-center text-sm text-muted-foreground" colSpan={9}>
                                                    No expenses found.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                            <PaginationNav paginator={expenses} itemLabel="expenses" />
                            <AlertDialog open={pendingDelete !== null} onOpenChange={(open) => { if (!open && !deleting) { setConfirming(null); } }}>
                                <AlertDialogContent>
                                    <AlertDialogHeader>
                                        <AlertDialogTitle>Delete this expense?</AlertDialogTitle>
                                        <AlertDialogDescription>
                                            {pendingDelete
                                                ? `This removes ${pendingDelete.description}${pendingDelete.group_name ? ` from ${pendingDelete.group_name}` : ''} and its receipt.`
                                                : 'This removes the expense and its receipt.'}
                                        </AlertDialogDescription>
                                    </AlertDialogHeader>
                                    <AlertDialogFooter>
                                        <AlertDialogCancel disabled={deleting}>No, keep it</AlertDialogCancel>
                                        <AlertDialogAction
                                            disabled={deleting || pendingDelete === null}
                                            className="bg-rose-600 text-white hover:bg-rose-700"
                                            onClick={(event) => {
                                                event.preventDefault();

                                                if (!pendingDelete) {
                                                    return;
                                                }

                                                setDeleting(true);
                                                router.delete(route('admin.expenses.destroy', pendingDelete.id), {
                                                    preserveScroll: true,
                                                    onFinish: () => {
                                                        setDeleting(false);
                                                        setConfirming(null);
                                                    },
                                                });
                                            }}
                                        >
                                            {deleting ? 'Deleting…' : 'Yes, delete it'}
                                        </AlertDialogAction>
                                    </AlertDialogFooter>
                                </AlertDialogContent>
                            </AlertDialog>
                            <ShareExpensesDialog group={shareGroup} onClose={() => setShareGroup(null)} />
                            <Dialog open={editorOpen} onOpenChange={setEditorOpen}>
                                <DialogContent className="max-h-[90vh] max-w-5xl overflow-y-auto">
                                    <DialogHeader>
                                        <DialogTitle>{editorExpense ? 'Edit expense' : 'Add expense'}</DialogTitle>
                                        <DialogDescription>
                                            {editorExpense?.expense_number || 'Record the vendor, allocation, and receipt.'}
                                        </DialogDescription>
                                    </DialogHeader>
                                    {editorOpen ? (
                                        <ExpenseForm
                                            key={editorExpense?.id ?? 'new'}
                                            embedded
                                            onCancel={() => setEditorOpen(false)}
                                            action={editorExpense ? route('admin.expenses.update', editorExpense.id) : route('admin.expenses.store')}
                                            title={editorExpense ? 'Expense information' : 'New expense'}
                                            description="Vendor, allocation, amount, and receipt."
                                            expense={editorExpense}
                                            people={editor.people}
                                            categoryChoices={editor.categoryChoices}
                                            groups={editor.groups}
                                            payees={editor.payees}
                                            paymentStatuses={editor.paymentStatuses}
                                            paymentMethods={editor.paymentMethods}
                                            projects={editor.projects}
                                            approvalStatuses={editor.approvalStatuses}
                                            ledgerMethods={editor.ledgerMethods}
                                            allocationChoices={editor.allocationChoices}
                                        />
                                    ) : null}
                                </DialogContent>
                            </Dialog>
                            {hover
                                ? createPortal(
                                    <div
                                        className="pointer-events-none fixed z-50 rounded-lg border border-border bg-background p-2 shadow-lg"
                                        style={{ top: hover.top, left: hover.left }}
                                    >
                                        <img
                                            src={hover.src}
                                            alt={hover.name}
                                            className="max-h-72 max-w-xs rounded-md bg-white object-contain"
                                        />
                                    </div>,
                                    document.body,
                                )
                                : null}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
