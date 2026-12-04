import Checkbox from '@/Components/Checkbox';
import InputLabel from '@/Components/InputLabel';
import RichTextEditor from '@/Components/RichTextEditor';
import TextInput from '@/Components/TextInput';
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
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { cn } from '@/lib/utils';
import { formatPhoneDisplay } from '@/lib/phoneFormatting';
import { notesToHtml } from '@/lib/notesHtml';
import { buildSupplierRfq, emptyRfqProject, performanceSummary, plainEmail, type OpeningPerformance, type RfqDraft, type RfqProject } from '@/lib/supplierRfqEmail';
import { PageProps } from '@/types';
import { router } from '@inertiajs/react';
import { CopyIcon, FileUpIcon, MailIcon, PaperclipIcon, PlusIcon, SaveIcon, Trash2Icon } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { toast } from 'sonner';

type SavedEmail = {
    id: number;
    uuid: string;
    name: string;
    body: string;
};

type Sender = {
    name: string;
    title: string;
    phone: string;
    email: string;
    mailbox?: string;
};

type SupplierEmail = {
    id: number;
    email: string;
    label: string;
    is_primary: boolean;
};

const validEmail = (value: string): boolean => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value.trim());

function chosenEmailIds(emails: SupplierEmail[]): string[] {
    const primary = emails.filter((item) => item.is_primary);

    return (primary.length > 0 ? primary : emails.slice(0, 1)).map((item) => String(item.id));
}

const EMAIL_KIND = 'supplier_quotation_email';

function emailHtml(text: string): string {
    return text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .split(/\n{2,}/)
        .map((paragraph) => `<p>${paragraph.replace(/\n/g, '<br>')}</p>`)
        .join('');
}

const inputClass = 'mt-1 h-11 w-full text-sm';

