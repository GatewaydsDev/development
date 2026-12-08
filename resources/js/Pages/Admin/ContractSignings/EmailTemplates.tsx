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
import { PageProps } from '@/types';
import { router } from '@inertiajs/react';
import { CheckIcon, EyeIcon, FileUpIcon, PlusIcon, SaveIcon, Trash2Icon } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';

export type ContractEmailTemplate = {
    id: number;
    uuid: string;
    name: string;
    subject: string;
    category: string;
    body: string;
};

type Category = { id: string; name: string };

const DEFAULT_CATEGORY = 'Contract signing';

const fields = [
    { key: 'recipient_name', label: 'Recipient name', group: 'Contract' },
    { key: 'contract_title', label: 'Contract title', group: 'Contract' },
    { key: 'contract_link', label: 'Sign link', group: 'Contract' },
    { key: 'job_name', label: 'Job name', group: 'Job' },
    { key: 'job_code', label: 'Job code', group: 'Job' },
    { key: 'job_customer', label: 'Customer', group: 'Job' },
    { key: 'company_name', label: 'Company', group: 'Company' },
];

type Props = {
    templates: ContractEmailTemplate[];
    categories: Category[];
    subject: string;
    body: string;
    templateId: string;
    values: Record<string, string>;
    onChange: (next: { subject: string; body: string; templateId: string }) => void;
};

