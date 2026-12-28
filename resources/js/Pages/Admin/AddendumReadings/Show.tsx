import FormSection from '@/Components/ContactDirectory/FormSection';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/Components/ui/dialog';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowUpIcon, CheckIcon, DownloadIcon, ExternalLinkIcon, FileSearchIcon, FileTextIcon, Link2Icon, ListChecksIcon, PencilIcon, SearchIcon, XIcon, ZoomInIcon, ZoomOutIcon } from 'lucide-react';
import { FormEvent, useEffect, useRef, useState } from 'react';
import type { Scanner } from './scanner';

type Finding = {
    keyword: string;
    matched: string;
    match_type: string;
    location: string;
    page?: number | null;
    addendum_number?: string | null;
    change_type?: string | null;
    review?: string | null;
    quote: string;
    summary: string;
    image?: string | null;
    download?: string | null;
};

type Section = {
    keyword: string;
    matched: string;
    text: string;
};

type Mark = {
    x: number;
    y: number;
    w: number;
    h: number;
};

type Preview = {
    page: number | null;
    location: string;
    image: string | null;
    marks?: Mark[];
    sections: Section[];
};

type Reading = {
    uuid: string;
    title: string;
    source_kind: string;
    source_url?: string | null;
    document_name?: string | null;
    keywords: string[];
    findings: Finding[];
    counts: Record<string, number>;
    missing: string[];
    page_count: number;
    saved_search?: { query?: string; closed_keywords?: string[]; picked?: string[] } | null;
    author?: string | null;
    previews: Preview[];
};

