import { Button } from '@/Components/ui/button';
import { SparklesIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

type ProposedTemplate = {
    name: string;
    category: string;
    subject: string;
    body: string;
};

type ReplyCard = {
    id: string;
    action: string;
    to: string;
    cc: string;
    subject: string;
    template_used: string;
    flags: string[];
    body: string;
    sender: string;
    incoming_subject: string;
    project_name: string;
    rfq_number: string;
    deadline: string;
    questions: string[];
    has_attachments: boolean;
    thread: Array<{ from: string; subject: string; preview: string }>;
    proposed_template: ProposedTemplate | null;
    href: string;
};

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function postJson(url: string, body: Record<string, unknown>): Promise<Record<string, unknown>> {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': csrfToken(),
        },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });
    const payload = (await response.json().catch(() => ({}))) as Record<string, unknown>;

    if (!response.ok) {
        throw new Error(typeof payload.message === 'string' ? payload.message : 'The mailbox check could not finish.');
    }

    return payload;
}

export default function ReplyAssist({ autoStart = false }: { autoStart?: boolean }) {
    const { t } = useTranslation('mail');
    const [open, setOpen] = useState(autoStart);
    const [loading, setLoading] = useState(false);
    const [notice, setNotice] = useState('');
    const [error, setError] = useState('');
    const [cards, setCards] = useState<ReplyCard[]>([]);
    const [busyId, setBusyId] = useState<string | null>(null);

    async function check() {
        setOpen(true);
        setLoading(true);
        setError('');
        setNotice('');

        try {
            const payload = await postJson(route('mailbox.reply-check'), {});
            setNotice(typeof payload.notice === 'string' ? payload.notice : '');
            setCards(Array.isArray(payload.cards) ? (payload.cards as ReplyCard[]) : []);
        } catch (caught) {
            setError(caught instanceof Error ? caught.message : t('replyCheckFailed'));
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => {
        if (autoStart) {
            void check();
        }
        // The first open is enough; later checks are started by the button.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [autoStart]);

    function updateCard(id: string, patch: Partial<ReplyCard>) {
        setCards((current) => current.map((card) => (card.id === id ? { ...card, ...patch } : card)));
    }

    async function approve(card: ReplyCard) {
        setBusyId(card.id);
        setError('');

        try {
            const payload = await postJson(route('mailbox.reply-check.approve'), {
                id: card.id,
                to: card.to,
                cc: card.cc,
                subject: card.subject,
                body: card.body,
            });
            setNotice(typeof payload.message === 'string' ? payload.message : t('replySent'));
            setCards((current) => current.filter((item) => item.id !== card.id));
        } catch (caught) {
            setError(caught instanceof Error ? caught.message : t('replyCheckFailed'));
        } finally {
            setBusyId(null);
        }
    }

    async function saveTemplate(card: ReplyCard) {
        if (!card.proposed_template) {
            return;
        }

        setBusyId(card.id);
        setError('');

        try {
            const payload = await postJson(route('mailbox.reply-check.template'), {
                id: card.id,
                ...card.proposed_template,
            });
            setNotice(typeof payload.message === 'string' ? payload.message : t('replyTemplateSaved'));
            updateCard(card.id, {
                template_used: card.proposed_template.name,
                body: card.body.trim() === '' ? card.proposed_template.body : card.body,
                proposed_template: null,
                action: 'Reply',
                flags: card.flags.filter((flag) => !flag.includes('no approved template')),
            });
        } catch (caught) {
            setError(caught instanceof Error ? caught.message : t('replyCheckFailed'));
        } finally {
            setBusyId(null);
        }
    }

    return (
        <div className="space-y-3">
            <Button
                className="min-h-11 shrink-0 touch-manipulation"
                type="button"
                variant={open ? 'default' : 'outline'}
                onClick={() => void check()}
                disabled={loading}
            >
                <SparklesIcon className="size-4" />
                {loading ? t('replyChecking') : t('replyCheck')}
            </Button>
            {open ? (
                <section className="rounded-xl border border-border bg-background p-4 shadow-sm">
                    <div className="flex items-start justify-between gap-3">
                        <div>
                            <h2 className="text-base font-semibold text-foreground">{t('replyCheckTitle')}</h2>
                            <p className="mt-1 text-sm text-muted-foreground">{t('replyCheckHelp')}</p>
                        </div>
                        <Button type="button" variant="outline" className="min-h-11" onClick={() => setOpen(false)}>
                            {t('close')}
                        </Button>
                    </div>
                    {notice ? <p className="mt-3 text-sm text-foreground">{notice}</p> : null}
                    {error ? <p className="mt-3 text-sm text-destructive">{error}</p> : null}
                    <div className="mt-4 space-y-4">
                        {cards.map((card) => (
                            <article key={card.id} className="rounded-lg border border-border p-4">
                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{card.action}</p>
                                <h3 className="mt-1 text-sm font-semibold text-foreground">{card.incoming_subject}</h3>
                                <p className="mt-1 text-sm text-muted-foreground">{card.sender}</p>
                                <dl className="mt-3 grid gap-1 text-sm text-muted-foreground sm:grid-cols-2">
                                    {card.project_name ? <div>Project: {card.project_name}</div> : null}
                                    {card.rfq_number ? <div>RFQ / quote: {card.rfq_number}</div> : null}
                                    {card.deadline ? <div>Deadline: {card.deadline}</div> : null}
                                    <div>Template: {card.template_used}</div>
                                    {card.has_attachments ? <div>Attachments: yes</div> : null}
                                </dl>
                                {card.questions.length > 0 ? (
                                    <ul className="mt-2 list-disc ps-5 text-sm text-muted-foreground">
                                        {card.questions.map((question) => (
                                            <li key={question}>{question}</li>
                                        ))}
                                    </ul>
                                ) : null}
                                {card.flags.length > 0 ? (
                                    <ul className="mt-2 list-disc ps-5 text-sm text-amber-800 dark:text-amber-200">
                                        {card.flags.map((flag) => (
                                            <li key={flag}>{flag}</li>
                                        ))}
                                    </ul>
                                ) : null}
                                {card.proposed_template ? (
                                    <div className="mt-3 rounded-md border border-amber-500/40 bg-amber-500/10 p-3 text-sm">
                                        <p className="font-medium text-foreground">{t('replyNewTemplate')}</p>
                                        <p className="mt-1 text-muted-foreground">{card.proposed_template.name}</p>
                                        <p className="mt-1 text-muted-foreground">{card.proposed_template.subject}</p>
                                        <pre className="mt-2 whitespace-pre-wrap text-xs text-foreground">{card.proposed_template.body}</pre>
                                    </div>
                                ) : null}
                                <div className="mt-3 grid gap-2">
                                    <label className="text-sm">
                                        <span className="font-medium">To</span>
                                        <input
                                            className="mt-1 h-11 w-full rounded-md border border-border bg-background px-3 text-sm"
                                            value={card.to}
                                            onChange={(event) => updateCard(card.id, { to: event.target.value })}
                                        />
                                    </label>
                                    <label className="text-sm">
                                        <span className="font-medium">Cc</span>
                                        <input
                                            className="mt-1 h-11 w-full rounded-md border border-border bg-background px-3 text-sm"
                                            value={card.cc}
                                            onChange={(event) => updateCard(card.id, { cc: event.target.value })}
                                        />
                                    </label>
                                    <label className="text-sm">
                                        <span className="font-medium">Subject</span>
                                        <input
                                            className="mt-1 h-11 w-full rounded-md border border-border bg-background px-3 text-sm"
                                            value={card.subject}
                                            onChange={(event) => updateCard(card.id, { subject: event.target.value })}
                                        />
                                    </label>
                                    <label className="text-sm">
                                        <span className="font-medium">Draft</span>
                                        <textarea
                                            className="mt-1 min-h-36 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                                            value={card.body}
                                            onChange={(event) => updateCard(card.id, { body: event.target.value })}
                                        />
                                    </label>
                                </div>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {card.proposed_template ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="min-h-11"
                                            disabled={busyId === card.id}
                                            onClick={() => void saveTemplate(card)}
                                        >
                                            {t('replySaveTemplate')}
                                        </Button>
                                    ) : null}
                                    <Button
                                        type="button"
                                        className="min-h-11"
                                        disabled={busyId === card.id || card.body.trim() === '' || card.proposed_template !== null}
                                        onClick={() => void approve(card)}
                                    >
                                        {busyId === card.id ? t('replySending') : t('replyApprove')}
                                    </Button>
                                    <Button type="button" variant="outline" className="min-h-11" asChild>
                                        <a href={card.href}>{t('replyOpenMessage')}</a>
                                    </Button>
                                </div>
                            </article>
                        ))}
                    </div>
                </section>
            ) : null}
        </div>
    );
}
