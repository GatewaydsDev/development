import CreatableSelect from '@/Components/CreatableSelect';
import Steps from '@/Components/Steps';
import SimpleSelect from '@/Components/ContactDirectory/SimpleSelect';
import FormActionFab from '@/Components/FormActionFab';
import InputError from '@/Components/InputError';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import {
    applySamplePreview,
    createSection,
    EMAIL_BRAND_PRESETS,
    EMAIL_SECTION_LABELS,
    flattenSamplePreview,
    parseTemplateBody,
    renderTemplateBody,
    SAMPLE_PREVIEW,
    starterSections,
    type CompanyBrand,
    type EmailSection,
    type EmailSectionAlign,
    type EmailSectionPadding,
    type EmailSectionType,
} from '@/lib/emailTemplateBuilder';
import { requestValidationScroll } from '@/lib/scrollToValidationError';
import { cn } from '@/lib/utils';
import {
    ArrowDownIcon,
    ArrowUpIcon,
    CopyIcon,
    MonitorIcon,
    PlusIcon,
    SmartphoneIcon,
    SparklesIcon,
    Trash2Icon,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type DragEvent, type FormEvent, type KeyboardEvent } from 'react';
import { toast } from 'sonner';

type FieldTable = { table: string; fields: { key: string; label: string }[] };

type Props = {
    editing: boolean;
    saving: boolean;
    importing: boolean;
    errors: Record<string, string>;
    categories: { id: string; name: string }[];
    visibilityOptions: { value: string; label: string }[];
    fieldTables: FieldTable[];
    canPickTableFields: boolean;
    placeholders: Record<string, string>;
    companyBrand: CompanyBrand;
    editorKey: number;
    draftName: string;
    draftCategory: string;
    draftSubject: string;
    draftBody: string;
    draftVisibility: string;
    onName: (value: string) => void;
    onCategory: (value: string) => void;
    onSubject: (value: string) => void;
    onBody: (value: string) => void;
    onVisibility: (value: string) => void;
    onLoadFile: () => void;
    onCancel: () => void;
    onSubmit: (event: FormEvent) => void;
};

const STEP_DETAILS = 'details';
const STEP_DESIGN = 'design';
const STEP_PREVIEW = 'preview';

