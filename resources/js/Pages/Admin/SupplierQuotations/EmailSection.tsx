import InputError from '@/Components/InputError';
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
import { cn } from '@/lib/utils';
import { isEmptyHtml } from '@/Pages/Admin/Bids/bidText';
import { PageProps } from '@/types';
import { router } from '@inertiajs/react';
import { FileUpIcon, MailIcon, PlusIcon, SaveIcon } from 'lucide-react';
import { FormEvent, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

export type SupplierEmailTemplate = {
    id: number;
    uuid: string;
    name: string;
    body: string;
};

export type SalesRecipient = {
    name: string;
    email: string;
};

type EmailSectionProps = {
    quotationUuid?: string | null;
    projectId?: string;
    hasFile?: boolean;
    templates: SupplierEmailTemplate[];
    salesTeam: SalesRecipient[];
    values: Record<string, string>;
    error?: string;
};

const KIND = 'supplier_quotation_email';
const DEFAULT_SUBJECT = 'Supplier quotation {{quote_number}} — {{project_name}}';
const DEFAULT_BODY = '<p>A supplier quotation is ready for the sales team.</p><p><strong>{{supplier}}</strong> quoted <strong>{{quote_number}}</strong> for <strong>{{project_name}}</strong>.</p><p>Takeoff: {{takeoff}}<br>Quote date: {{quote_date}}<br>Expires: {{expires_at}}</p>';

const fields = [
    { key: 'project_name', label: 'Project name', group: 'Project' },
    { key: 'project_number', label: 'Project number', group: 'Project' },
    { key: 'takeoff', label: 'Takeoff', group: 'Takeoff' },
    { key: 'supplier', label: 'Supplier', group: 'Quotation' },
    { key: 'quote_number', label: 'Quote number', group: 'Quotation' },
    { key: 'quote_date', label: 'Quote date', group: 'Quotation' },
    { key: 'expires_at', label: 'Expires', group: 'Quotation' },
];

export default function EmailSection({
    quotationUuid = null,
    projectId = '',
    hasFile = false,
    templates,
    salesTeam,
    values,
    error,
}: EmailSectionProps) {
    const [subject, setSubject] = useState(DEFAULT_SUBJECT);
    const [body, setBody] = useState(DEFAULT_BODY);
    const [selectedId, setSelectedId] = useState('');
    const [isSaveOpen, setIsSaveOpen] = useState(false);
    const [isImportOpen, setIsImportOpen] = useState(false);
    const [templateName, setTemplateName] = useState('');
    const [importName, setImportName] = useState('');
    const [importFile, setImportFile] = useState<File | null>(null);
    const [saveImported, setSaveImported] = useState(true);
    const [isSaving, setIsSaving] = useState(false);
    const [isImporting, setIsImporting] = useState(false);
    const [isSending, setIsSending] = useState(false);
    const [attachFile, setAttachFile] = useState(hasFile);
    const [pendingReplace, setPendingReplace] = useState<SupplierEmailTemplate | 'import' | null>(null);
    const importInputRef = useRef<HTMLInputElement>(null);
    const selectedTemplate = templates.find((template) => String(template.id) === selectedId);

    useEffect(() => {
        if (window.location.hash === '#sales-email') {
            document.getElementById('sales-email')?.scrollIntoView({ block: 'start' });
        }
    }, []);

    const insertTemplate = (template: SupplierEmailTemplate) => {
        setBody(template.body);
        setSelectedId(String(template.id));
        setPendingReplace(null);
        toast.success(`Inserted “${template.name}”. You can adapt it below.`);
    };

    const applyTemplate = (template: SupplierEmailTemplate) => {
        if (!isEmptyHtml(body)) {
            setPendingReplace(template);
            return;
        }

        insertTemplate(template);
    };

    const saveTemplate = () => {
        const name = templateName.trim();

        if (name === '') {
            toast.error('Enter a name for this email.');
            return;
        }

        setIsSaving(true);
        const payload = {
            name,
            body: isEmptyHtml(body) ? DEFAULT_BODY : body,
            kind: KIND,
        };
        const selectedMatchesName = selectedTemplate && selectedTemplate.name.toLowerCase() === name.toLowerCase();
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
                router.reload({
                    only: ['emailTemplates'],
                    onSuccess: (page) => {
                        const created = ((page.props.emailTemplates ?? []) as SupplierEmailTemplate[])
                            .find((template) => template.name.toLowerCase() === name.toLowerCase());

                        if (created) {
                            setSelectedId(String(created.id));
                        }
                    },
                });
            },
        };

        if (selectedMatchesName && selectedTemplate) {
            router.patch(route('admin.bid-text-templates.update', selectedTemplate.uuid), payload, visit);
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

    const importText = (replaceConfirmed = false) => {
        if (!importFile) {
            toast.error('Choose a text file to import.');
            return;
        }

        if (!isEmptyHtml(body) && !replaceConfirmed) {
            setPendingReplace('import');
            return;
        }

        setPendingReplace(null);
        setIsImporting(true);
        router.post(route('admin.bid-text-templates.import'), {
            file: importFile,
            name: importName.trim(),
            save: saveImported ? 1 : 0,
            kind: KIND,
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
                    setBody(flash.importedSupplierQuotationEmail);
                }
                if (flash?.importedSupplierQuotationEmailTemplateId) {
                    setSelectedId(String(flash.importedSupplierQuotationEmailTemplateId));
                    router.reload({ only: ['emailTemplates'] });
                }
                setIsImportOpen(false);
                resetImport();
            },
        });
    };

    const sendEmail = (event: FormEvent) => {
        event.preventDefault();

        if (!quotationUuid && projectId === '') {
            return;
        }

        setIsSending(true);
        const visit = quotationUuid
            ? {
                url: route('admin.supplier-quotations.email', quotationUuid),
                data: { subject, body, attach_file: attachFile ? 1 : 0 },
            }
            : {
                url: route('admin.supplier-quotations.request'),
                data: { project_id: projectId, subject, body },
            };
        router.post(visit.url, visit.data, {
            preserveScroll: true,
            onError: (errors) => {
                setIsSending(false);
                toast.error(errors.body || 'The quotation could not be sent.');
            },
            onSuccess: () => setIsSending(false),
        });
    };

    return (
        <section id="sales-email" className="scroll-mt-24 border-t px-6 py-6">
            <div className="flex flex-col gap-2">
                <h3 className="text-base font-semibold text-foreground">Email the sales team</h3>
                <p className="text-sm text-muted-foreground">
                    Save reusable emails the same way bid text is saved. Choose a project by name and send the request even when that project has no takeoff.
                </p>
            </div>
            <div className="-mx-1 mt-4 flex min-w-0 items-start gap-4 overflow-x-auto overscroll-x-contain px-1 pt-2 pb-3">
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
                    const selected = String(template.id) === selectedId;

                    return (
                        <button
                            key={template.id}
                            type="button"
                            aria-pressed={selected}
                            className="w-[7.25rem] shrink-0 text-center"
                            onClick={() => applyTemplate(template)}
                        >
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
            <form className="mt-2 grid gap-4" onSubmit={sendEmail}>
                <div>
                    <InputLabel htmlFor="supplier-quotation-email-subject" value="Subject" className="text-emerald-700 dark:text-emerald-300" />
                    <TextInput id="supplier-quotation-email-subject" className="mt-1 h-11" value={subject} onChange={(event) => setSubject(event.target.value)} />
                </div>
                <div>
                    <InputLabel htmlFor="supplier-quotation-email-body" value="Email" className="text-emerald-700 dark:text-emerald-300" />
                    <div className="mt-1">
                        <RichTextEditor
                            id="supplier-quotation-email-body"
                            roomy
                            value={body}
                            onChange={setBody}
                            placeholder="Write the email, or click a saved card to start…"
                            showPlaceholders
                            placeholderCatalog="provided"
                            placeholderIntro="Insert a value from this quotation"
                            placeholderFields={fields}
                            placeholderValues={values}
                            allowCreatePlaceholder={false}
                            placeholderGroupOrder={['Project', 'Takeoff', 'Quotation']}
                        />
                    </div>
                    <InputError message={error} />
                </div>
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="text-sm text-muted-foreground">
                        {salesTeam.length > 0 ? (
                            <p>Sends to {salesTeam.map((person) => `${person.name} · ${person.email}`).join(', ')}.</p>
                        ) : (
                            <p>No sales team email is on file yet.</p>
                        )}
                        {projectId === '' && !quotationUuid ? <p>Select a project to send the request.</p> : null}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" variant="outline" onClick={() => setIsImportOpen(true)}>
                            <FileUpIcon />
                            Import text
                        </Button>
                        <Button type="button" variant="outline" disabled={isEmptyHtml(body)} onClick={() => {
                            setTemplateName(selectedTemplate?.name ?? '');
                            setIsSaveOpen(true);
                        }}>
                            <SaveIcon />
                            Save as reusable text
                        </Button>
                        <Button type="submit" disabled={(projectId === '' && !quotationUuid) || salesTeam.length === 0 || isSending || isEmptyHtml(body)}>
                            <MailIcon />
                            {isSending ? 'Sending…' : 'Send quotation request'}
                        </Button>
                    </div>
                </div>
                {hasFile ? (
                    <label className="flex items-center gap-2 text-sm text-foreground">
                        <input
                            type="checkbox"
                            checked={attachFile}
                            onChange={(event) => setAttachFile(event.target.checked)}
                            className="rounded border-border text-emerald-700 focus:ring-emerald-600"
                        />
                        Attach the quotation file
                    </label>
                ) : null}
            </form>
            <AlertDialog open={isSaveOpen} onOpenChange={setIsSaveOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Save reusable email</AlertDialogTitle>
                        <AlertDialogDescription>
                            This saves a named card you can click into other supplier quotations. If the name already exists, that saved email is updated.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <div className="flex flex-col gap-3">
                        <div className="flex flex-col gap-2">
                            <InputLabel htmlFor="supplier-quotation-email-name" value="Name" />
                            <TextInput
                                id="supplier-quotation-email-name"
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
                            <input type="checkbox" checked={saveImported} onChange={(event) => setSaveImported(event.target.checked)} className="rounded border-border text-emerald-700 focus:ring-emerald-600" />
                            Save as reusable text
                        </label>
                        <AlertDialogFooter>
                            <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                            <Button type="button" disabled={isImporting || !importFile} onClick={() => importText()}>
                                {saveImported ? 'Import and save text' : 'Import into this email'}
                            </Button>
                        </AlertDialogFooter>
                    </div>
                </AlertDialogContent>
            </AlertDialog>
            <AlertDialog open={pendingReplace !== null} onOpenChange={(open) => {
                if (!open) {
                    setPendingReplace(null);
                }
            }}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{pendingReplace === 'import' ? 'Import this file?' : 'Insert this saved email?'}</AlertDialogTitle>
                        <AlertDialogDescription>
                            This replaces the email already written here. You can edit it afterward.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Keep current text</AlertDialogCancel>
                        <AlertDialogAction type="button" onClick={() => {
                            if (pendingReplace === 'import') {
                                importText(true);
                                return;
                            }
                            if (pendingReplace) {
                                insertTemplate(pendingReplace);
                            }
                        }}>
                            {pendingReplace === 'import' ? 'Import file' : 'Insert saved text'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </section>
    );
}
