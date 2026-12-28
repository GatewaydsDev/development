import ActionHint from '@/Components/ActionHint';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import ConvertJobDialog from './Partials/ConvertJobDialog';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { cn } from '@/lib/utils';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { BellIcon, DownloadIcon, FolderPlusIcon, EditIcon, ExpandIcon, EyeIcon, PlusIcon, SearchIcon, UploadIcon, XIcon } from 'lucide-react';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import { FormEvent, useRef, useState } from 'react';
import { displayReminderWhen, reminderHow, reminderLabel, ReminderStatus, type ScheduledReminder } from './Partials/ReminderCards';
import ReminderDialog, { type ReminderJob, type ReminderPerson } from './Partials/ReminderDialog';

type JobRow = {
    uuid: string;
    job_code: string;
    name: string;
    customer: string | null;
    location: string | null;
    pipeline_status: string;
    status_note: string | null;
    award_status: string | null;
    current_value: string;
    material_cost: string | null;
    freight_cost: string | null;
    labor_cost: string | null;
    other_cost: string | null;
    direct_cost: string | null;
    profit: string | null;
    margin: string | null;
    deposit_due: string | null;
    next_follow_up_date: string | null;
    next_step: string | null;
    cash_flag: string | null;
    follow_up_flags: string[];
    bid_source_urls: string[];
    next_step_urls: string[];
    bid_date: string | null;
    material_payment_date: string | null;
    customer_payment_date: string | null;
    counts_in_demonstrated: boolean;
    project: string | null;
    project_edit: string | null;
    records: {
        bid: string | null;
        quotation: string | null;
        takeoff: string | null;
    };
};

type Summary = {
    pipeline_value: string;
    demonstrated_value: string;
    known_cost: string;
    known_profit: string;
    known_margin: string | null;
    deposits_due: string;
    unordered_openings: number;
    calls_this_week: number;
    active_count: number;
    hold_count: number;
    lost_count: number;
};

type LineRow = {
    uuid: string;
    job_code: string;
    name: string;
    item: string;
    status: string;
    kind: string;
};

type PaymentRow = {
    uuid: string;
    date: string;
    kind: string;
    job_code: string;
    name: string;
    customer: string | null;
    amount: string | null;
};

type DepositRow = {
    uuid: string;
    job_code: string;
    name: string;
    customer: string | null;
    amount: string;
};

type Props = {
    report: 'pipeline' | 'hold' | 'queue' | 'cash';
    filters: {
        search: string;
        start: string;
        end: string;
    };
    people: ReminderPerson[];
    catalog: ReminderJob[];
    reminders: ScheduledReminder[];
    summary: Summary;
    jobs: JobRow[];
    calls: JobRow[];
    unordered: LineRow[];
    deposits: DepositRow[];
    payments: PaymentRow[];
};

const reports = [
    { id: 'pipeline', label: 'Pipeline' },
    { id: 'hold', label: 'Lost and on hold' },
    { id: 'queue', label: 'Action queue' },
    { id: 'cash', label: 'Cash' },
] as const;

const money = (value: string | null | undefined) => {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
    }).format(Number(value));
};

const displayDate = (value: string | null) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value ?? '');

    if (!match) {
        return '—';
    }

    return `${match[2]}/${match[3]}/${match[1]}`;
};

const statusLabel = (status: string) => {
    if (status === 'on_hold') {
        return 'On hold';
    }

    if (status === 'lost') {
        return 'Lost';
    }

    return 'Active';
};

const statusVariant = (status: string): 'destructive' | 'secondary' | 'outline' => {
    if (status === 'lost') {
        return 'destructive';
    }

    if (status === 'on_hold') {
        return 'secondary';
    }

    return 'outline';
};

type ImportTab = {
    created: number;
    updated: number;
    skipped: number;
};

type ImportReport = {
    tabs: Record<string, ImportTab>;
    warnings: string[];
};

const importTabs = ['Jobs & Bids', 'Bid Versions', 'Lost Bids', 'On Hold Bids'];

function ImportSummary({ report }: { report: ImportReport }) {
    const [open, setOpen] = useState(false);
    const warnings = report.warnings ?? [];

    return (
        <section className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
            <h3 className="font-semibold">Import summary</h3>
            <div className="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                {importTabs.map((name) => {
                    const tab = report.tabs?.[name] ?? { created: 0, updated: 0, skipped: 0 };

                    return (
                        <div key={name} className="rounded-md border border-amber-200 bg-background px-3 py-2 text-foreground dark:border-amber-900">
                            <p className="font-medium">{name}</p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Created {tab.created} · Updated {tab.updated} · Skipped {tab.skipped}
                            </p>
                        </div>
                    );
                })}
            </div>
            {warnings.length > 0 ? (
                <div className="mt-3">
                    <button type="button" className="text-sm font-medium underline" onClick={() => setOpen((value) => !value)}>
                        {open ? 'Hide warnings' : `${warnings.length} warning${warnings.length === 1 ? '' : 's'}`}
                    </button>
                    {open ? (
                        <ul className="mt-2 list-disc space-y-1 pl-5">
                            {warnings.map((warning) => (
                                <li key={warning}>{warning}</li>
                            ))}
                        </ul>
                    ) : null}
                </div>
            ) : null}
        </section>
    );
}

