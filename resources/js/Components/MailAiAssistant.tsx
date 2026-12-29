import { Button } from '@/Components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import {
    forwardSubject,
    joinAddresses,
    replyAllRecipients,
    replySubject,
    splitAddresses,
    stopMailRowAction,
    threadCandidates,
    toggleAddress,
} from '@/lib/mailAiAssistant';
import type { MailTemplateOption, SavedRecipient } from '@/Pages/Email/ComposeMail';
import { SparklesIcon } from 'lucide-react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';

export type MailAiAction = 'reply' | 'reply_all' | 'forward';

export type MailAiDraft = {
    to: string;
    cc: string;
    subject: string;
    body: string;
    action?: MailAiAction;
    flags?: string[];
    message?: string;
    fallback?: boolean;
    candidates?: Array<{ email: string; label: string }>;
};

export type MailAiMessage = {
    from?: string;
    to?: string[];
    cc?: string[];
    subject?: string;
};

type MailAiAssistantProps = {
    messageId: string;
    folder: string;
    status: string;
    mailbox: string;
    message?: MailAiMessage;
    templates: MailTemplateOption[];
    savedRecipients?: SavedRecipient[];
    compact?: boolean;
    onReplyBack: (messageId: string) => void;
    onApply: (draft: MailAiDraft) => void;
    onSend: (draft: MailAiDraft) => void;
};

