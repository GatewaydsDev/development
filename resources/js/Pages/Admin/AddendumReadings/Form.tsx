import FormSection from '@/Components/ContactDirectory/FormSection';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import SearchableSelect from '@/Components/SearchableSelect';
import { beginSaving, endSaving, reportSaving } from '@/Components/SavingNotice';
import TextInput from '@/Components/TextInput';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FileUpIcon, Link2Icon, TagsIcon, TypeIcon, XIcon } from 'lucide-react';
import { FormEvent, useEffect, useRef, useState } from 'react';
import type { Scanner } from './scanner';

type Reading = {
    uuid: string;
    title: string;
    source_url?: string | null;
    document_name?: string | null;
    keywords: string[];
    project_id?: number | null;
    lead_id?: number | null;
};

type Choice = { id: number; label: string };

type Props = {
    reading: Reading | null;
    scanner: Scanner;
    suggestedTitle?: string;
    savedKeywords?: string[];
    projects?: Choice[];
    leads?: Choice[];
    leadSpecs?: string[];
};

function cleanWord(value: string): string {
    return value.replace(/\s+/g, ' ').trim();
}

function keywordPanel(label: string): string {
    switch (label) {
        case 'Normal doors':
        case 'Divisions & Spec Sections':
            return 'border-[#6ee7b7] bg-[#d1fae5] dark:border-[#34d399] dark:bg-[#064e3b]';
        case 'Special doors':
        case 'Special Doors & Openings':
            return 'border-[#fda4af] bg-[#ffe4e6] dark:border-[#fb7185] dark:bg-[#881337]';
        case 'Door parts':
        case 'Schedules & Hardware':
            return 'border-[#7dd3fc] bg-[#e0f2fe] dark:border-[#38bdf8] dark:bg-[#0c4a6e]';
        case 'Windows':
        case 'Bid, Pricing & Revision Terms':
            return 'border-[#c4b5fd] bg-[#ede9fe] dark:border-[#a78bfa] dark:bg-[#4c1d95]';
        case 'Window parts':
        case 'Materials & Abbreviations':
            return 'border-[#fcd34d] bg-[#fef3c7] dark:border-[#fbbf24] dark:bg-[#78350f]';
        default:
            return 'border-[#6ee7b7] bg-[#d1fae5] dark:border-[#34d399] dark:bg-[#064e3b]';
    }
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

export default function Form({ reading, scanner, suggestedTitle = '', savedKeywords = [], projects = [], leads = [], leadSpecs = [] }: Props) {
    const editing = reading !== null;
    const [readingFile, setReadingFile] = useState(false);
    const [saved, setSaved] = useState(savedKeywords);
    const [draft, setDraft] = useState('');
    const descriptionWords = uniqueWords((scanner.keywordGroups ?? []).flatMap((group) => group.words));
    const presetKeywords = scanner.defaultKeywords ?? [];
    const startingKind = reading?.project_id ? 'project' : reading?.lead_id ? 'lead' : '';
    const form = useForm({
        title: reading?.title ?? suggestedTitle,
        keywords: (reading?.keywords ?? (presetKeywords.length > 0 ? presetKeywords : descriptionWords)).join('\n'),
        source_url: reading?.source_url ?? '',
        document: null as File | null,
        link_kind: startingKind,
        link_id: reading?.project_id ? String(reading.project_id) : reading?.lead_id ? String(reading.lead_id) : '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (readingFile) {
            return;
        }
        if (form.data.link_kind !== '' && form.data.link_id === '') {
            form.setError('link_id', form.data.link_kind === 'project' ? 'Choose a project from the list.' : 'Choose a lead from the list.');
            return;
        }
        form.clearErrors();
        setReadingFile(true);
        beginSaving('loading-file');
        reportSaving(0, 'Please wait loading the file');

        const body = new FormData();
        body.append('title', form.data.title);
        body.append('keywords', form.data.keywords);
        body.append('source_url', form.data.source_url);
        body.append('link_kind', form.data.link_kind);
        body.append('link_id', form.data.link_id);
        if (form.data.document) {
            body.append('document', form.data.document);
        }

        const xhr = new XMLHttpRequest();
        const token = decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
        let buffer = '';
        let cursor = 0;
        let finished = false;
        const fields = ['title', 'keywords', 'source_url', 'document', 'link_kind', 'link_id'] as const;
        const url = reading ? route(scanner.routes.update, reading.uuid) : route(scanner.routes.store);

        const assignErrors = (errors: Record<string, string[] | string> | undefined, fallback: string) => {
            let assigned = false;

            fields.forEach((field) => {
                const value = errors?.[field];
                const message = Array.isArray(value) ? value[0] : value;

                if (message) {
                    form.setError(field, message);
                    assigned = true;
                }
            });

            if (!assigned) {
                form.setError('document', fallback);
            }
        };

        const stopReading = () => {
            endSaving('loading-file');
            setReadingFile(false);
        };

        const applyEvent = (payload: { percent?: number; label?: string; done?: boolean; message?: string; redirect?: string | null; error?: boolean; errors?: Record<string, string[]> }) => {
            if (typeof payload.percent === 'number') {
                reportSaving(payload.percent, payload.label || 'Please wait loading the file');
            }

            if (!payload.done || finished) {
                return;
            }

            finished = true;

            if (payload.error || !payload.redirect) {
                assignErrors(payload.errors, payload.message || 'The file could not be read.');
                stopReading();
                return;
            }

            const stop = router.on('finish', () => {
                stop();
                stopReading();
            });
            router.visit(payload.redirect);
        };

        const readStream = () => {
            buffer += xhr.responseText.slice(cursor);
            cursor = xhr.responseText.length;
            const parts = buffer.split('\n\n');
            buffer = parts.pop() ?? '';
            parts.forEach((part) => {
                const line = part.split('\n').find((item) => item.startsWith('data: '));

                if (!line) {
                    return;
                }

                try {
                    applyEvent(JSON.parse(line.slice(6)) as { percent?: number; label?: string; done?: boolean; message?: string; redirect?: string | null; error?: boolean; errors?: Record<string, string[]> });
                } catch {
                    // A split chunk is completed by the next read.
                }
            });
        };

        xhr.open('POST', url);
        xhr.setRequestHeader('Accept', 'text/event-stream, application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('X-XSRF-TOKEN', token);
        xhr.upload.onprogress = (progress) => {
            if (!form.data.document || !progress.lengthComputable || progress.total <= 0) {
                return;
            }

            reportSaving(Math.min(8, Math.round((progress.loaded / progress.total) * 8)), 'Please wait loading the file');
        };
        xhr.onprogress = () => readStream();
        xhr.onload = () => {
            if (xhr.status === 422) {
                try {
                    const payload = JSON.parse(xhr.responseText) as { message?: string; errors?: Record<string, string[]> };
                    assignErrors(payload.errors, payload.message || 'The file could not be read.');
                } catch {
                    form.setError('document', 'The file could not be read.');
                }
                stopReading();
                return;
            }

            readStream();

            if (!finished) {
                form.setError('document', 'The file could not be read.');
                stopReading();
            }
        };
        xhr.onerror = () => {
            form.setError('document', 'The file could not be read.');
            stopReading();
        };
        xhr.send(body);
    };

    const remember = (words: string[]) => {
        setSaved(words);
        router.put(route(scanner.routes.savedKeywords), { words }, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const keywordsRef = useRef(form.data.keywords);
    keywordsRef.current = form.data.keywords;
    const appliedSpecs = useRef('');

    useEffect(() => {
        if (form.data.link_kind !== 'lead' || leadSpecs.length === 0) {
            return;
        }

        const key = leadSpecs.join('\n');

        if (appliedSpecs.current === key) {
            return;
        }

        appliedSpecs.current = key;
        let next = keywordsRef.current;
        leadSpecs.forEach((word) => {
            const lines = next.split('\n').map((line) => line.trim().toLowerCase());

            if (lines.includes(word.toLowerCase())) {
                return;
            }

            next = `${next}${next.length > 0 && !next.endsWith('\n') ? '\n' : ''}${word}\n`;
        });

        if (next !== keywordsRef.current) {
            form.setData('keywords', next);
        }
    }, [leadSpecs, form.data.link_kind]);

    const loadLeadSpecs = (id: string) => {
        const href = editing ? route(scanner.routes.edit, reading.uuid) : route(scanner.routes.create);
        router.get(href, id === '' ? {} : { lead: id }, {
            only: ['leadSpecs'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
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
    };

    const insertKeyword = (word: string) => insertKeywords([word]);

    const selectedKeywords = uniqueWords(form.data.keywords.split('\n').map(cleanWord).filter((word) => word !== ''));

    const removeKeyword = (word: string) => {
        form.setData('keywords', selectedKeywords.filter((item) => item.toLowerCase() !== word.toLowerCase()).join('\n'));
    };

    const clearKeywords = () => form.setData('keywords', '');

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
                <div className="mx-auto max-w-screen-2xl space-y-3 px-3 sm:space-y-4 sm:px-6 lg:px-8">
                    <form id="addendum-reading-form" noValidate onSubmit={submit} className="space-y-3 sm:space-y-4">
                        <FormSection title="Title" icon={TypeIcon} tone="emerald" description="Name this scan so it can be found later.">
                                <div>
                                    <InputLabel htmlFor="title" value="Title" />
                                    <TextInput id="title" isFocused className="mt-1 block w-full" value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                                    {!editing && suggestedTitle !== '' ? (
                                        <p className="mt-1 text-xs text-muted-foreground">A name is filled in with the next number. Change it if you want.</p>
                                    ) : null}
                                    <InputError message={form.errors.title} className="mt-2" />
                                </div>
                                <div className="mt-4 space-y-2">
                                    <div>
                                        <InputLabel value="Link" />
                                        <p className="mt-1 max-w-xl text-xs text-muted-foreground">Choose a project or a lead, or None to leave this scan unlinked.</p>
                                    </div>
                                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                        <div className="flex shrink-0 gap-2">
                                            {([['', 'None'], ['project', 'Project'], ['lead', 'Lead']] as const).map(([value, label]) => (
                                                <Button
                                                    key={label}
                                                    type="button"
                                                    variant={form.data.link_kind === value ? 'default' : 'outline'}
                                                    className="h-11 px-4"
                                                    onClick={() => {
                                                        const nextId = value === form.data.link_kind ? form.data.link_id : '';
                                                        form.setData({
                                                            ...form.data,
                                                            link_kind: value,
                                                            link_id: nextId,
                                                        });
                                                        if (value !== 'lead') {
                                                            appliedSpecs.current = '';
                                                            loadLeadSpecs('');
                                                        } else if (nextId !== '') {
                                                            loadLeadSpecs(nextId);
                                                        }
                                                    }}
                                                >
                                                    {label}
                                                </Button>
                                            ))}
                                        </div>
                                        {form.data.link_kind !== '' ? (
                                            <div className="min-w-0 w-full sm:flex-1">
                                                <SearchableSelect
                                                    id="scan-link"
                                                    value={form.data.link_id}
                                                    onChange={(value) => {
                                                        form.setData('link_id', value);
                                                        if (form.data.link_kind === 'lead') {
                                                            appliedSpecs.current = '';
                                                            loadLeadSpecs(value);
                                                        }
                                                    }}
                                                    options={(form.data.link_kind === 'project' ? projects : leads).map((item) => ({ value: String(item.id), label: item.label }))}
                                                    placeholder={form.data.link_kind === 'project' ? 'Search projects' : 'Search leads'}
                                                    className="h-11"
                                                />
                                            </div>
                                        ) : null}
                                    </div>
                                </div>
                                <InputError message={form.errors.link_id} className="mt-2" />
                                {form.data.link_kind === 'lead' && leadSpecs.length > 0 ? (
                                    <div className="mt-2 flex flex-wrap items-center gap-1">
                                        <span className="mr-1 text-xs text-muted-foreground">From this lead</span>
                                        {leadSpecs.map((word) => (
                                            <Badge key={word} variant="secondary">{word}</Badge>
                                        ))}
                                    </div>
                                ) : null}
                        </FormSection>
                        <FormSection title="Keywords" icon={TagsIcon} tone="amber" description={scanner.crops ? 'Normal doors, special doors, door parts, windows, and window parts are loaded below. The scan crops a drawing image for each one it finds.' : 'Divisions, schedules, materials, special openings, and bid terms are loaded below. Short abbreviations such as HM, SST, FR, STC, and OH match only as whole words.'}>
                                <div className="space-y-3">
                                    <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                        {(scanner.keywordGroups ?? []).map((group) => (
                                            <div key={group.label} className={`min-w-0 rounded-md border p-2 ${keywordPanel(group.label)}`}>
                                                <div className="flex items-center justify-between gap-1">
                                                    <p className="text-xs font-medium leading-tight">{group.label}</p>
                                                    <Button type="button" variant="outline" size="sm" className="h-6 bg-white/80 px-1.5 text-[11px] dark:bg-black/30" onClick={() => insertKeywords(group.words)}>
                                                        Add all
                                                    </Button>
                                                </div>
                                                <div className="mt-1 flex max-h-36 flex-wrap content-start gap-1 overflow-y-auto">
                                                    {group.words.map((word) => (
                                                        <button key={word} type="button" className="rounded border border-black/10 bg-white/45 px-1.5 py-0 text-[11px] leading-5 hover:bg-white dark:border-white/15 dark:bg-black/20 dark:hover:bg-black/40" onClick={() => insertKeyword(word)}>
                                                            {word}
                                                        </button>
                                                    ))}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">Saved words. Click one to add it to the selected keywords.</p>
                                        <div className="mt-1 flex flex-wrap gap-1">
                                            {saved.map((word) => (
                                                <span key={word} className="inline-flex items-center overflow-hidden rounded border bg-background">
                                                    <button type="button" className="px-1.5 py-0 text-[11px] leading-5 hover:bg-amber-100 dark:hover:bg-amber-950" onClick={() => insertKeyword(word)}>
                                                        {word}
                                                    </button>
                                                    <button type="button" className="border-l px-1 py-0 text-muted-foreground hover:bg-muted" aria-label={`Remove ${word}`} onClick={() => remember(saved.filter((item) => item !== word))}>
                                                        <XIcon className="size-3" />
                                                    </button>
                                                </span>
                                            ))}
                                        </div>
                                        <div className="mt-1.5 flex flex-col gap-2 sm:flex-row sm:items-center">
                                            <TextInput
                                                value={draft}
                                                className="h-8 w-full text-sm sm:max-w-xs"
                                                placeholder="Add a word for later"
                                                onChange={(event) => setDraft(event.target.value)}
                                                onKeyDown={(event) => {
                                                    if (event.key === 'Enter') {
                                                        event.preventDefault();
                                                        addSaved();
                                                    }
                                                }}
                                            />
                                            <Button type="button" variant="outline" size="sm" className="w-full sm:w-auto" onClick={addSaved}>Save word</Button>
                                        </div>
                                    </div>
                                    <div>
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="text-xs font-medium">Selected keywords</p>
                                            {selectedKeywords.length > 0 ? (
                                                <Button type="button" variant="outline" size="sm" className="h-6 px-1.5 text-[11px]" onClick={clearKeywords}>
                                                    Clear all
                                                </Button>
                                            ) : null}
                                        </div>
                                        {selectedKeywords.length === 0 ? (
                                            <p className="mt-1 text-xs text-muted-foreground">Click a word above to add it here.</p>
                                        ) : (
                                            <div className="mt-1 flex max-h-20 flex-wrap content-start gap-1 overflow-y-auto">
                                                {selectedKeywords.map((word) => (
                                                    <span key={word} className="inline-flex items-center gap-0.5 rounded bg-emerald-600 px-1.5 py-0 text-[11px] font-medium leading-5 text-white">
                                                        {word}
                                                        <button type="button" className="rounded-sm hover:bg-emerald-700" aria-label={`Remove ${word}`} onClick={() => removeKeyword(word)}>
                                                            <XIcon className="size-3" />
                                                        </button>
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                        <InputError message={form.errors.keywords} className="mt-2" />
                                    </div>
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
                                    <Button type="submit" className="w-full sm:w-auto" disabled={readingFile}>
                                        <FileUpIcon className="size-4" />
                                        Load file and read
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