function escapeTerm(term: string) {
    return term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function sourceCitation(finding: Finding): string {
    const parts = [
        finding.page ? `Page ${finding.page}` : null,
        finding.addendum_number ? `Addendum ${finding.addendum_number}` : null,
    ].filter((part): part is string => part !== null);

    return parts.join(' · ');
}

function changeLabel(type?: string | null): string | null {
    switch (type) {
        case 'deleted_opening':
            return 'Deleted or replaced opening';
        case 'quantity':
            return 'Quantity change';
        case 'rating':
            return 'Rating change';
        case 'deadline':
            return 'Bid or submission deadline';
        case 'conflict':
            return 'Conflicting revisions';
        default:
            return null;
    }
}

function readable(text: string): string {
    const normalized = text
        .replace(/\r\n/g, '\n')
        .replace(/[ \t]+\n/g, '\n')
        .replace(/\n{3,}/g, '\n\n')
        .trim();

    return normalized.split('\n').map((line) => (
        line.length < 120
            ? line
            : line.replace(/([.!?])\s+(?=[A-Z0-9])/g, '$1\n')
    )).join('\n');
}

function MarkedText({ text, terms, hitTerm = '' }: { text: string; terms: string[]; hitTerm?: string }) {
    const formatted = readable(text);
    const unique = [...new Set(terms.map((term) => term.trim()).filter((term) => term !== ''))]
        .sort((left, right) => right.length - left.length);
    const lookup = new Set(unique.map((term) => term.toLowerCase()));
    const hit = hitTerm.trim().toLowerCase();
    const parts = unique.length === 0
        ? [formatted]
        : formatted.split(new RegExp(`(${unique.map(escapeTerm).join('|')})`, 'ig'));

    return (
        <p className="whitespace-pre-wrap text-sm leading-7">
            {parts.map((part, index) => (
                lookup.has(part.toLowerCase())
                    ? <mark key={index} data-search-hit={hit !== '' && part.toLowerCase() === hit ? '' : undefined} className="rounded-sm bg-amber-300 px-0.5 font-semibold text-amber-950 data-[current=true]:bg-emerald-400 data-[current=true]:ring-2 data-[current=true]:ring-emerald-700">{part}</mark>
                    : <span key={index}>{part}</span>
            ))}
        </p>
    );
}

function countOccurrences(text: string, term: string): number {
    const needle = term.trim().toLowerCase();

    if (needle === '') {
        return 0;
    }

    const haystack = text.toLowerCase();
    let count = 0;
    let from = 0;

    while (from < haystack.length) {
        const at = haystack.indexOf(needle, from);

        if (at === -1) {
            break;
        }

        count += 1;
        from = at + needle.length;
    }

    return count;
}

function PageCopy({ preview, tall = false, zoom = 1, onError }: { preview: Preview; tall?: boolean; zoom?: number; onError?: () => void }) {
    if (!preview.image) {
        return null;
    }

    return (
        <span className={tall ? 'relative block' : 'relative block max-h-[70vh] overflow-hidden'} style={tall ? { width: `${Math.round(zoom * 100)}%` } : undefined}>
            <span className="relative block">
                <img src={preview.image} alt={preview.location} className={tall ? 'block h-auto w-full max-w-none' : 'block w-full'} onError={onError} />
                {(preview.marks ?? []).map((mark, index) => (
                    <span
                        key={index}
                        className="pointer-events-none absolute rounded-sm bg-amber-300/80 ring-1 ring-amber-500/80"
                        style={{
                            left: `${mark.x * 100}%`,
                            top: `${mark.y * 100}%`,
                            width: `${mark.w * 100}%`,
                            height: `${mark.h * 100}%`,
                        }}
                    />
                ))}
            </span>
        </span>
    );
}

type QuotationChoice = { id: number; label: string };
type SavedLink = { uuid: string; quotation: string; location: string; keyword?: string | null; href?: string | null; kind?: string | null; page?: number | null };

function savedSelection(reading: Reading, links: SavedLink[]): string[] {
    const keys = new Set<string>();

    links.forEach((link) => {
        if (link.kind === 'text') {
            const index = reading.findings.findIndex((finding) => finding.location === link.location && (link.keyword == null || link.keyword === '' || finding.keyword === link.keyword));

            if (index >= 0) {
                keys.add(`text:${index}`);
            }

            return;
        }

        const preview = (reading.previews ?? []).find((item) => link.page != null && link.page > 0 && item.page === link.page)
            ?? (reading.previews ?? []).find((item) => item.location === link.location);

        if (preview) {
            keys.add(`page:${preview.page ?? preview.location}`);
        }
    });

    (reading.saved_search?.picked ?? []).forEach((key) => {
        if (key.startsWith('page:') || key.startsWith('text:')) {
            keys.add(key);
        }
    });

    return [...keys];
}

function SearchControls({
    draftQuery,
    setDraftQuery,
    onSearch,
    needle,
    hitIndex,
    hitTotal,
    onNext,
}: {
    draftQuery: string;
    setDraftQuery: (value: string) => void;
    onSearch: (event: FormEvent) => void;
    needle: string;
    hitIndex: number;
    hitTotal: number;
    onNext: () => void;
}) {
    const shown = hitTotal === 0 ? 0 : (hitIndex % hitTotal) + 1;

    return (
        <form onSubmit={onSearch} className="flex min-w-0 items-center gap-1.5">
            <label className="min-w-0 flex-1 sm:w-44 sm:flex-none">
                <span className="sr-only">Search the text</span>
                <input value={draftQuery} onChange={(event) => setDraftQuery(event.target.value)} placeholder="Search the text" className="h-8 w-full rounded-md border border-input bg-background px-2 text-xs" />
            </label>
            <Button type="submit" size="sm" className="h-8 shrink-0 px-2">
                <SearchIcon className="size-3.5" />
                <span className="sr-only">Search</span>
            </Button>
            {needle !== '' ? (
                <>
                    <span className="shrink-0 text-xs font-medium tabular-nums">{hitTotal === 0 ? '0' : `${shown} / ${hitTotal}`}</span>
                    <Button type="button" size="sm" variant="outline" className="h-8 shrink-0 px-2" onClick={onNext} disabled={hitTotal === 0}>
                        Next
                    </Button>
                </>
            ) : null}
        </form>
    );
}

function Check({ checked, onChange, label }: { checked: boolean; onChange: () => void; label: string }) {
    return (
        <label className="ml-auto inline-flex shrink-0 items-center gap-2 text-sm font-medium">
            <input type="checkbox" className="size-4 rounded border-input" checked={checked} onChange={onChange} />
            {label}
        </label>
    );
}

export default function Show({ reading, quotations = [], links = [], scanner }: { reading: Reading; quotations?: QuotationChoice[]; links?: SavedLink[]; scanner: Scanner }) {
    const [wide, setWide] = useState<Preview | null>(null);
    const [wideFinding, setWideFinding] = useState<Finding | null>(null);
    const [picked, setPicked] = useState<string[]>(() => savedSelection(reading, links));
    const [closedKeywords, setClosedKeywords] = useState<string[]>(() => reading.saved_search?.closed_keywords ?? []);
    const [quotationId, setQuotationId] = useState('');
    const [saving, setSaving] = useState(false);
    const [linkError, setLinkError] = useState('');
    const [savingSearch, setSavingSearch] = useState(false);
    const [draftQuery, setDraftQuery] = useState(() => reading.saved_search?.query ?? '');
    const [query, setQuery] = useState(() => reading.saved_search?.query ?? '');
    const [hitIndex, setHitIndex] = useState(0);
    const [hitTotal, setHitTotal] = useState(0);
    const scrollHit = useRef(false);
    const loadedReading = useRef(reading.uuid);

    if (loadedReading.current !== reading.uuid) {
        loadedReading.current = reading.uuid;
        setPicked(savedSelection(reading, links));
        setClosedKeywords(reading.saved_search?.closed_keywords ?? []);
        setDraftQuery(reading.saved_search?.query ?? '');
        setQuery(reading.saved_search?.query ?? '');
    }
    const [showTop, setShowTop] = useState(false);
    const [zoom, setZoom] = useState(1);
    const [missingImages, setMissingImages] = useState<string[]>([]);
    const hideImage = (src: string) => setMissingImages((current) => current.includes(src) ? current : [...current, src]);
    const imageReady = (src?: string | null) => Boolean(src) && !missingImages.includes(src ?? '');
    const needle = query.trim().toLowerCase();
    const closed = new Set(closedKeywords.map((keyword) => keyword.toLowerCase()));
    const keywordOpen = (value?: string | null) => {
        const parts = (value ?? '').split(',').map((part) => part.trim().toLowerCase()).filter((part) => part !== '');

        return parts.length === 0 || parts.some((part) => !closed.has(part));
    };
    const includes = (...values: Array<string | null | undefined>) => needle === '' || values.some((value) => (value ?? '').toLowerCase().includes(needle));
    const search = (event: FormEvent) => {
        event.preventDefault();
        scrollHit.current = true;
        setHitIndex(0);
        setQuery(draftQuery);
    };
    const nextHit = () => {
        scrollHit.current = true;
        setHitIndex((current) => current + 1);
    };
    const activePreviews = (reading.previews ?? []).map((preview) => ({
        ...preview,
        sections: preview.sections.filter((section) => keywordOpen(section.keyword)),
    })).filter((preview) => preview.sections.length > 0);
    const activeFindings = reading.findings.filter((finding) => keywordOpen(finding.keyword));
    const visiblePreviews = activePreviews.filter((preview) => includes(preview.location, ...preview.sections.flatMap((section) => [section.keyword, section.matched, section.text])));
    const visibleFindings = activeFindings.filter((finding) => includes(finding.keyword, finding.matched, finding.location, finding.quote, finding.summary, finding.review, changeLabel(finding.change_type)));
    const revisionFindings = visibleFindings.filter((finding) => finding.change_type);
    const textFindings = visibleFindings.filter((finding) => !finding.change_type);
    const needsReview = visibleFindings.some((finding) => finding.review === 'Manual Review');
    const sectionTexts = activePreviews.flatMap((preview) => preview.sections.map((section) => section.text));
    const countedTexts = [
        ...sectionTexts,
        ...activeFindings.flatMap((finding) => sectionTexts.some((text) => text.includes(finding.quote)) ? [finding.summary] : [finding.quote, finding.summary]),
    ];
    const occurrenceCount = countedTexts.reduce((total, text) => total + countOccurrences(text, needle), 0);
    const placeCount = visiblePreviews.length + visibleFindings.length;
    const openWide = (preview: Preview) => {
        setZoom(1);
        setWide(preview);
    };
    const openWideFinding = (finding: Finding) => {
        setZoom(1);
        setWideFinding(finding);
    };
    const changeZoom = (next: number) => setZoom(Math.min(4, Math.max(0.5, Math.round(next * 4) / 4)));
    const toggle = (key: string) => setPicked((current) => current.includes(key) ? current.filter((item) => item !== key) : [...current, key]);

    useEffect(() => {
        const update = () => setShowTop(window.scrollY > 240);
        update();
        window.addEventListener('scroll', update, { passive: true });

        return () => window.removeEventListener('scroll', update);
    }, []);

    useEffect(() => {
        const hits = [...document.querySelectorAll<HTMLElement>('[data-search-hit]')];
        setHitTotal((current) => current === hits.length ? current : hits.length);

        if (!scrollHit.current || needle === '' || hits.length === 0) {
            return;
        }

        scrollHit.current = false;
        const index = ((hitIndex % hits.length) + hits.length) % hits.length;
        hits.forEach((hit, position) => {
            if (position === index) {
                hit.setAttribute('data-current', 'true');
            } else {
                hit.removeAttribute('data-current');
            }
        });
        hits[index]?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, [hitIndex, needle, visiblePreviews, visibleFindings]);
    const saveLinks = () => {
        const items = [
            ...(reading.previews ?? []).filter((preview) => picked.includes(`page:${preview.page ?? preview.location}`)).map((preview) => ({
                kind: 'page' as const,
                page: preview.page,
                location: preview.location,
                keyword: preview.sections.map((section) => section.keyword).filter(Boolean).join(', '),
                matched: preview.sections.map((section) => section.matched).filter(Boolean).join(', '),
                excerpt: preview.sections.map((section) => section.text).join('\n\n'),
            })),
            ...reading.findings.filter((_, index) => picked.includes(`text:${index}`)).map((finding) => ({
                kind: 'text' as const,
                page: null,
                location: finding.location,
                keyword: finding.keyword,
                matched: finding.matched,
                excerpt: finding.quote,
            })),
        ].filter((item) => item.excerpt.trim() !== '');

        setLinkError('');
        router.post(route(scanner.routes.links, reading.uuid), {
            supplier_quotation_id: Number(quotationId),
            items,
        }, {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onError: (errors) => setLinkError(Object.values(errors).flat().join(' ')),
        });
    };

    const savedQuery = reading.saved_search?.query ?? '';
    const savedClosed = (reading.saved_search?.closed_keywords ?? []).join('\n');
    const savedPicked = [...(reading.saved_search?.picked ?? [])].sort().join('\n');
    const searchDirty = query !== savedQuery || closedKeywords.join('\n') !== savedClosed || [...picked].sort().join('\n') !== savedPicked;
    const openKeywords = reading.keywords.filter((keyword) => keywordOpen(keyword));
    const keywordsFound = openKeywords.filter((keyword) => (reading.counts[keyword] ?? 0) > 0).length;
    const openFindings = reading.findings.filter((finding) => keywordOpen(finding.keyword));
    const pagesWithMatches = new Set([
        ...activePreviews.map((preview) => String(preview.page ?? preview.location)),
        ...openFindings.map((finding) => String(finding.page ?? finding.location)),
    ]).size;
    const searchControls = (
        <SearchControls draftQuery={draftQuery} setDraftQuery={setDraftQuery} onSearch={search} needle={needle} hitIndex={hitIndex} hitTotal={hitTotal} onNext={nextHit} />
    );
    const editButton = (
        <Button variant="outline" className="bg-background shadow-md" asChild>
            <Link href={route(scanner.routes.edit, reading.uuid)}>
                <PencilIcon className="size-4" />
                Edit
            </Link>
        </Button>
    );
    const saveSearch = () => {
        router.post(route(scanner.routes.search, reading.uuid), {
            query,
            closed_keywords: closedKeywords,
            picked,
        }, { preserveScroll: true, onStart: () => setSavingSearch(true), onFinish: () => setSavingSearch(false) });
    };

    return (
        <AuthenticatedLayout
            stickyTitle={reading.title}
            stickyActions={searchControls}
            pinnedAction={editButton}
            header={(
                <div className="flex flex-col gap-2 pr-28">
                    <div className="flex min-w-0 flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
                        <nav aria-label="Breadcrumb" className="flex min-w-0 flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:gap-2 sm:text-sm">
                            <span>Work</span>
                            <span>/</span>
                            <Link href={route(scanner.routes.index)} className="hover:text-foreground">{scanner.title}</Link>
                            <span>/</span>
                            <span className="min-w-0 truncate text-foreground">{reading.title}</span>
                        </nav>
                        {searchControls}
                    </div>
                    <h2 className="break-words text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{reading.title}</h2>
                </div>
            )}
        >
            <Head title={reading.title} />
            <div className="py-3 sm:py-6">
                <div className="mx-auto max-w-screen-2xl space-y-3 px-3 sm:space-y-4 sm:px-6 lg:px-8">
                    <FormSection title="Summary" icon={ListChecksIcon} tone="emerald" description="Pages and findings still open. Close a keyword to drop it from these counts.">
                        <div className="space-y-2">
                            <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                {[
                                    ['Pages read', String(reading.page_count)],
                                    ['Pages with a match', String(pagesWithMatches)],
                                    ['Findings', String(openFindings.length)],
                                    ['Keywords found', `${keywordsFound} of ${openKeywords.length}`],
                                ].map(([label, value]) => (
                                    <div key={label} className="rounded-md border bg-background px-2.5 py-2">
                                        <p className="text-lg font-semibold tabular-nums leading-none">{value}</p>
                                        <p className="mt-1 text-xs text-muted-foreground">{label}</p>
                                    </div>
                                ))}
                            </div>
                            <p className="break-words text-xs text-muted-foreground sm:text-sm">
                                {reading.source_kind === 'file' && reading.document_name ? `From ${reading.document_name}. ` : ''}
                                {reading.source_kind === 'url' && reading.source_url ? `From ${reading.source_url}. ` : ''}
                                {needle !== '' ? (
                                    occurrenceCount === 0
                                        ? 'No occurrences for this search.'
                                        : `${occurrenceCount} occurrence${occurrenceCount === 1 ? '' : 's'} in ${placeCount} ${placeCount === 1 ? 'place' : 'places'}.`
                                ) : null}
                                {reading.source_kind === 'file' ? (
                                    <> <a className="text-emerald-700 underline dark:text-emerald-300" href={route(scanner.routes.document, reading.uuid)} target="_blank" rel="noreferrer">Open file</a></>
                                ) : null}
                            </p>
                            <div className="flex flex-wrap gap-1.5">
                                {reading.keywords.filter((keyword) => keywordOpen(keyword)).map((keyword) => {
                                    const count = reading.counts[keyword] ?? 0;

                                    return (
                                        <span key={keyword} className={cn('inline-flex max-w-full items-center gap-1 rounded-md border py-0.5 pr-1 pl-2 text-xs', count === 0 ? 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300' : 'bg-background')}>
                                            <span className="truncate font-medium">{keyword}</span>
                                            <span className="shrink-0 tabular-nums text-muted-foreground">{count}</span>
                                            <button type="button" className="inline-flex size-5 shrink-0 items-center justify-center rounded text-current hover:bg-muted" aria-label={`Close ${keyword}`} onClick={() => setClosedKeywords((current) => current.includes(keyword) ? current : [...current, keyword])}>
                                                <XIcon className="size-3" />
                                            </button>
                                        </span>
                                    );
                                })}
                            </div>
                            {closedKeywords.length > 0 ? (
                                <button type="button" className="text-xs font-medium text-emerald-700 underline dark:text-emerald-300" onClick={() => setClosedKeywords([])}>
                                    Show all keywords
                                </button>
                            ) : null}
                            {reading.keywords.some((keyword) => keywordOpen(keyword) && (reading.counts[keyword] ?? 0) === 0) ? (
                                <div className="flex flex-wrap items-center gap-2">
                                    <p className="rounded-md border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-xs text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300">
                                        Not found: {reading.keywords.filter((keyword) => keywordOpen(keyword) && (reading.counts[keyword] ?? 0) === 0).join(', ')}.
                                    </p>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="border-rose-200 text-rose-700 hover:bg-rose-50 dark:border-rose-900/60 dark:text-rose-300 dark:hover:bg-rose-950/40"
                                        onClick={() => setClosedKeywords((current) => {
                                            const zeros = reading.keywords.filter((keyword) => (reading.counts[keyword] ?? 0) === 0);

                                            return [...new Set([...current, ...zeros])];
                                        })}
                                    >
                                        <XIcon className="size-4" />
                                        Clear not found
                                    </Button>
                                </div>
                            ) : reading.keywords.some((keyword) => keywordOpen(keyword)) ? (
                                <p className="text-sm text-emerald-700 dark:text-emerald-300">Every keyword was found.</p>
                            ) : null}
                        </div>
                    </FormSection>
                    {scanner.crops && reading.findings.length > 0 ? (
                        <FormSection title="Found sections" icon={FileSearchIcon} tone="sky" description="Each card is one copied door section: the drawing and the notes around it. The section title is underneath.">
                            <div className="grid gap-3 lg:grid-cols-2">
                                {visibleFindings.length === 0 ? <p className="text-sm text-muted-foreground lg:col-span-2">No text matches that search.</p> : null}
                                {visibleFindings.map((finding) => {
                                    const index = reading.findings.indexOf(finding);
                                    const key = `text:${index}`;

                                    return (
                                        <article key={key} className="flex flex-col gap-2 rounded-lg border bg-background p-3">
                                            <div className="flex w-full items-start gap-3">
                                                <div className="min-w-0 flex-1">
                                                    <span className="inline-flex max-w-full break-words rounded-md bg-amber-300 px-2 py-0.5 text-xs font-semibold text-amber-950">{finding.keyword}</span>
                                                    <p className="mt-1 text-sm font-medium">{finding.location}</p>
                                                </div>
                                                <Check checked={picked.includes(key)} onChange={() => toggle(key)} label="Add this section" />
                                            </div>
                                            {imageReady(finding.image) ? (
                                                <div className="overflow-hidden rounded-md border bg-muted">
                                                    <img src={finding.image ?? ''} alt={finding.location} className="max-h-60 w-full object-contain sm:max-h-72" onError={() => finding.image && hideImage(finding.image)} />
                                                    <div className={cn('grid gap-1.5 border-t bg-background p-1.5 sm:flex sm:flex-wrap sm:p-2', finding.download ? 'grid-cols-3' : 'grid-cols-2')}>
                                                        <Button type="button" variant="outline" size="sm" className="w-full sm:w-auto" onClick={() => openWideFinding(finding)}>
                                                            <ZoomInIcon className="size-4" />
                                                            Zoom
                                                        </Button>
                                                        {finding.download ? (
                                                            <Button type="button" variant="outline" size="sm" className="w-full sm:w-auto" asChild>
                                                                <a href={finding.download}>
                                                                    <DownloadIcon className="size-4" />
                                                                    Download
                                                                </a>
                                                            </Button>
                                                        ) : null}
                                                        <Button type="button" variant="outline" size="sm" className="w-full sm:w-auto" asChild>
                                                            <a href={`${route(scanner.routes.document, reading.uuid)}#page=${finding.page ?? 1}`} target="_blank" rel="noreferrer">
                                                                <ExternalLinkIcon className="size-4" />
                                                                Full page
                                                            </a>
                                                        </Button>
                                                    </div>
                                                </div>
                                            ) : null}
                                            <div>
                                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">Section</p>
                                                <MarkedText text={finding.quote} terms={[finding.matched, finding.keyword, query]} hitTerm={needle} />
                                            </div>
                                        </article>
                                    );
                                })}
                            </div>
                        </FormSection>
                    ) : null}
                    {!scanner.crops && (reading.previews ?? []).length > 0 ? (
                        <FormSection title="Pages and sections" icon={FileSearchIcon} tone="sky" description="Mark a page to keep it with a supplier quotation. Click the page to open it wide.">
                            <div className="space-y-3">
                                {visiblePreviews.length === 0 ? <p className="text-sm text-muted-foreground">No text matches that search.</p> : null}
                                {visiblePreviews.map((preview) => {
                                    const key = `page:${preview.page ?? preview.location}`;
                                    const sections = needle === ''
                                        ? preview.sections
                                        : preview.sections.filter((section) => includes(preview.location, section.keyword, section.matched, section.text));

                                    const showImage = imageReady(preview.image);

                                    return (
                                        <article key={key} className="grid items-start gap-4 rounded-lg border bg-background p-3 text-left md:grid-cols-[16rem_minmax(0,1fr)] md:p-4">
                                            <div className={showImage ? 'min-w-0' : 'hidden md:block'}>
                                                {showImage ? (
                                                    <button type="button" className="block w-full overflow-hidden rounded-md border bg-muted text-left" onClick={() => openWide(preview)}>
                                                        <PageCopy preview={preview} onError={() => preview.image && hideImage(preview.image)} />
                                                        <span className="block px-2 py-1 text-left text-xs text-muted-foreground">Open wide</span>
                                                    </button>
                                                ) : null}
                                            </div>
                                            <div className="flex min-w-0 flex-col gap-3 text-left">
                                            <div className="flex w-full items-start gap-3">
                                                <p className="min-w-0 flex-1 text-left text-sm font-medium">{preview.location}</p>
                                                <Check checked={picked.includes(key)} onChange={() => toggle(key)} label="Add this page" />
                                            </div>
                                            <div className="flex flex-col items-stretch gap-3 text-left">
                                                {(sections.length > 0 ? sections : preview.sections).map((section, index) => (
                                                    <div key={`${section.keyword}-${index}`} className="space-y-1 rounded-md bg-muted/40 px-3 py-2 text-left">
                                                        <p className="text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">{section.keyword}</p>
                                                        <MarkedText text={section.text} terms={[...preview.sections.flatMap((item) => [item.matched, item.keyword]), query]} hitTerm={needle} />
                                                    </div>
                                                ))}
                                            </div>
                                            </div>
                                        </article>
                                    );
                                })}
                            </div>
                        </FormSection>
                    ) : null}
                    {!scanner.crops && needsReview ? (
                        <FormSection title="Manual review" icon={ListChecksIcon} tone="amber" description="These revisions disagree across pages, sections, schedules, or addenda. Confirm which one applies before sending it to the customer.">
                            <p className="text-sm text-amber-800 dark:text-amber-200">Manual Review is on every conflicting change below.</p>
                        </FormSection>
                    ) : null}
                    {!scanner.crops && revisionFindings.length > 0 ? (
                        <FormSection title="Revision flags" icon={ListChecksIcon} tone="rose" description="Deleted or replaced openings, quantity changes, rating changes, and bid deadlines, each with its source page and addendum.">
                            <div className="space-y-3">
                                {revisionFindings.map((finding) => {
                                    const index = reading.findings.indexOf(finding);
                                    const key = `text:${index}`;
                                    const label = changeLabel(finding.change_type);

                                    return (
                                        <article key={key} className="space-y-2 rounded-lg border bg-background p-3">
                                            <div className="flex w-full items-start gap-3">
                                                <div className="min-w-0 flex-1 space-y-1">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <p className="font-medium">{finding.keyword}</p>
                                                        {label ? <span className="rounded bg-rose-100 px-1.5 py-0.5 text-[11px] font-medium text-rose-800 dark:bg-rose-950 dark:text-rose-200">{label}</span> : null}
                                                        {finding.review === 'Manual Review' ? <span className="rounded bg-amber-200 px-1.5 py-0.5 text-[11px] font-semibold text-amber-950">{finding.review}</span> : null}
                                                    </div>
                                                    <p className="text-sm text-muted-foreground">{sourceCitation(finding) || finding.location}</p>
                                                </div>
                                                <Check checked={picked.includes(key)} onChange={() => toggle(key)} label="Add this text" />
                                            </div>
                                            <MarkedText text={finding.quote} terms={[finding.matched, finding.keyword, query]} hitTerm={needle} />
                                            <p className="text-sm text-muted-foreground">{finding.summary}</p>
                                        </article>
                                    );
                                })}
                            </div>
                        </FormSection>
                    ) : null}
                    {!scanner.crops && reading.findings.length > 0 ? (
                        <FormSection title="Found text" icon={FileTextIcon} tone="amber" description="Mark the passages that should travel with the supplier quotation.">
                            <div className="space-y-3">
                                {textFindings.length === 0 ? <p className="text-sm text-muted-foreground">No text matches that search.</p> : null}
                                {textFindings.map((finding) => {
                                    const index = reading.findings.indexOf(finding);
                                    const key = `text:${index}`;
                                    const source = sourceCitation(finding);

                                    return (
                                        <article key={key} className="space-y-2 rounded-lg border bg-background p-3">
                                            <div className="flex w-full items-start gap-3">
                                                <div className="min-w-0 flex-1">
                                                    <p className="font-medium">{finding.keyword}</p>
                                                    <p className="text-sm text-muted-foreground">
                                                        {source !== '' ? `${source} · ` : ''}
                                                        {finding.location}
                                                        {' · '}
                                                        {finding.match_type === 'exact' ? 'Exact match' : `Related match: ${finding.matched}`}
                                                    </p>
                                                    {finding.review === 'Manual Review' ? <p className="mt-1 text-xs font-semibold text-amber-800 dark:text-amber-200">{finding.review}</p> : null}
                                                </div>
                                                <Check checked={picked.includes(key)} onChange={() => toggle(key)} label="Add this text" />
                                            </div>
                                            <MarkedText text={finding.quote} terms={[finding.matched, finding.keyword, query]} hitTerm={needle} />
                                            <p className="text-sm text-muted-foreground">{finding.summary}</p>
                                        </article>
                                    );
                                })}
                            </div>
                        </FormSection>
                    ) : null}
                    {quotations.length > 0 ? (
                        <FormSection title="Supplier quotation" icon={Link2Icon} tone="violet" description="Save the marked pages and text onto a quotation. They appear when that quotation is opened.">
                            <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-end">
                                <label className="min-w-0 w-full flex-1 text-sm sm:min-w-64">
                                    <span className="mb-1 block font-medium">Quotation</span>
                                    <select className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm" value={quotationId} onChange={(event) => setQuotationId(event.target.value)}>
                                        <option value="">Select a quotation</option>
                                        {quotations.map((quotation) => (
                                            <option key={quotation.id} value={quotation.id}>{quotation.label}</option>
                                        ))}
                                    </select>
                                </label>
                                <Button type="button" className="w-full sm:w-auto" disabled={saving || quotationId === '' || picked.length === 0} onClick={saveLinks}>
                                    <Link2Icon className="size-4" />
                                    Save to quotation
                                </Button>
                            </div>
                            {linkError !== '' ? <p className="text-sm text-rose-700 dark:text-rose-300">{linkError}</p> : null}
                            {links.length > 0 ? (
                                <ul className="mt-3 space-y-1.5 text-sm">
                                    {links.map((link) => (
                                        <li key={link.uuid} className="break-words">
                                            {link.href ? <Link href={link.href} className="font-medium text-emerald-700 underline dark:text-emerald-300">{link.quotation}</Link> : link.quotation}
                                            <span className="text-muted-foreground"> · {link.location}{link.keyword ? ` · ${link.keyword}` : ''}</span>
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                        </FormSection>
                    ) : null}
                </div>
            </div>
            <Dialog open={wideFinding !== null} onOpenChange={(open) => { if (!open) { setWideFinding(null); setZoom(1); } }}>
                <DialogContent className="max-h-[94vh] w-[96vw] max-w-[96vw] overflow-auto">
                    <DialogTitle className="break-words pr-10">{wideFinding ? `${wideFinding.keyword} · ${wideFinding.location}` : 'Section'}</DialogTitle>
                    <div className="mb-3 flex flex-wrap items-center gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={() => changeZoom(zoom - 0.25)} disabled={zoom <= 0.5}>
                            <ZoomOutIcon className="size-4" />
                            Zoom out
                        </Button>
                        <span className="w-14 text-center text-sm font-medium tabular-nums">{Math.round(zoom * 100)}%</span>
                        <Button type="button" variant="outline" size="sm" onClick={() => changeZoom(zoom + 0.25)} disabled={zoom >= 4}>
                            <ZoomInIcon className="size-4" />
                            Zoom in
                        </Button>
                        <Button type="button" variant="outline" size="sm" onClick={() => setZoom(1)}>Reset</Button>
                    </div>
                    {wideFinding?.image ? <img src={wideFinding.image} alt={wideFinding.location} className="block h-auto max-w-none" style={{ width: `${Math.round(zoom * 100)}%` }} /> : null}
                </DialogContent>
            </Dialog>
            <Button
                type="button"
                className={cn('fixed right-6 bottom-6 z-40 size-14 rounded-full bg-emerald-600 text-white shadow-xl hover:bg-emerald-700', searchDirty && 'ring-2 ring-red-600 ring-offset-2')}
                aria-label="Save this search"
                title="Save this search"
                disabled={savingSearch}
                onClick={saveSearch}
            >
                <CheckIcon className="size-6" />
            </Button>
            {showTop ? (
                <Button
                    type="button"
                    variant="outline"
                    className="fixed right-6 bottom-24 z-40 bg-background shadow-md"
                    onClick={() => window.scrollTo({ top: 0, behavior: 'smooth' })}
                >
                    <ArrowUpIcon className="size-4" />
                    Back to top
                </Button>
            ) : null}
            <Dialog open={wide !== null} onOpenChange={(open) => { if (!open) { setWide(null); setZoom(1); } }}>
                <DialogContent className="max-h-[94vh] w-[96vw] max-w-[96vw] overflow-auto">
                    <DialogTitle className="break-words pr-10">{wide?.location ?? 'Page'}</DialogTitle>
                    <div className="mb-3 flex flex-wrap items-center gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={() => changeZoom(zoom - 0.25)} disabled={zoom <= 0.5}>
                            <ZoomOutIcon className="size-4" />
                            Zoom out
                        </Button>
                        <span className="w-14 text-center text-sm font-medium tabular-nums">{Math.round(zoom * 100)}%</span>
                        <Button type="button" variant="outline" size="sm" onClick={() => changeZoom(zoom + 0.25)} disabled={zoom >= 4}>
                            <ZoomInIcon className="size-4" />
                            Zoom in
                        </Button>
                        <Button type="button" variant="outline" size="sm" onClick={() => setZoom(1)}>Reset</Button>
                    </div>
                    {wide?.image ? <PageCopy preview={wide} tall zoom={zoom} /> : null}
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
