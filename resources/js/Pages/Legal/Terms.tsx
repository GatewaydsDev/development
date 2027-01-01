import PublicLayout from '@/Layouts/PublicLayout';
import { publicHref } from '@/lib/publicLocale';
import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';

export default function Terms({
    company,
}: {
    title: string;
    company: string;
    intro: string;
    smsHeading: string;
    smsTerms: string[];
    privacyUrl: string;
    termsUrl: string;
}) {
    const { t } = useTranslation('legal');
    const smsTerms = t('terms.smsTerms', { returnObjects: true }) as string[];

    return (
        <PublicLayout>
            <Head title={t('terms.title')}>
                <meta head-key="robots" name="robots" content="index, follow" />
                <meta
                    head-key="description"
                    name="description"
                    content={t('terms.metaDescription', { company })}
                />
            </Head>

            <article className="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6 sm:py-16">
                <p className="text-sm font-medium text-muted-foreground">{company}</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                    {t('terms.title')}
                </h1>
                <p className="mt-6 text-sm leading-7 text-muted-foreground">{t('terms.intro', { company })}</p>

                <section className="mt-8 rounded-xl border border-border bg-card px-4 py-5">
                    <h2 className="text-lg font-semibold text-foreground">{t('terms.smsHeading')}</h2>
                    <ul className="mt-4 space-y-3 text-sm leading-7 text-foreground">
                        {smsTerms.map((term) => (
                            <li key={term}>{term}</li>
                        ))}
                    </ul>
                    <p className="mt-4 text-sm leading-7 text-muted-foreground">
                        <Link href={publicHref('/privacy-policy')} className="font-medium text-foreground underline-offset-4 hover:underline">
                            {t('privacyPolicy')}
                        </Link>
                        {' · '}
                        <Link href={publicHref('/terms-and-conditions')} className="font-medium text-foreground underline-offset-4 hover:underline">
                            {t('termsAndConditions')}
                        </Link>
                    </p>
                </section>
            </article>
        </PublicLayout>
    );
}
