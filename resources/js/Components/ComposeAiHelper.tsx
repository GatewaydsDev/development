import type { MailTemplateOption } from '@/Pages/Email/ComposeMail';
import { fillTemplateTokens } from '@/lib/composeTemplateTokens';
import { ArrowUpIcon, SparklesIcon } from 'lucide-react';
import { KeyboardEvent, useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

type ComposeRecordOption = {
    uuid: string;
    source: string;
    name: string;
    detail?: string;
    city?: string;
    type?: string;
    table?: string;
};

type ComposeAiHelperProps = {
    to: string;
    subject: string;
    body: string;
    templates: MailTemplateOption[];
    selectedTemplateUuid?: string;
    selectedTemplateName?: string;
    selectedTemplateCategory?: string;
    knownValues?: Record<string, string>;
    open?: boolean;
    onApply: (draft: { subject: string; body: string; values?: Record<string, string>; replaceOnly?: boolean }) => void;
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

function templateSuggestions(category: string, name: string): { id: string; labelKey: string }[] {
    const title = name.toLowerCase();
    const group = `${category} ${name}`.toLowerCase();

    if (title.includes('follow') || group.includes('follow')) {
        return [
            { id: 'fill_company', labelKey: 'composeAiFillCompany' },
            { id: 'fill_details', labelKey: 'composeAiFillFollowUp' },
        ];
    }

    if (title.includes('introduc') || title.includes('company')) {
        return [
            { id: 'fill_company', labelKey: 'composeAiFillCompany' },
            { id: 'fill_details', labelKey: 'composeAiFillIntro' },
        ];
    }

    if (group.includes('quote') || group.includes('rfq') || group.includes('bid')) {
        return [
            { id: 'fill_company', labelKey: 'composeAiFillCompany' },
            { id: 'fill_details', labelKey: 'composeAiFillQuote' },
        ];
    }

    return [
        { id: 'fill_company', labelKey: 'composeAiFillCompany' },
        { id: 'fill_details', labelKey: 'composeAiFillKnown' },
    ];
}

export default function ComposeAiHelper({
    to,
    subject,
    body,
    templates,
    selectedTemplateUuid = '',
    selectedTemplateName = '',
    selectedTemplateCategory = '',
    knownValues = {},
    open = true,
    onApply,
}: ComposeAiHelperProps) {
    const { t } = useTranslation('mail');
    const [instruction, setInstruction] = useState('');
    const [templateUuid, setTemplateUuid] = useState(selectedTemplateUuid);
    const suggestions = selectedTemplateUuid !== ''
        ? templateSuggestions(selectedTemplateCategory, selectedTemplateName)
        : [];
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [turns, setTurns] = useState<ChatTurn[]>([]);
    const [records, setRecords] = useState<ComposeRecordOption[]>([]);
    const [recordTable, setRecordTable] = useState('');
    const [recordQuery, setRecordQuery] = useState('');
    const [pendingRecord, setPendingRecord] = useState<ComposeRecordOption | null>(null);
    const [pendingChip, setPendingChip] = useState('fill_company');
    const nextId = useRef(1);
    const scroller = useRef<HTMLDivElement>(null);
    const field = useRef<HTMLTextAreaElement>(null);

    useEffect(() => {
        scroller.current?.scrollTo({ top: scroller.current.scrollHeight, behavior: 'smooth' });
    }, [turns, busy, records, pendingRecord]);

    useEffect(() => {
        if (selectedTemplateUuid !== '') {
            setTemplateUuid(selectedTemplateUuid);
        }
    }, [selectedTemplateUuid]);

    const resizeField = () => {
        const node = field.current;

        if (!node) {
            return;
        }

        node.style.height = 'auto';
        node.style.height = `${Math.min(node.scrollHeight, 120)}px`;
    };

    const addTurn = (role: ChatTurn['role'], content: string, extra: Partial<ChatTurn> = {}) => {
        const id = nextId.current;
        nextId.current += 1;
        setTurns((current) => [...current, { id, role, content, ...extra }]);
    };

    const generate = async (chip = '', promptOverride = '', record?: ComposeRecordOption) => {
        if (busy) {
            return;
        }

        const typed = (promptOverride || instruction).trim();
        const prompt = typed || (chip !== '' ? t(CHIPS.find((item) => item.id === chip)?.labelKey ?? suggestions.find((item) => item.id === chip)?.labelKey ?? 'composeAiIntro') : '');

        if (prompt === '' && templateUuid === '' && chip !== 'fill_company' && chip !== 'fill_details' && chip !== 'fill_user' && chip !== 'fill_project') {
            setError(t('composeAiNeedPrompt'));
            return;
        }

        const userText = record
            ? t('composeAiConfirmCompany', { name: record.name })
            : (prompt !== '' ? prompt : (templates.find((template) => template.uuid === templateUuid)?.name ?? t('composeAiGenerate')));
        addTurn('user', userText);
        setInstruction('');
        setBusy(true);
        setError('');

        try {
            const selectedTable = record?.table || recordTable;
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
                    company_uuid: selectedTable === 'companies' || selectedTable === '' ? (record?.uuid ?? '') : '',
                    company_source: selectedTable === 'companies' || selectedTable === '' ? (record?.source ?? '') : '',
                    record_uuid: record?.uuid ?? '',
                    record_table: record ? selectedTable : '',
                    record_source: record?.source ?? '',
                    known_values: knownValues,
                }),
            });
            const payload = await response.json().catch(() => ({})) as {
                action?: string;
                table?: string | null;
                message?: string;
                subject?: string;
                body?: string;
                fallback?: boolean;
                fill_variables?: boolean;
                values?: Record<string, string>;
                variables?: Record<string, string>;
                records?: ComposeRecordOption[];
                companies?: ComposeRecordOption[];
                needs_company?: boolean;
                replace_only?: boolean;
            };

            if (!response.ok) {
                throw new Error(payload.message || t('composeAiFailed'));
            }

            const pickerRecords = payload.records?.length
                ? payload.records
                : (payload.companies ?? []).map((company) => ({
                    ...company,
                    detail: company.detail || company.city || company.type || '',
                    table: company.table || 'companies',
                }));

            if (payload.action === 'SHOW_RECORD_PICKER' || payload.needs_company) {
                setRecords(pickerRecords);
                setRecordTable(payload.table || pickerRecords[0]?.table || 'companies');
                setPendingRecord(null);
                setPendingChip(chip !== '' ? chip : pendingChip);
                addTurn('assistant', payload.message || (pickerRecords.length > 0 ? t('composeAiPickRecord') : t('composeAiNoRecords')));
                return;
            }

            const values = payload.variables && Object.keys(payload.variables).length > 0
                ? payload.variables
                : payload.values;

            if (!payload.body && !values) {
                throw new Error(payload.message || t('composeAiFailed'));
            }

            onApply({
                subject: payload.subject ?? '',
                body: payload.body ?? body,
                values,
                replaceOnly: Boolean(payload.replace_only || values),
            });
            setRecords([]);
            setPendingRecord(null);
            addTurn(
                'assistant',
                payload.message || (values ? t('composeAiTemplateReady') : (payload.fallback ? t('composeAiFallback') : t('composeAiReady'))),
                {
                    subject: fillTemplateTokens(payload.subject ?? subject, values ?? {}),
                    body: payload.replace_only ? undefined : fillTemplateTokens(payload.body ?? '', values ?? {}),
                },
            );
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

    const visibleRecords = records.filter((record) => {
        const query = recordQuery.trim().toLowerCase();

        if (query === '') {
            return true;
        }

        return `${record.name} ${record.detail ?? ''} ${record.city ?? ''} ${record.type ?? ''}`.toLowerCase().includes(query);
    });

    if (!open) {
        return null;
    }

    return (
        <div className="compose-ai-panel border-b border-border bg-background">
            <div className="mx-auto flex w-full max-w-3xl flex-col px-3 py-3">
                <div className="mb-2 flex items-center gap-2">
                    <span className="inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                        <SparklesIcon className="size-3.5" aria-hidden="true" />
                    </span>
                    <p className="min-w-0 flex-1 truncate text-sm font-medium text-foreground">{t('composeAiTitle')}</p>
                    <p className="hidden text-xs text-muted-foreground sm:block">{t('composeAiHelp')}</p>
                </div>

                <div ref={scroller} className="mb-3 flex max-h-72 min-h-[9.5rem] flex-col gap-4 overflow-y-auto px-1 py-1" aria-live="polite">
                    {turns.length === 0 && !busy ? (
                        <div className="flex flex-1 flex-col items-center justify-center px-2 py-3 text-center">
                            <p className="text-lg font-medium tracking-tight text-foreground">{t('composeAiGreeting')}</p>
                            <p className="mt-1 max-w-md text-sm text-muted-foreground">{t('composeAiPlaceholder')}</p>
                            <div className="mt-4 flex flex-wrap justify-center gap-2">
                                {suggestions.map((chip) => (
                                    <button
                                        key={chip.id}
                                        type="button"
                                        disabled={busy}
                                        className="rounded-full border border-emerald-600/40 bg-emerald-50 px-3 py-1.5 text-sm text-emerald-900 hover:bg-emerald-100 disabled:opacity-50 dark:border-emerald-400/40 dark:bg-emerald-950/40 dark:text-emerald-100 dark:hover:bg-emerald-900/50"
                                        onClick={() => void generate(chip.id, t(chip.labelKey))}
                                    >
                                        {t(chip.labelKey)}
                                    </button>
                                ))}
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
                    {records.length > 0 ? (
                        <div className="rounded-2xl border border-border bg-muted/30 p-3">
                            {pendingRecord ? (
                                <div className="grid gap-3">
                                    <p className="text-sm text-foreground">{t('composeAiConfirmPrompt', { name: pendingRecord.name })}</p>
                                    <p className="text-xs text-muted-foreground">
                                        {[pendingRecord.detail, pendingRecord.city, pendingRecord.type].filter((part) => (part ?? '') !== '').join(' · ')}
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            disabled={busy}
                                            className="rounded-full bg-foreground px-3 py-1.5 text-sm text-background disabled:opacity-50"
                                            onClick={() => void generate(pendingChip, pendingChip === 'fill_company' ? t('composeAiFillCompany') : '', pendingRecord)}
                                        >
                                            {t('composeAiConfirmYes')}
                                        </button>
                                        <button
                                            type="button"
                                            disabled={busy}
                                            className="rounded-full border border-border px-3 py-1.5 text-sm text-foreground hover:bg-muted disabled:opacity-50"
                                            onClick={() => setPendingRecord(null)}
                                        >
                                            {t('composeAiConfirmNo')}
                                        </button>
                                    </div>
                                </div>
                            ) : (
                                <div className="grid gap-2">
                                    <input
                                        value={recordQuery}
                                        onChange={(event) => setRecordQuery(event.target.value)}
                                        placeholder={t('composeAiSearchRecords')}
                                        className="h-9 rounded-full border border-border bg-background px-3 text-sm text-foreground outline-none"
                                        aria-label={t('composeAiSearchRecords')}
                                    />
                                    <div className="grid max-h-40 gap-1 overflow-y-auto">
                                        {visibleRecords.map((record) => (
                                            <button
                                                key={`${record.table ?? recordTable}-${record.source}-${record.uuid}`}
                                                type="button"
                                                disabled={busy}
                                                className="rounded-xl border border-border bg-background px-3 py-2 text-left text-sm text-foreground hover:bg-muted disabled:opacity-50"
                                                onClick={() => setPendingRecord(record)}
                                            >
                                                <span className="block font-medium">{record.name}</span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {[record.detail, record.city, record.type].filter((part) => (part ?? '') !== '').join(' · ')}
                                                </span>
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    ) : null}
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
                        {suggestions.map((chip) => (
                            <button
                                key={chip.id}
                                type="button"
                                disabled={busy}
                                className="shrink-0 rounded-full border border-emerald-600/40 bg-emerald-50 px-3 py-1 text-xs text-emerald-900 hover:bg-emerald-100 disabled:opacity-50 dark:border-emerald-400/40 dark:bg-emerald-950/40 dark:text-emerald-100"
                                onClick={() => void generate(chip.id, t(chip.labelKey))}
                            >
                                {t(chip.labelKey)}
                            </button>
                        ))}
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
