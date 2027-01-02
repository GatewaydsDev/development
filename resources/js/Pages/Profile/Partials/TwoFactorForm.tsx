import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PhoneInput from '@/Components/PhoneInput';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import { Transition } from '@headlessui/react';
import { Link, useForm } from '@inertiajs/react';
import { ShieldCheckIcon } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

type TwoFactorSettings = {
    enabled: boolean;
    channel: 'sms' | 'email' | null;
    phoneMasked: string | null;
    emailMasked: string | null;
    emailAvailable: boolean;
    phoneVerified: boolean;
    required?: boolean;
};

export default function TwoFactorForm({
    twoFactor,
    status,
    smsProcess,
    className = '',
}: {
    twoFactor: TwoFactorSettings;
    status?: string;
    smsProcess?: string | null;
    className?: string;
}) {
    const phone = useForm({ phone: '', sms_consent: false });
    const code = useForm({ code: '' });
    const preferredChannel = (twoFactor.channel ?? (twoFactor.phoneVerified ? 'sms' : 'email')) as 'sms' | 'email';
    const settings = useForm({
        enabled: twoFactor.enabled,
        channel: preferredChannel,
    });
    const { t: tLegal } = useTranslation('legal');
    const [wait, setWait] = useState(0);

    useEffect(() => {
        settings.setData({
            enabled: twoFactor.enabled,
            channel: preferredChannel,
        });
    }, [preferredChannel, twoFactor.enabled]);

    useEffect(() => {
        if (wait <= 0) {
            return;
        }

        const timer = window.setTimeout(() => setWait((current) => current - 1), 1000);

        return () => window.clearTimeout(timer);
    }, [wait]);

    const sendPhone: FormEventHandler = (event) => {
        event.preventDefault();
        phone.post(route('profile.two-factor.phone'), {
            preserveScroll: true,
            onSuccess: () => {
                setWait(60);
                phone.setData('sms_consent', false);
            },
        });
    };

    const confirmPhone: FormEventHandler = (event) => {
        event.preventDefault();
        code.post(route('profile.two-factor.phone.confirm'), {
            preserveScroll: true,
            onSuccess: () => code.reset('code'),
        });
    };

    const save = (enabled: boolean, channel: 'sms' | 'email' = settings.data.channel) => {
        settings.setData({ enabled, channel });
        settings.transform(() => ({
            channel,
            enabled,
        }));
        settings.put(route('profile.two-factor.update'), { preserveScroll: true });
    };

    const chooseChannel = (channel: 'sms' | 'email') => {
        settings.setData('channel', channel);

        if (twoFactor.enabled) {
            save(true, channel);
        }
    };

    const saveOn: FormEventHandler = (event) => {
        event.preventDefault();
        save(true);
    };

    return (
        <section className={className}>
            <header className="flex items-start gap-3">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-teal-600/10 text-teal-700 dark:text-teal-300">
                    <ShieldCheckIcon className="size-5" />
                </span>
                <div>
                    <h2 className="text-lg font-medium text-foreground">Sign-in codes</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        After the password is correct, Gateway sends a 6-digit code by text or email. You choose which one at sign-in when both are verified.
                        {twoFactor.required ? ' Super Admin and Administrator accounts keep this on.' : ''}
                    </p>
                </div>
            </header>

            {status && (
                <div className="mt-4 rounded-lg border border-teal-200 bg-white/70 px-3 py-2 text-sm text-teal-800 dark:border-teal-900 dark:bg-teal-950/40 dark:text-teal-200">
                    {status}
                </div>
            )}

            <form onSubmit={sendPhone} className="mt-6 space-y-3">
                <div>
                    <InputLabel htmlFor="two-factor-phone" value="Mobile number" />
                    <PhoneInput
                        id="two-factor-phone"
                        country="US"
                        value={phone.data.phone}
                        onValueChange={(value) => phone.setData('phone', value)}
                        className="mt-1 block w-full"
                        placeholder="(570) 555-0199"
                        autoComplete="tel-national"
                    />
                    <p className="mt-1 text-xs text-muted-foreground">
                        {twoFactor.phoneVerified
                            ? `Verified number ending ${twoFactor.phoneMasked}.`
                            : 'A text code confirms this number before it can be used to sign in.'}
                    </p>
                    <InputError message={phone.errors.phone} className="mt-2" />
                </div>
                <label className="flex items-start gap-3 rounded-xl border border-border bg-background px-3 py-3">
                    <input
                        id="sms-consent"
                        type="checkbox"
                        checked={phone.data.sms_consent}
                        onChange={(event) => phone.setData('sms_consent', event.target.checked)}
                        className="mt-1 size-4 rounded border-border"
                    />
                    <span className="text-sm leading-6 text-foreground">
                        I agree to receive one-time two-factor authentication (2FA) login verification codes by text from Gateway Door Systems LLC. This choice is only for those sign-in codes.
                    </span>
                </label>
                <InputError message={phone.errors.sms_consent} />
                <div className="grid gap-3 lg:grid-cols-2">
                    <div className="rounded-xl border border-border bg-background px-3 py-3 text-xs leading-5 text-muted-foreground">
                        <p>Gateway Door Systems LLC sends one-time two-factor authentication (2FA) login verification codes.</p>
                        <p className="mt-1">Message frequency varies based on login activity.</p>
                        <p className="mt-1">Message and data rates may apply.</p>
                        <p className="mt-1">Reply STOP to opt out or HELP for help.</p>
                        <p className="mt-2">
                            <Link href="/privacy-policy" className="font-medium text-foreground underline-offset-4 hover:underline">{tLegal('privacyPolicy')}</Link>
                            {' · '}
                            <Link href="/terms-and-conditions" className="font-medium text-foreground underline-offset-4 hover:underline">{tLegal('termsAndConditions')}</Link>
                        </p>
                        <p className="mt-2 text-foreground">
                            Message preview: Gateway Door Systems LLC sign-in code: 123456. It expires in 10 minutes. Reply STOP to opt out, HELP for help.
                        </p>
                    </div>
                    <div>
                        <InputLabel htmlFor="sms-process-log" value="Twilio send steps" />
                        <textarea
                            id="sms-process-log"
                            readOnly
                            disabled
                            rows={10}
                            value={smsProcess?.trim() ? smsProcess : 'Send a verification code to see each step of the Twilio connection and text delivery.'}
                            className="mt-1 block min-h-40 w-full resize-y rounded-md border border-border bg-muted/40 px-3 py-2 font-mono text-xs leading-5 text-foreground disabled:cursor-default disabled:opacity-100"
                        />
                    </div>
                </div>
                <PrimaryButton disabled={phone.processing || wait > 0 || !phone.data.sms_consent}>
                    {wait > 0 ? `Send again in ${wait}s` : twoFactor.phoneVerified ? 'Send a new code' : 'Send verification code'}
                </PrimaryButton>
                <Transition
                    show={phone.recentlySuccessful}
                    enter="transition ease-in-out"
                    enterFrom="opacity-0"
                    leave="transition ease-in-out"
                    leaveTo="opacity-0"
                >
                    <p className="rounded-lg border border-teal-200 bg-white/70 px-3 py-2 text-sm text-teal-800 dark:border-teal-900 dark:bg-teal-950/40 dark:text-teal-200">
                        Gateway Door Systems LLC sent a one-time sign-in code. Reply STOP to opt out or HELP for help. Message and data rates may apply.
                    </p>
                </Transition>
            </form>

            <form onSubmit={confirmPhone} className="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                <div className="grow">
                    <InputLabel htmlFor="two-factor-phone-code" value="Verification code" />
                    <TextInput
                        id="two-factor-phone-code"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        value={code.data.code}
                        onChange={(event) => code.setData('code', event.target.value.replace(/\D/g, '').slice(0, 6))}
                        className="mt-1 block w-full tracking-[0.3em]"
                        placeholder="000000"
                    />
                    <InputError message={code.errors.code} className="mt-2" />
                </div>
                <PrimaryButton disabled={code.processing || code.data.code.length !== 6}>Confirm number</PrimaryButton>
            </form>

            <form onSubmit={saveOn} className="mt-8 space-y-4 border-t border-teal-200/80 pt-6 dark:border-teal-900">
                <fieldset className="space-y-2">
                    <legend className="text-sm font-medium text-foreground">Preferred code</legend>
                    <label className={`flex items-start gap-3 rounded-xl border px-3 py-3 ${settings.data.channel === 'sms' ? 'border-teal-600 bg-white/80 dark:bg-teal-950/40' : 'border-transparent bg-white/40 dark:bg-black/10'} ${twoFactor.phoneVerified ? '' : 'opacity-60'}`}>
                        <input
                            type="radio"
                            name="channel"
                            value="sms"
                            checked={settings.data.channel === 'sms'}
                            disabled={!twoFactor.phoneVerified}
                            onChange={() => chooseChannel('sms')}
                            className="mt-1"
                        />
                        <span>
                            <span className="block text-sm font-medium text-foreground">Text message</span>
                            <span className="block text-xs text-muted-foreground">
                                {twoFactor.phoneVerified ? twoFactor.phoneMasked : 'Verify a mobile number first.'}
                            </span>
                        </span>
                    </label>
                    <label className={`flex items-start gap-3 rounded-xl border px-3 py-3 ${settings.data.channel === 'email' ? 'border-teal-600 bg-white/80 dark:bg-teal-950/40' : 'border-transparent bg-white/40 dark:bg-black/10'} ${twoFactor.emailAvailable ? '' : 'opacity-60'}`}>
                        <input
                            type="radio"
                            name="channel"
                            value="email"
                            checked={settings.data.channel === 'email'}
                            disabled={!twoFactor.emailAvailable}
                            onChange={() => chooseChannel('email')}
                            className="mt-1"
                        />
                        <span>
                            <span className="block text-sm font-medium text-foreground">Email</span>
                            <span className="block text-xs text-muted-foreground">
                                {twoFactor.emailAvailable ? twoFactor.emailMasked : 'This account needs an email address first.'}
                            </span>
                        </span>
                    </label>
                    <InputError message={settings.errors.channel} className="mt-2" />
                </fieldset>

                <div className="flex flex-wrap items-center gap-3">
                    <PrimaryButton disabled={settings.processing}>{twoFactor.enabled ? 'Save' : 'Turn on'}</PrimaryButton>
                    {twoFactor.enabled && (
                        <button
                            type="button"
                            className="text-sm font-medium text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                            onClick={() => save(false)}
                        >
                            Turn off
                        </button>
                    )}
                    <Transition
                        show={settings.recentlySuccessful}
                        enter="transition ease-in-out"
                        enterFrom="opacity-0"
                        leave="transition ease-in-out"
                        leaveTo="opacity-0"
                    >
                        <p className="text-sm text-muted-foreground">Saved.</p>
                    </Transition>
                </div>
                <p className="text-xs text-muted-foreground">
                    {twoFactor.enabled
                        ? `Sign-in codes are on. The usual choice is ${twoFactor.channel === 'sms' ? 'text' : 'email'}.`
                        : 'Sign-in codes are off. The password alone opens the account.'}
                </p>
            </form>
        </section>
    );
}
