import FieldAlert from '@/Components/FieldAlert';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import TurnstileWidget from '@/Components/TurnstileWidget';
import { Button } from '@/Components/ui/button';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { CheckCircleIcon } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

const GENERIC_STATUS =
    'If an account matches that email address, we have sent further password reset instructions.';

export default function ForgotPassword({
    status,
    turnstileSiteKey,
    robotChallenge,
}: {
    status?: string;
    turnstileSiteKey?: string | null;
    robotChallenge?: { question: string; token: string } | null;
}) {
    const [toast, setToast] = useState<string | null>(null);
    const [captchaReset, setCaptchaReset] = useState(0);
    const form = useForm({
        email: '',
        website: '',
        'cf-turnstile-response': '',
        challenge_token: robotChallenge?.token ?? '',
        challenge_answer: '',
    });
    const captchaMissing =
        (Boolean(turnstileSiteKey) && !form.data['cf-turnstile-response']) ||
        (Boolean(robotChallenge) && !form.data.challenge_answer);

    useEffect(() => {
        if (robotChallenge) {
            form.setData((data) => ({
                ...data,
                challenge_token: robotChallenge.token,
                challenge_answer: '',
            }));
        }
    }, [robotChallenge?.token]);

    useEffect(() => {
        if (status && !form.hasErrors) {
            setToast(status);
        }
    }, [status, form.hasErrors]);

    useEffect(() => {
        if (!toast) {
            return;
        }

        const timeout = window.setTimeout(() => setToast(null), 6000);

        return () => window.clearTimeout(timeout);
    }, [toast]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        form.post(route('password.email'), {
            onSuccess: (page) => {
                const nextStatus = page.props.status;
                const nextErrors = page.props.errors ?? {};
                setCaptchaReset((current) => current + 1);

                if (Object.keys(nextErrors).length > 0) {
                    setToast(null);
                    return;
                }

                if (typeof nextStatus === 'string' && nextStatus !== '') {
                    setToast(nextStatus);
                }
            },
            onError: () => setToast(null),
        });
    };

    return (
        <PublicLayout>
            <Head title="Forgot Password" />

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
                                    Reset your password
                                </h1>
                                <p className="text-sm leading-6 text-muted-foreground">
                                    Enter the email for an existing account.
                                    Password reset is available only after the
                                    robot check and only for an active account.
                                </p>
                            </div>

                            {status && !form.hasErrors && (
                                <div className="mt-6 rounded-lg border border-primary/20 bg-primary/10 px-3 py-2 text-sm font-medium text-primary">
                                    {status}
                                    <span className="mt-1 block text-xs font-normal text-muted-foreground">
                                        If you do not see a message soon, check
                                        your spam folder.
                                    </span>
                                </div>
                            )}

                            <form
                                onSubmit={submit}
                                className="mt-8 flex flex-col gap-5"
                            >
                                <div className="flex flex-col gap-2">
                                    <InputLabel
                                        htmlFor="email"
                                        value="Email"
                                        className="text-foreground"
                                    />

                                    <TextInput
                                        id="email"
                                        type="email"
                                        name="email"
                                        value={form.data.email}
                                        className="block h-10 w-full border-border bg-background px-3 text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                                        autoComplete="username"
                                        isFocused={true}
                                        onChange={(e) =>
                                            form.setData('email', e.target.value)
                                        }
                                    />

                                    <InputError
                                        message={form.errors.email}
                                        className="text-destructive"
                                    />
                                </div>

                                <div
                                    className="absolute -left-[9999px] h-0 w-0 overflow-hidden"
                                    aria-hidden="true"
                                >
                                    <label htmlFor="website">
                                        Leave this field empty
                                    </label>
                                    <input
                                        id="website"
                                        type="text"
                                        tabIndex={-1}
                                        autoComplete="off"
                                        value={form.data.website}
                                        onChange={(event) =>
                                            form.setData(
                                                'website',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>

                                {turnstileSiteKey && (
                                    <div className="flex flex-col gap-2">
                                        <TurnstileWidget
                                            siteKey={turnstileSiteKey}
                                            resetKey={captchaReset}
                                            onToken={(token) =>
                                                form.setData(
                                                    'cf-turnstile-response',
                                                    token,
                                                )
                                            }
                                        />
                                        <FieldAlert
                                            title="Robot check"
                                            message={
                                                (
                                                    form.errors as Record<
                                                        string,
                                                        string
                                                    >
                                                ).captcha
                                            }
                                        />
                                    </div>
                                )}

                                {robotChallenge && (
                                    <div className="flex flex-col gap-2">
                                        <InputLabel
                                            htmlFor="challenge_answer"
                                            value={`Robot check: ${robotChallenge.question}`}
                                            className="text-foreground"
                                        />
                                        <TextInput
                                            id="challenge_answer"
                                            className="block h-10 w-full border-border bg-background px-3 text-foreground"
                                            inputMode="numeric"
                                            autoComplete="off"
                                            value={form.data.challenge_answer}
                                            onChange={(event) =>
                                                form.setData(
                                                    'challenge_answer',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <FieldAlert
                                            title="Robot check"
                                            message={
                                                (
                                                    form.errors as Record<
                                                        string,
                                                        string
                                                    >
                                                ).captcha
                                            }
                                        />
                                    </div>
                                )}

                                <Button
                                    type="submit"
                                    size="lg"
                                    className="w-full"
                                    disabled={form.processing || captchaMissing}
                                >
                                    Continue
                                </Button>
                            </form>

                            <div className="mt-8 text-sm text-muted-foreground">
                                Remember your password?{' '}
                                <Link
                                    href={route('login')}
                                    className="font-medium text-foreground underline-offset-4 transition hover:underline"
                                >
                                    Sign in
                                </Link>
                            </div>
                        </div>
                    </aside>

                    <div className="flex items-center justify-center px-4 py-16 text-center sm:px-6 lg:px-8">
                        <div className="max-w-2xl">
                            <p className="text-sm font-medium uppercase tracking-[0.3em] text-primary">
                                Gateway Door Systems
                            </p>
                            <h2 className="mt-6 text-4xl font-semibold tracking-tight text-foreground sm:text-5xl lg:text-6xl">
                                Recover access to your workspace.
                            </h2>
                            <p className="mx-auto mt-6 max-w-xl text-base leading-7 text-muted-foreground sm:text-lg sm:leading-8">
                                We&apos;ll help you get back to managing door
                                projects, service requests, and facility access
                                needs securely.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            {toast && (
                <div className="fixed bottom-6 right-4 z-50 max-w-sm rounded-xl border border-border bg-background p-4 text-sm text-foreground shadow-xl">
                    <div className="flex gap-3">
                        <CheckCircleIcon className="mt-0.5 size-5 shrink-0 text-emerald-600 dark:text-emerald-300" />
                        <div>
                            <p className="font-medium">Request received</p>
                            <p className="mt-1 text-muted-foreground">
                                {toast || GENERIC_STATUS}
                            </p>
                        </div>
                    </div>
                </div>
            )}
        </PublicLayout>
    );
}