function SourceLinks({ urls }: { urls: string[] }) {
    if (urls.length === 0) {
        return null;
    }

    return (
        <div className="mt-1 flex flex-col gap-1">
            {urls.map((url) => (
                <a key={url} href={url} target="_blank" rel="noreferrer" className="truncate text-xs font-medium text-sky-700 hover:underline dark:text-sky-300">
                    {url.replace(/^https?:\/\//, '')}
                </a>
            ))}
        </div>
    );
}

const headCell =
    'sticky top-0 z-20 border-b border-border bg-muted px-3 py-2 text-left text-[11px] font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase';
const cell = 'border-b border-border px-3 py-2.5 align-top';
const panel = 'overflow-hidden rounded-lg border border-border bg-card';

function WorkbookPicker({ importing }: { importing: boolean }) {
    const inputRef = useRef<HTMLInputElement>(null);
    const [fileName, setFileName] = useState('');

    const reset = () => {
        setFileName('');

        if (inputRef.current) {
            inputRef.current.value = '';
        }
    };

    return (
        <div className="flex min-w-0 flex-wrap items-center gap-2">
            <input
                id="project-control-workbook"
                ref={inputRef}
                name="workbook"
                type="file"
                accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                required
                className="sr-only"
                aria-label="Project control workbook"
                onChange={(event) => setFileName(event.target.files?.[0]?.name ?? '')}
            />
            <Button type="button" variant="outline" className="min-h-9 bg-background" onClick={() => inputRef.current?.click()}>
                <UploadIcon className="h-4 w-4" />
                {fileName ? 'Change file' : 'Choose workbook'}
            </Button>
            {fileName ? (
                <>
                    <span className="max-w-44 truncate text-xs text-foreground" title={fileName}>{fileName}</span>
                    <button type="button" className="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground hover:text-foreground" onClick={reset}>
                        <XIcon className="h-3.5 w-3.5" />
                        Reset
                    </button>
                    <Button type="submit" size="sm" className="min-h-9" disabled={importing}>
                        {importing ? 'Importing' : 'Import'}
                    </Button>
                </>
            ) : null}
        </div>
    );
}

function MetricCard({ label, value, note, alert = false }: { label: string; value: string; note?: string; alert?: boolean }) {
    return (
        <div className={cn('min-w-0 rounded-lg border px-3 py-3', alert ? 'border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/30' : 'border-border bg-card')}>
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="mt-1 text-xl font-semibold tabular-nums tracking-tight text-foreground">{value}</p>
            {note ? <p className="mt-1 text-pretty text-xs leading-5 text-muted-foreground" title={note}>{note}</p> : null}
        </div>
    );
}

function EmptyJobs() {
    return (
        <div className="flex flex-col items-center px-4 py-12 text-center">
            <p className="text-base font-medium text-foreground">No jobs in this report.</p>
            <p className="mt-1 max-w-md text-sm text-muted-foreground">Add a job, or choose a workbook and import it from the toolbar.</p>
            <div className="mt-4 flex flex-wrap items-center justify-center gap-2">
                <Button asChild variant="create" className="min-h-11">
                    <Link href={route('admin.project-control.create')}>
                        <PlusIcon className="h-4 w-4" />
                        Add job
                    </Link>
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    onClick={() => document.getElementById('project-control-workbook')?.click()}
                >
                    <UploadIcon className="h-4 w-4" />
                    Choose workbook
                </Button>
            </div>
        </div>
    );
}

export default function Index({
    report,
    filters,
    people,
    catalog,
    reminders,
    summary,
    jobs,
    calls,
    unordered,
    deposits,
    payments,
}: Props) {
    const page = usePage();
    const errors = page.props.errors as { workbook?: string };
    const importReport = (page.props.flash as { importReport?: ImportReport | null } | undefined)?.importReport ?? null;
    const [importing, setImporting] = useState(false);
    const [search, setSearch] = useState(filters.search);
    const [start, setStart] = useState(filters.start);
    const [end, setEnd] = useState(filters.end);
    const [reminderOpen, setReminderOpen] = useState(false);
    const [reminderJob, setReminderJob] = useState(catalog[0]?.uuid ?? '');
    const holdJobs = jobs.filter((job) => job.pipeline_status === 'on_hold');
    const lostJobs = jobs.filter((job) => job.pipeline_status === 'lost');

    const submitImport = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);

        setImporting(true);
        router.post(route('admin.project-control.import'), data, {
            forceFormData: true,
            onFinish: () => setImporting(false),
        });
    };

    const query = {
        report,
        search: search || undefined,
        start: start || undefined,
        end: end || undefined,
    };

    const applySearch = (event: FormEvent) => {
        event.preventDefault();
        router.get(route('admin.project-control.index'), query, { preserveState: true, replace: true });
    };

    const clearSearch = () => {
        setSearch('');
        setStart('');
        setEnd('');
        router.get(route('admin.project-control.index'), { report }, { preserveState: true, replace: true });
    };

    const clearSearchText = () => {
        setSearch('');
        router.get(
            route('admin.project-control.index'),
            {
                report,
                start: start || undefined,
                end: end || undefined,
            },
            { preserveState: true, replace: true },
        );
    };

    const openReminder = (uuid: string) => {
        setReminderJob(uuid);
        setReminderOpen(true);
    };

    return (
        <AuthenticatedLayout
            fullWidth
            header={
                <div className="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div className="min-w-0">
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Project control
                        </h2>
                        <p className="mt-1 max-w-2xl text-sm leading-5 text-muted-foreground">
                            Track each job, its current bid, and its openings. Pipeline value uses each active job&apos;s current value.
                        </p>
                    </div>
                    <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-end">
                        <div className="flex min-w-0 flex-wrap items-center gap-2 rounded-lg border border-border bg-muted/40 p-1.5">
                            <Button variant="outline" asChild className="min-h-9 bg-background">
                                <a href={route('admin.project-control.export', {
                                    search: filters.search || undefined,
                                    start: filters.start || undefined,
                                    end: filters.end || undefined,
                                })}>
                                    <DownloadIcon className="h-4 w-4" />
                                    Export Excel
                                </a>
                            </Button>
                            <form onSubmit={submitImport} className="min-w-0">
                                <WorkbookPicker importing={importing} />
                            </form>
                        </div>
                        <Button type="button" variant="outline" className="min-h-11" onClick={() => openReminder(catalog[0]?.uuid ?? '')}>
                            <BellIcon className="h-4 w-4" />
                            Reminder
                        </Button>
                        <Button asChild variant="create" className="min-h-11">
                            <Link href={route('admin.project-control.create')}>
                                <PlusIcon className="h-4 w-4" />
                                Add job
                            </Link>
                        </Button>
                    </div>
                </div>
            }
        >
            <Head title="Project control" />

            <div className="space-y-4 px-3 py-3 sm:space-y-6 sm:px-6 sm:py-8 lg:px-8">
                {importReport ? <ImportSummary report={importReport} /> : null}
                <form onSubmit={applySearch} className="rounded-lg border border-border bg-card p-3">
                    <div className="grid grid-cols-1 items-end gap-3 md:grid-cols-[minmax(0,1.4fr)_minmax(10.5rem,0.7fr)_minmax(10.5rem,0.7fr)_auto]">
                        <label className="block min-w-0 text-sm font-medium text-foreground">
                            Search
                            <ListSearchInput
                                value={search}
                                onChange={setSearch}
                                onClear={clearSearchText}
                                placeholder="Job, customer, or project"
                                className="mt-1 w-full"
                            />
                        </label>
                        <label className="block min-w-0 text-sm font-medium text-foreground">
                            Follow-up from
                            <input
                                type="date"
                                value={start}
                                onChange={(event) => setStart(event.target.value)}
                                className="mt-1 h-11 w-full min-w-0 rounded-md border border-border bg-background px-3 text-base font-normal text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring sm:text-sm dark:[color-scheme:dark]"
                            />
                        </label>
                        <label className="block min-w-0 text-sm font-medium text-foreground">
                            Follow-up to
                            <input
                                type="date"
                                value={end}
                                onChange={(event) => setEnd(event.target.value)}
                                className="mt-1 h-11 w-full min-w-0 rounded-md border border-border bg-background px-3 text-base font-normal text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring sm:text-sm dark:[color-scheme:dark]"
                            />
                        </label>
                        <div className="flex items-center gap-2">
                            <Button type="submit" className={`${listSearchButtonClassName} bg-emerald-600 text-white hover:bg-emerald-700`}>
                                <SearchIcon className="h-4 w-4" />
                                Search
                            </Button>
                            {search || start || end ? (
                                <Button type="button" variant="ghost" className={listSearchButtonClassName} onClick={clearSearch}>
                                    Reset
                                </Button>
                            ) : null}
                        </div>
                    </div>
                </form>

                <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.5fr)_minmax(18rem,0.9fr)]">
                    <section className="min-w-0">
                        <div className="mb-2 flex items-baseline justify-between gap-3">
                            <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">Pipeline</h3>
                            <p className="text-xs text-muted-foreground">{summary.active_count} active jobs</p>
                        </div>
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <MetricCard label="Pipeline value" value={money(summary.pipeline_value)} />
                            <MetricCard
                                label="Known margin"
                                value={summary.known_margin === null ? '—' : `${summary.known_margin}%`}
                                note={`${money(summary.known_profit)} on ${money(summary.known_cost)} known cost`}
                            />
                            <MetricCard label="Deposits due" value={money(summary.deposits_due)} note="From the deposit percent on active jobs" />
                        </div>
                    </section>
                    <section className="min-w-0">
                        <div className="mb-2 flex items-baseline justify-between gap-3">
                            <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">Follow-up</h3>
                            <p className="text-xs text-muted-foreground">Through Sunday</p>
                        </div>
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <MetricCard
                                label="Unordered openings"
                                value={summary.unordered_openings.toLocaleString()}
                                note="Active jobs with no purchase order"
                                alert={summary.unordered_openings > 0}
                            />
                            <MetricCard
                                label="Calls this week"
                                value={summary.calls_this_week.toLocaleString()}
                                note="Follow-ups due through Sunday"
                                alert={summary.calls_this_week > 0}
                            />
                        </div>
                    </section>
                </div>

                <div className="flex flex-col gap-3">
                    <nav className="flex max-w-full gap-1 overflow-x-auto rounded-lg border border-border bg-muted/50 p-1" aria-label="Reports">
                        {reports.map((item) => (
                            <Link
                                key={item.id}
                                href={route('admin.project-control.index', {
                                    report: item.id,
                                    search: filters.search || undefined,
                                    start: filters.start || undefined,
                                    end: filters.end || undefined,
                                })}
                                aria-current={report === item.id ? 'page' : undefined}
                                className={
                                    report === item.id
                                        ? 'inline-flex min-h-10 shrink-0 items-center rounded-md bg-card px-3 text-sm font-medium text-foreground shadow-sm ring-1 ring-border'
                                        : 'inline-flex min-h-10 shrink-0 items-center rounded-md px-3 text-sm font-medium text-muted-foreground hover:bg-card/70 hover:text-foreground'
                                }
                            >
                                {item.label}
                            </Link>
                        ))}
                    </nav>
                </div>
                {errors.workbook ? <p className="text-sm text-destructive">{errors.workbook}</p> : null}
                <div className="rounded-lg border border-border bg-muted/30 px-4 py-3 text-sm text-muted-foreground">
                    <p>Jobs are matched by Job ID. Changed fields and related rows are updated, duplicate spreadsheet rows are ignored, and records added by hand stay in place.</p>
                    <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-foreground">
                        <span>Demonstrated value <span className="font-medium tabular-nums">{money(summary.demonstrated_value)}</span></span>
                        <span>On hold <span className="font-medium tabular-nums">{summary.hold_count}</span></span>
                        <span>Lost <span className="font-medium tabular-nums">{summary.lost_count}</span></span>
                    </p>
                </div>

                {report === 'queue' ? <CallList calls={calls} /> : null}
                {report === 'hold' ? (
                    <div className="space-y-6">
                        <JobTable title="On hold" jobs={holdJobs} mode="hold" reminders={reminders} onRemind={openReminder} />
                        <JobTable title="Lost" jobs={lostJobs} mode="hold" reminders={reminders} onRemind={openReminder} />
                    </div>
                ) : (
                    <JobTable
                        title={reports.find((item) => item.id === report)?.label ?? 'Pipeline'}
                        jobs={jobs}
                        mode={report === 'cash' ? 'cash' : report === 'queue' ? 'queue' : 'pipeline'}
                        reminders={reminders}
                        onRemind={openReminder}
                    />
                )}

                {report === 'pipeline' ? <UnorderedTable rows={unordered} /> : null}
                {report === 'cash' ? (
                    <div className="space-y-6">
                        <DepositTable rows={deposits} />
                        <PaymentTable rows={payments} />
                    </div>
                ) : null}
            </div>
            <ReminderDialog
                open={reminderOpen}
                jobUuid={reminderJob}
                jobs={catalog}
                people={people}
                onOpenChange={setReminderOpen}
            />
        </AuthenticatedLayout>
    );
}

