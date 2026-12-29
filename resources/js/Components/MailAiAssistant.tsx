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
import { stopMailRowAction } from '@/lib/mailAiAssistant';
import type { MailTemplateOption } from '@/Pages/Email/ComposeMail';
import { SparklesIcon } from 'lucide-react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';

export type MailAiDraft = {
    to: string;
    cc: string;
    subject: string;
    body: string;
    flags?: string[];
    message?: string;
    fallback?: boolean;
};

type MailAiAssistantProps = {
    messageId: string;
    folder: string;
    status: string;
    templates: MailTemplateOption[];
    compact?: boolean;
    onReplyBack: (messageId: string) => void;
    onApply: (draft: MailAiDraft) => void;
    onSend: (draft: MailAiDraft) => void;
};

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

export default function MailAiAssistant({
    messageId,
    folder,
    status,
    templates,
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

    async function generate(nextTemplate = templateUuid, nextInstruction = instruction) {
        setLoading(true);
        setError('');
        setConfirmSend(false);

        try {
            const payload = await postDraft({
                message: messageId,
                mode: 'ai_mode',
                instruction: nextInstruction,
                template_uuid: nextTemplate,
                folder,
                status,
            });
            setDraft(payload);
        } catch (caught) {
            setDraft(null);
            setError(caught instanceof Error ? caught.message : t('mailAiFailed'));
        } finally {
            setLoading(false);
        }
    }

    function openMode(nextTemplate = '') {
        setTemplateUuid(nextTemplate);
        setModeOpen(true);
        setPickerOpen(false);
        void generate(nextTemplate, instruction);
    }

    function applyTemplateNow(template: MailTemplateOption) {
        onApply({
            to: '',
            cc: '',
            subject: template.subject,
            body: template.body,
        });
        setPickerOpen(false);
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
                                : 'inline-flex min-h-11 items-center justify-center gap-1 rounded-md border border-border bg-background px-2 text-xs touch-manipulation hover:bg-muted sm:text-sm'
                        }
                        onClick={stopMailRowAction}
                        onPointerDown={stopMailRowAction}
                    >
                        <SparklesIcon className="size-4" />
                        {compact ? null : t('mailAiAssistant')}
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" onClick={stopMailRowAction}>
                    <DropdownMenuItem
                        className="min-h-11"
                        onSelect={() => onReplyBack(messageId)}
                    >
                        {t('mailAiReplyBack')}
                    </DropdownMenuItem>
                    <DropdownMenuItem className="min-h-11" onSelect={() => openMode()}>
                        {t('mailAiOpenMode')}
                    </DropdownMenuItem>
                    <DropdownMenuItem className="min-h-11" onSelect={() => setPickerOpen(true)}>
                        {t('mailAiSelectTemplate')}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <Dialog open={pickerOpen} onOpenChange={setPickerOpen}>
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{t('mailAiSelectTemplate')}</DialogTitle>
                        <DialogDescription>{t('mailAiTemplateHelp')}</DialogDescription>
                    </DialogHeader>
                    <input
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder={t('mailAiSearchTemplates')}
                        className="h-11 w-full rounded-md border border-border bg-background px-3 text-sm"
                    />
                    <div className="grid max-h-72 gap-2 overflow-y-auto">
                        {filtered.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('mailAiNoTemplates')}</p>
                        ) : (
                            filtered.map((template) => (
                                <div key={template.uuid} className="rounded-md border border-border p-3">
                                    <p className="text-sm font-medium">{template.name}</p>
                                    <p className="text-xs text-muted-foreground">{template.subject}</p>
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        <Button type="button" variant="outline" className="min-h-11" onClick={() => applyTemplateNow(template)}>
                                            {t('mailAiInsertTemplate')}
                                        </Button>
                                        <Button type="button" className="min-h-11" onClick={() => openMode(template.uuid)}>
                                            {t('mailAiFillTemplate')}
                                        </Button>
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                </DialogContent>
            </Dialog>

            <Dialog open={modeOpen} onOpenChange={setModeOpen}>
                <DialogContent className="max-h-[calc(100dvh-1.5rem)] max-w-3xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{t('mailAiModeTitle')}</DialogTitle>
                        <DialogDescription>{t('mailAiModeHelp')}</DialogDescription>
                    </DialogHeader>
                    {selectedTemplate ? (
                        <p className="text-sm text-muted-foreground">
                            {t('mailAiUsingTemplate')}: {selectedTemplate.name}
                        </p>
                    ) : null}
                    <label className="grid gap-1 text-sm">
                        <span className="font-medium">{t('mailAiInstruction')}</span>
                        <textarea
                            value={instruction}
                            onChange={(event) => setInstruction(event.target.value)}
                            placeholder={t('mailAiInstructionHint')}
                            className="min-h-20 rounded-md border border-border bg-background px-3 py-2 text-sm"
                        />
                    </label>
                    {loading ? (
                        <div className="grid gap-2" aria-busy="true" aria-live="polite">
                            <div className="h-4 w-2/3 animate-pulse rounded bg-muted" />
                            <div className="h-4 w-full animate-pulse rounded bg-muted" />
                            <div className="h-24 w-full animate-pulse rounded bg-muted" />
                        </div>
                    ) : null}
                    {error ? (
                        <div className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive">
                            <p>{error}</p>
                            <div className="mt-2 flex flex-wrap gap-2">
                                <Button type="button" variant="outline" className="min-h-11" onClick={() => setModeOpen(false)}>
                                    {t('mailAiEditManually')}
                                </Button>
                                {selectedTemplate ? (
                                    <Button type="button" variant="outline" className="min-h-11" onClick={() => applyTemplateNow(selectedTemplate)}>
                                        {t('mailAiInsertTemplate')}
                                    </Button>
                                ) : null}
                            </div>
                        </div>
                    ) : null}
                    {draft && !loading ? (
                        <div className="grid gap-2 text-sm">
                            <p><span className="font-medium">To:</span> {draft.to || '—'}</p>
                            <p><span className="font-medium">Cc:</span> {draft.cc || '—'}</p>
                            <p><span className="font-medium">Subject:</span> {draft.subject}</p>
                            <div className="rounded-md border border-border bg-muted/40 p-3 whitespace-pre-wrap">
                                {draft.body.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim()}
                            </div>
                            {draft.flags && draft.flags.length > 0 ? (
                                <ul className="list-disc ps-5 text-amber-800 dark:text-amber-200">
                                    {draft.flags.map((flag) => (
                                        <li key={flag}>{flag}</li>
                                    ))}
                                </ul>
                            ) : null}
                            {draft.fallback ? <p className="text-muted-foreground">{draft.message}</p> : null}
                        </div>
                    ) : null}
                    {confirmSend && draft ? (
                        <p className="rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm">
                            {t('mailAiSendConfirm')}
                        </p>
                    ) : null}
                    <DialogFooter>
                        <Button type="button" variant="outline" className="min-h-11" disabled={loading} onClick={() => void generate()}>
                            {t('mailAiRegenerate')}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            disabled={!draft || loading}
                            onClick={() => {
                                if (draft) {
                                    onApply(draft);
                                    setModeOpen(false);
                                }
                            }}
                        >
                            {t('mailAiApply')}
                        </Button>
                        <Button
                            type="button"
                            className="min-h-11"
                            disabled={!draft || loading}
                            onClick={() => {
                                if (!draft) {
                                    return;
                                }

                                if (!confirmSend) {
                                    setConfirmSend(true);

                                    return;
                                }

                                onSend(draft);
                                setModeOpen(false);
                            }}
                        >
                            {confirmSend ? t('mailAiSendNow') : t('mailAiSend')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
