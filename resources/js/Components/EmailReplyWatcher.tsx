import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { PageProps } from '@/types';
import { usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

type ProposedTemplate = {
    name: string;
    category: string;
    subject: string;
    body: string;
};

type WatchItem = {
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
    received_at?: string | null;
    to_recipients?: string[];
    cc_recipients?: string[];
    original_body?: string;
    attachments_note?: string;
    thread: Array<{ from: string; subject: string; preview: string }>;
    proposed_template: ProposedTemplate | null;
    status?: string;
    href: string;
};

type TemplateOption = {
    id: number;
    uuid: string;
    name: string;
    subject: string;
};

const POLL_MS = 180_000;

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function requestJson(url: string, method: 'GET' | 'POST', body?: Record<string, unknown>): Promise<{ status: number; payload: Record<string, unknown> }> {
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': csrfToken(),
        },
        credentials: 'same-origin',
        body: method === 'POST' ? JSON.stringify(body ?? {}) : undefined,
    });
    const payload = (await response.json().catch(() => ({}))) as Record<string, unknown>;

    return { status: response.status, payload };
}

function hasVerifyFlags(item: WatchItem): boolean {
    return item.flags.some((flag) => flag.includes('[VERIFY:')) || /\[VERIFY:/.test(item.body) || /\[VERIFY:/.test(item.subject);
}

export default function EmailReplyWatcher() {
    const { t } = useTranslation('mail');
    const page = usePage<PageProps>();
    const enabled = Boolean(page.props.auth?.can?.viewMailbox) && page.props.auth?.companyMaster !== true && Boolean(page.props.auth?.user);
    const [items, setItems] = useState<WatchItem[]>([]);
    const [templates, setTemplates] = useState<TemplateOption[]>([]);
    const [index, setIndex] = useState(0);
    const [open, setOpen] = useState(false);
    const [notice, setNotice] = useState('');
    const [reconnect, setReconnect] = useState('');
    const [banner, setBanner] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [acknowledged, setAcknowledged] = useState(false);
    const [saveTemplate, setSaveTemplate] = useState(true);
    const seenIds = useRef(new Set<string>());
    const pausedRef = useRef(false);

    const current = items[index] ?? null;
    const pendingTemplate = Boolean(current?.proposed_template) || current?.status === 'pending_template_approval';
    const verifyOpen = current ? hasVerifyFlags(current) && !acknowledged : false;
    const canSend = Boolean(current && current.body.trim() !== '' && !pendingTemplate && !verifyOpen && !busy);

    const switcher = useMemo(() => (items.length > 0 ? `${index + 1} of ${items.length}` : ''), [index, items.length]);

    function applyQueue(nextItems: WatchItem[], nextTemplates: TemplateOption[], autoOpen: boolean) {
        setItems(nextItems);
        setTemplates(nextTemplates);
        setIndex((currentIndex) => Math.min(currentIndex, Math.max(0, nextItems.length - 1)));

        const fresh = nextItems.filter((item) => !seenIds.current.has(item.id));

        if (autoOpen && fresh.length > 0) {
            setOpen(true);
            nextItems.forEach((item) => seenIds.current.add(item.id));
        }

        if (nextItems.length === 0) {
            setOpen(false);
        }
    }

    async function poll() {
        if (!enabled || pausedRef.current || document.visibilityState !== 'visible') {
            return;
        }

        try {
            const { status, payload } = await requestJson(route('mailbox.reply-watch'), 'GET');

            if (status === 401 || status === 403) {
                pausedRef.current = true;
                setReconnect(t('replyWatchReconnect'));
                setOpen(false);

                return;
            }

            if (status >= 400) {
                setError(typeof payload.message === 'string' ? payload.message : t('replyCheckFailed'));

                return;
            }

            const nextItems = Array.isArray(payload.items) ? (payload.items as WatchItem[]) : [];
            const nextTemplates = Array.isArray(payload.templates) ? (payload.templates as TemplateOption[]) : [];
            const nextNotice = typeof payload.notice === 'string' ? payload.notice : '';
            setNotice(nextNotice);
            setReconnect(payload.reconnect === true ? t('replyWatchReconnect') : '');
            const routineNotice = nextNotice.includes('Nothing is sent') || nextNotice.startsWith('No new inbox');
            setBanner(nextItems.length === 0 && nextNotice !== '' && payload.reconnect !== true && !routineNotice ? nextNotice : '');
            const shouldPause = payload.paused === true && payload.reconnect === true;
            pausedRef.current = shouldPause;
            applyQueue(nextItems, nextTemplates, nextItems.length > 0);
        } catch {
            setError(t('replyCheckFailed'));
        }
    }

    useEffect(() => {
        if (!enabled) {
            return;
        }

        void poll();
        const timer = window.setInterval(() => void poll(), POLL_MS);
        const onVisible = () => {
            if (document.visibilityState === 'visible') {
                void poll();
            }
        };

        document.addEventListener('visibilitychange', onVisible);

        return () => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', onVisible);
        };
        // Polling starts once for the signed-in mailbox user.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [enabled]);

    useEffect(() => {
        setAcknowledged(false);
        setSaveTemplate(Boolean(current?.proposed_template));
        setError('');
    }, [current?.id]);

    function updateCurrent(patch: Partial<WatchItem>) {
        if (!current) {
            return;
        }

        setItems((queue) => queue.map((item) => (item.id === current.id ? { ...item, ...patch } : item)));
    }

    async function decide(url: string, body: Record<string, unknown>, remove = true) {
        if (!current) {
            return;
        }

        setBusy(true);
        setError('');

        try {
            const { status, payload } = await requestJson(url, 'POST', body);

            if (status === 401 || status === 403) {
                pausedRef.current = true;
                setReconnect(t('replyWatchReconnect'));

                return;
            }

            if (status >= 400) {
                throw new Error(typeof payload.message === 'string' ? payload.message : t('replyCheckFailed'));
            }

            setNotice(typeof payload.message === 'string' ? payload.message : '');

            if (payload.item && typeof payload.item === 'object') {
                updateCurrent(payload.item as WatchItem);
            } else if (remove) {
                const remaining = items.filter((item) => item.id !== current.id);
                setItems(remaining);
                setIndex((currentIndex) => Math.min(currentIndex, Math.max(0, remaining.length - 1)));
                setOpen(remaining.length > 0);
            }
        } catch (caught) {
            setError(caught instanceof Error ? caught.message : t('replyCheckFailed'));
        } finally {
            setBusy(false);
        }
    }

    if (!enabled) {
        return null;
    }

    return (
        <>
            {reconnect || banner ? (
                <div className="fixed bottom-4 left-4 z-40 max-w-sm rounded-lg border border-amber-500/40 bg-background px-3 py-2 text-sm text-foreground shadow-lg">
                    {reconnect || banner}
                </div>
            ) : null}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-w-5xl" showCloseButton>
                    <DialogHeader>
                        <DialogTitle>{t('replyWatchTitle')}</DialogTitle>
                        <DialogDescription>
                            {t('replyWatchHelp')} {switcher}
                        </DialogDescription>
                    </DialogHeader>
                    {notice ? <p className="text-sm text-foreground">{notice}</p> : null}
                    {error ? <p className="text-sm text-destructive">{error}</p> : null}
                    {current ? (
                        <div className="grid gap-4 lg:grid-cols-2">
                            <section className="rounded-lg border border-border p-3">
                                <h3 className="text-sm font-semibold">{t('replyWatchOriginal')}</h3>
                                <dl className="mt-2 space-y-1 text-sm text-muted-foreground">
                                    <div>From: {current.sender}</div>
                                    <div>To: {(current.to_recipients ?? []).join(', ') || '—'}</div>
                                    <div>Cc: {(current.cc_recipients ?? []).join(', ') || '—'}</div>
                                    <div>Received: {current.received_at || '—'}</div>
                                    <div>Subject: {current.incoming_subject}</div>
                                </dl>
                                <p className="mt-3 whitespace-pre-wrap text-sm text-foreground">{current.original_body || ''}</p>
                                {current.thread.length > 0 ? (
                                    <ul className="mt-3 space-y-2 text-xs text-muted-foreground">
                                        {current.thread.map((entry) => (
                                            <li key={`${entry.from}-${entry.subject}-${entry.preview}`}>
                                                {entry.from}: {entry.preview}
                                            </li>
                                        ))}
                                    </ul>
                                ) : null}
                                <p className="mt-3 text-xs text-muted-foreground">{current.attachments_note}</p>
                            </section>
                            <section className="rounded-lg border border-border p-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h3 className="text-sm font-semibold">{t('replyWatchDraft')}</h3>
                                    {pendingTemplate ? <Badge variant="warning">{t('replyWatchNewTemplate')}</Badge> : null}
                                </div>
                                <label className="mt-3 block text-sm">
                                    <span className="font-medium">{t('replyWatchTemplate')}</span>
                                    <select
                                        className="mt-1 h-11 w-full rounded-md border border-border bg-background px-3 text-sm"
                                        value={pendingTemplate ? '' : String(current.template_used)}
                                        onChange={(event) => {
                                            const selected = templates.find((template) => String(template.id) === event.target.value);

                                            if (selected) {
                                                void decide(route('mailbox.reply-watch.apply-template'), {
                                                    id: current.id,
                                                    template_id: selected.id,
                                                }, false);
                                            }
                                        }}
                                    >
                                        <option value="">{pendingTemplate ? t('replyWatchNewTemplate') : current.template_used}</option>
                                        {templates.map((template) => (
                                            <option key={template.id} value={template.id}>
                                                {template.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <div className="mt-3 grid gap-2">
                                    <label className="text-sm">
                                        <span className="font-medium">To</span>
                                        <input
                                            className="mt-1 h-11 w-full rounded-md border border-border bg-background px-3 text-sm"
                                            value={current.to}
                                            onChange={(event) => updateCurrent({ to: event.target.value })}
                                        />
                                    </label>
                                    <label className="text-sm">
                                        <span className="font-medium">Cc</span>
                                        <input
                                            className="mt-1 h-11 w-full rounded-md border border-border bg-background px-3 text-sm"
                                            value={current.cc}
                                            onChange={(event) => updateCurrent({ cc: event.target.value })}
                                        />
                                    </label>
                                    <label className="text-sm">
                                        <span className="font-medium">Subject</span>
                                        <input
                                            className="mt-1 h-11 w-full rounded-md border border-border bg-background px-3 text-sm"
                                            value={current.subject}
                                            onChange={(event) => updateCurrent({ subject: event.target.value })}
                                        />
                                    </label>
                                    <label className="text-sm">
                                        <span className="font-medium">{t('replyWatchDraft')}</span>
                                        <textarea
                                            className="mt-1 min-h-40 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                                            value={current.body}
                                            onChange={(event) => updateCurrent({ body: event.target.value })}
                                        />
                                    </label>
                                </div>
                                {current.flags.length > 0 ? (
                                    <ul className="mt-2 list-disc ps-5 text-sm text-amber-800 dark:text-amber-200">
                                        {current.flags.map((flag) => (
                                            <li key={flag}>{flag}</li>
                                        ))}
                                    </ul>
                                ) : null}
                                {hasVerifyFlags(current) ? (
                                    <label className="mt-2 flex items-center gap-2 text-sm">
                                        <input type="checkbox" checked={acknowledged} onChange={(event) => setAcknowledged(event.target.checked)} />
                                        {t('replyWatchAcknowledge')}
                                    </label>
                                ) : null}
                                {current.proposed_template ? (
                                    <div className="mt-3 rounded-md border border-amber-500/40 bg-amber-500/10 p-3 text-sm">
                                        <label className="flex items-center gap-2">
                                            <input type="checkbox" checked={saveTemplate} onChange={(event) => setSaveTemplate(event.target.checked)} />
                                            {t('replyWatchSaveTemplateToggle')}
                                        </label>
                                        <p className="mt-2 font-medium">{current.proposed_template.name}</p>
                                        <p className="text-muted-foreground">{current.proposed_template.subject}</p>
                                        <pre className="mt-2 whitespace-pre-wrap text-xs">{current.proposed_template.body}</pre>
                                    </div>
                                ) : null}
                            </section>
                        </div>
                    ) : null}
                    <DialogFooter>
                        {items.length > 1 ? (
                            <div className="flex gap-2 sm:mr-auto">
                                <Button type="button" variant="outline" className="min-h-11" disabled={index === 0} onClick={() => setIndex((value) => Math.max(0, value - 1))}>
                                    {t('replyWatchPrev')}
                                </Button>
                                <Button type="button" variant="outline" className="min-h-11" disabled={index >= items.length - 1} onClick={() => setIndex((value) => Math.min(items.length - 1, value + 1))}>
                                    {t('replyWatchNext')}
                                </Button>
                            </div>
                        ) : null}
                        {current?.proposed_template && saveTemplate ? (
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11"
                                disabled={busy}
                                onClick={() => void decide(route('mailbox.reply-watch.template'), {
                                    id: current.id,
                                    ...current.proposed_template,
                                }, false)}
                            >
                                {t('replyWatchSaveApproveTemplate')}
                            </Button>
                        ) : null}
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            disabled={!current || busy}
                            onClick={() => current && void decide(route('mailbox.reply-watch.draft'), {
                                id: current.id,
                                to: current.to,
                                cc: current.cc,
                                subject: current.subject,
                                body: current.body,
                            }, false)}
                        >
                            {t('replyWatchSaveDraft')}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            disabled={!current || busy}
                            onClick={() => current && void decide(route('mailbox.reply-watch.snooze'), { id: current.id })}
                        >
                            {t('replyWatchSnooze')}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            disabled={!current || busy}
                            onClick={() => current && void decide(route('mailbox.reply-watch.skip'), { id: current.id })}
                        >
                            {t('replyWatchSkip')}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            disabled={!current || busy}
                            onClick={() => current && void decide(route('mailbox.reply-watch.block'), { id: current.id })}
                        >
                            {t('replyWatchBlock')}
                        </Button>
                        <Button
                            type="button"
                            className="min-h-11"
                            disabled={!canSend}
                            onClick={() => current && void decide(route('mailbox.reply-watch.approve'), {
                                id: current.id,
                                to: current.to,
                                cc: current.cc,
                                subject: current.subject,
                                body: current.body,
                                acknowledge_flags: acknowledged,
                            })}
                        >
                            {busy ? t('replySending') : t('replyApprove')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
