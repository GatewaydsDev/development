import RichTextEditor from '@/Components/RichTextEditor';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { router, usePage } from '@inertiajs/react';
import { MailIcon } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import type { PageProps } from '@/types';

type Supplier = {
    id: number;
    name: string;
    email: string;
};

type SentRequest = {
    supplier: string;
    sent_on: string | null;
};

type Draft = {
    subject: string;
    body: string;
    can_send: boolean;
    suppliers: Supplier[];
    sent: SentRequest[];
};

const emptyDraft: Draft = {
    subject: '',
    body: '',
    can_send: false,
    suppliers: [],
    sent: [],
};

export default function QuoteRequestDialog({ takeoffUuid }: { takeoffUuid: string }) {
    const page = usePage<PageProps>();
    const errors = page.props.errors as Record<string, string> | undefined;
    const canChooseSuppliers = Boolean(page.props.auth?.can?.viewContactsDirectory);
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [draft, setDraft] = useState<Draft>(emptyDraft);
    const [supplierId, setSupplierId] = useState('');
    const [subject, setSubject] = useState('');
    const [body, setBody] = useState('');
    const [sending, setSending] = useState(false);

    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();
        setLoading(true);
        setLoadError(null);

        fetch(route('admin.takeoffs.quote-request.show', takeoffUuid), {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: controller.signal,
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error('The quote request could not be opened.');
                }

                return response.json() as Promise<Draft>;
            })
            .then((next) => {
                setDraft(next);
                setSubject(next.subject);
                setBody(next.body);
                setSupplierId(next.suppliers[0] ? String(next.suppliers[0].id) : '');
                setLoading(false);
            })
            .catch((error: unknown) => {
                if (error instanceof DOMException && error.name === 'AbortError') {
                    return;
                }

                setLoadError('The quote request could not be opened.');
                setLoading(false);
            });

        return () => controller.abort();
    }, [open, takeoffUuid]);

    if (!canChooseSuppliers) {
        return null;
    }

    const supplier = draft.suppliers.find((item) => String(item.id) === supplierId) ?? null;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (!supplier) {
            return;
        }

        setSending(true);
        router.post(route('admin.takeoffs.quote-request.store', takeoffUuid), {
            contact_id: supplier.id,
            subject,
            body,
        }, {
            preserveScroll: true,
            onFinish: () => setSending(false),
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <>
            <Button type="button" className="rounded-lg" onClick={() => setOpen(true)}>
                <MailIcon />
                Request quote
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>Request a quote</DialogTitle>
                        <DialogDescription>
                            The message starts from the openings on this takeoff. Change the subject or the text before it is sent.
                        </DialogDescription>
                    </DialogHeader>
                    {loading ? <p className="text-sm text-muted-foreground">Loading suppliers…</p> : null}
                    {loadError ? <p className="text-sm text-destructive">{loadError}</p> : null}
                    {!loading && !loadError ? (
                        <form className="grid gap-3" onSubmit={submit}>
                            <label className="text-sm">Supplier
                                <select
                                    className="mt-1 h-12 w-full rounded-md border-gray-300 py-2 text-sm leading-6"
                                    value={supplierId}
                                    onChange={(event) => setSupplierId(event.target.value)}
                                >
                                    {draft.suppliers.length === 0 ? <option value="">No suppliers with an email address</option> : null}
                                    {draft.suppliers.map((item) => (
                                        <option key={item.id} value={item.id}>{item.name}</option>
                                    ))}
                                </select>
                            </label>
                            {supplier ? <p className="text-sm text-muted-foreground">This request goes to {supplier.email}.</p> : null}
                            {errors?.contact_id ? <p className="text-sm text-destructive">{errors.contact_id}</p> : null}
                            <label className="text-sm">Subject
                                <TextInput className="mt-1 w-full" value={subject} onChange={(event) => setSubject(event.target.value)} />
                            </label>
                            {errors?.subject ? <p className="text-sm text-destructive">{errors.subject}</p> : null}
                            <div>
                                <p className="mb-1 text-sm">Message</p>
                                <RichTextEditor
                                    id="takeoff-quote-request"
                                    compact
                                    showPlaceholders={false}
                                    value={body}
                                    onChange={setBody}
                                />
                            </div>
                            {errors?.body ? <p className="text-sm text-destructive">{errors.body}</p> : null}
                            {!draft.can_send ? <p className="text-sm text-destructive">Your account has no Microsoft 365 mailbox assigned.</p> : null}
                            {draft.sent.length > 0 ? (
                                <div className="text-sm text-muted-foreground">
                                    <p>Already sent</p>
                                    <ul className="mt-1 list-disc pl-5">
                                        {draft.sent.map((item) => (
                                            <li key={`${item.supplier}-${item.sent_on}`}>{item.supplier}{item.sent_on ? ` on ${item.sent_on}` : ''}</li>
                                        ))}
                                    </ul>
                                </div>
                            ) : null}
                            <div className="flex justify-end">
                                <Button type="submit" className="rounded-lg" disabled={sending || !draft.can_send || supplier === null || subject.trim() === '' || body.trim() === ''}>
                                    Send quote request
                                </Button>
                            </div>
                        </form>
                    ) : null}
                </DialogContent>
            </Dialog>
        </>
    );
}
