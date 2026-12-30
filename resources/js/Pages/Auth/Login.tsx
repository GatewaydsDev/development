import Checkbox from '@/Components/Checkbox';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import LoginMotion from '@/Components/LoginMotion';
import SystemUseNotice from '@/Components/SystemUseNotice';
import PublicLayout from '@/Layouts/PublicLayout';
import { beginSaving, endSaving } from '@/Components/SavingNotice';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { conditionalPasskeysAvailable, loginWithPasskey, passkeysSupported } from '@/lib/passkeys';
import {
    BanIcon,
    Eye,
    EyeOff,
    TimerIcon,
    ScanFaceIcon,
    MailCheckIcon,
    ShieldAlertIcon,
} from 'lucide-react';
import { FormEventHandler } from 'react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

type LoginAlert = {
    type: 'attempt' | 'blocked' | 'deactivated' | 'cooldown';
    attempt: number;
    max: number;
    left: number;
    emailed: boolean;
    seconds?: number;
};

function LoginCooldownCard({ seconds }: { seconds: number }) {
    const { t } = useTranslation('auth');
    const total = Math.max(1, seconds);
    const [left, setLeft] = useState(total);

    useEffect(() => {
        const started = Date.now();
        const timer = window.setInterval(() => {
            const elapsed = Math.floor((Date.now() - started) / 1000);
            setLeft(Math.max(0, total - elapsed));
        }, 250);

        return () => window.clearInterval(timer);
    }, [total]);

    const ready = left <= 0;
    const sweep = 2 * Math.PI * 22;
    const remaining = ready ? 0 : (left / total) * sweep;

    return (
        <div role="alert" className="overflow-hidden rounded-xl border border-sky-300/70 bg-sky-50 text-sky-950 dark:border-sky-400/30 dark:bg-sky-500/10 dark:text-sky-50">
            <div className="flex items-center gap-4 p-4">
                <div className="relative grid size-16 shrink-0 place-items-center">
                    <svg viewBox="0 0 56 56" className="absolute inset-0 size-16 -rotate-90" aria-hidden="true">
                        <circle cx="28" cy="28" r="22" className="fill-none stroke-sky-200 dark:stroke-sky-400/20" strokeWidth="4" />
                        <circle
                            cx="28"
                            cy="28"
                            r="22"
                            className="fill-none stroke-sky-600 transition-[stroke-dashoffset] duration-300 dark:stroke-sky-300"
                            strokeWidth="4"
                            strokeLinecap="round"
                            strokeDasharray={sweep}
                            strokeDashoffset={sweep - remaining}
                        />
                    </svg>
                    <span className="text-lg font-semibold tabular-nums">{ready ? <TimerIcon className="size-5" /> : left}</span>
                </div>
                <div>
                    <p className="text-sm font-semibold">{ready ? t('login.cooldownReadyTitle') : t('login.cooldownWaitTitle')}</p>
                    <p className="mt-1 text-xs leading-5 opacity-80">
                        {ready
                            ? t('login.cooldownReadyBody')
                            : t('login.cooldownWaitBody', { count: left })}
                    </p>
                </div>
            </div>
        </div>
    );
}

