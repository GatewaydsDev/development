import CreatableSelect from '@/Components/CreatableSelect';
import PaginationNav, { type Paginator } from '@/Components/PaginationNav';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import FormActionFab from '@/Components/FormActionFab';
import { Link, router, usePage } from '@inertiajs/react';
import { FileUpIcon, MailIcon, PencilIcon, PowerIcon, Trash2Icon } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type DragEvent, type FormEvent } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import SimpleSelect from '@/Components/ContactDirectory/SimpleSelect';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import ActionHint from '@/Components/ActionHint';
import InputError from '@/Components/InputError';
import TextInput from '@/Components/TextInput';
import RichTextEditor, { EMAIL_FIELD_LIST_DRAG } from '@/Components/RichTextEditor';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { cn } from '@/lib/utils';
import type { PageProps } from '@/types';

type Template = {
    id: number;
    uuid: string;
    name: string;
    category: string;
    subject: string;
    body: string;
    is_active: boolean;
    visibility: string;
    owner?: { id: number; name: string } | null;
};

type Paginated<T> = Paginator & { data: T[] };

type Props = PageProps<{
    filters: { search?: string; category?: string; is_active?: string; visibility?: string };
    templates: Paginated<Template>;
    categories: string[];
    placeholders: Record<string, string>;
    fieldTables?: { table: string; fields: { key: string; label: string }[] }[];
    visibilityOptions?: { value: string; label: string }[];
}>;

const CATEGORY_LABELS: Record<string, string> = {};

