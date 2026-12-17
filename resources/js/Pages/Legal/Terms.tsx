import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';

export default function Terms({
    title,
    company,
    intro,
    smsHeading,
    smsTerms,
}: {
    title: string;
    company: string;
    intro: string;
    smsHeading: string;
    smsTerms: string[];
}) {
    return (
        <PublicLayout>
            <Head title={title}>
                <meta head-key="robots" name="robots" content="index, follow" />
                <meta
                    head-key="description"
                    name="description"
                    content={`${company} terms and conditions, including SMS terms for one-time two-factor authentication login codes.`}
                />
            </Head>

            <article className="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6 sm:py-16">
                <p className="text-sm font-medium text-muted-foreground">{company}</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                    {title}
                </h1>
                <p className="mt-6 text-sm leading-7 text-muted-foreground">{intro}</p>

                <section className="mt-8 rounded-xl border border-border bg-card px-4 py-5">
                    <h2 className="text-lg font-semibold text-foreground">{smsHeading}</h2>
                    <ul className="mt-4 space-y-3 text-sm leading-7 text-foreground">
                        {smsTerms.map((term) => (
                            <li key={term}>{term}</li>
                        ))}
                    </ul>
                    <p className="mt-4 text-sm leading-7 text-muted-foreground">
                        <Link href="/privacy-policy" className="font-medium text-foreground underline-offset-4 hover:underline">
                            Privacy Policy
                        </Link>
                        {' · '}
                        <Link href="/terms-and-conditions" className="font-medium text-foreground underline-offset-4 hover:underline">
                            Terms & Conditions
                        </Link>
                    </p>
                </section>
            </article>
        </PublicLayout>
    );
}