export default function EmailTemplates({ templates, categories, subject, body, templateId, values, onChange }: Props) {
    const [category, setCategory] = useState(DEFAULT_CATEGORY);
    const [picked, setPicked] = useState<'category' | 'email' | ''>(templateId ? 'email' : '');
    const [isSaveOpen, setIsSaveOpen] = useState(false);
    const [isImportOpen, setIsImportOpen] = useState(false);
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const [preview, setPreview] = useState<ContractEmailTemplate | null>(null);
    const [templateName, setTemplateName] = useState('');
    const [saveCategory, setSaveCategory] = useState(DEFAULT_CATEGORY);
    const [importName, setImportName] = useState('');
    const [importFile, setImportFile] = useState<File | null>(null);
    const [saveImported, setSaveImported] = useState(true);
    const [isSaving, setIsSaving] = useState(false);
    const [isImporting, setIsImporting] = useState(false);
    const importInputRef = useRef<HTMLInputElement>(null);
    const visible = templates.filter((template) => (template.category || DEFAULT_CATEGORY) === category);
    const selected = templates.find((template) => String(template.id) === templateId);

    const apply = (template: ContractEmailTemplate) => {
        setPicked('email');
        onChange({
            subject: template.subject || subject,
            body: template.body,
            templateId: String(template.id),
        });
        toast.success(`Using “${template.name}”.`);
    };

    const saveTemplate = () => {
        const name = templateName.trim();

        if (name === '') {
            toast.error('Enter a name for this email.');
            return;
        }

        if (body.trim() === '') {
            toast.error('Write the email before saving it.');
            return;
        }

        setIsSaving(true);
        const payload = {
            name,
            subject,
            body,
            category: saveCategory.trim() || DEFAULT_CATEGORY,
        };
        const named = selected && selected.name.toLowerCase() === name.toLowerCase()
            ? selected
            : templates.find((template) => template.name.toLowerCase() === name.toLowerCase() && (template.category || DEFAULT_CATEGORY) === (saveCategory.trim() || DEFAULT_CATEGORY));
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
                        const created = ((page.props.emailTemplates ?? []) as ContractEmailTemplate[])
                            .find((template) => template.name.toLowerCase() === name.toLowerCase());

                        if (created) {
                            setCategory(created.category || DEFAULT_CATEGORY);
                            onChange({ subject, body, templateId: String(created.id) });
                        }
                    },
                });
            },
        };

        if (named) {
            router.patch(route('admin.contract-signings.email-templates.update', named.uuid), payload, visit);
            return;
        }

        router.post(route('admin.contract-signings.email-templates.store'), payload, visit);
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
        router.post(route('admin.contract-signings.email-templates.import'), { file: importFile }, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                setIsImporting(false);
                toast.error(Object.values(errors)[0] || 'The file could not be imported.');
            },
            onSuccess: (page) => {
                const imported = (page.props as PageProps).flash?.importedContractEmail;

                if (!imported) {
                    setIsImporting(false);
                    setIsImportOpen(false);
                    resetImport();
                    return;
                }

                onChange({ subject, body: imported, templateId: '' });
                setPicked('');

                if (!saveImported) {
                    setIsImporting(false);
                    setIsImportOpen(false);
                    resetImport();
                    return;
                }

                router.post(route('admin.contract-signings.email-templates.store'), {
                    name: importName.trim() || 'Imported email',
                    subject,
                    body: imported,
                    category: category || DEFAULT_CATEGORY,
                }, {
                    preserveScroll: true,
                    onFinish: () => setIsImporting(false),
                    onSuccess: () => {
                        setIsImportOpen(false);
                        resetImport();
                        router.reload({ only: ['emailTemplates'] });
                    },
                });
            },
        });
    };

    return (
        <div className="space-y-3">
            <p className="text-sm text-muted-foreground">These are the same email templates used across the company. Pick a category, then an email. Saving here adds it back to that library.</p>
            <div className="flex gap-2 overflow-x-auto overscroll-x-contain px-0.5 py-2">
                {categories.map((option) => {
                    const active = option.id === category;

                    return (
                        <button
                            key={option.id}
                            type="button"
                            aria-pressed={active}
                            className="w-[7.5rem] shrink-0"
                            onClick={() => {
                                setCategory(option.id);
                                setPicked('category');
                            }}
                        >
                            <span className={cn(
                                'relative flex h-12 w-full items-center justify-center rounded-md border bg-card px-2 text-center text-xs font-medium leading-4',
                                active ? 'border-2 border-emerald-600' : 'border-emerald-600',
                            )}>
                                {active && picked === 'category' ? <CheckIcon className="absolute top-1 right-1 size-3.5 text-emerald-600" /> : null}
                                <span className="line-clamp-2">{option.name}</span>
                            </span>
                        </button>
                    );
                })}
                <button type="button" className="w-[7.5rem] shrink-0 text-center" onClick={() => { setTemplateName(''); setSaveCategory(category); setIsSaveOpen(true); }}>
                    <span className="flex h-12 w-full items-center justify-center rounded-md border border-emerald-600 bg-card">
                        <PlusIcon className="size-4 text-emerald-600" />
                    </span>
                    <span className="mt-1 block text-[11px] font-medium">Create new</span>
                </button>
                {visible.map((template) => {
                    const active = String(template.id) === templateId && picked === 'email';

                    return (
                        <div key={template.id} className="w-[7.5rem] shrink-0 text-center">
                            <button type="button" aria-pressed={active} className="w-full" onClick={() => apply(template)}>
                                <span className={cn(
                                    'relative flex h-12 w-full items-center justify-center rounded-md bg-card px-2 text-center text-xs font-medium leading-4',
                                    active ? 'border-2 border-emerald-600' : 'border border-border',
                                )}>
                                    {active ? <CheckIcon className="absolute top-1 right-1 size-3.5 text-emerald-600" /> : null}
                                    <span className="line-clamp-2">{template.name}</span>
                                </span>
                            </button>
                            <button type="button" className="mt-1 inline-flex items-center gap-1 text-[11px] font-medium text-emerald-700 hover:underline dark:text-emerald-300" onClick={() => setPreview(template)}>
                                <EyeIcon className="size-3" />
                                Preview
                            </button>
                        </div>
                    );
                })}
            </div>
            <div className="flex flex-wrap gap-2">
                <Button type="button" variant="outline" onClick={() => setIsImportOpen(true)}>
                    <FileUpIcon className="size-4" />
                    Import text
                </Button>
                <Button type="button" variant="outline" disabled={body.trim() === ''} onClick={() => { setTemplateName(selected?.name ?? ''); setSaveCategory(selected?.category || category); setIsSaveOpen(true); }}>
                    <SaveIcon className="size-4" />
                    Save as template
                </Button>
                <Button type="button" variant="outline" disabled={!selected} onClick={() => setIsDeleteOpen(true)}>
                    <Trash2Icon className="size-4" />
                    Delete
                </Button>
            </div>
            <div>
                <InputLabel htmlFor="contract-email-subject" value="Subject" />
                <TextInput id="contract-email-subject" className="mt-1 block h-12 w-full text-base" value={subject} onChange={(event) => onChange({ subject: event.target.value, body, templateId })} />
            </div>
            <div>
                <InputLabel htmlFor="contract-email-body" value="Email" />
                <div className="mt-1">
                    <RichTextEditor
                        id="contract-email-body"
                        roomy
                        value={body}
                        onChange={(html) => onChange({ subject, body: html, templateId })}
                        placeholder="Write the email, or click a saved template…"
                        showPlaceholders
                        placeholderCatalog="provided"
                        placeholderIntro="Insert a value from this contract"
                        placeholderFields={fields}
                        placeholderValues={values}
                        allowCreatePlaceholder={false}
                        placeholderGroupOrder={['Contract', 'Job', 'Company']}
                    />
                </div>
            </div>
            <AlertDialog open={isSaveOpen} onOpenChange={setIsSaveOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Save email template</AlertDialogTitle>
                        <AlertDialogDescription>This template stays in Email templates and can be used again on the next contract.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <div className="grid gap-3">
                        <TextInput value={templateName} placeholder="Award letter" onChange={(event) => setTemplateName(event.target.value)} />
                        <TextInput value={saveCategory} placeholder={DEFAULT_CATEGORY} onChange={(event) => setSaveCategory(event.target.value)} />
                    </div>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                        <Button type="button" disabled={isSaving} onClick={saveTemplate}>{isSaving ? 'Saving…' : 'Save template'}</Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
            <AlertDialog open={isImportOpen} onOpenChange={(open) => { setIsImportOpen(open); if (!open) resetImport(); }}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Import email text</AlertDialogTitle>
                        <AlertDialogDescription>Import a Word file, a PDF, or a text file into this email.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <div className="grid gap-3">
                        <input
                            ref={importInputRef}
                            type="file"
                            accept=".doc,.docx,.pdf,.txt,.text,.html,.htm,.rtf,.odt,.md"
                            className="block w-full text-sm file:mr-3 file:rounded-md file:border-0 file:bg-emerald-600 file:px-3 file:py-2 file:text-sm file:text-white"
                            onChange={(event) => {
                                const file = event.target.files?.[0] ?? null;
                                setImportFile(file);
                                if (file && importName.trim() === '') {
                                    setImportName(file.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim());
                                }
                            }}
                        />
                        <TextInput value={importName} placeholder="Award letter" onChange={(event) => setImportName(event.target.value)} />
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={saveImported} onChange={(event) => setSaveImported(event.target.checked)} />
                            Save as a reusable template
                        </label>
                    </div>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                        <Button type="button" disabled={isImporting || !importFile} onClick={importText}>{isImporting ? 'Importing…' : 'Import'}</Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
            <AlertDialog open={preview !== null} onOpenChange={(open) => { if (!open) setPreview(null); }}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{preview?.name}</AlertDialogTitle>
                        <AlertDialogDescription>{preview?.subject}</AlertDialogDescription>
                    </AlertDialogHeader>
                    <div className="max-h-80 overflow-auto text-sm leading-6" dangerouslySetInnerHTML={{ __html: preview?.body ?? '' }} />
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Close</AlertDialogCancel>
                        <AlertDialogAction type="button" onClick={() => { if (preview) apply(preview); setPreview(null); }}>Use this email</AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
            <AlertDialog open={isDeleteOpen} onOpenChange={setIsDeleteOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete this template?</AlertDialogTitle>
                        <AlertDialogDescription>{selected?.name} is removed from Email templates.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                        <AlertDialogAction type="button" onClick={() => {
                            if (!selected) return;
                            router.delete(route('admin.contract-signings.email-templates.destroy', selected.uuid), {
                                preserveScroll: true,
                                onSuccess: () => {
                                    setIsDeleteOpen(false);
                                    onChange({ subject, body, templateId: '' });
                                    router.reload({ only: ['emailTemplates'] });
                                },
                            });
                        }}>
                            Delete
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
