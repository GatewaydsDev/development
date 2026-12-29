import PaginationNav, { type Paginator } from '@/Components/PaginationNav';
import EmailTemplateBuilder from '@/Components/EmailTemplates/EmailTemplateBuilder';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Link, router, usePage } from '@inertiajs/react';
import { FileUpIcon, MailIcon, PencilIcon, PowerIcon, Trash2Icon } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/Components/ui/collapsible';
import SimpleSelect from '@/Components/ContactDirectory/SimpleSelect';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import ActionHint from '@/Components/ActionHint';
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
import { createSection, renderTemplateBody, type CompanyBrand } from '@/lib/emailTemplateBuilder';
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
    companyBrand?: CompanyBrand;
}>;

const CATEGORY_LABELS: Record<string, string> = {};

const EMPTY_BRAND: CompanyBrand = {
    name: '',
    address: '',
    phone: '',
    email: '',
    website: '',
    logo_url: '',
    license: '',
    cage: '',
};

export default function EmailTemplatesIndex({
    filters,
    templates,
    categories,
    placeholders,
    fieldTables = [],
    visibilityOptions = [],
    companyBrand = EMPTY_BRAND,
}: Props) {
    const page = usePage<Props>();
    const flash = page.props.flash;
    const can = (page.props.auth.can ?? {}) as Record<string, boolean>;
    const canManage = Boolean(can.manageEmailTemplates);
    const canPickTableFields = Boolean(can.manageUserLevels);

    const [search, setSearch] = useState(filters.search ?? '');
    const [draftName, setDraftName] = useState('');
    const [draftCategory, setDraftCategory] = useState('');
    const [draftSubject, setDraftSubject] = useState('');
    const [draftBody, setDraftBody] = useState('');
    const [draftVisibility, setDraftVisibility] = useState('organization');
    const [createOpen, setCreateOpen] = useState(false);
    const [listOpen, setListOpen] = useState(true);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [editorKey, setEditorKey] = useState(0);
    const [toDelete, setToDelete] = useState<Template | null>(null);
    const [saving, setSaving] = useState(false);
    const [importing, setImporting] = useState(false);
    const fileRef = useRef<HTMLInputElement>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const categoryOptions = useMemo(() => {
        const names = new Map<string, string>();

        categories.forEach((category) => names.set(category, CATEGORY_LABELS[category] ?? category));

        if (draftCategory.trim() !== '') {
            names.set(draftCategory, CATEGORY_LABELS[draftCategory] ?? draftCategory);
        }

        return [...names.entries()].map(([id, name]) => ({ id, name }));
    }, [categories, draftCategory]);

    const seedBody = (body = '') => body.trim() !== '' ? body : renderTemplateBody([createSection('text', companyBrand)]);

    useEffect(() => {
        const fill = (template: { name?: string; category?: string; subject?: string; body?: string; visibility?: string }) => {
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
        };

        const onFill = (event: Event) => {
            fill((event as CustomEvent).detail ?? {});
        };

        window.addEventListener('gateway:fill-email-template', onFill);

        try {
            const stored = window.sessionStorage.getItem('gateway-email-template-draft');

            if (stored) {
                window.sessionStorage.removeItem('gateway-email-template-draft');
                fill(JSON.parse(stored) as { name?: string; category?: string; subject?: string; body?: string; visibility?: string });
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
        setListOpen(true);
    };

    const loadIntoForm = (template: { name: string; category: string; subject: string; body: string; visibility?: string }, id: number | null = null) => {
        setEditingId(id);
        setDraftName(template.name);
        setDraftCategory(template.category);
        setDraftSubject(template.subject);
        setDraftBody(seedBody(template.body));
        setDraftVisibility(template.visibility ?? 'organization');
        setEditorKey((key) => key + 1);
        setCreateOpen(true);
        setListOpen(false);
        setErrors({});
    };

    const openNew = () => {
        setEditingId(null);
        setDraftName('');
        setDraftCategory('');
        setDraftSubject('');
        setDraftBody(seedBody());
        setDraftVisibility('organization');
        setEditorKey((key) => key + 1);
        setCreateOpen(true);
        setListOpen(false);
        setErrors({});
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
                setDraftBody(seedBody(loaded));
                setDraftName((current) => current.trim() === '' ? loadedName : current);
                setDraftSubject((current) => current.trim() === '' ? loadedName : current);
                setEditorKey((key) => key + 1);
                setCreateOpen(true);
                setListOpen(false);
                setErrors({});
            },
        });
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
                                    {!createOpen && <Button type="button" onClick={openNew}>New template</Button>}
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
                        {createOpen && (
                            <CardContent>
                                <EmailTemplateBuilder
                                    editing={editing}
                                    saving={saving}
                                    importing={importing}
                                    errors={errors}
                                    categories={categoryOptions}
                                    visibilityOptions={visibilityOptions}
                                    fieldTables={fieldTables}
                                    canPickTableFields={canPickTableFields}
                                    placeholders={placeholders}
                                    companyBrand={companyBrand}
                                    editorKey={editorKey}
                                    draftName={draftName}
                                    draftCategory={draftCategory}
                                    draftSubject={draftSubject}
                                    draftBody={draftBody}
                                    draftVisibility={draftVisibility}
                                    onName={setDraftName}
                                    onCategory={setDraftCategory}
                                    onSubject={setDraftSubject}
                                    onBody={setDraftBody}
                                    onVisibility={setDraftVisibility}
                                    onLoadFile={() => fileRef.current?.click()}
                                    onCancel={closeEditor}
                                    onSubmit={createTemplate}
                                />
                            </CardContent>
                        )}
                    </Card>
                )}

                <Collapsible open={listOpen} onOpenChange={setListOpen} className="overflow-hidden rounded-lg border border-emerald-200 bg-card dark:border-emerald-900">
                    <div className="flex items-center justify-between gap-2 border-b border-emerald-200 bg-emerald-50 px-4 py-3 dark:border-emerald-900 dark:bg-emerald-950/40">
                        <CollapsibleTrigger className="flex items-center gap-2 text-sm font-semibold text-emerald-800 dark:text-emerald-200">
                            <MailIcon className="size-4" aria-hidden="true" />
                            Email templates
                        </CollapsibleTrigger>
                        <span className="text-xs text-emerald-800 dark:text-emerald-300">{templates.total} total</span>
                    </div>
                    <CollapsibleContent>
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
                    </CollapsibleContent>
                </Collapsible>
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
