import ActionHint from '@/Components/ActionHint';
import DirectoryFieldLabel from '@/Components/DirectoryFieldLabel';
import ListSearchInput, {
    listSearchButtonClassName,
} from '@/Components/ListSearchInput';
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
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { cn } from '@/lib/utils';
import type { Paginator } from '@/Components/PaginationNav';
import { Head, Link, router } from '@inertiajs/react';
import {
    CheckIcon,
    ChevronDownIcon,
    ClockIcon,
    EditIcon,
    KeyRoundIcon,
    LockIcon,
    MailIcon,
    PlugIcon,
    PlusIcon,
    SearchIcon,
    ShieldIcon,
    Trash2Icon,
    UnplugIcon,
    UserRoundIcon,
    XIcon,
} from 'lucide-react';
import { FormEvent, Fragment, useEffect, useState } from 'react';

type GraphField = {
    value?: string | number | null;
    status?: string;
};

type PermissionRow = {
    scope: string;
    granted: boolean;
};

type AccountRow = {
    uuid: string;
    username: string;
    mailbox?: string | null;
    tenant_id?: string | null;
    client_id?: string | null;
    secret_saved: boolean;
    last_tested_at?: string | null;
    last_test_ok?: boolean | null;
    last_test_message?: string | null;
    display_name?: string | null;
    job_title?: string | null;
    account_enabled?: boolean | null;
    account_status?: string;
    secret_expires_at?: string | null;
    secret_expiry_status?: string;
    secret_days_remaining?: number | null;
    permissions?: PermissionRow[];
    permission_granted?: number;
    permission_required?: number;
    unread_count?: GraphField;
    mailbox_quota?: GraphField;
    mailbox_used?: GraphField;
    mfa_status?: GraphField;
    last_sign_in_at?: GraphField;
};

type AccountsPaginator = Paginator & {
    data: AccountRow[];
};

type IndexProps = {
    filters: {
        search?: string;
        highlight?: string | null;
    };
    accounts: AccountsPaginator;
};

