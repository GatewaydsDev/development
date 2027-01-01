import FieldAlert from '@/Components/FieldAlert';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PhoneInput from '@/Components/PhoneInput';
import RobotClickChallenge from '@/Components/RobotClickChallenge';
import TextInput from '@/Components/TextInput';
import TurnstileWidget from '@/Components/TurnstileWidget';
import { Button } from '@/Components/ui/button';
import PublicLayout from '@/Layouts/PublicLayout';
import { type PageProps } from '@/types';
import { zodResolver } from '@hookform/resolvers/zod';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CheckCircle2Icon, LoaderCircleIcon } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Controller, useForm } from 'react-hook-form';
import { useTranslation } from 'react-i18next';
import { z } from 'zod';

const inquiryTypes = [
    'General Inquiry',
    'Registration / Portal Access',
    'Request a Quote',
    'Project Review',
] as const;

type InquiryType = (typeof inquiryTypes)[number];

type ContactPageProps = {
    canonicalUrl: string;
    inquiryType?: string | null;
};

type ContactPageForm = {
    name: string;
    organization: string;
    email: string;
    phone_number: string;
    inquiry_type: string;
    message: string;
    source_url: string;
    website: string;
    challenge_token: string;
    challenge_answer: string;
    'cf-turnstile-response': string;
};

