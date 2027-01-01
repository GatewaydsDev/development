import PublicLayout from '@/Layouts/PublicLayout';
import { publicHref } from '@/lib/publicLocale';
import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';

type Section = {
    heading: string;
    body: string;
};

export default function PrivacyPolicy({
    company,
}: {
    title: string;
    company: string;
    smsStatement: string;
    sections: Section[];
}) {
    const { t } = useTranslation('legal');
    const sections = t('privacy.sections', {
        returnObjects: true,
        company,
    }) as Section[];

    return (
        <PublicLayout>
            <Head title={t('privacy.title')}>
                <meta head-key="robots" name="robots" content="index, follow" />
                <meta
                    head-key="description"
                    name="description"
                    content={t('privacy.metaDescription', { company })}
                />
            </Head>

            <article className="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6 sm:py-16">
                <p className="text-sm font-medium text-muted-foreground">{company}</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                    {t('privacy.title')}
                </h1>
                <div className="mt-8 space-y-8">
                    {sections.map((section) => (
                        <section key={section.heading}>
                            <h2 className="text-lg font-semibold text-foreground">{section.heading}</h2>
                            <p className="mt-2 text-sm leading-7 text-muted-foreground">{section.body}</p>
                        </section>
                    ))}
                    <section className="rounded-xl border border-border bg-card px-4 py-4">
                        <h2 className="text-lg font-semibold text-foreground">{t('privacy.smsHeading')}</h2>
                        <p className="mt-2 text-sm leading-7 text-foreground">{t('privacy.smsStatement')}</p>
                    </section>
                </div>
                <p className="mt-8 text-sm text-muted-foreground">
                    <Link href={publicHref('/terms-and-conditions')} className="font-medium text-foreground underline-offset-4 hover:underline">
                        {t('termsAndConditions')}
                    </Link>
                </p>
            </article>
        </PublicLayout>
    );
}