const formatWhen = (value?: string | null) => {
    if (!value) {
        return 'Not available';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
};

const formatBytes = (value?: string | number | null) => {
    if (typeof value !== 'number' || Number.isNaN(value)) {
        return 'Not available';
    }

    if (value < 1024) {
        return `${value} B`;
    }

    if (value < 1024 * 1024) {
        return `${(value / 1024).toFixed(1)} KB`;
    }

    return `${(value / (1024 * 1024)).toFixed(1)} MB`;
};

const fieldText = (field?: GraphField, fallback = 'Not available') => {
    if (field?.status === 'permission_required') {
        return 'Permission required';
    }

    if (field?.value === null || field?.value === undefined || field?.value === '') {
        return fallback;
    }

    return String(field.value);
};

const statusBadgeClass = (status?: string) => {
    if (status === 'active') {
        return 'border-green-200 bg-green-100 text-green-800 dark:border-green-800 dark:bg-green-950 dark:text-green-200';
    }

    if (status === 'disabled') {
        return 'border-red-200 bg-red-100 text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200';
    }

    return 'border-border bg-muted text-muted-foreground';
};

const secretBadgeClass = (account: AccountRow) => {
    if (!account.secret_saved || account.secret_expiry_status === 'expired') {
        return 'border-red-200 bg-red-100 text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200';
    }

    if (account.secret_expiry_status === 'expiring') {
        return 'border-amber-200 bg-amber-100 text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200';
    }

    return 'border-emerald-200 bg-emerald-100 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200';
};

const permissionBadgeClass = (account: AccountRow) => {
    const granted = account.permission_granted ?? 0;
    const required = account.permission_required ?? 3;

    if (!account.last_tested_at) {
        return 'border-border bg-muted text-muted-foreground';
    }

    if (granted >= required) {
        return 'border-green-200 bg-green-100 text-green-800 dark:border-green-800 dark:bg-green-950 dark:text-green-200';
    }

    return 'border-amber-200 bg-amber-100 text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200';
};

export default function Index({ filters, accounts }: IndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [pendingDelete, setPendingDelete] = useState<AccountRow | null>(null);
    const [testingUuid, setTestingUuid] = useState<string | null>(null);
    const [expanded, setExpanded] = useState<Record<string, boolean>>({});
    const [accountOverrides, setAccountOverrides] = useState<
        Record<string, AccountRow>
    >({});
    const [testMessages, setTestMessages] = useState<
        Record<string, { ok: boolean; message: string }>
    >({});
    const highlightedUuid = filters.highlight ?? null;
    const csrfToken = () =>
        decodeURIComponent(
            document.cookie
                .split('; ')
                .find((row) => row.startsWith('XSRF-TOKEN='))
                ?.slice('XSRF-TOKEN='.length) ?? '',
        );

    const testAccount = async (account: AccountRow) => {
        setTestingUuid(account.uuid);

        try {
            const response = await fetch(
                route('admin.microsoft-accounts.test', account.uuid),
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-XSRF-TOKEN': csrfToken(),
                    },
                },
            );
            const result = (await response.json()) as {
                ok?: boolean;
                message?: string;
                account?: AccountRow;
            };

            const succeeded = response.ok && result.ok !== false;

            if (result.account) {
                setAccountOverrides((current) => ({
                    ...current,
                    [account.uuid]: result.account as AccountRow,
                }));
            }

            setTestMessages((current) => ({
                ...current,
                [account.uuid]: {
                    ok: succeeded,
                    message:
                        result.message ||
                        (succeeded
                            ? 'Microsoft 365 connection succeeded.'
                            : 'Microsoft 365 connection failed.'),
                },
            }));
        } catch {
            setTestMessages((current) => ({
                ...current,
                [account.uuid]: {
                    ok: false,
                    message: 'Microsoft 365 could not be reached.',
                },
            }));
        } finally {
            setTestingUuid(null);
        }
    };

    useEffect(() => {
        if (!highlightedUuid) {
            return;
        }

        document
            .getElementById(`microsoft-account-row-${highlightedUuid}`)
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, [highlightedUuid]);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        router.get(
            route('admin.microsoft-accounts.index'),
            { search },
            { preserveState: true, replace: true },
        );
    };

    const destroyAccount = (uuid: string) => {
        router.delete(route('admin.microsoft-accounts.destroy', uuid), {
            preserveScroll: true,
            onFinish: () => setPendingDelete(null),
        });
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <nav className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <span>Administration</span>
                            <span>/</span>
                            <span className="text-foreground">
                                Microsoft 365 accounts
                            </span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Microsoft 365 accounts
                        </h2>
                    </div>

                    <Button asChild variant="create">
                        <Link href={route('admin.microsoft-accounts.create')}>
                            <PlusIcon className="size-4" />
                            Add account
                        </Link>
                    </Button>
                </div>
            }
        >
            <Head title="Microsoft 365 accounts" />

            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <div className="grid gap-4 md:ml-auto md:w-full md:max-w-sm">
                        <Card className="border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <PlugIcon className="size-4 text-emerald-600 dark:text-emerald-300" />
                                    Total accounts
                                </CardTitle>
                                <CardDescription>
                                    Saved Microsoft 365 user names and
                                    application settings.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <p className="text-3xl font-semibold">
                                    {accounts.total}
                                </p>
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="border-sky-200 shadow-sm dark:border-sky-900">
                        <CardHeader className="gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,auto)] lg:items-start">
                            <div>
                                <CardTitle className="flex items-center gap-2">
                                    <PlugIcon className="size-4 text-sky-600 dark:text-sky-300" />
                                    Account directory
                                </CardTitle>
                                <CardDescription>
                                    Add, update, or delete the Microsoft 365
                                    accounts used when setting up a user. Test a
                                    row to refresh Entra ID details.
                                </CardDescription>
                            </div>
                            <form
                                onSubmit={submit}
                                className="flex w-full min-w-0 max-w-full flex-col gap-2 sm:flex-row sm:flex-wrap"
                            >
                                <ListSearchInput
                                    value={search}
                                    onChange={setSearch}
                                    onClear={() =>
                                        router.get(
                                            route(
                                                'admin.microsoft-accounts.index',
                                            ),
                                            {},
                                            {
                                                preserveState: true,
                                                replace: true,
                                            },
                                        )
                                    }
                                    placeholder="Search accounts"
                                />
                                <Button
                                    type="submit"
                                    className={`${listSearchButtonClassName} bg-emerald-600 text-white hover:bg-emerald-700`}
                                >
                                    <SearchIcon data-icon="inline-start" />
                                    Search
                                </Button>
                            </form>
                        </CardHeader>

                        <CardContent>
                            <div className="overflow-x-auto rounded-lg border border-border">
                                <div className="hidden grid-cols-[auto_1.4fr_1.2fr_0.9fr_1.1fr_0.9fr_auto] gap-3 border-b border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200 lg:grid">
                                    <div className="w-8" />
                                    <div>User name</div>
                                    <div>Mailbox</div>
                                    <div>Account status</div>
                                    <div>Secret expiry</div>
                                    <div>Permissions</div>
                                    <div className="text-right">Actions</div>
                                </div>

                                {accounts.data.length > 0 ? (
                                    accounts.data.map((listed) => {
                                        const account = {
                                            ...listed,
                                            ...accountOverrides[listed.uuid],
                                        };
                                        const open = Boolean(
                                            expanded[account.uuid],
                                        );
                                        const granted =
                                            account.permission_granted ?? 0;
                                        const required =
                                            account.permission_required ?? 3;
                                        const testMessage =
                                            testMessages[account.uuid];

                                        return (
                                            <Fragment key={account.uuid}>
                                                <div
                                                    id={`microsoft-account-row-${account.uuid}`}
                                                    className={cn(
                                                        'grid gap-3 border-b border-border px-4 py-4 lg:grid-cols-[auto_1.4fr_1.2fr_0.9fr_1.1fr_0.9fr_auto] lg:items-center lg:gap-3',
                                                        highlightedUuid ===
                                                            account.uuid &&
                                                            'bg-emerald-50 dark:bg-emerald-950/30',
                                                    )}
                                                >
                                                    <div>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon-sm"
                                                            aria-expanded={open}
                                                            aria-label={
                                                                open
                                                                    ? 'Hide account details'
                                                                    : 'Show account details'
                                                            }
                                                            onClick={() =>
                                                                setExpanded(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [account.uuid]:
                                                                            !open,
                                                                    }),
                                                                )
                                                            }
                                                        >
                                                            <ChevronDownIcon
                                                                className={cn(
                                                                    'size-4 transition-transform',
                                                                    open &&
                                                                        'rotate-180',
                                                                )}
                                                            />
                                                        </Button>
                                                    </div>
                                                    <div className="min-w-0">
                                                        <DirectoryFieldLabel hideFrom="lg">
                                                            User name
                                                        </DirectoryFieldLabel>
                                                        <p className="flex items-center gap-1.5 font-medium text-foreground wrap-break-word">
                                                            <UserRoundIcon
                                                                className="size-4 shrink-0 text-emerald-600 dark:text-emerald-300"
                                                                aria-hidden="true"
                                                            />
                                                            {account.username}
                                                            <ShieldIcon
                                                                className="size-3.5 shrink-0 text-muted-foreground"
                                                                aria-hidden="true"
                                                            />
                                                        </p>
                                                        {account.display_name ||
                                                        account.job_title ? (
                                                            <p className="mt-1 text-xs text-muted-foreground">
                                                                {[
                                                                    account.display_name,
                                                                    account.job_title,
                                                                ]
                                                                    .filter(
                                                                        Boolean,
                                                                    )
                                                                    .join(
                                                                        ' · ',
                                                                    )}
                                                            </p>
                                                        ) : null}
                                                    </div>
                                                    <div className="min-w-0 text-sm text-muted-foreground">
                                                        <DirectoryFieldLabel hideFrom="lg">
                                                            Mailbox
                                                        </DirectoryFieldLabel>
                                                        <p className="flex items-center gap-1.5 wrap-break-word">
                                                            <MailIcon
                                                                className="size-4 shrink-0 text-sky-600 dark:text-sky-300"
                                                                aria-hidden="true"
                                                            />
                                                            {account.mailbox ||
                                                                account.username}
                                                        </p>
                                                    </div>
                                                    <div>
                                                        <DirectoryFieldLabel hideFrom="lg">
                                                            Account status
                                                        </DirectoryFieldLabel>
                                                        <Badge
                                                            variant="outline"
                                                            className={statusBadgeClass(
                                                                account.account_status,
                                                            )}
                                                        >
                                                            <ShieldIcon className="size-3" />
                                                            {account.account_status ===
                                                            'active'
                                                                ? 'Active'
                                                                : account.account_status ===
                                                                    'disabled'
                                                                  ? 'Disabled'
                                                                  : 'Unknown'}
                                                        </Badge>
                                                    </div>
                                                    <div>
                                                        <DirectoryFieldLabel hideFrom="lg">
                                                            Secret expiry
                                                        </DirectoryFieldLabel>
                                                        <Badge
                                                            variant="outline"
                                                            className={secretBadgeClass(
                                                                account,
                                                            )}
                                                        >
                                                            <KeyRoundIcon className="size-3" />
                                                            {account.secret_saved
                                                                ? 'Saved'
                                                                : 'Missing'}
                                                        </Badge>
                                                        <p className="mt-1 flex items-center gap-1 text-xs text-muted-foreground">
                                                            <ClockIcon className="size-3" />
                                                            {account.secret_expires_at
                                                                ? formatWhen(
                                                                      account.secret_expires_at,
                                                                  )
                                                                : account.secret_expiry_status ===
                                                                    'permission_required'
                                                                  ? 'Permission required'
                                                                  : 'Expiry unknown'}
                                                        </p>
                                                    </div>
                                                    <div>
                                                        <DirectoryFieldLabel hideFrom="lg">
                                                            Permissions
                                                        </DirectoryFieldLabel>
                                                        <Badge
                                                            variant="outline"
                                                            className={permissionBadgeClass(
                                                                account,
                                                            )}
                                                        >
                                                            {granted >=
                                                                required &&
                                                            account.last_tested_at ? (
                                                                <CheckIcon className="size-3" />
                                                            ) : (
                                                                <LockIcon className="size-3" />
                                                            )}
                                                            {!account.last_tested_at
                                                                ? 'Not tested'
                                                                : granted >=
                                                                    required
                                                                  ? `${granted}/${required} Scopes`
                                                                  : 'Missing'}
                                                        </Badge>
                                                    </div>
                                                    <div className="flex min-w-0 flex-col gap-1 lg:items-end">
                                                        <DirectoryFieldLabel hideFrom="lg">
                                                            Actions
                                                        </DirectoryFieldLabel>
                                                        <div className="flex flex-wrap justify-end gap-1.5">
                                                            <ActionHint hint="Test this Microsoft 365 connection">
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="icon-sm"
                                                                    className={
                                                                        testMessage?.ok
                                                                            ? 'border-green-300 bg-green-50 text-green-700 hover:bg-green-100 hover:text-green-800 dark:border-green-700 dark:bg-green-950/40 dark:text-green-300 dark:hover:bg-green-950'
                                                                            : 'border-violet-200 text-violet-700 hover:bg-violet-50 hover:text-violet-800 dark:border-violet-800/60 dark:text-violet-300 dark:hover:bg-violet-950/40'
                                                                    }
                                                                    disabled={
                                                                        testingUuid ===
                                                                        account.uuid
                                                                    }
                                                                    onClick={() => {
                                                                        void testAccount(
                                                                            account,
                                                                        );
                                                                    }}
                                                                    aria-label="Test this Microsoft 365 connection"
                                                                >
                                                                    <UnplugIcon className="size-4" />
                                                                </Button>
                                                            </ActionHint>
                                                            <ActionHint hint="Edit this account">
                                                                <Button
                                                                    variant="outline"
                                                                    size="icon-sm"
                                                                    className="border-amber-200 text-amber-600 hover:bg-amber-50 hover:text-amber-700 dark:border-amber-800/60 dark:text-amber-400 dark:hover:bg-amber-950/40"
                                                                    asChild
                                                                >
                                                                    <Link
                                                                        href={route(
                                                                            'admin.microsoft-accounts.edit',
                                                                            account.uuid,
                                                                        )}
                                                                        aria-label="Edit this account"
                                                                    >
                                                                        <EditIcon className="size-4" />
                                                                    </Link>
                                                                </Button>
                                                            </ActionHint>
                                                            <ActionHint hint="Delete this account">
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="icon-sm"
                                                                    className="border-destructive/30 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                                    onClick={() =>
                                                                        setPendingDelete(
                                                                            account,
                                                                        )
                                                                    }
                                                                    aria-label="Delete this account"
                                                                >
                                                                    <Trash2Icon className="size-4" />
                                                                </Button>
                                                            </ActionHint>
                                                        </div>
                                                    </div>
                                                    {testMessage ? (
                                                        <p
                                                            className={
                                                                testMessage.ok
                                                                    ? 'rounded-md border border-green-200 bg-green-50 px-3 py-2 text-sm font-medium text-green-700 lg:col-span-7 dark:border-green-800 dark:bg-green-950/40 dark:text-green-300'
                                                                    : 'text-sm text-destructive lg:col-span-7'
                                                            }
                                                        >
                                                            {testMessage.message}
                                                        </p>
                                                    ) : null}
                                                </div>
                                                {open ? (
                                                    <div className="border-b border-border bg-muted/30 px-4 py-4">
                                                        <div className="grid gap-4 lg:grid-cols-3">
                                                            <section className="rounded-lg border border-border bg-background p-4">
                                                                <h3 className="mb-3 text-sm font-semibold text-foreground">
                                                                    Connection
                                                                    and token
                                                                    health
                                                                </h3>
                                                                <dl className="space-y-2 text-sm">
                                                                    <div>
                                                                        <dt className="text-xs uppercase tracking-wide text-muted-foreground">
                                                                            Last
                                                                            tested
                                                                        </dt>
                                                                        <dd>
                                                                            {formatWhen(
                                                                                account.last_tested_at,
                                                                            )}
                                                                        </dd>
                                                                    </div>
                                                                    <div>
                                                                        <dt className="text-xs uppercase tracking-wide text-muted-foreground">
                                                                            Connection
                                                                            status
                                                                        </dt>
                                                                        <dd
                                                                            className={
                                                                                account.last_test_ok
                                                                                    ? 'font-medium text-green-700 dark:text-green-300'
                                                                                    : 'text-foreground'
                                                                            }
                                                                        >
                                                                            {testMessage?.message ||
                                                                                account.last_test_message ||
                                                                                'Not tested yet'}
                                                                        </dd>
                                                                    </div>
                                                                    <div>
                                                                        <dt className="text-xs uppercase tracking-wide text-muted-foreground">
                                                                            Secret
                                                                            days
                                                                            remaining
                                                                        </dt>
                                                                        <dd>
                                                                            {account.secret_days_remaining ??
                                                                                (account.secret_expiry_status ===
                                                                                'permission_required'
                                                                                    ? 'Permission required'
                                                                                    : 'Not available')}
                                                                        </dd>
                                                                    </div>
                                                                </dl>
                                                            </section>
                                                            <section className="rounded-lg border border-border bg-background p-4">
                                                                <h3 className="mb-3 text-sm font-semibold text-foreground">
                                                                    Granted
                                                                    Graph
                                                                    permissions
                                                                </h3>
                                                                <div className="flex flex-col gap-2">
                                                                    {(
                                                                        account.permissions ??
                                                                        []
                                                                    ).length >
                                                                    0 ? (
                                                                        (
                                                                            account.permissions ??
                                                                            []
                                                                        ).map(
                                                                            (
                                                                                permission,
                                                                            ) => (
                                                                                <div
                                                                                    key={
                                                                                        permission.scope
                                                                                    }
                                                                                    className="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2 text-sm"
                                                                                >
                                                                                    <span>
                                                                                        {
                                                                                            permission.scope
                                                                                        }
                                                                                    </span>
                                                                                    {permission.granted ? (
                                                                                        <CheckIcon className="size-4 text-green-600" />
                                                                                    ) : (
                                                                                        <XIcon className="size-4 text-amber-600" />
                                                                                    )}
                                                                                </div>
                                                                            ),
                                                                        )
                                                                    ) : (
                                                                        <p className="text-sm text-muted-foreground">
                                                                            Test
                                                                            this
                                                                            account
                                                                            to
                                                                            load
                                                                            granted
                                                                            scopes.
                                                                        </p>
                                                                    )}
                                                                </div>
                                                            </section>
                                                            <section className="rounded-lg border border-border bg-background p-4">
                                                                <h3 className="mb-3 text-sm font-semibold text-foreground">
                                                                    Mailbox and
                                                                    security
                                                                    details
                                                                </h3>
                                                                <dl className="space-y-2 text-sm">
                                                                    <div>
                                                                        <dt className="text-xs uppercase tracking-wide text-muted-foreground">
                                                                            Display
                                                                            name
                                                                        </dt>
                                                                        <dd>
                                                                            {account.display_name ||
                                                                                'Not available'}
                                                                        </dd>
                                                                    </div>
                                                                    <div>
                                                                        <dt className="text-xs uppercase tracking-wide text-muted-foreground">
                                                                            Job
                                                                            title
                                                                        </dt>
                                                                        <dd>
                                                                            {account.job_title ||
                                                                                'Not available'}
                                                                        </dd>
                                                                    </div>
                                                                    <div>
                                                                        <dt className="text-xs uppercase tracking-wide text-muted-foreground">
                                                                            Unread
                                                                            email
                                                                            count
                                                                        </dt>
                                                                        <dd>
                                                                            {fieldText(
                                                                                account.unread_count,
                                                                            )}
                                                                        </dd>
                                                                    </div>
                                                                    <div>
                                                                        <dt className="text-xs uppercase tracking-wide text-muted-foreground">
                                                                            Mailbox
                                                                            quota
                                                                        </dt>
                                                                        <dd>
                                                                            {account
                                                                                .mailbox_quota
                                                                                ?.status ===
                                                                            'available'
                                                                                ? fieldText(
                                                                                      account.mailbox_quota,
                                                                                  )
                                                                                : `Used ${formatBytes(account.mailbox_used?.value)}`}
                                                                        </dd>
                                                                    </div>
                                                                    <div>
                                                                        <dt className="text-xs uppercase tracking-wide text-muted-foreground">
                                                                            MFA
                                                                            status
                                                                        </dt>
                                                                        <dd>
                                                                            {fieldText(
                                                                                account.mfa_status,
                                                                            )}
                                                                        </dd>
                                                                    </div>
                                                                    <div>
                                                                        <dt className="text-xs uppercase tracking-wide text-muted-foreground">
                                                                            Last
                                                                            sign-in
                                                                        </dt>
                                                                        <dd>
                                                                            {account
                                                                                .last_sign_in_at
                                                                                ?.status ===
                                                                            'available'
                                                                                ? formatWhen(
                                                                                      String(
                                                                                          account
                                                                                              .last_sign_in_at
                                                                                              .value ??
                                                                                              '',
                                                                                      ),
                                                                                  )
                                                                                : fieldText(
                                                                                      account.last_sign_in_at,
                                                                                  )}
                                                                        </dd>
                                                                    </div>
                                                                </dl>
                                                            </section>
                                                        </div>
                                                    </div>
                                                ) : null}
                                            </Fragment>
                                        );
                                    })
                                ) : (
                                    <p className="px-4 py-8 text-center text-sm text-muted-foreground">
                                        No Microsoft 365 accounts found.
                                    </p>
                                )}
                            </div>

                            <PaginationNav
                                paginator={accounts}
                                itemLabel="accounts"
                            />
                        </CardContent>
                    </Card>
                </div>
            </div>

            <AlertDialog
                open={pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingDelete(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Delete this Microsoft 365 account?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {pendingDelete
                                ? `${pendingDelete.username} will be removed from the Microsoft 365 account list.`
                                : 'This account will be removed from the Microsoft 365 account list.'}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                if (pendingDelete) {
                                    destroyAccount(pendingDelete.uuid);
                                }
                            }}
                        >
                            Delete
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
