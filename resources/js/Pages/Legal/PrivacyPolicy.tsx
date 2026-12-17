import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';

type Section = {
    heading: string;
    body: string;
};

export default function PrivacyPolicy({
    title,
    company,
    smsStatement,
    sections,
}: {
    title: string;
    company: string;
    smsStatement: string;
    sections: Section[];
}) {
    return (
        <PublicLayout>
            <Head title={title}>
                <meta head-key="robots" name="robots" content="index, follow" />
                <meta
                    head-key="description"
                    name="description"
                    content={`${company} privacy policy, including mobile numbers used for two-factor authentication sign-in codes.`}
                />
            </Head>

            <article className="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6 sm:py-16">
                <p className="text-sm font-medium text-muted-foreground">{company}</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                    {title}
                </h1>
                <div className="mt-8 space-y-8">
                    {sections.map((section) => (
                        <section key={section.heading}>
                            <h2 className="text-lg font-semibold text-foreground">{section.heading}</h2>
                            <p className="mt-2 text-sm leading-7 text-muted-foreground">{section.body}</p>
                        </section>
                    ))}
                    <section className="rounded-xl border border-border bg-card px-4 py-4">
                        <h2 className="text-lg font-semibold text-foreground">SMS opt-in data</h2>
                        <p className="mt-2 text-sm leading-7 text-foreground">{smsStatement}</p>
                    </section>
                </div>
                <p className="mt-8 text-sm text-muted-foreground">
                    <Link href="/terms-and-conditions" className="font-medium text-foreground underline-offset-4 hover:underline">
                        Terms & Conditions
                    </Link>
                </p>
            </article>
        </PublicLayout>
    );
}
