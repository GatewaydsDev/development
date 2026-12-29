import InputError from '@/Components/InputError';
import { Button } from '@/Components/ui/button';
import SystemUseNotice from '@/Components/SystemUseNotice';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { MailIcon, ShieldCheckIcon, SmartphoneIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

type Channel = {
    id: 'sms' | 'email';
    label: string;
    masked: string;
};

export default function TwoFactor({
    channels,
    channel,
    masked,
    resendIn,
    status,
    securityNotice,
}: {
    channels: Channel[];
    channel: 'sms' | 'email';
    masked: string;
    resendIn: number;
    status?: string;
    securityNotice?: string;
}) {
    const { t } = useTranslation('auth');
    const form = useForm({ code: '' });
    const sender = useForm({ channel });
    const [wait, setWait] = useState(resendIn);
    const codeInput = useRef<HTMLInputElement>(null);
    const selected = channels.find((item) => item.id === channel) ?? channels[0];
    const only = channels.length < 2;

    useEffect(() => {
        setWait(resendIn);
    }, [resendIn, channel]);

    useEffect(() => {
        codeInput.current?.focus();
    }, [channel, status, form.errors.code]);

    useEffect(() => {
        if (wait <= 0) {
            return;
        }

        const timer = window.setTimeout(() => setWait((current) => current - 1), 1000);

        return () => window.clearTimeout(timer);
    }, [wait]);

    const choose = (next: Channel['id']) => {
        if (next === channel || sender.processing) {
            return;
        }

        sender.setData('channel', next);
        sender.post(route('two-factor.send'), { preserveScroll: true });
    };

    const resend = () => {
        if (wait > 0 || sender.processing) {
            return;
        }

        sender.post(route('two-factor.send'), { preserveScroll: true });
    };

    return (
        <PublicLayout>
            <Head title={t('twoFactor.title')} />

            <section className="relative overflow-hidden border-b border-border bg-background">
                <div className="absolute inset-0 bg-[radial-gradient(circle_at_center,_hsl(var(--primary)/0.14),_transparent_34rem)]" />
                <div className="absolute inset-0 bg-[linear-gradient(rgba(0,0,0,0.045)_1px,_transparent_1px),linear-gradient(90deg,_rgba(0,0,0,0.045)_1px,_transparent_1px)] bg-[size:56px_56px] dark:bg-[linear-gradient(rgba(255,255,255,0.035)_1px,_transparent_1px),linear-gradient(90deg,_rgba(255,255,255,0.035)_1px,_transparent_1px)]" />

                <div className="relative grid min-h-[calc(100vh-5rem)] sm:min-h-[calc(100vh-6rem)] lg:min-h-[calc(100vh-7rem)] lg:grid-cols-[440px_1fr]">
                    <aside className="flex items-center justify-center border-border bg-card/80 px-4 py-12 backdrop-blur sm:px-6 lg:border-r lg:px-10">
                        <div className="w-full max-w-[360px]">
                            <div className="flex flex-col gap-2">
                                <p className="text-sm font-medium text-muted-foreground">{t('twoFactor.eyebrow')}</p>
                                <h1 className="text-2xl font-semibold tracking-tight text-foreground">{t('twoFactor.heading')}</h1>
                                <SystemUseNotice notice={securityNotice} />
                                <p className="text-sm leading-6 text-muted-foreground">
                                    {selected
                                        ? t('twoFactor.sentTo', { masked: selected.masked })
                                        : t('twoFactor.chooseChannel')}
                                </p>
                            </div>

                            {status && (
                                <div className="mt-6 rounded-lg border border-primary/20 bg-primary/10 px-3 py-2 text-sm font-medium text-primary">
                                    {status}
                                </div>
                            )}

                            <div className="mt-6 grid grid-cols-2 gap-2">
                                {(['sms', 'email'] as const).map((id) => {
                                    const option = channels.find((item) => item.id === id);
                                    const active = channel === id && option;
                                    const Icon = id === 'sms' ? SmartphoneIcon : MailIcon;

                                    return (
                                        <button
                                            key={id}
                                            type="button"
                                            disabled={!option || sender.processing}
                                            onClick={() => option && choose(id)}
                                            className={`rounded-xl border px-3 py-3 text-left transition ${
                                                active
                                                    ? 'border-primary bg-primary/10 text-foreground'
                                                    : 'border-border bg-background text-muted-foreground'
                                            } disabled:cursor-not-allowed disabled:opacity-50`}
                                        >
                                            <Icon className="size-4" />
                                            <span className="mt-2 block text-sm font-medium text-foreground">
                                                {id === 'sms' ? t('twoFactor.sms') : t('twoFactor.email')}
                                            </span>
                                            <span className="mt-1 block text-xs">
                                                {option ? option.masked : t('twoFactor.notVerified')}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                            <InputError message={sender.errors.channel} className="mt-2" />
                            {only && (
                                <p className="mt-3 text-xs leading-5 text-muted-foreground">
                                    {channels.some((item) => item.id === 'sms')
                                        ? t('twoFactor.smsOnly')
                                        : t('twoFactor.emailOnly')}
                                </p>
                            )}

                            <form
                                noValidate
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    form.post(route('two-factor.store'), { preserveScroll: true });
                                }}
                                className="mt-6"
                            >
                                <label htmlFor="code" className="text-sm font-medium text-foreground">
                                    {t('twoFactor.codeLabel')}
                                </label>
                                <input
                                    ref={codeInput}
                                    id="code"
                                    name="code"
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    autoFocus
                                    maxLength={6}
                                    value={form.data.code}
                                    onChange={(event) => form.setData('code', event.target.value.replace(/\D/g, '').slice(0, 6))}
                                    className="mt-2 block h-14 w-full rounded-xl border border-border bg-background text-center text-2xl font-semibold tracking-[0.4em] text-foreground focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring"
                                />
                                <InputError message={form.errors.code} className="mt-2" />

                                <Button className="mt-4 h-10 w-full" disabled={form.processing || form.data.code.length !== 6}>
                                    {t('continue')}
                                </Button>
                            </form>

                            <div className="mt-4 flex items-center justify-between text-sm">
                                <button
                                    type="button"
                                    onClick={resend}
                                    disabled={wait > 0 || sender.processing}
                                    className="font-medium text-foreground underline-offset-4 hover:underline disabled:cursor-not-allowed disabled:text-muted-foreground disabled:no-underline"
                                >
                                    {wait > 0 ? t('twoFactor.resendIn', { count: wait }) : t('twoFactor.resend')}
                                </button>
                                <Link href={route('login')} className="text-muted-foreground underline-offset-4 hover:text-foreground hover:underline">
                                    {t('backToSignIn')}
                                </Link>
                            </div>
                        </div>
                    </aside>

                    <div className="hidden items-center justify-center lg:flex">
                        <div className="max-w-md px-10 text-center">
                            <div className="mx-auto flex size-16 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                <ShieldCheckIcon className="size-8" />
                            </div>
                            <h2 className="mt-6 text-3xl font-semibold tracking-tight text-foreground">{t('twoFactor.sideTitle')}</h2>
                            <p className="mt-3 text-sm leading-6 text-muted-foreground">
                                {t('twoFactor.expires')} {masked ? t('twoFactor.sentMasked', { masked }) : t('twoFactor.chooseWhenBoth')}
                            </p>
                        </div>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
