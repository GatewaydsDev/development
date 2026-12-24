import FieldAlert from '@/Components/FieldAlert';
import InputLabel from '@/Components/InputLabel';
import RegistrationShell from '@/Components/RegistrationShell';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import { Link, useForm } from '@inertiajs/react';
import { CheckCircle2Icon, CircleIcon, Eye, EyeOff, LinkIcon, ShieldCheckIcon, TimerIcon, TimerOffIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

type Props = {
    state: 'ready' | 'expired' | 'invalid';
    name?: string;
    email?: string;
    level?: string;
    expiresAt?: string;
    serverNow?: string;
    submitUrl?: string;
};

const format = (seconds: number) =>
    `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;

function Countdown({ expiresAt, serverNow, onDone }: { expiresAt: string; serverNow: string; onDone: () => void }) {
    const { t } = useTranslation('auth');
    // Use the server clock so a wrong device clock can't extend the window.
    const [left, setLeft] = useState(() =>
        Math.max(0, Math.ceil((Date.parse(expiresAt) - Date.parse(serverNow)) / 1000)),
    );

    useEffect(() => {
        if (left <= 0) {
            onDone();
            return;
        }

        const timer = window.setTimeout(() => setLeft((value) => value - 1), 1000);

        return () => window.clearTimeout(timer);
    }, [left, onDone]);

    const urgent = left <= 60;

    return (
        <div
            role="timer"
            className={
                urgent
                    ? 'flex items-center gap-3 rounded-lg border border-red-300/60 bg-red-50 p-3 text-red-900 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-100'
                    : 'flex items-center gap-3 rounded-lg border border-amber-300/60 bg-amber-50 p-3 text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100'
            }
        >
            <TimerIcon className="size-5 shrink-0" />
            <div className="flex-1 text-sm">
                <p className="font-semibold">{t('complete.timeLeft')}</p>
                <p className="text-xs opacity-90">{t('complete.timeLeftBody')}</p>
            </div>
            <span className="font-mono text-2xl font-semibold tabular-nums">{format(left)}</span>
        </div>
    );
}

const STRENGTH = [
    { key: 'complete.tooWeak', bar: 'bg-red-500' },
    { key: 'complete.weak', bar: 'bg-orange-500' },
    { key: 'complete.fair', bar: 'bg-amber-500' },
    { key: 'complete.good', bar: 'bg-lime-500' },
    { key: 'complete.strong', bar: 'bg-emerald-500' },
] as const;

function passwordChecks(password: string, email = '', t: (key: string) => string) {
    const local = email.split('@')[0]?.toLowerCase() ?? '';

    return [
        { label: t('complete.checkLength'), ok: password.length >= 12 },
        { label: t('complete.checkCase'), ok: /[a-z]/.test(password) && /[A-Z]/.test(password) },
        { label: t('complete.checkNumber'), ok: /\d/.test(password) },
        { label: t('complete.checkSymbol'), ok: /[^A-Za-z0-9]/.test(password) },
        {
            label: t('complete.checkEmailName'),
            ok: password.length > 0 && !(local.length >= 4 && password.toLowerCase().includes(local)),
        },
    ];
}

function PasswordStrength({ password, email }: { password: string; email?: string }) {
    const { t } = useTranslation('auth');
    const checks = passwordChecks(password, email, t);
    const passed = checks.filter((check) => check.ok).length;
    const filled = password === '' ? 0 : Math.max(1, passed);
    const strength = STRENGTH[Math.max(0, filled - 1)];

    return (
        <div className="flex flex-col gap-3 rounded-lg border border-border bg-muted/30 p-3" aria-live="polite">
            <div className="flex items-center gap-3">
                <div className="flex flex-1 gap-1">
                    {STRENGTH.map((_, index) => (
                        <span
                            key={index}
                            className={`h-1.5 flex-1 rounded-full ${index < filled ? strength.bar : 'bg-border'}`}
                        />
                    ))}
                </div>
                <span className="w-16 text-right text-xs font-medium text-muted-foreground">
                    {password === '' ? '' : t(strength.key)}
                </span>
            </div>
            <ul className="grid gap-1.5 text-xs">
                {checks.map((check) => (
                    <li
                        key={check.label}
                        className={`flex items-center gap-2 ${check.ok ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground'}`}
                    >
                        {check.ok ? <CheckCircle2Icon className="size-3.5" /> : <CircleIcon className="size-3.5" />}
                        {check.label}
                    </li>
                ))}
            </ul>
        </div>
    );
}

