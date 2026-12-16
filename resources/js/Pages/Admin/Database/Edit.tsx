import InputError from '@/Components/InputError';
import { Button } from '@/Components/ui/button';
import { Marker, MarkerContent, MarkerIcon } from '@/Components/ui/marker';
import { Progress } from '@/Components/ui/progress';
import { Spinner } from '@/Components/ui/spinner';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
import { CheckIcon, CircleAlertIcon, CircleIcon, DatabaseIcon, EyeIcon, EyeOffIcon, ShieldCheckIcon } from 'lucide-react';
import { FormEvent, useEffect, useRef, useState } from 'react';

type Driver = 'mysql' | 'pgsql';
type Stage = 'connect' | 'create' | 'use';

function stageFromStatus(status?: string): Stage {
    if (!status) {
        return 'connect';
    }

    if (status.includes('not created')) {
        return 'create';
    }

    if (status.includes('already exists') || status.includes('ready')) {
        return 'use';
    }

    return 'connect';
}

type Props = {
    current: {
        driver: string;
        host: string;
        port: string;
        database: string;
        username: string;
    };
    extensions: { mysql: boolean; pgsql: boolean };
    passwords: { mysql: boolean; pgsql: boolean };
    connections: Record<Driver, { host: string; port: string; database: string; username: string }>;
    report: string[];
    status?: string;
    selected?: string;
    recovery?: boolean;
    databaseMissing?: boolean;
};

const defaults: Record<Driver, { port: string; username: string; label: string; detail: string }> = {
    mysql: { port: '3306', username: 'root', label: 'MySQL', detail: 'The database this app uses today.' },
    pgsql: { port: '5432', username: 'postgres', label: 'PostgreSQL', detail: 'A separate gateway database on port 5432.' },
};

const fieldClass =
    'mt-1 h-10 w-full rounded-md border border-border bg-background px-3 text-sm text-foreground shadow-sm focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring';

const draftKey = 'gateway-database-form';

type FormDraft = {
    driver: Driver;
    host: string;
    port: string;
    database: string;
    username: string;
    password: string;
};

function readDraft(): FormDraft | null {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const parsed = JSON.parse(window.sessionStorage.getItem(draftKey) || '') as Partial<FormDraft>;

        if (parsed.driver !== 'mysql' && parsed.driver !== 'pgsql') {
            return null;
        }

        return {
            driver: parsed.driver,
            host: String(parsed.host || ''),
            port: String(parsed.port || ''),
            database: String(parsed.database || ''),
            username: String(parsed.username || ''),
            password: String(parsed.password || ''),
        };
    } catch {
        return null;
    }
}

type LogStatus = 'pending' | 'running' | 'done' | 'error';

const plannedSteps: LogEntry[] = [
    { id: 'connect', status: 'pending', message: 'Check the server' },
    { id: 'create', status: 'pending', message: 'Create the database' },
    { id: 'schema', status: 'pending', message: 'Apply tables' },
    { id: 'views', status: 'pending', message: 'Create views' },
    { id: 'procedures', status: 'pending', message: 'Create stored procedures' },
    { id: 'functions', status: 'pending', message: 'Create functions' },
    { id: 'triggers', status: 'pending', message: 'Create triggers' },
    { id: 'copy', status: 'pending', message: 'Copy saved rows' },
    { id: 'switch', status: 'pending', message: 'Use this database' },
];

type LogEntry = {
    id: string;
    status: LogStatus;
    message: string;
    total?: number;
};

function isWorkItem(id: string): boolean {
    return id.startsWith('migration:')
        || id.startsWith('view:')
        || id.startsWith('copy:')
        || id === 'procedures'
        || id === 'functions'
        || id === 'triggers';
}

function csrfToken(): string {
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length) ?? '',
    );
}