function CallList({ calls }: { calls: JobRow[] }) {
    return (
        <section className="space-y-3">
            <h3 className="text-base font-semibold text-rose-700 dark:text-rose-300">Who to call this week</h3>
            {calls.length === 0 ? (
                <p className="text-sm text-muted-foreground">No follow-ups are due through Sunday.</p>
            ) : (
                <div className="grid gap-3 lg:grid-cols-2">
                    {calls.map((job) => (
                        <Link
                            key={job.uuid}
                            href={route('admin.project-control.edit', job.uuid)}
                            className="rounded-lg border border-border bg-card p-4 transition hover:border-emerald-700"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="font-medium text-foreground">{job.customer || 'Customer not set'}</p>
                                    <p className="break-words text-sm text-muted-foreground">{job.job_code} · {job.name}</p>
                                </div>
                                <p className="shrink-0 text-xs font-medium text-foreground sm:text-sm">{displayDate(job.next_follow_up_date)}</p>
                            </div>
                            <div className="mt-3">
                                <ColumnText label="Next step" value={job.next_step || 'No next step recorded.'} wide />
                            </div>
                        </Link>
                    ))}
                </div>
            )}
        </section>
    );
}

function JobTable({
    title,
    jobs,
    mode,
    reminders,
    onRemind,
}: {
    title: string;
    jobs: JobRow[];
    mode: 'pipeline' | 'hold' | 'queue' | 'cash';
    reminders: ScheduledReminder[];
    onRemind: (uuid: string) => void;
}) {
    const [openReminder, setOpenReminder] = useState<ScheduledReminder | null>(null);
    const forJob = (uuid: string) => reminders.filter((reminder) => reminder.job_uuid === uuid);

    return (
        <section className={panel}>
            <div className="flex items-center justify-between border-b border-border bg-muted/40 px-4 py-3">
                <h3 className="font-semibold text-foreground">{title}</h3>
                <p className="text-sm tabular-nums text-muted-foreground">{jobs.length}</p>
            </div>
            {jobs.length === 0 ? (
                <EmptyJobs />
            ) : (
            <>
            <div className="space-y-3 p-3 xl:hidden">
                    {jobs.map((job) => (
                        <article key={job.uuid} className="rounded-lg border border-border bg-card p-3 shadow-sm sm:p-4">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <Link href={route('admin.project-control.edit', job.uuid)} className="text-base font-semibold text-emerald-700 hover:underline dark:text-emerald-300">
                                        {job.job_code}
                                    </Link>
                                    <div className="mt-1 flex flex-wrap gap-1">
                                        <Badge variant={statusVariant(job.pipeline_status)}>
                                            {statusLabel(job.pipeline_status)}
                                        </Badge>
                                        {(job.follow_up_flags ?? []).map((flag) => (
                                            <Badge key={flag} variant="secondary">{flag}</Badge>
                                        ))}
                                    </div>
                                    <SourceLinks urls={[...(job.bid_source_urls ?? []), ...(job.next_step_urls ?? [])]} />
                                    <ReminderBadges reminders={forJob(job.uuid)} onOpen={setOpenReminder} />
                                </div>
                                <p className="shrink-0 text-sm font-medium text-foreground">{money(job.current_value)}</p>
                            </div>
                            <div className="mt-2">
                                <ColumnText label="Project" value={job.name} wide />
                            </div>
                            <div className="mt-2">
                                <ColumnText label="Customer" value={job.customer} wide />
                            </div>
                            <div className="mt-3">
                                <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Records</p>
                                <RecordLinks records={job.records} />
                            </div>
                            {mode === 'hold' ? (
                                <div className="mt-2">
                                    <Badge variant={job.pipeline_status === 'lost' ? 'destructive' : 'secondary'}>{statusLabel(job.pipeline_status)}</Badge>
                                    <div className="mt-2">
                                        <ColumnText label="Status note" value={job.status_note} wide />
                                    </div>
                                </div>
                            ) : null}
                            <dl className="mt-3 grid grid-cols-2 gap-3 text-sm">
                                {mode === 'cash' ? (
                                    <>
                                        <div><dt className="text-muted-foreground">Material</dt><dd>{money(job.material_cost)}</dd></div>
                                        <div><dt className="text-muted-foreground">Freight</dt><dd>{money(job.freight_cost)}</dd></div>
                                        <div><dt className="text-muted-foreground">Labor</dt><dd>{money(job.labor_cost)}</dd></div>
                                        <div><dt className="text-muted-foreground">Other</dt><dd>{money(job.other_cost)}</dd></div>
                                        <div><dt className="text-muted-foreground">Profit</dt><dd>{money(job.profit)}</dd></div>
                                    </>
                                ) : null}
                                {mode !== 'hold' ? <div><dt className="text-muted-foreground">Margin</dt><dd>{job.margin === null ? '—' : `${job.margin}%`}</dd></div> : null}
                                {mode !== 'queue' ? <div><dt className="text-muted-foreground">Deposit</dt><dd>{money(job.deposit_due)}</dd></div> : null}
                                {mode !== 'cash' ? <div><dt className="text-muted-foreground">Follow-up</dt><dd>{displayDate(job.next_follow_up_date)}</dd></div> : null}
                                {mode === 'cash' ? (
                                    <>
                                        <div><dt className="text-muted-foreground">Material payment</dt><dd>{displayDate(job.material_payment_date)}</dd></div>
                                        <div><dt className="text-muted-foreground">Customer payment</dt><dd>{displayDate(job.customer_payment_date)}</dd></div>
                                    </>
                                ) : null}
                            </dl>
                            {mode !== 'cash' ? (
                                <div className="mt-3">
                                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Next step</p>
                                    <ColumnText label="Next step" value={job.next_step} wide />
                                </div>
                            ) : null}
                            <div className="mt-3">
                                <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Actions</p>
                                <JobActions jobUuid={job.uuid} projectUrl={job.project} />
                                <Button type="button" variant="outline" className="mt-2 min-h-11 w-full" onClick={() => onRemind(job.uuid)}>
                                    <BellIcon className="h-4 w-4" />
                                    Reminder
                                </Button>
                            </div>
                        </article>
                    ))}
            </div>
            <div className="hidden max-h-[40rem] overflow-auto xl:block">
                <table className="min-w-[72rem] border-separate border-spacing-0 text-sm">
                    <thead>
                        <tr>
                            <th className={`${headCell} left-0 z-30`}>Job</th>
                            <th className={headCell}>Project</th>
                            <th className={headCell}>Customer</th>
                            <th className={headCell}>Records</th>
                            {mode === 'hold' ? <th className={headCell}>Status</th> : null}
                            <th className={headCell}>Value</th>
                            {mode === 'cash' ? (
                                <>
                                    <th className={headCell}>Material</th>
                                    <th className={headCell}>Freight</th>
                                    <th className={headCell}>Labor</th>
                                    <th className={headCell}>Other</th>
                                    <th className={headCell}>Profit</th>
                                </>
                            ) : null}
                            {mode !== 'hold' ? <th className={headCell}>Margin</th> : null}
                            {mode !== 'queue' ? <th className={headCell}>Deposit</th> : null}
                            {mode !== 'cash' ? <th className={headCell}>Follow-up</th> : null}
                            {mode === 'cash' ? (
                                <>
                                    <th className={headCell}>Material payment</th>
                                    <th className={headCell}>Customer payment</th>
                                </>
                            ) : (
                                <th className={headCell}>Next step</th>
                            )}
                            <th className={`${headCell} text-right`}>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                            {jobs.map((job) => (
                                <tr key={job.uuid} className="hover:bg-muted/40">
                                    <td className={`${cell} sticky left-0 z-10 whitespace-nowrap bg-card font-medium`}>
                                        <Link href={route('admin.project-control.edit', job.uuid)} className="text-emerald-700 hover:underline dark:text-emerald-300">
                                            {job.job_code}
                                        </Link>
                                        <div className="mt-1">
                                            <Badge variant={statusVariant(job.pipeline_status)}>
                                                {statusLabel(job.pipeline_status)}
                                            </Badge>
                                        </div>
                                        {(job.follow_up_flags ?? []).length > 0 ? (
                                            <div className="mt-1 flex flex-wrap gap-1">
                                                {job.follow_up_flags.map((flag) => (
                                                    <Badge key={flag} variant="secondary">{flag}</Badge>
                                                ))}
                                            </div>
                                        ) : null}
                                        <SourceLinks urls={[...(job.bid_source_urls ?? []), ...(job.next_step_urls ?? [])]} />
                                        <ReminderBadges reminders={forJob(job.uuid)} onOpen={setOpenReminder} />
                                        <button type="button" className="mt-1 block text-xs font-medium text-emerald-700 hover:underline dark:text-emerald-300" onClick={() => onRemind(job.uuid)}>
                                            Reminder
                                        </button>
                                    </td>
                                    <td className={cell}>
                                        <ColumnText label="Project" value={job.name} />
                                        {job.counts_in_demonstrated ? <Badge variant="secondary" className="mt-1">Demonstrated</Badge> : null}
                                    </td>
                                    <td className={cell}>
                                        <ColumnText label="Customer" value={job.customer} />
                                    </td>
                                    <td className={cell}>
                                        <RecordLinks records={job.records} />
                                    </td>
                                    {mode === 'hold' ? (
                                        <td className={cell}>
                                            <Badge variant={job.pipeline_status === 'lost' ? 'destructive' : 'secondary'}>{statusLabel(job.pipeline_status)}</Badge>
                                            <div className="mt-1">
                                                <ColumnText label="Status note" value={job.status_note} />
                                            </div>
                                        </td>
                                    ) : null}
                                    <td className={`${cell} whitespace-nowrap text-right tabular-nums`}>{money(job.current_value)}</td>
                                    {mode === 'cash' ? (
                                        <>
                                            <td className={`${cell} whitespace-nowrap text-right tabular-nums`}>{money(job.material_cost)}</td>
                                            <td className={`${cell} whitespace-nowrap text-right tabular-nums`}>{money(job.freight_cost)}</td>
                                            <td className={`${cell} whitespace-nowrap text-right tabular-nums`}>{money(job.labor_cost)}</td>
                                            <td className={`${cell} whitespace-nowrap text-right tabular-nums`}>{money(job.other_cost)}</td>
                                            <td className={`${cell} whitespace-nowrap text-right tabular-nums`}>{money(job.profit)}</td>
                                        </>
                                    ) : null}
                                    {mode !== 'hold' ? <td className={`${cell} whitespace-nowrap text-right tabular-nums`}>{job.margin === null ? '—' : `${job.margin}%`}</td> : null}
                                    {mode !== 'queue' ? <td className={`${cell} whitespace-nowrap text-right tabular-nums`}>{money(job.deposit_due)}</td> : null}
                                    {mode !== 'cash' ? (
                                        <td className={`${cell} whitespace-nowrap`}>
                                            <div>{displayDate(job.next_follow_up_date)}</div>
                                            {job.bid_date ? <div className="text-xs text-muted-foreground">Bid {displayDate(job.bid_date)}</div> : null}
                                        </td>
                                    ) : null}
                                    {mode === 'cash' ? (
                                        <>
                                            <td className={`${cell} whitespace-nowrap`}>{displayDate(job.material_payment_date)}</td>
                                            <td className={`${cell} whitespace-nowrap`}>{displayDate(job.customer_payment_date)}</td>
                                        </>
                                    ) : (
                                        <td className={cell}>
                                            <ColumnText label="Next step" value={job.next_step} />
                                        </td>
                                    )}
                                    <td className={`${cell} whitespace-nowrap`}>
                                        <div className="flex justify-end">
                                            <JobActions jobUuid={job.uuid} projectUrl={job.project} />
                                        </div>
                                    </td>
                                </tr>
                            ))}
                    </tbody>
                </table>
            </div>
            </>
            )}
            <Dialog open={openReminder !== null} onOpenChange={(open) => { if (!open) setOpenReminder(null); }}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{openReminder ? reminderLabel(openReminder) : 'Reminder'}</DialogTitle>
                        <DialogDescription>
                            {openReminder ? `${openReminder.job_code} · ${openReminder.job_name}` : ''}
                        </DialogDescription>
                    </DialogHeader>
                    {openReminder ? (
                        <table className="w-full text-sm">
                            <tbody>
                                <tr className="border-t border-border">
                                    <th className="w-24 py-2 pr-3 text-left font-medium text-muted-foreground">When</th>
                                    <td className="py-2 text-right text-foreground">{displayReminderWhen(openReminder.remind_at)}</td>
                                </tr>
                                <tr className="border-t border-border">
                                    <th className="py-2 pr-3 text-left font-medium text-muted-foreground">Who</th>
                                    <td className="py-2 text-right text-foreground">{openReminder.user_name || '—'}</td>
                                </tr>
                                <tr className="border-t border-border">
                                    <th className="py-2 pr-3 text-left font-medium text-muted-foreground">How</th>
                                    <td className="py-2 text-right text-foreground">{reminderHow(openReminder)}</td>
                                </tr>
                                <tr className="border-t border-border">
                                    <th className="py-2 pr-3 text-left font-medium text-muted-foreground">Status</th>
                                    <td className="py-2 text-right"><ReminderStatus status={openReminder.status} /></td>
                                </tr>
                            </tbody>
                        </table>
                    ) : null}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setOpenReminder(null)}>Close</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}

