import FormSection from '@/Components/ContactDirectory/FormSection';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/Components/ui/dialog';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { DownloadIcon, ExternalLinkIcon, FileSearchIcon, FileTextIcon, Link2Icon, ListChecksIcon, PencilIcon, ZoomInIcon } from 'lucide-react';
import { useState } from 'react';
import type { Scanner } from './scanner';

type Finding = {
    keyword: string;
    matched: string;
    match_type: string;
    location: string;
    page?: number | null;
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
    author?: string | null;
    previews: Preview[];
};

function escapeTerm(term: string) {
    return term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function MarkedText({ text, terms }: { text: string; terms: string[] }) {
    const unique = [...new Set(terms.map((term) => term.trim()).filter((term) => term !== ''))]
        .sort((left, right) => right.length - left.length);
    const lookup = new Set(unique.map((term) => term.toLowerCase()));
    const parts = unique.length === 0
        ? [text]
        : text.split(new RegExp(`(${unique.map(escapeTerm).join('|')})`, 'ig'));

    return (
        <p className="text-sm leading-6">
            {parts.map((part, index) => (
                lookup.has(part.toLowerCase())
                    ? <mark key={index} className="rounded-sm bg-amber-300 px-0.5 font-semibold text-amber-950">{part}</mark>
                    : <span key={index}>{part}</span>
            ))}
        </p>
    );
}

function PageCopy({ preview, tall = false }: { preview: Preview; tall?: boolean }) {
    if (!preview.image) {
        return null;
    }

    return (
        <span className={tall ? 'relative mx-auto block w-fit max-w-full' : 'relative block max-h-[70vh] overflow-hidden'}>
            <span className="relative block">
                <img src={preview.image} alt={preview.location} className={tall ? 'block max-h-[82vh] max-w-full' : 'block w-full'} />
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
type SavedLink = { uuid: string; quotation: string; location: string; keyword?: string | null; href?: string | null };

function Check({ checked, onChange, label }: { checked: boolean; onChange: () => void; label: string }) {
    return (
        <label className="inline-flex items-center gap-2 text-sm font-medium">
            <input type="checkbox" className="size-4 rounded border-input" checked={checked} onChange={onChange} />
            {label}
        </label>
    );
}

export default function Show({ reading, quotations = [], links = [], scanner }: { reading: Reading; quotations?: QuotationChoice[]; links?: SavedLink[]; scanner: Scanner }) {
    const [wide, setWide] = useState<Preview | null>(null);
    const [wideFinding, setWideFinding] = useState<Finding | null>(null);
    const [picked, setPicked] = useState<string[]>([]);
    const [quotationId, setQuotationId] = useState('');
    const [saving, setSaving] = useState(false);
    const toggle = (key: string) => setPicked((current) => current.includes(key) ? current.filter((item) => item !== key) : [...current, key]);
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

        router.post(route(scanner.routes.links, reading.uuid), {
            supplier_quotation_id: Number(quotationId),
            items,
        }, { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) });
    };

    return (
        <AuthenticatedLayout
            stickyTitle={reading.title}
            header={(
                <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                    <div className="min-w-0">
                        <nav aria-label="Breadcrumb" className="mb-1 flex min-w-0 flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:gap-2 sm:text-sm">
                            <span>Work</span>
                            <span>/</span>
                            <Link href={route(scanner.routes.index)} className="hover:text-foreground">{scanner.title}</Link>
                            <span>/</span>
                            <span className="min-w-0 truncate text-foreground">{reading.title}</span>
                        </nav>
                        <h2 className="break-words text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{reading.title}</h2>
                    </div>
                    <Button variant="outline" className="w-full sm:w-auto" asChild>
                        <Link href={route(scanner.routes.edit, reading.uuid)}>
                            <PencilIcon className="size-4" />
                            Edit
                        </Link>
                    </Button>
                </div>
            )}
        >
            <Head title={reading.title} />
            <div className="py-3 sm:py-6">
                <div className="mx-auto max-w-screen-2xl space-y-3 px-3 sm:space-y-4 sm:px-6 lg:px-8">
                    <FormSection title="Summary" icon={ListChecksIcon} tone="emerald" description="Counts for every keyword, including the words that were not found.">
                        <div className="space-y-2">
                            <p className="break-words text-xs text-muted-foreground sm:text-sm">
                                {reading.page_count} section{reading.page_count === 1 ? '' : 's'} read
                                {reading.source_kind === 'file' && reading.document_name ? ` from ${reading.document_name}` : ''}
                                {reading.source_kind === 'url' && reading.source_url ? ` from ${reading.source_url}` : ''}.
                                {reading.source_kind === 'file' ? (
                                    <> <a className="text-emerald-700 underline dark:text-emerald-300" href={route(scanner.routes.document, reading.uuid)} target="_blank" rel="noreferrer">Open file</a></>
                                ) : null}
                            </p>
                            <div className="flex flex-wrap gap-1.5">
                                {reading.keywords.map((keyword) => {
                                    const count = reading.counts[keyword] ?? 0;

                                    return (
                                        <span key={keyword} className={cn('inline-flex max-w-full items-center gap-1 rounded-md border px-2 py-0.5 text-xs', count === 0 ? 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300' : 'bg-background')}>
                                            <span className="truncate font-medium">{keyword}</span>
                                            <span className="shrink-0 tabular-nums text-muted-foreground">{count}</span>
                                        </span>
                                    );
                                })}
                            </div>
                            {reading.missing.length > 0 ? (
                                <p className="rounded-md border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-xs text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300">
                                    Not found: {reading.missing.join(', ')}.
                                </p>
                            ) : (
                                <p className="text-sm text-emerald-700 dark:text-emerald-300">Every keyword was found.</p>
                            )}
                        </div>
                    </FormSection>
                    {scanner.crops && reading.findings.length > 0 ? (
                        <FormSection title="Found sections" icon={FileSearchIcon} tone="sky" description="Each card is one copied door section: the drawing and the notes around it. The section title is underneath.">
                            <div className="grid gap-3 lg:grid-cols-2">
                                {reading.findings.map((finding, index) => {
                                    const key = `text:${index}`;

                                    return (
                                        <article key={key} className="flex flex-col gap-2 rounded-lg border bg-background p-3">
                                            <div className="flex flex-col gap-1.5 sm:flex-row sm:items-start sm:justify-between">
                                                <div className="min-w-0">
                                                    <span className="inline-flex max-w-full break-words rounded-md bg-amber-300 px-2 py-0.5 text-xs font-semibold text-amber-950">{finding.keyword}</span>
                                                    <p className="mt-1 text-sm font-medium">{finding.location}</p>
                                                </div>
                                                <Check checked={picked.includes(key)} onChange={() => toggle(key)} label="Add this section" />
                                            </div>
                                            {finding.image ? (
                                                <div className="overflow-hidden rounded-md border bg-muted">
                                                    <img src={finding.image} alt={finding.location} className="max-h-60 w-full object-contain sm:max-h-72" />
                                                    <div className={cn('grid gap-1.5 border-t bg-background p-1.5 sm:flex sm:flex-wrap sm:p-2', finding.download ? 'grid-cols-3' : 'grid-cols-2')}>
                                                        <Button type="button" variant="outline" size="sm" className="w-full sm:w-auto" onClick={() => setWideFinding(finding)}>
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
                                                <MarkedText text={finding.quote} terms={[finding.matched, finding.keyword]} />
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
                                {(reading.previews ?? []).map((preview) => {
                                    const key = `page:${preview.page ?? preview.location}`;

                                    return (
                                        <article key={key} className="grid gap-3 rounded-lg border bg-background p-3 md:grid-cols-[18rem_1fr] md:p-4">
                                            {preview.image ? (
                                                <button type="button" className="overflow-hidden rounded-md border bg-muted text-left" onClick={() => setWide(preview)}>
                                                    <PageCopy preview={preview} />
                                                    <span className="block px-2 py-1 text-xs text-muted-foreground">Open wide</span>
                                                </button>
                                            ) : null}
                                            <div className="space-y-3">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <p className="text-sm font-medium">{preview.location}</p>
                                                    <Check checked={picked.includes(key)} onChange={() => toggle(key)} label="Add this page" />
                                                </div>
                                                {preview.sections.map((section, index) => (
                                                    <div key={`${section.keyword}-${index}`} className="space-y-1">
                                                        <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{section.keyword}</p>
                                                        <MarkedText text={section.text} terms={preview.sections.flatMap((item) => [item.matched, item.keyword])} />
                                                    </div>
                                                ))}
                                            </div>
                                        </article>
                                    );
                                })}
                            </div>
                        </FormSection>
                    ) : null}
                    {!scanner.crops && reading.findings.length > 0 ? (
                        <FormSection title="Found text" icon={FileTextIcon} tone="amber" description="Mark the passages that should travel with the supplier quotation.">
                            <div className="space-y-3">
                                {reading.findings.map((finding, index) => {
                                    const key = `text:${index}`;

                                    return (
                                        <article key={key} className="space-y-2 rounded-lg border bg-background p-3">
                                            <div className="flex flex-col gap-1.5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                                                <div>
                                                    <p className="font-medium">{finding.keyword}</p>
                                                    <p className="text-sm text-muted-foreground">{finding.location} · {finding.match_type === 'exact' ? 'Exact match' : `Related match: ${finding.matched}`}</p>
                                                </div>
                                                <Check checked={picked.includes(key)} onChange={() => toggle(key)} label="Add this text" />
                                            </div>
                                            <MarkedText text={finding.quote} terms={[finding.matched, finding.keyword]} />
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
            <Dialog open={wideFinding !== null} onOpenChange={(open) => { if (!open) setWideFinding(null); }}>
                <DialogContent className="max-h-[94vh] w-[96vw] max-w-[96vw] overflow-auto">
                    <DialogTitle className="break-words pr-10">{wideFinding ? `${wideFinding.keyword} · ${wideFinding.location}` : 'Section'}</DialogTitle>
                    {wideFinding?.image ? <img src={wideFinding.image} alt={wideFinding.location} className="mx-auto max-h-[82vh] w-full object-contain" /> : null}
                </DialogContent>
            </Dialog>
            <Dialog open={wide !== null} onOpenChange={(open) => { if (!open) setWide(null); }}>
                <DialogContent className="max-h-[94vh] w-[96vw] max-w-[96vw] overflow-auto">
                    <DialogTitle className="break-words pr-10">{wide?.location ?? 'Page'}</DialogTitle>
                    {wide?.image ? <PageCopy preview={wide} tall /> : null}
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