function applyLog(current: LogEntry[], event: LogEntry): LogEntry[] {
    if (event.id === 'finished' || event.id === 'plan') {
        return current;
    }

    const next = event.status === 'error'
        ? current.map((line) => (line.status === 'running' ? { ...line, status: 'error' as const } : line))
        : current;
    const index = next.findIndex((line) => line.id === event.id);

    if (index === -1) {
        return [...next, event];
    }

    const copy = next.slice();
    copy[index] = event;

    return copy;
}

function StepIcon({ status }: { status: LogStatus }) {
    if (status === 'running') {
        return <Spinner />;
    }

    if (status === 'error') {
        return <CircleAlertIcon />;
    }

    if (status === 'pending') {
        return <CircleIcon />;
    }

    return <CheckIcon />;
}

export default function Edit({ current, extensions, passwords, connections, report, status, selected, recovery = false, databaseMissing = false }: Props) {
    const browserDraft = readDraft();
    const starting: Driver = browserDraft?.driver
        ?? (selected === 'pgsql' || selected === 'mysql' ? selected : (current.driver === 'pgsql' ? 'pgsql' : 'mysql'));
    const saved = connections[starting];
    const form = useForm({
        driver: starting,
        host: browserDraft?.host || saved?.host || (current.driver === starting ? current.host : '127.0.0.1'),
        port: browserDraft?.port || saved?.port || (current.driver === starting ? current.port : defaults[starting].port),
        database: browserDraft?.database || saved?.database || (current.driver === starting ? current.database : 'gateway'),
        username: browserDraft?.username || saved?.username || (current.driver === starting ? current.username : defaults[starting].username),
        password: browserDraft?.password || '',
        copy: false,
        replace: false,
        confirmation: '',
        clean: false,
        backup_confirmed: false,
        overwrite_protected: false,
    });
    const [stage, setStage] = useState<Stage>(stageFromStatus(status));
    const [showPassword, setShowPassword] = useState(false);
    const [log, setLog] = useState<LogEntry[]>(plannedSteps);
    const [total, setTotal] = useState(0);
    const [running, setRunning] = useState(false);
    const logRef = useRef<HTMLDivElement>(null);
    const progressRef = useRef<HTMLDivElement>(null);
    const busy = running || form.processing;
    const done = log.filter((entry) => entry.status === 'done' && isWorkItem(entry.id)).length;
    const percent = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0;

    useEffect(() => {
        logRef.current?.scrollTo({ top: logRef.current.scrollHeight });
    }, [log]);

    useEffect(() => {
        window.sessionStorage.setItem(draftKey, JSON.stringify({
            driver: form.data.driver,
            host: form.data.host,
            port: form.data.port,
            database: form.data.database,
            username: form.data.username,
            password: form.data.password,
        }));
    }, [form.data.driver, form.data.host, form.data.port, form.data.database, form.data.username, form.data.password]);

    const resetStage = () => setStage('connect');

    const choose = (driver: Driver) => {
        const previous = defaults[form.data.driver];
        const saved = connections[driver];
        const hasSaved = saved.host !== '' || saved.database !== '';
        resetStage();
        form.setData({
            ...form.data,
            driver,
            host: hasSaved ? saved.host : form.data.host,
            port: hasSaved ? saved.port : (form.data.port === previous.port ? defaults[driver].port : form.data.port),
            database: hasSaved ? saved.database : form.data.database,
            username: hasSaved ? saved.username : (form.data.username === previous.username ? defaults[driver].username : form.data.username),
            password: '',
        });
    };

    const submit = (url: string) => (event: FormEvent) => {
        event.preventDefault();
        form.post(url, {
            preserveScroll: true,
            onSuccess: (page) => {
                const props = page.props as Props & { flash?: { success?: string | null } };
                const message = String(props.status || props.flash?.success || '');
                setStage(stageFromStatus(message));
            },
            onError: () => setStage('connect'),
        });
    };

    const scrollToProgress = () => {
        window.requestAnimationFrame(() => {
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            progressRef.current?.scrollIntoView({
                behavior: reduceMotion ? 'auto' : 'smooth',
                block: 'start',
            });
        });
    };

    const run = (url: string) => {
        setRunning(true);
        setLog(form.data.clean
            ? [...plannedSteps, { id: 'clean', status: 'pending', message: 'Keep protected records' }]
            : plannedSteps);
        setTotal(0);
        form.clearErrors();

        void (async () => {
            let switched = false;

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Database-Stream': '1',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-XSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify(form.data),
                });

                if (response.status === 422) {
                    const body = await response.json();
                    const confirmation = body.errors?.confirmation?.[0];
                    const backup = body.errors?.backup_confirmed?.[0];
                    const database = body.errors?.database?.[0] ?? body.message;

                    if (confirmation) {
                        form.setError('confirmation', confirmation);
                    }

                    if (backup) {
                        form.setError('backup_confirmed', backup);
                    }

                    if (database && !confirmation) {
                        form.setError('database', database);
                    }

                    return;
                }

                if (!response.ok || !response.body) {
                    form.setError('database', 'The database step could not start.');

                    return;
                }

                const reader = response.body.getReader();
                const decoder = new TextDecoder();
                let buffer = '';
                let failed = false;

                while (true) {
                    const { value, done } = await reader.read();

                    if (done) {
                        break;
                    }

                    buffer += decoder.decode(value, { stream: true });
                    const lines = buffer.split('\n');
                    buffer = lines.pop() ?? '';
                    const events = lines.flatMap((line) => {
                        const trimmed = line.trim();

                        if (!trimmed.startsWith('{')) {
                            return [];
                        }

                        try {
                            return [JSON.parse(trimmed) as LogEntry];
                        } catch {
                            return [];
                        }
                    });

                    if (events.length === 0) {
                        continue;
                    }

                    if (events.some((event) => event.id === 'switch' && event.status === 'done')) {
                        switched = true;
                    }

                    if (events.some((event) => event.status === 'error')) {
                        failed = true;
                    }

                    const planned = events.find((event) => typeof event.total === 'number');

                    if (planned?.total) {
                        setTotal(planned.total);
                    }

                    setLog((currentLog) => events.reduce(applyLog, currentLog));
                }

                if (failed) {
                    form.setError('database', 'A step failed. The log shows where it stopped.');
                } else if (switched) {
                    window.sessionStorage.removeItem(draftKey);
                    window.location.assign(route('admin.database.enter'));
                } else if (url === route('admin.database.prepare')) {
                    setStage('use');
                }
            } catch {
                form.setError('database', 'The database step could not start.');
            } finally {
                setRunning(false);
            }
        })();
    };

    const engine = defaults[form.data.driver];
    const extensionReady = extensions[form.data.driver];
    const canCreate = extensionReady && stage !== 'connect';
    const canUse = extensionReady && stage === 'use';
    const confirmWord = form.data.confirmation.trim().toUpperCase();
    const destructive = form.data.clean || form.data.replace || form.data.overwrite_protected;
    const replaceConfirmed = form.data.overwrite_protected ? confirmWord === 'OVERWRITE' : confirmWord === 'REPLACE';
    const changeReady = !destructive || (replaceConfirmed && form.data.backup_confirmed);
    const connectionError = form.errors.database;
    const connectionSuccess = !connectionError && Boolean(status?.startsWith('Connection successful'));
    const schemaLabel = stage === 'create' ? 'Create database and apply migrations' : 'Apply migrations';
    const useLabel = form.data.driver === 'pgsql' ? 'Use this PostgreSQL database' : 'Use this MySQL database';
    const stepLabel = stage === 'connect'
        ? 'Test the connection. A green message means the server answered.'
        : stage === 'create'
            ? 'The database is not on the server yet. Create it and apply migrations.'
            : 'The database already exists. Apply migrations, then use this database.';

    const content = (
        <>
            <Head title="Database" />

            <div className="py-8">
                <div className="mx-auto w-full max-w-3xl space-y-6 px-4 sm:px-6">
                    <section className="rounded-2xl border border-border bg-card p-6 shadow-sm">
                        <div className="flex items-start gap-3">
                            <span className="flex size-11 items-center justify-center rounded-xl bg-emerald-600/10 text-emerald-700 dark:text-emerald-300">
                                <DatabaseIcon className="size-5" />
                            </span>
                            <div>
                                <h1 className="text-lg font-semibold text-foreground">Choose MySQL or PostgreSQL</h1>
                                <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                    The application is using <span className="font-medium text-foreground">{current.driver}</span>
                                    {current.database ? ` · ${current.database}` : ''}.
                                    A password already saved for an engine stays in place when this field is left blank.
                                </p>
                            </div>
                        </div>

                        {databaseMissing && (
                            <div className="mt-5 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                                The gateway database is not on this server. Create it here, then choose Use this database.
                            </div>
                        )}

                        {connectionSuccess && (
                            <div role="status" className="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">
                                {status}
                            </div>
                        )}
                        {connectionError && (
                            <div role="alert" className="mt-5 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
                                {connectionError}
                            </div>
                        )}
                        {status && !connectionSuccess && !connectionError && (
                            <div role="status" className="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">
                                {status}
                            </div>
                        )}

                        <div className="mt-5 grid gap-3 sm:grid-cols-2">
                            {(Object.keys(defaults) as Driver[]).map((driver) => {
                                const selected = form.data.driver === driver;

                                return (
                                    <button
                                        key={driver}
                                        type="button"
                                        onClick={() => choose(driver)}
                                        disabled={busy}
                                        className={`rounded-xl border px-4 py-3 text-left ${
                                            selected ? 'border-emerald-600 bg-emerald-50 dark:bg-emerald-950/40' : 'border-border bg-background'
                                        }`}
                                    >
                                        <span className="block text-sm font-semibold text-foreground">{defaults[driver].label}</span>
                                        <span className="mt-1 block text-xs text-muted-foreground">{defaults[driver].detail}</span>
                                        <span className={`mt-2 block text-xs ${extensions[driver] ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'}`}>
                                            {extensions[driver] ? 'PHP extension is installed' : 'PHP extension is missing'}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        <form className="mt-6 grid gap-4 sm:grid-cols-2" onSubmit={submit(route('admin.database.test'))}>
                            <label className="block text-sm font-medium text-foreground sm:col-span-2">
                                Host
                                <input className={fieldClass} value={form.data.host} disabled={busy} onChange={(event) => { resetStage(); form.setData('host', event.target.value); }} />
                                <InputError message={form.errors.host} className="mt-1" />
                            </label>
                            <div className="sm:col-span-2">
                                <label className="block max-w-[140px] text-sm font-medium text-foreground">
                                    Port
                                    <input className={fieldClass} value={form.data.port} disabled={busy} onChange={(event) => { resetStage(); form.setData('port', event.target.value); }} />
                                </label>
                                <InputError message={form.errors.port} className="mt-1" />
                            </div>
                            <label className="block text-sm font-medium text-foreground">
                                Database
                                <input className={fieldClass} value={form.data.database} disabled={busy} onChange={(event) => { resetStage(); form.setData('database', event.target.value); }} />
                            </label>
                            <label className="block text-sm font-medium text-foreground">
                                Username
                                <input className={fieldClass} value={form.data.username} disabled={busy} onChange={(event) => { resetStage(); form.setData('username', event.target.value); }} autoComplete="off" />
                                <InputError message={form.errors.username} className="mt-1" />
                            </label>
                            <label className="block text-sm font-medium text-foreground sm:col-span-2">
                                Password
                                <span className="relative mt-1 block">
                                    <input
                                        type={showPassword ? 'text' : 'password'}
                                        className={`${fieldClass} mt-0 pe-10`}
                                        value={form.data.password}
                                        placeholder={passwords[form.data.driver] ? 'Saved password will be used' : 'Password'}
                                        disabled={busy}
                                        onChange={(event) => { resetStage(); form.setData('password', event.target.value); }}
                                        autoComplete="new-password"
                                    />
                                    <button
                                        type="button"
                                        className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background"
                                        aria-label={showPassword ? 'Hide password' : 'Show password'}
                                        onClick={() => setShowPassword((current) => !current)}
                                    >
                                        {showPassword ? <EyeOffIcon className="size-4" aria-hidden="true" /> : <EyeIcon className="size-4" aria-hidden="true" />}
                                    </button>
                                </span>
                            </label>

                            <div className="flex flex-col gap-3 sm:col-span-2">
                                <p className="text-sm text-muted-foreground">{stepLabel}</p>
                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" disabled={busy || !extensionReady}>
                                        Test connection
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={busy || !extensionReady}
                                        onClick={() => form.post(route('admin.database.preview'), { preserveScroll: true })}
                                    >
                                        Preview changes
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={busy || !canCreate || !changeReady}
                                        onClick={() => {
                                            scrollToProgress();
                                            run(route('admin.database.prepare'));
                                        }}
                                    >
                                        {schemaLabel}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={busy || !canUse || !changeReady}
                                        onClick={() => run(route('admin.database.use'))}
                                    >
                                        {useLabel}
                                    </Button>
                                </div>
                                {stage === 'connect' && (
                                    <p className="text-xs leading-5 text-muted-foreground">
                                        Apply migrations stays off until the connection test succeeds.
                                    </p>
                                )}
                                {destructive && !changeReady && (
                                    <p className="text-xs leading-5 text-muted-foreground">
                                        Check that a backup exists and type {form.data.overwrite_protected ? 'OVERWRITE' : 'REPLACE'} before applying migrations or using this database.
                                    </p>
                                )}
                                <label className="flex items-start gap-2 text-sm text-foreground">
                                    <input
                                        type="checkbox"
                                        className="mt-1"
                                        checked={form.data.clean}
                                        disabled={busy || !canCreate}
                                        onChange={(event) => form.setData({
                                            ...form.data,
                                            clean: event.target.checked,
                                            copy: event.target.checked ? false : form.data.copy,
                                            replace: event.target.checked ? true : form.data.replace,
                                        })}
                                    />
                                    <span>
                                        Clean start
                                        <span className="mt-1 block text-xs leading-5 text-muted-foreground">
                                            Apply the schema, keep accounts, access, company settings, activity, and government opportunities, and empty every other table.
                                        </span>
                                    </span>
                                </label>

                                <div className="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-900 dark:bg-amber-950/20">
                                    <div className="flex items-start gap-3">
                                        <ShieldCheckIcon className="mt-0.5 size-5 text-amber-700 dark:text-amber-300" />
                                        <div>
                                            <h2 className="text-sm font-semibold text-foreground">Replace</h2>
                                            <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                                Check Replace and type REPLACE to confirm. A backup is required before a clean start, replace, or overwrite. Clean start keeps accounts, access, company settings, activity, and government opportunities, and empties every other table.
                                                Copy saved rows brings the rows from the database the app is using now. Protected tables that already have rows stay unless you type OVERWRITE.
                                            </p>
                                        </div>
                                    </div>
                                    <label className="mt-4 flex items-center gap-2 text-sm text-foreground">
                                        <input
                                            type="checkbox"
                                            checked={form.data.replace}
                                            disabled={busy || !canCreate}
                                            onChange={(event) => form.setData({
                                                ...form.data,
                                                replace: event.target.checked,
                                                confirmation: event.target.checked ? form.data.confirmation : '',
                                            })}
                                        />
                                        Replace
                                    </label>
                                    <label className="mt-4 flex items-start gap-2 text-sm text-foreground">
                                        <input
                                            type="checkbox"
                                            className="mt-1"
                                            checked={form.data.backup_confirmed}
                                            disabled={busy}
                                            onChange={(event) => form.setData('backup_confirmed', event.target.checked)}
                                        />
                                        <span>
                                            A backup of this database exists
                                            <InputError message={form.errors.backup_confirmed} className="mt-1" />
                                        </span>
                                    </label>
                                    <label className="mt-4 flex items-start gap-2 text-sm text-foreground">
                                        <input
                                            type="checkbox"
                                            className="mt-1"
                                            checked={form.data.overwrite_protected}
                                            disabled={busy || form.data.clean}
                                            onChange={(event) => form.setData({
                                                ...form.data,
                                                overwrite_protected: event.target.checked,
                                                confirmation: '',
                                            })}
                                        />
                                        <span>
                                            Overwrite protected tables
                                            <span className="mt-1 block text-xs leading-5 text-muted-foreground">
                                                Type OVERWRITE. This replaces accounts, access, company settings, activity, and government opportunities on the target.
                                            </span>
                                        </span>
                                    </label>
                                    {(form.data.clean || form.data.replace || form.data.overwrite_protected) && (
                                        <label className="mt-3 block text-sm font-medium text-foreground">
                                            {form.data.overwrite_protected ? 'Type OVERWRITE to confirm' : 'Type REPLACE to confirm'}
                                            <input
                                                className={fieldClass}
                                                disabled={busy}
                                                value={form.data.confirmation}
                                                onChange={(event) => form.setData('confirmation', event.target.value)}
                                            />
                                            <InputError message={form.errors.confirmation} className="mt-1" />
                                        </label>
                                    )}
                                    <label className="mt-4 flex items-center gap-2 text-sm text-foreground">
                                        <input
                                            type="checkbox"
                                            checked={form.data.copy}
                                            disabled={busy || form.data.clean || stage === 'connect'}
                                            onChange={(event) => form.setData('copy', event.target.checked)}
                                        />
                                        Copy saved rows while applying the schema
                                    </label>
                                </div>
                            </div>
                        </form>

                        <div ref={progressRef} className="mt-6 flex scroll-mt-[var(--app-sticky-top,1.5rem)] flex-col gap-3">
                            <div ref={logRef} className="flex max-h-80 flex-col gap-2 overflow-y-auto">
                                <Marker variant="separator">
                                    <MarkerContent>Database setup</MarkerContent>
                                </Marker>
                                {log.map((entry) => (
                                    <Marker
                                        key={entry.id}
                                        variant={entry.status === 'done' ? 'border' : 'default'}
                                        role={entry.status === 'running' ? 'status' : undefined}
                                        data-disabled={entry.status === 'pending' ? true : undefined}
                                        className={entry.status === 'pending' ? 'opacity-50' : undefined}
                                    >
                                        <MarkerIcon>
                                            <StepIcon status={entry.status} />
                                        </MarkerIcon>
                                        <MarkerContent className={entry.status === 'running' ? 'shimmer' : undefined}>
                                            {entry.message}
                                        </MarkerContent>
                                    </Marker>
                                ))}
                            </div>
                            {total > 0 && (
                                <div className="flex flex-col gap-2">
                                    <Progress value={percent} aria-label="Migration progress" />
                                    <p className="text-xs text-muted-foreground">{percent}% complete, {done} of {total}</p>
                                </div>
                            )}
                        </div>
                    </section>

                    {report.length > 0 && (
                        <section className="rounded-2xl border border-border bg-card p-6">
                            <h2 className="text-sm font-semibold text-foreground">Last result</h2>
                            <ul className="mt-3 space-y-1 text-sm text-muted-foreground">
                                {report.map((line) => (
                                    <li key={line}>{line}</li>
                                ))}
                            </ul>
                        </section>
                    )}

                    <p className="text-xs leading-5 text-muted-foreground">
                        {engine.label} uses the {engine.label === 'MySQL' ? 'pdo_mysql' : 'pdo_pgsql'} extension.
                        PostgreSQL has to be running before a connection succeeds. The password is not shown again after it is saved.
                    </p>
                </div>
            </div>
        </>
    );

    if (recovery) {
        return <div className="min-h-screen bg-background text-foreground">{content}</div>;
    }

    return (
        <AuthenticatedLayout
            header={<h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">Database</h2>}
        >
            {content}
        </AuthenticatedLayout>
    );
}