const CHIPS = [
    { id: 'rfq', label: 'Supplier Quote Request (RFQ)' },
    { id: 'follow_up', label: 'Bid Follow-Up' },
    { id: 'intro', label: 'Client Introduction' },
    { id: 'schedule', label: 'Project Schedule Update' },
    { id: 'footer', label: 'Add Company Info & NDA Footer' },
];

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export default function EmailTemplateBuilder({
    editing,
    saving,
    importing,
    errors,
    categories,
    visibilityOptions,
    fieldTables,
    canPickTableFields,
    placeholders,
    companyBrand,
    editorKey,
    draftName,
    draftCategory,
    draftSubject,
    draftBody,
    draftVisibility,
    onName,
    onCategory,
    onSubject,
    onBody,
    onVisibility,
    onLoadFile,
    onCancel,
    onSubmit,
}: Props) {
    const [step, setStep] = useState(STEP_DETAILS);
    const [sections, setSections] = useState<EmailSection[]>(() => parseTemplateBody(draftBody, companyBrand));
    const [selectedId, setSelectedId] = useState<string | null>(sections[0]?.id ?? null);
    const [previewMode, setPreviewMode] = useState<'desktop' | 'mobile'>('desktop');
    const [samplePreview, setSamplePreview] = useState(true);
    const [sampleTable, setSampleTable] = useState('Contacts');
    const [aiPrompt, setAiPrompt] = useState('');
    const [aiBusy, setAiBusy] = useState(false);
    const [aiMode, setAiMode] = useState<'full' | 'section'>('full');
    const [stepErrors, setStepErrors] = useState<Record<string, string>>({});
    const fieldErrors = { ...stepErrors, ...errors };
    const [aiTurns, setAiTurns] = useState<Array<{ id: number; role: 'user' | 'assistant'; content: string }>>([]);
    const aiNextId = useRef(1);
    const aiScroller = useRef<HTMLDivElement>(null);
    const aiField = useRef<HTMLTextAreaElement>(null);
    const [fieldName, setFieldName] = useState('');
    const [selectedTable, setSelectedTable] = useState('');
    const [fieldRows, setFieldRows] = useState<{ key: string; label: string }[]>([]);
    const imageRef = useRef<HTMLInputElement>(null);
    const activeEditor = useRef<HTMLElement | null>(null);

    useEffect(() => {
        const next = parseTemplateBody(draftBody, companyBrand);
        setSections(next);
        setSelectedId(next[0]?.id ?? null);
        setStep(STEP_DETAILS);
        setAiPrompt('');
        setAiTurns([]);
        setAiMode('full');
        setStepErrors({});
    }, [editorKey]);

    useEffect(() => {
        if (errors.name || errors.category || errors.subject || errors.visibility) {
            setStep(STEP_DETAILS);
        } else if (errors.body) {
            setStep(STEP_DESIGN);
        }

        if (Object.keys(errors).length > 0) {
            requestValidationScroll();
        }
    }, [errors]);

    useEffect(() => {
        aiScroller.current?.scrollTo({ top: aiScroller.current.scrollHeight, behavior: 'smooth' });
    }, [aiTurns, aiBusy]);

    const selected = sections.find((section) => section.id === selectedId) ?? sections[0] ?? null;
    const html = useMemo(() => renderTemplateBody(sections), [sections]);
    const previewHtml = samplePreview ? applySamplePreview(html, flattenSamplePreview(companyBrand)) : html;
    const previewSubject = samplePreview ? applySamplePreview(draftSubject, flattenSamplePreview(companyBrand)) : draftSubject;

    const commit = (next: EmailSection[]) => {
        setSections(next);
        onBody(renderTemplateBody(next));
    };

    const updateSelected = (patch: Partial<EmailSection> | ((section: EmailSection) => EmailSection)) => {
        if (!selected) {
            return;
        }

        commit(sections.map((section) => {
            if (section.id !== selected.id) {
                return section;
            }

            return typeof patch === 'function' ? patch(section) : { ...section, ...patch };
        }));
    };

    const addSection = (type: EmailSectionType) => {
        const section = createSection(type, companyBrand);
        const next = [...sections, section];
        commit(next);
        setSelectedId(section.id);
        setStep(STEP_DESIGN);
    };

    const moveSection = (id: string, direction: -1 | 1) => {
        const index = sections.findIndex((section) => section.id === id);
        const target = index + direction;

        if (index < 0 || target < 0 || target >= sections.length) {
            return;
        }

        const next = [...sections];
        [next[index], next[target]] = [next[target], next[index]];
        commit(next);
    };

    const insertToken = (key: string) => {
        const token = `{{${key}}}`;
        const editor = activeEditor.current;

        if (editor && editor.isContentEditable) {
            editor.focus();
            document.execCommand('insertText', false, token);
            updateSelected({ body: editor.innerHTML });
            return;
        }

        if (selected?.type === 'text' || selected?.type === 'company' || selected?.type === 'footer' || selected?.type === 'header') {
            updateSelected({ body: `${selected.body}${token}` });
            return;
        }

        onSubject(`${draftSubject}${token}`);
    };

    const addField = (label: string, key?: string) => {
        const name = label.trim();
        const token = (key ?? name.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '')).slice(0, 80);

        if (name === '' || token === '') {
            toast.error('Enter a field name.');
            return;
        }

        setFieldRows((rows) => rows.some((row) => row.key === token) ? rows : [...rows, { key: token, label: name }]);
        setFieldName('');

        if (selected?.type === 'fields') {
            updateSelected((section) => ({
                ...section,
                fields: section.fields.some((field) => field.key === token) ? section.fields : [...section.fields, { key: token, label: name }],
            }));
        }
    };

    const applyChip = (chip: (typeof CHIPS)[number]) => {
        if (aiBusy) {
            return;
        }

        const mode = chip.id === 'footer' ? 'section' : 'full';
        const userId = aiNextId.current;
        aiNextId.current += 1;
        setAiTurns((current) => [...current, { id: userId, role: 'user', content: chip.label }]);
        applyStarter(mode, starterSections(chip.id, companyBrand));
        const assistantId = aiNextId.current;
        aiNextId.current += 1;
        setAiTurns((current) => [...current, { id: assistantId, role: 'assistant', content: 'A starter layout was added. Review Design & sections, then save when you are ready.' }]);
    };

    const runAi = async (mode: 'full' | 'section', chip = '', promptOverride = '') => {
        if (aiBusy) {
            return;
        }

        const prompt = promptOverride.trim() || aiPrompt.trim() || CHIPS.find((item) => item.id === chip)?.label || '';

        if (prompt === '') {
            toast.error('Describe the email you want to build.');
            return;
        }

        const userId = aiNextId.current;
        aiNextId.current += 1;
        setAiTurns((current) => [...current, { id: userId, role: 'user', content: prompt }]);
        setAiPrompt('');
        setAiBusy(true);

        const reply = (content: string) => {
            const assistantId = aiNextId.current;
            aiNextId.current += 1;
            setAiTurns((current) => [...current, { id: assistantId, role: 'assistant', content }]);
        };

        try {
            const response = await fetch(route('contact-directory.email-templates.ai-build'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({ prompt, mode, chip }),
            });
            const payload = await response.json().catch(() => ({})) as {
                message?: string;
                name?: string;
                category?: string;
                subject?: string;
                body?: string;
                sections?: EmailSection[];
                fallback?: boolean;
            };

            if (!response.ok) {
                const starter = starterSections(chip || 'footer', companyBrand);
                applyStarter(mode, starter);
                reply('AI was unavailable, so a starter layout was added. Review Design & sections, then save when you are ready.');
                toast.error(payload.message || 'AI was unavailable, so a starter layout was added.');
                return;
            }

            if (mode === 'full') {
                if (payload.name) onName(payload.name);
                if (payload.category) onCategory(payload.category);
                if (payload.subject) onSubject(payload.subject);
            }

            const nextSections = Array.isArray(payload.sections) && payload.sections.length > 0
                ? (mode === 'section' ? [...sections, ...payload.sections] : payload.sections)
                : parseTemplateBody(payload.body ?? '', companyBrand);

            commit(nextSections);
            setSelectedId(nextSections[0]?.id ?? null);
            setStep(STEP_DESIGN);
            reply(payload.fallback
                ? 'A starter layout was added. Review Design & sections, then save when you are ready.'
                : 'The template is ready in Design & sections. Review it, then save when you are ready.');
            toast.success(payload.fallback ? 'Starter layout added.' : 'AI filled the template.');
        } catch {
            const starter = starterSections(chip || 'footer', companyBrand);
            applyStarter(mode, starter);
            reply('AI was unavailable, so a starter layout was added. Review Design & sections, then save when you are ready.');
            toast.error('AI was unavailable, so a starter layout was added.');
        } finally {
            setAiBusy(false);
            requestAnimationFrame(() => aiField.current?.focus());
        }
    };

    const applyStarter = (mode: 'full' | 'section', starter: ReturnType<typeof starterSections>) => {
        if (mode === 'full') {
            onName(starter.name);
            onCategory(starter.category);
            onSubject(starter.subject);
            commit(starter.sections);
            setSelectedId(starter.sections[0]?.id ?? null);
        } else {
            const extra = starter.sections.filter((section) => section.type === 'company' || section.type === 'footer');
            commit([...sections, ...extra]);
        }

        setStep(STEP_DESIGN);
    };

    const uploadBackground = async (file: File) => {
        const data = new FormData();
        data.append('image', file);

        const response = await fetch(route('contact-directory.email-templates.image'), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrfToken(),
            },
            credentials: 'same-origin',
            body: data,
        });
        const payload = await response.json().catch(() => ({})) as { url?: string; message?: string };

        if (!response.ok || !payload.url) {
            toast.error(payload.message || 'The image could not be uploaded.');
            return;
        }

        updateSelected((section) => ({
            ...section,
            style: { ...section.style, backgroundImage: payload.url ?? '' },
        }));
    };

    return (
        <form id="directory-template-form" noValidate onSubmit={onSubmit} className="flex min-w-0 flex-col gap-5 pb-28 lg:pb-6">
            <FormActionFab form="directory-template-form" cancelHref={route('contact-directory.email-templates.index')} saveLabel={editing ? 'Save changes' : 'Save template'} onCancel={onCancel} disabled={saving} />
            {Object.keys(errors).length > 0 && <div role="alert" className="text-sm text-destructive">{Object.values(errors).join(' ')}</div>}

            <div className="rounded-3xl border border-border bg-background px-3 py-3 shadow-sm">
                <div className="mb-2 flex items-center gap-2">
                    <span className="inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                        <SparklesIcon className="size-3.5" aria-hidden="true" />
                    </span>
                    <p className="min-w-0 flex-1 truncate text-sm font-medium text-foreground">Help me build with AI</p>
                    <p className="hidden text-xs text-muted-foreground sm:block">Does not send email</p>
                </div>

                <div ref={aiScroller} className="mb-3 flex max-h-64 min-h-[9.5rem] flex-col gap-4 overflow-y-auto px-1 py-1" aria-live="polite">
                    {aiTurns.length === 0 && !aiBusy ? (
                        <div className="flex flex-1 flex-col items-center justify-center px-2 py-3 text-center">
                            <p className="text-lg font-medium tracking-tight text-foreground">How can I help you build?</p>
                            <p className="mt-1 max-w-md text-sm text-muted-foreground">Write a supplier RFQ follow-up for a ballistic door bid</p>
                            <div className="mt-4 flex flex-wrap justify-center gap-2">
                                {CHIPS.map((chip) => (
                                    <button
                                        key={chip.id}
                                        type="button"
                                        disabled={aiBusy}
                                        className="rounded-full border border-border px-3 py-1.5 text-sm text-foreground hover:bg-muted disabled:opacity-50"
                                        onClick={() => applyChip(chip)}
                                    >
                                        {chip.label}
                                    </button>
                                ))}
                            </div>
                        </div>
                    ) : (
                        aiTurns.map((turn) => (
                            turn.role === 'user' ? (
                                <div key={turn.id} className="ml-auto max-w-[85%] whitespace-pre-wrap break-words rounded-3xl bg-muted px-4 py-2.5 text-sm leading-6 text-foreground">
                                    {turn.content}
                                </div>
                            ) : (
                                <div key={turn.id} className="flex items-start gap-2.5">
                                    <span className="mt-0.5 inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                                        <SparklesIcon className="size-3" aria-hidden="true" />
                                    </span>
                                    <p className="min-w-0 flex-1 text-sm leading-6 text-foreground">{turn.content}</p>
                                </div>
                            )
                        ))
                    )}
                    {aiBusy ? (
                        <div className="flex items-center gap-2.5 text-muted-foreground" role="status">
                            <span className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                                <SparklesIcon className="size-3" aria-hidden="true" />
                            </span>
                            <span className="ai-assistant-typing inline-flex items-center gap-1" aria-label="Building">
                                <span />
                                <span />
                                <span />
                            </span>
                        </div>
                    ) : null}
                </div>

                {aiTurns.length > 0 ? (
                    <div className="mb-2 flex gap-2 overflow-x-auto pb-1">
                        {CHIPS.map((chip) => (
                            <button
                                key={chip.id}
                                type="button"
                                disabled={aiBusy}
                                className="shrink-0 rounded-full border border-border px-3 py-1 text-xs text-foreground hover:bg-muted disabled:opacity-50"
                                onClick={() => applyChip(chip)}
                            >
                                {chip.label}
                            </button>
                        ))}
                    </div>
                ) : null}

                <div className="mb-2 flex flex-wrap gap-2">
                    <button
                        type="button"
                        className={cn('rounded-full border px-3 py-1 text-xs', aiMode === 'full' ? 'border-foreground bg-foreground text-background' : 'border-border text-foreground hover:bg-muted')}
                        onClick={() => setAiMode('full')}
                    >
                        Full template
                    </button>
                    <button
                        type="button"
                        className={cn('rounded-full border px-3 py-1 text-xs', aiMode === 'section' ? 'border-foreground bg-foreground text-background' : 'border-border text-foreground hover:bg-muted')}
                        onClick={() => setAiMode('section')}
                    >
                        Add section
                    </button>
                </div>

                <div className="relative">
                    <textarea
                        ref={aiField}
                        value={aiPrompt}
                        rows={1}
                        maxLength={2000}
                        placeholder="Ask anything"
                        className="max-h-28 min-h-14 w-full resize-none rounded-[1.6rem] border border-border bg-background py-3 pl-4 pr-14 pb-12 text-sm shadow-sm outline-none ring-0 placeholder:text-muted-foreground focus:outline-none focus:ring-0"
                        onChange={(event) => setAiPrompt(event.target.value)}
                        onKeyDown={(event: KeyboardEvent<HTMLTextAreaElement>) => {
                            if (event.key === 'Enter' && !event.shiftKey) {
                                event.preventDefault();
                                event.stopPropagation();
                                void runAi(aiMode);
                            }
                        }}
                    />
                    <button
                        type="button"
                        className="absolute bottom-3 right-4 inline-flex size-8 items-center justify-center rounded-full bg-foreground text-background disabled:opacity-30"
                        disabled={aiBusy || aiPrompt.trim() === ''}
                        aria-label="Build template"
                        onClick={() => void runAi(aiMode)}
                    >
                        <ArrowUpIcon className="size-4" />
                    </button>
                </div>
                <p className="mt-2 px-2 text-center text-[11px] leading-4 text-muted-foreground">Enter to send. Shift+Enter for a new line. This does not send email.</p>
            </div>

            <Steps
                key={editorKey}
                value={step}
                onValueChange={setStep}
                linear={!editing}
                finishLabel={editing ? 'Save changes' : 'Save template'}
                onFinish={() => {
                    const form = document.getElementById('directory-template-form');

                    if (form instanceof HTMLFormElement) {
                        form.requestSubmit();
                    }
                }}
                steps={[
                    {
                        id: STEP_DETAILS,
                        label: 'Details',
                        description: 'Name the template, choose a category, and write the subject.',
                        onBeforeNext: () => {
                            const nextErrors: Record<string, string> = {};

                            if (draftName.trim() === '') {
                                nextErrors.name = 'Enter a template name.';
                            }

                            if (draftCategory.trim() === '') {
                                nextErrors.category = 'Choose or add a category.';
                            }

                            if (draftSubject.trim() === '') {
                                nextErrors.subject = 'Enter a subject.';
                            }

                            setStepErrors(nextErrors);

                            if (Object.keys(nextErrors).length > 0) {
                                requestValidationScroll();
                                return false;
                            }

                            return true;
                        },
                        content: (
                <Card>
                    <CardContent className="grid gap-4 pt-6 md:grid-cols-2">
                        <div>
                            <label htmlFor="template-name" className="mb-2 block text-sm font-medium text-emerald-700 dark:text-emerald-300">Name</label>
                            <TextInput id="template-name" aria-invalid={Boolean(fieldErrors.name)} className={cn('h-11 w-full min-w-0 border-border', fieldErrors.name && 'validation-invalid')} value={draftName} onChange={(event) => { onName(event.target.value); setStepErrors((current) => ({ ...current, name: '' })); }} />
                            <InputError fieldId="template-name" message={fieldErrors.name} />
                        </div>
                        <CreatableSelect
                            id="template-category"
                            label="Category"
                            value={draftCategory}
                            options={categories}
                            popup
                            allowCreate
                            showCreateFooter
                            entityLabel="category"
                            placeholder="Select or add a category"
                            hint="Select an existing category, or add a new one."
                            error={fieldErrors.category}
                            onChange={(id) => {
                                const next = categories.find((option) => String(option.id) === String(id));
                                onCategory(next ? String(next.id) : String(id));
                                setStepErrors((current) => ({ ...current, category: '' }));
                            }}
                            onCreateName={(name) => {
                                onCategory(name.trim().slice(0, 255));
                                setStepErrors((current) => ({ ...current, category: '' }));
                            }}
                        />
                        <SimpleSelect id="template-visibility" label="Visibility" value={draftVisibility} onChange={onVisibility} error={fieldErrors.visibility} options={visibilityOptions} />
                        <div className="flex items-end">
                            <Button type="button" variant="outline" disabled={importing} onClick={onLoadFile}>{importing ? 'Loading…' : 'Load file'}</Button>
                        </div>
                        <div className="md:col-span-2">
                            <label htmlFor="template-subject" className="mb-2 block text-sm font-medium text-emerald-700 dark:text-emerald-300">Subject</label>
                            <TextInput id="template-subject" aria-invalid={Boolean(fieldErrors.subject)} className={cn('h-11 w-full min-w-0 border-border', fieldErrors.subject && 'validation-invalid')} value={draftSubject} onChange={(event) => { onSubject(event.target.value); setStepErrors((current) => ({ ...current, subject: '' })); }} />
                            <InputError fieldId="template-subject" message={fieldErrors.subject} />
                        </div>
                    </CardContent>
                </Card>
                        ),
                    },
                    {
                        id: STEP_DESIGN,
                        label: 'Design & sections',
                        description: 'Add sections, style them, and insert merge fields.',
                        content: (
                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_20rem]">
                    <Card>
                        <CardHeader className="gap-3">
                            <div className="flex flex-wrap gap-2">
                                {(Object.keys(EMAIL_SECTION_LABELS) as EmailSectionType[]).map((type) => (
                                    <Button key={type} type="button" size="sm" variant="outline" onClick={() => addSection(type)}>
                                        <PlusIcon data-icon="inline-start" />
                                        {EMAIL_SECTION_LABELS[type]}
                                    </Button>
                                ))}
                            </div>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-3">
                            {sections.map((section, index) => (
                                <div
                                    key={section.id}
                                    className={cn('rounded-xl border p-3', selected?.id === section.id ? 'border-emerald-500 bg-emerald-50/50 dark:bg-emerald-950/20' : 'border-border')}
                                    onClick={() => setSelectedId(section.id)}
                                    onDragOver={(event) => event.preventDefault()}
                                    onDrop={(event: DragEvent) => {
                                        event.preventDefault();
                                        const token = event.dataTransfer.getData('text/plain');
                                        if (token.startsWith('{{')) {
                                            setSelectedId(section.id);
                                            updateSelected({ body: `${section.body}${token}` });
                                        }
                                    }}
                                >
                                    <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                        <p className="text-sm font-semibold">{EMAIL_SECTION_LABELS[section.type]}</p>
                                        <div className="flex gap-1">
                                            <Button type="button" size="icon-sm" variant="outline" aria-label="Move section up" onClick={() => moveSection(section.id, -1)} disabled={index === 0}><ArrowUpIcon /></Button>
                                            <Button type="button" size="icon-sm" variant="outline" aria-label="Move section down" onClick={() => moveSection(section.id, 1)} disabled={index === sections.length - 1}><ArrowDownIcon /></Button>
                                            <Button type="button" size="icon-sm" variant="outline" aria-label="Duplicate section" onClick={() => { const copy = { ...section, id: createSection(section.type, companyBrand).id }; commit([...sections.slice(0, index + 1), copy, ...sections.slice(index + 1)]); }}><CopyIcon /></Button>
                                            <Button type="button" size="icon-sm" variant="outline" aria-label="Delete section" onClick={() => { const next = sections.filter((item) => item.id !== section.id); commit(next.length > 0 ? next : [createSection('text', companyBrand)]); }}><Trash2Icon /></Button>
                                        </div>
                                    </div>
                                    {selected?.id === section.id && (
                                        <div className="mb-3 flex flex-col gap-2 rounded-lg border border-border bg-background p-3">
                                            <div className="flex flex-wrap gap-2">
                                                {EMAIL_BRAND_PRESETS.map((color) => (
                                                    <button key={color} type="button" aria-label={`Background ${color}`} className="size-6 rounded-full border border-border" style={{ backgroundColor: color }} onClick={() => updateSelected((current) => ({ ...current, style: { ...current.style, backgroundColor: color } }))} />
                                                ))}
                                                <input type="color" value={section.style.backgroundColor} onChange={(event) => updateSelected((current) => ({ ...current, style: { ...current.style, backgroundColor: event.target.value } }))} />
                                            </div>
                                            <div className="grid gap-2 sm:grid-cols-3">
                                                <SimpleSelect label="Padding" value={section.style.padding} options={[{ value: 'compact', label: 'Compact' }, { value: 'normal', label: 'Normal' }, { value: 'spacious', label: 'Spacious' }]} onChange={(value) => updateSelected((current) => ({ ...current, style: { ...current.style, padding: value as EmailSectionPadding } }))} />
                                                <SimpleSelect label="Align" value={section.style.align} options={[{ value: 'left', label: 'Left' }, { value: 'center', label: 'Center' }, { value: 'right', label: 'Right' }]} onChange={(value) => updateSelected((current) => ({ ...current, style: { ...current.style, align: value as EmailSectionAlign } }))} />
                                                <div className="flex items-end gap-2">
                                                    <Button type="button" size="sm" variant={section.style.rounded ? 'default' : 'outline'} onClick={() => updateSelected((current) => ({ ...current, style: { ...current.style, rounded: !current.style.rounded } }))}>Rounded</Button>
                                                    <Button type="button" size="sm" variant={section.style.bordered ? 'default' : 'outline'} onClick={() => updateSelected((current) => ({ ...current, style: { ...current.style, bordered: !current.style.bordered } }))}>Border</Button>
                                                </div>
                                            </div>
                                            <div className="flex flex-wrap items-end gap-2">
                                                <div className="min-w-0 flex-1">
                                                    <label className="mb-1 block text-xs font-medium text-muted-foreground">Background image URL</label>
                                                    <TextInput className="h-10 w-full" value={section.style.backgroundImage} onChange={(event) => updateSelected((current) => ({ ...current, style: { ...current.style, backgroundImage: event.target.value } }))} />
                                                </div>
                                                <Button type="button" variant="outline" onClick={() => imageRef.current?.click()}>Upload image</Button>
                                            </div>
                                        </div>
                                    )}
                                    <SectionFields section={section} onFocus={(element) => { activeEditor.current = element; setSelectedId(section.id); }} onChange={(patch) => { setSelectedId(section.id); updateSelected(patch); }} />
                                </div>
                            ))}
                            <InputError message={errors.body} />
                        </CardContent>
                    </Card>

                    <Card className="h-fit xl:sticky xl:top-4">
                        <CardHeader>
                            <CardTitle className="text-base">Merge fields</CardTitle>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-3">
                            <p className="text-xs text-muted-foreground">Click a chip to insert it at the cursor, or drag it onto a section.</p>
                            {canPickTableFields && (
                                <>
                                    <SimpleSelect label="Table" value={selectedTable} placeholder="Select a table" options={fieldTables.map((table) => ({ value: table.table, label: table.table }))} onChange={setSelectedTable} />
                                    <SimpleSelect
                                        label="Field"
                                        value=""
                                        placeholder={selectedTable === '' ? 'Select a table first' : 'Select a field'}
                                        options={selectedTable === '' ? [] : (fieldTables.find((table) => table.table === selectedTable)?.fields ?? []).map((field) => ({ value: field.key, label: field.label }))}
                                        onChange={(key) => {
                                            const field = fieldTables.find((table) => table.table === selectedTable)?.fields.find((item) => item.key === key);
                                            if (field) {
                                                addField(`${selectedTable} ${field.label}`, field.key);
                                                insertToken(field.key);
                                            }
                                        }}
                                    />
                                </>
                            )}
                            <div className="flex items-end gap-2">
                                <div className="min-w-0 flex-1">
                                    <label htmlFor="template-field-name" className="mb-1 block text-xs font-medium text-muted-foreground">Add a field</label>
                                    <TextInput id="template-field-name" className="h-11 w-full" value={fieldName} placeholder="Field name" onChange={(event) => setFieldName(event.target.value)} onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); addField(fieldName); } }} />
                                </div>
                                <Button type="button" variant="outline" className="h-11" onClick={() => addField(fieldName)}>Add</Button>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {Object.entries(placeholders).map(([key, label]) => (
                                    <button
                                        key={key}
                                        type="button"
                                        draggable
                                        onDragStart={(event) => event.dataTransfer.setData('text/plain', `{{${key}}}`)}
                                        onClick={() => insertToken(key)}
                                        className="rounded-full border border-emerald-200 bg-emerald-50 px-2 py-1 text-xs text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200"
                                    >
                                        {label}
                                    </button>
                                ))}
                                {fieldRows.map((row) => (
                                    <button key={row.key} type="button" draggable onDragStart={(event) => event.dataTransfer.setData('text/plain', `{{${row.key}}}`)} onClick={() => insertToken(row.key)} className="rounded-full border border-border px-2 py-1 text-xs">
                                        {row.label}
                                    </button>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                </div>
                        ),
                    },
                    {
                        id: STEP_PREVIEW,
                        label: 'Live preview',
                        description: 'Check the template on desktop and mobile before saving.',
                        content: (
                <Card>
                    <CardHeader className="gap-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap gap-2">
                                <Button type="button" size="sm" variant={previewMode === 'desktop' ? 'default' : 'outline'} onClick={() => setPreviewMode('desktop')}><MonitorIcon data-icon="inline-start" />Desktop</Button>
                                <Button type="button" size="sm" variant={previewMode === 'mobile' ? 'default' : 'outline'} onClick={() => setPreviewMode('mobile')}><SmartphoneIcon data-icon="inline-start" />Mobile</Button>
                                <Button type="button" size="sm" variant={samplePreview ? 'default' : 'outline'} onClick={() => setSamplePreview((value) => !value)}>{samplePreview ? 'Sample data on' : 'Show placeholders'}</Button>
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {Object.keys(SAMPLE_PREVIEW).map((table) => (
                                <Button key={table} type="button" size="sm" variant={sampleTable === table ? 'default' : 'outline'} onClick={() => setSampleTable(table)}>{table}</Button>
                            ))}
                        </div>
                        <p className="text-xs text-muted-foreground">Sample {sampleTable}: {Object.entries(SAMPLE_PREVIEW[sampleTable] ?? {}).map(([key, value]) => `${key}=${value}`).join(' · ')}</p>
                    </CardHeader>
                    <CardContent>
                        <div className={cn('mx-auto overflow-hidden rounded-xl border border-border bg-muted/40 p-3', previewMode === 'mobile' ? 'max-w-sm' : 'max-w-3xl')}>
                            <p className="mb-3 text-sm font-medium">Subject: {previewSubject || '—'}</p>
                            <div className="overflow-hidden rounded-lg bg-white" dangerouslySetInnerHTML={{ __html: previewHtml }} />
                        </div>
                    </CardContent>
                </Card>
                        ),
                    },
                ]}
            />

            <input ref={imageRef} type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={(event) => { const file = event.target.files?.[0]; event.target.value = ''; if (file) void uploadBackground(file); }} />
        </form>
    );
}