function LoginAlertCard({ alert }: { alert: LoginAlert }) {
    const { t } = useTranslation('auth');

    if (alert.type === 'attempt') {
        return (
            <div role="alert" className="rounded-lg border border-amber-300/60 bg-amber-50 p-4 text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100">
                <div className="flex items-center gap-3">
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-600 dark:bg-amber-500/20 dark:text-amber-300">
                        <ShieldAlertIcon className="size-5" />
                    </span>
                    <div>
                        <p className="text-sm font-semibold">{t('login.incorrect')}</p>
                        <p className="text-xs opacity-80">
                            {t('login.attempt', { attempt: alert.attempt, max: alert.max })}
                        </p>
                    </div>
                </div>
                <div className="mt-3 flex gap-1.5" aria-hidden="true">
                    {Array.from({ length: alert.max }, (_, index) => (
                        <span
                            key={index}
                            className={`h-1.5 flex-1 rounded-full ${index < alert.attempt ? 'bg-amber-500' : 'bg-amber-200 dark:bg-amber-500/20'}`}
                        />
                    ))}
                </div>
                <p className="mt-3 text-xs">
                    {t('login.attemptsLeft', { count: alert.left })}
                </p>
            </div>
        );
    }

    const deactivated = alert.type === 'deactivated';

    return (
        <div role="alert" className="rounded-lg border border-red-300/60 bg-red-50 p-4 text-red-900 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-100">
            <div className="flex items-center gap-3">
                <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-red-100 text-red-600 dark:bg-red-500/20 dark:text-red-300">
                    <BanIcon className="size-5" />
                </span>
                <div>
                    <p className="text-sm font-semibold">
                        {deactivated ? t('login.deactivated') : t('login.blocked')}
                    </p>
                    <p className="text-xs opacity-80">
                        {deactivated
                            ? t('login.cannotSignIn')
                            : t('login.failedAttempts', { count: alert.max })}
                    </p>
                </div>
            </div>
            {alert.type === 'blocked' && alert.emailed ? (
                <p className="mt-3 flex items-start gap-2 text-xs">
                    <MailCheckIcon className="mt-0.5 size-4 shrink-0" />
                    {t('login.adminEmailed')}
                </p>
            ) : (
                <p className="mt-3 text-xs">{t('login.contactAdmin')}</p>
            )}
        </div>
    );
}

