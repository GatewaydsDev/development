import { syncThemeMode } from '@/Components/ThemeProvider';
import DashboardSidebar from '@/Components/DashboardSidebar';
import { Dialog as DialogPrimitive } from 'radix-ui';
import ExpenseUpdates from '@/Components/ExpenseUpdates';
import IncomingAlert from '@/Components/IncomingAlert';
import PushNotificationButton from '@/Components/PushNotificationButton';
import FollowUpReminders from '@/Components/FollowUpReminders';
import ContactFollowUpReminders from '@/Components/ContactFollowUpReminders';
import TabUnreadBadge from '@/Components/TabUnreadBadge';
import AiAssistant from '@/Components/AiAssistant';
import LegalFooterLinks from '@/Components/LegalFooterLinks';
import DailySecurityQuiz from '@/Components/DailySecurityQuiz';
import InternalChat from '@/Components/InternalChat';
import DashboardSnapDrawer from '@/Components/DashboardSnapDrawer';
import QuickSearch, { QuickSearchButton } from '@/Components/QuickSearch';
import NavLink from '@/Components/NavLink';
import PermissionWatcher from '@/Components/PermissionWatcher';
import {
    RevisionAssignmentListener,
    RevisionAssignmentsMenu,
} from '@/Components/RevisionAssignments';
import LogoutConfirmDialog from '@/Components/LogoutConfirmDialog';
import ThemeModeToggle from '@/Components/ThemeModeToggle';
import UnreadMailButton from '@/Components/UnreadMailButton';
import UserAvatar from '@/Components/UserAvatar';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';

import { openSnapDrawer } from '@/lib/shortcuts';
import { PageProps } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import {
    BellIcon,
    Eye,
    EyeOff,
    LockKeyhole,
    SparklesIcon,
    MailOpenIcon,
    LogOutIcon,
    XIcon,
    ZapIcon,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import {
    FormEvent,
    PropsWithChildren,
    ReactNode,
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
} from 'react';

function xsrfToken(): string {
    const raw = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);

    return raw ? decodeURIComponent(raw) : '';
}

function SessionLockScreen({
    name,
    avatarUrl,
    onUnlock,
}: {
    name: string;
    avatarUrl?: string | null;
    onUnlock: () => void;
}) {
    const [password, setPassword] = useState('');
    const [visible, setVisible] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        setProcessing(true);
        setError('');

        try {
            const response = await fetch(route('session.unlock'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify({ password }),
            });

            if (response.status === 204) {
                setPassword('');
                onUnlock();

                return;
            }

            const body = (await response.json().catch(() => null)) as {
                message?: string;
                errors?: { password?: string[] };
            } | null;

            if (response.status === 401) {
                window.location.assign(route('login'));

                return;
            }

            setError(
                body?.errors?.password?.[0] ??
                    body?.message ??
                    'That password did not unlock the workspace.',
            );
        } catch {
            setError('The workspace could not be unlocked. Try again.');
        } finally {
            setProcessing(false);
        }
    };

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="session-lock-title"
            className="pointer-events-auto fixed inset-0 z-[300] flex items-center justify-center bg-slate-950/75 p-4 backdrop-blur-xl"
        >
            <form
                onSubmit={submit}
                autoComplete="off"
                className="w-full max-w-sm rounded-2xl border border-white/10 bg-card px-6 py-7 text-card-foreground shadow-2xl"
            >
                <div className="flex items-center gap-3">
                    <UserAvatar name={name} avatarUrl={avatarUrl} className="size-12 text-base" />
                    <div className="min-w-0">
                        <p className="truncate text-sm font-medium text-foreground">{name}</p>
                        <p className="text-xs text-muted-foreground">Signed in</p>
                    </div>
                </div>
                <div className="mt-5 flex size-11 items-center justify-center rounded-full bg-emerald-600/15 text-emerald-700 dark:text-emerald-300">
                    <LockKeyhole className="size-5" aria-hidden="true" />
                </div>
                <h2 id="session-lock-title" className="mt-3 text-lg font-semibold text-foreground">
                    Workspace locked
                </h2>
                <p className="mt-1.5 text-sm leading-6 text-muted-foreground">
                    This screen was covered after a period of inactivity. Enter your password to continue. Three incorrect passwords sign you out.
                </p>
                <label htmlFor="session-lock-password" className="mt-5 block text-sm font-medium text-foreground">
                    Password
                </label>
                <div className="relative mt-1.5">
                    <input
                        id="session-lock-password"
                        type="text"
                        name="session-lock-secret"
                        value={password}
                        autoComplete="off"
                        autoFocus
                        data-1p-ignore="true"
                        data-lpignore="true"
                        data-bwignore="true"
                        onChange={(event) => setPassword(event.target.value)}
                        className={`block h-11 w-full rounded-md border border-border bg-background pe-11 px-3 text-foreground focus:border-ring focus:ring-ring ${visible ? '' : '[-webkit-text-security:disc]'}`}
                    />
                    <button
                        type="button"
                        onClick={() => setVisible((current) => !current)}
                        className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground hover:text-foreground"
                        aria-label={visible ? 'Hide password' : 'Show password'}
                    >
                        {visible ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                    </button>
                </div>
                {error ? <p className="mt-2 text-sm text-destructive">{error}</p> : null}
                <button
                    type="submit"
                    disabled={processing || password === ''}
                    className="mt-5 inline-flex h-11 w-full items-center justify-center rounded-md bg-emerald-700 px-4 text-sm font-medium text-white hover:bg-emerald-800 disabled:opacity-50"
                >
                    {processing ? 'Checking…' : 'Continue'}
                </button>
            </form>
        </div>
    );
}

