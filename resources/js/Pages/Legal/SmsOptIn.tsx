import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';

export default function SmsOptIn({
    title,
    company,
    imageUrl,
}: {
    title: string;
    company: string;
    imageUrl: string;
}) {
    return (
        <PublicLayout>
            <Head title={title}>
                <meta head-key="robots" name="robots" content="index, follow" />
                <meta
                    head-key="description"
                    name="description"
                    content={`${company} SMS two-factor authentication enrollment screen, including the mobile number field, consent checkbox, and STOP/HELP disclosure.`}
                />
            </Head>

            <article className="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6 sm:py-16">
                <p className="text-sm font-medium text-muted-foreground">{company}</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                    {title}
                </h1>
                <p className="mt-6 text-sm leading-7 text-muted-foreground">
                    This public page shows the Gateway Door Systems LLC account security screen where a signed-in user enrolls in SMS two-factor authentication. The screen includes the mobile number field, the unchecked SMS consent checkbox, and the STOP, HELP, and message-and-data-rates disclosure.
                </p>
                <figure className="mt-8 overflow-hidden rounded-xl border border-border bg-card">
                    <a href={imageUrl} target="_blank" rel="noreferrer" aria-label="Open full-size enrollment screenshot">
                        <img
                            src={imageUrl}
                            alt="Gateway Door Systems LLC SMS two-factor enrollment screen with mobile number, consent checkbox, and STOP HELP disclosure"
                            width={1580}
                            height={1680}
                            className="h-auto w-full"
                        />
                    </a>
                    <figcaption className="border-t border-border px-4 py-3 text-sm text-muted-foreground">
                        Open the image for the full-size enrollment screenshot.
                    </figcaption>
                </figure>
                <p className="mt-6 text-sm leading-7 text-muted-foreground">
                    <Link href="/privacy-policy" className="font-medium text-foreground underline-offset-4 hover:underline">
                        Privacy Policy
                    </Link>
                    {' · '}
                    <Link href="/terms-and-conditions" className="font-medium text-foreground underline-offset-4 hover:underline">
                        Terms & Conditions
                    </Link>
                </p>
            </article>
        </PublicLayout>
    );
}