export default function CompleteRegistration(props: Props) {
    const { t } = useTranslation('auth');
    const [expired, setExpired] = useState(props.state === 'expired');
    const [show, setShow] = useState(false);
    const form = useForm({ password: '', password_confirmation: '' });
    const matches = form.data.password !== '' && form.data.password === form.data.password_confirmation;
    const canSubmit = matches && passwordChecks(form.data.password, props.email, t).every((check) => check.ok);

    if (props.state === 'invalid') {
        return (
            <RegistrationShell title={t('complete.title')} eyebrow={t('complete.linkEyebrow')} heading={t('complete.invalidHeading')}>
                <div className="flex gap-3 rounded-lg border border-red-300/60 bg-red-50 p-4 text-red-900 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-100">
                    <LinkIcon className="mt-0.5 size-5 shrink-0" />
                    <p className="text-sm">{t('complete.invalidBody')}</p>
                </div>
                <Link href={route('login')} className="mt-6 inline-block text-sm font-medium underline-offset-4 hover:underline">
                    {t('backToSignIn')}
                </Link>
            </RegistrationShell>
        );
    }

    if (expired) {
        return (
            <RegistrationShell title={t('complete.title')} eyebrow={t('complete.linkEyebrow')} heading={t('complete.expiredHeading')}>
                <div className="flex gap-3 rounded-lg border border-red-300/60 bg-red-50 p-4 text-red-900 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-100">
                    <TimerOffIcon className="mt-0.5 size-5 shrink-0" />
                    <div className="text-sm">
                        <p className="font-semibold">{t('complete.expiredTitle')}</p>
                        <p className="mt-1 opacity-90">
                            {t('complete.expiredBody')}
                        </p>
                    </div>
                </div>
                <Link href={route('login')} className="mt-6 inline-block text-sm font-medium underline-offset-4 hover:underline">
                    {t('backToSignIn')}
                </Link>
            </RegistrationShell>
        );
    }

    return (
        <RegistrationShell title={t('complete.createTitle')} eyebrow={t('complete.approvedEyebrow')} heading={t('complete.createHeading')}>
            <div className="flex flex-col gap-5">
                <Countdown
                    expiresAt={props.expiresAt!}
                    serverNow={props.serverNow!}
                    onDone={() => setExpired(true)}
                />

                <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-lg border border-border bg-background p-3 text-sm">
                    <dt className="text-muted-foreground">{t('name')}</dt>
                    <dd className="font-medium">{props.name}</dd>
                    <dt className="text-muted-foreground">{t('email')}</dt>
                    <dd className="break-all font-medium">{props.email}</dd>
                    <dt className="text-muted-foreground">{t('complete.accessLevel')}</dt>
                    <dd className="font-medium">{props.level}</dd>
                </dl>

                <form
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(props.submitUrl!, { preserveScroll: true });
                    }}
                    className="flex flex-col gap-5"
                >
                    <div className="flex flex-col gap-2">
                        <InputLabel htmlFor="password" value={t('password')} className="text-foreground" />
                        <div className="relative">
                            <TextInput
                                id="password"
                                type={show ? 'text' : 'password'}
                                className="block h-10 w-full border-border bg-background px-3 pe-10 text-foreground"
                                autoComplete="new-password"
                                autoFocus
                                value={form.data.password}
                                onChange={(event) => form.setData('password', event.target.value)}
                            />
                            <button
                                type="button"
                                onClick={() => setShow((value) => !value)}
                                className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground hover:text-foreground"
                                aria-label={show ? t('hidePassword') : t('showPassword')}
                            >
                                {show ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                            </button>
                        </div>
                        <PasswordStrength password={form.data.password} email={props.email} />
                        <FieldAlert title={t('complete.checkPassword')} message={form.errors.password} />
                    </div>

                    <div className="flex flex-col gap-2">
                        <InputLabel htmlFor="password_confirmation" value={t('complete.confirmPassword')} className="text-foreground" />
                        <TextInput
                            id="password_confirmation"
                            type={show ? 'text' : 'password'}
                            className="block h-10 w-full border-border bg-background px-3 text-foreground"
                            autoComplete="new-password"
                            value={form.data.password_confirmation}
                            onChange={(event) => form.setData('password_confirmation', event.target.value)}
                        />
                        {form.data.password_confirmation !== '' && (
                            <p
                                className={`flex items-center gap-1.5 text-xs ${matches ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'}`}
                            >
                                {matches ? <CheckCircle2Icon className="size-3.5" /> : <CircleIcon className="size-3.5" />}
                                {matches ? t('complete.passwordsMatch') : t('complete.passwordsMismatch')}
                            </p>
                        )}
                    </div>

                    <Button type="submit" size="lg" className="w-full gap-2" disabled={form.processing || !canSubmit}>
                        <ShieldCheckIcon className="size-4" />
                        {t('complete.createAccount')}
                    </Button>
                </form>
            </div>
        </RegistrationShell>
    );
}