function ReminderBadges({ reminders, onOpen }: { reminders: ScheduledReminder[]; onOpen: (reminder: ScheduledReminder) => void }) {
    if (reminders.length === 0) {
        return null;
    }

    return (
        <div className="mt-1 flex max-w-48 flex-wrap gap-1">
            {reminders.map((reminder) => (
                <button
                    key={reminder.uuid}
                    type="button"
                    title={reminderLabel(reminder)}
                    className="max-w-40 truncate rounded-full bg-rose-600 px-2 py-0.5 text-xs font-medium text-white hover:bg-rose-700"
                    onClick={() => onOpen(reminder)}
                >
                    {reminderLabel(reminder)}
                </button>
            ))}
        </div>
    );
}

function JobActions({ jobUuid, projectUrl }: { jobUuid: string; projectUrl: string | null }) {
    const [convert, setConvert] = useState(false);
    const jobHref = route('admin.project-control.edit', jobUuid);

    return (
        <div className="mt-2 flex flex-wrap gap-2 md:mt-0 md:justify-end md:gap-1">
            <ActionHint hint="View job">
                <Button
                    asChild
                    variant="outline"
                    size="icon-sm"
                    className="size-11 border-indigo-200 text-indigo-600 hover:bg-indigo-50 hover:text-indigo-700 dark:border-indigo-800/60 dark:text-indigo-400 dark:hover:bg-indigo-950/40 md:size-8"
                >
                    <Link href={jobHref} aria-label="View job">
                        <EyeIcon className="size-4" />
                    </Link>
                </Button>
            </ActionHint>
            {projectUrl ? (
                <ActionHint hint="View project">
                    <Button
                        asChild
                        variant="outline"
                        size="icon-sm"
                        className="size-11 border-emerald-200 text-emerald-600 hover:bg-emerald-50 hover:text-emerald-700 dark:border-emerald-800/60 dark:text-emerald-400 dark:hover:bg-emerald-950/40 md:size-8"
                    >
                        <Link href={projectUrl} aria-label="View project">
                            <FolderPlusIcon className="size-4" />
                        </Link>
                    </Button>
                </ActionHint>
            ) : (
                <ActionHint hint="Create a project from this job">
                    <Button
                        variant="outline"
                        size="icon-sm"
                        className="size-11 border-emerald-200 text-emerald-600 hover:bg-emerald-50 hover:text-emerald-700 dark:border-emerald-800/60 dark:text-emerald-400 dark:hover:bg-emerald-950/40 md:size-8"
                        aria-label="Create project from this job"
                        onClick={() => setConvert(true)}
                    >
                        <FolderPlusIcon className="size-4" />
                    </Button>
                </ActionHint>
            )}
            <ConvertJobDialog kind={convert ? 'project' : null} jobUuid={jobUuid} onClose={() => setConvert(false)} />
            <ActionHint hint="Edit job">
                <Button
                    asChild
                    variant="outline"
                    size="icon-sm"
                    className="size-11 border-amber-200 text-amber-600 hover:bg-amber-50 hover:text-amber-700 dark:border-amber-800/60 dark:text-amber-400 dark:hover:bg-amber-950/40 md:size-8"
                >
                    <Link href={jobHref} aria-label="Edit job">
                        <EditIcon className="size-4" />
                    </Link>
                </Button>
            </ActionHint>
        </div>
    );
}

