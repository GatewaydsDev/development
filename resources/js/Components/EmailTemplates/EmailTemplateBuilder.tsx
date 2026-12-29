import CreatableSelect from '@/Components/CreatableSelect';
import SimpleSelect from '@/Components/ContactDirectory/SimpleSelect';
import FormActionFab from '@/Components/FormActionFab';
import InputError from '@/Components/InputError';
import TextInput from '@/Components/TextInput';
import { Badge } from '@/Components/ui/badge';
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
import { useEffect, useMemo, useRef, useState, type DragEvent, type FormEvent } from 'react';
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

const STEPS = [
    { id: 1, label: 'Details' },
    { id: 2, label: 'Design & sections' },
    { id: 3, label: 'Live preview' },
];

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
    const [step, setStep] = useState(1);
    const [sections, setSections] = useState<EmailSection[]>(() => parseTemplateBody(draftBody, companyBrand));
    const [selectedId, setSelectedId] = useState<string | null>(sections[0]?.id ?? null);
    const [previewMode, setPreviewMode] = useState<'desktop' | 'mobile'>('desktop');
    const [samplePreview, setSamplePreview] = useState(true);
    const [sampleTable, setSampleTable] = useState('Contacts');
    const [aiPrompt, setAiPrompt] = useState('');
    const [aiBusy, setAiBusy] = useState(false);
    const [fieldName, setFieldName] = useState('');
    const [selectedTable, setSelectedTable] = useState('');
    const [fieldRows, setFieldRows] = useState<{ key: string; label: string }[]>([]);
    const imageRef = useRef<HTMLInputElement>(null);
    const activeEditor = useRef<HTMLElement | null>(null);

    useEffect(() => {
        const next = parseTemplateBody(draftBody, companyBrand);
        setSections(next);
        setSelectedId(next[0]?.id ?? null);
        setStep(1);
    }, [editorKey]);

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
        setStep(2);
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

    const runAi = async (mode: 'full' | 'section', chip = '') => {
        const prompt = aiPrompt.trim() || CHIPS.find((item) => item.id === chip)?.label || '';

        if (prompt === '') {
            toast.error('Describe the email you want to build.');
            return;
        }

        setAiBusy(true);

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
            setStep(2);
            toast.success(payload.fallback ? 'Starter layout added.' : 'AI filled the template.');
        } catch {
            const starter = starterSections(chip || 'footer', companyBrand);
            applyStarter(mode, starter);
            toast.error('AI was unavailable, so a starter layout was added.');
        } finally {
            setAiBusy(false);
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

        setStep(2);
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

            <Card className="border-emerald-200 dark:border-emerald-900">
                <CardHeader className="gap-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <SparklesIcon className="size-4 text-emerald-700" aria-hidden="true" />
                            Help me build with AI
                        </CardTitle>
                        <Badge variant="secondary">Does not send email</Badge>
                    </div>
                    <textarea
                        value={aiPrompt}
                        onChange={(event) => setAiPrompt(event.target.value)}
                        placeholder="Write a supplier RFQ follow-up for a ballistic door bid"
                        className="min-h-20 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                    />
                    <div className="flex flex-wrap gap-2">
                        {CHIPS.map((chip) => (
                            <Button key={chip.id} type="button" size="sm" variant="outline" disabled={aiBusy} onClick={() => { setAiPrompt(chip.label); void runAi(chip.id === 'footer' ? 'section' : 'full', chip.id); }}>
                                {chip.label}
                            </Button>
                        ))}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" disabled={aiBusy} onClick={() => void runAi('full')}>{aiBusy ? 'Building…' : 'Generate full template'}</Button>
                        <Button type="button" variant="outline" disabled={aiBusy} onClick={() => void runAi('section')}>Add section with AI</Button>
                    </div>
                </CardHeader>
            </Card>

            <div className="flex flex-wrap gap-2">
                {STEPS.map((item) => (
                    <Button key={item.id} type="button" variant={step === item.id ? 'default' : 'outline'} onClick={() => setStep(item.id)}>
                        {item.id}. {item.label}
                    </Button>
                ))}
            </div>

            {step === 1 && (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Step 1 · Details</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-2">
                        <div>
                            <label htmlFor="template-name" className="mb-2 block text-sm font-medium text-emerald-700 dark:text-emerald-300">Name</label>
                            <TextInput id="template-name" className="h-11 w-full min-w-0 border-border" value={draftName} onChange={(event) => onName(event.target.value)} />
                            <InputError message={errors.name} />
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
                            error={errors.category}
                            onChange={(id) => {
                                const next = categories.find((option) => String(option.id) === String(id));
                                onCategory(next ? String(next.id) : String(id));
                            }}
                            onCreateName={(name) => onCategory(name.trim().slice(0, 255))}
                        />
                        <SimpleSelect label="Visibility" value={draftVisibility} onChange={onVisibility} error={errors.visibility} options={visibilityOptions} />
                        <div className="flex items-end">
                            <Button type="button" variant="outline" disabled={importing} onClick={onLoadFile}>{importing ? 'Loading…' : 'Load file'}</Button>
                        </div>
                        <div className="md:col-span-2">
                            <label htmlFor="template-subject" className="mb-2 block text-sm font-medium text-emerald-700 dark:text-emerald-300">Subject</label>
                            <TextInput id="template-subject" className="h-11 w-full min-w-0 border-border" value={draftSubject} onChange={(event) => onSubject(event.target.value)} />
                            <InputError message={errors.subject} />
                        </div>
                    </CardContent>
                </Card>
            )}

            {step === 2 && (
                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_20rem]">
                    <Card>
                        <CardHeader className="gap-3">
                            <CardTitle className="text-base">Step 2 · Design & sections</CardTitle>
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
            )}

            {step === 3 && (
                <Card>
                    <CardHeader className="gap-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle className="text-base">Step 3 · Live preview</CardTitle>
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
            )}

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
