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
import type { OpportunityFilters, OpportunityPaginator, OpportunityRow, OpportunitySummary } from './types';

type IndexProps = {
    filters: OpportunityFilters;
    summary: OpportunitySummary;
    opportunities: OpportunityPaginator;
    states: string[];
    types: string[];
};

const fieldClassName =
    'h-11 w-full rounded-md border border-border bg-background px-3 text-sm text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring';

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

export default function Index({ filters, summary, opportunities, states, types }: IndexProps) {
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
                    <nav className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                        <span>Government</span>
                        <span>/</span>
                        <span className="text-foreground">Opportunities</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        Government opportunities
                    </h2>
                </div>
            }
        >
            <Head title="Government opportunities" />

            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <Stat label="Total opportunities" value={summary.total} />
                        <Stat label="New opportunities" value={summary.new} detail="Posted in the last 7 days" />
                        <Stat label="Upcoming deadlines" value={summary.upcoming_deadlines} detail="Response date still ahead" />
                        <Stat label="States" value={summary.by_state.length} detail="Places of performance saved" />
                    </div>

                    <div className="grid gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(18rem,0.8fr)]">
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
                                            <p className="font-medium leading-snug">{opportunity.title}</p>
                                            <p className="mt-1 text-sm text-muted-foreground">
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
                            <form onSubmit={search} className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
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
                                <div className="flex flex-col gap-2 sm:flex-row md:col-span-2 xl:col-span-4">
                                    <Button type="submit">
                                        <SearchIcon className="size-4" />
                                        Search
                                    </Button>
                                    <Button asChild variant="outline">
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
                            <div className="overflow-x-auto">
                                <table className="min-w-full text-left text-sm">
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
                                className="grid gap-3 md:grid-cols-[1fr_1fr_auto]"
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
                                <div className="flex items-end">
                                    <Button type="submit" className="h-11 w-full md:w-auto">Sync</Button>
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
        <label className="grid gap-1 text-sm font-medium">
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
            <td className="min-w-64 px-3 py-3">
                <Link
                    href={route('admin.sam-gov.opportunities.show', opportunity.id)}
                    className="font-medium text-emerald-700 hover:underline dark:text-emerald-300"
                >
                    {opportunity.title}
                </Link>
            </td>
            <td className="px-3 py-3">{opportunity.solicitation_number || 'Not listed'}</td>
            <td className="min-w-48 px-3 py-3">{opportunity.agency || 'Not listed'}</td>
            <td className="px-3 py-3">{opportunity.type || 'Not listed'}</td>
            <td className="whitespace-nowrap px-3 py-3">{formatWhen(opportunity.posted_date)}</td>
            <td className="whitespace-nowrap px-3 py-3">{formatWhen(opportunity.response_deadline)}</td>
            <td className="px-3 py-3">{opportunity.location}</td>
            <td className="px-3 py-3">
                <Badge variant={opportunity.status === 'Open' ? 'success' : opportunity.status === 'Closed' ? 'secondary' : 'outline'}>
                    {opportunity.status}
                </Badge>
            </td>
        </tr>
    );
}
