import { ManagementStats } from '@/Components/ManagementIndex';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PaginationNav from '@/Components/PaginationNav';
import ListSearchInput from '@/Components/ListSearchInput';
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
    ChevronRightIcon,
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
};

const periodPresets = [
    { value: '10', label: '10 days' },
    { value: '30', label: '30 days' },
    { value: '90', label: '90 days' },
    { value: '180', label: '6 months' },
    { value: '365', label: '1 year' },
    { value: 'all', label: 'All activity' },
];

const eventLabels: Record<string, string> = {
    login: 'Login',
    page_view: 'Page view',
    record_created: 'Created',
    record_updated: 'Updated',
    record_deleted: 'Deleted',
    permission_changed: 'Access change',
    email_sent: 'Email sent',
    file_access: 'File access',
    password_reset: 'Password reset',
};

const activityColumns =
    'grid-cols-[minmax(16rem,1.45fr)_minmax(8rem,0.7fr)_minmax(13rem,1.05fr)_minmax(13rem,1fr)_minmax(14rem,1.05fr)] sm:grid-cols-[minmax(18rem,1.45fr)_minmax(9rem,0.7fr)_minmax(14rem,1.05fr)_minmax(14rem,1fr)_minmax(15rem,1.05fr)] lg:grid-cols-[minmax(20rem,1.45fr)_minmax(10rem,0.7fr)_minmax(16rem,1.05fr)_minmax(16rem,1fr)_minmax(16rem,1.05fr)]';
const activityMinWidth = 'min-w-[72rem] sm:min-w-[84rem] lg:min-w-[96rem]';
const stickyBody =
    'xl:sticky xl:z-20 xl:self-stretch xl:bg-card xl:shadow-[1rem_0_0_0_var(--card)] xl:group-hover:bg-[color-mix(in_oklch,var(--muted)_40%,var(--card))] xl:group-hover:shadow-[1rem_0_0_0_color-mix(in_oklch,var(--muted)_40%,var(--card))]';
const userColumnCell =
    'sticky left-0 z-30 flex min-w-0 items-center gap-3 self-stretch bg-card pl-4 shadow-[1rem_0_0_0_var(--card)] group-hover:bg-[color-mix(in_oklch,var(--muted)_40%,var(--card))] group-hover:shadow-[1rem_0_0_0_color-mix(in_oklch,var(--muted)_40%,var(--card))]';
const stickyHead =
    'absolute inset-y-0 z-10 hidden items-center bg-muted px-0 shadow-[1rem_0_0_0_var(--muted)] xl:flex';
const userColumnHead =
    'absolute inset-y-0 left-0 z-10 flex items-center whitespace-nowrap bg-muted pl-4 shadow-[1rem_0_0_0_var(--muted)]';

function ActivityBranch({ last }: { last: boolean }) {
    return (
        <span aria-hidden="true" className="relative w-6 shrink-0 self-stretch">
            <span
                className="absolute left-2.5 w-0.5 bg-emerald-600 dark:bg-emerald-400"
                style={{ top: 0, bottom: last ? '50%' : 0 }}
            />
            <span className="absolute left-2.5 top-1/2 h-0.5 w-3 bg-emerald-600 dark:bg-emerald-400" />
            <span className="absolute left-[1.35rem] top-1/2 size-1.5 -translate-y-1/2 rounded-full bg-emerald-600 dark:bg-emerald-400" />
        </span>
    );
}