function groupUnordered(rows: LineRow[]) {
    const groups: Array<{ uuid: string; job_code: string; name: string; items: LineRow[] }> = [];
    const byJob = new Map<string, (typeof groups)[number]>();

    rows.forEach((row) => {
        const existing = byJob.get(row.uuid);

        if (existing) {
            existing.items.push(row);

            return;
        }

        const group = { uuid: row.uuid, job_code: row.job_code, name: row.name, items: [row] };
        byJob.set(row.uuid, group);
        groups.push(group);
    });

    return groups;
}

function UnorderedItems({ items }: { items: LineRow[] }) {
    return (
        <ul className="space-y-2">
            {items.map((item, index) => (
                <li key={`${item.kind}-${item.item}-${index}`} className="rounded-md border border-border bg-background px-3 py-2">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{item.kind}</p>
                    <p className="break-words text-sm text-foreground">{item.item || '—'}</p>
                    <p className="break-words text-sm text-muted-foreground">{item.status || 'Not ordered'}</p>
                </li>
            ))}
        </ul>
    );
}

function UnorderedTable({ rows }: { rows: LineRow[] }) {
    const groups = groupUnordered(rows);

    return (
        <section className={panel}>
            <div className="flex items-center justify-between border-b border-border bg-muted/40 px-4 py-3">
                <h3 className="font-semibold text-foreground">Openings still unordered</h3>
                <p className="text-sm text-muted-foreground">{groups.length}</p>
            </div>
            <div className="space-y-3 p-3 md:hidden">
                {groups.length === 0 ? (
                    <p className="text-sm text-muted-foreground">Every active opening has an order or is closed.</p>
                ) : (
                    groups.map((group) => (
                        <article key={group.uuid} className="rounded-lg border border-border bg-card p-4">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <Link href={`${route('admin.project-control.edit', group.uuid)}#unordered`} className="font-medium text-emerald-700 hover:underline dark:text-emerald-300">
                                        {group.job_code}
                                    </Link>
                                    <p className="break-words text-sm text-muted-foreground">{group.name}</p>
                                </div>
                                <p className="shrink-0 text-sm text-muted-foreground">{group.items.length} unordered</p>
                            </div>
                            <div className="mt-3">
                                <UnorderedItems items={group.items} />
                            </div>
                        </article>
                    ))
                )}
            </div>
            <div className="hidden max-h-96 overflow-auto md:block">
                <table className="min-w-full border-separate border-spacing-0 text-sm">
                    <thead>
                        <tr>
                            <th className={headCell}>Job</th>
                            <th className={headCell}>Unordered</th>
                        </tr>
                    </thead>
                    <tbody>
                        {groups.length === 0 ? (
                            <tr>
                                <td className={cell} colSpan={2}>Every active opening has an order or is closed.</td>
                            </tr>
                        ) : (
                            groups.map((group) => (
                                <tr key={group.uuid}>
                                    <td className={`${cell} w-48 whitespace-nowrap align-top`}>
                                        <Link href={`${route('admin.project-control.edit', group.uuid)}#unordered`} className="font-medium text-emerald-700 hover:underline dark:text-emerald-300">
                                            {group.job_code}
                                        </Link>
                                        <p className="max-w-48 whitespace-normal break-words text-muted-foreground">{group.name}</p>
                                        <p className="mt-1 text-xs text-muted-foreground">{group.items.length} unordered</p>
                                    </td>
                                    <td className={cell}>
                                        <UnorderedItems items={group.items} />
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

function DepositTable({ rows }: { rows: DepositRow[] }) {
    return (
        <section className={panel}>
            <div className="border-b border-border bg-muted/40 px-4 py-3">
                <h3 className="font-semibold text-foreground">Deposits due</h3>
            </div>
            <div className="space-y-3 p-3 md:hidden">
                {rows.length === 0 ? (
                    <p className="text-sm text-muted-foreground">No active job has a deposit percent.</p>
                ) : (
                    rows.map((row) => (
                        <article key={row.uuid} className="rounded-lg border border-border bg-card p-4">
                            <Link href={route('admin.project-control.edit', row.uuid)} className="font-medium text-emerald-700 hover:underline dark:text-emerald-300">
                                {row.job_code}
                            </Link>
                            <div className="mt-2"><ColumnText label="Project" value={row.name} wide /></div>
                            <div className="mt-2"><ColumnText label="Customer" value={row.customer} wide /></div>
                            <p className="mt-2 text-sm font-medium">{money(row.amount)}</p>
                        </article>
                    ))
                )}
            </div>
            <div className="hidden md:block">
            <table className="min-w-full text-sm">
                <thead>
                    <tr>
                        <th className={headCell}>Job</th>
                        <th className={headCell}>Customer</th>
                        <th className={headCell}>Amount</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.length === 0 ? (
                        <tr>
                            <td className={cell} colSpan={3}>No active job has a deposit percent.</td>
                        </tr>
                    ) : (
                        rows.map((row) => (
                            <tr key={row.uuid}>
                                <td className={cell}>
                                    <Link href={route('admin.project-control.edit', row.uuid)} className="font-medium text-emerald-700 hover:underline dark:text-emerald-300">
                                        {row.job_code}
                                    </Link>
                                    <ColumnText label="Project" value={row.name} />
                                </td>
                                <td className={cell}><ColumnText label="Customer" value={row.customer} /></td>
                                <td className={cell}>{money(row.amount)}</td>
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
            </div>
        </section>
    );
}

function PaymentTable({ rows }: { rows: PaymentRow[] }) {
    return (
        <section className={panel}>
            <div className="border-b border-border bg-muted/40 px-4 py-3">
                <h3 className="font-semibold text-foreground">Expected payments</h3>
            </div>
            <div className="space-y-3 p-3 md:hidden">
                {rows.length === 0 ? (
                    <p className="text-sm text-muted-foreground">No material or customer payment dates are set.</p>
                ) : (
                    rows.map((row, index) => (
                        <article key={`${row.uuid}-${row.kind}-${index}`} className="rounded-lg border border-border bg-card p-4">
                            <p className="text-sm text-muted-foreground">{displayDate(row.date)} · {row.kind}</p>
                            <Link href={route('admin.project-control.edit', row.uuid)} className="mt-2 block font-medium text-emerald-700 hover:underline dark:text-emerald-300">
                                {row.job_code}
                            </Link>
                            <div className="mt-2"><ColumnText label="Project" value={row.name} wide /></div>
                            <p className="mt-2 text-sm font-medium">{money(row.amount)}</p>
                        </article>
                    ))
                )}
            </div>
            <div className="hidden md:block">
            <table className="min-w-full text-sm">
                <thead>
                    <tr>
                        <th className={headCell}>Date</th>
                        <th className={headCell}>Kind</th>
                        <th className={headCell}>Job</th>
                        <th className={headCell}>Amount</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.length === 0 ? (
                        <tr>
                            <td className={cell} colSpan={4}>No material or customer payment dates are set.</td>
                        </tr>
                    ) : (
                        rows.map((row, index) => (
                            <tr key={`${row.uuid}-${row.kind}-${index}`}>
                                <td className={cell}>{displayDate(row.date)}</td>
                                <td className={cell}>{row.kind}</td>
                                <td className={cell}>
                                    <Link href={route('admin.project-control.edit', row.uuid)} className="font-medium text-emerald-700 hover:underline dark:text-emerald-300">
                                        {row.job_code}
                                    </Link>
                                    <ColumnText label="Project" value={row.name} />
                                </td>
                                <td className={cell}>{money(row.amount)}</td>
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
            </div>
        </section>
    );
}

function RecordLinks({ records }: { records: JobRow['records'] }) {
    const items = [
        { label: 'Bid', href: records.bid },
        { label: 'Quotation', href: records.quotation },
        { label: 'Takeoff', href: records.takeoff },
    ];

    return (
        <div className="flex flex-wrap gap-1.5">
            {items.map((item) => item.href ? (
                <Link
                    key={item.label}
                    href={item.href}
                    className="inline-flex min-h-11 items-center rounded-full bg-emerald-100 px-3 text-sm font-medium text-emerald-800 hover:bg-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-200 dark:hover:bg-emerald-900/60"
                >
                    {item.label}
                </Link>
            ) : (
                <span key={item.label} className="inline-flex min-h-11 items-center rounded-full bg-muted px-3 text-sm text-muted-foreground">
                    No {item.label.toLowerCase()}
                </span>
            ))}
        </div>
    );
}

function ColumnText({ label, value, wide = false }: { label: string; value: string | null; wide?: boolean }) {
    const [open, setOpen] = useState(false);
    const text = (value ?? '').trim();

    if (text === '') {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <div className={wide ? 'flex items-start gap-2' : 'flex max-w-44 items-start gap-2 xl:max-w-56'}>
            <p className="line-clamp-2 min-w-0 flex-1 break-words">{text}</p>
            {text.length > 42 ? (
                <Button type="button" variant="outline" className="h-11 w-11 shrink-0 px-0" aria-label={`View ${label}`} onClick={() => setOpen(true)}>
                    <ExpandIcon className="h-4 w-4" />
                </Button>
            ) : null}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[85vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{label}</DialogTitle>
                        <DialogDescription className="sr-only">Full text for {label}.</DialogDescription>
                    </DialogHeader>
                    <p className="whitespace-pre-wrap break-words pr-8 text-base text-foreground sm:text-sm">{text}</p>
                    <DialogFooter>
                        <Button type="button" variant="outline" className="min-h-11 w-full sm:w-auto" onClick={() => setOpen(false)}>
                            Close
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
