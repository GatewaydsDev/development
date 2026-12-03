import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PaginationNav from '@/Components/PaginationNav';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { Head, router } from '@inertiajs/react';
import { createPortal } from 'react-dom';
import {
    ActivityIcon,
    ArchiveIcon,
    ChevronDownIcon,
    ChevronRightIcon,
    DatabaseIcon,
    LogInIcon,
    MousePointerClickIcon,
    SearchIcon,
} from 'lucide-react';
import { FormEvent, useEffect, useRef, useState } from 'react';

type ActivityUser = {
    id: number;
    name: string;
    email: string;
    last_login_at: string | null;
};

type UserActivityRow = {
    id: number;
    event_type: string;
    action: string;
    page_name: string | null;
    description: string | null;
    route_name: string | null;
    method: string | null;
    path: string | null;
    url: string | null;
    ip_address: string | null;
    user_agent: string | null;
    subject_type: string | null;
    subject_id: number | null;
    occurred_at: string | null;
    metadata: Record<string, unknown> | null;
};

type ActivityGroup = {
    key: string;
    user: ActivityUser | null;
    events_count: number;
    latest_at: string | null;
    latest_action: string | null;
    latest_page: string | null;
    activities: UserActivityRow[];
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type UserActivitiesPaginator = {
    data: ActivityGroup[];
    current_page: number;
    from: number | null;
    last_page: number;
    per_page: number;
    to: number | null;
    total: number;
    links: PaginationLink[];
};

type IndexProps = {
    filters: {
        search?: string;
        archive?: boolean;
    };
    archiveCount: number;
    retentionMonths: number;
    stats: {
        total: number;
        logins: number;
        pageViews: number;
        recordActions: number;
    };
    activities: UserActivitiesPaginator;
};

const eventLabels: Record<string, string> = {
    login: 'Login',
    page_view: 'Page view',
    record_created: 'Created',
    record_updated: 'Updated',
    record_deleted: 'Deleted',
};

const groupColumns =
    'grid-cols-[minmax(14rem,1.4fr)_minmax(6rem,0.5fr)_minmax(12rem,1fr)_minmax(12rem,1fr)_minmax(11rem,0.9fr)]';
const userColumnCell =
    'sticky left-0 z-10 flex min-w-0 items-center gap-2 self-stretch bg-card pl-4 shadow-[1rem_0_0_0_var(--card)] group-hover:bg-[color-mix(in_oklch,var(--muted)_30%,var(--card))] group-hover:shadow-[1rem_0_0_0_color-mix(in_oklch,var(--muted)_30%,var(--card))]';
const userColumnHead =
    'absolute inset-y-0 left-0 z-10 flex items-center bg-muted pl-4 shadow-[1rem_0_0_0_var(--muted)]';

const browserLabel = (agent: string | null) => {
    if (!agent) {
        return 'Unknown';
    }

    if (agent.includes('Edg/')) {
        return 'Edge';
    }

    if (agent.includes('Chrome/')) {
        return 'Chrome';
    }

    if (agent.includes('Firefox/')) {
        return 'Firefox';
    }

    if (agent.includes('Safari/')) {
        return 'Safari';
    }

    return agent.length > 42 ? `${agent.slice(0, 42)}…` : agent;
};

export default function Index({
    filters,
    archiveCount,
    retentionMonths,
    stats,
    activities,
}: IndexProps) {
    const viewingArchive = Boolean(filters.archive);
    const [search, setSearch] = useState(filters.search ?? '');
    const [openGroups, setOpenGroups] = useState<Record<string, boolean>>({});
    const tableFrameRef = useRef<HTMLDivElement>(null);
    const tableBodyRef = useRef<HTMLDivElement>(null);
    const tableHeaderRef = useRef<HTMLDivElement>(null);
    const [tableHeader, setTableHeader] = useState({
        pinned: false,
        top: 76,
        left: 0,
        width: 0,
        scrollLeft: 0,
        userWidth: 220,
        contentWidth: 0,
        height: 44,
    });

    useEffect(() => {
        const frame = tableFrameRef.current;
        const body = tableBodyRef.current;

        if (!frame || !body) {
            return;
        }

        const update = () => {
            const stickyTop = Number.parseFloat(
                getComputedStyle(document.documentElement).getPropertyValue('--app-sticky-top'),
            );
            const top = Number.isFinite(stickyTop) ? stickyTop : 76;
            const frameRect = frame.getBoundingClientRect();
            const bodyRect = body.getBoundingClientRect();
            const height = tableHeaderRef.current?.offsetHeight ?? 44;
            const userWidth = body.querySelector<HTMLElement>('[data-user-column]')?.getBoundingClientRect().width ?? 220;
            const pinned = frameRect.top < top && frameRect.bottom > top + height;

            setTableHeader((current) => {
                const next = {
                    pinned,
                    top,
                    left: bodyRect.left,
                    width: bodyRect.width,
                    scrollLeft: body.scrollLeft,
                    userWidth,
                    contentWidth: body.scrollWidth,
                    height,
                };

                if (
                    current.pinned === next.pinned
                    && Math.abs(current.top - next.top) < 0.5
                    && Math.abs(current.left - next.left) < 0.5
                    && Math.abs(current.width - next.width) < 0.5
                    && Math.abs(current.scrollLeft - next.scrollLeft) < 0.5
                    && Math.abs(current.userWidth - next.userWidth) < 0.5
                    && Math.abs(current.contentWidth - next.contentWidth) < 0.5
                    && Math.abs(current.height - next.height) < 0.5
                ) {
                    return current;
                }

                return next;
            });
        };

        update();
        window.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        body.addEventListener('scroll', update, { passive: true });
        const observer = new ResizeObserver(update);
        observer.observe(frame);
        observer.observe(body);

        return () => {
            window.removeEventListener('scroll', update);
            window.removeEventListener('resize', update);
            body.removeEventListener('scroll', update);
            observer.disconnect();
        };
    }, [activities.current_page, activities.data.length]);

    const visit = (archive: boolean, nextSearch = search) => {
        router.get(
            route('admin.user-activities.index'),
            {
                search: nextSearch,
                ...(archive ? { archive: 1 } : {}),
            },
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        visit(viewingArchive);
    };

    const metadataSummary = (metadata: Record<string, unknown> | null) => {
        if (!metadata || !('changes' in metadata)) {
            return null;
        }

        const changes = metadata.changes;

        if (!changes || typeof changes !== 'object') {
            return null;
        }

        const changedFields = Object.keys(changes);

        return changedFields.length > 0
            ? `Changed: ${changedFields.join(', ')}`
            : null;
    };

    const impersonatorName = (metadata: Record<string, unknown> | null) => {
        const name = metadata?.impersonator_name;

        return typeof name === 'string' && name.trim() !== '' ? name.trim() : null;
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

            <div className="py-4 sm:py-8">
                <div className="flex w-full flex-col gap-4 px-3 sm:gap-6 sm:px-6 lg:px-8">
                    <div className="grid grid-cols-2 gap-2 sm:gap-4 md:ml-auto md:w-full md:max-w-5xl xl:grid-cols-4">
                        <Card size="sm">
                            <CardHeader className="gap-1 p-3 sm:p-4">
                                <CardTitle className="flex items-center gap-1.5 text-sm sm:text-base">
                                    <ActivityIcon className="size-4 text-muted-foreground" />
                                    Total events
                                </CardTitle>
                                <CardDescription className="hidden sm:block">
                                    {viewingArchive
                                        ? `Archived activity older than ${retentionMonths} months.`
                                        : `Activity from the last ${retentionMonths} months.`}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="px-3 pb-3 sm:px-4 sm:pb-4">
                                <p className="text-2xl font-semibold sm:text-3xl">
                                    {stats.total}
                                </p>
                            </CardContent>
                        </Card>

                        <Card size="sm">
                            <CardHeader className="gap-1 p-3 sm:p-4">
                                <CardTitle className="flex items-center gap-1.5 text-sm sm:text-base">
                                    <LogInIcon className="size-4 text-muted-foreground" />
                                    Logins
                                </CardTitle>
                                <CardDescription className="hidden sm:block">
                                    Successful sign-ins.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="px-3 pb-3 sm:px-4 sm:pb-4">
                                <p className="text-2xl font-semibold sm:text-3xl">
                                    {stats.logins}
                                </p>
                            </CardContent>
                        </Card>

                        <Card size="sm">
                            <CardHeader className="gap-1 p-3 sm:p-4">
                                <CardTitle className="flex items-center gap-1.5 text-sm sm:text-base">
                                    <MousePointerClickIcon className="size-4 text-muted-foreground" />
                                    Page views
                                </CardTitle>
                                <CardDescription className="hidden sm:block">
                                    Authenticated page access.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="px-3 pb-3 sm:px-4 sm:pb-4">
                                <p className="text-2xl font-semibold sm:text-3xl">
                                    {stats.pageViews}
                                </p>
                            </CardContent>
                        </Card>

                        <Card size="sm">
                            <CardHeader className="gap-1 p-3 sm:p-4">
                                <CardTitle className="flex items-center gap-1.5 text-sm sm:text-base">
                                    <DatabaseIcon className="size-4 text-muted-foreground" />
                                    Record actions
                                </CardTitle>
                                <CardDescription className="hidden sm:block">
                                    Inserts, updates, and deletes.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="px-3 pb-3 sm:px-4 sm:pb-4">
                                <p className="text-2xl font-semibold sm:text-3xl">
                                    {stats.recordActions}
                                </p>
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="shadow-sm">
                        <CardHeader className="gap-4 p-3 sm:p-6 md:grid-cols-[1fr_auto] md:items-center">
                            <div>
                                <CardTitle>
                                    {viewingArchive
                                        ? 'Activity archive'
                                        : 'Activity log'}
                                </CardTitle>
                                <CardDescription>
                                    {viewingArchive
                                        ? 'Older activity kept out of the current log. Search by user, page, action, route, or path.'
                                        : `The current log keeps the last ${retentionMonths} months. Search by user, page, action, route, or path.`}
                                </CardDescription>
                            </div>
                            <form
                                onSubmit={submit}
                                className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row"
                            >
                                {viewingArchive ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="w-full sm:w-auto"
                                        onClick={() => visit(false, '')}
                                    >
                                        Current log
                                    </Button>
                                ) : archiveCount > 0 ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="w-full sm:w-auto"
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
                                />
                                <Button
                                    type="submit"
                                    variant="outline"
                                    className={listSearchButtonClassName}
                                >
                                    <SearchIcon data-icon="inline-start" />
                                    Search
                                </Button>
                            </form>
                        </CardHeader>

                        <CardContent className="px-3 pb-3 sm:px-6 sm:pb-6">
                            <div ref={tableFrameRef} className="overflow-hidden rounded-lg border border-border">
                                <div style={tableHeader.pinned ? { height: tableHeader.height } : undefined}>
                                    {(() => {
                                        const headerBar = (
                                            <div
                                                ref={tableHeaderRef}
                                                className={`z-30 overflow-hidden border-b border-border bg-muted ${tableHeader.pinned ? 'shadow-md' : ''}`}
                                                style={tableHeader.pinned ? {
                                                    position: 'fixed',
                                                    top: tableHeader.top,
                                                    left: tableHeader.left,
                                                    width: tableHeader.width,
                                                } : undefined}
                                            >
                                                <div className="relative">
                                                    <div
                                                        className={`grid min-w-[55rem] items-center gap-4 py-3 pr-4 text-xs font-semibold uppercase tracking-wide text-muted-foreground ${groupColumns}`}
                                                        style={{
                                                            marginLeft: -tableHeader.scrollLeft,
                                                            width: tableHeader.contentWidth || undefined,
                                                        }}
                                                    >
                                                        <div className="invisible pl-4">User</div>
                                                        <div>Events</div>
                                                        <div>Last activity</div>
                                                        <div>Last page</div>
                                                        <div>Last login</div>
                                                    </div>
                                                    <div className={userColumnHead} style={{ width: tableHeader.userWidth }}>
                                                        User
                                                    </div>
                                                </div>
                                            </div>
                                        );

                                        return tableHeader.pinned ? createPortal(headerBar, document.body) : headerBar;
                                    })()}
                                </div>
                                <div ref={tableBodyRef} className="overflow-x-auto overscroll-x-contain">
                                    {activities.data.length > 0 ? (
                                        activities.data.map((group) => {
                                            const open = Boolean(openGroups[group.key]);

                                            return (
                                                <div key={group.key} className="border-b border-border last:border-b-0">
                                                    <div className="min-w-[55rem]">
                                                        <div className={`group grid items-center gap-4 py-3 pr-4 ${groupColumns}`}>
                                                            <div className={userColumnCell} data-user-column>
                                                                <button
                                                                    type="button"
                                                                    className="flex min-w-0 items-center gap-2 text-left"
                                                                    aria-expanded={open}
                                                                    onClick={() =>
                                                                        setOpenGroups((current) => ({
                                                                            ...current,
                                                                            [group.key]: !current[group.key],
                                                                        }))
                                                                    }
                                                                >
                                                                    {open ? (
                                                                        <ChevronDownIcon className="size-4 shrink-0 text-muted-foreground" />
                                                                    ) : (
                                                                        <ChevronRightIcon className="size-4 shrink-0 text-muted-foreground" />
                                                                    )}
                                                                    <span className="min-w-0">
                                                                        <span className="block truncate font-medium text-foreground">
                                                                            {group.user?.name ?? 'Deleted user'}
                                                                        </span>
                                                                        <span className="block truncate text-sm text-muted-foreground">
                                                                            {group.user?.email ?? 'No email available'}
                                                                        </span>
                                                                    </span>
                                                                </button>
                                                            </div>
                                                            <div className="text-sm text-foreground">{group.events_count}</div>
                                                            <div className="min-w-0 text-sm">
                                                                <p className="truncate font-medium text-foreground">
                                                                    {group.latest_action ?? 'No action'}
                                                                </p>
                                                                <p className="truncate text-muted-foreground">
                                                                    {group.latest_at ?? 'Not recorded'}
                                                                </p>
                                                            </div>
                                                            <div className="truncate text-sm text-muted-foreground">
                                                                {group.latest_page ?? 'Not available'}
                                                            </div>
                                                            <div className="text-sm text-muted-foreground">
                                                                {group.user?.last_login_at ?? 'Never'}
                                                            </div>
                                                        </div>
                                                    </div>
                                                    {open && (
                                                        <div
                                                            className="sticky left-0 border-t border-border bg-muted/20 p-3"
                                                            style={{ width: tableHeader.width > 0 ? tableHeader.width : '100%' }}
                                                        >
                                                            <p className="mb-2 text-xs text-muted-foreground">
                                                                Showing {group.activities.length} of {group.events_count} events
                                                                {group.activities.length < group.events_count
                                                                    ? ', newest first.'
                                                                    : '.'}
                                                            </p>
                                                            <div className="max-h-[28rem] overflow-auto overscroll-x-contain rounded-md border border-border bg-card">
                                                                <table className="w-full min-w-[112rem] text-left text-sm">
                                                                    <thead className="sticky top-0 z-20 bg-muted text-xs uppercase tracking-wide text-muted-foreground">
                                                                        <tr>
                                                                            <th className="sticky left-0 z-30 bg-muted px-3 py-2 font-medium">Time</th>
                                                                            <th className="px-3 py-2 font-medium">Event</th>
                                                                            <th className="px-3 py-2 font-medium">Action</th>
                                                                            <th className="min-w-[36rem] px-3 py-2 font-medium">Description</th>
                                                                            <th className="px-3 py-2 font-medium">Page</th>
                                                                            <th className="px-3 py-2 font-medium">Route</th>
                                                                            <th className="px-3 py-2 font-medium">Request</th>
                                                                            <th className="px-3 py-2 font-medium">URL</th>
                                                                            <th className="px-3 py-2 font-medium">Record</th>
                                                                            <th className="px-3 py-2 font-medium">IP</th>
                                                                            <th className="px-3 py-2 font-medium">Browser</th>
                                                                            <th className="px-3 py-2 font-medium">Changes</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        {group.activities.map((activity) => (
                                                                            <tr key={activity.id} className="border-t border-border align-top">
                                                                                <td className="sticky left-0 z-10 whitespace-nowrap bg-card px-3 py-2 text-muted-foreground">
                                                                                    {activity.occurred_at ?? 'Not recorded'}
                                                                                </td>
                                                                                <td className="px-3 py-2">
                                                                                    <Badge variant="outline">
                                                                                        {eventLabels[activity.event_type] ?? activity.event_type}
                                                                                    </Badge>
                                                                                </td>
                                                                                <td className="px-3 py-2 font-medium text-foreground">{activity.action}</td>
                                                                                <td className="min-w-[36rem] whitespace-normal px-3 py-2 leading-relaxed text-muted-foreground">
                                                                                    {activity.description ?? 'No description recorded.'}
                                                                                    {impersonatorName(activity.metadata) && (
                                                                                        <span className="mt-1 block font-medium text-amber-700 dark:text-amber-300">
                                                                                            Impersonated by {impersonatorName(activity.metadata)}
                                                                                        </span>
                                                                                    )}
                                                                                </td>
                                                                                <td className="px-3 py-2 text-muted-foreground">{activity.page_name ?? 'Not available'}</td>
                                                                                <td className="px-3 py-2 text-muted-foreground">{activity.route_name ?? 'No route'}</td>
                                                                                <td className="whitespace-nowrap px-3 py-2 text-muted-foreground">
                                                                                    {activity.method ? `${activity.method} ${activity.path ?? ''}` : (activity.path ?? 'No request path')}
                                                                                </td>
                                                                                <td className="max-w-xs truncate px-3 py-2 text-muted-foreground">{activity.url ?? 'No URL'}</td>
                                                                                <td className="whitespace-nowrap px-3 py-2 text-muted-foreground">
                                                                                    {activity.subject_type ? `${activity.subject_type} #${activity.subject_id}` : 'No record linked'}
                                                                                </td>
                                                                                <td className="whitespace-nowrap px-3 py-2 text-muted-foreground">{activity.ip_address ?? 'Unknown'}</td>
                                                                                <td className="whitespace-nowrap px-3 py-2 text-muted-foreground">{browserLabel(activity.user_agent)}</td>
                                                                                <td className="px-3 py-2 text-muted-foreground">{metadataSummary(activity.metadata) ?? 'None'}</td>
                                                                            </tr>
                                                                        ))}
                                                                    </tbody>
                                                                </table>
                                                            </div>
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })
                                    ) : (
                                        <div className="px-4 py-12 text-center">
                                            <ActivityIcon className="mx-auto size-10 text-muted-foreground" />
                                            <p className="mt-3 font-medium">No activity found</p>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {viewingArchive
                                                    ? 'Nothing in the archive matches this search.'
                                                    : 'Try another search or wait for new user activity.'}
                                            </p>
                                        </div>
                                    )}
                                </div>
                            </div>

                            <PaginationNav
                                paginator={activities}
                                itemLabel="users"
                            />
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