const sheetClass =
    '!fixed !inset-0 !left-0 !top-0 !z-50 !flex !h-[100dvh] !max-h-[100dvh] !w-full !max-w-none !translate-x-0 !translate-y-0 !flex-col !gap-0 !overflow-hidden !rounded-none !p-0 sm:!inset-auto sm:!left-1/2 sm:!top-1/2 sm:!h-auto sm:!max-h-[min(92dvh,52rem)] sm:!w-[calc(100%-1.5rem)] sm:!max-w-3xl sm:!-translate-x-1/2 sm:!-translate-y-1/2 sm:!rounded-xl';

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function postDraft(body: Record<string, unknown>): Promise<MailAiDraft> {
    const response = await fetch(route('mailbox.ai-draft'), {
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
    const payload = (await response.json().catch(() => ({}))) as MailAiDraft & { message?: string };

    if (!response.ok) {
        throw new Error(typeof payload.message === 'string' ? payload.message : 'The AI draft could not be created.');
    }

    return payload;
}

function recipientsForAction(action: MailAiAction, message: MailAiMessage | undefined, mailbox: string): { to: string; cc: string } {
    if (action === 'forward') {
        return { to: '', cc: '' };
    }

    if (action === 'reply') {
        const sender = splitAddresses(message?.from ?? '')[0] ?? '';

        return { to: sender, cc: '' };
    }

    return replyAllRecipients(message ?? {}, mailbox);
}

export default function MailAiAssistant({
    messageId,
    folder,
    status,
    mailbox,
    message,
    templates,
    savedRecipients = [],
    compact = false,
    onReplyBack,
    onApply,
    onSend,
}: MailAiAssistantProps) {
    const { t } = useTranslation('mail');
    const [modeOpen, setModeOpen] = useState(false);
    const [pickerOpen, setPickerOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [instruction, setInstruction] = useState('');
    const [templateUuid, setTemplateUuid] = useState('');
    const [action, setAction] = useState<MailAiAction>('reply_all');
    const [to, setTo] = useState('');
    const [cc, setCc] = useState('');
    const [subject, setSubject] = useState('');
    const [body, setBody] = useState('');
    const [pickTarget, setPickTarget] = useState<'to' | 'cc'>('to');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [draft, setDraft] = useState<MailAiDraft | null>(null);
    const [confirmSend, setConfirmSend] = useState(false);

    const filtered = useMemo(() => {
        const needle = query.trim().toLowerCase();

        if (needle === '') {
            return templates;
        }

        return templates.filter((template) =>
            `${template.name} ${template.subject} ${template.category}`.toLowerCase().includes(needle),
        );
    }, [query, templates]);

    const selectedTemplate = templates.find((template) => template.uuid === templateUuid) ?? null;
    const people = useMemo(() => {
        const fromDraft = draft?.candidates ?? [];
        const local = threadCandidates(message ?? {}, mailbox, savedRecipients);
        const seen = new Set<string>();
        const merged: Array<{ email: string; label: string }> = [];

        for (const person of [...fromDraft, ...local]) {
            const key = person.email.toLowerCase();

            if (key === '' || seen.has(key)) {
                continue;
            }

            seen.add(key);
            merged.push(person);
        }

        return merged;
    }, [draft?.candidates, mailbox, message, savedRecipients]);

    const currentDraft = (): MailAiDraft => ({
        to: joinAddresses(splitAddresses(to)),
        cc: joinAddresses(splitAddresses(cc)),
        subject: subject.trim(),
        body,
        action,
        flags: draft?.flags,
        message: draft?.message,
        fallback: draft?.fallback,
    });

    async function generate(nextAction = action, nextTemplate = templateUuid, nextInstruction = instruction) {
        setLoading(true);
        setError('');
        setConfirmSend(false);

        try {
            const payload = await postDraft({
                message: messageId,
                mode: nextAction,
                instruction: nextInstruction,
                template_uuid: nextTemplate,
                folder,
                status,
            });
            const defaults = recipientsForAction(nextAction, message, mailbox);
            setDraft(payload);
            setTo(payload.to || defaults.to);
            setCc(nextAction === 'reply' || nextAction === 'forward' ? payload.cc : payload.cc || defaults.cc);
            setSubject(payload.subject || (nextAction === 'forward' ? forwardSubject(message?.subject ?? '') : replySubject(message?.subject ?? '')));
            setBody(payload.body);
        } catch (caught) {
            setDraft(null);
            setError(caught instanceof Error ? caught.message : t('mailAiFailed'));
        } finally {
            setLoading(false);
        }
    }

    function chooseAction(nextAction: MailAiAction) {
        const defaults = recipientsForAction(nextAction, message, mailbox);
        setAction(nextAction);
        setTo(defaults.to);
        setCc(defaults.cc);
        setSubject(nextAction === 'forward' ? forwardSubject(message?.subject ?? '') : replySubject(message?.subject ?? ''));
        setPickTarget(nextAction === 'forward' ? 'to' : 'cc');
        void generate(nextAction, templateUuid, instruction);
    }

    function openMode(nextTemplate = '') {
        const defaults = recipientsForAction('reply_all', message, mailbox);
        setTemplateUuid(nextTemplate);
        setAction('reply_all');
        setTo(defaults.to);
        setCc(defaults.cc);
        setSubject(replySubject(message?.subject ?? ''));
        setBody('');
        setPickTarget('cc');
        setModeOpen(true);
        setPickerOpen(false);
        void generate('reply_all', nextTemplate, instruction);
    }

    function applyTemplateNow(template: MailTemplateOption) {
        onApply({
            to: '',
            cc: '',
            subject: template.subject,
            body: template.body,
            action: 'reply_all',
        });
        setPickerOpen(false);
    }

    function addTypedAddress(field: 'to' | 'cc', value: string) {
        if (field === 'to') {
            setTo(joinAddresses([...splitAddresses(to), value]));
        } else {
            setCc(joinAddresses([...splitAddresses(cc), value]));
        }
    }

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        aria-label={t('mailAiAssistant')}
                        className={
                            compact
                                ? 'inline-flex size-11 items-center justify-center rounded-md text-emerald-700 touch-manipulation hover:bg-muted hover:text-foreground focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring dark:text-emerald-300'
                                : 'inline-flex min-h-12 w-full items-center justify-center gap-1 rounded-md border border-border bg-background px-3 text-sm touch-manipulation hover:bg-muted'
                        }
                        onClick={stopMailRowAction}
                        onPointerDown={stopMailRowAction}
                    >
                        <SparklesIcon className="size-4" />
                        {compact ? null : t('mailAiAssistant')}
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="min-w-56" onClick={stopMailRowAction}>
                    <DropdownMenuItem className="min-h-12 text-base" onSelect={() => onReplyBack(messageId)}>
                        {t('mailAiReplyBack')}
                    </DropdownMenuItem>
                    <DropdownMenuItem className="min-h-12 text-base" onSelect={() => openMode()}>
                        {t('mailAiOpenMode')}
                    </DropdownMenuItem>
                    <DropdownMenuItem className="min-h-12 text-base" onSelect={() => setPickerOpen(true)}>
                        {t('mailAiSelectTemplate')}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <Dialog open={pickerOpen} onOpenChange={setPickerOpen}>
                <DialogContent className={sheetClass}>
                    <div className="flex h-full min-h-0 flex-col">
                        <DialogHeader className="shrink-0 border-b border-border px-4 pb-3 pt-[max(1rem,env(safe-area-inset-top))] text-left sm:px-6 sm:pt-6">
                            <DialogTitle>{t('mailAiSelectTemplate')}</DialogTitle>
                            <DialogDescription>{t('mailAiTemplateHelp')}</DialogDescription>
                        </DialogHeader>
                        <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-3 sm:px-6">
                            <input
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                                placeholder={t('mailAiSearchTemplates')}
                                className="mb-3 h-12 w-full rounded-md border border-border bg-background px-3 text-base"
                            />
                            <div className="grid gap-2">
                                {filtered.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">{t('mailAiNoTemplates')}</p>
                                ) : (
                                    filtered.map((template) => (
                                        <div key={template.uuid} className="rounded-md border border-border p-3">
                                            <p className="text-base font-medium">{template.name}</p>
                                            <p className="text-sm text-muted-foreground">{template.subject}</p>
                                            <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                                                <Button type="button" variant="outline" className="min-h-12 w-full" onClick={() => applyTemplateNow(template)}>
                                                    {t('mailAiInsertTemplate')}
                                                </Button>
                                                <Button type="button" className="min-h-12 w-full" onClick={() => openMode(template.uuid)}>
                                                    {t('mailAiFillTemplate')}
                                                </Button>
                                            </div>
                                        </div>
                                    ))
                                )}
                            </div>
                        </div>
                    </div>
                </DialogContent>
            </Dialog>

            <Dialog open={modeOpen} onOpenChange={setModeOpen}>
                <DialogContent className={sheetClass}>
                    <div className="flex h-full min-h-0 flex-col">
                        <DialogHeader className="shrink-0 border-b border-border px-4 pb-3 pt-[max(1rem,env(safe-area-inset-top))] text-left sm:px-6 sm:pt-6">
                            <DialogTitle className="pr-12 text-xl">{t('mailAiModeTitle')}</DialogTitle>
                            <DialogDescription>{t('mailAiModeHelp')}</DialogDescription>
                        </DialogHeader>
                        <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-3 sm:px-6">
                            <div className="grid grid-cols-3 gap-2">
                                {([
                                    ['reply', t('reply')],
                                    ['reply_all', t('replyAll')],
                                    ['forward', t('forward')],
                                ] as Array<[MailAiAction, string]>).map(([value, label]) => (
                                    <button
                                        key={value}
                                        type="button"
                                        className={`min-h-12 rounded-md border px-2 text-sm font-medium touch-manipulation ${
                                            action === value
                                                ? 'border-emerald-700 bg-emerald-700 text-white'
                                                : 'border-border bg-background text-foreground'
                                        }`}
                                        onClick={() => chooseAction(value)}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>

                            {selectedTemplate ? (
                                <p className="mt-3 text-sm text-muted-foreground">
                                    {t('mailAiUsingTemplate')}: {selectedTemplate.name}
                                </p>
                            ) : null}

                            <div className="mt-3 grid gap-3">
                                <label className="grid gap-1 text-sm">
                                    <span className="font-medium">{t('to')}</span>
                                    <input
                                        value={to}
                                        onChange={(event) => setTo(event.target.value)}
                                        onFocus={() => setPickTarget('to')}
                                        inputMode="email"
                                        autoComplete="email"
                                        className="min-h-12 w-full rounded-md border border-border bg-background px-3 text-base"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    <span className="font-medium">{t('cc')}</span>
                                    <input
                                        value={cc}
                                        onChange={(event) => setCc(event.target.value)}
                                        onFocus={() => setPickTarget('cc')}
                                        inputMode="email"
                                        autoComplete="email"
                                        className="min-h-12 w-full rounded-md border border-border bg-background px-3 text-base"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    <span className="font-medium">{t('subject')}</span>
                                    <input
                                        value={subject}
                                        onChange={(event) => setSubject(event.target.value)}
                                        className="min-h-12 w-full rounded-md border border-border bg-background px-3 text-base"
                                    />
                                </label>
                            </div>

                            <div className="mt-3">
                                <div className="mb-2 flex items-center justify-between gap-2">
                                    <p className="text-sm font-medium">{t('mailAiPickPeople')}</p>
                                    <div className="flex gap-1">
                                        <button
                                            type="button"
                                            className={`min-h-11 rounded-md border px-3 text-sm ${pickTarget === 'to' ? 'border-emerald-700 bg-emerald-700 text-white' : 'border-border'}`}
                                            onClick={() => setPickTarget('to')}
                                        >
                                            {t('to')}
                                        </button>
                                        <button
                                            type="button"
                                            className={`min-h-11 rounded-md border px-3 text-sm ${pickTarget === 'cc' ? 'border-emerald-700 bg-emerald-700 text-white' : 'border-border'}`}
                                            onClick={() => setPickTarget('cc')}
                                        >
                                            {t('cc')}
                                        </button>
                                    </div>
                                </div>
                                <div className="grid gap-2">
                                    {people.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">{t('mailAiNoPeople')}</p>
                                    ) : (
                                        people.map((person) => {
                                            const inTo = splitAddresses(to).some((email) => email.toLowerCase() === person.email.toLowerCase());
                                            const inCc = splitAddresses(cc).some((email) => email.toLowerCase() === person.email.toLowerCase());

                                            return (
                                                <div key={person.email} className="flex items-center gap-2 rounded-md border border-border p-2">
                                                    <div className="min-w-0 flex-1">
                                                        <p className="truncate text-sm font-medium">{person.label}</p>
                                                        <p className="truncate text-xs text-muted-foreground">{person.email}</p>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        className={`min-h-11 min-w-12 rounded-md border px-2 text-sm ${inTo ? 'border-emerald-700 bg-emerald-700 text-white' : 'border-border'}`}
                                                        onClick={() => {
                                                            setTo(toggleAddress(to, person.email));
                                                            if (!inTo) {
                                                                setCc(joinAddresses(splitAddresses(cc).filter((email) => email.toLowerCase() !== person.email.toLowerCase())));
                                                            }
                                                        }}
                                                    >
                                                        {t('to')}
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className={`min-h-11 min-w-12 rounded-md border px-2 text-sm ${inCc ? 'border-emerald-700 bg-emerald-700 text-white' : 'border-border'}`}
                                                        onClick={() => {
                                                            setCc(toggleAddress(cc, person.email));
                                                            if (!inCc) {
                                                                setTo(joinAddresses(splitAddresses(to).filter((email) => email.toLowerCase() !== person.email.toLowerCase())));
                                                            }
                                                        }}
                                                    >
                                                        {t('cc')}
                                                    </button>
                                                </div>
                                            );
                                        })
                                    )}
                                </div>
                                <form
                                    className="mt-2 flex gap-2"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        const field = event.currentTarget.elements.namedItem('mail-ai-extra') as HTMLInputElement | null;
                                        const value = field?.value ?? '';

                                        if (value.trim() !== '') {
                                            addTypedAddress(pickTarget, value);
                                            if (field) {
                                                field.value = '';
                                            }
                                        }
                                    }}
                                >
                                    <input
                                        name="mail-ai-extra"
                                        inputMode="email"
                                        placeholder={t('mailAiAddEmail')}
                                        className="min-h-12 min-w-0 flex-1 rounded-md border border-border bg-background px-3 text-base"
                                    />
                                    <Button type="submit" variant="outline" className="min-h-12">
                                        {t('mailAiAdd')}
                                    </Button>
                                </form>
                            </div>

                            <label className="mt-3 grid gap-1 text-sm">
                                <span className="font-medium">{t('mailAiInstruction')}</span>
                                <textarea
                                    value={instruction}
                                    onChange={(event) => setInstruction(event.target.value)}
                                    placeholder={t('mailAiInstructionHint')}
                                    className="min-h-24 rounded-md border border-border bg-background px-3 py-2 text-base"
                                />
                            </label>

                            {loading ? (
                                <div className="mt-3 grid gap-2" aria-busy="true" aria-live="polite">
                                    <div className="h-4 w-2/3 animate-pulse rounded bg-muted" />
                                    <div className="h-4 w-full animate-pulse rounded bg-muted" />
                                    <div className="h-28 w-full animate-pulse rounded bg-muted" />
                                </div>
                            ) : null}
                            {error ? (
                                <div className="mt-3 rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive">
                                    <p>{error}</p>
                                    <div className="mt-2 grid gap-2 sm:grid-cols-2">
                                        <Button type="button" variant="outline" className="min-h-12 w-full" onClick={() => setModeOpen(false)}>
                                            {t('mailAiEditManually')}
                                        </Button>
                                        {selectedTemplate ? (
                                            <Button type="button" variant="outline" className="min-h-12 w-full" onClick={() => applyTemplateNow(selectedTemplate)}>
                                                {t('mailAiInsertTemplate')}
                                            </Button>
                                        ) : null}
                                    </div>
                                </div>
                            ) : null}
                            {body && !loading ? (
                                <div className="mt-3 grid gap-2">
                                    <p className="text-sm font-medium">{t('mailAiDraftBody')}</p>
                                    <textarea
                                        value={body.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim()}
                                        onChange={(event) => setBody(event.target.value)}
                                        className="min-h-40 w-full rounded-md border border-border bg-muted/40 p-3 text-base leading-relaxed"
                                    />
                                    {draft?.flags && draft.flags.length > 0 ? (
                                        <ul className="list-disc ps-5 text-sm text-amber-800 dark:text-amber-200">
                                            {draft.flags.map((flag) => (
                                                <li key={flag}>{flag}</li>
                                            ))}
                                        </ul>
                                    ) : null}
                                    {draft?.fallback ? <p className="text-sm text-muted-foreground">{draft.message}</p> : null}
                                </div>
                            ) : null}
                            {confirmSend ? (
                                <p className="mt-3 rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm">
                                    {t('mailAiSendConfirm')}
                                </p>
                            ) : null}
                        </div>
                        <DialogFooter className="shrink-0 gap-2 border-t border-border px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:flex-row sm:px-6">
                            <Button type="button" variant="outline" className="min-h-12 w-full sm:w-auto" disabled={loading} onClick={() => void generate()}>
                                {t('mailAiRegenerate')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-12 w-full sm:w-auto"
                                disabled={loading || body.trim() === ''}
                                onClick={() => {
                                    onApply(currentDraft());
                                    setModeOpen(false);
                                }}
                            >
                                {t('mailAiApply')}
                            </Button>
                            <Button
                                type="button"
                                className="min-h-12 w-full sm:w-auto"
                                disabled={loading || body.trim() === '' || splitAddresses(to).length === 0}
                                onClick={() => {
                                    if (!confirmSend) {
                                        setConfirmSend(true);

                                        return;
                                    }

                                    onSend(currentDraft());
                                    setModeOpen(false);
                                }}
                            >
                                {confirmSend ? t('mailAiSendNow') : t('mailAiSend')}
                            </Button>
                        </DialogFooter>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
