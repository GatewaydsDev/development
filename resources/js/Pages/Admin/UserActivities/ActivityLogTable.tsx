import PaginationNav from '@/Components/PaginationNav';
import { Badge } from '@/Components/ui/badge';
import { createPortal } from 'react-dom';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/Components/ui/collapsible';
import { ActivityIcon, ChevronDownIcon, ChevronRightIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

export type ActivityUser = {
    id: number;
    name: string;
    email: string;
    last_login_at: string | null;
};

export type UserActivityRow = {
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
    details?: Record<string, unknown> | null;
};

export type ActivityGroup = {
    key: string;
    user: ActivityUser | null;
    events_count: number;
    latest_at: string | null;
    latest_action: string | null;
    latest_page: string | null;
    activities: UserActivityRow[];
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type UserActivitiesPaginator = {
    data: ActivityGroup[];
    current_page: number;
    from: number | null;
    last_page: number;
    per_page: number;
    to: number | null;
    total: number;
    links: PaginationLink[];
};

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

const detailLabels: Record<string, string> = {
    ip_address: 'IP address',
    operating_system: 'Operating system',
    browser: 'Browser',
    device_type: 'Device',
    user_agent: 'User agent',
    email: 'Email',
    outcome: 'Outcome',
    reason: 'Reason',
    channel: 'Channel',
    attempts: 'Attempts',
    guard: 'Guard',
    country: 'Country',
    region: 'Region',
    city: 'City',
    latitude: 'Latitude',
    longitude: 'Longitude',
    method: 'Method',
    path: 'Path',
    url: 'URL',
    route_name: 'Route',
    page_name: 'Page',
    action: 'Action',
    event_type: 'Event',
    description: 'Description',
    occurred_at: 'Time',
};

function detailEntries(details: Record<string, unknown> | null | undefined) {
    if (!details) {
        return [];
    }

    return Object.entries(detailLabels)
        .map(([key, label]) => {
            const value = details[key];

            if (value === null || value === undefined || value === '') {
                return null;
            }

            return { key, label, value: String(value) };
        })
        .filter((entry): entry is { key: string; label: string; value: string } => entry !== null);
}

function AttemptDetailsDropdown({ details }: { details: Record<string, unknown> | null | undefined }) {
    const entries = detailEntries(details);

    return (
        <Collapsible className="min-w-0">
            <CollapsibleTrigger className="group inline-flex items-center gap-1 rounded-md border border-border bg-background px-2 py-1 text-xs font-medium text-foreground hover:bg-muted">
                Details
                <ChevronDownIcon className="size-3.5 transition-transform group-data-[state=open]:rotate-180" />
            </CollapsibleTrigger>
            <CollapsibleContent className="mt-2 rounded-md border border-border bg-background p-3">
                {entries.length > 0 ? (
                    <dl className="grid gap-2 sm:grid-cols-2">
                        {entries.map((entry) => (
                            <div key={entry.key} className="min-w-0">
                                <dt className="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
                                    {entry.label}
                                </dt>
                                <dd className="break-all text-xs text-foreground">{entry.value}</dd>
                            </div>
                        ))}
                    </dl>
                ) : (
                    <p className="text-xs text-muted-foreground">No extra details recorded.</p>
                )}
            </CollapsibleContent>
        </Collapsible>
    );
}

export default function ActivityLogTable({
    tableId,
    activities,
    pageName,
    itemLabel = 'users',
    emptyTitle = 'No activity found',
    emptyDescription = 'Try another search or wait for new user activity.',
    attemptDetails = false,
}: {
    tableId: string;
    activities: UserActivitiesPaginator;
    pageName?: string;
    itemLabel?: string;
    emptyTitle?: string;
    emptyDescription?: string;
    attemptDetails?: boolean;
}) {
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
            const grid = frame.querySelector<HTMLElement>('[data-activity-grid]');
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
    }, [activities.current_page, activities.data.length, openGroups, tableId]);

    return (
        <>
            <div ref={tableFrameRef} data-activity-table={tableId} className="rounded-lg border border-border bg-card">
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
                                                        {attemptDetails ? (
                                                            <>
                                                                <p>{activity.ip_address ?? (typeof activity.details?.ip_address === 'string' ? activity.details.ip_address : 'Unknown IP')}</p>
                                                                <p className="text-xs">
                                                                    {typeof activity.details?.operating_system === 'string'
                                                                        ? activity.details.operating_system
                                                                        : 'Unknown system'}
                                                                    {' · '}
                                                                    {typeof activity.details?.browser === 'string'
                                                                        ? activity.details.browser
                                                                        : browserLabel(activity.user_agent)}
                                                                </p>
                                                                <AttemptDetailsDropdown details={activity.details} />
                                                            </>
                                                        ) : (
                                                            <>
                                                                <p>{activity.ip_address ?? 'Unknown IP'}</p>
                                                                <p className="text-xs">{browserLabel(activity.user_agent)}</p>
                                                                <p className="truncate text-xs">
                                                                    {activity.subject_type ? `${activity.subject_type} #${activity.subject_id}` : 'No record linked'}
                                                                </p>
                                                                <p className="text-xs">{metadataSummary(activity.metadata) ?? 'No changes'}</p>
                                                            </>
                                                        )}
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
                            <p className="mt-3 font-medium">{emptyTitle}</p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {emptyDescription}
                            </p>
                        </div>
                    )}
                    </div>
                </div>
            </div>

            <PaginationNav
                paginator={activities}
                itemLabel={itemLabel}
                pageName={pageName}
            />
        </>
    );
}
