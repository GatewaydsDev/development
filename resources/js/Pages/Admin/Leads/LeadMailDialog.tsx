import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

export type LeadMailKind = 'introduction' | 'follow_up' | 'template';

type Customer = {
    contact: string;
    company: string;
    email: string;
    phone: string;
    job: string;
    city: string;
    project: string;
    project_number: string;
};

type Draft = {
    kind: LeadMailKind;
    from: string;
    to: string;
    cc: string;
    subject: string;
    body: string;
    template_name: string;
    sent_at: string | null;
    customer: Customer;
};

type Props = {
    leadUuid: string;
    kind: LeadMailKind | null;
    templateId?: number | null;
    onClose: () => void;
};

export function leadMailWhen(value?: string | null): string {
    if (!value) {
        return '';
    }

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return date.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
}

export default function LeadMailDialog({ leadUuid, kind, templateId = null, onClose }: Props) {
    const bodyRef = useRef<HTMLDivElement>(null);
    const [loading, setLoading] = useState(false);
    const [sending, setSending] = useState(false);
    const [error, setError] = useState('');
    const [draft, setDraft] = useState<Draft | null>(null);
    const [from, setFrom] = useState('');
    const [to, setTo] = useState('');
    const [cc, setCc] = useState('');
    const [subject, setSubject] = useState('');

    useEffect(() => {
        if (!kind || (kind === 'template' && !templateId)) {
            setDraft(null);
            setError('');
            return;
        }

        let cancel = false;
        setLoading(true);
        setError('');
        setDraft(null);
        const preview = new URLSearchParams({ kind });

        if (kind === 'template' && templateId) {
            preview.set('template', String(templateId));
        }

        fetch(`${route('admin.leads.email-preview', leadUuid)}?${preview.toString()}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error('The email could not be prepared.');
                }

                return response.json() as Promise<Draft>;
            })
            .then((next) => {
                if (cancel) {
                    return;
                }

                setDraft(next);
                setFrom(next.from);
                setTo(next.to);
                setCc(next.cc);
                setSubject(next.subject);
            })
            .catch((reason: Error) => {
                if (!cancel) {
                    setError(reason.message);
                }
            })
            .finally(() => {
                if (!cancel) {
                    setLoading(false);
                }
            });

        return () => {
            cancel = true;
        };
    }, [kind, leadUuid, templateId]);

    const send = () => {
        if (!kind || !draft) {
            return;
        }

        setSending(true);
        setError('');
        router.post(route('admin.leads.email-send', leadUuid), {
            kind,
            template_id: kind === 'template' ? templateId : undefined,
            from,
            to,
            cc,
            subject,
            body: bodyRef.current?.innerHTML || draft.body,
        }, {
            preserveScroll: true,
            onSuccess: () => onClose(),
            onError: (errors) => setError(errors.body || errors.to || errors.subject || 'The email could not be sent.'),
            onFinish: () => setSending(false),
        });
    };

    const title = kind === 'follow_up' ? 'Follow-up email' : kind === 'template' ? 'Send email' : 'Introduction email';
    const facts = draft ? [
        ['Contact', draft.customer.contact],
        ['Company', draft.customer.company],
        ['Email', draft.customer.email],
        ['Phone', draft.customer.phone],
        ['Job', draft.customer.job],
        ['City', draft.customer.city],
        ['Project', [draft.customer.project_number, draft.customer.project].filter(Boolean).join(' · ')],
    ].filter(([, value]) => value.trim() !== '') : [];
    const sent = leadMailWhen(draft?.sent_at);

    return (
        <Dialog open={kind !== null} onOpenChange={(open) => { if (!open) onClose(); }}>
            <DialogContent className="flex max-h-[90vh] max-w-4xl flex-col gap-0 overflow-hidden p-0 sm:max-w-4xl">
                <DialogHeader className="shrink-0 px-4 pt-4 pr-16 sm:px-6 sm:pt-6">
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>
                        {draft?.template_name || 'Review the letter, then send it.'}
                        {sent ? ` · Already sent ${sent}` : ''}
                    </DialogDescription>
                </DialogHeader>
                <div className="min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-6">
                    {loading ? <p className="text-sm text-muted-foreground">Loading the letter…</p> : null}
                    {error ? <InputError message={error} /> : null}
                    {facts.length > 0 ? (
                        <dl className="mb-4 grid grid-cols-2 gap-x-4 gap-y-2 rounded-lg bg-muted/40 p-3 text-sm">
                            {facts.map(([label, value]) => (
                                <div key={label} className="min-w-0">
                                    <dt className="text-xs text-muted-foreground">{label}</dt>
                                    <dd className="truncate" title={value}>{value}</dd>
                                </div>
                            ))}
                        </dl>
                    ) : null}
                    {draft ? (
                        <div className="grid gap-3">
                            <div className="space-y-2">
                                <InputLabel htmlFor="lead-mail-from" value="From" />
                                <TextInput id="lead-mail-from" value={from} className="h-11 w-full" onChange={(event) => setFrom(event.target.value)} />
                            </div>
                            <div className="space-y-2">
                                <InputLabel htmlFor="lead-mail-to" value="To" />
                                <TextInput id="lead-mail-to" value={to} className="h-11 w-full" onChange={(event) => setTo(event.target.value)} />
                            </div>
                            <div className="space-y-2">
                                <InputLabel htmlFor="lead-mail-cc" value="Cc" />
                                <TextInput id="lead-mail-cc" value={cc} className="h-11 w-full" onChange={(event) => setCc(event.target.value)} />
                            </div>
                            <div className="space-y-2">
                                <InputLabel htmlFor="lead-mail-subject" value="Subject" />
                                <TextInput id="lead-mail-subject" value={subject} className="h-11 w-full" onChange={(event) => setSubject(event.target.value)} />
                            </div>
                            <div className="space-y-2">
                                <InputLabel value="Message" />
                                <div
                                    ref={bodyRef}
                                    key={`${kind}-${draft.template_name}-${draft.subject}`}
                                    className="min-h-[28rem] overflow-x-auto rounded-md border border-input bg-background p-4 focus:outline-none focus:ring-2 focus:ring-ring"
                                    contentEditable
                                    role="textbox"
                                    aria-label="Message"
                                    suppressContentEditableWarning
                                    dangerouslySetInnerHTML={{ __html: draft.body }}
                                />
                            </div>
                        </div>
                    ) : null}
                </div>
                <DialogFooter className="shrink-0 border-t border-border px-4 py-4 sm:px-6">
                    <Button type="button" variant="outline" onClick={onClose}>Cancel</Button>
                    <Button type="button" disabled={loading || sending || !draft} onClick={send}>
                        {sending ? 'Sending…' : 'Send email'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
