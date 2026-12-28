import FormSection from '@/Components/ContactDirectory/FormSection';
import { Button } from '@/Components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { PencilIcon, SendIcon } from 'lucide-react';

type Term = {
    label: string;
    amount: string;
    due_on: string;
    automatic: boolean;
};

type Signing = {
    uuid: string;
    title: string;
    recipient_name: string;
    recipient_email: string;
    email_subject?: string | null;
    conditions: string;
    payment_terms: Term[];
    status: string;
    status_label: string;
    job_label: string;
    customer?: string | null;
    sent_at?: string | null;
    signed_at?: string | null;
    signer_name?: string | null;
    signature?: string | null;
};

export default function Show({ signing }: { signing: Signing }) {
    return (
        <AuthenticatedLayout
            stickyTitle={signing.title}
            header={(
                <div>
                    <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:text-sm">
                        <Link href={route('admin.contract-signings.index')} className="hover:text-foreground">Contract signing</Link>
                        <span>/</span>
                        <span className="text-foreground">{signing.title}</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{signing.title}</h2>
                </div>
            )}
        >
            <Head title={signing.title} />
            <div className="py-3 sm:py-6">
                <div className="mx-auto max-w-7xl space-y-3 px-3 sm:px-6 lg:px-8">
                    <FormSection
                        title="Contract"
                        icon={SendIcon}
                        tone="emerald"
                        description={[signing.job_label, signing.customer].filter(Boolean).join(' · ')}
                        action={signing.status !== 'signed' ? (
                            <div className="flex flex-col gap-2 sm:flex-row">
                                <Button asChild variant="outline" className="w-full sm:w-auto">
                                    <Link href={route('admin.contract-signings.edit', signing.uuid)}>
                                        <PencilIcon className="size-4" />
                                        Edit
                                    </Link>
                                </Button>
                                <Button type="button" className="w-full sm:w-auto" onClick={() => router.post(route('admin.contract-signings.send', signing.uuid))}>
                                    <SendIcon className="size-4" />
                                    {signing.status === 'sent' ? 'Send again' : 'Send for signature'}
                                </Button>
                            </div>
                        ) : null}
                    >
                        <p className="text-sm">
                            {signing.status_label}
                            {signing.sent_at ? ` · sent ${signing.sent_at}` : ''}
                            {signing.signed_at ? ` · signed ${signing.signed_at}` : ''}
                        </p>
                        <p className="mt-2 text-sm text-muted-foreground">{signing.recipient_name} · {signing.recipient_email}</p>
                        {signing.email_subject ? <p className="mt-2 text-sm">Email subject: {signing.email_subject}</p> : null}
                        {signing.signer_name ? <p className="mt-2 text-sm">Signed by {signing.signer_name}</p> : null}
                        {signing.signature ? <img src={signing.signature} alt={`Signature of ${signing.signer_name ?? signing.recipient_name}`} className="mt-3 h-24 rounded-md border bg-white" /> : null}
                    </FormSection>
                    <FormSection title="Payment terms" icon={SendIcon} tone="violet" description="Included in the contract the customer signs.">
                        <ul className="divide-y overflow-hidden rounded-md border bg-background">
                            {signing.payment_terms.map((term) => (
                                <li key={`${term.label}-${term.due_on}`} className="flex items-start justify-between gap-4 px-4 py-3">
                                    <div>
                                        <p className="text-base font-medium">{term.label}</p>
                                        <p className="text-sm text-muted-foreground">Due {term.due_on}{term.automatic ? ' · automatic' : ''}</p>
                                    </div>
                                    <p className="text-base tabular-nums">${term.amount}</p>
                                </li>
                            ))}
                        </ul>
                    </FormSection>
                    <FormSection title="Terms and conditions" icon={SendIcon} tone="amber" description="The wording sent with this contract.">
                        <p className="whitespace-pre-wrap text-base leading-7">{signing.conditions}</p>
                    </FormSection>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
