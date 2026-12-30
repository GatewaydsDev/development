import type { MailTemplateOption } from '@/Pages/Email/ComposeMail';
import { ArrowUpIcon, SparklesIcon } from 'lucide-react';
import { KeyboardEvent, useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

type ComposeAiHelperProps = {
    to: string;
    subject: string;
    body: string;
    templates: MailTemplateOption[];
    onApply: (draft: { subject: string; body: string }) => void;
};

type ChatTurn = {
    id: number;
    role: 'user' | 'assistant';
    content: string;
    subject?: string;
    body?: string;
};

const CHIPS = [
    { id: 'introduction', labelKey: 'composeAiIntro' },
    { id: 'follow_up', labelKey: 'composeAiFollowUp' },
    { id: 'rfq', labelKey: 'composeAiRfq' },
    { id: 'schedule', labelKey: 'composeAiSchedule' },
    { id: 'thanks', labelKey: 'composeAiThanks' },
] as const;

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

function plainText(html: string): string {
    return html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
}

export default function ComposeAiHelper({ to, subject, body, templates, onApply }: ComposeAiHelperProps) {
    const { t } = useTranslation('mail');
    const [instruction, setInstruction] = useState('');
    const [templateUuid, setTemplateUuid] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [turns, setTurns] = useState<ChatTurn[]>([]);
    const nextId = useRef(1);
    const scroller = useRef<HTMLDivElement>(null);
    const field = useRef<HTMLTextAreaElement>(null);

    useEffect(() => {
        scroller.current?.scrollTo({ top: scroller.current.scrollHeight, behavior: 'smooth' });
    }, [turns, busy]);

    const resizeField = () => {
        const node = field.current;

        if (!node) {
            return;
        }

        node.style.height = 'auto';
        node.style.height = `${Math.min(node.scrollHeight, 120)}px`;
    };

    const generate = async (chip = '', promptOverride = '') => {
        if (busy) {
            return;
        }

        const typed = (promptOverride || instruction).trim();
        const prompt = typed || (chip !== '' ? t(CHIPS.find((item) => item.id === chip)?.labelKey ?? 'composeAiIntro') : '');

        if (prompt === '' && templateUuid === '') {
            setError(t('composeAiNeedPrompt'));
            return;
        }

        const userText = prompt !== '' ? prompt : (templates.find((template) => template.uuid === templateUuid)?.name ?? t('composeAiGenerate'));
        const userId = nextId.current;
        nextId.current += 1;
        setTurns((current) => [...current, { id: userId, role: 'user', content: userText }]);
        setInstruction('');
        setBusy(true);
        setError('');

        try {
            const response = await fetch(route('mailbox.ai-compose'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    instruction: typed,
                    chip,
                    to,
                    subject,
                    body,
                    template_uuid: templateUuid,
                }),
            });
            const payload = await response.json().catch(() => ({})) as {
                message?: string;
                subject?: string;
                body?: string;
                fallback?: boolean;
            };

            if (!response.ok || !payload.body) {
                throw new Error(payload.message || t('composeAiFailed'));
            }

            onApply({
                subject: payload.subject ?? '',
                body: payload.body,
            });

            const assistantId = nextId.current;
            nextId.current += 1;
            setTurns((current) => [...current, {
                id: assistantId,
                role: 'assistant',
                content: payload.fallback ? t('composeAiFallback') : t('composeAiReady'),
                subject: payload.subject ?? '',
                body: payload.body,
            }]);
        } catch (caught) {
            setError(caught instanceof Error ? caught.message : t('composeAiFailed'));
        } finally {
            setBusy(false);
            requestAnimationFrame(() => {
                resizeField();
                field.current?.focus();
            });
        }
    };

    const onKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            event.stopPropagation();
            void generate();
        }
    };

    return (
        <div className="border-b border-border bg-background">
            <div className="mx-auto flex w-full max-w-3xl flex-col px-3 py-3">
                <div className="mb-2 flex items-center gap-2">
                    <span className="inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                        <SparklesIcon className="size-3.5" aria-hidden="true" />
                    </span>
                    <p className="min-w-0 flex-1 truncate text-sm font-medium text-foreground">{t('composeAiTitle')}</p>
                    <p className="hidden text-xs text-muted-foreground sm:block">{t('composeAiHelp')}</p>
                </div>

                <div ref={scroller} className="mb-3 flex max-h-64 min-h-[9.5rem] flex-col gap-4 overflow-y-auto px-1 py-1" aria-live="polite">
                    {turns.length === 0 && !busy ? (
                        <div className="flex flex-1 flex-col items-center justify-center px-2 py-3 text-center">
                            <p className="text-lg font-medium tracking-tight text-foreground">{t('composeAiGreeting')}</p>
                            <p className="mt-1 max-w-md text-sm text-muted-foreground">{t('composeAiPlaceholder')}</p>
                            <div className="mt-4 flex flex-wrap justify-center gap-2">
                                {CHIPS.map((chip) => (
                                    <button
                                        key={chip.id}
                                        type="button"
                                        disabled={busy}
                                        className="rounded-full border border-border px-3 py-1.5 text-sm text-foreground hover:bg-muted disabled:opacity-50"
                                        onClick={() => void generate(chip.id)}
                                    >
                                        {t(chip.labelKey)}
                                    </button>
                                ))}
                            </div>
                        </div>
                    ) : (
                        turns.map((turn) => (
                            turn.role === 'user' ? (
                                <div key={turn.id} className="ml-auto max-w-[85%] whitespace-pre-wrap break-words rounded-3xl bg-muted px-4 py-2.5 text-sm leading-6 text-foreground">
                                    {turn.content}
                                </div>
                            ) : (
                                <div key={turn.id} className="flex items-start gap-2.5">
                                    <span className="mt-0.5 inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                                        <SparklesIcon className="size-3" aria-hidden="true" />
                                    </span>
                                    <div className="min-w-0 flex-1 text-sm leading-6 text-foreground">
                                        <p>{turn.content}</p>
                                        {turn.subject || turn.body ? (
                                            <div className="mt-2 rounded-2xl border border-border bg-muted/40 px-3 py-3">
                                                {turn.subject ? <p className="font-medium">{turn.subject}</p> : null}
                                                {turn.body ? <p className="mt-1 whitespace-pre-wrap text-muted-foreground">{plainText(turn.body)}</p> : null}
                                            </div>
                                        ) : null}
                                    </div>
                                </div>
                            )
                        ))
                    )}
                    {busy ? (
                        <div className="flex items-center gap-2.5 text-muted-foreground" role="status">
                            <span className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                                <SparklesIcon className="size-3" aria-hidden="true" />
                            </span>
                            <span className="ai-assistant-typing inline-flex items-center gap-1" aria-label={t('composeAiWorking')}>
                                <span />
                                <span />
                                <span />
                            </span>
                        </div>
                    ) : null}
                </div>

                {turns.length > 0 ? (
                    <div className="mb-2 flex gap-2 overflow-x-auto pb-1">
                        {CHIPS.map((chip) => (
                            <button
                                key={chip.id}
                                type="button"
                                disabled={busy}
                                className="shrink-0 rounded-full border border-border px-3 py-1 text-xs text-foreground hover:bg-muted disabled:opacity-50"
                                onClick={() => void generate(chip.id)}
                            >
                                {t(chip.labelKey)}
                            </button>
                        ))}
                    </div>
                ) : null}

                {templates.length > 0 ? (
                    <label className="mb-2 grid gap-1 text-xs text-muted-foreground">
                        {t('composeAiTemplate')}
                        <select
                            value={templateUuid}
                            onChange={(event) => setTemplateUuid(event.target.value)}
                            className="h-9 rounded-full border border-border bg-background px-3 text-sm text-foreground"
                            aria-label={t('composeAiTemplate')}
                        >
                            <option value="">{t('composeAiNoTemplate')}</option>
                            {templates.map((template) => (
                                <option key={template.uuid} value={template.uuid}>{template.name}</option>
                            ))}
                        </select>
                    </label>
                ) : null}

                {error ? <p className="mb-2 px-2 text-xs text-destructive">{error}</p> : null}

                <div className="relative">
                    <textarea
                        ref={field}
                        value={instruction}
                        rows={1}
                        maxLength={1000}
                        placeholder={t('composeAiAsk')}
                        className="max-h-28 min-h-14 w-full resize-none rounded-[1.6rem] border border-border bg-background py-3 pl-4 pr-14 pb-12 text-sm shadow-sm outline-none ring-0 placeholder:text-muted-foreground focus:outline-none focus:ring-0"
                        onChange={(event) => {
                            setInstruction(event.target.value);
                            resizeField();
                        }}
                        onKeyDown={onKeyDown}
                    />
                    <button
                        type="button"
                        className="absolute bottom-3 right-4 inline-flex size-8 items-center justify-center rounded-full bg-foreground text-background disabled:opacity-30"
                        disabled={busy || (instruction.trim() === '' && templateUuid === '')}
                        aria-label={t('composeAiGenerate')}
                        onClick={() => void generate()}
                    >
                        <ArrowUpIcon className="size-4" />
                    </button>
                </div>
                <p className="mt-2 px-2 text-center text-[11px] leading-4 text-muted-foreground">{t('composeAiEnterHint')}</p>
            </div>
        </div>
    );
}