export default function EmailTemplatesIndex({
    filters,
    templates,
    categories,
    placeholders,
    fieldTables = [],
    visibilityOptions = [],
}: Props) {
    const page = usePage<Props>();
    const flash = page.props.flash;
    const can = (page.props.auth.can ?? {}) as Record<string, boolean>;
    const canManage = Boolean(can.manageEmailTemplates);
    const canPickTableFields = Boolean(can.manageUserLevels);
    const emailFields = useMemo(
        () =>
            Object.entries(placeholders).map(([key, label]) => ({
                key,
                label,
                group: 'Email',
            })),
        [placeholders],
    );

    const [search, setSearch] = useState(filters.search ?? '');
    const [draftName, setDraftName] = useState('');
    const [draftCategory, setDraftCategory] = useState('');
    const [draftSubject, setDraftSubject] = useState('');
    const [draftBody, setDraftBody] = useState('');
    const [draftVisibility, setDraftVisibility] = useState('organization');
        const [createOpen, setCreateOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [editorKey, setEditorKey] = useState(0);
    const [toDelete, setToDelete] = useState<Template | null>(null);
    const [saving, setSaving] = useState(false);
    const [importing, setImporting] = useState(false);
    const fileRef = useRef<HTMLInputElement>(null);
    const insertHtmlRef = useRef<((html: string) => void) | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [fieldRows, setFieldRows] = useState<{ key: string; label: string }[]>([]);
    const [fieldName, setFieldName] = useState('');
    const [selectedTable, setSelectedTable] = useState('');
    const categoryOptions = useMemo(() => {
        const names = new Map<string, string>();

        categories.forEach((category) => names.set(category, CATEGORY_LABELS[category] ?? category));

        if (draftCategory.trim() !== '') {
            names.set(draftCategory, CATEGORY_LABELS[draftCategory] ?? draftCategory);
        }

        return [...names.entries()].map(([id, name]) => ({ id, name }));
    }, [categories, draftCategory]);
    useEffect(() => {
        const fill = (template: { name?: string; category?: string; subject?: string; body?: string; visibility?: string; fields?: Array<{ key?: string; label?: string }> }) => {
            if (!template.name || !template.subject || !template.body) {
                return;
            }

            loadIntoForm({
                name: template.name,
                category: template.category ?? '',
                subject: template.subject,
                body: template.body,
                visibility: template.visibility ?? 'organization',
            });
            setFieldRows(
                (template.fields ?? [])
                    .filter((field): field is { key: string; label: string } => typeof field.key === 'string' && typeof field.label === 'string')
                    .map((field) => ({ key: field.key, label: field.label })),
            );
        };

        const onFill = (event: Event) => {
            fill((event as CustomEvent).detail ?? {});
        };

        window.addEventListener('gateway:fill-email-template', onFill);

        try {
            const stored = window.sessionStorage.getItem('gateway-email-template-draft');

            if (stored) {
                window.sessionStorage.removeItem('gateway-email-template-draft');
                fill(JSON.parse(stored) as { name?: string; category?: string; subject?: string; body?: string; visibility?: string; fields?: Array<{ key?: string; label?: string }> });
            }
        } catch {
            window.sessionStorage.removeItem('gateway-email-template-draft');
        }

        return () => window.removeEventListener('gateway:fill-email-template', onFill);
    }, []);

    const closeEditor = () => {
        setCreateOpen(false);
        setEditingId(null);
        setErrors({});
        setDraftName('');
        setDraftSubject('');
        setDraftBody('');
        setDraftCategory('');
        setDraftVisibility('organization');
        setFieldRows([]);
        setFieldName('');
        setSelectedTable('');
    };

    const loadIntoForm = (template: { name: string; category: string; subject: string; body: string; visibility?: string }, id: number | null = null) => {
        setEditingId(id);
        setDraftName(template.name);
        setDraftCategory(template.category);
        setDraftSubject(template.subject);
        setDraftBody(template.body);
        setDraftVisibility(template.visibility ?? 'organization');
        setEditorKey((key) => key + 1);
        setCreateOpen(true);
        setErrors({});
        window.setTimeout(() => document.getElementById('directory-template-form')?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 50);
    };

    const toggleActive = (template: Template) => {
        router.patch(
            route('contact-directory.email-templates.update', template.uuid),
            {
                name: template.name,
                category: template.category,
                subject: template.subject,
                body: template.body,
                visibility: template.visibility,
                is_active: !template.is_active,
            },
            { preserveScroll: true },
        );
    };

    const applyFilters = (updates: Record<string, string | undefined>) => {
        router.get(
            route('contact-directory.email-templates.index'),
            { ...filters, ...updates },
            { preserveState: true, replace: true },
        );
    };

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        applyFilters({ search });
    };

    const createTemplate = (event: FormEvent) => {
        event.preventDefault();
        const payload = {
            name: draftName,
            category: draftCategory,
            subject: draftSubject,
            body: draftBody,
            visibility: draftVisibility,
            is_active: true,
        };
        const options = {
            preserveScroll: true, onStart: () => { setSaving(true); setErrors({}); }, onError: setErrors, onFinish: () => setSaving(false), onSuccess: closeEditor };

        if (editingId !== null) {
            const current = templates.data.find((item) => item.id === editingId);

            router.patch(route('contact-directory.email-templates.update', current?.uuid), { ...payload, is_active: current?.is_active ?? true }, options);

            return;
        }

        router.post(route('contact-directory.email-templates.store'), payload, options);
    };

    const loadFile = (file: File) => {
        setImporting(true);
        router.post(route('contact-directory.email-templates.import'), { file }, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                setImporting(false);
                toast.error(Object.values(errors)[0] || 'The file could not be loaded.');
            },
            onSuccess: (page) => {
                setImporting(false);
                const loaded = (page.props as Props).flash?.importedEmailTemplate;

                if (!loaded) {
                    return;
                }

                const loadedName = (page.props as Props).flash?.importedEmailTemplateName ?? '';
                setDraftBody(loaded);
                setDraftName((current) => current.trim() === '' ? loadedName : current);
                setDraftSubject((current) => current.trim() === '' ? loadedName : current);
                setEditorKey((key) => key + 1);
                setCreateOpen(true);
                setErrors({});
            },
        });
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
    };

    const fieldListHtml = (rows: { key: string; label: string }[]) => rows.map((row) => {
        const label = row.label.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

        return `<p><strong>${label}:</strong> {{${row.key}}}</p>`;
    }).join('');

    const startFieldDrag = (event: DragEvent, rows: { key: string; label: string }[]) => {
        const html = fieldListHtml(rows);

        if (html === '') {
            event.preventDefault();
            return;
        }

        event.dataTransfer.setData(EMAIL_FIELD_LIST_DRAG, html);
        event.dataTransfer.effectAllowed = 'copy';
    };

    const insertFieldList = () => {
        const html = fieldListHtml(fieldRows);

        if (html === '') {
            toast.error('Add at least one field.');
            return;
        }

        if (insertHtmlRef.current) {
            insertHtmlRef.current(html);
            return;
        }

        setDraftBody((body) => `${body}${html}`);
    };

    const editing = createOpen && editingId !== null;
    const pageTitle = createOpen ? (editing ? 'Edit email template' : 'Add email template') : 'Email templates';

    return (
        <AuthenticatedLayout
            stickyTitle={pageTitle}
            header={(
                <div>
                    <nav aria-label="Breadcrumb" className="mb-2 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        <span>Email</span>
                        <span>/</span>
                        {createOpen ? (
                            <Link href={route('contact-directory.email-templates.index')} className="hover:text-foreground">Email templates</Link>
                        ) : (
                            <span className="text-foreground">Email templates</span>
                        )}
                        {createOpen ? (
                            <>
                                <span>/</span>
                                <span className="text-foreground">{editing ? 'Edit' : 'Add new'}</span>
                            </>
                        ) : null}
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{pageTitle}</h2>
                </div>
            )}
        >
            <div className="flex flex-col gap-6 px-4 py-6 lg:px-8">
                {flash?.success && (
                    <div className="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-2 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                        {flash.success}
                    </div>
                )}

                <form onSubmit={submitSearch} className="flex flex-wrap items-end gap-3">
                    <ListSearchInput
                        value={search}
                        onChange={setSearch}
                        onClear={() => applyFilters({ search: '' })}
                        placeholder="Search templates by name or subject"
                        ariaLabel="Search email templates"
                    />
                    <SimpleSelect
                        label="Category"
                        value={filters.category ?? ''}
                        options={categories.map((category) => ({
                            value: category,
                            label: CATEGORY_LABELS[category] ?? category,
                        }))}
                        placeholder="All categories"
                        onChange={(value) => applyFilters({ category: value })}
                        className="w-[200px]"
                    />
                    <SimpleSelect
                        label="Visibility"
                        value={filters.visibility ?? ''}
                        options={visibilityOptions}
                        placeholder="All"
                        onChange={(value) => applyFilters({ visibility: value })}
                        className="w-[220px]"
                    />
                    <Button type="submit" className={listSearchButtonClassName}>Search</Button>
                </form>

                {canManage && (
                    <Card className="border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30">
                        <CardHeader>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle className="text-base">{editingId !== null ? 'Edit template' : 'Create a template'}</CardTitle>
                                <div className="flex flex-wrap gap-2">
                                    {!createOpen && <Button type="button" onClick={() => setCreateOpen(true)}>New template</Button>}
                                    <Button type="button" variant="outline" disabled={importing} onClick={() => fileRef.current?.click()}>
                                        <FileUpIcon data-icon="inline-start" />
                                        {importing ? 'Loading…' : 'Load file'}
                                    </Button>
                                </div>
                            </div>
                            <input
                                ref={fileRef}
                                type="file"
                                accept=".txt,.text,.pdf,application/pdf,text/plain"
                                className="hidden"
                                onChange={(event) => {
                                    const file = event.target.files?.[0];
                                    event.target.value = '';
                                    if (file) {
                                        loadFile(file);
                                    }
                                }}
                            />
                        </CardHeader>
                        {createOpen && <CardContent>
                            <form id="directory-template-form" noValidate onSubmit={createTemplate} className="grid min-w-0 gap-5 pr-4 pb-28 sm:pr-20 lg:grid-cols-3 lg:pb-6">
                                <FormActionFab form="directory-template-form" cancelHref={route('contact-directory.email-templates.index')} saveLabel={editing ? 'Save changes' : 'Save template'} onCancel={closeEditor} disabled={saving} />
                                {Object.keys(errors).length > 0 && <div role="alert" className="text-sm text-destructive lg:col-span-3">{Object.values(errors).join(' ')}</div>}
                                <div>
                                    <label htmlFor="template-name" className="mb-2 block text-sm font-medium text-emerald-700 dark:text-emerald-300">
                                        Name
                                    </label>
                                    <TextInput
                                        id="template-name"
                                        className="h-11 w-full min-w-0 border-border"
                                        value={draftName}
                                        onChange={(event) => setDraftName(event.target.value)}
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <CreatableSelect
                                    id="template-category"
                                    label="Category"
                                    value={draftCategory}
                                    options={categoryOptions}
                                    popup
                                    allowCreate
                                    showCreateFooter
                                    entityLabel="category"
                                    placeholder="Select or add a category"
                                    hint="Select an existing category, or add a new one."
                                    error={errors.category}
                                    onChange={(id) => {
                                        const next = categoryOptions.find((option) => String(option.id) === String(id));
                                        setDraftCategory(next ? String(next.id) : String(id));
                                    }}
                                    onCreateName={(name) => setDraftCategory(name.trim().slice(0, 255))}
                                />
                                <SimpleSelect
                                    label="Visibility"
                                    value={draftVisibility}
                                    onChange={setDraftVisibility}
                                    error={errors.visibility}
                                    options={visibilityOptions}
                                />
                                <div className="lg:col-span-3">
                                    <label htmlFor="template-subject" className="mb-2 block text-sm font-medium text-emerald-700 dark:text-emerald-300">
                                        Subject
                                    </label>
                                    <TextInput
                                        id="template-subject"
                                        className="h-11 w-full min-w-0 border-border"
                                        value={draftSubject}
                                        onChange={(event) => setDraftSubject(event.target.value)}
                                    />
                                    <InputError message={errors.subject} />
                                </div>
                                <div className="grid gap-4 lg:col-span-3 lg:grid-cols-2">
                                    <div className="flex flex-col gap-3 rounded-md border border-border bg-background px-3 py-3">
                                        <div>
                                            <p className="text-sm font-medium">Fields</p>
                                            <p className="text-xs text-muted-foreground">Chosen fields stay in the list until you insert them.</p>
                                        </div>
                                        {canPickTableFields && (
                                            <>
                                                <SimpleSelect
                                                    label="Table"
                                                    value={selectedTable}
                                                    placeholder="Select a table"
                                                    options={fieldTables.map((table) => ({ value: table.table, label: table.table }))}
                                                    onChange={setSelectedTable}
                                                />
                                                <SimpleSelect
                                                    label="Field"
                                                    value=""
                                                    placeholder={selectedTable === '' ? 'Select a table first' : 'Select a field'}
                                                    options={selectedTable === '' ? [] : (fieldTables.find((table) => table.table === selectedTable)?.fields ?? []).map((field) => ({ value: field.key, label: field.label }))}
                                                    onChange={(key) => {
                                                        const field = fieldTables.find((table) => table.table === selectedTable)?.fields.find((item) => item.key === key);

                                                        if (field) {
                                                            addField(`${selectedTable} ${field.label}`, field.key);
                                                        }
                                                    }}
                                                />
                                            </>
                                        )}
                                        <div className="flex items-end gap-2">
                                            <div className="min-w-0 flex-1">
                                                <label htmlFor="template-field-name" className="mb-1 block text-xs font-medium text-muted-foreground">Add a field</label>
                                                <TextInput
                                                    id="template-field-name"
                                                    className="h-11 w-full"
                                                    value={fieldName}
                                                    placeholder="Field name"
                                                    onChange={(event) => setFieldName(event.target.value)}
                                                    onKeyDown={(event) => {
                                                        if (event.key === 'Enter') {
                                                            event.preventDefault();
                                                            addField(fieldName);
                                                        }
                                                    }}
                                                />
                                            </div>
                                            <Button type="button" variant="outline" className="h-11" onClick={() => addField(fieldName)}>Add</Button>
                                        </div>
                                    </div>
                                    <div className="flex flex-col gap-3 rounded-md border border-border bg-background px-3 py-3">
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="text-sm font-medium">Field list</p>
                                            <Button type="button" disabled={fieldRows.length === 0} onClick={insertFieldList}>Insert fields</Button>
                                        </div>
                                        <p className="text-xs text-muted-foreground">Drag the list into the letter, or click Insert fields to place it at the cursor.</p>
                                        {fieldRows.length === 0 ? (
                                            <p className="text-sm text-muted-foreground">No fields yet.</p>
                                        ) : (
                                            <ul className="divide-y divide-border">
                                                <li
                                                    draggable
                                                    onDragStart={(event) => startFieldDrag(event, fieldRows)}
                                                    className="flex cursor-grab items-center justify-between gap-2 py-2 active:cursor-grabbing"
                                                >
                                                    <span className="text-sm font-medium">Drag this list</span>
                                                </li>
                                                {fieldRows.map((row) => (
                                                    <li
                                                        key={row.key}
                                                        draggable
                                                        onDragStart={(event) => startFieldDrag(event, [row])}
                                                        className="flex cursor-grab items-center justify-between gap-2 py-2 active:cursor-grabbing"
                                                    >
                                                        <span className="min-w-0 truncate text-sm">{row.label}</span>
                                                        <button type="button" className="text-xs text-muted-foreground underline-offset-2 hover:underline" onClick={() => setFieldRows((rows) => rows.filter((item) => item.key !== row.key))}>
                                                            Remove
                                                        </button>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                </div>
                                <div className="lg:col-span-3">
                                    <label htmlFor="template-body" className="mb-2 block text-sm font-medium text-emerald-700 dark:text-emerald-300">
                                        Body
                                    </label>
                                    <RichTextEditor
                                        key={editorKey}
                                        id="template-body"
                                        roomy
                                        placeholderCatalog="provided"
                                        placeholderFields={emailFields}
                                        placeholderGroupOrder={['Email']}
                                        allowCreatePlaceholder={false}
                                        placeholderIntro="Insert a field where the cursor is. It is replaced when the template is used."
                                        placeholderSearchPlaceholder="Search contact, company, project…"
                                        placeholderTriggerLabel="Insert field"
                                        placeholderTriggerTitle="Insert a field where the cursor is"
                                        value={draftBody}
                                        onChange={setDraftBody}
                                        insertHtmlRef={insertHtmlRef}
                                        error={errors.body}
                                    />
                                    <InputError message={errors.body} />
                                </div>
                            </form>
                        </CardContent>}
                    </Card>
                )}

                <div className="overflow-hidden rounded-lg border border-emerald-200 bg-card dark:border-emerald-900">
                    <div className="flex items-center justify-between gap-2 border-b border-emerald-200 bg-emerald-50 px-4 py-3 dark:border-emerald-900 dark:bg-emerald-950/40">
                        <h3 className="flex items-center gap-2 text-sm font-semibold text-emerald-800 dark:text-emerald-200">
                            <MailIcon className="size-4" aria-hidden="true" />
                            Email templates
                        </h3>
                        <span className="text-xs text-emerald-800 dark:text-emerald-300">{templates.total} total</span>
                    </div>
                    {templates.data.length === 0 ? (
                        <p className="px-4 py-10 text-center text-sm text-muted-foreground">No email templates yet.</p>
                    ) : (
                        <ul className="divide-y divide-border">
                            <li className={cn(
                                'hidden items-center gap-4 bg-muted/40 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground lg:grid',
                                canManage ? 'lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1.6fr)_minmax(0,0.9fr)_6.5rem_7.5rem]' : 'lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1.6fr)_minmax(0,0.9fr)_6.5rem]',
                            )}>
                                <span>Name</span>
                                <span>Subject</span>
                                <span>Category</span>
                                <span>Status</span>
                                {canManage ? <span className="text-right">Actions</span> : null}
                            </li>
                            {templates.data.map((template) => (
                                <li
                                    key={template.id}
                                    className={cn(
                                        'grid min-w-0 items-center gap-2 px-4 py-3 hover:bg-emerald-50/40 lg:gap-4 dark:hover:bg-emerald-950/20',
                                        canManage ? 'lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1.6fr)_minmax(0,0.9fr)_6.5rem_7.5rem]' : 'lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1.6fr)_minmax(0,0.9fr)_6.5rem]',
                                    )}
                                >
                                    <p className="truncate text-sm font-semibold">{template.name}</p>
                                    <p className="truncate text-sm text-muted-foreground">{template.subject}</p>
                                    <div><Badge variant="secondary">{CATEGORY_LABELS[template.category] ?? template.category}</Badge></div>
                                    <div><Badge variant={template.is_active ? 'default' : 'outline'}>{template.is_active ? 'Active' : 'Inactive'}</Badge></div>
                                    {canManage ? (
                                        <div className="flex justify-start gap-2 lg:justify-end">
                                            <ActionHint hint={`Edit ${template.name}`}>
                                                <Button type="button" variant="outline" size="icon-sm" aria-label={`Edit ${template.name}`} onClick={() => loadIntoForm(template, template.id)}>
                                                    <PencilIcon aria-hidden="true" />
                                                </Button>
                                            </ActionHint>
                                            <ActionHint hint={template.is_active ? `Deactivate ${template.name}` : `Activate ${template.name}`}>
                                                <Button type="button" variant="outline" size="icon-sm" aria-label={template.is_active ? `Deactivate ${template.name}` : `Activate ${template.name}`} onClick={() => toggleActive(template)}>
                                                    <PowerIcon aria-hidden="true" />
                                                </Button>
                                            </ActionHint>
                                            <ActionHint hint={`Delete ${template.name}`}>
                                                <Button type="button" variant="outline" size="icon-sm" className="text-destructive" aria-label={`Delete ${template.name}`} onClick={() => setToDelete(template)}>
                                                    <Trash2Icon aria-hidden="true" />
                                                </Button>
                                            </ActionHint>
                                        </div>
                                    ) : null}
                                </li>
                            ))}
                        </ul>
                    )}
                    <div className="px-4 pb-1">
                        <PaginationNav paginator={templates} itemLabel="templates" />
                    </div>
                </div>
            </div>

            <AlertDialog open={toDelete !== null} onOpenChange={(open) => !open && setToDelete(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete this template?</AlertDialogTitle>
                        <AlertDialogDescription>
                            "{toDelete?.name}" will no longer be offered when writing emails. Emails already sent are not affected.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                if (toDelete) {
                                    router.delete(route('contact-directory.email-templates.destroy', toDelete.uuid), { preserveScroll: true });
                                }
                                setToDelete(null);
                            }}
                        >
                            Delete
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