function nextProjectId(): string {
    return globalThis.crypto?.randomUUID?.() ?? `project-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

function startingDraft(sender: Sender, values: Record<string, string>): RfqDraft {
    const project = emptyRfqProject(nextProjectId());
    project.name = values.project_name ?? '';

    return {
        supplierCompany: '',
        supplierContact: '',
        supplierEmail: '',
        referralName: '',
        referralCompany: '',
        categories: 'conventional hollow-metal doors, frames, and wood doors',
        exclusions: [],
        customExclusion: '',
        writtenExclusions: '',
        projects: [project],
        pricingDate: '',
        responseDate: 'today',
        senderName: sender.name ?? '',
        senderTitle: sender.title ?? '',
        senderPhone: sender.phone ? formatPhoneDisplay(sender.phone, 'US') : '',
        senderEmail: sender.email ?? '',
        companyName: '',
    };
}

function Field({ label, hint, children }: { label: string; hint?: string; children: ReactNode }) {
    return (
        <div>
            <InputLabel className="text-emerald-700 dark:text-emerald-300" value={label} />
            {children}
            {hint ? <p className="mt-1 text-xs text-muted-foreground">{hint}</p> : null}
        </div>
    );
}

export default function RfqSection({
    sender,
    templates = [],
    values = {},
    supplier = { company: '', contact: '', email: '', emails: [] },
    companyName = '',
    details = { scope: '', exclusions: '', notes: '', openings: [] },
    quotationFile = null,
    pendingFile = null,
    quotationUuid = null,
}: {
    sender: Sender;
    templates?: SavedEmail[];
    values?: Record<string, string>;
    supplier?: { company: string; contact: string; email: string; emails?: SupplierEmail[] };
    companyName?: string;
    quotationFile?: { name: string; url: string } | null;
    pendingFile?: File | null;
    quotationUuid?: string | null;
    details?: {
        scope: string;
        exclusions: string;
        notes: string;
        openings: (OpeningPerformance & { id?: number; label?: string; items?: { kind: string; productId?: string; label: string; price: string; notes?: string }[] })[];
        onScope?: (value: string) => void;
        onExclusions?: (value: string) => void;
        onNotes?: (value: string) => void;
        onAttachProducts?: (items: { productId: string; price: string; notes: string }[]) => number;
    };
}) {
    const emails = supplier.emails ?? [];
    const [draft, setDraft] = useState(() => startingDraft(sender, values));
    const [savedId, setSavedId] = useState('');
    const [customBody, setCustomBody] = useState<string | null>(null);
    const [copied, setCopied] = useState<'subject' | 'body' | null>(null);
    const [isSaveOpen, setIsSaveOpen] = useState(false);
    const [isImportOpen, setIsImportOpen] = useState(false);
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const [templateName, setTemplateName] = useState('');
    const [importName, setImportName] = useState('');
    const [importFile, setImportFile] = useState<File | null>(null);
    const [saveImported, setSaveImported] = useState(true);
    const [isSaving, setIsSaving] = useState(false);
    const [isImporting, setIsImporting] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const [extraEmail, setExtraEmail] = useState('');
    const [extraEmailError, setExtraEmailError] = useState('');
    const [extraEmails, setExtraEmails] = useState<string[]>([]);
    const [attachmentFiles, setAttachmentFiles] = useState<File[]>([]);
    const [isSending, setIsSending] = useState(false);
    const importInputRef = useRef<HTMLInputElement>(null);
    const [selectedEmailIds, setSelectedEmailIds] = useState<string[]>(() => chosenEmailIds(emails));
    const emailKey = emails.map((item) => item.id).join(',');

    useEffect(() => {
        setSelectedEmailIds(chosenEmailIds(emails));
    }, [emailKey]);
    const selectedProject = values.project_name?.trim() ?? '';
    const openingLines = details.openings.map((opening) => {
        const items = (opening.items ?? []).map((item) => `${item.kind}: ${item.label}${item.price ? ` ($${item.price})` : ''}`).join('; ');

        return `${opening.label || 'Opening'}${items ? ` — ${items}` : ''}`;
    }).join('. ');
    const ratings = [performanceSummary(details.openings), openingLines].filter(Boolean).join(' ');
    const addressed = useMemo(() => ({
        ...draft,
        supplierCompany: supplier.company,
        supplierContact: supplier.contact,
        supplierEmail: supplier.email,
        companyName,
        writtenExclusions: plainEmail(details.exclusions),
        exclusions: [],
        customExclusion: '',
        projects: draft.projects.map((project, index) => (
            index === 0
                ? { ...project, name: selectedProject || project.name, scope: plainEmail(details.scope), notes: plainEmail(details.notes), ratings }
                : { ...project, scope: plainEmail(project.scope), ratings: plainEmail(project.ratings), notes: plainEmail(project.notes) }
        )),
    }), [companyName, details.exclusions, details.notes, details.scope, draft, ratings, selectedProject, supplier.company, supplier.contact, supplier.email]);
    const generated = useMemo(() => buildSupplierRfq(addressed), [addressed]);
    const saved = templates.find((template) => String(template.id) === savedId);
    const email = customBody !== null
        ? { subject: generated.subject, body: plainEmail(customBody, values) || generated.body }
        : saved
            ? { subject: generated.subject, body: plainEmail(saved.body, values) || generated.body }
            : generated;
    const recipients = [
        ...emails.filter((item) => selectedEmailIds.includes(String(item.id))).map((item) => item.email.trim()),
        ...extraEmails,
    ].filter(Boolean);

    const patch = (next: Partial<RfqDraft>) => setDraft((current) => ({ ...current, ...next }));

    const patchProject = (id: string, next: Partial<RfqProject>) => {
        setDraft((current) => ({
            ...current,
            projects: current.projects.map((project) => project.id === id ? { ...project, ...next } : project),
        }));
    };

    const copy = async (kind: 'subject' | 'body') => {
        try {
            await navigator.clipboard.writeText(kind === 'subject' ? email.subject : email.body);
            setCopied(kind);
            toast.success(kind === 'subject' ? 'Subject copied.' : 'Email body copied.');
            window.setTimeout(() => setCopied((current) => current === kind ? null : current), 2000);
        } catch {
            toast.error('The text could not be copied.');
        }
    };

    const addExtraEmail = () => {
        const value = extraEmail.trim().toLowerCase();

        if (!validEmail(value)) {
            setExtraEmailError('Enter a valid email address.');
            return;
        }

        const alreadyListed = extraEmails.includes(value) || emails.some((item) => item.email.trim().toLowerCase() === value);

        if (alreadyListed) {
            setExtraEmailError('That email is already on the list.');
            return;
        }

        setExtraEmails((current) => [...current, value]);
        setExtraEmail('');
        setExtraEmailError('');
    };

    const copyAndAttach = () => {
        const products = details.openings.flatMap((opening) => (opening.items ?? [])
            .filter((item) => item.kind === 'Product' && item.productId)
            .map((item) => ({ productId: item.productId ?? '', price: item.price, notes: item.notes ?? '' })));
        const attached = details.onAttachProducts?.(products) ?? 0;

        toast.success(attached > 0
            ? 'Those products were added to the quotation. Send the request to include the files.'
            : 'Those products are already on the quotation.');
    };

    const sendFromMailbox = () => {
        if (recipients.length === 0) {
            toast.error('Choose at least one email address.');
            return;
        }

        if (!sender.mailbox) {
            toast.error('This account has no Microsoft 365 mailbox assigned.');
            return;
        }

        setIsSending(true);
        const files = [...attachmentFiles];

        if (pendingFile instanceof File) {
            files.push(pendingFile);
        }

        router.post(route('admin.supplier-quotations.send'), {
            subject: email.subject,
            body: email.body,
            recipients,
            files,
            ...(quotationFile && quotationUuid ? { quotation: quotationUuid } : {}),
        }, {
            forceFormData: true,
            preserveScroll: true,
            onError: (errors) => {
                setIsSending(false);
                toast.error(Object.values(errors)[0] || 'The request could not be sent.');
            },
            onFinish: () => setIsSending(false),
        });
    };

    const chooseTemplate = (template: SavedEmail) => {
        setCustomBody(null);
        setSavedId(String(template.id));
        toast.success(`Using “${template.name}”.`);
    };

    const rememberSaved = (name: string) => {
        router.reload({
            only: ['emailTemplates'],
            onSuccess: (page) => {
                const created = ((page.props.emailTemplates ?? []) as SavedEmail[])
                    .find((template) => template.name.toLowerCase() === name.toLowerCase());

                if (created) {
                    setSavedId(String(created.id));
                }
            },
        });
    };

    const saveTemplate = () => {
        const name = templateName.trim();

        if (name === '') {
            toast.error('Enter a name for this email.');
            return;
        }

        if (email.body.trim() === '') {
            toast.error('Write the email before saving it.');
            return;
        }

        setIsSaving(true);
        const payload = {
            name,
            body: saved && saved.name.toLowerCase() === name.toLowerCase() ? saved.body : emailHtml(email.body),
            kind: EMAIL_KIND,
        };
        const visit = {
            preserveScroll: true,
            preserveState: true,
            onError: (errors: Record<string, string>) => {
                setIsSaving(false);
                toast.error(Object.values(errors)[0] || 'The email could not be saved.');
            },
            onSuccess: () => {
                setIsSaving(false);
                setIsSaveOpen(false);
                rememberSaved(name);
            },
        };

        if (saved && saved.name.toLowerCase() === name.toLowerCase()) {
            router.patch(route('admin.bid-text-templates.update', saved.uuid), payload, visit);
            return;
        }

        router.post(route('admin.bid-text-templates.store'), payload, visit);
    };

    const resetImport = () => {
        setImportFile(null);
        setImportName('');
        setSaveImported(true);
        setIsImporting(false);

        if (importInputRef.current) {
            importInputRef.current.value = '';
        }
    };

    const importText = () => {
        if (!importFile) {
            toast.error('Choose a text file to import.');
            return;
        }

        setIsImporting(true);
        router.post(route('admin.bid-text-templates.import'), {
            file: importFile,
            name: importName.trim(),
            save: saveImported ? 1 : 0,
            kind: EMAIL_KIND,
        }, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                setIsImporting(false);
                toast.error(Object.values(errors)[0] || 'The file could not be imported.');
            },
            onSuccess: (page) => {
                setIsImporting(false);
                const flash = (page.props as PageProps).flash;

                if (flash?.importedSupplierQuotationEmail) {
                    setCustomBody(flash.importedSupplierQuotationEmail);
                    setSavedId('');
                }

                if (flash?.importedSupplierQuotationEmailTemplateId) {
                    setCustomBody(null);
                    setSavedId(String(flash.importedSupplierQuotationEmailTemplateId));
                    router.reload({ only: ['emailTemplates'] });
                }

                setIsImportOpen(false);
                resetImport();
            },
        });
    };

    const deleteTemplate = () => {
        if (!saved) {
            return;
        }

        setIsDeleting(true);
        router.delete(route('admin.bid-text-templates.destroy', saved.uuid), {
            preserveScroll: true,
            preserveState: true,
            onError: () => {
                setIsDeleting(false);
                toast.error('The saved email could not be removed.');
            },
            onSuccess: () => {
                setIsDeleting(false);
                setIsDeleteOpen(false);
                setSavedId('');
                router.reload({ only: ['emailTemplates'] });
            },
        });
    };

    return (
        <section id="supplier-rfq" className="scroll-mt-24 rounded-lg border border-emerald-200 bg-emerald-50/70 p-4 dark:border-emerald-900 dark:bg-emerald-950/30">
            <h3 className="mb-1 flex items-center gap-2 text-sm font-semibold text-emerald-800 dark:text-emerald-200">
                <span className="flex size-7 items-center justify-center rounded-md bg-emerald-600 text-white">
                    <MailIcon className="size-4" />
                </span>
                Supplier request for quote
            </h3>
            <p className="mb-4 text-sm text-muted-foreground">Click a saved email to use it. Create, update, and remove emails the same way as bids and quotations.</p>
            <div className="-mx-1 mt-4 flex min-w-0 items-start gap-4 overflow-x-auto overscroll-x-contain px-1 pt-2 pb-3">
                <button type="button" className="w-[7.25rem] shrink-0 text-center" onClick={() => {
                    setCustomBody(null);
                    setSavedId('');
                }}>
                    <span className={cn(
                        'flex h-36 w-full items-center justify-center rounded-[4px] border-[3px] bg-white p-3 text-center text-xs font-medium leading-4 text-emerald-700 shadow-sm dark:bg-background dark:text-emerald-300',
                        savedId === '' ? 'border-emerald-600 ring-2 ring-emerald-600 ring-offset-2 ring-offset-background' : 'border-emerald-600',
                    )}>
                        Generated request
                    </span>
                    <span className="mt-2 block text-xs font-medium leading-4 text-foreground">From these fields</span>
                </button>
                <button
                    type="button"
                    className="w-[7.25rem] shrink-0 text-center"
                    onClick={() => {
                        setTemplateName('');
                        setIsSaveOpen(true);
                    }}
                >
                    <span className="flex h-36 w-full items-center justify-center rounded-[4px] border-[3px] border-emerald-600 bg-white p-3 shadow-sm dark:bg-background">
                        <PlusIcon className="size-7 text-emerald-600 dark:text-emerald-300" />
                    </span>
                    <span className="mt-2 block text-xs font-medium leading-4 text-foreground">Create new</span>
                </button>
                {templates.map((template) => {
                    const selected = String(template.id) === savedId;

                    return (
                        <button key={template.id} type="button" aria-pressed={selected} className="w-[7.25rem] shrink-0 text-center" onClick={() => chooseTemplate(template)}>
                            <span className={cn(
                                'relative block h-36 w-full overflow-hidden rounded-[4px] bg-white shadow-[0_1px_2px_rgba(15,23,42,0.12)] dark:bg-background',
                                selected ? 'ring-2 ring-emerald-600 ring-offset-2 ring-offset-background' : 'border border-border',
                            )}>
                                <span
                                    className="pointer-events-none absolute left-1.5 top-2 origin-top-left text-left text-[7px] leading-[1.45] text-slate-600 dark:text-slate-300 [&_*]:mt-0 [&_p]:mb-1 [&_strong]:font-semibold"
                                    style={{ width: 196, transform: 'scale(0.52)' }}
                                    dangerouslySetInnerHTML={{ __html: template.body }}
                                />
                            </span>
                            <span className="mt-2 block text-xs font-medium leading-4 text-muted-foreground">{template.name}</span>
                        </button>
                    );
                })}
            </div>
            <div className="mb-4 flex flex-wrap gap-2">
                <Button type="button" variant="outline" onClick={() => setIsImportOpen(true)}>
                    <FileUpIcon data-icon="inline-start" />
                    Import text
                </Button>
                <Button type="button" variant="outline" onClick={() => {
                    setTemplateName(saved?.name ?? '');
                    setIsSaveOpen(true);
                }}>
                    <SaveIcon data-icon="inline-start" />
                    {saved ? 'Update saved email' : 'Save as reusable text'}
                </Button>
                <Button type="button" variant="outline" disabled={!saved} onClick={() => setIsDeleteOpen(true)}>
                    <Trash2Icon data-icon="inline-start" />
                    Delete saved email
                </Button>
            </div>
            <div className="mt-4 grid items-start gap-6 xl:grid-cols-2">
                    <div className="grid gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>Referral</CardTitle>
                                <CardDescription>Optional. The recommendation sentence appears only when one of these is filled.</CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-2">
                                <Field label="Referral contact name">
                                    <TextInput className={inputClass} value={draft.referralName} onChange={(event) => patch({ referralName: event.target.value })} />
                                </Field>
                                <Field label="Referral company">
                                    <TextInput className={inputClass} value={draft.referralCompany} onChange={(event) => patch({ referralCompany: event.target.value })} />
                                </Field>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Projects</CardTitle>
                                <CardDescription>The subject uses the project selected above. Add another project when this request covers more than one.</CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4">
                                <div>
                                    <InputLabel className="text-emerald-700 dark:text-emerald-300" value="Send to" />
                                    {emails.length === 0 ? (
                                        <p className="mt-2 text-sm text-muted-foreground">Select a supplier above to choose an email address.</p>
                                    ) : (
                                        <div className="mt-2 grid gap-2">
                                            {emails.map((item) => (
                                                <label key={item.id} className="flex items-center gap-2 text-sm text-foreground">
                                                    <Checkbox
                                                        checked={selectedEmailIds.includes(String(item.id))}
                                                        onChange={(event) => setSelectedEmailIds((current) => (
                                                            event.target.checked
                                                                ? [...current, String(item.id)]
                                                                : current.filter((id) => id !== String(item.id))
                                                        ))}
                                                    />
                                                    <span>{item.email}</span>
                                                    {item.label ? <span className="text-muted-foreground">{item.label}</span> : null}
                                                    {item.is_primary ? <span className="text-xs font-medium text-emerald-700 dark:text-emerald-300">Primary</span> : null}
                                                </label>
                                            ))}
                                        </div>
                                    )}
                                    <div className="mt-3 flex flex-col gap-2 sm:flex-row sm:items-start">
                                        <div className="min-w-0 flex-1">
                                            <TextInput
                                                type="email"
                                                inputMode="email"
                                                autoComplete="email"
                                                className={inputClass}
                                                value={extraEmail}
                                                placeholder="name@supplier.com"
                                                aria-label="Additional email address"
                                                onChange={(event) => {
                                                    setExtraEmail(event.target.value);
                                                    setExtraEmailError('');
                                                }}
                                                onKeyDown={(event) => {
                                                    if (event.key === 'Enter') {
                                                        event.preventDefault();
                                                        addExtraEmail();
                                                    }
                                                }}
                                            />
                                            {extraEmailError ? <p className="mt-1 text-sm text-destructive">{extraEmailError}</p> : null}
                                        </div>
                                        <Button type="button" variant="outline" className="sm:mt-1" onClick={addExtraEmail}>
                                            Add email
                                        </Button>
                                    </div>
                                    {extraEmails.length > 0 ? (
                                        <div className="mt-2 grid gap-2">
                                            {extraEmails.map((address) => (
                                                <label key={address} className="flex items-center gap-2 text-sm text-foreground">
                                                    <Checkbox checked disabled />
                                                    <span>{address}</span>
                                                    <button type="button" className="text-xs text-muted-foreground underline-offset-2 hover:underline" onClick={() => setExtraEmails((current) => current.filter((item) => item !== address))}>
                                                        Remove
                                                    </button>
                                                </label>
                                            ))}
                                        </div>
                                    ) : null}
                                </div>
                                {draft.projects.map((project, index) => (
                                    <div key={project.id} className="grid gap-3 rounded-lg border border-emerald-200 p-4 dark:border-emerald-900">
                                        <div className="flex items-center justify-between gap-3">
                                            <p className="text-sm font-medium text-emerald-700 dark:text-emerald-300">Project {index + 1}</p>
                                            {draft.projects.length > 1 ? (
                                                <Button type="button" variant="outline" size="sm" onClick={() => patch({ projects: draft.projects.filter((item) => item.id !== project.id) })}>
                                                    <Trash2Icon data-icon="inline-start" />
                                                    Remove
                                                </Button>
                                            ) : null}
                                        </div>
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            {index === 0 ? (
                                                <Field label="Project name">
                                                    <p className="mt-2 text-sm text-foreground">{selectedProject || 'Select a project above.'}</p>
                                                </Field>
                                            ) : (
                                                <Field label="Project name">
                                                    <TextInput className={inputClass} value={project.name} placeholder="Mooreland Elementary School" onChange={(event) => patchProject(project.id, { name: event.target.value })} />
                                                </Field>
                                            )}
                                            <Field label="City and state">
                                                <TextInput className={inputClass} value={project.location} placeholder="Carlisle, PA" onChange={(event) => patchProject(project.id, { location: event.target.value })} />
                                            </Field>
                                        </div>
                                        <Field label="Spec / addendum reference">
                                            <TextInput className={inputClass} value={project.spec} placeholder="A6.3 Addendum 4" onChange={(event) => patchProject(project.id, { spec: event.target.value })} />
                                        </Field>
                                        {index === 0 ? (
                                            <>
                                                <div>
                                                    <InputLabel className="text-emerald-700 dark:text-emerald-300" value="Openings" />
                                                    {details.openings.length === 0 ? (
                                                        <p className="mt-2 text-sm text-muted-foreground">Select an opening above and add a product or a service. It will show here with that item.</p>
                                                    ) : (
                                                        <div className="mt-2 grid gap-2">
                                                            {details.openings.map((opening) => (
                                                                <div key={opening.id} className="rounded-md border border-emerald-600 bg-emerald-50 px-3 py-2 text-sm text-emerald-950 dark:border-emerald-500 dark:bg-emerald-950/40 dark:text-emerald-100">
                                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                                        <p className="font-medium">{opening.label || 'Opening'}</p>
                                                                        <Button type="button" variant="outline" size="sm" onClick={copyAndAttach}>
                                                                            <PaperclipIcon data-icon="inline-start" />
                                                                            Copy and attach
                                                                        </Button>
                                                                    </div>
                                                                    <div className="mt-1 grid gap-1">
                                                                        {(opening.items ?? []).map((item) => (
                                                                            <p key={`${item.kind}-${item.label}`}>
                                                                                {item.kind}: {item.label}{item.price ? ` · $${item.price}` : ''}
                                                                            </p>
                                                                        ))}
                                                                    </div>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    )}
                                                </div>
                                                <Field label="Product categories sought">
                                                    <TextInput className={inputClass} value={draft.categories} onChange={(event) => patch({ categories: event.target.value })} />
                                                </Field>
                                                <Field label="Scope and quantities">
                                                    <div className="mt-1">
                                                        <RichTextEditor id="supplier-rfq-scope" compact showPlaceholders={false} value={notesToHtml(details.scope)} onChange={(html) => details.onScope?.(html)} />
                                                    </div>
                                                </Field>
                                                <Field label="Exclusions">
                                                    <div className="mt-1">
                                                        <RichTextEditor id="supplier-rfq-exclusions" compact showPlaceholders={false} value={notesToHtml(details.exclusions)} onChange={(html) => details.onExclusions?.(html)} />
                                                    </div>
                                                </Field>
                                                <Field label="Quoting notes">
                                                    <div className="mt-1">
                                                        <RichTextEditor id="supplier-rfq-notes" compact showPlaceholders={false} value={notesToHtml(details.notes)} onChange={(html) => details.onNotes?.(html)} />
                                                    </div>
                                                </Field>
                                                <div>
                                                    <InputLabel className="text-emerald-700 dark:text-emerald-300" value="Ratings and thickness" />
                                                    <p className="mt-2 text-sm text-foreground">
                                                        {ratings || 'Add a product or a service to a selected opening. Fire-rated openings use the fire rating, bullet-resistant openings use the ballistic rating, and the others use thickness.'}
                                                    </p>
                                                </div>
                                            </>
                                        ) : (
                                            <>
                                                <Field label="Scope and quantities">
                                                    <div className="mt-1">
                                                        <RichTextEditor id={`supplier-rfq-scope-${project.id}`} compact showPlaceholders={false} value={notesToHtml(project.scope)} onChange={(html) => patchProject(project.id, { scope: html })} />
                                                    </div>
                                                </Field>
                                                <Field label="Ratings and thickness" hint="Use the fire rating for fire doors, the ballistic rating for bullet-resistant openings, and thickness for the others.">
                                                    <div className="mt-1">
                                                        <RichTextEditor id={`supplier-rfq-ratings-${project.id}`} compact showPlaceholders={false} value={notesToHtml(project.ratings)} onChange={(html) => patchProject(project.id, { ratings: html })} />
                                                    </div>
                                                </Field>
                                                <Field label="Quoting notes">
                                                    <div className="mt-1">
                                                        <RichTextEditor id={`supplier-rfq-notes-${project.id}`} compact showPlaceholders={false} value={notesToHtml(project.notes)} onChange={(html) => patchProject(project.id, { notes: html })} />
                                                    </div>
                                                </Field>
                                            </>
                                        )}
                                    </div>
                                ))}
                                <Button type="button" variant="outline" onClick={() => patch({ projects: [...draft.projects, emptyRfqProject(nextProjectId())] })}>
                                    <PlusIcon data-icon="inline-start" />
                                    Add another project
                                </Button>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Deadlines and signature</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-2">
                                <Field label="Subcontractor pricing target date">
                                    <TextInput type="date" className={inputClass} value={draft.pricingDate} onChange={(event) => patch({ pricingDate: event.target.value })} />
                                </Field>
                                <Field label="Requested response" hint="Type “today” or pick a date.">
                                    <TextInput className={inputClass} value={draft.responseDate} onChange={(event) => patch({ responseDate: event.target.value })} />
                                    <TextInput
                                        type="date"
                                        className={inputClass}
                                        aria-label="Pick a response date"
                                        value={/^\d{4}-\d{2}-\d{2}$/.test(draft.responseDate) ? draft.responseDate : ''}
                                        onChange={(event) => patch({ responseDate: event.target.value })}
                                    />
                                </Field>
                                <Field label="Sender name">
                                    <TextInput className={inputClass} value={draft.senderName} onChange={(event) => patch({ senderName: event.target.value })} />
                                </Field>
                                <Field label="Sender title">
                                    <TextInput className={inputClass} value={draft.senderTitle} onChange={(event) => patch({ senderTitle: event.target.value })} />
                                </Field>
                                <Field label="Sender phone">
                                    <TextInput className={inputClass} value={draft.senderPhone} onChange={(event) => patch({ senderPhone: event.target.value })} />
                                </Field>
                                <Field label="Sender email">
                                    <TextInput type="email" className={inputClass} value={draft.senderEmail} onChange={(event) => patch({ senderEmail: event.target.value })} />
                                </Field>
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="xl:sticky xl:top-4 xl:max-h-[calc(100dvh-2rem)] xl:overflow-auto">
                        <CardHeader>
                            <CardTitle>Email preview</CardTitle>
                            <CardDescription>{saved ? `Showing the saved email “${saved.name}”.` : 'The subject and body update as you type.'}</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            <div className="flex flex-wrap gap-2">
                                <Button type="button" variant="outline" onClick={() => void copy('subject')}>
                                    <CopyIcon data-icon="inline-start" />
                                    {copied === 'subject' ? 'Copied' : 'Copy subject'}
                                </Button>
                                <Button type="button" variant="outline" onClick={() => void copy('body')}>
                                    <CopyIcon data-icon="inline-start" />
                                    {copied === 'body' ? 'Copied' : 'Copy email body'}
                                </Button>
                                <Button type="button" variant="outline" onClick={copyAndAttach}>
                                    <PaperclipIcon data-icon="inline-start" />
                                    Copy and attach items
                                </Button>
                                <Button type="button" disabled={isSending || recipients.length === 0 || !sender.mailbox} onClick={sendFromMailbox}>
                                    <MailIcon data-icon="inline-start" />
                                    {isSending ? 'Sending…' : 'Send from Microsoft 365'}
                                </Button>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {sender.mailbox ? `Sends from ${sender.mailbox}.` : 'This account has no Microsoft 365 mailbox assigned.'}
                            </p>
                            <div>
                                <InputLabel className="text-emerald-700 dark:text-emerald-300" value="Files to attach" />
                                <input
                                    type="file"
                                    multiple
                                    className="mt-1 block w-full text-sm text-muted-foreground file:mr-3 file:h-11 file:rounded-md file:border-0 file:bg-emerald-600 file:px-3 file:text-sm file:text-white"
                                    onChange={(event) => {
                                        const picked = [...(event.target.files ?? [])];
                                        setAttachmentFiles((current) => [...current, ...picked]);
                                        event.target.value = '';
                                    }}
                                />
                                {quotationFile ? <p className="mt-1 text-sm text-muted-foreground">The saved quotation file is included: {quotationFile.name}</p> : null}
                                {pendingFile ? <p className="mt-1 text-sm text-muted-foreground">The quotation file you just chose is included: {pendingFile.name}</p> : null}
                                {attachmentFiles.length > 0 ? (
                                    <div className="mt-2 grid gap-1">
                                        {attachmentFiles.map((file) => (
                                            <div key={`${file.name}-${file.size}-${file.lastModified}`} className="flex items-center justify-between gap-2 text-sm">
                                                <span className="min-w-0 truncate">{file.name}</span>
                                                <button type="button" className="text-xs text-muted-foreground underline-offset-2 hover:underline" onClick={() => setAttachmentFiles((current) => current.filter((item) => item !== file))}>
                                                    Remove
                                                </button>
                                            </div>
                                        ))}
                                    </div>
                                ) : null}
                            </div>
                            <div>
                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">Subject</p>
                                <p className="mt-1 text-sm font-medium text-foreground">{email.subject}</p>
                            </div>
                            <div>
                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">Body</p>
                                <pre className="mt-1 whitespace-pre-wrap font-sans text-sm leading-6 text-foreground">{email.body}</pre>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            <AlertDialog open={isSaveOpen} onOpenChange={setIsSaveOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{saved && templateName.trim().toLowerCase() === saved.name.toLowerCase() ? 'Update saved email' : 'Save reusable email'}</AlertDialogTitle>
                        <AlertDialogDescription>
                            This saves a named card you can click to change the email. If the name already exists, that saved email is updated.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <div className="flex flex-col gap-3">
                        <div className="flex flex-col gap-2">
                            <InputLabel htmlFor="supplier-rfq-email-name" value="Name" />
                            <TextInput
                                id="supplier-rfq-email-name"
                                value={templateName}
                                placeholder="Sales review"
                                onChange={(event) => setTemplateName(event.target.value)}
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter') {
                                        event.preventDefault();
                                        saveTemplate();
                                    }
                                }}
                            />
                        </div>
                        <AlertDialogFooter>
                            <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                            <Button type="button" disabled={isSaving} onClick={saveTemplate}>Save text only</Button>
                        </AlertDialogFooter>
                    </div>
                </AlertDialogContent>
            </AlertDialog>
            <AlertDialog open={isImportOpen} onOpenChange={(open) => {
                setIsImportOpen(open);
                if (!open) {
                    resetImport();
                }
            }}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Import email text</AlertDialogTitle>
                        <AlertDialogDescription>
                            Import a Word file (.doc or .docx) or a PDF. .txt and .html also work.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <div className="flex flex-col gap-3">
                        <input
                            ref={importInputRef}
                            type="file"
                            accept=".doc,.docx,.pdf,.txt,.text,.html,.htm,.rtf,.odt,.md,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/pdf,text/plain,text/html"
                            className="block w-full text-sm text-muted-foreground file:mr-4 file:rounded-md file:border-0 file:bg-emerald-600 file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-emerald-700"
                            onChange={(event) => {
                                const file = event.target.files?.[0] ?? null;
                                setImportFile(file);
                                if (file && importName.trim() === '') {
                                    setImportName(file.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim());
                                }
                            }}
                        />
                        <TextInput value={importName} placeholder="Sales review" onChange={(event) => setImportName(event.target.value)} />
                        <label className="flex items-center gap-2 text-sm text-foreground">
                            <Checkbox checked={saveImported} onChange={(event) => setSaveImported(event.target.checked)} />
                            Save as reusable text
                        </label>
                        <AlertDialogFooter>
                            <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                            <Button type="button" disabled={isImporting || !importFile} onClick={importText}>
                                {saveImported ? 'Import and save text' : 'Import into this email'}
                            </Button>
                        </AlertDialogFooter>
                    </div>
                </AlertDialogContent>
            </AlertDialog>
            <AlertDialog open={isDeleteOpen} onOpenChange={setIsDeleteOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete this saved email?</AlertDialogTitle>
                        <AlertDialogDescription>
                            “{saved?.name ?? 'This email'}” will be removed from the library. The request built from these fields stays available.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Keep email</AlertDialogCancel>
                        <AlertDialogAction type="button" disabled={isDeleting} onClick={deleteTemplate}>
                            Delete saved email
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </section>
    );
}
