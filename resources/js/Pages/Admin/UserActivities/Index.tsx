import { ManagementStats } from '@/Components/ManagementIndex';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import ListSearchInput from '@/Components/ListSearchInput';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { Head, router } from '@inertiajs/react';
import {
    ArchiveIcon,
    SearchIcon,
} from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import ActivityLogTable, { type UserActivitiesPaginator } from './ActivityLogTable';

type IndexProps = {
    filters: {
        search?: string;
        archive?: boolean;
        period?: string;
        period_label?: string;
    };
    archiveCount: number;
    retentionMonths: number;
    stats: {
        total: number;
        logins: number;
        page_views: number;
        created: number;
        updated: number;
        deleted: number;
        other: number;
        people: number;
        removed_user_events: number;
        impersonated: number;
        today: number;
        recent: number;
        earlier: number;
    };
    activities: UserActivitiesPaginator;
    authAttempts: UserActivitiesPaginator;
    authStats: {
        total: number;
        logins: number;
        password_resets: number;
        signed_in: number;
        failed_sign_ins: number;
        today: number;
    };
    authFilters: {
        kind?: string;
    };
};

const periodPresets = [
    { value: '10', label: '10 days' },
    { value: '30', label: '30 days' },
    { value: '90', label: '90 days' },
    { value: '180', label: '6 months' },
    { value: '365', label: '1 year' },
    { value: 'all', label: 'All activity' },
];

const authKinds = [
    { value: 'all', label: 'All attempts' },
    { value: 'login', label: 'Sign-in' },
    { value: 'password_reset', label: 'Password reset' },
];