export default function Login({
    status,
    canResetPassword,
    loginAlert,
    securityNotice,
}: {
    status?: string;
    canResetPassword: boolean;
    loginAlert?: LoginAlert | null;
    securityNotice?: string;
}) {
    const { t } = useTranslation('auth');
    const [showPassword, setShowPassword] = useState(false);
    const { data, setData, processing, errors, reset, setError, clearErrors } = useForm({
        email: '',
        password: '',
        remember: false as boolean,
    });

    const [signingIn, setSigningIn] = useState(false);
    const [passkeyBusy, setPasskeyBusy] = useState(false);
    const [passkeyError, setPasskeyError] = useState<string | null>(null);
    const busy = processing || signingIn;

    const csrfToken = () =>
        decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length) ?? '');

    const continueAfterSignIn = (redirect: string, twoFactor: boolean) => {
        reset('password');

        if (twoFactor || redirect.includes('/two-factor')) {
            router.visit(redirect);
            return;
        }

        beginSaving('dashboard');
        window.requestAnimationFrame(() => {
            window.location.assign(redirect);
        });
    };

    const autofillAbort = useRef<AbortController | null>(null);

    // Offers the saved passkey in the email field's suggestions, so one tap plus Face ID signs in.
    useEffect(() => {
        const controller = new AbortController();
        autofillAbort.current = controller;

        conditionalPasskeysAvailable().then((available) => {
            if (!available || controller.signal.aborted) {
                return;
            }

            loginWithPasskey(route('webauthn.login.options'), route('webauthn.login'), {
                conditional: true,
                signal: controller.signal,
            })
                .then((redirect) => {
                    continueAfterSignIn(redirect, redirect.includes('/two-factor'));
                })
                .catch(() => undefined);
        });

        return () => controller.abort();
    }, []);

    const signInWithPasskey = async () => {
        autofillAbort.current?.abort();
        setPasskeyBusy(true);
        setPasskeyError(null);

        try {
            continueAfterSignIn(
                await loginWithPasskey(
                    route('webauthn.login.options'),
                    route('webauthn.login'),
                ),
                false,
            );
        } catch (error) {
            const name = (error as Error).name;
            setPasskeyError(
                name === 'NotAllowedError'
                    ? t('login.passkeyCancelled')
                    : (error as Error).message,
            );
            setPasskeyBusy(false);
        }
    };

    const submit: FormEventHandler = async (e) => {
        e.preventDefault();
        clearErrors();
        setSigningIn(true);

        try {
            const response = await fetch(route('login'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    email: data.email,
                    password: data.password,
                    remember: data.remember,
                }),
            });

            const payload = await response.json().catch(() => ({} as { two_factor?: boolean; redirect?: string; errors?: Record<string, string[]>; message?: string }));

            if (!response.ok) {
                const emailError = response.status === 429
                    ? (payload.errors?.email?.[0] ?? 'Sign-in is paused for a moment.')
                    : (payload.errors?.email?.[0] ?? payload.errors?.password?.[0] ?? payload.message);
                if (emailError) {
                    setError('email', emailError);
                }
                reset('password');
                router.reload({ only: ['loginAlert', 'status'] });
                setSigningIn(false);
                return;
            }

            continueAfterSignIn(payload.redirect ?? route('dashboard'), Boolean(payload.two_factor));
        } catch {
            reset('password');
            setSigningIn(false);
            endSaving('dashboard');
            endSaving('two-factor');
        }
    };

    return (
        <PublicLayout>
            <Head title={t('login.title')} />

            <section className="relative overflow-hidden border-b border-border bg-background">
                <div className="absolute inset-0 bg-[radial-gradient(circle_at_center,_hsl(var(--primary)/0.14),_transparent_34rem)]" />
                <div className="absolute inset-0 bg-[linear-gradient(rgba(0,0,0,0.045)_1px,_transparent_1px),linear-gradient(90deg,_rgba(0,0,0,0.045)_1px,_transparent_1px)] bg-[size:56px_56px] dark:bg-[linear-gradient(rgba(255,255,255,0.035)_1px,_transparent_1px),linear-gradient(90deg,_rgba(255,255,255,0.035)_1px,_transparent_1px)]" />

                <div className="relative grid min-h-[calc(100vh-5rem)] sm:min-h-[calc(100vh-6rem)] lg:min-h-[calc(100vh-7rem)] lg:grid-cols-[440px_1fr]">
                    <aside className="flex items-center justify-center border-border bg-card/80 px-4 py-12 backdrop-blur sm:px-6 lg:border-r lg:px-10">
                        <div className="w-full max-w-[360px]">
                            <div className="flex flex-col gap-2">
                                <p className="text-sm font-medium text-muted-foreground">
                                    {t('login.eyebrow')}
                                </p>
                                <h1 className="text-2xl font-semibold tracking-tight text-foreground">
                                    {t('login.heading')}
                                </h1>
                            </div>

                            <SystemUseNotice notice={securityNotice} />

                            {status && (
                                <div className="mt-6 rounded-lg border border-primary/20 bg-primary/10 px-3 py-2 text-sm font-medium text-primary">
                                    {status}
                                </div>
                            )}

                            {loginAlert?.type === 'cooldown' && (
                                <div className="mt-6">
                                    <LoginCooldownCard seconds={loginAlert.seconds ?? 60} />
                                </div>
                            )}

                            <form
                                onSubmit={submit}
                                autoComplete="off"
                                noValidate
                                className="mt-8 flex flex-col gap-5"
                            >
                                <div className="flex flex-col gap-2">
                                    <InputLabel
                                        htmlFor="email"
                                        value={t('email')}
                                        className="text-foreground"
                                    />

                                    <TextInput
                                        id="email"
                                        type="text"
                                        inputMode="email"
                                        name="email"
                                        value={data.email}
                                        className="block h-10 w-full border-border bg-background px-3 text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                                        autoComplete="username webauthn"
                                        isFocused={true}
                                        onChange={(e) =>
                                            setData('email', e.target.value)
                                        }
                                    />

                                    {!(loginAlert && (errors.email || loginAlert.type === 'cooldown')) && (
                                        <InputError
                                            message={errors.email}
                                            className="text-destructive"
                                        />
                                    )}
                                </div>

                                <div className="flex flex-col gap-2">
                                    <div className="flex items-center justify-between gap-4">
                                        <InputLabel
                                            htmlFor="password"
                                            value={t('password')}
                                            className="text-foreground"
                                        />

                                        {canResetPassword && (
                                            <Link
                                                href={route('password.request')}
                                                className="rounded-md text-sm font-medium text-muted-foreground underline-offset-4 hover:text-foreground hover:underline focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background"
                                            >
                                                {t('login.forgotPassword')}
                                            </Link>
                                        )}
                                    </div>

                                    <div className="relative">
                                        <TextInput
                                            id="password"
                                            type="text"
                                            name="signin-secret"
                                            value={data.password}
                                            className={`block h-10 w-full border-border bg-background px-3 pe-10 text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring ${showPassword ? '' : '[-webkit-text-security:disc]'}`}
                                            autoComplete="off"
                                            data-1p-ignore="true"
                                            data-lpignore="true"
                                            data-bwignore="true"
                                            onChange={(e) =>
                                                setData(
                                                    'password',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setShowPassword(
                                                    (current) => !current,
                                                )
                                            }
                                            className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background"
                                            aria-label={
                                                showPassword
                                                    ? t('hidePassword')
                                                    : t('showPassword')
                                            }
                                        >
                                            {showPassword ? (
                                                <EyeOff className="size-4" />
                                            ) : (
                                                <Eye className="size-4" />
                                            )}
                                        </button>
                                    </div>

                                    <InputError
                                        message={errors.password}
                                        className="text-destructive"
                                    />

                                    {loginAlert && loginAlert.type !== 'cooldown' && errors.email && (
                                        <LoginAlertCard alert={loginAlert} />
                                    )}
                                </div>

                                <label className="flex items-center gap-2 text-sm text-muted-foreground">
                                    <Checkbox
                                        name="remember"
                                        checked={data.remember}
                                        onChange={(e) =>
                                            setData(
                                                'remember',
                                                (e.target.checked ||
                                                    false) as false,
                                            )
                                        }
                                    />
                                    {t('login.rememberMe')}
                                </label>

                                <Button
                                    type="submit"
                                    size="lg"
                                    className="w-full"
                                    disabled={busy}
                                >
                                    {t('signIn')}
                                </Button>
                            </form>

                            {passkeysSupported() && (
                                <div className="mt-4 flex flex-col gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="lg"
                                        className="w-full"
                                        disabled={passkeyBusy}
                                        onClick={signInWithPasskey}
                                    >
                                        <ScanFaceIcon className="size-4" />
                                        {t('login.passkey')}
                                    </Button>
                                    {passkeyError && (
                                        <p role="alert" className="text-sm text-destructive">
                                            {passkeyError}
                                        </p>
                                    )}
                                </div>
                            )}

                            <div className="mt-8 flex flex-col gap-4 text-sm text-muted-foreground">
                                <p className="text-xs leading-5">
                                    {t('login.agreement')}
                                </p>
                                <p className="text-sm">
                                    {t('login.needAccess')}{' '}
                                    <Link href="/register-request" className="font-medium text-foreground underline-offset-4 hover:underline">
                                        {t('login.requestAccess')}
                                    </Link>
                                </p>
                            </div>
                        </div>
                    </aside>

                    <div className="flex items-center justify-center px-4 py-16 text-center sm:px-6 lg:px-8">
                        <div className="max-w-2xl">
                            <LoginMotion />
                            <p className="text-sm font-medium uppercase tracking-[0.3em] text-primary">
                                Gateway Door Systems
                            </p>
                            <h2 className="mt-6 text-4xl font-semibold tracking-tight text-foreground sm:text-5xl lg:text-6xl">
                                {t('login.sideTitle')}
                            </h2>
                            <p className="mx-auto mt-6 max-w-xl text-base leading-7 text-muted-foreground sm:text-lg sm:leading-8">
                                {t('login.sideBody')}
                            </p>
                        </div>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