const notificationPollInterval = 60_000;
const idleActivityEvents = [
    'mousedown',
    'mousemove',
    'keydown',
    'scroll',
    'touchstart',
    'click',
] as const;

export default function Authenticated({
    header,
    stickyTitle,
    stickyActions,
    pinnedAction,
    // Kept for API compatibility; all app pages now use the full width after the sidebar.
    fullWidth: _fullWidth = false,
    collapseSidebar = false,
    children,
}: PropsWithChildren<{
    header?: ReactNode;
    stickyTitle?: string;
    stickyActions?: ReactNode;
    pinnedAction?: ReactNode;
    fullWidth?: boolean;
    collapseSidebar?: boolean;
}>) {
    const page = usePage<PageProps>();
    const { auth, session, flash, impersonation } = page.props;
    const can = auth.can ?? {};
    const appHome = can.viewDashboard
        ? route('dashboard')
        : can.viewClientPortal
          ? route('portal.index')
          : route('profile.edit');
    const existingTakeoffMessage = [flash?.success, flash?.error].find(
        (message): message is string =>
            typeof message === 'string' && /takeoff/i.test(message) && message.includes('already exists'),
    ) ?? null;
    const user = auth.user;
    const idleTimeoutMinutes = Number(session?.idleTimeoutMinutes ?? 0);
    const sessionLockMinutes = Number(session?.sessionLockMinutes ?? 0);
    const canManageExpenses = Boolean(auth.can?.manageExpenses);
    const canManageNotifications = Boolean(auth.can?.manageNotifications);
    const notifications = auth.notifications;
    const systemUpdatesUnread = auth.systemUpdatesUnread ?? 0;
    const hasUnreadNotifications = notifications.unreadCount > 0;
    const previousUnreadCount = useRef(notifications.unreadCount);
    const idleTimeoutRef = useRef<number | null>(null);
    const lockTimeoutRef = useRef<number | null>(null);
    const hasIdleLoggedOut = useRef(false);
    const lockedRef = useRef(false);
    const armIdleRef = useRef<() => void>(() => undefined);
    const [sessionLocked, setSessionLocked] = useState(false);
    const [shouldShakeBell, setShouldShakeBell] = useState(false);

    const [confirmLogout, setConfirmLogout] = useState(false);
    const [showingNavigationDropdown, setShowingNavigationDropdown] =
        useState(false);
    const [sidebarCollapsed, setSidebarCollapsed] = useState<boolean>(() => {
        if (typeof window === 'undefined') {
            return false;
        }

        return window.localStorage.getItem('sidebarCollapsed') === '1';
    });

    useEffect(() => {
        const token = () => {
            const raw = document.cookie
                .split('; ')
                .find((item) => item.startsWith('XSRF-TOKEN='))
                ?.slice('XSRF-TOKEN='.length);

            return raw ? decodeURIComponent(raw) : '';
        };
        const ping = () => {
            if (document.visibilityState !== 'visible') {
                return;
            }

            void fetch(route('presence.ping'), {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': token() },
                credentials: 'same-origin',
            }).catch(() => undefined);
        };

        ping();
        const timer = window.setInterval(ping, 60000);

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => {
        const query = window.matchMedia('(min-width: 1024px)');
        const close = (event: MediaQueryListEvent) => {
            if (event.matches) {
                setShowingNavigationDropdown(false);
            }
        };

        query.addEventListener('change', close);

        return () => query.removeEventListener('change', close);
    }, []);

    useLayoutEffect(() => {
        document.documentElement.dataset.dashboardTheme =
            user.dashboard_theme || 'gateway';

        return () => {
            document.documentElement.dataset.dashboardTheme = 'gateway';
        };
    }, [user.dashboard_theme]);

    useLayoutEffect(() => {
        document.documentElement.dataset.dashboardGradient =
            user.dashboard_gradient || 'none';

        return () => {
            document.documentElement.dataset.dashboardGradient = 'none';
        };
    }, [user.dashboard_gradient]);

    useLayoutEffect(() => {
        document.documentElement.dataset.dashboardSurface =
            user.dashboard_surface || 'default';
        syncThemeMode();

        return () => {
            document.documentElement.dataset.dashboardSurface = 'default';
            syncThemeMode();
        };
    }, [user.dashboard_surface]);

    useEffect(() => {
        if (typeof window === 'undefined') {
            return;
        }

        window.localStorage.setItem(
            'sidebarCollapsed',
            sidebarCollapsed ? '1' : '0',
        );
        document.documentElement.dataset.sidebarCollapsed = sidebarCollapsed
            ? '1'
            : '0';
    }, [sidebarCollapsed]);

    useLayoutEffect(() => {
        if (!collapseSidebar || typeof window === 'undefined') {
            return;
        }

        const wasCollapsed = window.localStorage.getItem('sidebarCollapsed') === '1';
        setSidebarCollapsed(true);
        setShowingNavigationDropdown(false);

        return () => {
            setSidebarCollapsed(wasCollapsed);
        };
    }, [collapseSidebar]);

    const navRef = useRef<HTMLElement>(null);
    const headerRef = useRef<HTMLElement>(null);
    const [navHeight, setNavHeight] = useState(0);
    const [pageTitleVisible, setPageTitleVisible] = useState(true);
    const [headerHeading, setHeaderHeading] = useState('');
    const [headerBreadcrumb, setHeaderBreadcrumb] = useState<
        Array<{ label: string; href: string | null }>
    >([]);
    const compactTitle = (stickyTitle ?? headerHeading).trim();
    const showCompactTitle = Boolean(header && compactTitle && !pageTitleVisible);

    useEffect(() => {
        const nav = navRef.current;

        if (!nav) {
            return;
        }

        const updateNavHeight = () => {
            setNavHeight(nav.getBoundingClientRect().height);
        };

        updateNavHeight();

        if (typeof ResizeObserver === 'undefined') {
            window.addEventListener('resize', updateNavHeight);

            return () => window.removeEventListener('resize', updateNavHeight);
        }

        const observer = new ResizeObserver(updateNavHeight);
        observer.observe(nav);

        return () => observer.disconnect();
    }, [showingNavigationDropdown]);

    useEffect(() => {
        const applyStickyTop = () => {
            const nav = navRef.current?.getBoundingClientRect().height ?? 0;
            const title = window.document.querySelector('[data-sticky-page-title]')?.getBoundingClientRect().height ?? 0;
            window.document.documentElement.style.setProperty('--app-sticky-top', `${Math.round(nav + title)}px`);
        };

        applyStickyTop();
        const observer = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(applyStickyTop);
        if (navRef.current) {
            observer?.observe(navRef.current);
        }
        const title = window.document.querySelector('[data-sticky-page-title]');
        if (title) {
            observer?.observe(title);
        }
        window.addEventListener('scroll', applyStickyTop, { passive: true });
        window.addEventListener('resize', applyStickyTop);

        return () => {
            observer?.disconnect();
            window.removeEventListener('scroll', applyStickyTop);
            window.removeEventListener('resize', applyStickyTop);
        };
    }, [navHeight, showCompactTitle]);

    useEffect(() => {
        const headerElement = headerRef.current;

        if (!headerElement) {
            setHeaderHeading('');
            setHeaderBreadcrumb([]);
            setPageTitleVisible(true);
            return;
        }

        const titleElement =
            headerElement.querySelector('h2') ?? headerElement;
        const breadcrumbElement =
            headerElement.querySelector<HTMLElement>('nav[aria-label="Breadcrumb"]')
            ?? headerElement.querySelector<HTMLElement>('nav');

        setHeaderHeading(titleElement.textContent?.trim() ?? '');
        setHeaderBreadcrumb(
            breadcrumbElement
                ? Array.from(breadcrumbElement.children).flatMap((child) => {
                    const label = child.textContent?.trim() ?? '';

                    if (label === '') {
                        return [];
                    }

                    return [{
                        label,
                        href: child instanceof HTMLAnchorElement
                            ? child.getAttribute('href')
                            : null,
                    }];
                })
                : [],
        );

        const updateTitleVisibility = () => {
            const navBottom =
                navRef.current?.getBoundingClientRect().bottom ?? 0;
            const titleBottom = titleElement.getBoundingClientRect().bottom;

            setPageTitleVisible(titleBottom > navBottom + 8);
        };

        updateTitleVisibility();
        window.addEventListener('scroll', updateTitleVisibility, {
            passive: true,
        });
        window.addEventListener('resize', updateTitleVisibility);

        return () => {
            window.removeEventListener('scroll', updateTitleVisibility);
            window.removeEventListener('resize', updateTitleVisibility);
        };
    }, [page.url, stickyTitle]);

    const [centeredNotice, setCenteredNotice] = useState<string | null>(null);

    useEffect(() => {
        if (flash?.success && flash.success !== existingTakeoffMessage) {
            toast.success(flash.success);
        }

        if (flash?.error && flash.error !== existingTakeoffMessage) {
            toast.error(flash.error);
        }
    }, [existingTakeoffMessage, flash?.success, flash?.error]);

    useEffect(() => {
        if (!existingTakeoffMessage) {
            return;
        }

        setCenteredNotice(existingTakeoffMessage);
        const timer = window.setTimeout(() => setCenteredNotice(null), 8_000);

        return () => window.clearTimeout(timer);
    }, [existingTakeoffMessage]);

    useEffect(() => {
        if (!canManageNotifications) {
            return;
        }

        const { stop } = router.poll(
            notificationPollInterval,
            {
                only: ['auth'],
                async: true,
                showProgress: false,
            },
            {
                keepAlive: false,
                autoStart: true,
            },
        );

        return () => stop();
    }, [canManageNotifications]);

    useEffect(() => {
        if (notifications.unreadCount > previousUnreadCount.current) {
            setShouldShakeBell(true);

            const timeout = window.setTimeout(() => {
                setShouldShakeBell(false);
            }, 1400);

            previousUnreadCount.current = notifications.unreadCount;

            return () => window.clearTimeout(timeout);
        }

        previousUnreadCount.current = notifications.unreadCount;
    }, [notifications.unreadCount]);

    useEffect(() => {
        lockedRef.current = sessionLocked;
    }, [sessionLocked]);

    useEffect(() => {
        if (!user || idleTimeoutMinutes <= 0) {
            return;
        }

        const idleTimeoutMs = idleTimeoutMinutes * 60 * 1000;
        const lockMs =
            sessionLockMinutes > 0
                ? sessionLockMinutes * 60 * 1000
                : 0;
        const clearIdleTimeout = () => {
            if (idleTimeoutRef.current !== null) {
                window.clearTimeout(idleTimeoutRef.current);
                idleTimeoutRef.current = null;
            }

            if (lockTimeoutRef.current !== null) {
                window.clearTimeout(lockTimeoutRef.current);
                lockTimeoutRef.current = null;
            }
        };
        const logoutForInactivity = () => {
            if (hasIdleLoggedOut.current) {
                return;
            }

            hasIdleLoggedOut.current = true;
            router.post(route('logout'), undefined, {
                preserveScroll: false,
            });
        };
        const armIdle = () => {
            if (hasIdleLoggedOut.current || lockedRef.current) {
                return;
            }

            clearIdleTimeout();

            if (lockMs > 0 && lockMs < idleTimeoutMs) {
                lockTimeoutRef.current = window.setTimeout(() => {
                    lockedRef.current = true;
                    setSessionLocked(true);
                }, lockMs);
            }

            idleTimeoutRef.current = window.setTimeout(
                logoutForInactivity,
                idleTimeoutMs,
            );
        };
        const resetIdleTimeout = () => {
            if (lockedRef.current) {
                return;
            }

            armIdle();
        };

        armIdleRef.current = armIdle;
        armIdle();
        idleActivityEvents.forEach((eventName) => {
            window.addEventListener(eventName, resetIdleTimeout, {
                passive: true,
            });
        });

        return () => {
            clearIdleTimeout();
            idleActivityEvents.forEach((eventName) => {
                window.removeEventListener(eventName, resetIdleTimeout);
            });
        };
    }, [idleTimeoutMinutes, sessionLockMinutes, user]);

    const embedded = typeof window !== 'undefined' && window.parent !== window;

    const unlockSession = () => {
        lockedRef.current = false;
        setSessionLocked(false);
        armIdleRef.current();
    };

    if (embedded) {
        return (
            <div className={cn('min-h-screen bg-muted/30 text-foreground', sessionLocked && 'pointer-events-none')}>
                <Head>
                    <meta head-key="robots" name="robots" content="noindex, nofollow" />
                </Head>
                {stickyTitle?.trim() && <Head title={stickyTitle.trim()} />}
                {header ? (
                    <header className="border-b border-border bg-card">
                        <div className={cn('mx-auto w-full px-4 py-4 sm:px-6')}>
                            {header}
                        </div>
                    </header>
                ) : null}
                <div inert={sessionLocked ? true : undefined} aria-hidden={sessionLocked || undefined}>
                    <main className="min-w-0">{children}</main>
                    <footer className="border-t border-border px-4 py-4">
                        <LegalFooterLinks className="flex flex-wrap gap-x-5 gap-y-2 text-sm text-muted-foreground" />
                    </footer>
                </div>
                {sessionLocked ? (
                    <SessionLockScreen
                        name={user.name}
                        avatarUrl={user.avatar_url}
                        onUnlock={unlockSession}
                    />
                ) : null}
            </div>
        );
    }

    return (
        <div className={cn('min-h-screen bg-muted/30 text-foreground', sessionLocked && 'pointer-events-none')}>
            {sessionLocked ? (
                <SessionLockScreen
                    name={user.name}
                    avatarUrl={user.avatar_url}
                    onUnlock={unlockSession}
                />
            ) : null}
            <Head>
                <meta head-key="robots" name="robots" content="noindex, nofollow" />
            </Head>
            {stickyTitle?.trim() && <Head title={stickyTitle.trim()} />}
            {centeredNotice ? (
                <div className="fixed inset-0 z-[200] flex items-center justify-center bg-slate-950/55 p-4">
                    <div
                        role="alertdialog"
                        aria-modal="true"
                        aria-labelledby="existing-takeoff-title"
                        className="w-full max-w-md rounded-xl border border-border bg-background px-6 py-6 text-center shadow-2xl"
                    >
                        <p id="existing-takeoff-title" className="text-lg font-semibold text-foreground">
                            {centeredNotice}
                        </p>
                        <p className="mt-2 text-sm text-muted-foreground">
                            The existing takeoff was not changed.
                        </p>
                        <button
                            type="button"
                            className="mt-5 inline-flex h-10 items-center rounded-full bg-emerald-700 px-5 text-sm font-semibold text-white hover:bg-emerald-800"
                            onClick={() => setCenteredNotice(null)}
                        >
                            Close
                        </button>
                    </div>
                </div>
            ) : null}
            <RevisionAssignmentListener userId={user.id} />
            <PermissionWatcher userId={user.id} />
            <TabUnreadBadge />
            {canManageExpenses ? <ExpenseUpdates /> : null}
            {/* Full-height sidebar covering the whole left side (desktop) */}
            <DashboardSidebar
                collapsed={sidebarCollapsed}
                onToggleCollapse={() =>
                    setSidebarCollapsed((value) => !value)
                }
                className={cn(
                    'hidden shrink-0 rounded-none border-y-0 border-l-0 border-r border-[#cfe0d6] shadow-none transition-[width] duration-500 ease-in-out motion-reduce:transition-none lg:fixed lg:inset-y-0 lg:left-0 lg:z-40 lg:flex lg:overflow-hidden dark:border-white/10',
                    sidebarCollapsed ? 'lg:w-16' : 'lg:w-64 xl:w-72 2xl:w-80',
                )}
            />

            <div
                className={cn(
                    'flex min-h-screen min-w-0 max-w-full flex-col overflow-x-clip transition-[padding] duration-500 ease-in-out motion-reduce:transition-none',
                    sidebarCollapsed ? 'lg:pl-16' : 'lg:pl-64 xl:pl-72 2xl:pl-80',
                )}
            >
                {impersonation ? (
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-950">
                        <p>
                            Signed in as {impersonation.name} ({impersonation.email}).
                        </p>
                        <button
                            type="button"
                            className="min-h-11 rounded-md border border-amber-400 bg-white px-3 py-2 text-sm font-medium text-amber-950 touch-manipulation hover:bg-amber-100"
                            onClick={() => router.delete(route('impersonation.destroy'))}
                        >
                            Return to your account
                        </button>
                    </div>
                ) : null}
                <nav
                    ref={navRef}
                    data-app-nav
                    className="sticky top-0 z-50 isolate border-b border-border bg-background"
                >
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <div className="flex min-w-0 items-center justify-between gap-2 overflow-visible py-2 sm:py-2.5 md:py-3 lg:gap-8">
                        <div className="flex min-w-0 items-center gap-2">
                            {/* Mobile: brand (sidebar is off-canvas here) */}
                            <Link
                                href={appHome}
                                className="min-w-0 truncate text-base font-bold tracking-tight text-foreground lg:hidden"
                            >
                                Gateway
                            </Link>

                            <div className="hidden gap-6 xl:-my-px xl:flex xl:items-center">
                                <NavLink
                                    href={route('home')}
                                    active={route().current('home')}
                                >
                                    Home
                                </NavLink>

                                {can.viewDashboard ? (
                                    <NavLink
                                        href={route('dashboard')}
                                        active={route().current('dashboard')}
                                    >
                                        Dashboard
                                    </NavLink>
                                ) : can.viewClientPortal ? (
                                    <NavLink
                                        href={route('portal.index')}
                                        active={route().current('portal.index')}
                                    >
                                        My projects
                                    </NavLink>
                                ) : null}
                            </div>
                        </div>

                        <div className="hidden gap-2 lg:ms-6 lg:flex lg:items-center lg:gap-4">
                            <QuickSearchButton />
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => openSnapDrawer()}
                                aria-label="Open fast menu"
                                title="Fast menu"
                            >
                                <ZapIcon data-icon="inline-start" />
                                <span className="hidden xl:inline">Fast</span>
                            </Button>
                            <ThemeModeToggle />
                            <div className="flex items-center gap-1.5">
                            {systemUpdatesUnread > 0 && (
                                <Link
                                    href={route('admin.system-updates.index')}
                                    className="relative inline-flex size-9 items-center justify-center rounded-md border border-red-500/50 bg-background text-red-600 shadow-sm shadow-red-500/20 transition hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/30"
                                    aria-label={`${systemUpdatesUnread} new system updates`}
                                    title={`${systemUpdatesUnread} new system update${systemUpdatesUnread === 1 ? '' : 's'}`}
                                >
                                    <SparklesIcon className="size-4" />
                                    <span className="absolute -right-1 -top-1 flex size-3">
                                        <span className="absolute inline-flex size-full animate-ping rounded-full bg-red-500 opacity-75" />
                                        <span className="relative inline-flex size-3 rounded-full bg-red-500 ring-2 ring-background" />
                                    </span>
                                </Link>
                            )}
                            {auth.companyMaster ? null : <UnreadMailButton />}
                            <PushNotificationButton />
                                                        <RevisionAssignmentsMenu />

                            {canManageNotifications && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        type="button"
                                        className={
                                            'relative inline-flex size-9 items-center justify-center rounded-md border bg-background transition hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background ' +
                                            (hasUnreadNotifications
                                                ? 'border-destructive/50 text-destructive shadow-sm shadow-destructive/20'
                                                : 'border-border text-muted-foreground') +
                                            (shouldShakeBell
                                                ? ' animate-bell-shake'
                                                : '')
                                        }
                                        aria-label="Open notifications"
                                    >
                                        <BellIcon className="size-4" />
                                        {hasUnreadNotifications && (
                                            <span className="absolute -right-1 -top-1 flex min-w-5 items-center justify-center rounded-full bg-destructive px-1.5 text-[0.65rem] font-semibold leading-5 text-white ring-2 ring-background">
                                                {notifications.unreadCount}
                                            </span>
                                        )}
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    className="w-[min(20rem,calc(100vw-2rem))]"
                                >
                                    <DropdownMenuLabel className="flex items-center justify-between gap-3">
                                        Notifications
                                        {hasUnreadNotifications && (
                                            <Badge variant="destructive">
                                                {notifications.unreadCount} new
                                            </Badge>
                                        )}
                                    </DropdownMenuLabel>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuGroup>
                                        {notifications.latestUnread.length >
                                        0 ? (
                                            notifications.latestUnread.map(
                                                (notification) => (
                                                    <DropdownMenuItem
                                                        key={notification.id}
                                                        asChild
                                                        className="items-start"
                                                    >
                                                        <Link
                                                            href={route(
                                                                'notifications.show',
                                                                notification.id,
                                                            )}
                                                            className="flex w-full items-start gap-3 rounded-md px-2 py-2 text-left"
                                                        >
                                                            <MailOpenIcon className="mt-0.5 size-4 text-muted-foreground" />
                                                            <span className="flex min-w-0 flex-1 flex-col gap-1">
                                                                <span className="font-medium text-foreground">
                                                                    {
                                                                        notification.title
                                                                    }
                                                                </span>
                                                                <span className="text-xs text-muted-foreground">
                                                                    {notification.name ||
                                                                        notification.email ||
                                                                        'New contact'}
                                                                </span>
                                                                {notification.message && (
                                                                    <span className="line-clamp-2 text-xs text-muted-foreground">
                                                                        {
                                                                            notification.message
                                                                        }
                                                                    </span>
                                                                )}
                                                                <span className="text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                                                    Open message
                                                                </span>
                                                            </span>
                                                        </Link>
                                                    </DropdownMenuItem>
                                                ),
                                            )
                                        ) : (
                                            <div className="px-2 py-4 text-sm text-muted-foreground">
                                                No unread notifications.
                                            </div>
                                        )}
                                    </DropdownMenuGroup>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href={route('notifications.index')}
                                            className="justify-center font-medium"
                                        >
                                            View all notifications
                                        </Link>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                            )}
                            <button
                                type="button"
                                onClick={() => setConfirmLogout(true)}
                                className="inline-flex size-9 items-center justify-center rounded-md border border-red-500/50 bg-background text-red-600 transition hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background dark:text-red-400 dark:hover:bg-red-950/30"
                                aria-label="Log out"
                                title="Log out"
                            >
                                <LogOutIcon className="size-4" />
                            </button>
                            </div>
                        </div>

                        <div className="flex shrink-0 items-center gap-1 lg:hidden">
                            <QuickSearchButton compact />
                            <div id="mobile-ai-nav-slot" className="contents" />
                            <div id="mobile-chat-nav-slot" className="contents" />
                            {auth.companyMaster ? null : <UnreadMailButton />}
                            <RevisionAssignmentsMenu />
                            <button
                                type="button"
                                aria-label="Open menu"
                                aria-expanded={showingNavigationDropdown}
                                onClick={() => setShowingNavigationDropdown(true)}
                                className="inline-flex size-11 items-center justify-center rounded-md text-muted-foreground transition duration-150 ease-in-out hover:bg-muted hover:text-foreground focus:bg-muted focus:text-foreground focus:outline-none"
                            >
                                <svg
                                    className="h-6 w-6"
                                    stroke="currentColor"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        className={
                                            !showingNavigationDropdown
                                                ? 'inline-flex'
                                                : 'hidden'
                                        }
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        strokeWidth="2"
                                        d="M4 6h16M4 12h16M4 18h16"
                                    />
                                    <path
                                        className={
                                            showingNavigationDropdown
                                                ? 'inline-flex'
                                                : 'hidden'
                                        }
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        strokeWidth="2"
                                        d="M6 18L18 6M6 6l12 12"
                                    />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <DialogPrimitive.Root
                    open={showingNavigationDropdown}
                    onOpenChange={setShowingNavigationDropdown}
                >
                    <DialogPrimitive.Portal>
                        <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-black/50 data-open:animate-in data-open:fade-in-0 data-closed:animate-out data-closed:fade-out-0 lg:hidden" />
                        <DialogPrimitive.Content
                            aria-describedby={undefined}
                            className="fixed inset-y-0 left-0 z-50 flex w-[88vw] max-w-sm flex-col gap-3 overscroll-contain bg-background p-3 shadow-xl outline-none data-open:animate-in data-open:slide-in-from-left data-closed:animate-out data-closed:slide-out-to-left lg:hidden"
                        >
                            <DialogPrimitive.Title className="sr-only">
                                Main menu
                            </DialogPrimitive.Title>
                            <div className="flex shrink-0 flex-wrap items-center gap-2 rounded-xl border border-border bg-card p-3">
                                <UserAvatar
                                    name={user.name}
                                    avatarUrl={user.avatar_url}
                                    initials={user.initials}
                                    className="size-10"
                                />
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-sm font-semibold text-foreground">
                                        {user.name}
                                    </p>
                                    <Link
                                        href={route('profile.edit')}
                                        onClick={() => setShowingNavigationDropdown(false)}
                                        className="text-xs font-medium text-primary hover:underline"
                                    >
                                        View profile
                                    </Link>
                                </div>
                                <ThemeModeToggle />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    className="size-11 shrink-0"
                                    onClick={() => {
                                        setShowingNavigationDropdown(false);
                                        openSnapDrawer();
                                    }}
                                    aria-label="Open fast menu"
                                    title="Fast menu"
                                >
                                    <ZapIcon />
                                </Button>
                                <DialogPrimitive.Close
                                    aria-label="Close menu"
                                    className="flex size-11 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                                >
                                    <XIcon className="size-5" />
                                </DialogPrimitive.Close>
                            </div>
                            <div className="min-h-0 flex-1">
                                <DashboardSidebar
                                    onNavigate={() => setShowingNavigationDropdown(false)}
                                    className="rounded-xl shadow-none"
                                />
                            </div>
                        </DialogPrimitive.Content>
                    </DialogPrimitive.Portal>
                </DialogPrimitive.Root>
            </nav>

                <LogoutConfirmDialog open={confirmLogout} onOpenChange={setConfirmLogout} />
                <IncomingAlert />
                {Boolean(auth.can?.manageProjectControl) ? <FollowUpReminders /> : null}
                {Boolean(auth.can?.manageFollowUps) ? <ContactFollowUpReminders /> : null}

                {/* Main Content Area */}
                <div className="flex min-w-0 flex-1 flex-col">
                    {header && (
                        <header
                            ref={headerRef}
                            className="border-b border-border bg-card shadow-sm"
                        >
                            <div data-page-header className={cn('mx-auto w-full min-w-0 max-w-full px-4 py-4 sm:px-6 sm:py-6 lg:px-8')}>
                                {header}
                            </div>
                        </header>
                    )}

                    {showCompactTitle && (
                        <div
                            data-sticky-page-title
                            className={cn(
                                'fixed left-0 right-0 z-30 border-b border-border bg-card/95 shadow-sm backdrop-blur transition-[left] duration-500 ease-in-out motion-reduce:transition-none',
                                sidebarCollapsed
                                    ? 'lg:left-16'
                                    : 'lg:left-64 xl:left-72 2xl:left-80',
                            )}
                            style={{ top: navHeight }}
                        >
                            <div className={cn('mx-auto flex w-full flex-col gap-2 px-4 py-2 sm:px-6 lg:flex-row lg:items-center lg:justify-between lg:px-8', pinnedAction && 'lg:pr-40')}>
                                <div className="grid min-w-0 flex-1 gap-0.5">
                                    {headerBreadcrumb.length > 0 ? (
                                        <nav
                                            aria-label="Breadcrumb"
                                            className="flex min-w-0 items-center gap-1.5 overflow-hidden text-xs font-medium text-muted-foreground"
                                        >
                                            {headerBreadcrumb.map((item, index) =>
                                                item.href ? (
                                                    <Link
                                                        key={`${item.label}-${index}`}
                                                        href={item.href}
                                                        className="shrink-0 transition hover:text-foreground"
                                                    >
                                                        {item.label}
                                                    </Link>
                                                ) : (
                                                    <span
                                                        key={`${item.label}-${index}`}
                                                        className={cn(
                                                            item.label === '/'
                                                                ? 'shrink-0'
                                                                : 'min-w-0 truncate last:text-foreground',
                                                        )}
                                                    >
                                                        {item.label}
                                                    </span>
                                                ),
                                            )}
                                        </nav>
                                    ) : null}
                                    <p className="truncate text-lg font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                                        {compactTitle}
                                    </p>
                                </div>
                                {stickyActions ? (
                                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                                        {stickyActions}
                                    </div>
                                ) : null}
                            </div>
                        </div>
                    )}

                    {pinnedAction ? (
                        <div
                            className="fixed right-4 bottom-[max(1rem,env(safe-area-inset-bottom))] z-[45] lg:bottom-auto lg:right-6 lg:top-[var(--page-nav-height)]"
                            style={{ ['--page-nav-height' as string]: `${navHeight + 12}px` }}
                        >
                            {pinnedAction}
                        </div>
                    ) : null}

                    <main className="relative z-0 min-w-0 flex-1 overflow-x-clip">{children}</main>
                    <footer className="border-t border-border px-4 py-4 sm:px-6 lg:px-8">
                        <LegalFooterLinks className="flex flex-wrap gap-x-5 gap-y-2 text-sm text-muted-foreground" />
                    </footer>
                </div>
            </div>

            <DailySecurityQuiz />
            <DashboardSnapDrawer />
            <QuickSearch />
            <InternalChat />
            {can.viewDashboard ? <AiAssistant /> : null}
        </div>
    );
}
