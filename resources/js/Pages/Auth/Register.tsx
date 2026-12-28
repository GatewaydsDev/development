import FieldAlert from '@/Components/FieldAlert';
import InputLabel from '@/Components/InputLabel';
import RegistrationShell from '@/Components/RegistrationShell';
import TextInput from '@/Components/TextInput';
import RobotClickChallenge, { type RobotChallengeData } from '@/Components/RobotClickChallenge';
import TurnstileWidget from '@/Components/TurnstileWidget';
import { Button } from '@/Components/ui/button';
import { Link, useForm } from '@inertiajs/react';
import { MailCheckIcon, MailWarningIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

type Props = {
    emailAvailability?: { email: string; taken: boolean } | null;
    requested?: { email: string; emailed: boolean } | null;
    turnstileSiteKey?: string | null;
    robotChallenge?: RobotChallengeData | null;
};

export default function Register({ emailAvailability, requested, turnstileSiteKey, robotChallenge }: Props) {
    const { t } = useTranslation('auth');
    const [captchaReset, setCaptchaReset] = useState(0);
    const form = useForm({
        name: '',
        email: emailAvailability?.email ?? '',
        website: '',
        'cf-turnstile-response': '',
        challenge_token: robotChallenge?.token ?? '',
        challenge_answer: '',
    });
    // A fresh question arrives after every attempt.
    useEffect(() => {
        if (robotChallenge) {
            form.setData((data) => ({ ...data, challenge_token: robotChallenge.token, challenge_answer: '' }));
        }
    }, [robotChallenge?.token]);

    if (requested) {
        const ok = requested.emailed;

        return (
            <RegistrationShell
                title={t('register.title')}
                eyebrow={t('register.requestSent')}
                heading={t('register.waiting')}
            >
                <div
                    role="status"
                    className={
                        ok
                            ? 'flex gap-3 rounded-lg border border-emerald-300/60 bg-emerald-50 p-4 text-emerald-900 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-100'
                            : 'flex gap-3 rounded-lg border border-amber-300/60 bg-amber-50 p-4 text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100'
                    }
                >
                    {ok ? (
                        <MailCheckIcon className="mt-0.5 size-5 shrink-0" />
                    ) : (
                        <MailWarningIcon className="mt-0.5 size-5 shrink-0" />
                    )}
                    <div className="text-sm">
                        <p className="font-semibold">
                            {ok
                                ? t('register.sentOk')
                                : t('register.sentFail')}
                        </p>
                        <p className="mt-1 opacity-90">
                            {ok
                                ? t('register.approvalEmail', { email: requested.email })
                                : t('register.contactAdmin')}
                        </p>
                    </div>
                </div>
                <p className="mt-6 text-sm text-muted-foreground">
                    <Link
                        href={route('login')}
                        className="font-medium text-foreground underline-offset-4 hover:underline"
                    >
                        {t('backToSignIn')}
                    </Link>
                </p>
            </RegistrationShell>
        );
    }

    return (
        <RegistrationShell
            title={t('register.title')}
            eyebrow={t('register.requestAccess')}
            heading={t('register.heading')}
        >
            <form
                noValidate
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(route('register'), {
                        preserveScroll: true,
                        onError: () => setCaptchaReset((n) => n + 1),
                    });
                }}
                className="flex flex-col gap-5"
            >
                {form.hasErrors && (
                    <div role="alert" className="rounded-lg border border-destructive/50 bg-destructive/5 p-3 text-sm text-destructive">
                        {t('correctFields')}
                    </div>
                )}
                <div className="flex flex-col gap-2">
                    <InputLabel htmlFor="name" value={t('name')} className="text-foreground" />
                    <TextInput
                        id="name"
                        className="block h-10 w-full border-border bg-background px-3 text-foreground"
                        value={form.data.name}
                        autoComplete="name"
                        autoFocus
                        onChange={(event) => form.setData('name', event.target.value)}
                    />
                    <FieldAlert title={t('register.nameRequired')} message={form.errors.name} />
                </div>

                <div className="flex flex-col gap-2">
                    <InputLabel htmlFor="email" value={t('email')} className="text-foreground" />
                    <TextInput
                        id="email"
                        type="text"
                        inputMode="email"
                        className="block h-10 w-full border-border bg-background px-3 text-foreground"
                        value={form.data.email}
                        autoComplete="email"
                        onChange={(event) => form.setData('email', event.target.value)}
                    />
                    <FieldAlert title={t('register.checkEmail')} message={form.errors.email} />
                </div>

                <div className="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                    <label htmlFor="website">{t('leaveEmpty')}</label>
                    <input
                        id="website"
                        type="text"
                        tabIndex={-1}
                        autoComplete="off"
                        value={form.data.website}
                        onChange={(event) => form.setData('website', event.target.value)}
                    />
                </div>

                {turnstileSiteKey && (
                    <div className="flex flex-col gap-2">
                        <TurnstileWidget
                            siteKey={turnstileSiteKey}
                            resetKey={captchaReset}
                            onToken={(token) => form.setData('cf-turnstile-response', token)}
                        />
                        <FieldAlert title={t('robotCheck')} message={(form.errors as Record<string, string>).captcha} />
                    </div>
                )}

                {robotChallenge && (
                    <RobotClickChallenge
                        challenge={robotChallenge}
                        value={form.data.challenge_answer}
                        error={(form.errors as Record<string, string>).captcha}
                        onChange={(answer) => form.setData('challenge_answer', answer)}
                    />
                )}

                <p className="text-xs leading-5 text-muted-foreground">
                    {t('register.reviewNote')}
                </p>

                <Button type="submit" size="lg" className="w-full" disabled={form.processing}>
                    {t('register.requestAccess')}
                </Button>
            </form>

            <p className="mt-8 text-sm text-muted-foreground">
                {t('register.haveAccount')}{' '}
                <Link
                    href={route('login')}
                    className="font-medium text-foreground underline-offset-4 hover:underline"
                >
                    {t('signIn')}
                </Link>
            </p>
        </RegistrationShell>
    );
}
