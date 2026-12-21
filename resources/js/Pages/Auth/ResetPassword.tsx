import FieldAlert from '@/Components/FieldAlert';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import LoginMotion from '@/Components/LoginMotion';
import SystemUseNotice from '@/Components/SystemUseNotice';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { Check, Eye, EyeOff } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

const passwordRules = (password: string, confirmation: string) => [
    { label: '12 characters', ok: password.length >= 12 },
    { label: 'Uppercase letter', ok: /[A-Z]/.test(password) },
    { label: 'Lowercase letter', ok: /[a-z]/.test(password) },
    { label: 'A number', ok: /\d/.test(password) },
    { label: 'A symbol', ok: /[^A-Za-z0-9]/.test(password) },
    {
        label: 'Passwords match',
        ok: password.length > 0 && password === confirmation,
    },
];

export default function ResetPassword({
    token,
    email,
    phoneChallenge = null,
    status,
    codeError,
    securityNotice,
}: {
    token: string;
    email: string;
    phoneChallenge?: { masked: string; resendIn: number } | null;
    status?: string;
    codeError?: string;
    securityNotice?: string;
}) {
    const [showPassword, setShowPassword] = useState(false);
    const [showPasswordConfirmation, setShowPasswordConfirmation] =
        useState(false);
    const [wait, setWait] = useState(phoneChallenge?.resendIn ?? 0);
    const { data, setData, post, processing, errors, reset } = useForm({
        token: token,
        email: email,
        code: '',
        password: '',
        password_confirmation: '',
    });
    const resend = useForm({
        token: token,
        email: email,
    });
    const rules = passwordRules(data.password, data.password_confirmation);
    const done = rules.filter((rule) => rule.ok).length;

    useEffect(() => {
        setWait(phoneChallenge?.resendIn ?? 0);
    }, [phoneChallenge?.resendIn]);

    useEffect(() => {
        if (wait <= 0) {
            return;
        }

        const timer = window.setTimeout(() => setWait((current) => current - 1), 1000);

        return () => window.clearTimeout(timer);
    }, [wait]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('password.store'), {
            onFinish: () => reset('password', 'password_confirmation', 'code'),
        });
    };

    return (
        <PublicLayout>
            <Head title="Reset Password" />

            <section className="relative overflow-hidden border-b border-border bg-background">
                <div className="absolute inset-0 bg-[radial-gradient(circle_at_center,_hsl(var(--primary)/0.14),_transparent_34rem)]" />
                <div className="absolute inset-0 bg-[linear-gradient(rgba(0,0,0,0.045)_1px,_transparent_1px),linear-gradient(90deg,_rgba(0,0,0,0.045)_1px,_transparent_1px)] bg-[size:56px_56px] dark:bg-[linear-gradient(rgba(255,255,255,0.035)_1px,_transparent_1px),linear-gradient(90deg,_rgba(255,255,255,0.035)_1px,_transparent_1px)]" />

                <div className="relative grid min-h-[calc(100vh-5rem)] sm:min-h-[calc(100vh-6rem)] lg:min-h-[calc(100vh-7rem)] lg:grid-cols-[440px_1fr]">
                    <aside className="flex items-center justify-center border-border bg-card/80 px-4 py-12 backdrop-blur sm:px-6 lg:border-r lg:px-10">
                        <div className="w-full max-w-[360px]">
                            <div className="flex flex-col gap-2">
                                <p className="text-sm font-medium text-muted-foreground">
                                    Password recovery
                                </p>
                                <h1 className="text-2xl font-semibold tracking-tight text-foreground">
                                    Choose a new password
                                </h1>
                                <p className="text-sm leading-6 text-muted-foreground">
                                    This link is valid for 10 minutes. Choose a
                                    new password for {email}.
                                </p>
                            </div>

                            <SystemUseNotice notice={securityNotice} />

                            {phoneChallenge && (
                                <p className="mt-4 text-sm leading-6 text-muted-foreground">
                                    Enter the verification code sent to{' '}
                                    {phoneChallenge.masked}.
                                </p>
                            )}

                            {status && (
                                <p className="mt-4 text-sm font-medium text-primary">
                                    {status}
                                </p>
                            )}

                            <form
                                onSubmit={submit}
                                noValidate
                                className="mt-8 flex flex-col gap-5"
                            >
                                {Object.keys(errors).length > 0 && (
                                    <div
                                        role="alert"
                                        className="rounded-lg border border-destructive/50 bg-destructive/5 p-3 text-sm text-destructive"
                                    >
                                        Please correct the highlighted fields
                                        before saving.
                                    </div>
                                )}
                                {phoneChallenge && (
                                    <div className="flex flex-col gap-2">
                                        <InputLabel
                                            htmlFor="code"
                                            value="Verification code"
                                            className="text-foreground"
                                        />
                                        <TextInput
                                            id="code"
                                            name="code"
                                            inputMode="numeric"
                                            autoComplete="one-time-code"
                                            value={data.code}
                                            className="block h-10 w-full border-border bg-background px-3 text-foreground"
                                            onChange={(e) =>
                                                setData('code', e.target.value)
                                            }
                                        />
                                        <FieldAlert
                                            title="Check the verification code"
                                            message={errors.code || codeError}
                                        />
                                        <button
                                            type="button"
                                            className="self-start text-sm font-medium text-foreground underline-offset-4 hover:underline disabled:text-muted-foreground"
                                            disabled={
                                                wait > 0 || resend.processing
                                            }
                                            onClick={() =>
                                                resend.post(
                                                    route('password.code'),
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {wait > 0
                                                ? `Resend code in ${wait}s`
                                                : 'Resend code'}
                                        </button>
                                    </div>
                                )}

                                <div className="flex flex-col gap-2">
                                    <InputLabel
                                        htmlFor="password"
                                        value="New password"
                                        className="text-foreground"
                                    />

                                    <div className="relative">
                                        <TextInput
                                            id="password"
                                            type={showPassword ? 'text' : 'password'}
                                            name="password"
                                            value={data.password}
                                            className="block h-10 w-full border-border bg-background px-3 pe-10 text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                                            autoComplete="new-password"
                                            isFocused={!phoneChallenge}
                                            onChange={(e) =>
                                                setData('password', e.target.value)
                                            }
                                        />
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setShowPassword((current) => !current)
                                            }
                                            className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground"
                                            aria-label={
                                                showPassword
                                                    ? 'Hide password'
                                                    : 'Show password'
                                            }
                                        >
                                            {showPassword ? (
                                                <EyeOff className="size-4" />
                                            ) : (
                                                <Eye className="size-4" />
                                            )}
                                        </button>
                                    </div>

                                    <FieldAlert
                                        title="Check your password"
                                        message={errors.password}
                                    />
                                </div>

                                <div
                                    role="status"
                                    aria-live="polite"
                                    className={`rounded-xl border px-3 py-2.5 shadow-sm ${
                                        done === rules.length
                                            ? 'border-emerald-600/40 bg-emerald-600/10'
                                            : 'border-border bg-card'
                                    }`}
                                >
                                    <div className="flex items-center justify-between gap-3">
                                        <p className="text-xs font-semibold text-foreground">
                                            Password rules
                                        </p>
                                        <p className="text-[11px] font-medium tabular-nums text-muted-foreground">
                                            {done} of {rules.length}
                                        </p>
                                    </div>
                                    <ul className="mt-2 grid grid-cols-2 gap-x-3 gap-y-1.5">
                                        {rules.map((rule) => (
                                            <li
                                                key={rule.label}
                                                className={`flex items-center gap-1.5 text-xs ${
                                                    rule.ok
                                                        ? 'text-emerald-700 dark:text-emerald-300'
                                                        : 'text-muted-foreground'
                                                }`}
                                            >
                                                <span
                                                    className={`flex size-4 shrink-0 items-center justify-center rounded-full border ${
                                                        rule.ok
                                                            ? 'border-emerald-600 bg-emerald-600/15 text-emerald-600 dark:text-emerald-400'
                                                            : 'border-border bg-background text-transparent'
                                                    }`}
                                                >
                                                    <Check
                                                        className="size-3"
                                                        strokeWidth={3}
                                                    />
                                                </span>
                                                {rule.label}
                                            </li>
                                        ))}
                                    </ul>
                                </div>

                                <div className="flex flex-col gap-2">
                                    <InputLabel
                                        htmlFor="password_confirmation"
                                        value="Confirm password"
                                        className="text-foreground"
                                    />

                                    <div className="relative">
                                        <TextInput
                                            id="password_confirmation"
                                            type={
                                                showPasswordConfirmation
                                                    ? 'text'
                                                    : 'password'
                                            }
                                            name="password_confirmation"
                                            value={data.password_confirmation}
                                            className="block h-10 w-full border-border bg-background px-3 pe-10 text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                                            autoComplete="new-password"
                                            onChange={(e) =>
                                                setData(
                                                    'password_confirmation',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setShowPasswordConfirmation(
                                                    (current) => !current,
                                                )
                                            }
                                            className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground"
                                            aria-label={
                                                showPasswordConfirmation
                                                    ? 'Hide password confirmation'
                                                    : 'Show password confirmation'
                                            }
                                        >
                                            {showPasswordConfirmation ? (
                                                <EyeOff className="size-4" />
                                            ) : (
                                                <Eye className="size-4" />
                                            )}
                                        </button>
                                    </div>

                                    <FieldAlert
                                        title="Check the confirmation"
                                        message={errors.password_confirmation}
                                    />
                                    <FieldAlert
                                        title="Check your email"
                                        message={errors.email}
                                    />
                                </div>

                                <Button
                                    type="submit"
                                    size="lg"
                                    className="w-full"
                                    disabled={processing}
                                >
                                    Save new password
                                </Button>
                            </form>

                            <div className="mt-8 text-sm text-muted-foreground">
                                <Link
                                    href={route('login')}
                                    className="font-medium text-foreground underline-offset-4 transition hover:underline"
                                >
                                    Back to sign in
                                </Link>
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
                                Set a new password.
                            </h2>
                            <p className="mx-auto mt-6 max-w-xl text-base leading-7 text-muted-foreground sm:text-lg sm:leading-8">
                                Use the link from your email within 10 minutes.
                                After that, request a new one.
                            </p>
                        </div>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