function SectionFields({
    section,
    onChange,
    onFocus,
}: {
    section: EmailSection;
    onChange: (patch: Partial<EmailSection>) => void;
    onFocus: (element: HTMLElement) => void;
}) {
    if (section.type === 'columns') {
        return (
            <div className="grid gap-3 md:grid-cols-2">
                <TextInput className="h-10 w-full" value={section.leftTitle} onChange={(event) => onChange({ leftTitle: event.target.value })} />
                <TextInput className="h-10 w-full" value={section.rightTitle} onChange={(event) => onChange({ rightTitle: event.target.value })} />
                <textarea className="min-h-20 rounded-md border border-border px-3 py-2 text-sm" value={section.leftBody} onChange={(event) => onChange({ leftBody: event.target.value })} />
                <textarea className="min-h-20 rounded-md border border-border px-3 py-2 text-sm" value={section.rightBody} onChange={(event) => onChange({ rightBody: event.target.value })} />
            </div>
        );
    }

    if (section.type === 'cta') {
        return (
            <div className="grid gap-2 md:grid-cols-3">
                <TextInput className="h-10 w-full" value={section.heading} placeholder="Heading" onChange={(event) => onChange({ heading: event.target.value })} />
                <TextInput className="h-10 w-full" value={section.buttonLabel} placeholder="Button text" onChange={(event) => onChange({ buttonLabel: event.target.value })} />
                <TextInput className="h-10 w-full" value={section.buttonUrl} placeholder="Button URL" onChange={(event) => onChange({ buttonUrl: event.target.value })} />
                <input type="color" value={section.buttonColor} onChange={(event) => onChange({ buttonColor: event.target.value })} />
            </div>
        );
    }

    if (section.type === 'fields') {
        return (
            <div className="flex flex-col gap-2">
                <TextInput className="h-10 w-full" value={section.heading} onChange={(event) => onChange({ heading: event.target.value })} />
                {section.fields.map((field) => (
                    <p key={field.key} className="text-sm"><strong>{field.label}:</strong> {`{{${field.key}}}`}</p>
                ))}
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-2">
            {(section.type === 'header' || section.type === 'company') && (
                <TextInput className="h-10 w-full" value={section.heading} onChange={(event) => onChange({ heading: event.target.value })} />
            )}
            {section.type === 'header' && (
                <TextInput className="h-10 w-full" value={section.logoUrl} placeholder="Logo URL" onChange={(event) => onChange({ logoUrl: event.target.value })} />
            )}
            <div
                key={section.id}
                className="min-h-20 rounded-md border border-border bg-background px-3 py-2 text-sm"
                contentEditable
                suppressContentEditableWarning
                ref={(element) => {
                    if (element && element.dataset.ready !== section.id) {
                        element.innerHTML = section.body;
                        element.dataset.ready = section.id;
                    }
                }}
                onFocus={(event) => onFocus(event.currentTarget)}
                onInput={(event) => onChange({ body: event.currentTarget.innerHTML })}
            />
        </div>
    );
}
