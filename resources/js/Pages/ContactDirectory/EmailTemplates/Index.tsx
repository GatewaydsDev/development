import PaginationNav, { type Paginator } from '@/Components/PaginationNav';
import EmailTemplateBuilder from '@/Components/EmailTemplates/EmailTemplateBuilder';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { FileUpIcon, MailIcon, PencilIcon, PlusIcon, PowerIcon, SearchIcon, Trash2Icon } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import SimpleSelect from '@/Components/ContactDirectory/SimpleSelect';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import ActionHint from '@/Components/ActionHint';
import { EntityMark, ManagementCard, ManagementHeader, ManagementPage, ManagementStats } from '@/Components/ManagementIndex';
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
import { requestValidationScroll } from '@/lib/scrollToValidationError';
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
    statistics?: {
        total: number;
        active: number;
        inactive: number;
        organization: number;
        private: number;
        supplier_request: number;
        contact_email: number;
    };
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
    statistics,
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
            preserveScroll: true, onStart: () => { setSaving(true); setErrors({}); }, onError: (nextErrors: Record<string, string>) => { setErrors(nextErrors); requestValidationScroll(); }, onFinish: () => setSaving(false), onSuccess: closeEditor };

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
                setErrors({});
            },
        });
    };

    const editing = createOpen && editingId !== null;
    const pageTitle = createOpen ? (editing ? 'Edit email template' : 'Add email template') : 'Email templates';
    const stats = {
        total: statistics?.total ?? templates.total,
        active: statistics?.active ?? 0,
        inactive: statistics?.inactive ?? 0,
        organization: statistics?.organization ?? 0,
        private: statistics?.private ?? 0,
        supplier_request: statistics?.supplier_request ?? 0,
        contact_email: statistics?.contact_email ?? 0,
    };
    const visibilityLabel = (value: string) => visibilityOptions.find((option) => option.value === value)?.label ?? value;
    const headerActions = canManage ? (
        <div className="flex flex-wrap gap-2">
            {!createOpen ? (
                <Button type="button" onClick={openNew}>
                    <PlusIcon data-icon="inline-start" />
                    New template
                </Button>
            ) : null}
            <Button type="button" variant="outline" disabled={importing} onClick={() => fileRef.current?.click()}>
                <FileUpIcon data-icon="inline-start" />
                {importing ? 'Loading…' : 'Load file'}
            </Button>
        </div>
    ) : null;

    return (
        <AuthenticatedLayout
            stickyTitle={pageTitle}
            stickyActions={headerActions}
            header={(
                <ManagementHeader
                    section="Email"
                    title={pageTitle}
                    action={headerActions}
                />
            )}
        >
            <Head title={pageTitle} />
            <ManagementPage>
                {flash?.success && (
                    <div className="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-2 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                        {flash.success}
                    </div>
                )}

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

                {createOpen ? (
                    <Card className="shadow-sm">
                        <CardContent className="pt-6">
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
                    </Card>
                ) : (
                    <>
                        <ManagementStats
                            groups={[
                                {
                                    title: 'Templates',
                                    hint: `${stats.total} ${stats.total === 1 ? 'template' : 'templates'}`,
                                    items: [
                                        { label: 'Active', value: stats.active },
                                        { label: 'Inactive', value: stats.inactive },
                                    ],
                                },
                                {
                                    title: 'Visibility',
                                    hint: 'Who can use each template',
                                    items: [
                                        { label: 'Everyone', value: stats.organization },
                                        { label: 'Only me', value: stats.private },
                                        { label: 'Suppliers', value: stats.supplier_request },
                                        { label: 'Contacts', value: stats.contact_email },
                                    ],
                                },
                            ]}
                        />

                        <ManagementCard
                            title="Email templates"
                            description="Search, review, and update saved email templates."
                            toolbar={(
                                <form onSubmit={submitSearch} className="flex w-full min-w-0 max-w-full flex-col gap-2 sm:flex-row sm:flex-wrap">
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
                                        className="w-full sm:w-[200px]"
                                    />
                                    <SimpleSelect
                                        label="Visibility"
                                        value={filters.visibility ?? ''}
                                        options={visibilityOptions}
                                        placeholder="All"
                                        onChange={(value) => applyFilters({ visibility: value })}
                                        className="w-full sm:w-[220px]"
                                    />
                                    <Button type="submit" variant="outline" className={listSearchButtonClassName}>
                                        <SearchIcon data-icon="inline-start" />
                                        Search
                                    </Button>
                                </form>
                            )}
                        >
                            <div className="overflow-hidden rounded-lg border border-border bg-card dark:bg-background">
                                <div className="hidden grid-cols-[minmax(12rem,1.3fr)_minmax(12rem,1.4fr)_minmax(8rem,0.9fr)_minmax(8rem,0.9fr)_7rem_9rem] items-center gap-4 border-b border-border bg-muted px-4 py-3 text-xs font-semibold uppercase tracking-wide text-muted-foreground lg:grid dark:bg-card">
                                    <span>Template</span>
                                    <span>Subject</span>
                                    <span>Category</span>
                                    <span>Visibility</span>
                                    <span>Status</span>
                                    {canManage ? <span className="text-right">Actions</span> : <span />}
                                </div>
                                {templates.data.length === 0 ? (
                                    <div className="px-4 py-12 text-center">
                                        <MailIcon className="mx-auto size-10 text-muted-foreground" />
                                        <p className="mt-3 font-medium">No email templates found</p>
                                        <p className="mt-1 text-sm text-muted-foreground">Try another search or create the first template.</p>
                                    </div>
                                ) : templates.data.map((template) => (
                                    <div
                                        key={template.id}
                                        className="grid items-center gap-3 border-b border-border px-4 py-4 last:border-b-0 hover:bg-muted/40 lg:grid-cols-[minmax(12rem,1.3fr)_minmax(12rem,1.4fr)_minmax(8rem,0.9fr)_minmax(8rem,0.9fr)_7rem_9rem] lg:gap-4 dark:hover:bg-muted/25"
                                    >
                                        <EntityMark name={template.name} subtitle={template.owner?.name ?? 'No owner'} seed={template.id} />
                                        <p className="truncate text-sm text-foreground">{template.subject}</p>
                                        <div><Badge variant="secondary">{CATEGORY_LABELS[template.category] ?? template.category}</Badge></div>
                                        <p className="text-sm text-muted-foreground">{visibilityLabel(template.visibility)}</p>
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
                                        ) : <span />}
                                    </div>
                                ))}
                            </div>
                            <PaginationNav paginator={templates} itemLabel="templates" />
                        </ManagementCard>
                    </>
                )}
            </ManagementPage>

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