export default function Index({
    filters,
    archiveCount,
    retentionMonths,
    stats,
    activities,
    authAttempts,
    authStats,
    authFilters,
}: IndexProps) {
    const viewingArchive = Boolean(filters.archive);
    const selectedPeriod = filters.period ?? '10';
    const selectedKind = authFilters.kind ?? 'all';
    const presetPeriod = periodPresets.some((period) => period.value === selectedPeriod);
    const [search, setSearch] = useState(filters.search ?? '');
    const [periodChoice, setPeriodChoice] = useState(presetPeriod ? selectedPeriod : '10');
    const [customDays, setCustomDays] = useState(presetPeriod ? '' : selectedPeriod);
    const [refreshedAt, setRefreshedAt] = useState(() => new Date());

    useEffect(() => {
        const preset = periodPresets.some((period) => period.value === selectedPeriod);
        setPeriodChoice(preset ? selectedPeriod : '10');
        setCustomDays(preset ? '' : selectedPeriod);
    }, [selectedPeriod]);

    useEffect(() => {
        setRefreshedAt(new Date());
    }, [activities, authAttempts, stats, authStats]);

    useEffect(() => {
        if (viewingArchive) {
            return;
        }

        const { stop } = router.poll(
            5000,
            {
                only: ['activities', 'authAttempts', 'stats', 'authStats', 'filters', 'archiveCount', 'authFilters'],
                async: true,
                showProgress: false,
            },
            {
                keepAlive: false,
                autoStart: true,
            },
        );

        return () => stop();
    }, [viewingArchive]);

    const visit = (
        archive: boolean,
        nextSearch = search,
        nextPeriod = customDays.trim() || periodChoice,
        nextKind = selectedKind,
    ) => {
        const days = nextPeriod.trim();
        const period = /^\d+$/.test(days) || days === 'all' ? days : '10';

        router.get(
            route('admin.user-activities.index'),
            {
                search: nextSearch,
                period,
                ...(archive ? { archive: 1 } : {}),
                ...(nextKind !== 'all' ? { auth_kind: nextKind } : {}),
            },
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const visitKind = (kind: string) => {
        const days = (customDays.trim() || periodChoice).trim();
        const period = /^\d+$/.test(days) || days === 'all' ? days : '10';

        router.get(
            route('admin.user-activities.index'),
            {
                search,
                period,
                ...(viewingArchive ? { archive: 1 } : {}),
                ...(kind !== 'all' ? { auth_kind: kind } : {}),
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                showProgress: false,
                only: ['authAttempts', 'authStats', 'authFilters'],
            },
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        visit(viewingArchive);
    };

    return (
        <AuthenticatedLayout
            header={
                <div>
                    <nav
                        aria-label="Breadcrumb"
                        className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs font-medium text-muted-foreground sm:text-sm"
                    >
                        <span>Administration</span>
                        <span>/</span>
                        <span>Security</span>
                        <span>/</span>
                        <span className="text-foreground">
                            {viewingArchive
                                ? 'Activity archive'
                                : 'User Activity'}
                        </span>
                    </nav>
                    <h2 className="mt-1 text-lg font-semibold leading-tight text-emerald-700 sm:text-xl dark:text-emerald-300">
                        {viewingArchive
                            ? 'Activity archive'
                            : 'User activity audit'}
                    </h2>
                </div>
            }
        >
            <Head
                title={viewingArchive ? 'Activity archive' : 'User Activity'}
            />

            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <ManagementStats
                        footer={`${filters.period_label ?? 'Last 10 days'}${viewingArchive ? `, from activity archived after ${retentionMonths} months` : ''}.${filters.search ? ' These numbers match the current search.' : ''} Events add up to the total. Today, the past 7 days, and older add up to the same total.`}
                        groups={[
                            {
                                title: 'Events',
                                hint: stats.total.toLocaleString(),
                                items: [
                                    { label: 'Logins', value: stats.logins },
                                    { label: 'Page views', value: stats.page_views },
                                    { label: 'Created', value: stats.created },
                                    { label: 'Updated', value: stats.updated },
                                    { label: 'Deleted', value: stats.deleted },
                                    ...(stats.other > 0 ? [{ label: 'Other', value: stats.other }] : []),
                                ],
                            },
                            {
                                title: 'People',
                                hint: 'Not part of the event total',
                                items: [
                                    { label: 'People', value: stats.people },
                                    { label: 'Impersonated', value: stats.impersonated },
                                    { label: 'Removed users', value: stats.removed_user_events },
                                ],
                            },
                            {
                                title: 'When',
                                hint: stats.total.toLocaleString(),
                                items: [
                                    { label: 'Today', value: stats.today },
                                    { label: 'Past 7 days', value: stats.recent },
                                    { label: 'Older', value: stats.earlier },
                                ],
                            },
                        ]}
                    />

                    <Card className="shadow-sm">
                        <CardHeader className="gap-4 p-3 sm:p-6">
                            <div>
                                <CardTitle>
                                    {viewingArchive
                                        ? 'Activity archive'
                                        : 'Activity log'}
                                </CardTitle>
                                <CardDescription>
                                    {viewingArchive
                                        ? `Archived activity for ${filters.period_label?.toLowerCase() ?? 'the last 10 days'}. Search by user, page, action, route, or path.`
                                        : `${filters.period_label ?? 'Last 10 days'}. Choose 30 days or type a longer period. Search by user, page, action, route, or path. This page refreshes every 5 seconds.`}
                                </CardDescription>
                            </div>
                            <form
                                onSubmit={submit}
                                className="flex min-w-0 w-full flex-nowrap items-center gap-2 overflow-x-auto"
                            >
                                <label htmlFor="activity-period" className="shrink-0 text-sm font-medium text-foreground">
                                    Days
                                </label>
                                <select
                                    id="activity-period"
                                    value={customDays.trim() === '' ? periodChoice : ''}
                                    onChange={(event) => {
                                        const next = event.target.value;
                                        setPeriodChoice(next);
                                        setCustomDays('');
                                        visit(viewingArchive, search, next);
                                    }}
                                    className="h-11 w-52 shrink-0 rounded-md border border-border bg-background px-3 text-sm text-foreground"
                                >
                                    {customDays.trim() !== '' ? (
                                        <option value="">Other</option>
                                    ) : null}
                                    {periodPresets.map((period) => (
                                        <option key={period.value} value={period.value}>
                                            {period.label}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    id="activity-custom-days"
                                    type="number"
                                    min={1}
                                    max={3650}
                                    inputMode="numeric"
                                    value={customDays}
                                    placeholder="More days"
                                    aria-label="More days"
                                    onChange={(event) => setCustomDays(event.target.value)}
                                    className="h-11 w-32 shrink-0 rounded-md border border-border bg-background px-3 text-sm text-foreground"
                                />
                                {viewingArchive ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="h-11 shrink-0"
                                        onClick={() => visit(false, '')}
                                    >
                                        Current log
                                    </Button>
                                ) : archiveCount > 0 ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="h-11 shrink-0"
                                        onClick={() => visit(true, '')}
                                    >
                                        <ArchiveIcon className="size-4" />
                                        View archive ({archiveCount})
                                    </Button>
                                ) : null}
                                <ListSearchInput
                                    value={search}
                                    onChange={setSearch}
                                    onClear={() => visit(viewingArchive, '')}
                                    placeholder="Search activity"
                                    className="w-64 shrink-0"
                                />
                                <Button
                                    type="submit"
                                    variant="outline"
                                    className="h-11 shrink-0"
                                >
                                    <SearchIcon data-icon="inline-start" />
                                    Search
                                </Button>
                            </form>
                        </CardHeader>

                        <CardContent>
                            <ActivityLogTable
                                tableId="activity-log"
                                activities={activities}
                                emptyDescription={
                                    viewingArchive
                                        ? 'Nothing in the archive matches this search.'
                                        : 'Try another search or wait for new user activity.'
                                }
                            />
                        </CardContent>
                    </Card>

                    <Card className="shadow-sm">
                        <CardHeader className="gap-4 p-3 sm:p-6">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <CardTitle>
                                        {viewingArchive
                                            ? 'Sign-in and password reset archive'
                                            : 'Sign-in and password reset'}
                                    </CardTitle>
                                    <CardDescription>
                                        {viewingArchive
                                            ? `Archived sign-in attempts and password-reset events for ${filters.period_label?.toLowerCase() ?? 'the last 10 days'}.`
                                            : `Live sign-in attempts and password-reset events for ${filters.period_label?.toLowerCase() ?? 'the last 10 days'}. Password-reset events stay in this table, separate from the rest of the activity log.`}
                                    </CardDescription>
                                </div>
                                {!viewingArchive ? (
                                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                        <span className="size-2 rounded-full bg-emerald-600 dark:bg-emerald-400" />
                                        Live · updated {refreshedAt.toLocaleTimeString()}
                                    </p>
                                ) : null}
                            </div>
                            <div className="flex min-w-0 w-full flex-wrap items-center gap-3">
                                <Tabs
                                    value={selectedKind}
                                    onValueChange={visitKind}
                                >
                                    <TabsList aria-label="Sign-in and password reset">
                                        {authKinds.map((kind) => (
                                            <TabsTrigger key={kind.value} value={kind.value}>
                                                {kind.label}
                                            </TabsTrigger>
                                        ))}
                                    </TabsList>
                                </Tabs>
                                <p className="text-sm text-muted-foreground">
                                    {authStats.total.toLocaleString()} events · {authStats.signed_in.toLocaleString()} signed in · {authStats.failed_sign_ins.toLocaleString()} failed sign-in · {authStats.password_resets.toLocaleString()} password reset · {authStats.today.toLocaleString()} today
                                </p>
                            </div>
                        </CardHeader>

                        <CardContent>
                            <ActivityLogTable
                                tableId="auth-attempts"
                                activities={authAttempts}
                                pageName="auth_page"
                                itemLabel="people"
                                attemptDetails
                                emptyTitle="No sign-in or password-reset activity found"
                                emptyDescription={
                                    viewingArchive
                                        ? 'Nothing in the archive matches this search.'
                                        : 'New sign-in attempts and password-reset events appear here as they happen.'
                                }
                            />
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