function initials(name: string): string {
    const letters = name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '');

    return letters.join('') || '?';
}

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
    const selectedPeriod = filters.period ?? '10';
    const presetPeriod = periodPresets.some((period) => period.value === selectedPeriod);
    const [search, setSearch] = useState(filters.search ?? '');
    const [periodChoice, setPeriodChoice] = useState(presetPeriod ? selectedPeriod : '10');
    const [customDays, setCustomDays] = useState(presetPeriod ? '' : selectedPeriod);

    useEffect(() => {
        const preset = periodPresets.some((period) => period.value === selectedPeriod);
        setPeriodChoice(preset ? selectedPeriod : '10');
        setCustomDays(preset ? '' : selectedPeriod);
    }, [selectedPeriod]);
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
        eventsWidth: 96,
        activityWidth: 192,
        columnGap: 16,
        contentWidth: 0,
        viewWidth: 0,
        height: 44,
        openKey: null as string | null,
        openTop: 0,
        openHeight: 0,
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
            const grid = document.querySelector<HTMLElement>('[data-activity-grid]');
            const userColumn = grid?.querySelector<HTMLElement>('[data-user-column]');
            const eventsColumn = grid?.querySelector<HTMLElement>('[data-events-column]');
            const activityColumn = grid?.querySelector<HTMLElement>('[data-activity-column]');
            const userWidth = userColumn?.getBoundingClientRect().width ?? 220;
            const eventsWidth = eventsColumn?.getBoundingClientRect().width ?? 96;
            const activityWidth = activityColumn?.getBoundingClientRect().width ?? 192;
            const columnGap = grid ? Number.parseFloat(getComputedStyle(grid).columnGap) || 16 : 16;
            const pinned = frameRect.top < top && frameRect.bottom > top + height;
            const pinTop = top + height;
            let openKey: string | null = null;
            let openTop = 0;
            let openHeight = 0;

            if (pinned) {
                body.querySelectorAll<HTMLElement>('[data-activity-section]').forEach((section) => {
                    const slot = section.querySelector<HTMLElement>('[data-activity-subheader]');

                    if (!slot) {
                        return;
                    }

                    const sectionRect = section.getBoundingClientRect();
                    const slotRect = slot.getBoundingClientRect();
                    const subHeight = slotRect.height;

                    if (subHeight < 1 || slotRect.top >= pinTop || sectionRect.bottom <= pinTop) {
                        return;
                    }

                    openKey = section.dataset.activitySection ?? null;
                    openTop = Math.min(pinTop, sectionRect.bottom - subHeight);
                    openHeight = subHeight;
                });
            }

            setTableHeader((current) => {
                const next = {
                    pinned,
                    top,
                    left: bodyRect.left,
                    width: bodyRect.width,
                    scrollLeft: body.scrollLeft,
                    userWidth,
                    eventsWidth,
                    activityWidth,
                    columnGap,
                    contentWidth: body.scrollWidth,
                    viewWidth: body.clientWidth,
                    height,
                    openKey,
                    openTop,
                    openHeight,
                };

                if (
                    current.pinned === next.pinned
                    && Math.abs(current.top - next.top) < 0.5
                    && Math.abs(current.left - next.left) < 0.5
                    && Math.abs(current.width - next.width) < 0.5
                    && Math.abs(current.scrollLeft - next.scrollLeft) < 0.5
                    && Math.abs(current.userWidth - next.userWidth) < 0.5
                    && Math.abs(current.eventsWidth - next.eventsWidth) < 0.5
                    && Math.abs(current.activityWidth - next.activityWidth) < 0.5
                    && Math.abs(current.columnGap - next.columnGap) < 0.5
                    && Math.abs(current.contentWidth - next.contentWidth) < 0.5
                    && Math.abs(current.viewWidth - next.viewWidth) < 0.5
                    && Math.abs(current.height - next.height) < 0.5
                    && current.openKey === next.openKey
                    && Math.abs(current.openTop - next.openTop) < 0.5
                    && Math.abs(current.openHeight - next.openHeight) < 0.5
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
    }, [activities.current_page, activities.data.length, openGroups]);

    const visit = (archive: boolean, nextSearch = search, nextPeriod = customDays.trim() || periodChoice) => {
        const days = nextPeriod.trim();
        const period = /^\d+$/.test(days) || days === 'all' ? days : '10';

        router.get(
            route('admin.user-activities.index'),
            {
                search: nextSearch,
                period,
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
                                        : `${filters.period_label ?? 'Last 10 days'}. Choose 30 days or type a longer period. Search by user, page, action, route, or path.`}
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
                            <div ref={tableFrameRef} className="rounded-lg border border-border bg-card">
                                <div style={tableHeader.pinned ? { height: tableHeader.height } : undefined}>
                                    {(() => {
                                        const headerBar = (
                                            <div
                                                ref={tableHeaderRef}
                                                className={`z-50 overflow-hidden border-b border-border bg-muted ${tableHeader.pinned ? 'shadow-md' : ''}`}
                                                style={tableHeader.pinned ? {
                                                    position: 'fixed',
                                                    top: tableHeader.top,
                                                    left: tableHeader.left,
                                                    width: tableHeader.width,
                                                } : undefined}
                                            >
                                                <div className="relative">
                                                    <div
                                                        className={`grid items-center gap-4 py-3 pr-4 text-xs font-semibold uppercase tracking-wide text-muted-foreground ${activityMinWidth} ${activityColumns}`}
                                                        style={{
                                                            marginLeft: -tableHeader.scrollLeft,
                                                            width: tableHeader.contentWidth || undefined,
                                                        }}
                                                    >
                                                        <div className="invisible whitespace-nowrap pl-4">User</div>
                                                        <div className="xl:invisible">Events</div>
                                                        <div className="xl:invisible">Activity</div>
                                                        <div>Page</div>
                                                        <div>Details</div>
                                                    </div>
                                                    <div className={userColumnHead} style={{ width: tableHeader.userWidth }}>
                                                        User
                                                    </div>
                                                    <div
                                                        className={stickyHead}
                                                        style={{
                                                            left: tableHeader.userWidth + tableHeader.columnGap,
                                                            width: tableHeader.eventsWidth,
                                                        }}
                                                    >
                                                        Events
                                                    </div>
                                                    <div
                                                        className={stickyHead}
                                                        style={{
                                                            left: tableHeader.userWidth + tableHeader.eventsWidth + (tableHeader.columnGap * 2),
                                                            width: tableHeader.activityWidth,
                                                        }}
                                                    >
                                                        Activity
                                                    </div>
                                                </div>
                                            </div>
                                        );

                                        return tableHeader.pinned ? createPortal(headerBar, document.body) : headerBar;
                                    })()}
                                </div>
                                <div ref={tableBodyRef} className="overflow-x-auto overscroll-x-contain">
                                    <div className={`w-full ${activityMinWidth}`}>
                                    {activities.data.length > 0 ? (
                                        activities.data.map((group) => {
                                            const open = Boolean(openGroups[group.key]);
                                            const eventsLeft = tableHeader.userWidth + tableHeader.columnGap;
                                            const activityLeft = eventsLeft + tableHeader.eventsWidth + tableHeader.columnGap;
                                            const name = group.user?.name ?? 'Deleted user';
                                            const pinnedHere = open && tableHeader.openKey === group.key;
                                            const summary = (shifted: boolean) => (
                                                <>
                                                    <div
                                                        data-activity-grid
                                                        className={`group grid items-center gap-4 bg-card py-4 pr-4 ${activityColumns}`}
                                                        style={shifted ? {
                                                            marginLeft: -tableHeader.scrollLeft,
                                                            width: tableHeader.contentWidth || undefined,
                                                        } : undefined}
                                                    >
                                                        <div className={`${userColumnCell} ${open ? 'border-l-4 border-emerald-600 dark:border-emerald-400' : ''}`} data-user-column>
                                                            <button
                                                                type="button"
                                                                className="relative flex min-w-0 items-center gap-3 text-left"
                                                                aria-expanded={open}
                                                                onClick={() =>
                                                                    setOpenGroups((current) => ({
                                                                        ...current,
                                                                        [group.key]: !current[group.key],
                                                                    }))
                                                                }
                                                            >
                                                                <span className="relative flex size-9 shrink-0 items-center justify-center rounded-md border-2 border-emerald-700 bg-emerald-600 text-white shadow-sm dark:border-emerald-300 dark:bg-emerald-500">
                                                                    {open && (
                                                                        <span aria-hidden="true" className="absolute left-1/2 top-1/2 h-[calc(50%+0.75rem)] w-0.5 -translate-x-1/2 bg-emerald-600 dark:bg-emerald-400" />
                                                                    )}
                                                                    <ChevronRightIcon className={`relative size-5 stroke-[2.5] transition-transform ${open ? 'rotate-90' : ''}`} />
                                                                </span>
                                                                <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-sm font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                                                                    {initials(name)}
                                                                </span>
                                                                <span className="min-w-0">
                                                                    <span className="block truncate font-semibold text-foreground">
                                                                        {name}
                                                                    </span>
                                                                    <span className="block truncate text-xs text-muted-foreground">
                                                                        {group.user?.email ?? 'No email available'}
                                                                    </span>
                                                                </span>
                                                            </button>
                                                        </div>
                                                        <div
                                                            data-events-column
                                                            className={`${stickyBody} flex items-center text-sm text-foreground`}
                                                            style={{ left: eventsLeft }}
                                                        >
                                                            <Badge variant="outline">{group.events_count}</Badge>
                                                        </div>
                                                        <div
                                                            data-activity-column
                                                            className={`${stickyBody} flex min-w-0 flex-col justify-center text-sm`}
                                                            style={{ left: activityLeft }}
                                                        >
                                                            <p className="truncate font-medium text-foreground">
                                                                {group.latest_action ?? 'No action'}
                                                            </p>
                                                            <p className="truncate text-xs text-muted-foreground">
                                                                {group.latest_at ?? 'Not recorded'}
                                                            </p>
                                                        </div>
                                                        <div className="truncate text-sm text-muted-foreground">
                                                            {group.latest_page ?? 'Not available'}
                                                        </div>
                                                        <div className="text-sm text-muted-foreground">
                                                            <p>Last login</p>
                                                            <p className="text-xs">{group.user?.last_login_at ?? 'Never'}</p>
                                                        </div>
                                                    </div>
                                                    {open && (
                                                        <div
                                                            className={`${shifted ? '' : 'sticky left-0 z-20'} border-l-4 border-emerald-600 bg-emerald-50 py-2 pl-14 pr-4 text-xs text-muted-foreground sm:pl-20 dark:border-emerald-400 dark:bg-emerald-950`}
                                                            style={shifted ? undefined : (tableHeader.viewWidth > 0 ? { width: tableHeader.viewWidth } : undefined)}
                                                        >
                                                            Showing {group.activities.length} of {group.events_count} events
                                                            {group.activities.length < group.events_count ? ', newest first.' : '.'}
                                                        </div>
                                                    )}
                                                </>
                                            );

                                            return (
                                                <div
                                                    key={group.key}
                                                    data-activity-section={group.key}
                                                    className="min-w-full border-b border-border last:border-b-0"
                                                >
                                                    <div
                                                        {...(open ? { 'data-activity-subheader': 'true' } : {})}
                                                        style={pinnedHere ? { height: tableHeader.openHeight } : undefined}
                                                    >
                                                        {pinnedHere ? null : summary(false)}
                                                    </div>
                                                    {pinnedHere && createPortal(
                                                        <div
                                                            className="z-40 overflow-hidden border-b border-border bg-card shadow-md"
                                                            style={{
                                                                position: 'fixed',
                                                                top: tableHeader.openTop,
                                                                left: tableHeader.left,
                                                                width: tableHeader.width,
                                                            }}
                                                        >
                                                            {summary(true)}
                                                        </div>,
                                                        document.body,
                                                    )}
                                                    {open && (
                                                        <div className="bg-emerald-50/30 dark:bg-emerald-950/10">
                                                            {group.activities.map((activity, index) => (
                                                                <div
                                                                    key={activity.id}
                                                                    className={`group grid items-start gap-4 border-b border-border py-4 pr-4 transition-colors last:border-b-0 hover:bg-muted/40 ${activityColumns}`}
                                                                >
                                                                    <div className={`${userColumnCell} border-l-4 border-emerald-600 dark:border-emerald-400`}>
                                                                        <span aria-hidden="true" className="w-10 shrink-0 sm:w-14" />
                                                                        <ActivityBranch last={index === group.activities.length - 1} />
                                                                        <div className="min-w-0 py-0.5">
                                                                            <p className="truncate text-sm font-semibold text-foreground">
                                                                                {activity.occurred_at ?? 'Not recorded'}
                                                                            </p>
                                                                            <p className="mt-1 text-xs leading-relaxed text-muted-foreground">
                                                                                {activity.description ?? 'No description recorded.'}
                                                                            </p>
                                                                            {impersonatorName(activity.metadata) && (
                                                                                <p className="mt-1 text-xs font-medium text-amber-700 dark:text-amber-300">
                                                                                    Impersonated by {impersonatorName(activity.metadata)}
                                                                                </p>
                                                                            )}
                                                                        </div>
                                                                    </div>
                                                                    <div className={`${stickyBody} pt-0.5`} style={{ left: eventsLeft }}>
                                                                        <Badge variant="outline">
                                                                            {eventLabels[activity.event_type] ?? activity.event_type}
                                                                        </Badge>
                                                                    </div>
                                                                    <div className={`${stickyBody} min-w-0 pt-0.5 text-sm font-medium text-foreground`} style={{ left: activityLeft }}>
                                                                        {activity.action}
                                                                    </div>
                                                                    <div className="min-w-0 space-y-1 text-sm text-muted-foreground">
                                                                        <p className="truncate">{activity.page_name ?? 'Not available'}</p>
                                                                        <p className="truncate text-xs">{activity.route_name ?? 'No route'}</p>
                                                                        <p className="truncate text-xs">
                                                                            {activity.method ? `${activity.method} ${activity.path ?? ''}` : (activity.path ?? 'No request path')}
                                                                        </p>
                                                                        <p className="truncate text-xs">{activity.url ?? 'No URL'}</p>
                                                                    </div>
                                                                    <div className="min-w-0 space-y-1 text-sm text-muted-foreground">
                                                                        <p>{activity.ip_address ?? 'Unknown IP'}</p>
                                                                        <p className="text-xs">{browserLabel(activity.user_agent)}</p>
                                                                        <p className="truncate text-xs">
                                                                            {activity.subject_type ? `${activity.subject_type} #${activity.subject_id}` : 'No record linked'}
                                                                        </p>
                                                                        <p className="text-xs">{metadataSummary(activity.metadata) ?? 'No changes'}</p>
                                                                    </div>
                                                                </div>
                                                            ))}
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
