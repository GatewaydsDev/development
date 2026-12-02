import PaginationNav from '@/Components/PaginationNav';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowDownIcon, ArrowUpIcon, LandmarkIcon, SearchIcon } from 'lucide-react';
import { FormEvent, ReactNode, useState } from 'react';
import type { OpportunityFilters, OpportunityPaginator, OpportunityQuota, OpportunityRow, OpportunitySummary } from './types';

type IndexProps = {
    filters: OpportunityFilters;
    summary: OpportunitySummary;
    opportunities: OpportunityPaginator;
    quota: OpportunityQuota;
    states: string[];
    types: string[];
};

const fieldClassName =
    'h-11 w-full min-w-0 max-w-full rounded-md border border-border bg-background px-3 text-sm text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring';

const sortChoices = [
    ['posted_date', 'Posted date'],
    ['response_deadline', 'Response deadline'],
    ['title', 'Opportunity title'],
    ['solicitation_number', 'Solicitation number'],
    ['agency', 'Agency'],
    ['type', 'Type'],
    ['location', 'Location'],
    ['status', 'Status'],
] as const;

const formatWhen = (value?: string | null) => {
    if (!value) {
        return 'Not listed';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' }).format(date);
};

const queryFor = (filters: OpportunityFilters, extra: Partial<OpportunityFilters> = {}) => {
    const next = { ...filters, ...extra };
    const query: Record<string, string> = {};

    (Object.keys(next) as Array<keyof OpportunityFilters>).forEach((key) => {
        const value = next[key];

        if (value) {
            query[key] = value;
        }
    });

    return query;
};

export default function Index({ filters, summary, opportunities, quota, states, types }: IndexProps) {
    const [form, setForm] = useState({
        keywords: filters.keywords ?? '',
        state: filters.state ?? '',
        type: filters.type ?? '',
        posted_from: filters.posted_from ?? '',
        posted_to: filters.posted_to ?? '',
        deadline_from: filters.deadline_from ?? '',
        deadline_to: filters.deadline_to ?? '',
        naics: filters.naics ?? '',
    });
    const [syncForm, setSyncForm] = useState({
        posted_from: filters.posted_from ?? '',
        posted_to: filters.posted_to ?? '',
    });
    const largestState = Math.max(1, ...summary.by_state.map((row) => row.total));

    const search = (event: FormEvent) => {
        event.preventDefault();

        router.get(
            route('admin.sam-gov.opportunities.search'),
            queryFor(filters, form),
            { preserveState: true, replace: true },
        );
    };

    return (
        <AuthenticatedLayout
            header={
                <div>
                    <nav className="flex flex-wrap items-center gap-2 text-sm font-medium text-muted-foreground">
                        <span>Government</span>
                        <span>/</span>
                        <span className="text-foreground">Opportunities</span>
                    </nav>
                    <h2 className="text-lg font-semibold leading-tight wrap-break-word text-emerald-700 sm:text-xl dark:text-emerald-300">
                        Government opportunities
                    </h2>
                </div>
            }
        >
            <Head title="Government opportunities" />

            <div className="min-w-0 py-6 sm:py-8">
                <div className="flex w-full min-w-0 flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    {quota.exhausted ? (
                        <div role="alert" className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                            <p className="font-medium">SAM.gov daily limit reached</p>
                            <p className="mt-1 wrap-break-word">{quota.message}</p>
                            <p className="mt-1 text-amber-800 dark:text-amber-200">
                                Saved opportunities stay in this directory. SAM.gov will not be called again until the daily limit resets
                                {quota.recorded_at ? ` (last reported ${formatWhen(quota.recorded_at)})` : ''}.
                            </p>
                        </div>
                    ) : null}
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <Stat label="Total opportunities" value={summary.total} />
                        <Stat label="New opportunities" value={summary.new} detail="Posted in the last 7 days" />
                        <Stat label="Upcoming deadlines" value={summary.upcoming_deadlines} detail="Response date still ahead" />
                        <Stat label="States" value={summary.by_state.length} detail="Places of performance saved" />
                    </div>

                    <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(16rem,0.8fr)]">
                        <Card>
                            <CardHeader>
                                <CardTitle>Opportunities by state</CardTitle>
                                <CardDescription>Saved notices grouped by place of performance.</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {summary.by_state.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">No states saved yet.</p>
                                ) : (
                                    summary.by_state.map((row) => (
                                        <div key={row.state}>
                                            <div className="mb-1 flex items-center justify-between text-sm">
                                                <span className="font-medium">{row.state}</span>
                                                <span className="text-muted-foreground">{row.total}</span>
                                            </div>
                                            <div className="h-2 overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className="h-full rounded-full bg-emerald-600 dark:bg-emerald-400"
                                                    style={{ width: `${Math.max(8, (row.total / largestState) * 100)}%` }}
                                                />
                                            </div>
                                        </div>
                                    ))
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Recent opportunities</CardTitle>
                                <CardDescription>Latest posted notices in the local directory.</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {summary.recent.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">No opportunities saved yet.</p>
                                ) : (
                                    summary.recent.map((opportunity) => (
                                        <Link
                                            key={opportunity.id}
                                            href={route('admin.sam-gov.opportunities.show', opportunity.id)}
                                            className="block rounded-lg border border-border px-3 py-2 transition hover:bg-muted/50"
                                        >
                                            <p className="font-medium leading-snug wrap-break-word">{opportunity.title}</p>
                                            <p className="mt-1 text-sm text-muted-foreground wrap-break-word">
                                                {formatWhen(opportunity.posted_date)} · {opportunity.location}
                                            </p>
                                        </Link>
                                    ))
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="border-sky-200 shadow-sm dark:border-sky-900">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <LandmarkIcon className="size-4 text-sky-600 dark:text-sky-300" />
                                Search saved opportunities
                            </CardTitle>
                            <CardDescription>
                                Filters search the local database. They do not call SAM.gov.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={search} className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                <Field label="Keywords">
                                    <input
                                        value={form.keywords}
                                        onChange={(event) => setForm({ ...form, keywords: event.target.value })}
                                        className={fieldClassName}
                                        placeholder="Title, agency, or notice"
                                    />
                                </Field>
                                <Field label="State">
                                    <select
                                        value={form.state}
                                        onChange={(event) => setForm({ ...form, state: event.target.value })}
                                        className={fieldClassName}
                                    >
                                        <option value="">Any state</option>
                                        {states.map((state) => (
                                            <option key={state} value={state}>{state}</option>
                                        ))}
                                    </select>
                                </Field>
                                <Field label="Opportunity type">
                                    <select
                                        value={form.type}
                                        onChange={(event) => setForm({ ...form, type: event.target.value })}
                                        className={fieldClassName}
                                    >
                                        <option value="">Any type</option>
                                        {types.map((type) => (
                                            <option key={type} value={type}>{type}</option>
                                        ))}
                                    </select>
                                </Field>
                                <Field label="NAICS code">
                                    <input
                                        value={form.naics}
                                        onChange={(event) => setForm({ ...form, naics: event.target.value })}
                                        className={fieldClassName}
                                        placeholder="238350"
                                    />
                                </Field>
                                <Field label="Posted from">
                                    <input
                                        type="date"
                                        value={form.posted_from}
                                        onChange={(event) => setForm({ ...form, posted_from: event.target.value })}
                                        className={fieldClassName}
                                    />
                                </Field>
                                <Field label="Posted to">
                                    <input
                                        type="date"
                                        value={form.posted_to}
                                        onChange={(event) => setForm({ ...form, posted_to: event.target.value })}
                                        className={fieldClassName}
                                    />
                                </Field>
                                <Field label="Deadline from">
                                    <input
                                        type="date"
                                        value={form.deadline_from}
                                        onChange={(event) => setForm({ ...form, deadline_from: event.target.value })}
                                        className={fieldClassName}
                                    />
                                </Field>
                                <Field label="Deadline to">
                                    <input
                                        type="date"
                                        value={form.deadline_to}
                                        onChange={(event) => setForm({ ...form, deadline_to: event.target.value })}
                                        className={fieldClassName}
                                    />
                                </Field>
                                <div className="flex flex-col gap-2 sm:col-span-2 sm:flex-row xl:col-span-4">
                                    <Button type="submit" className="h-11 w-full sm:w-auto">
                                        <SearchIcon className="size-4" />
                                        Search
                                    </Button>
                                    <Button asChild variant="outline" className="h-11 w-full sm:w-auto">
                                        <Link href={route('admin.sam-gov.opportunities.index')}>Clear</Link>
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Opportunity directory</CardTitle>
                            <CardDescription>{opportunities.total} matching saved notices.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <label className="grid gap-1 text-sm font-medium xl:hidden">
                                <span>Sort</span>
                                <select
                                    value={`${filters.sort}:${filters.direction}`}
                                    onChange={(event) => {
                                        const [sort, direction] = event.target.value.split(':');
                                        router.get(
                                            route('admin.sam-gov.opportunities.search'),
                                            queryFor(filters, {
                                                sort,
                                                direction: direction === 'asc' ? 'asc' : 'desc',
                                            }),
                                            { preserveState: true, replace: true },
                                        );
                                    }}
                                    className={fieldClassName}
                                >
                                    {sortChoices.flatMap(([column, label]) => [
                                        <option key={`${column}:desc`} value={`${column}:desc`}>{label}, newest or Z to A</option>,
                                        <option key={`${column}:asc`} value={`${column}:asc`}>{label}, oldest or A to Z</option>,
                                    ])}
                                </select>
                            </label>
                            <div className="space-y-3 xl:hidden">
                                {opportunities.data.length === 0 ? (
                                    <p className="px-1 py-8 text-center text-sm text-muted-foreground">
                                        No saved opportunities match these filters.
                                    </p>
                                ) : (
                                    opportunities.data.map((opportunity) => (
                                        <OpportunityCard key={opportunity.id} opportunity={opportunity} />
                                    ))
                                )}
                            </div>
                            <div className="hidden xl:block">
                                <table className="w-full text-left text-sm">
                                    <thead className="text-xs uppercase tracking-wide text-muted-foreground">
                                        <tr>
                                            <SortHeader label="Opportunity title" column="title" filters={filters} />
                                            <SortHeader label="Solicitation number" column="solicitation_number" filters={filters} />
                                            <SortHeader label="Agency" column="agency" filters={filters} />
                                            <SortHeader label="Type" column="type" filters={filters} />
                                            <SortHeader label="Posted date" column="posted_date" filters={filters} />
                                            <SortHeader label="Response deadline" column="response_deadline" filters={filters} />
                                            <SortHeader label="Location" column="location" filters={filters} />
                                            <SortHeader label="Status" column="status" filters={filters} />
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {opportunities.data.length === 0 ? (
                                            <tr>
                                                <td colSpan={8} className="px-3 py-10 text-center text-muted-foreground">
                                                    No saved opportunities match these filters.
                                                </td>
                                            </tr>
                                        ) : (
                                            opportunities.data.map((opportunity) => (
                                                <OpportunityTableRow key={opportunity.id} opportunity={opportunity} />
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                            <PaginationNav paginator={opportunities} itemLabel="opportunities" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Download from SAM.gov</CardTitle>
                            <CardDescription>
                                Saves one page of 10 notices into this directory. Searching above stays on the local database.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    router.post(route('admin.sam-gov.opportunities.sync'), syncForm, { preserveScroll: true });
                                }}
                                className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]"
                            >
                                <Field label="Posted from">
                                    <input
                                        type="date"
                                        required
                                        value={syncForm.posted_from}
                                        onChange={(event) => setSyncForm({ ...syncForm, posted_from: event.target.value })}
                                        className={fieldClassName}
                                    />
                                </Field>
                                <Field label="Posted to">
                                    <input
                                        type="date"
                                        required
                                        value={syncForm.posted_to}
                                        onChange={(event) => setSyncForm({ ...syncForm, posted_to: event.target.value })}
                                        className={fieldClassName}
                                    />
                                </Field>
                                <div className="flex items-end sm:col-span-2 xl:col-span-1">
                                    <Button type="submit" className="h-11 w-full xl:w-auto" disabled={quota.exhausted}>
                                        Sync
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}

function Stat({ label, value, detail }: { label: string; value: number; detail?: string }) {
    return (
        <Card className="border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30">
            <CardHeader>
                <CardDescription>{label}</CardDescription>
                <CardTitle className="text-3xl">{value}</CardTitle>
            </CardHeader>
            {detail && <CardContent className="text-sm text-muted-foreground">{detail}</CardContent>}
        </Card>
    );
}

function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <label className="grid min-w-0 gap-1 text-sm font-medium">
            <span>{label}</span>
            {children}
        </label>
    );
}

