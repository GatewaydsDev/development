import PublicLayout from '@/Layouts/PublicLayout';
import { publicHref } from '@/lib/publicLocale';
import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';

export default function SmsOptIn({
    company,
    imageUrl,
}: {
    title: string;
    company: string;
    imageUrl: string;
    privacyUrl: string;
    termsUrl: string;
}) {
    const { t } = useTranslation('legal');

    return (
        <PublicLayout>
            <Head title={t('smsOptIn.title')}>
                <meta head-key="robots" name="robots" content="index, follow" />
                <meta
                    head-key="description"
                    name="description"
                    content={t('smsOptIn.metaDescription', { company })}
                />
            </Head>

            <article className="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6 sm:py-16">
                <p className="text-sm font-medium text-muted-foreground">{company}</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                    {t('smsOptIn.title')}
                </h1>
                <p className="mt-6 text-sm leading-7 text-muted-foreground">
                    {t('smsOptIn.body')}
                </p>
                <figure className="mt-8 overflow-hidden rounded-xl border border-border bg-card">
                    <a href={imageUrl} target="_blank" rel="noreferrer" aria-label={t('smsOptIn.openImage')}>
                        <img
                            src={imageUrl}
                            alt={t('smsOptIn.imageAlt')}
                            width={1580}
                            height={1680}
                            className="h-auto w-full"
                        />
                    </a>
                    <figcaption className="border-t border-border px-4 py-3 text-sm text-muted-foreground">
                        {t('smsOptIn.caption')}
                    </figcaption>
                </figure>
                <p className="mt-6 text-sm leading-7 text-muted-foreground">
                    <Link href={publicHref('/privacy-policy')} className="font-medium text-foreground underline-offset-4 hover:underline">
                        {t('privacyPolicy')}
                    </Link>
                    {' · '}
                    <Link href={publicHref('/terms-and-conditions')} className="font-medium text-foreground underline-offset-4 hover:underline">
                        {t('termsAndConditions')}
                    </Link>
                </p>
            </article>
        </PublicLayout>
    );
}
