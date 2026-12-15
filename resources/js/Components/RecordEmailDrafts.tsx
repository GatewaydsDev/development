import PaymentChangeWarning from '@/Components/PaymentChangeWarning';
import { Button } from '@/Components/ui/button';
import { router } from '@inertiajs/react';
import { CopyIcon, MailIcon } from 'lucide-react';
import { FormEvent, useState } from 'react';

const TEMPLATES = [
    { id: 'supplier_rfq', label: 'Supplier RFQ' },
    { id: 'rfq_follow_up', label: 'RFQ follow-up' },
    { id: 'project_proposal', label: 'Project proposal' },
    { id: 'proposal_follow_up', label: 'Proposal follow-up' },
] as const;

type Draft = { subject: string; body: string };

function csrfToken(): string {
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length) ?? '',
    );
}

export default function RecordEmailDrafts({
    recordType,
    recordId,
}: {
    recordType: 'project' | 'quotation' | 'bid';
    recordId: string;
}) {
    const [template, setTemplate] = useState<(typeof TEMPLATES)[number]['id']>('supplier_rfq');
    const [draft, setDraft] = useState<Draft | null>(null);
    const [error, setError] = useState('');
    const [copied, setCopied] = useState(false);
    const [busy, setBusy] = useState(false);

    async function onSubmit(event: FormEvent) {
        event.preventDefault();
        setBusy(true);
        setError('');
        setCopied(false);

        try {
            const response = await fetch(route('admin.proposal-emails.store'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ template, record_type: recordType, record_id: recordId }),
            });
            const payload = (await response.json().catch(() => null)) as Draft & { message?: string } | null;

            if (!response.ok || !payload?.subject || !payload.body) {
                setError(payload?.message || 'The email draft could not be prepared.');
                setDraft(null);

                return;
            }

            setDraft({ subject: payload.subject, body: payload.body });
        } catch {
            setError('The email draft could not be prepared.');
        } finally {
            setBusy(false);
        }
    }

    async function copy() {
        if (!draft) {
            return;
        }

        const text = `${draft.subject}\n\n${draft.body}`;

        try {
            await navigator.clipboard.writeText(text);
        } catch {
            return;
        }

        setCopied(true);
    }

    function openMailbox() {
        if (!draft) {
            return;
        }

        sessionStorage.setItem('gateway-mail-draft', JSON.stringify(draft));
        router.visit(route('mailbox.index', { compose: 1 }));
    }

    const mailto = draft
        ? `mailto:?subject=${encodeURIComponent(draft.subject)}&body=${encodeURIComponent(draft.body)}`
        : '';

    return (
        <section className="rounded-xl border border-border bg-card p-4">
            <h3 className="text-sm font-semibold text-foreground">RFQ and proposal email</h3>
            <p className="mt-1 text-sm text-muted-foreground">
                Prepare a standard draft from this record. Copy it, open a mail draft, or continue in the workspace mailbox.
            </p>
            <form onSubmit={onSubmit} className="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end">
                <label className="min-w-0 flex-1 text-sm">
                    <span className="mb-1 block text-muted-foreground">Template</span>
                    <select
                        value={template}
                        onChange={(event) => setTemplate(event.target.value as (typeof TEMPLATES)[number]['id'])}
                        className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
                    >
                        {TEMPLATES.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.label}
                            </option>
                        ))}
                    </select>
                </label>
                <Button type="submit" disabled={busy} className="bg-emerald-700 text-white hover:bg-emerald-800">
                    {busy ? 'Preparing' : 'Prepare draft'}
                </Button>
            </form>
            {error ? <p className="mt-3 text-sm text-destructive">{error}</p> : null}
            {draft ? (
                <div className="mt-4 space-y-3">
                    <PaymentChangeWarning />
                    <label className="block text-sm">
                        <span className="mb-1 block text-muted-foreground">Subject</span>
                        <input readOnly value={draft.subject} className="h-11 w-full rounded-md border border-input bg-muted/40 px-3 text-sm" />
                    </label>
                    <label className="block text-sm">
                        <span className="mb-1 block text-muted-foreground">Message</span>
                        <textarea readOnly value={draft.body} rows={12} className="w-full rounded-md border border-input bg-muted/40 px-3 py-2 text-sm" />
                    </label>
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" variant="outline" onClick={() => void copy()}>
                            <CopyIcon className="size-4" />
                            {copied ? 'Copied' : 'Copy'}
                        </Button>
                        <Button type="button" variant="outline" asChild>
                            <a href={mailto}>
                                <MailIcon className="size-4" />
                                Open mail draft
                            </a>
                        </Button>
                        <Button type="button" variant="outline" onClick={openMailbox}>
                            Open workspace mailbox
                        </Button>
                    </div>
                </div>
            ) : null}
        </section>
    );
}