function SortHeader({
    label,
    column,
    filters,
}: {
    label: string;
    column: string;
    filters: OpportunityFilters;
}) {
    const active = filters.sort === column;
    const nextDirection = active && filters.direction === 'asc' ? 'desc' : 'asc';

    return (
        <th className="whitespace-nowrap px-3 py-2 font-medium">
            <Link
                href={route('admin.sam-gov.opportunities.search', queryFor(filters, { sort: column, direction: nextDirection }))}
                className={cn('inline-flex items-center gap-1 hover:text-foreground', active && 'text-foreground')}
            >
                {label}
                {active && filters.direction === 'asc' ? <ArrowUpIcon className="size-3" /> : null}
                {active && filters.direction === 'desc' ? <ArrowDownIcon className="size-3" /> : null}
            </Link>
        </th>
    );
}

function OpportunityTableRow({ opportunity }: { opportunity: OpportunityRow }) {
    return (
        <tr className="border-t border-border align-top">
            <td className="max-w-64 px-3 py-3">
                <Link
                    href={route('admin.sam-gov.opportunities.show', opportunity.id)}
                    className="font-medium wrap-break-word text-emerald-700 hover:underline dark:text-emerald-300"
                >
                    {opportunity.title}
                </Link>
            </td>
            <td className="px-3 py-3 wrap-break-word">{opportunity.solicitation_number || 'Not listed'}</td>
            <td className="max-w-48 px-3 py-3 wrap-break-word">{opportunity.agency || 'Not listed'}</td>
            <td className="px-3 py-3">{opportunity.type || 'Not listed'}</td>
            <td className="whitespace-nowrap px-3 py-3">{formatWhen(opportunity.posted_date)}</td>
            <td className="whitespace-nowrap px-3 py-3">{formatWhen(opportunity.response_deadline)}</td>
            <td className="px-3 py-3 wrap-break-word">{opportunity.location}</td>
            <td className="px-3 py-3">
                <StatusBadge status={opportunity.status} />
            </td>
        </tr>
    );
}

