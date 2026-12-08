import Checkbox from '@/Components/Checkbox';
import { type CreatableOption } from '@/Components/CreatableSelect';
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
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { cn } from '@/lib/utils';
import { formatPhoneDisplay } from '@/lib/phoneFormatting';
import { notesToHtml } from '@/lib/notesHtml';
import { buildSupplierRfq, emptyRfqProject, performanceSummary, plainEmail, type OpeningPerformance, type RfqDraft, type RfqProject } from '@/lib/supplierRfqEmail';
import { PageProps } from '@/types';
import { router } from '@inertiajs/react';
import { CheckIcon, CopyIcon, EyeIcon, FileUpIcon, MailIcon, PaperclipIcon, PlusIcon, SaveIcon, Trash2Icon } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { toast } from 'sonner';

type SavedEmail = {
    id: number;
    uuid: string;
    name: string;
    subject?: string | null;
    category?: string | null;
    body: string;
};

type Sender = {
    name: string;
    title: string;
    phone: string;
    email: string;
    mailbox?: string;
    role?: string;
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

function deliveryRecipients(emails: SupplierEmail[], selectedIds: string[], added: { email: string; checked: boolean }[]): string[] {
    const seen = new Set<string>();

    return [
        ...emails.filter((item) => selectedIds.includes(String(item.id))).map((item) => item.email.trim()),
        ...added.filter((item) => item.checked).map((item) => item.email.trim()),
    ].filter((email) => {
        const key = email.toLowerCase();

        if (key === '' || seen.has(key)) {
            return false;
        }

        seen.add(key);

        return true;
    });
}

const DEFAULT_CATEGORY = '';

function emailHtml(text: string): string {
    return text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .split(/\n{2,}/)
        .map((paragraph) => `<p>${paragraph.replace(/\n/g, '<br>')}</p>`)
        .join('');
}

function escapeHtml(value: string): string {
    return value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function fillTokens(text: string, fields: Record<string, string>, escape: boolean): string {
    return text.replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/gi, (token, key: string) => {
        if (!Object.prototype.hasOwnProperty.call(fields, key)) {
            return token;
        }

        const value = fields[key] ?? '';

        return escape ? escapeHtml(value) : value;
    });
}

function tidyContactLines(html: string): string {
    return html.replace(/<p>([\s\S]*?)<\/p>/gi, (paragraph, inner: string) => {
        const text = inner
            .replace(/<strong>\s*<\/strong>/gi, '')
            .replace(/<br\s*\/?>/gi, ' ')
            .replace(/<[^>]+>/g, '')
            .replace(/&nbsp;/g, ' ')
            .trim();
        const cleaned = text.replace(/^[\s|·]+|[\s|·]+$/g, '').trim();

        if (cleaned === '') {
            return '';
        }

        if (text === cleaned) {
            return paragraph;
        }

        const formatted = inner
            .replace(/<strong>\s*<\/strong>/gi, '')
            .replace(/^\s*(?:\|\s*|·\s*)+/, '')
            .replace(/(?:\s*\|\s*|\s*·\s*)+$/g, '')
            .trim();

        return formatted === '' ? '' : `<p>${formatted}</p>`;
    });
}

function materialParagraphs(openings: { label?: string; items?: { kind: string; label: string }[] }[], summary: string): string {
    const products = openings.flatMap((opening) => (opening.items ?? []).map((item) => {
        const kind = item.kind === 'Service' ? 'Service' : 'Product';
        const where = opening.label || 'Opening';

        return `<p><strong>${kind}:</strong> ${escapeHtml(where)}: ${escapeHtml(item.label)}</p>`;
    }));

    if (products.length === 0) {
        return '';
    }

    const heading = `<p><strong>Ratings &amp; thickness</strong>${summary ? ` ${escapeHtml(summary)}` : ''}</p>`;

    return heading + products.join('');
}

function withoutMaterials(html: string): string {
    return html
        .replace(/(?:<br\s*\/?>)?\s*-?\s*Ratings\s*(?:&amp;|&)\s*thickness:[^<]*/gi, '')
        .replace(/<p[^>]*>\s*<strong>Ratings\s*(?:&amp;|&)\s*thickness<\/strong>[\s\S]*?<\/p>(?:\s*<p[^>]*>\s*<strong>(?:Product|Service):<\/strong>[\s\S]*?<\/p>)*/gi, '');
}

function signatureParagraph(paragraph: string): boolean {
    const text = paragraph
        .replace(/<[^>]+>/g, ' ')
        .replace(/&amp;/g, '&')
        .replace(/&nbsp;/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();

    return text !== '' && (
        /^best regards,?$/i.test(text)
        || /\s-\s(?:owner|employee)$/i.test(text)
        || /^[\d()+\-.\s]{7,}$/.test(text)
        || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(text)
        || /^(?:https?:\/\/|www\.)/i.test(text)
    );
}

function withoutSignature(html: string): string {
    let current = html.replace(/<div[^>]*data-gateway-signature="sender"[^>]*>[\s\S]*?<\/div>/gi, '').trimEnd();

    while (true) {
        const match = current.match(/(<p[^>]*>[\s\S]*?<\/p>)\s*$/i);

        if (!match || !signatureParagraph(match[1])) {
            break;
        }

        current = current.slice(0, match.index).trimEnd();
    }

    return current;
}

function openingListLines(openings: { label?: string; items?: { kind: string; label: string }[] }[], kind: 'Product' | 'Service'): string {
    return openings.flatMap((opening) => (opening.items ?? [])
        .filter((item) => (kind === 'Service' ? item.kind === 'Service' : item.kind !== 'Service'))
        .map((item) => `<p><strong>${kind}:</strong> ${escapeHtml(opening.label || 'Opening')}: ${escapeHtml(item.label)}</p>`))
        .join('');
}

function fillEmailLists(html: string, openings: { label?: string; items?: { kind: string; label: string }[] }[], summary: string): string {
    const blocks: Record<string, string> = {
        opening_products: openingListLines(openings, 'Product'),
        opening_services: openingListLines(openings, 'Service'),
    };
    const ratings = Object.values(blocks).some((lines) => lines !== '')
        ? `<p><strong>Ratings &amp; thickness</strong>${summary ? ` ${escapeHtml(summary)}` : ''}</p>`
        : '';
    let ratingsPlaced = false;
    let next = html;

    Object.entries(blocks).forEach(([key, lines]) => {
        if (!next.includes(`{{${key}}}`)) {
            return;
        }

        const block = lines === '' ? '' : `${ratingsPlaced ? '' : ratings}${lines}`;
        if (lines !== '') {
            ratingsPlaced = true;
        }

        next = next
            .replace(new RegExp(`<p[^>]*>\\s*\\{\\{${key}\\}\\}\\s*</p>`, 'gi'), block)
            .replaceAll(`{{${key}}}`, block);
    });

    return next;
}

function withMaterialLine(html: string, block: string): string {
    const stripped = withoutMaterials(html);

    if (block === '') {
        return stripped;
    }

    if (/requiring material-only pricing:/i.test(stripped)) {
        return stripped.replace(/requiring material-only pricing:[^<]*(<\/p>)?/i, (match) => (
            match.endsWith('</p>') ? `${match}${block}` : `${match}</p>${block}<p>`
        ));
    }

    return `${stripped}${block}`;
}

const inputClass = 'mt-1 h-11 w-full text-base sm:text-sm';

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
        senderEmail: sender.mailbox || '',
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
    categories = [],
    emailCategory = '',
    values = {},
    supplier = { company: '', contact: '', email: '', emails: [] },
    companyName = '',
    companyWebsite = '',
    companyAddress = '',
    details = { scope: '', exclusions: '', notes: '', openings: [] },
    quotationFile = null,
    pendingFile = null,
    quotationUuid = null,
    onLetter,
}: {
    sender: Sender;
    templates?: SavedEmail[];
    categories?: CreatableOption[];
    emailCategory?: string;
    values?: Record<string, string>;
    supplier?: { company: string; contact: string; email: string; emails?: SupplierEmail[] };
    companyName?: string;
    companyWebsite?: string;
    companyAddress?: string;
    quotationFile?: { name: string; url: string } | null;
    pendingFile?: File | null;
    quotationUuid?: string | null;
    onLetter?: (letter: { subject: string; body: string; recipients: string[]; templateUuid: string | null; files: File[]; category: string }) => void;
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
    const [cleanHtml, setCleanHtml] = useState<string | null>(null);
    const [cleanSubject, setCleanSubject] = useState<string | null>(null);
    const [category, setCategory] = useState(() => emailCategory.trim() || DEFAULT_CATEGORY);
    const [picked, setPicked] = useState<'category' | 'generated' | 'email'>('category');
    const [customBody, setCustomBody] = useState<string | null>(null);
    const [editedHtml, setEditedHtml] = useState<string | null>(null);
    const [editedSubject, setEditedSubject] = useState<string | null>(null);
    const [copied, setCopied] = useState<'subject' | 'body' | null>(null);
    const [isSaveOpen, setIsSaveOpen] = useState(false);
    const [isImportOpen, setIsImportOpen] = useState(false);
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const [preview, setPreview] = useState<{ name: string; subject: string; body: string }[] | null>(null);
    const [templateName, setTemplateName] = useState('');
    const [importName, setImportName] = useState('');
    const [importFile, setImportFile] = useState<File | null>(null);
    const [saveImported, setSaveImported] = useState(true);
    const [isSaving, setIsSaving] = useState(false);
    const [isImporting, setIsImporting] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const [extraEmail, setExtraEmail] = useState('');
    const [extraEmailError, setExtraEmailError] = useState('');
    const [extraEmails, setExtraEmails] = useState<{ email: string; checked: boolean }[]>([]);
    const [attachmentFiles, setAttachmentFiles] = useState<File[]>([]);
    const [isSending, setIsSending] = useState(false);
    const importInputRef = useRef<HTMLInputElement>(null);
    const [selectedEmailIds, setSelectedEmailIds] = useState<string[]>(() => chosenEmailIds(emails));
    const emailKey = emails.map((item) => String(item.id)).sort().join(',');
    const previousEmailKey = useRef(emailKey);

    useEffect(() => {
        if (previousEmailKey.current === emailKey) {
            return;
        }

        const previousIds = previousEmailKey.current === '' ? [] : previousEmailKey.current.split(',');
        const nextIds = emailKey === '' ? [] : emailKey.split(',');
        const sameSupplier = nextIds.some((id) => previousIds.includes(id));
        previousEmailKey.current = emailKey;

        if (!sameSupplier) {
            setSelectedEmailIds(chosenEmailIds(emails));
            setExtraEmails([]);

            return;
        }

        setSelectedEmailIds((current) => current.filter((id) => nextIds.includes(id)));
    }, [emailKey, emails]);
    const selectedProject = values.project_name?.trim() ?? '';
    const ratingSummary = performanceSummary(details.openings);
    const materials = materialParagraphs(details.openings, ratingSummary);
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
                ? { ...project, name: selectedProject || project.name, scope: plainEmail(details.scope), notes: plainEmail(details.notes), ratings: '' }
                : { ...project, scope: plainEmail(project.scope), ratings: plainEmail(project.ratings), notes: plainEmail(project.notes) }
        )),
    }), [companyName, details.exclusions, details.notes, details.scope, draft, selectedProject, supplier.company, supplier.contact, supplier.email]);
    const generated = useMemo(() => buildSupplierRfq(addressed), [addressed]);
    const categoryOptions = useMemo<CreatableOption[]>(() => {
        const names = new Map<string, string>();

        categories.forEach((option) => names.set(String(option.id), option.name));
        templates.forEach((template) => {
            const id = (template.category || DEFAULT_CATEGORY).trim() || DEFAULT_CATEGORY;
            if (!names.has(id)) {
                names.set(id, id);
            }
        });
        return [...names.entries()].map(([id, name]) => ({ id, name }));
    }, [categories, templates]);
    const visibleTemplates = templates.filter((template) => (template.category || DEFAULT_CATEGORY) === (category.trim() || DEFAULT_CATEGORY));
    const saved = visibleTemplates.find((template) => String(template.id) === savedId);
    const selectedTemplate = picked === 'email' ? saved : undefined;
    const sourceHtml = customBody !== null
        ? customBody
        : saved
            ? saved.body
            : emailHtml(generated.body);
    const knownFields: Record<string, string> = {
        company_name: companyName,
        company_website: companyWebsite,
        company_address: companyAddress,
        current_user_name: draft.senderName,
        user_title: draft.senderTitle,
        user_phone: draft.senderPhone,
        user_email: draft.senderEmail,
        project_name: selectedProject || values.project_name || '',
        project_number: values.project_number || '',
        project_address: values.project_address || '',
    };
    const composeLetter = (html: string) => {
        const usesList = /\{\{opening_(products|services)\}\}/.test(html);
        const letter = withoutSignature(usesList ? fillEmailLists(html, details.openings, ratingSummary) : withMaterialLine(html, materials));

        return tidyContactLines(fillTokens(letter, knownFields, true));
    };
    const messageHtml = composeLetter(editedHtml ?? sourceHtml);
    const email = {
        subject: fillTokens(editedSubject ?? (saved?.subject?.trim() || generated.subject), knownFields, false),
        body: plainEmail(messageHtml, values) || generated.body,
    };
    const resetEdits = () => {
        setEditedHtml(null);
        setEditedSubject(null);
    };
    const recipients = deliveryRecipients(emails, selectedEmailIds, extraEmails);

    onLetter?.({
        subject: email.subject,
        body: messageHtml,
        recipients,
        templateUuid: saved?.uuid ?? null,
        files: [...attachmentFiles, ...(pendingFile instanceof File ? [pendingFile] : [])],
        category: category.trim() || DEFAULT_CATEGORY,
    });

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

        const alreadyListed = extraEmails.some((item) => item.email === value) || emails.some((item) => item.email.trim().toLowerCase() === value);

        if (alreadyListed) {
            setExtraEmailError('That email is already on the list.');
            return;
        }

        setExtraEmails((current) => [...current, { email: value, checked: true }]);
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
            body: messageHtml,
            recipients,
            files,
            ...(quotationUuid ? { quotation: quotationUuid } : {}),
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
        setCleanHtml(null);
        setCleanSubject(null);
        resetEdits();
        setSavedId(String(template.id));
        toast.success(`Using “${template.name}”.`);
    };

    const rememberSaved = (name: string, body: string, subject: string) => {
        router.reload({
            only: ['emailTemplates'],
            onSuccess: (page) => {
                const matches = ((page.props.emailTemplates ?? []) as SavedEmail[])
                    .filter((template) => template.name.toLowerCase() === name.toLowerCase() && (template.category || DEFAULT_CATEGORY) === (category.trim() || DEFAULT_CATEGORY));
                const created = matches.sort((left, right) => Number(right.id) - Number(left.id))[0];

                if (created) {
                    setPicked('email');
                    setSavedId(String(created.id));
                    setCleanHtml(body);
                    setCleanSubject(subject);
                    setEditedHtml(null);
                    setEditedSubject(null);
                }
            },
        });
    };

    const saveTemplate = (name?: string) => {
        const resolvedName = typeof name === 'string' ? name.trim() : templateName.trim();

        if (resolvedName === '') {
            toast.error('Enter a name for this email.');
            return;
        }

        if (email.body.trim() === '') {
            toast.error('Write the email before saving it.');
            return;
        }

        setIsSaving(true);
        const body = messageHtml;
        const subject = email.subject.trim();
        const payload = {
            name: resolvedName,
            subject,
            body,
            category: category.trim() || DEFAULT_CATEGORY,
        };
        const namedTemplate = saved && saved.name.toLowerCase() === resolvedName.toLowerCase()
            ? saved
            : visibleTemplates.find((template) => template.name.toLowerCase() === resolvedName.toLowerCase());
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
                setCleanHtml(body);
                setCleanSubject(subject);
                setCustomBody(body);
                resetEdits();
                rememberSaved(resolvedName, body, subject);
            },
        };

        if (namedTemplate) {
            router.patch(route('admin.supplier-quotations.email-templates.update', namedTemplate.uuid), payload, visit);
            return;
        }

        router.post(route('admin.supplier-quotations.email-templates.store'), payload, visit);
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
        const importedName = importName.trim();
        const keepTemplate = saveImported;
        router.post(route('admin.bid-text-templates.import'), {
            file: importFile,
            name: importedName,
            save: 0,
            kind: 'supplier_quotation_email',
        }, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                setIsImporting(false);
                toast.error(Object.values(errors)[0] || 'The file could not be imported.');
            },
            onSuccess: (page) => {
                const body = (page.props as PageProps).flash?.importedSupplierQuotationEmail;

                if (!body) {
                    setIsImporting(false);
                    setIsImportOpen(false);
                    resetImport();
                    return;
                }

                if (!keepTemplate) {
                    setIsImporting(false);
                    resetEdits();
                    setCustomBody(body);
                    setSavedId('');
                    setIsImportOpen(false);
                    resetImport();
                    return;
                }

                router.post(route('admin.supplier-quotations.email-templates.store'), {
                    name: importedName || 'Imported email',
                    subject: email.subject,
                    body,
                    category: category.trim() || DEFAULT_CATEGORY,
                }, {
                    preserveScroll: true,
                    preserveState: true,
                    onFinish: () => setIsImporting(false),
                    onSuccess: () => {
                        setIsImportOpen(false);
                        resetImport();
                        rememberSaved(importedName || 'Imported email', body, email.subject.trim());
                    },
                });
            },
        });
    };

    const deleteTemplate = () => {
        if (!selectedTemplate) {
            return;
        }

        setIsDeleting(true);
        router.delete(route('admin.supplier-quotations.email-templates.destroy', selectedTemplate.uuid), {
            preserveScroll: true,
            preserveState: true,
            onError: () => {
                setIsDeleting(false);
                toast.error('The saved email could not be removed.');
            },
            onSuccess: () => {
                setIsDeleting(false);
                setIsDeleteOpen(false);
                resetEdits();
                setSavedId('');
                router.reload({ only: ['emailTemplates'] });
            },
        });
    };

    const baselineHtml = composeLetter(sourceHtml);
    const baselineSubject = (saved?.subject?.trim() || generated.subject).trim();
    const textChanged = cleanHtml !== null
        ? (plainEmail(messageHtml) !== plainEmail(cleanHtml) || email.subject.trim() !== (cleanSubject ?? ''))
        : (plainEmail(messageHtml) !== plainEmail(baselineHtml) || email.subject.trim() !== baselineSubject);
    const saveTextChanges = () => {
        if (!textChanged) {
            toast.error('There are no text changes to save.');
            return;
        }

        if (saved) {
            saveTemplate(saved.name);
            return;
        }

        const suggested = categoryOptions.find((option) => String(option.id) === (category.trim() || DEFAULT_CATEGORY))?.name ?? 'Supplier request';
        setTemplateName(suggested);
        setIsSaveOpen(true);
    };

    return (
        <section id="supplier-rfq" className="scroll-mt-24 rounded-lg border border-emerald-200 bg-emerald-50/70 p-3 sm:p-4 dark:border-emerald-900 dark:bg-emerald-950/30">
            <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold text-emerald-800 dark:text-emerald-200">
                <span className="flex size-7 items-center justify-center rounded-md bg-emerald-600 text-white">
                    <MailIcon className="size-4" />
                </span>
                Supplier request for quote
            </h3>
            <p className="mb-3 hidden text-sm text-muted-foreground sm:block">Click a category to load its emails. Every category stays here.</p>
            <div className="flex gap-2 overflow-x-auto overscroll-x-contain px-0.5 py-2">
                {categoryOptions.map((option) => {
                    const selected = String(option.id) === (category.trim() || DEFAULT_CATEGORY);
                    const emails = templates.filter((template) => (template.category || DEFAULT_CATEGORY) === String(option.id));

                    return (
                        <div key={option.id} className="w-[5.25rem] shrink-0 text-center">
                            <button
                                type="button"
                                aria-pressed={selected}
                                className="w-full"
                                onClick={() => {
                                    const nextId = String(option.id);
                                    const first = emails[0];
                                    setCategory(nextId);
                                    setPicked('category');
                                    setCustomBody(null);
                                    setCleanHtml(null);
                                    setCleanSubject(null);
                                    resetEdits();
                                    setSavedId(first ? String(first.id) : '');
                                }}
                            >
                                <span className={cn(
                                    'relative flex h-12 w-full items-center justify-center rounded-md border bg-card px-1.5 text-center text-[11px] font-medium leading-4 text-foreground',
                                    selected && picked === 'category' ? 'border-2 border-emerald-600' : 'border-emerald-600',
                                )}>
                                    {selected && picked === 'category' ? <CheckIcon className="absolute top-1 right-1 size-3.5 text-emerald-600" /> : null}
                                    <span className="line-clamp-1">{option.name}</span>
                                </span>
                            </button>
                            <button
                                type="button"
                                className="mt-1 inline-flex min-h-8 items-center gap-1 px-1 text-[11px] font-medium text-emerald-700 underline-offset-2 hover:underline dark:text-emerald-300"
                                onClick={() => setPreview(emails.map((template) => ({ name: template.name, subject: template.subject ?? '', body: template.body })))}
                            >
                                <EyeIcon className="size-3" />
                                Preview
                            </button>
                        </div>
                    );
                })}
                <div className="w-[5.25rem] shrink-0 text-center">
                    <button type="button" className="w-full" onClick={() => {
                        setPicked('generated');
                        setCustomBody(null);
                        setCleanHtml(null);
                        setCleanSubject(null);
                        resetEdits();
                        setSavedId('');
                    }}>
                        <span className={cn(
                            'relative flex h-12 w-full items-center justify-center rounded-md border bg-card px-1.5 text-center text-[11px] font-medium leading-4 text-emerald-700 dark:text-emerald-300',
                            picked === 'generated' ? 'border-2 border-emerald-600' : 'border-emerald-600',
                        )}>
                            {picked === 'generated' ? <CheckIcon className="absolute top-1 right-1 size-3.5 text-emerald-600" /> : null}
                            Generated
                        </span>
                    </button>
                    <button type="button" className="mt-1 inline-flex min-h-8 items-center gap-1 px-1 text-[11px] font-medium text-emerald-700 underline-offset-2 hover:underline dark:text-emerald-300" onClick={() => setPreview([{ name: 'Generated request', subject: email.subject, body: messageHtml }])}>
                        <EyeIcon className="size-3" />
                        Preview
                    </button>
                </div>
                <button
                    type="button"
                    className="w-[5.25rem] shrink-0 text-center"
                    onClick={() => {
                        setTemplateName('');
                        setIsSaveOpen(true);
                    }}
                >
                    <span className="flex h-12 w-full items-center justify-center rounded-md border border-emerald-600 bg-card">
                        <PlusIcon className="size-4 text-emerald-600 dark:text-emerald-300" />
                    </span>
                    <span className="mt-1 block text-[10px] font-medium leading-4 text-foreground">Create new</span>
                </button>
                {visibleTemplates.map((template) => {
                    const selected = String(template.id) === savedId;

                    return (
                        <div key={template.id} className="w-[5.25rem] shrink-0 text-center">
                            <button type="button" aria-pressed={selected && picked === 'email'} className="w-full" onClick={() => { setPicked('email'); chooseTemplate(template); }}>
                                <span className={cn(
                                    'relative flex h-12 w-full items-center justify-center rounded-md bg-card px-1.5 text-center text-[11px] font-medium leading-4 text-foreground',
                                    selected && picked === 'email' ? 'border-2 border-emerald-600' : 'border border-border',
                                )}>
                                    {selected && picked === 'email' ? <CheckIcon className="absolute top-1 right-1 size-3.5 text-emerald-600" /> : null}
                                    <span className="line-clamp-1">{template.name}</span>
                                </span>
                            </button>
                            <button type="button" className="mt-1 inline-flex min-h-8 items-center gap-1 px-1 text-[11px] font-medium text-emerald-700 underline-offset-2 hover:underline dark:text-emerald-300" onClick={() => setPreview([{ name: template.name, subject: template.subject ?? '', body: template.body }])}>
                                <EyeIcon className="size-3" />
                                Preview
                            </button>
                        </div>
                    );
                })}
            </div>
            <div className="mb-3 flex gap-2 overflow-x-auto pb-1 sm:flex-wrap sm:overflow-visible">
                <Button type="button" variant="outline" size="sm" className="h-10 shrink-0 sm:h-8" onClick={() => setIsImportOpen(true)}>
                    <FileUpIcon data-icon="inline-start" />
                    Import text
                </Button>
                <Button type="button" variant="outline" size="sm" className="h-10 shrink-0 sm:h-8" disabled={isSaving} onClick={saveTextChanges}>
                    <SaveIcon data-icon="inline-start" />
                    {isSaving ? 'Saving…' : 'Save the text changes'}
                </Button>
                <Button type="button" variant="outline" size="sm" className="h-10 shrink-0 sm:h-8" disabled={!selectedTemplate} onClick={() => setIsDeleteOpen(true)}>
                    <Trash2Icon data-icon="inline-start" />
                    Delete
                </Button>
            </div>
            <div className="mt-3 flex flex-col-reverse items-start gap-3 sm:mt-4 sm:gap-4 xl:grid xl:grid-cols-2 xl:gap-6">
                    <div className="grid w-full gap-3 sm:gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>Referral</CardTitle>
                                <CardDescription className="hidden sm:block">Optional. The recommendation sentence appears only when one of these is filled.</CardDescription>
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
                                <CardDescription className="hidden sm:block">The subject uses the project selected above. Add another project when this request covers more than one.</CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4">
                                <div>
                                    <InputLabel className="text-emerald-700 dark:text-emerald-300" value="Send to" />
                                    <p className="mt-1 text-xs text-muted-foreground">Only checked addresses receive this email.</p>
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
                                            {extraEmails.map((item) => (
                                                <label key={item.email} className="flex items-center gap-2 text-sm text-foreground">
                                                    <Checkbox
                                                        checked={item.checked}
                                                        onChange={(event) => setExtraEmails((current) => current.map((row) => row.email === item.email ? { ...row, checked: event.target.checked } : row))}
                                                    />
                                                    <span>{item.email}</span>
                                                    <button type="button" className="text-xs text-muted-foreground underline-offset-2 hover:underline" onClick={() => setExtraEmails((current) => current.filter((row) => row.email !== item.email))}>
                                                        Remove
                                                    </button>
                                                </label>
                                            ))}
                                        </div>
                                    ) : null}
                                </div>
                                {draft.projects.map((project, index) => (
                                    <div key={project.id} className="grid gap-3 rounded-lg border border-emerald-200 p-3 dark:border-emerald-900">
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
                                                    {materials ? (
                                                        <div className="mt-2 grid gap-2 text-sm text-foreground" dangerouslySetInnerHTML={{ __html: materials }} />
                                                    ) : (
                                                        <p className="mt-2 text-sm text-foreground">Add a product or a service to a selected opening. Fire-rated openings use the fire rating, bullet-resistant openings use the ballistic rating, and the others use thickness.</p>
                                                    )}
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

                    <Card size="sm" className="w-full overflow-hidden rounded-2xl bg-card text-card-foreground shadow-sm xl:sticky xl:top-4 xl:max-h-[calc(100dvh-2rem)] xl:overflow-auto">
                        <CardHeader className="border-b border-border pb-3">
                            <CardTitle>Email</CardTitle>
                            <CardDescription className="hidden sm:block">
                                {selectedTemplate
                                    ? `Save the text changes to keep this wording on “${selectedTemplate.name}”.`
                                    : 'Save the text changes to keep this wording as a new email.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-0 px-0">
                            <div className="grid gap-1 border-b border-border px-4 py-2.5 text-sm">
                                <div className="flex gap-3">
                                    <span className="w-12 shrink-0 pt-0.5 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">To</span>
                                    <p className="min-w-0 flex-1 break-words">{recipients.length > 0 ? recipients.join(', ') : 'Choose who receives this'}</p>
                                </div>
                                <div className="flex gap-3">
                                    <span className="w-12 shrink-0 pt-0.5 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">From</span>
                                    <p className="min-w-0 flex-1">
                                        <span className="font-medium text-foreground">{[companyName.trim(), (sender.name ?? '').trim()].filter(Boolean).join(' - ') || 'Sender'}</span>
                                        <span className="mt-0.5 block break-all text-muted-foreground">{draft.senderEmail || 'Add the sender email below'}</span>
                                    </p>
                                </div>
                            </div>
                            <div className="border-b border-border px-4 py-2">
                                <InputLabel htmlFor="supplier-rfq-subject" className="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground" value="Subject" />
                                <TextInput
                                    id="supplier-rfq-subject"
                                    className="mt-1 h-10 w-full border-0 bg-transparent px-0 text-base shadow-none focus-visible:ring-0 sm:text-sm"
                                    value={email.subject}
                                    onChange={(event) => setEditedSubject(event.target.value)}
                                />
                            </div>
                            <div className="px-2 py-2">
                                <RichTextEditor
                                    id="supplier-rfq-email"
                                    compact
                                    showPlaceholders={false}
                                    value={messageHtml}
                                    onChange={setEditedHtml}
                                />
                            </div>
                            <div className="grid gap-2 border-t border-border px-4 py-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <InputLabel className="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground" value="Files" />
                                    <div className="flex gap-1">
                                        <Button type="button" variant="ghost" size="sm" className="h-8 px-2" onClick={() => void copy('subject')}>
                                            <CopyIcon data-icon="inline-start" />
                                            {copied === 'subject' ? 'Copied' : 'Subject'}
                                        </Button>
                                        <Button type="button" variant="ghost" size="sm" className="h-8 px-2" onClick={() => void copy('body')}>
                                            <CopyIcon data-icon="inline-start" />
                                            {copied === 'body' ? 'Copied' : 'Letter'}
                                        </Button>
                                        <Button type="button" variant="ghost" size="sm" className="h-8 px-2" onClick={copyAndAttach}>
                                            <PaperclipIcon data-icon="inline-start" />
                                            Items
                                        </Button>
                                    </div>
                                </div>
                                <input
                                    type="file"
                                    multiple
                                    className="block w-full text-sm text-muted-foreground file:mr-3 file:h-9 file:rounded-md file:border-0 file:bg-emerald-600 file:px-3 file:text-sm file:text-white"
                                    onChange={(event) => {
                                        const picked = [...(event.target.files ?? [])];
                                        setAttachmentFiles((current) => [...current, ...picked]);
                                        event.target.value = '';
                                    }}
                                />
                                {quotationFile ? <p className="text-xs text-muted-foreground">Saved quotation: {quotationFile.name}</p> : null}
                                {pendingFile ? <p className="text-xs text-muted-foreground">New quotation file: {pendingFile.name}</p> : null}
                                {attachmentFiles.length > 0 ? (
                                    <div className="grid gap-1">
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
                                <p className="text-xs text-muted-foreground">
                                    {sender.mailbox ? `Sends from ${sender.mailbox}.` : 'This account has no Microsoft 365 mailbox assigned.'}
                                    {companyWebsite ? ` ${companyWebsite}` : ''}
                                </p>
                            </div>
                            <div className={cn(
                                'grid gap-2 border-t p-3',
                                textChanged ? 'border-emerald-600 bg-emerald-600/10' : 'border-border',
                            )}>
                                {textChanged ? <p className="text-sm font-medium text-emerald-800 dark:text-emerald-200">You changed this text. Save it before you leave.</p> : null}
                                <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    <Button type="button" variant="outline" className="h-11" disabled={isSaving} onClick={saveTextChanges}>
                                        <SaveIcon data-icon="inline-start" />
                                        {isSaving ? 'Saving…' : 'Save the text changes'}
                                    </Button>
                                    <Button type="button" className="h-11" disabled={isSending || recipients.length === 0} onClick={sendFromMailbox}>
                                        <MailIcon data-icon="inline-start" />
                                        {isSending ? 'Sending…' : 'Send'}
                                    </Button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            <Dialog open={preview !== null} onOpenChange={(open) => { if (!open) { setPreview(null); } }}>
                <DialogContent className="max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{preview?.length === 1 ? preview[0].name : 'Email preview'}</DialogTitle>
                        <DialogDescription>{preview?.length === 1 ? (preview[0].subject || 'Saved email') : `${preview?.length ?? 0} emails`}</DialogDescription>
                    </DialogHeader>
                    <div className="grid max-h-96 gap-3 overflow-y-auto">
                        {preview?.length ? preview.map((item) => (
                            <div key={`${item.name}-${item.subject}`} className="rounded-md border border-border bg-card p-4 text-card-foreground">
                                {preview.length > 1 ? <p className="text-sm font-medium">{item.name}</p> : null}
                                {item.subject ? <p className="text-xs text-muted-foreground">{item.subject}</p> : null}
                                <div className="rich-text-content mt-2 text-sm" dangerouslySetInnerHTML={{ __html: item.body }} />
                            </div>
                        )) : (
                            <p className="text-sm text-muted-foreground">No emails in this category yet.</p>
                        )}
                    </div>
                </DialogContent>
            </Dialog>
            <AlertDialog open={isSaveOpen} onOpenChange={setIsSaveOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{selectedTemplate && templateName.trim().toLowerCase() === selectedTemplate.name.toLowerCase() ? 'Update saved email' : 'Save reusable email'}</AlertDialogTitle>
                        <AlertDialogDescription>
                            This saves a named card in {category.trim() || DEFAULT_CATEGORY}. If that name already exists in this category, that saved email is updated.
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
                            <Button type="button" className="h-11" disabled={isSaving} onClick={() => saveTemplate()}>{isSaving ? 'Saving…' : 'Save the text changes'}</Button>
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
                            “{selectedTemplate?.name ?? 'This email'}” will be removed from the library. The request built from these fields stays available.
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
