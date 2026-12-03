import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import ActionHint from '@/Components/ActionHint';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { BlockHistoryButton, fmt, RELEASE_METHODS, type BlockLog } from './Partials/BlockHistory';
import PaginationNav from '@/Components/PaginationNav';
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
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { PageProps } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArchiveIcon,
    ArchiveRestoreIcon,
    BriefcaseBusinessIcon,
    ChevronDownIcon,
    CircleHelpIcon,
    CrownIcon,
    EditIcon,
    EyeIcon,
    BuildingIcon,
    HardHatIcon,
    LogInIcon,
    MailIcon,
    MonitorIcon,
    SmartphoneIcon,
    TabletIcon,
    PhoneIcon,
    SearchIcon,
    ShieldIcon,
    SlidersHorizontalIcon,
    UserPlusIcon,
    UsersIcon,
    ShieldAlertIcon,
    ShieldCheckIcon,
    UserRoundIcon,
} from 'lucide-react';
import { FormEvent, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

type UserRow = {
    id: number;
    uuid: string;
    name: string;
    email: string;
    microsoft_mailbox?: string | null;
    microsoft_app_ready?: boolean;
    primary_email?: string | null;
    primary_phone?: string | null;
    job_title?: string | null;
    date_of_birth: string | null;
    preferred_language: {
        id: number;
        name: string;
        abbreviation: string;
    } | null;
    level: {
        id: number;
        uuid: string;
        name: string;
    } | null;
    created_at: string | null;
    last_login_at: string | null;
    last_login_device?: 'website' | 'mobile' | 'tablet' | null;
    status?: string;
    can_change_status?: boolean;
    can_archive?: boolean;
    archived?: boolean;
    block_history?: BlockLog[];
    client_role?: 'master' | 'manager' | 'viewer';
    company_name?: string | null;
    timezone_country?: string | null;
    timezone_city?: string | null;
    employee?: {
        uuid: string;
        name: string;
        job_title?: string | null;
        status_label?: string | null;
    } | null;
    activity?: UserActivityItem[] | null;
};

type UserActivityItem = {
    event: string;
    label: string;
    occurred_on: string;
    impersonator?: string | null;
};

type ClientGroup = { uuid: string; name: string; members: UserRow[] };

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type UsersPaginator = {
    data: UserRow[];
    current_page: number;
    from: number | null;
    last_page: number;
    per_page: number;
    to: number | null;
    total: number;
    links: PaginationLink[];
};

type BlockLogRow = BlockLog & { user_status?: string | null; can_change_status?: boolean };

type IndexProps = {
    clientGroups?: ClientGroup[];
    canArchiveUsers?: boolean;
    filters: {
        search?: string;
        archived?: boolean;
    };
    users: UsersPaginator;
    blockLogs?: BlockLogRow[];
    registrationRequests?: RegistrationRequestRow[];
    registrationLevels?: { role: string; label: string }[];
    statistics?: UserDirectoryStats;
};

type UserDirectoryStats = {
    active: number;
    blocked: number;
    deactivated: number;
    other_status: number;
    archived: number;
    total: number;
    current: number;
    never_signed_in: number;
    website: number;
    mobile: number;
    tablet: number;
    no_device: number;
    client_companies: number;
    pending_signups: number;
};

const emptyStats: UserDirectoryStats = {
    active: 0,
    blocked: 0,
    deactivated: 0,
    other_status: 0,
    archived: 0,
    total: 0,
    current: 0,
    never_signed_in: 0,
    website: 0,
    mobile: 0,
    tablet: 0,
    no_device: 0,
    client_companies: 0,
    pending_signups: 0,
};

function StatGroup({
    title,
    hint,
    items,
}: {
    title: string;
    hint: string;
    items: { label: string; value: number }[];
}) {
    return (
        <div className="min-w-0 px-4 py-3">
            <div className="flex items-baseline justify-between gap-3">
                <h3 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{title}</h3>
                <p className="text-xs text-muted-foreground">{hint}</p>
            </div>
            <dl className="mt-2 grid grid-cols-2 gap-x-3 gap-y-2 lg:grid-cols-3">
                {items.map((item) => (
                    <div key={item.label} className="min-w-0">
                        <dt className="truncate text-[11px] text-muted-foreground">{item.label}</dt>
                        <dd className="text-lg font-semibold tabular-nums text-foreground">{item.value}</dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}

type RegistrationRequestRow = {
    id: number;
    name: string;
    email: string;
    status: string;
    level: string | null;
    role: string | null;
    ip_address: string | null;
    requested_at: string | null;
    approve_url: string;
    deny_url: string;
    reopen_url: string;
};

const REQUEST_STATUS: Record<string, { label: string; dot: string; badge: string }> = {
    pending: {
        label: 'Pending',
        dot: 'bg-amber-500',
        badge: 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300',
    },
    approved: {
        label: 'Approved',
        dot: 'bg-emerald-500',
        badge: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    },
    denied: {
        label: 'Denied',
        dot: 'bg-red-500',
        badge: 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300',
    },
    expired: {
        label: 'Link expired',
        dot: 'bg-slate-400',
        badge: 'border-slate-500/30 bg-slate-500/10 text-slate-700 dark:text-slate-300',
    },
};

function RegistrationStatusControl({
    request,
    levels,
}: {
    request: RegistrationRequestRow;
    levels: { role: string; label: string }[];
}) {
    const [approving, setApproving] = useState<RegistrationRequestRow | null>(null);
    const [role, setRole] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const style = REQUEST_STATUS[request.status] ?? REQUEST_STATUS.pending;

    const post = (url: string, data: Record<string, string>, onSuccess?: () => void) => {
        setBusy(true);
        router.post(
            url,
            { ...data, return: 'users' },
            {
                preserveScroll: true,
                onSuccess,
                onError: (errors) => setError(errors.role ?? 'Could not complete this action.'),
                onFinish: () => setBusy(false),
            },
        );
    };

    const change = (status: string) => {
        if (status === 'approved') {
            setRole(request.role ?? '');
            setError('');
            setApproving(request);
        } else if (status === 'denied') {
            post(request.deny_url, {});
        } else if (status === 'pending') {
            post(request.reopen_url, {});
        }
    };

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger
                    disabled={busy}
                    aria-label={`Change status for ${request.name}`}
                    className="rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <Badge className={`h-6 gap-1.5 px-2.5 text-xs font-semibold ${style.badge}`}>
                        <span className={`size-1.5 rounded-full ${style.dot}`} />
                        {style.label}
                        <ChevronDownIcon className="size-3" />
                    </Badge>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="w-44">
                    <DropdownMenuRadioGroup value={request.status} onValueChange={change}>
                        {['pending', 'approved', 'denied'].map((value) => (
                            <DropdownMenuRadioItem key={value} value={value}>
                                <span className={`size-2 rounded-full ${REQUEST_STATUS[value].dot}`} />
                                {REQUEST_STATUS[value].label}
                            </DropdownMenuRadioItem>
                        ))}
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenu>
            <Dialog open={approving !== null} onOpenChange={(open) => !open && setApproving(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Approve {approving?.name}</DialogTitle>
                        <DialogDescription>
                            Choose the access level. A sign-up link will be emailed to {approving?.email}.
                        </DialogDescription>
                    </DialogHeader>
                    <select
                        aria-label="Access level"
                        className="h-9 rounded-md border border-input bg-background px-2 text-sm"
                        value={role}
                        onChange={(event) => setRole(event.target.value)}
                    >
                        <option value="">Select level…</option>
                        {levels.map((level) => (
                            <option key={level.role} value={level.role}>
                                {level.label}
                            </option>
                        ))}
                    </select>
                    {error && <p className="text-xs text-destructive">{error}</p>}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setApproving(null)}>
                            Cancel
                        </Button>
                        <Button
                            disabled={busy || !role}
                            onClick={() =>
                                approving && post(approving.approve_url, { role }, () => setApproving(null))
                            }
                        >
                            Approve and send email
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function NotifyUserButton({ log }: { log: BlockLogRow }) {
    const [open, setOpen] = useState(false);
    const [sending, setSending] = useState(false);
    const [email, setEmail] = useState(log.email);
    const [error, setError] = useState<string | null>(null);
    const emailValid = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email.trim());
    const sent = log.emails_sent > 0;
    const badge = (
        <Badge
            variant="outline"
            className={sent ? 'border-emerald-300 text-emerald-700 dark:text-emerald-300' : 'border-amber-300 text-amber-700 dark:text-amber-300'}
        >
            {sent ? 'Sent' : 'Not sent'}
            {log.can_change_status ? <MailIcon className="ml-1 size-3" /> : null}
        </Badge>
    );

    if (!log.can_change_status) {
        return badge;
    }

    return (
        <>
            <button
                type="button"
                aria-label={`Send email to ${log.name}`}
                className="rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                onClick={() => {
                    setEmail(log.email);
                    setError(null);
                    setOpen(true);
                }}
            >
                {badge}
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Email {log.name}</DialogTitle>
                        <DialogDescription>
                            Send an email about their current account status
                            {log.user_status ? ` (${log.user_status})` : ''}. If the account is active, the email
                            tells them they can sign in.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <label htmlFor={`notify-email-${log.id}`} className="text-sm font-medium">Send to</label>
                        <input
                            className="h-10 w-full rounded-md border border-border bg-background px-3 text-base md:text-sm"
                            id={`notify-email-${log.id}`}
                            type="email"
                            value={email}
                            onChange={(event) => {
                                setEmail(event.target.value);
                                setError(null);
                            }}
                            aria-invalid={email.trim() !== '' && !emailValid}
                            placeholder={log.email}
                        />
                        <p className="text-xs text-muted-foreground">
                            Defaults to {log.email}. Enter a different address to send it there instead.
                        </p>
                        {email.trim() !== '' && !emailValid ? (
                            <p className="text-sm text-red-600 dark:text-red-400">Enter a valid email address, like name@example.com.</p>
                        ) : error ? (
                            <p className="text-sm text-red-600 dark:text-red-400">{error}</p>
                        ) : null}
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setOpen(false)}>
                            Cancel
                        </Button>
                        <Button
                            disabled={sending || !emailValid}
                            onClick={() => {
                                setSending(true);
                                setError(null);
                                router.post(
                                    route('admin.users.block-logs.notify', log.id),
                                    { email: email.trim() },
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => setOpen(false),
                                        onError: (errors) => setError(errors.email ?? 'Could not send the email.'),
                                        onFinish: () => setSending(false),
                                    },
                                );
                            }}
                        >
                            Send email
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function BlockLogTable({
    logs,
    requests,
    levels,
}: {
    logs: BlockLogRow[];
    requests: RegistrationRequestRow[];
    levels: { role: string; label: string }[];
}) {
    return (
        <Card className="mt-6">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <ShieldAlertIcon className="size-5 text-red-500" />
                    Login block log
                </CardTitle>
                <p className="text-sm text-muted-foreground">
                    Sign-up requests from people who want access, and every time an account was blocked (failed sign-ins or by an administrator). Latest 25 blocks.
                </p>
            </CardHeader>
            <CardContent>
                {logs.length === 0 && requests.length === 0 ? (
                    <p className="py-6 text-center text-sm text-muted-foreground">
                        No blocked logins yet.
                    </p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[40rem] text-left text-sm sm:min-w-[48rem] md:min-w-[56rem] lg:min-w-full">
                            <thead className="text-xs uppercase text-muted-foreground">
                                <tr className="border-b border-border">
                                    <th className="py-2 pr-3 font-medium">Blocked at</th>
                                    <th className="py-2 pr-3 font-medium">User</th>
                                    <th className="py-2 pr-3 font-medium">Attempts</th>
                                    <th className="py-2 pr-3 font-medium">IP / device</th>
                                    <th className="py-2 pr-3 font-medium">Admin email</th>
                                    <th className="py-2 font-medium">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {requests.map((request) => (
                                    <tr key={`request-${request.id}`} className="border-b border-border/60 align-top">
                                        <td className="py-3 pr-3 whitespace-nowrap">{request.requested_at}</td>
                                        <td className="py-3 pr-3">
                                            <p className="font-medium">{request.name}</p>
                                            <p className="text-xs text-muted-foreground">{request.email}</p>
                                        </td>
                                        <td className="py-3 pr-3">Sign-up request</td>
                                        <td className="py-3 pr-3">{request.ip_address ?? '—'}</td>
                                        <td className="py-3 pr-3 text-xs text-muted-foreground">
                                            {request.level ? `Level: ${request.level}` : '—'}
                                        </td>
                                        <td className="py-3">
                                            <RegistrationStatusControl request={request} levels={levels} />
                                        </td>
                                    </tr>
                                ))}
                                {logs.map((log) => (
                                    <tr key={log.id} className="border-b border-border/60 align-top last:border-0">
                                        <td className="py-3 pr-3 whitespace-nowrap">{fmt(log.blocked_at)}</td>
                                        <td className="py-3 pr-3">
                                            <p className="font-medium">{log.name}</p>
                                            <p className="text-xs text-muted-foreground">{log.email}</p>
                                            {log.reason && <p className="mt-1 max-w-[220px] text-xs italic text-muted-foreground">“{log.reason}”</p>}
                                        </td>
                                        <td className="py-3 pr-3">{log.source === 'manual' ? `Manual${log.blocked_by ? ` · ${log.blocked_by}` : ''}` : log.attempts}</td>
                                        <td className="py-3 pr-3">
                                            <p>{log.ip_address ?? '—'}</p>
                                            <p className="max-w-[220px] truncate text-xs text-muted-foreground" title={log.user_agent ?? ''}>
                                                {log.user_agent ?? ''}
                                            </p>
                                        </td>
                                        <td className="py-3 pr-3">
                                            <NotifyUserButton log={log} />
                                        </td>
                                        <td className="py-3">
                                            <UserStatusControl
                                                user={{
                                                    id: log.user_id,
                                                    name: log.name,
                                                    status: log.user_status ?? (log.released_at ? 'active' : log.kind),
                                                    can_change_status: log.can_change_status,
                                                }}
                                            />
                                            {log.released_at && (
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    Released {fmt(log.released_at)}
                                                    <br />
                                                    {RELEASE_METHODS[log.release_method ?? ''] ?? log.release_method}
                                                    {log.released_by ? ` · ${log.released_by}` : ''}
                                                </p>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

const STATUS_STYLES: Record<string, { label: string; dot: string; badge: string }> = {
    active: {
        label: 'Active',
        dot: 'bg-emerald-500',
        badge: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    },
    deactivated: {
        label: 'Deactivated',
        dot: 'bg-slate-400',
        badge: 'border-slate-500/30 bg-slate-500/10 text-slate-700 dark:text-slate-300',
    },
    blocked: {
        label: 'Blocked',
        dot: 'bg-red-500',
        badge: 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300',
    },
};

function UserStatusControl({
    user,
}: {
    user: { id: number; name: string; status?: string; can_change_status?: boolean };
}) {
    const [pending, setPending] = useState<string | null>(null);
    const [reason, setReason] = useState('');
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [notifyUser, setNotifyUser] = useState(true);
    const current = user.status ?? 'active';
    const style = STATUS_STYLES[current] ?? STATUS_STYLES.active;
    const badge = (
        <Badge className={`h-6 gap-1.5 px-2.5 text-xs font-semibold ${style.badge}`}>
            <span className={`size-1.5 rounded-full ${style.dot}`} />
            {style.label}
            {user.can_change_status ? <ChevronDownIcon className="size-3" /> : null}
        </Badge>
    );

    if (!user.can_change_status) {
        return badge;
    }

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger
                    aria-label={`Change status for ${user.name}`}
                    className="rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    {badge}
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="w-44">
                    <DropdownMenuRadioGroup
                        value={current}
                        onValueChange={(status) => {
                            if (status !== current) {
                                setReason('');
                                setError('');
                                setNotifyUser(true);
                                setPending(status);
                            }
                        }}
                    >
                        {Object.entries(STATUS_STYLES).map(([value, option]) => (
                            <DropdownMenuRadioItem key={value} value={value}>
                                <span className={`size-2 rounded-full ${option.dot}`} />
                                {option.label}
                            </DropdownMenuRadioItem>
                        ))}
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenu>

            <Dialog open={pending !== null} onOpenChange={(open) => !open && setPending(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            Change status to {STATUS_STYLES[pending ?? 'active']?.label}
                        </DialogTitle>
                        <DialogDescription>
                            {user.name} is currently {style.label.toLowerCase()}. Tell us why you are changing it. Your name and
                            the time are saved with the reason.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="flex flex-col gap-2">
                        <label htmlFor={`reason-${user.id}`} className="text-sm font-medium">
                            Reason
                        </label>
                        <textarea
                            id={`reason-${user.id}`}
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            rows={3}
                            maxLength={500}
                            autoFocus
                            className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                            placeholder="Example: suspicious sign-in attempts, left the company…"
                        />
                        <label className="mt-1 flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={notifyUser}
                                onChange={(event) => setNotifyUser(event.target.checked)}
                            />
                            {pending === 'active'
                                ? 'Email the user that they can sign in again'
                                : 'Email the user about this change'}
                        </label>
                        {error && <p className="text-xs text-destructive">{error}</p>}
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setPending(null)}>
                            Cancel
                        </Button>
                        <Button
                            disabled={saving || reason.trim().length < 3}
                            variant={pending === 'active' ? 'default' : 'destructive'}
                            onClick={() => {
                                setSaving(true);
                                router.patch(
                                    route('admin.users.status', user.id),
                                    { status: pending, reason, notify_user: notifyUser },
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => setPending(null),
                                        onError: (errors) => setError(errors.reason ?? errors.status ?? 'Could not change the status.'),
                                        onFinish: () => setSaving(false),
                                    },
                                );
                            }}
                        >
                            Confirm change
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

const initials = (name: string) =>
    name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');

const AVATAR_TONES = [
    'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
    'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300',
    'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
    'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-300',
    'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300',
];

const avatarTone = (id: number) => AVATAR_TONES[id % AVATAR_TONES.length];

function UserLevelBadge({ name }: { name?: string | null }) {
    const normalized = name?.trim().toLowerCase() ?? '';
    let Icon = CircleHelpIcon;
    let tone =
        'border-slate-300 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-slate-950/50 dark:text-slate-300';

    if (['super admin', 'superadmin', 'super-admin'].includes(normalized)) {
        Icon = CrownIcon;
        tone =
            'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-300';
    } else if (normalized === 'administrator') {
        Icon = ShieldCheckIcon;
        tone =
            'border-violet-300 bg-violet-50 text-violet-800 dark:border-violet-700 dark:bg-violet-950/50 dark:text-violet-300';
    } else if (normalized === 'admin') {
        Icon = ShieldIcon;
        tone =
            'border-blue-300 bg-blue-50 text-blue-800 dark:border-blue-700 dark:bg-blue-950/50 dark:text-blue-300';
    } else if (normalized === 'project manager') {
        Icon = BriefcaseBusinessIcon;
        tone =
            'border-indigo-300 bg-indigo-50 text-indigo-800 dark:border-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300';
    } else if (normalized === 'foreman') {
        Icon = HardHatIcon;
        tone =
            'border-orange-300 bg-orange-50 text-orange-800 dark:border-orange-700 dark:bg-orange-950/50 dark:text-orange-300';
    } else if (normalized === 'employee') {
        Icon = UserRoundIcon;
        tone =
            'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300';
    } else if (normalized === 'client manager') {
        Icon = BuildingIcon;
        tone =
            'border-cyan-300 bg-cyan-50 text-cyan-800 dark:border-cyan-700 dark:bg-cyan-950/50 dark:text-cyan-300';
    } else if (normalized === 'client') {
        Icon = BuildingIcon;
        tone =
            'border-sky-300 bg-sky-50 text-sky-800 dark:border-sky-700 dark:bg-sky-950/50 dark:text-sky-300';
    } else if (normalized === 'visitor') {
        Icon = EyeIcon;
    } else if (normalized === 'user') {
        Icon = UserRoundIcon;
    }

    return (
        <Badge variant="outline" className={`max-w-full gap-1.5 whitespace-nowrap font-semibold ${tone}`}>
            <Icon className="size-3.5" />
            {name ?? 'No level'}
        </Badge>
    );
}

const loginDevices = {
    website: { label: 'Website', Icon: MonitorIcon },
    mobile: { label: 'Mobile', Icon: SmartphoneIcon },
    tablet: { label: 'Tablet', Icon: TabletIcon },
} as const;

function UserActivityCell({
    name,
    activity,
}: {
    name: string;
    activity?: UserActivityItem[] | null;
}) {
    const [open, setOpen] = useState(false);

    if (activity == null) {
        return <span className="text-sm text-muted-foreground">—</span>;
    }

    if (activity.length === 0) {
        return <span className="text-sm text-muted-foreground">No activity</span>;
    }

    const preview = activity.slice(0, 2);

    return (
        <div className="min-w-0">
            <ul className="space-y-1">
                {preview.map((item, index) => (
                    <li key={`${item.occurred_on}-${index}`} className="min-w-0">
                        <p className="truncate text-sm text-foreground">{item.label}</p>
                        {item.impersonator ? (
                            <p className="truncate text-xs font-medium text-amber-700 dark:text-amber-300">Impersonated by {item.impersonator}</p>
                        ) : null}
                        <p className="truncate text-xs text-muted-foreground">{item.occurred_on}</p>
                    </li>
                ))}
            </ul>
            {activity.length > preview.length && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="mt-1 h-6 px-1.5 text-xs text-muted-foreground"
                    onClick={() => setOpen(true)}
                >
                    {activity.length - preview.length} earlier
                </Button>
            )}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[85dvh] overflow-y-auto sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Activity for {name}</DialogTitle>
                        <DialogDescription>Newest first.</DialogDescription>
                    </DialogHeader>
                    <ol className="flex flex-col gap-3">
                        {activity.map((item, index) => (
                            <li key={`${item.occurred_on}-${index}`} className="border-b border-border pb-3 last:border-b-0">
                                <p className="text-sm font-medium text-foreground">{item.label}</p>
                                {item.impersonator ? (
                                    <p className="text-xs font-medium text-amber-700 dark:text-amber-300">Impersonated by {item.impersonator}</p>
                                ) : null}
                                <p className="text-xs text-muted-foreground">{item.occurred_on}</p>
                            </li>
                        ))}
                    </ol>
                </DialogContent>
            </Dialog>
        </div>
    );
}

function LoginDeviceBadge({ device }: { device?: UserRow['last_login_device'] }) {
    if (!device) {
        return <span className="text-sm text-muted-foreground">—</span>;
    }

    const { label, Icon } = loginDevices[device];

    return (
        <Badge variant="outline" className="gap-1.5">
            <Icon className="size-3.5" />
            {label}
        </Badge>
    );
}

const userTableColumns =
    'grid-cols-[minmax(9rem,1.3fr)_minmax(9rem,1.25fr)_minmax(8rem,1fr)_minmax(8rem,0.95fr)_minmax(6.5rem,0.75fr)_minmax(6.5rem,0.8fr)_minmax(6rem,0.7fr)_minmax(10rem,1.15fr)_minmax(8rem,0.85fr)] sm:grid-cols-[minmax(11rem,1.3fr)_minmax(11rem,1.25fr)_minmax(10rem,1fr)_minmax(10rem,0.95fr)_minmax(7.5rem,0.75fr)_minmax(7.5rem,0.8fr)_minmax(7rem,0.7fr)_minmax(12rem,1.15fr)_minmax(9rem,0.85fr)] md:grid-cols-[minmax(13rem,1.3fr)_minmax(13rem,1.25fr)_minmax(11rem,1fr)_minmax(11rem,0.95fr)_minmax(8.5rem,0.75fr)_minmax(8.5rem,0.8fr)_minmax(7.5rem,0.7fr)_minmax(14rem,1.15fr)_minmax(10rem,0.85fr)] lg:grid-cols-[minmax(15rem,1.3fr)_minmax(15rem,1.25fr)_minmax(12rem,1fr)_minmax(13rem,0.95fr)_minmax(9rem,0.75fr)_minmax(9.5rem,0.8fr)_minmax(8rem,0.7fr)_minmax(16rem,1.15fr)_minmax(11rem,0.85fr)]';
const userColumnCell =
    'sticky left-0 z-10 flex min-w-0 items-center gap-3 self-stretch bg-card pl-4 shadow-[1rem_0_0_0_var(--card)] group-hover:bg-[color-mix(in_oklch,var(--muted)_40%,var(--card))] group-hover:shadow-[1rem_0_0_0_color-mix(in_oklch,var(--muted)_40%,var(--card))]';
const userColumnHead =
    'absolute inset-y-0 left-0 z-10 flex items-center bg-muted pl-4 shadow-[1rem_0_0_0_var(--muted)]';

function ClientBranch({ index, count }: { index: number; count: number }) {
    const last = index === count - 1;

    return (
        <span aria-hidden="true" className="relative w-6 shrink-0 self-stretch">
            <span
                className="absolute left-2 w-px bg-emerald-600/70 dark:bg-emerald-400/70"
                style={{
                    top: '-1rem',
                    bottom: last ? '50%' : 'calc(-1rem - 1px)',
                }}
            />
            <span className="absolute left-2 top-1/2 h-px w-3 bg-emerald-600/70 dark:bg-emerald-400/70" />
        </span>
    );
}

export default function Index({
    filters,
    canArchiveUsers,
    users,
    clientGroups = [],
    blockLogs,
    registrationRequests = [],
    registrationLevels = [],
    statistics,
}: IndexProps) {
    const { auth } = usePage<PageProps>().props;
    const canCreateUsers = Boolean(auth.can?.createUsers);
    const canUpdateUsers = Boolean(auth.can?.updateUsers);
    const canManageAccess = Boolean(auth.can?.manageAccess);
    const canImpersonate = Boolean(auth.can?.impersonateUsers);
    const isSuperAdminUser = Boolean(canArchiveUsers);
    const [search, setSearch] = useState(filters.search ?? '');
    const [openGroups, setOpenGroups] = useState<string[]>([]);
    const [archiveTarget, setArchiveTarget] = useState<UserRow | null>(null);
    const [impersonationTarget, setImpersonationTarget] =
        useState<UserRow | null>(null);

    const tableFrameRef = useRef<HTMLDivElement>(null);
    const tableBodyRef = useRef<HTMLDivElement>(null);
    const tableHeaderRef = useRef<HTMLDivElement>(null);
    const [tableHeader, setTableHeader] = useState({
        pinned: false,
        top: 76,
        left: 0,
        width: 0,
        scrollLeft: 0,
        userWidth: 240,
        contentWidth: 0,
        viewWidth: 0,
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
            const userWidth = body.querySelector<HTMLElement>('[data-user-column]')?.getBoundingClientRect().width ?? 240;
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
                    viewWidth: body.clientWidth,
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
                    && Math.abs(current.viewWidth - next.viewWidth) < 0.5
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
    }, [users.current_page, users.data.length, clientGroups.length]);

    const pageSize = [5, 10, 25, 50].includes(Number(users.per_page))
        ? Number(users.per_page)
        : 10;
    const listQuery = {
        search,
        ...(filters.archived ? { archived: 1 } : {}),
        ...(pageSize === 10 ? {} : { per_page: pageSize }),
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        router.get(
            route('admin.users.index'),
            listQuery,
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const renderUser = (user: UserRow, branch?: { index: number; count: number }) => (
                                        <div
                                            key={user.id}
                                            className={`group grid items-center gap-4 border-b border-border py-4 pr-4 transition-colors last:border-b-0 hover:bg-muted/40 ${userTableColumns}`}
                                        >
                                            <div className={userColumnCell} data-user-column>
                                                {branch && <ClientBranch index={branch.index} count={branch.count} />}
                                                <span
                                                    className={`flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold ${avatarTone(user.id)}`}
                                                    aria-hidden="true"
                                                >
                                                    {initials(user.name)}
                                                </span>
                                                <div className="min-w-0">
                                                    <p className="truncate font-semibold text-foreground">
                                                        {user.name}
                                                    </p>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {user.job_title ?? 'No job title'}
                                                    </p>
                                                    {user.preferred_language && (
                                                        <p className="text-xs text-muted-foreground">
                                                            {user.preferred_language.name} ({user.preferred_language.abbreviation.toUpperCase()})
                                                        </p>
                                                    )}
                                                    {user.timezone_country && (
                                                        <p className="truncate text-xs text-muted-foreground">
                                                            {user.timezone_country}{user.timezone_city ? ` · ${user.timezone_city}` : ''}
                                                        </p>
                                                    )}
                                                    {user.employee?.name && (
                                                        <p className="truncate text-xs text-muted-foreground">
                                                            Employee · {user.employee.name}
                                                            {user.employee.job_title ? ` · ${user.employee.job_title}` : ''}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                            <div className="min-w-0 space-y-1 text-sm text-muted-foreground">
                                                <p className="flex items-center gap-1.5 truncate">
                                                    <MailIcon className="size-3.5 shrink-0" />
                                                    <span className="truncate">{user.primary_email ?? user.email}</span>
                                                </p>
                                                {user.primary_phone && (
                                                    <p className="flex items-center gap-1.5">
                                                        <PhoneIcon className="size-3.5 shrink-0" />
                                                        {user.primary_phone}
                                                    </p>
                                                )}
                                                {user.microsoft_mailbox && (
                                                    <p className="truncate text-xs">Mailbox: {user.microsoft_mailbox}</p>
                                                )}
                                            </div>
                                            <div className="min-w-0 text-sm">
                                                <span className="block truncate text-foreground">{user.company_name ?? '—'}</span>
                                            </div>
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap gap-1">
<UserLevelBadge name={user.level?.name} />
{user.client_role === 'master' && <Badge>Master</Badge>}
</div>
                                            </div>
                                            <div className="flex min-w-0 flex-col items-start gap-1">
                                                <UserStatusControl user={user} />
                                                {canUpdateUsers && (
                                                    <BlockHistoryButton name={user.name} logs={user.block_history ?? []} />
                                                )}
                                            </div>
                                            <div className="min-w-0 text-sm text-muted-foreground">
                                                <span className="block truncate">{user.last_login_at ?? 'Never'}</span>
                                            </div>
                                            <div className="min-w-0">
                                                <LoginDeviceBadge device={user.last_login_device} />
                                            </div>
                                            <div className="min-w-0">
                                                <UserActivityCell name={user.name} activity={user.activity} />
                                            </div>
                                            <div className="flex min-w-0 flex-col items-end gap-1">
                                                <div className="flex flex-nowrap justify-end gap-1.5">
                                                {user.archived && (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => router.patch(route('admin.users.restore', user.uuid), {}, { preserveScroll: true })}
                                                    >
                                                        <ArchiveRestoreIcon data-icon="inline-start" />
                                                        Restore
                                                    </Button>
                                                )}

                                                {!user.archived && canManageAccess &&
                                                    user.level && (
                                                        <ActionHint hint="Edit permissions">
                                                            <Button
                                                                variant="outline"
                                                                size="icon-sm"
                                                                className="border-indigo-200 text-indigo-600 hover:bg-indigo-50 hover:text-indigo-700 dark:border-indigo-800/60 dark:text-indigo-400 dark:hover:bg-indigo-950/40"
                                                                asChild
                                                            >
                                                                <Link
                                                                    href={`${route('admin.access-control.edit')}?level=${user.level.uuid}`}
                                                                    aria-label="Edit permissions"
                                                                >
                                                                    <SlidersHorizontalIcon className="size-4" />
                                                                </Link>
                                                            </Button>
                                                        </ActionHint>
                                                    )}

                                                {!user.archived && canImpersonate &&
                                                    user.id !== auth.user.id && (
                                                        <ActionHint hint="Sign in as this user">
                                                            <Button
                                                                variant="outline"
                                                                size="icon-sm"
                                                                className="border-sky-200 text-sky-700 hover:bg-sky-50 hover:text-sky-800 dark:border-sky-800/60 dark:text-sky-300 dark:hover:bg-sky-950/40"
                                                                aria-label={`Sign in as ${user.name}`}
                                                                onClick={() =>
                                                                    setImpersonationTarget(
                                                                        user,
                                                                    )
                                                                }
                                                            >
                                                                <LogInIcon className="size-4" />
                                                            </Button>
                                                        </ActionHint>
                                                    )}

                                                {!user.archived && canUpdateUsers && (
                                                    <ActionHint hint="Edit this user">
                                                        <Button
                                                            variant="outline"
                                                            size="icon-sm"
                                                            className="border-amber-200 text-amber-600 hover:bg-amber-50 hover:text-amber-700 dark:border-amber-800/60 dark:text-amber-400 dark:hover:bg-amber-950/40"
                                                            asChild
                                                        >
                                                            <Link
                                                                href={route(
                                                                    'admin.users.edit',
                                                                    user.uuid,
                                                                )}
                                                                aria-label="Edit this user"
                                                            >
                                                                <EditIcon className="size-4" />
                                                            </Link>
                                                        </Button>
                                                    </ActionHint>
                                                )}

                                                {user.can_archive && (
                                                    <ActionHint hint="Archive this user">
                                                        <Button
                                                            variant="outline"
                                                            size="icon-sm"
                                                            className="border-red-200 text-red-600 hover:bg-red-50 hover:text-red-700 dark:border-red-800/60 dark:text-red-400 dark:hover:bg-red-950/40"
                                                            aria-label={`Archive ${user.name}`}
                                                            onClick={() => setArchiveTarget(user)}
                                                        >
                                                            <ArchiveIcon className="size-4" />
                                                        </Button>
                                                    </ActionHint>
                                                )}

                                                {!user.archived && !canManageAccess &&
                                                    !canUpdateUsers &&
                                                    !(
                                                        canImpersonate &&
                                                        user.id !== auth.user.id
                                                    ) && (
                                                    <Badge variant="outline">
                                                        View only
                                                    </Badge>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
    );

    const toggleGroup = (uuid: string) =>
        setOpenGroups((current) =>
            current.includes(uuid) ? current.filter((id) => id !== uuid) : [...current, uuid],
        );

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <nav
                            aria-label="Breadcrumb"
                            className="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                        >
                            <span>Administration</span>
                            <span>/</span>
                            <span className="text-foreground">Users</span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            User management
                        </h2>
                    </div>
                    {canCreateUsers && (
                        <Button asChild variant="create">
                            <Link href={route('admin.users.create')}>
                                <UserPlusIcon className="size-4" />
                                Add new
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Users" />

            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    {(() => {
                        const stats = { ...emptyStats, ...statistics };
                        const accounts = [
                            { label: 'Active', value: stats.active },
                            { label: 'Blocked', value: stats.blocked },
                            { label: 'Deactivated', value: stats.deactivated },
                            ...(stats.other_status > 0 ? [{ label: 'Other', value: stats.other_status }] : []),
                            { label: 'Archived', value: stats.archived },
                        ];
                        const signIns = [
                            { label: 'Never', value: stats.never_signed_in },
                            { label: 'Website', value: stats.website },
                            { label: 'Mobile', value: stats.mobile },
                            { label: 'Tablet', value: stats.tablet },
                            { label: 'No device', value: stats.no_device },
                        ];

                        return (
                            <section className="overflow-x-auto overscroll-x-contain rounded-xl bg-card ring-1 ring-foreground/10">
                                <div className="grid min-w-[36rem] grid-cols-3 divide-x sm:min-w-[48rem] md:min-w-[60rem] lg:min-w-0">
                                    <StatGroup
                                        title="Accounts"
                                        hint={`${stats.total} ${stats.total === 1 ? 'person' : 'people'}`}
                                        items={accounts}
                                    />
                                    <StatGroup
                                        title="Last sign-in"
                                        hint={`${stats.current} current`}
                                        items={signIns}
                                    />
                                    <StatGroup
                                        title="Directory"
                                        hint="Outside the account totals"
                                        items={[
                                            { label: 'Client companies', value: stats.client_companies },
                                            { label: 'Pending sign-ups', value: stats.pending_signups },
                                        ]}
                                    />
                                </div>
                            </section>
                        );
                    })()}

                    <Card className="shadow-sm">
                        <CardHeader className="gap-4 md:grid-cols-[1fr_auto] md:items-center">
                            <div>
                                <CardTitle>Users</CardTitle>
                                <CardDescription>
                                    Search, review, and update team member
                                    access.
                                </CardDescription>
                            </div>
                            <form
                                onSubmit={submit}
                                className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row"
                            >
                                <ListSearchInput
                                    value={search}
                                    onChange={setSearch}
                                    onClear={() =>
                                        router.get(
                                            route('admin.users.index'),
                                            {
                                                ...(filters.archived ? { archived: 1 } : {}),
                                                ...(pageSize === 10 ? {} : { per_page: pageSize }),
                                            },
                                            { preserveState: true, replace: true },
                                        )
                                    }
                                    placeholder="Search users"
                                />
                                <Button type="submit" variant="outline" className={listSearchButtonClassName}>
                                    <SearchIcon data-icon="inline-start" />
                                    Search
                                </Button>
                                {isSuperAdminUser && (
                                    <Button
                                        type="button"
                                        variant={filters.archived ? 'default' : 'outline'}
                                        size="sm"
                                        className="self-center"
                                        onClick={() =>
                                            router.get(route('admin.users.index'), {
                                                search,
                                                ...(filters.archived ? {} : { archived: 1 }),
                                                ...(pageSize === 10 ? {} : { per_page: pageSize }),
                                            })
                                        }
                                    >
                                        <ArchiveIcon data-icon="inline-start" />
                                        {filters.archived ? 'Show active users' : 'Archived users'}
                                    </Button>
                                )}
                            </form>
                        </CardHeader>

                        <CardContent>
                            <div ref={tableFrameRef} className="rounded-lg border border-border bg-card">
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
                                                        className={`grid min-w-[72rem] items-center gap-4 py-3 pr-4 text-xs font-semibold uppercase tracking-wide text-muted-foreground sm:min-w-[96rem] md:min-w-[108rem] lg:min-w-[119rem] ${userTableColumns}`}
                                                        style={{
                                                            marginLeft: -tableHeader.scrollLeft,
                                                            width: tableHeader.contentWidth || undefined,
                                                        }}
                                                    >
                                                        <div className="invisible pl-4">User</div>
                                                        <div>Contact</div>
                                                        <div>Company</div>
                                                        <div>Level</div>
                                                        <div>Status</div>
                                                        <div>Last login</div>
                                                        <div>Login type</div>
                                                        <div>Activity</div>
                                                        <div className="text-right">Actions</div>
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
                                <div className="w-full min-w-[72rem] sm:min-w-[96rem] md:min-w-[108rem] lg:min-w-[119rem]">

                                {clientGroups.map((group) => {
                                    const open = openGroups.includes(group.uuid) || search.trim() !== '';
                                    const master = group.members.find((member) => member.client_role === 'master');

                                    return (
                                        <div key={group.uuid} className="min-w-full border-b border-border">
                                            <button
                                                type="button"
                                                onClick={() => toggleGroup(group.uuid)}
                                                aria-expanded={open}
                                                className="sticky left-0 z-20 flex items-center justify-between gap-3 bg-[color-mix(in_oklch,var(--muted)_30%,var(--card))] px-4 py-4 text-left transition-colors hover:bg-[color-mix(in_oklch,var(--muted)_50%,var(--card))]"
                                                style={tableHeader.viewWidth > 0 ? { width: tableHeader.viewWidth } : undefined}
                                            >
                                                <span className="flex min-w-0 items-center gap-3">
                                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                                                        <BuildingIcon className="size-5" />
                                                    </span>
                                                    <span className="min-w-0">
                                                        <span className="block truncate font-semibold text-foreground">{group.name}</span>
                                                        <span className="block truncate text-xs text-muted-foreground">
                                                            Client company · {group.members.length} user{group.members.length === 1 ? '' : 's'}
                                                            {master ? ` · Master: ${master.name}` : ''}
                                                        </span>
                                                    </span>
                                                </span>
                                                <ChevronDownIcon className={`size-4 shrink-0 text-muted-foreground transition-transform ${open ? 'rotate-180' : ''}`} />
                                            </button>
                                            {open && (
                                                <div className="border-t border-border bg-muted/10">
                                                    {group.members.map((member, index) =>
                                                        renderUser(member, { index, count: group.members.length }),
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}

                                {users.data.length > 0 ? (
                                    users.data.map((user) => renderUser(user))
                                ) : clientGroups.length === 0 ? (
                                    <div className="px-4 py-12 text-center">
                                        <UsersIcon className="mx-auto size-10 text-muted-foreground" />
                                        <p className="mt-3 font-medium">
                                            No users found
                                        </p>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            Try another search or create the
                                            first user.
                                        </p>
                                    </div>
                                ) : null}
                                </div>
                                </div>
                            </div>

                            <PaginationNav
                                paginator={users}
                                itemLabel="users"
                                pageSize={{
                                    value: users.per_page ?? pageSize,
                                    options: [5, 10, 25, 50],
                                    onChange: (value) => {
                                        router.get(
                                            route('admin.users.index'),
                                            {
                                                ...listQuery,
                                                per_page: value === 10 ? undefined : value,
                                            },
                                            {
                                                preserveState: true,
                                                preserveScroll: true,
                                                replace: true,
                                            },
                                        );
                                    },
                                }}
                            />
                        </CardContent>
                    </Card>

                    {canUpdateUsers && blockLogs && (
                        <BlockLogTable
                            logs={blockLogs}
                            requests={registrationRequests}
                            levels={registrationLevels}
                        />
                    )}
                </div>
            </div>

            <AlertDialog
                open={archiveTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setArchiveTarget(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Archive {archiveTarget?.name}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            This user can no longer sign in and disappears from the lists. Their
                            emails and phone numbers are archived with them, and any employee record is set to inactive.
                            Nothing is permanently deleted.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            type="button"
                            className="bg-red-600 text-white hover:bg-red-700"
                            onClick={() => {
                                if (archiveTarget) {
                                    router.delete(route('admin.users.destroy', archiveTarget.uuid), {
                                        preserveScroll: true,
                                    });
                                }
                            }}
                        >
                            Archive user
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            <AlertDialog
                open={impersonationTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setImpersonationTarget(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Sign in as {impersonationTarget?.name}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            You will use the site as {impersonationTarget?.name}
                            {impersonationTarget?.email
                                ? ` (${impersonationTarget.email})`
                                : ''}
                            . A bar at the top lets you return to your master
                            account at any time.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">
                            Cancel
                        </AlertDialogCancel>
                        <AlertDialogAction
                            type="button"
                            onClick={() => {
                                if (!impersonationTarget) {
                                    return;
                                }

                                router.post(
                                    route(
                                        'admin.users.impersonate',
                                        impersonationTarget.uuid,
                                    ),
                                );
                            }}
                        >
                            Sign in as this user
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