function OpportunityCard({ opportunity }: { opportunity: OpportunityRow }) {
    return (
        <article className="rounded-xl border border-border bg-background p-4">
            <div className="flex items-start justify-between gap-3">
                <Link
                    href={route('admin.sam-gov.opportunities.show', opportunity.id)}
                    className="min-w-0 font-medium leading-snug wrap-break-word text-emerald-700 hover:underline dark:text-emerald-300"
                >
                    {opportunity.title}
                </Link>
                <StatusBadge status={opportunity.status} />
            </div>
            <dl className="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                <CardFact label="Solicitation number" value={opportunity.solicitation_number || 'Not listed'} />
                <CardFact label="Agency" value={opportunity.agency || 'Not listed'} />
                <CardFact label="Type" value={opportunity.type || 'Not listed'} />
                <CardFact label="Posted date" value={formatWhen(opportunity.posted_date)} />
                <CardFact label="Response deadline" value={formatWhen(opportunity.response_deadline)} />
                <CardFact label="Location" value={opportunity.location} />
            </dl>
        </article>
    );
}

function CardFact({ label, value }: { label: string; value: string }) {
    return (
        <div className="min-w-0">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 font-medium wrap-break-word">{value}</dd>
        </div>
    );
}

function StatusBadge({ status }: { status: string }) {
    return (
        <Badge variant={status === 'Open' ? 'success' : status === 'Closed' ? 'secondary' : 'outline'} className="shrink-0">
            {status}
        </Badge>
    );
}
