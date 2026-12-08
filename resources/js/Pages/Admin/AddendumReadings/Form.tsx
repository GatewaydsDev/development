import FormSection from '@/Components/ContactDirectory/FormSection';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FileUpIcon, Link2Icon, TagsIcon, TypeIcon, XIcon } from 'lucide-react';
import { FormEvent, useRef, useState } from 'react';
import type { Scanner } from './scanner';

type Reading = {
    uuid: string;
    title: string;
    source_url?: string | null;
    document_name?: string | null;
    keywords: string[];
};

type Props = {
    reading: Reading | null;
    scanner: Scanner;
    savedKeywords?: string[];
};

function cleanWord(value: string): string {
    return value.replace(/\s+/g, ' ').trim();
}

function uniqueWords(words: string[]): string[] {
    const seen = new Set<string>();

    return words.filter((word) => {
        const key = word.toLowerCase();
        if (seen.has(key)) {
            return false;
        }
        seen.add(key);
        return true;
    });
}

export default function Form({ reading, scanner, savedKeywords = [] }: Props) {
    const editing = reading !== null;
    const keywordsRef = useRef<HTMLTextAreaElement>(null);
    const [saved, setSaved] = useState(savedKeywords);
    const [draft, setDraft] = useState('');
    const descriptionWords = uniqueWords((scanner.keywordGroups ?? []).flatMap((group) => group.words));
    const form = useForm({
        title: reading?.title ?? '',
        keywords: (reading?.keywords ?? (scanner.crops ? descriptionWords : [])).join('\n'),
        source_url: reading?.source_url ?? '',
        document: null as File | null,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { forceFormData: true };
        if (editing) {
            form.post(route(scanner.routes.update, reading.uuid), options);
            return;
        }
        form.post(route(scanner.routes.store), options);
    };

    const remember = (words: string[]) => {
        setSaved(words);
        router.put(route(scanner.routes.savedKeywords), { words }, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const insertKeywords = (words: string[]) => {
        let next = form.data.keywords;
        words.forEach((word) => {
            const lines = next.split('\n').map((line) => line.trim().toLowerCase());
            if (lines.includes(word.toLowerCase())) {
                if (next !== '' && !next.endsWith('\n')) {
                    next = `${next}\n`;
                }
                return;
            }
            next = `${next}${next.length > 0 && !next.endsWith('\n') ? '\n' : ''}${word}\n`;
        });
        form.setData('keywords', next);
        window.setTimeout(() => {
            const field = keywordsRef.current;
            if (!field) {
                return;
            }
            field.focus();
            field.setSelectionRange(next.length, next.length);
        }, 0);
    };

    const insertKeyword = (word: string) => insertKeywords([word]);

    const selectedKeywords = uniqueWords(form.data.keywords.split('\n').map(cleanWord).filter((word) => word !== ''));

    const removeKeyword = (word: string) => {
        form.setData('keywords', selectedKeywords.filter((item) => item.toLowerCase() !== word.toLowerCase()).join('\n'));
    };

    const addSaved = () => {
        const word = cleanWord(draft);
        if (word === '' || saved.some((item) => item.toLowerCase() === word.toLowerCase())) {
            setDraft('');
            return;
        }
        setDraft('');
        remember([...saved, word]);
    };

    return (
        <AuthenticatedLayout
            stickyTitle={editing ? 'Edit scan' : 'New scan'}
            header={(
                <div>
                    <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:gap-2 sm:text-sm">
                        <span>Work</span>
                        <span>/</span>
                        <Link href={route(scanner.routes.index)} className="hover:text-foreground">{scanner.title}</Link>
                        <span>/</span>
                        <span className="text-foreground">{editing ? 'Edit' : 'Add new'}</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        {editing ? 'Edit scan' : 'New scan'}
                    </h2>
                </div>
            )}
        >
            <Head title={editing ? 'Edit scan' : 'New scan'} />
            <div className="py-3 sm:py-6">
                <div className="mx-auto max-w-5xl space-y-3 px-3 sm:space-y-4 sm:px-6 lg:px-8">
                    <form id="addendum-reading-form" noValidate onSubmit={submit} className="space-y-3 sm:space-y-4">
                        <FormSection title="Title" icon={TypeIcon} tone="emerald" description="Name this scan so it can be found later.">
                                <div>
                                    <InputLabel htmlFor="title" value="Title" />
                                    <TextInput id="title" className="mt-1 block w-full" value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                                    <InputError message={form.errors.title} className="mt-2" />
                                </div>
                        </FormSection>
                        <FormSection title="Keywords" icon={TagsIcon} tone="amber" description={scanner.crops ? 'Door and window descriptions are loaded below. The scan crops a drawing image for each one it finds. Plurals and the usual drawing names count too.' : 'One keyword or phrase per line. Plurals and a few legal equivalents are counted too.'}>
                                <div>
                                    {scanner.crops ? (
                                        <div className="mb-3 space-y-2">
                                            {(scanner.keywordGroups ?? []).map((group) => (
                                                <div key={group.label}>
                                                    <div className="flex items-center justify-between gap-2">
                                                        <p className="text-sm font-medium">{group.label}</p>
                                                        <Button type="button" variant="outline" size="sm" onClick={() => insertKeywords(group.words)}>
                                                            Add all
                                                        </Button>
                                                    </div>
                                                    <div className="mt-1.5 flex max-h-28 flex-wrap gap-1.5 overflow-y-auto sm:max-h-36">
                                                        {group.words.map((word) => (
                                                            <button key={word} type="button" className="rounded-md border bg-background px-2 py-0.5 text-xs hover:bg-amber-100 sm:text-sm dark:hover:bg-amber-950" onClick={() => insertKeyword(word)}>
                                                                {word}
                                                            </button>
                                                        ))}
                                                    </div>
                                                </div>
                                            ))}
                                            <p className="text-xs text-muted-foreground">Saved words. Click one to add it to the selected keywords.</p>
                                            <div className="flex flex-wrap gap-1.5">
                                                {saved.map((word) => (
                                                    <span key={word} className="inline-flex items-center overflow-hidden rounded-md border bg-background">
                                                        <button type="button" className="px-2.5 py-1 text-sm hover:bg-amber-100 dark:hover:bg-amber-950" onClick={() => insertKeyword(word)}>
                                                            {word}
                                                        </button>
                                                        <button type="button" className="border-l px-1.5 py-1 text-muted-foreground hover:bg-muted" aria-label={`Remove ${word}`} onClick={() => remember(saved.filter((item) => item !== word))}>
                                                            <XIcon className="size-3.5" />
                                                        </button>
                                                    </span>
                                                ))}
                                            </div>
                                            <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                                <TextInput
                                                    value={draft}
                                                    className="w-full sm:max-w-xs"
                                                    placeholder="Add a word for later"
                                                    onChange={(event) => setDraft(event.target.value)}
                                                    onKeyDown={(event) => {
                                                        if (event.key === 'Enter') {
                                                            event.preventDefault();
                                                            addSaved();
                                                        }
                                                    }}
                                                />
                                                <Button type="button" variant="outline" className="w-full sm:w-auto" onClick={addSaved}>Save word</Button>
                                            </div>
                                        </div>
                                    ) : null}
                                    {scanner.crops ? (
                                        <div>
                                            <p className="text-sm font-medium">Selected keywords</p>
                                            {selectedKeywords.length === 0 ? (
                                                <p className="mt-2 text-sm text-muted-foreground">Click a description above to add it here.</p>
                                            ) : (
                                                <div className="mt-1.5 flex max-h-28 flex-wrap gap-1.5 overflow-y-auto sm:max-h-40">
                                                    {selectedKeywords.map((word) => (
                                                        <span key={word} className="inline-flex items-center gap-1 rounded-md bg-emerald-600 px-2 py-0.5 text-xs font-medium text-white sm:text-sm">
                                                            {word}
                                                            <button type="button" className="rounded-sm p-0.5 hover:bg-emerald-700" aria-label={`Remove ${word}`} onClick={() => removeKeyword(word)}>
                                                                <XIcon className="size-3.5" />
                                                            </button>
                                                        </span>
                                                    ))}
                                                </div>
                                            )}
                                            <InputError message={form.errors.keywords} className="mt-2" />
                                        </div>
                                    ) : (
                                        <>
                                            <InputLabel htmlFor="keywords" value="Keywords" />
                                            <textarea
                                                id="keywords"
                                                ref={keywordsRef}
                                                className="mt-1 block min-h-32 w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                                                value={form.data.keywords}
                                                placeholder={'One keyword or phrase per line\nliquidated damages\nwarranty\nbond'}
                                                onChange={(event) => form.setData('keywords', event.target.value)}
                                            />
                                            <InputError message={form.errors.keywords} className="mt-2" />
                                        </>
                                    )}
                                </div>
                        </FormSection>
                        <FormSection title="Document" icon={FileUpIcon} tone="sky" description={scanner.documentHint}>
                                <div className="space-y-3">
                                <div>
                                    <InputLabel htmlFor="document" value={scanner.documentLabel} />
                                    <input
                                        id="document"
                                        type="file"
                                        accept={scanner.accept}
                                        className="mt-1 block w-full max-w-full text-sm text-muted-foreground file:mr-3 file:rounded-md file:border-0 file:bg-emerald-600 file:px-2.5 file:py-1.5 file:text-xs file:font-medium file:text-white hover:file:bg-emerald-700 sm:file:px-3 sm:file:py-2 sm:file:text-sm"
                                        onChange={(event) => form.setData('document', event.target.files?.[0] ?? null)}
                                    />
                                    {form.data.document ? <p className="mt-2 break-all text-sm">Selected: {form.data.document.name}</p> : null}
                                    {reading?.document_name ? <p className="mt-1 text-xs text-muted-foreground">Current file: {reading.document_name}. Leave this empty to read that file again.</p> : null}
                                    <InputError message={form.errors.document} className="mt-2" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="source_url" value="Or a public page address" />
                                    <TextInput id="source_url" type="url" className="mt-1 block w-full" value={form.data.source_url} placeholder="https://" onChange={(event) => form.setData('source_url', event.target.value)} />
                                    <InputError message={form.errors.source_url} className="mt-2" />
                                </div>
                                </div>
                        </FormSection>
                        <FormSection title="Read" icon={Link2Icon} tone="violet" description={scanner.readHint}>
                                <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                                    <Button type="submit" className="w-full sm:w-auto" disabled={form.processing}>
                                        <FileUpIcon className="size-4" />
                                        {form.processing ? 'Reading…' : 'Load file and read'}
                                    </Button>
                                    <Button type="button" variant="outline" className="w-full sm:w-auto" asChild>
                                        <Link href={route(scanner.routes.index)}>Cancel</Link>
                                    </Button>
                                </div>
                        </FormSection>
                    </form>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
