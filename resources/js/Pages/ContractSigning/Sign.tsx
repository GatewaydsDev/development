import SignaturePad from '@/Components/SignaturePad';
import { Button } from '@/Components/ui/button';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Term = {
    label: string;
    amount: string;
    due_on: string;
    automatic: boolean;
};

type Signing = {
    title: string;
    conditions: string;
    payment_terms: Term[];
    status: string;
    status_label: string;
    job_label: string;
    customer?: string | null;
    signed_at?: string | null;
    signer_name?: string | null;
    signature?: string | null;
};

type Props = {
    company: string;
    signing: Signing;
    submitUrl: string;
};

export default function Sign({ company, signing, submitUrl }: Props) {
    const form = useForm({ signer_name: '', signature: '' });
    const signed = signing.status === 'signed';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(submitUrl, { preserveScroll: true });
    };

    return (
        <div className="min-h-screen bg-background text-foreground">
            <Head title={signing.title} />
            <header className="border-b">
                <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-4 sm:px-6">
                    <p className="text-sm font-medium text-emerald-700 dark:text-emerald-300">{company}</p>
                    <p className="text-sm text-muted-foreground">{signing.status_label}</p>
                </div>
            </header>
            <main className="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6 sm:py-8">
                <div>
                    <p className="text-sm text-muted-foreground">{[signing.job_label, signing.customer].filter(Boolean).join(' · ')}</p>
                    <h1 className="mt-1 text-2xl font-semibold text-emerald-700 dark:text-emerald-300">{signing.title}</h1>
                </div>
                <section className="rounded-lg border p-4 sm:p-6">
                    <h2 className="text-lg font-semibold">Payment terms</h2>
                    <ul className="mt-3 divide-y overflow-hidden rounded-md border">
                        {signing.payment_terms.map((term) => (
                            <li key={`${term.label}-${term.due_on}`} className="flex items-start justify-between gap-4 px-4 py-3 text-base">
                                <span>
                                    <span className="font-medium">{term.label}</span>
                                    <span className="block text-sm text-muted-foreground">Due {term.due_on}{term.automatic ? ' · charged automatically on the due date' : ''}</span>
                                </span>
                                <span className="tabular-nums">${term.amount}</span>
                            </li>
                        ))}
                    </ul>
                </section>
                <section className="rounded-lg border p-4 sm:p-6">
                    <h2 className="text-lg font-semibold">Terms and conditions</h2>
                    <p className="mt-3 whitespace-pre-wrap text-base leading-7">{signing.conditions}</p>
                </section>
                {signed ? (
                    <section className="rounded-lg border p-4 sm:p-6">
                        <h2 className="text-lg font-semibold">Signed</h2>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {signing.signer_name}{signing.signed_at ? ` · ${signing.signed_at}` : ''}
                        </p>
                        {signing.signature ? <img src={signing.signature} alt={`Signature of ${signing.signer_name ?? 'the signer'}`} className="mt-3 h-28 rounded-md border bg-white" /> : null}
                    </section>
                ) : (
                    <form onSubmit={submit} className="rounded-lg border p-4 sm:p-6">
                        <h2 className="text-lg font-semibold">Sign</h2>
                        <p className="mt-1 text-sm text-muted-foreground">Signing confirms the payment terms and the terms and conditions above.</p>
                        <label htmlFor="signer-name" className="mt-4 block text-sm font-medium">Full name</label>
                        <input id="signer-name" className="mt-1 h-12 w-full rounded-md border border-input bg-background px-3 text-base" value={form.data.signer_name} onChange={(event) => form.setData('signer_name', event.target.value)} />
                        {form.errors.signer_name ? <p className="mt-2 text-sm text-rose-600">{form.errors.signer_name}</p> : null}
                        <p className="mt-4 text-sm font-medium">Signature</p>
                        <SignaturePad className="mt-1 h-40 w-full rounded-md border bg-white" onChange={(value) => form.setData('signature', value ?? '')} />
                        {form.errors.signature ? <p className="mt-2 text-sm text-rose-600">{form.errors.signature}</p> : null}
                        <Button type="submit" className="mt-4 w-full sm:w-auto" disabled={form.processing || form.data.signer_name.trim() === '' || form.data.signature === ''}>
                            {form.processing ? 'Signing…' : 'Sign contract'}
                        </Button>
                    </form>
                )}
            </main>
        </div>
    );
}