export default function Contact({ canonicalUrl, inquiryType }: ContactPageProps) {
    const { t } = useTranslation('common');
    const { t: tAuth } = useTranslation('auth');
    const { contactGuard, robotChallenge, turnstileSiteKey } =
        usePage<PageProps>().props;
    const [processing, setProcessing] = useState(false);
    const [submitted, setSubmitted] = useState(false);
    const [formError, setFormError] = useState('');
    const [captchaReset, setCaptchaReset] = useState(0);
    const defaultInquiry = inquiryTypes.includes(inquiryType as InquiryType)
        ? (inquiryType as InquiryType)
        : '';
    const schema = useMemo(
        () =>
            z.object({
                name: z.string().trim().min(1, t('contactPage.validation.name')),
                organization: z.string().trim().max(255),
                email: z
                    .string()
                    .trim()
                    .email(t('contactPage.validation.email')),
                phone_number: z.string().trim().max(50),
                inquiry_type: z
                    .string()
                    .refine(
                        (value) =>
                            (inquiryTypes as readonly string[]).includes(value),
                        { message: t('contactPage.validation.inquiryType') },
                    ),
                message: z
                    .string()
                    .trim()
                    .min(1, t('contactPage.validation.message'))
                    .max(5000, t('contactPage.validation.messageMax')),
                source_url: z.string(),
                website: z.string().max(0),
                challenge_token: z.string(),
                challenge_answer: robotChallenge
                    ? z
                          .string()
                          .trim()
                          .min(1, tAuth('robotCheckDefault'))
                    : z.string(),
                'cf-turnstile-response': turnstileSiteKey
                    ? z
                          .string()
                          .trim()
                          .min(1, tAuth('robotCheck'))
                    : z.string(),
            }),
        [robotChallenge, t, tAuth, turnstileSiteKey],
    );
    const {
        control,
        register,
        handleSubmit,
        reset,
        setError,
        setValue,
        watch,
        formState: { errors },
    } = useForm<ContactPageForm>({
        resolver: zodResolver(schema),
        defaultValues: {
            name: '',
            organization: '',
            email: '',
            phone_number: '',
            inquiry_type: defaultInquiry,
            message: '',
            source_url: '',
            website: '',
            challenge_token: robotChallenge?.token ?? '',
            challenge_answer: '',
            'cf-turnstile-response': '',
        },
        mode: 'onChange',
    });
    const challengeAnswer = watch('challenge_answer');
    const captchaError =
        errors.challenge_answer?.message ||
        errors['cf-turnstile-response']?.message;

    useEffect(() => {
        setValue('challenge_token', robotChallenge?.token ?? '');
        setValue('challenge_answer', '');
        setCaptchaReset((current) => current + 1);
    }, [robotChallenge?.token, setValue]);

    const submit = (values: ContactPageForm) => {
        setFormError('');
        router.post(
            route('contact.store'),
            {
                ...values,
                source_url: window.location.href,
                contact_guard: contactGuard ?? '',
                challenge_token: robotChallenge?.token ?? values.challenge_token,
            },
            {
                preserveScroll: true,
                onBefore: () => setProcessing(true),
                onError: (serverErrors) => {
                    setFormError(
                        serverErrors.captcha
                            ? String(serverErrors.captcha)
                            : t('contactPage.error'),
                    );
                    Object.entries(serverErrors).forEach(([field, message]) => {
                        if (field in values) {
                            setError(field as keyof ContactPageForm, {
                                type: 'server',
                                message: String(message),
                            });
                        }
                    });
                    if (serverErrors.captcha) {
                        setError('challenge_answer', {
                            type: 'server',
                            message: String(serverErrors.captcha),
                        });
                    }
                    setCaptchaReset((current) => current + 1);
                },
                onSuccess: () => {
                    reset({
                        name: '',
                        organization: '',
                        email: '',
                        phone_number: '',
                        inquiry_type: defaultInquiry,
                        message: '',
                        source_url: '',
                        website: '',
                        challenge_token: robotChallenge?.token ?? '',
                        challenge_answer: '',
                        'cf-turnstile-response': '',
                    });
                    setSubmitted(true);
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    const inputClassName =
        'h-11 w-full border-border bg-background px-3 text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring dark:bg-input/30';

    return (
        <PublicLayout>
            <Head title={t('contactPage.title')}>
                <meta head-key="robots" name="robots" content="index, follow" />
                <meta
                    head-key="description"
                    name="description"
                    content={t('contactPage.metaDescription')}
                />
                <link head-key="canonical" rel="canonical" href={canonicalUrl} />
            </Head>

            <section className="border-b border-border bg-background">
                <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6 sm:py-16">
                    <p className="text-sm font-medium text-[var(--public-accent)]">
                        {t('contactPage.eyebrow')}
                    </p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                        {t('contactPage.heading')}
                    </h1>
                    <p className="mt-4 text-base leading-7 text-muted-foreground">
                        {t('contactPage.description')}
                    </p>
                    <p className="mt-3 text-sm text-muted-foreground">
                        {t('contactPage.portalHint')}{' '}
                        <Link
                            href="/login"
                            className="font-medium text-foreground underline-offset-4 hover:underline"
                        >
                            {t('contactPage.portalLink')}
                        </Link>
                    </p>

                    {submitted ? (
                        <div
                            role="status"
                            className="mt-8 rounded-2xl border border-emerald-400/30 bg-emerald-500/10 px-5 py-6"
                        >
                            <div className="flex items-start gap-3">
                                <CheckCircle2Icon
                                    className="mt-0.5 size-6 text-[var(--public-accent)]"
                                    aria-hidden="true"
                                />
                                <div>
                                    <h2 className="text-lg font-semibold text-foreground">
                                        {t('contactPage.successTitle')}
                                    </h2>
                                    <p className="mt-2 text-sm leading-6 text-muted-foreground">
                                        {t('contactPage.successDescription')}
                                    </p>
                                </div>
                            </div>
                        </div>
                    ) : (
                        <form
                            className="mt-8 space-y-5 rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
                            onSubmit={handleSubmit(submit)}
                            noValidate
                        >
                            {formError ? (
                                <p
                                    role="alert"
                                    className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive"
                                >
                                    {formError}
                                </p>
                            ) : null}

                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <InputLabel
                                        htmlFor="public-contact-name"
                                        value={t('contactPage.fields.name')}
                                    />
                                    <TextInput
                                        id="public-contact-name"
                                        className={inputClassName}
                                        autoComplete="name"
                                        aria-invalid={Boolean(errors.name)}
                                        {...register('name')}
                                    />
                                    <InputError message={errors.name?.message} />
                                </div>
                                <div className="space-y-2">
                                    <InputLabel
                                        htmlFor="public-contact-organization"
                                        value={t(
                                            'contactPage.fields.organization',
                                        )}
                                    />
                                    <TextInput
                                        id="public-contact-organization"
                                        className={inputClassName}
                                        autoComplete="organization"
                                        {...register('organization')}
                                    />
                                </div>
                            </div>

                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <InputLabel
                                        htmlFor="public-contact-email"
                                        value={t('contactPage.fields.email')}
                                    />
                                    <TextInput
                                        id="public-contact-email"
                                        type="email"
                                        className={inputClassName}
                                        autoComplete="email"
                                        aria-invalid={Boolean(errors.email)}
                                        {...register('email')}
                                    />
                                    <InputError
                                        message={errors.email?.message}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <InputLabel
                                        htmlFor="public-contact-phone"
                                        value={t('contactPage.fields.phone')}
                                    />
                                    <Controller
                                        name="phone_number"
                                        control={control}
                                        render={({ field }) => (
                                            <PhoneInput
                                                id="public-contact-phone"
                                                value={field.value}
                                                className={inputClassName}
                                                onValueChange={field.onChange}
                                            />
                                        )}
                                    />
                                </div>
                            </div>

                            <div className="space-y-2">
                                <InputLabel
                                    htmlFor="public-contact-inquiry"
                                    value={t('contactPage.fields.inquiryType')}
                                />
                                <select
                                    id="public-contact-inquiry"
                                    className="h-11 w-full rounded-md border border-border bg-background px-3 text-foreground shadow-sm focus:border-ring focus:ring-ring dark:bg-input/30"
                                    aria-invalid={Boolean(errors.inquiry_type)}
                                    {...register('inquiry_type')}
                                >
                                    <option value="">
                                        {t(
                                            'contactPage.fields.inquiryTypePlaceholder',
                                        )}
                                    </option>
                                    <option value="General Inquiry">
                                        {t('contactPage.inquiryTypes.general')}
                                    </option>
                                    <option value="Registration / Portal Access">
                                        {t(
                                            'contactPage.inquiryTypes.registration',
                                        )}
                                    </option>
                                    <option value="Request a Quote">
                                        {t('contactPage.inquiryTypes.quote')}
                                    </option>
                                    <option value="Project Review">
                                        {t('contactPage.inquiryTypes.review')}
                                    </option>
                                </select>
                                <InputError
                                    message={errors.inquiry_type?.message}
                                />
                            </div>

                            <div className="space-y-2">
                                <InputLabel
                                    htmlFor="public-contact-message"
                                    value={t('contactPage.fields.message')}
                                />
                                <textarea
                                    id="public-contact-message"
                                    rows={6}
                                    className="w-full rounded-md border border-border bg-background px-3 py-2 text-foreground shadow-sm placeholder:text-muted-foreground focus:border-ring focus:ring-ring dark:bg-input/30"
                                    aria-invalid={Boolean(errors.message)}
                                    {...register('message')}
                                />
                                <InputError message={errors.message?.message} />
                            </div>

                            <div className="hidden" aria-hidden="true">
                                <label htmlFor="public-contact-website">
                                    Website
                                </label>
                                <input
                                    id="public-contact-website"
                                    tabIndex={-1}
                                    autoComplete="off"
                                    {...register('website')}
                                />
                            </div>

                            {turnstileSiteKey ? (
                                <div className="space-y-2">
                                    <TurnstileWidget
                                        siteKey={turnstileSiteKey}
                                        resetKey={captchaReset}
                                        onToken={(token) =>
                                            setValue(
                                                'cf-turnstile-response',
                                                token,
                                                { shouldValidate: true },
                                            )
                                        }
                                    />
                                    <FieldAlert
                                        title={tAuth('robotCheck')}
                                        message={captchaError}
                                    />
                                </div>
                            ) : null}

                            {robotChallenge ? (
                                <RobotClickChallenge
                                    challenge={robotChallenge}
                                    value={challengeAnswer}
                                    error={captchaError}
                                    onChange={(answer) =>
                                        setValue('challenge_answer', answer, {
                                            shouldValidate: true,
                                        })
                                    }
                                />
                            ) : null}

                            <Button
                                type="submit"
                                disabled={processing}
                                className="bg-[var(--public-accent)] text-[var(--public-on-accent)] hover:bg-[var(--public-accent-hover)]"
                            >
                                {processing ? (
                                    <>
                                        <LoaderCircleIcon className="size-4 animate-spin" />
                                        {t('contactPage.submitting')}
                                    </>
                                ) : (
                                    t('contactPage.submit')
                                )}
                            </Button>
                        </form>
                    )}
                </div>
            </section>
        </PublicLayout>
    );
}
