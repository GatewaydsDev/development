import ActionHint from '@/Components/ActionHint';
import AiDraftButton from '@/Components/AiDraftButton';
import CreatableSelect from '@/Components/CreatableSelect';
import RichTextEditor from '@/Components/RichTextEditor';
import { notesToHtml } from '@/lib/notesHtml';
import { requestValidationScroll } from '@/lib/scrollToValidationError';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import FormActionFab from '@/Components/FormActionFab';
import DateMaskInput from '@/Components/DateMaskInput';
import MaskedDecimalInput from '@/Components/MaskedDecimalInput';
import TextInput from '@/Components/TextInput';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import NdaFields, { emptyNda, ndaDate, type NdaUserOption } from '@/Components/NdaFields';
import { NdaBadge, NdaBanner } from '@/Components/NdaFields';
import type { PageProps } from '@/types';
import { cn } from '@/lib/utils';
import { BadgeDollarSignIcon, BookmarkIcon, CheckIcon, ChevronDownIcon, CopyIcon, DoorOpenIcon, DownloadIcon, DraftingCompassIcon, EyeIcon, FileTextIcon, HistoryIcon, ListIcon, Maximize2Icon, PencilIcon, PlusIcon, RefreshCwIcon, Trash2Icon, UploadIcon, XIcon } from 'lucide-react';
import { FormEvent, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { countMark } from './pinLabels';
import OpeningEditor, { openingForm, openingPayload, type OpeningForm } from './Partials/OpeningEditor';
import OpeningInclusions, { priceWithStateTax, type CatalogProduct, type InclusionDraft } from './Partials/OpeningInclusions';
import OpeningRowDialog from './Partials/OpeningRowDialog';
import TakeoffSteps from './Partials/TakeoffSteps';
import OpeningReview from './Partials/OpeningReview';
import QuoteRequestDialog from './Partials/QuoteRequestDialog';
import DocumentAnalysisDialog from './Partials/DocumentAnalysisDialog';
import DrawingReader from './Partials/DrawingReader';
import { useDrawingScan } from './Partials/useDrawingScan';
import CrossReferenceDialog from './Partials/CrossReferenceDialog';
import PdfWorkspace, { savedCountTool, type CountTool, type PdfPoint } from './Partials/PdfWorkspace';
import {
    marginLabel,
    money,
    statusLabel,
    type OpeningInclusion,
    type SupplierQuote,
    type OpeningProposal,
    type AssemblyTemplate,
    type ConversionLine,
    type TakeoffAbilities,
    type TakeoffDetail,
    type TakeoffRevisionDraft,
    type TakeoffSheetSection,
} from './types';

type Props = {
    takeoff: TakeoffDetail;
    templates: AssemblyTemplate[];
    quotations: { id: number; number: string; title: string; status: string }[];
    can: TakeoffAbilities;
    openingTypes: { id: number; name: string }[];
    costProducts?: { id: number; name: string; sku: string | null; supplier_name?: string | null; state_prices?: { tax_state_id: number; unit_price: string | null }[] }[];
    priceStates?: { id: number; name: string; abbreviation: string | null }[];
    priceStateId?: number | null;
    alreadyExistsMessage?: string | null;
    supplierQuotations?: SupplierQuote[];
    ndaUsers?: NdaUserOption[];
};

function copiedLines(body: string): string[] {
    return body
        .split(/\r?\n/)
        .map((line) => line.split('\t').map((cell) => cell.trim()).filter(Boolean).join(' ').replace(/\s+/g, ' ').trim())
        .filter((line) => line !== '');
}

function lineMarker(line: string): { marker: string; text: string } | null {
    const bullet = line.match(/^([•·●◦▪‣]|\*|-|–|—)\s+(.*)$/);

    if (bullet) {
        return { marker: bullet[1], text: bullet[2] };
    }

    const number = line.match(/^(\d{1,4}[\.\)]?)\s+(.*)$/);

    if (number) {
        return { marker: number[1], text: number[2] };
    }

    const letter = line.match(/^([A-Z][\.\)]?)\s+(.*)$/);

    if (letter) {
        return { marker: letter[1], text: letter[2] };
    }

    return null;
}

function CopiedLine({ line }: { line: string }) {
    const marked = lineMarker(line);

    if (!marked) {
        return <>{line}</>;
    }

    return (
        <>
            <span className="font-bold text-neutral-950 dark:text-white">{marked.marker}</span>
            {marked.text ? ` ${marked.text}` : ''}
        </>
    );
}

function SectionSheet({ body, onChange, compact = false }: { body: string; onChange?: (body: string) => void; compact?: boolean }) {
    const lines = copiedLines(body);

    if (lines.length === 0) {
        return <p className="px-4 py-6 text-sm text-muted-foreground">No lines were copied from this area.</p>;
    }

    const edit = (index: number, value: string) => {
        if (!onChange) {
            return;
        }

        const next = lines.map((line, lineIndex) => lineIndex === index ? value : line);
        onChange(next.join('\n'));
    };

    return (
        <ul className={`list-none space-y-1 text-foreground ${compact ? 'max-h-40 overflow-auto px-2 py-2 text-xs' : 'max-h-80 overflow-auto px-3 py-3 text-sm'}`}>
            {lines.map((line, index) => (
                <li key={index}>
                    {onChange ? (
                        <input
                            value={line}
                            onChange={(event) => edit(index, event.target.value)}
                            className="w-full rounded-md border border-transparent bg-transparent px-1 py-0.5 hover:border-border focus:border-ring focus:bg-background focus:outline-none"
                        />
                    ) : <CopiedLine line={line} />}
                </li>
            ))}
        </ul>
    );
}

const scanStages = [
    { label: 'Opening the drawing', at: 4 },
    { label: 'Reading the pages', at: 8 },
    { label: 'Reading schedules', at: 74 },
    { label: 'Checking marks', at: 88 },
    { label: 'Saving the openings', at: 99 },
];

const sections = [
    { id: 'workspace', label: 'Scope' },
    { id: 'assemblies', label: 'Assemblies' },
    { id: 'review', label: 'Review' },
    { id: 'convert', label: 'Convert' },
    { id: 'history', label: 'History' },
] as const;

function inclusionStatus(status: OpeningInclusion['inclusion']): { label: string; className: string } {
    if (status === 'included') {
        return { label: 'Included', className: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' };
    }

    if (status === 'excluded') {
        return { label: 'Left out', className: 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-200' };
    }

    return { label: 'Not confirmed', className: 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200' };
}

function productDetail(item: OpeningInclusion, opening: TakeoffDetail['openings'][number], openingDetail: string): string {
    const own = [
        item.configuration_name ? `Configuration ${item.configuration_name}` : null,
        item.handing ? `Handing ${item.handing}` : null,
        item.frame_type ? `Frame ${item.frame_type}` : null,
        item.door_panel ? `Panel ${item.door_panel}` : null,
        item.finish ? `Finish ${item.finish}` : null,
        item.door_hinge ? `Hinge ${item.door_hinge}` : null,
        item.sound_seal ? `Seal ${item.sound_seal}` : null,
        item.vision_light ? `Vision ${item.vision_light}` : null,
        item.door_threshold ? `Threshold ${item.door_threshold}` : null,
    ].filter(Boolean).join(' · ');

    if (own) {
        return own;
    }

    return String(item.product_id ?? '') === String(opening.product_id ?? '') ? openingDetail : '';
}

function todayInputValue(): string {
    const date = new Date();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
}

function amountOf(value: string | null | undefined): number {
    const number = Number(String(value ?? '').replace(/[$,%\s]/g, ''));

    return Number.isFinite(number) ? number : 0;
}

function figuresFromProfit(cost: number, profitPercent: number): { selling: string; profit: string; margin: string } {
    const selling = cost * (1 + profitPercent / 100);
    const margin = selling > 0 ? ((selling - cost) / selling) * 100 : 0;

    return { selling: selling.toFixed(2), profit: profitPercent.toFixed(2), margin: margin.toFixed(2) };
}

function figuresFromMargin(cost: number, marginPercent: number): { selling: string; profit: string; margin: string } {
    const selling = marginPercent >= 100 ? cost : cost / (1 - marginPercent / 100);
    const profit = cost > 0 ? ((selling - cost) / cost) * 100 : 0;

    return { selling: selling.toFixed(2), profit: profit.toFixed(2), margin: marginPercent.toFixed(2) };
}

function OpeningProductTotals({ opening, takeoffUuid, editable }: { opening: TakeoffDetail['openings'][number]; takeoffUuid: string; editable: boolean }) {
    const estimate = opening.estimate;
    const cost = amountOf(estimate?.cost);
    const startingSelling = opening.price_override || estimate?.selling || '';
    const startingAmount = amountOf(startingSelling);
    const [selling, setSelling] = useState(startingSelling);
    const [profit, setProfit] = useState(cost > 0 ? (((startingAmount - cost) / cost) * 100).toFixed(2) : '0.00');
    const [margin, setMargin] = useState(startingAmount > 0 ? (((startingAmount - cost) / startingAmount) * 100).toFixed(2) : '0.00');
    const [reason, setReason] = useState(opening.price_override_reason ?? '');

    useEffect(() => {
        if (!estimate) {
            return;
        }

        const nextSelling = opening.price_override || estimate.selling || '';
        const nextAmount = amountOf(nextSelling);
        setSelling(nextSelling);
        setProfit(cost > 0 ? (((nextAmount - cost) / cost) * 100).toFixed(2) : '0.00');
        setMargin(nextAmount > 0 ? (((nextAmount - cost) / nextAmount) * 100).toFixed(2) : '0.00');
        setReason(opening.price_override_reason ?? '');
    }, [cost, estimate, opening.price_override, opening.price_override_reason]);

    if (!estimate) {
        return null;
    }

    const save = (nextSelling: string, nextReason: string) => {
        if (!editable) {
            return;
        }

        const sellingValue = amountOf(nextSelling).toFixed(2);
        const current = opening.price_override ? amountOf(opening.price_override).toFixed(2) : '';
        const calculated = amountOf(estimate.selling).toFixed(2);

        if (!opening.price_override && sellingValue === calculated && nextReason.trim() === '') {
            return;
        }

        if (opening.price_override && sellingValue === current && nextReason.trim() === (opening.price_override_reason ?? '').trim()) {
            return;
        }

        router.patch(route('admin.takeoffs.openings.update', [takeoffUuid, opening.id]), openingPayload({
            ...openingForm(opening, false),
            price_override: sellingValue,
            price_override_reason: nextReason.trim() || 'Adjusted in the products table',
        }, opening.updated_at, null), { preserveScroll: true });
    };

    const inputClass = 'h-7 w-full px-2 text-right text-xs';

    return (
        <tr className="bg-emerald-50/70 dark:bg-emerald-950/20">
            <td colSpan={2} className="px-2 py-1.5" onClick={(event) => event.stopPropagation()}>
                <div className="flex items-end justify-between gap-3">
                    <div>
                        <p className="text-[10px] font-medium uppercase tracking-wide text-muted-foreground">Cost</p>
                        <p className="text-sm font-semibold tabular-nums text-foreground">{money(estimate.cost)}</p>
                        <p className="mt-1 text-[10px] font-medium uppercase tracking-wide text-muted-foreground">Selling price</p>
                        <p className="text-sm font-semibold tabular-nums text-foreground">{money(amountOf(selling).toFixed(2))}</p>
                    </div>
                    <div className="grid w-40 shrink-0 gap-1">
                        <label className="grid gap-0.5">
                            <span className="text-[10px] font-medium uppercase tracking-wide text-muted-foreground">Profit</span>
                            <MaskedDecimalInput id={`opening-${opening.id}-profit`} className={inputClass} suffix="%" value={profit} disabled={!editable} onChange={(value) => {
                                const next = figuresFromProfit(cost, amountOf(value));
                                setProfit(value);
                                setSelling(next.selling);
                                setMargin(next.margin);
                            }} onBlur={() => save(figuresFromProfit(cost, amountOf(profit)).selling, reason)} />
                        </label>
                        <label className="grid gap-0.5">
                            <span className="text-[10px] font-medium uppercase tracking-wide text-muted-foreground">Margin</span>
                            <MaskedDecimalInput id={`opening-${opening.id}-margin`} className={inputClass} suffix="%" value={margin} disabled={!editable} onChange={(value) => {
                                const next = figuresFromMargin(cost, amountOf(value));
                                setMargin(value);
                                setSelling(next.selling);
                                setProfit(next.profit);
                            }} onBlur={() => save(figuresFromMargin(cost, amountOf(margin)).selling, reason)} />
                        </label>
                    </div>
                </div>
            </td>
        </tr>
    );
}

function OpeningProducts({ inclusions, opening, quotes, takeoffUuid, editable, showPricing }: { inclusions: OpeningInclusion[]; opening: TakeoffDetail['openings'][number]; quotes: SupplierQuote[]; takeoffUuid: string; editable: boolean; showPricing: boolean }) {
    const page = usePage<PageProps<{
        costProducts?: CatalogProduct[];
        priceStates?: { id: number; name: string; abbreviation: string | null; rate?: string | null }[];
    }>>();
    const catalog = page.props.costProducts ?? [];
    const priceStates = page.props.priceStates ?? [];
    const approved = quotes.find((quote) => (
        ((quote.opening_ids ?? []).includes(opening.id) || quote.opening_id === opening.id)
        && quote.opening_decisions?.[opening.id] === 'approved'
    ));
    const doorInfo = [
        opening.door_type ? `Configuration ${opening.door_type}` : null,
        opening.handing ? `Handing ${opening.handing}` : null,
        opening.frame_type ? `Frame ${opening.frame_type}` : null,
        opening.door_panel ? `Panel ${opening.door_panel}` : null,
        opening.finish ? `Finish ${opening.finish}` : null,
        opening.door_hinge ? `Hinge ${opening.door_hinge}` : null,
        opening.sound_seal ? `Seal ${opening.sound_seal}` : null,
        opening.vision_light ? `Vision ${opening.vision_light}` : null,
        opening.door_threshold ? `Threshold ${opening.door_threshold}` : null,
    ].filter(Boolean).join(' · ');
    const selected = approved
        ? inclusions.filter((item) => item.inclusion === 'included' && item.supplier_quotation_id === approved.id)
        : [];

    if (!approved) {
        return <span className="text-xs text-muted-foreground">Select a quote</span>;
    }

    if (selected.length === 0) {
        return <span className="text-xs text-muted-foreground">No products on this quote</span>;
    }

    const total = selected.reduce((sum, item) => {
        const amount = Number(String(item.unit_price ?? '').replace(/[$,\s]/g, ''));

        return sum + (Number.isFinite(amount) ? amount : 0);
    }, 0);
    const saveTax = (item: OpeningInclusion, taxStateId: string) => {
        if (!editable || item.product_id === null) {
            return;
        }

        const product = catalog.find((row) => row.id === item.product_id);
        const nextPrice = priceWithStateTax(product, item.unit_price ?? '', item.tax_state_id ? String(item.tax_state_id) : '', taxStateId, priceStates);

        router.patch(route('admin.takeoffs.openings.update', [takeoffUuid, opening.id]), {
            ...openingPayload(openingForm(opening, false), opening.updated_at, null),
            inclusions: [{
                product_id: item.product_id,
                door_configuration_id: item.door_configuration_id,
                handing: item.handing ?? '',
                frame_type: item.frame_type ?? '',
                door_panel: item.door_panel ?? '',
                finish: item.finish ?? '',
                door_hinge: item.door_hinge ?? '',
                sound_seal: item.sound_seal ?? '',
                vision_light: item.vision_light ?? '',
                door_threshold: item.door_threshold ?? '',
                tax_state_id: taxStateId ? Number(taxStateId) : null,
                supplier_quote_id: item.supplier_quote_id,
                supplier_quotation_id: item.supplier_quotation_id,
                supplier_name: item.supplier_name,
                unit_price: nextPrice,
                notes: item.notes ?? '',
                inclusion: item.inclusion,
            }],
        }, { preserveScroll: true });
    };

    return (
        <div className="rounded-md border border-border bg-background">
            <table className="w-full bg-background text-sm">
                <tbody>
                    {selected.map((item) => {
                        const status = inclusionStatus(item.inclusion);
                        const winner = item.inclusion === 'included' && item.supplier_quotation_id
                            ? [item.supplier_name, item.quote_number].filter(Boolean).join(' · ')
                            : '';

                        return (
                            <tr key={item.id} className="border-b border-border bg-background">
                                <td className="px-2.5 py-1.5 align-top">
                                    <div className="flex items-start justify-between gap-2">
                                        <p className="min-w-0 wrap-break-word font-medium text-foreground">{item.product_name || opening.product_name || 'Product removed'}</p>
                                        <span className={`shrink-0 rounded px-1.5 py-0.5 text-[10px] font-semibold ${status.className}`}>{status.label}</span>
                                    </div>
                                    {productDetail(item, opening, doorInfo) ? <p className="mt-0.5 wrap-break-word text-xs text-foreground">{productDetail(item, opening, doorInfo)}</p> : null}
                                    {winner ? <p className="mt-0.5 wrap-break-word text-xs text-foreground">{winner}</p> : null}
                                    {item.state_name ? <p className="mt-0.5 wrap-break-word text-xs text-muted-foreground">{item.state_name}</p> : null}
                                    {item.notes ? <p className="mt-0.5 wrap-break-word text-xs text-muted-foreground">{item.notes}</p> : null}
                                    <select
                                        className="mt-1 h-8 w-full min-w-[16rem] rounded-md border border-border bg-background px-2 text-xs leading-5"
                                        value={item.tax_state_id ? String(item.tax_state_id) : ''}
                                        disabled={!editable}
                                        onClick={(event) => event.stopPropagation()}
                                        onChange={(event) => saveTax(item, event.target.value)}
                                    >
                                        <option value="">Sales tax</option>
                                        {priceStates.map((state) => {
                                            const row = (catalog.find((product) => product.id === item.product_id)?.state_prices ?? []).find((price) => price.tax_state_id === state.id);
                                            const rate = row?.tax_rate || state.rate;
                                            const name = state.abbreviation ? `${state.abbreviation} — ${state.name}` : state.name;

                                            return <option key={state.id} value={state.id}>{rate ? `${name} · ${rate}%` : name}</option>;
                                        })}
                                    </select>
                                </td>
                                <td className="w-28 px-2 py-1.5 text-right align-top text-xs font-semibold tabular-nums text-foreground">{item.unit_price ? money(item.unit_price) : '—'}</td>
                            </tr>
                        );
                    })}
                    <tr className="border-t border-border bg-background">
                        <td className="px-2 py-1 text-right text-[10px] font-medium tracking-wide text-muted-foreground uppercase">Products</td>
                        <td className="w-28 px-2 py-1 text-right text-xs font-semibold tabular-nums text-foreground">{money(total.toFixed(2))}</td>
                    </tr>
                    {showPricing ? <OpeningProductTotals opening={opening} takeoffUuid={takeoffUuid} editable={editable} /> : null}
                </tbody>
            </table>
        </div>
    );
}

function OpeningQuotes({ quotes, openingId, takeoffUuid, editable }: { quotes: SupplierQuote[]; openingId: number; takeoffUuid: string; editable: boolean }) {
    const linked = quotes
        .filter((quote) => (quote.opening_ids ?? []).includes(openingId) || quote.opening_id === openingId)
        .sort((left, right) => (left.quote_number ?? '').localeCompare(right.quote_number ?? '', undefined, { numeric: true }));

    if (linked.length === 0) {
        return <span className="text-xs text-muted-foreground">No quote yet</span>;
    }

    return (
        <div className="flex min-w-44 flex-col gap-1" onClick={(event) => event.stopPropagation()}>
            {linked.map((quote) => {
                const decision = quote.opening_decisions?.[openingId] ?? 'pending';
                const label = [quote.supplier_name, quote.quote_number].filter(Boolean).join(' · ') || 'Quote';
                const items = [
                    ...(quote.products ?? []),
                    ...(quote.opening_lines ?? []).filter((line) => line.opening_id === openingId),
                ];
                const total = items.reduce((sum, line) => sum + (Number(line.unit_price ?? 0) || 0), 0);
                const tone = decision === 'approved'
                    ? 'border-emerald-600 bg-emerald-50 text-emerald-950 dark:border-emerald-700 dark:bg-emerald-950 dark:text-emerald-100'
                    : decision === 'disapproved'
                        ? 'border-red-300 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-100'
                        : 'border-border bg-background text-foreground';

                return (
                    <button
                        key={quote.id}
                        type="button"
                        disabled={!editable}
                        className={`rounded-md border px-2 py-1.5 text-left text-xs ${tone} disabled:cursor-default`}
                        onClick={() => router.post(route('admin.takeoffs.openings.quotation', [takeoffUuid, openingId]), {
                            supplier_quotation_id: quote.id,
                        }, { preserveScroll: true })}
                    >
                        <span className="flex items-center justify-between gap-2">
                            <span className="font-medium">{label}</span>
                            {decision === 'approved' ? <span className="shrink-0 rounded bg-emerald-600 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-white">Approved</span> : null}
                            {decision === 'disapproved' ? <span className="shrink-0 rounded bg-red-600 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-white">Disapproved</span> : null}
                        </span>
                        <span className="mt-0.5 block tabular-nums text-foreground">
                            {items.length} {items.length === 1 ? 'item' : 'items'} · {items.length === 0 ? '—' : money(total.toFixed(2))}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

function openingSpecs(opening: TakeoffDetail['openings'][number]): string {
    return [
        opening.building_name ? `Bldg ${opening.building_name}` : null,
        opening.door_type,
        opening.product_category,
        opening.frame_type ? `Frame ${opening.frame_type}` : null,
        [opening.frame_width, opening.frame_height, opening.frame_depth].filter(Boolean).join(' × ') || null,
        opening.scheduled_thickness ? `Thk ${opening.scheduled_thickness}` : null,
        opening.handing ? `Hand ${opening.handing}` : null,
        opening.hardware_set ? `Hardware ${opening.hardware_set}` : null,
        opening.finish,
        opening.glazing,
        opening.acoustic_requirement,
        opening.fire_requirement ? `Fire ${opening.fire_requirement}` : null,
    ].filter(Boolean).join(' · ') || '—';
}

export default function Show({ takeoff, templates, quotations, can, openingTypes = [], costProducts = [], alreadyExistsMessage = null, supplierQuotations = [], ndaUsers = [] }: Props) {
    const [existsNotice, setExistsNotice] = useState(alreadyExistsMessage);
    const countedOpeningId = usePage<PageProps>().props.flash?.counted_opening_id;

    useEffect(() => {
        setExistsNotice(alreadyExistsMessage);

        if (!alreadyExistsMessage) {
            return;
        }

        const timer = window.setTimeout(() => setExistsNotice(null), 8_000);

        return () => window.clearTimeout(timer);
    }, [alreadyExistsMessage]);
    const [section, setSection] = useState<(typeof sections)[number]['id']>('workspace');
    const [scanOpen, setScanOpen] = useState(false);
    const [analysisOpen, setAnalysisOpen] = useState(false);
    const [readerOpen, setReaderOpen] = useState(false);
    const [crossOpen, setCrossOpen] = useState(false);
    const [scanning, setScanning] = useState(false);
    const [scanPercent, setScanPercent] = useState(0);
    const [scanLabel, setScanLabel] = useState('Opening the drawing');
    const [scanError, setScanError] = useState<string | null>(null);
    const [copyOpen, setCopyOpen] = useState(false);
    const [copyReading, setCopyReading] = useState(false);
    const [copyPercent, setCopyPercent] = useState(0);
    const [copyLabel, setCopyLabel] = useState('Opening the marked area');
    const [copyTitle, setCopyTitle] = useState('');
    const [copyBody, setCopyBody] = useState('');
    const [copyError, setCopyError] = useState<string | null>(null);
    const [copyRegion, setCopyRegion] = useState<{ documentId: number; page: number; x: number; y: number; x2: number; y2: number } | null>(null);
    const [editingSectionId, setEditingSectionId] = useState<number | null>(null);
    const [copiedKey, setCopiedKey] = useState<string | null>(null);
    const [clipboardNote, setClipboardNote] = useState<string | null>(null);
    const [viewingSection, setViewingSection] = useState<TakeoffSheetSection | null>(null);
    const [selectedSectionId, setSelectedSectionId] = useState<number | null>(null);
    const [openingsDragOpen, setOpeningsDragOpen] = useState(false);
    const [openingsDragReading, setOpeningsDragReading] = useState(false);
    const [openingsDragPercent, setOpeningsDragPercent] = useState(0);
    const [openingsDragLabel, setOpeningsDragLabel] = useState('Reading the marked area');
    const [openingsDragError, setOpeningsDragError] = useState<string | null>(null);
    const [openingsBox, setOpeningsBox] = useState<{ documentId: number; page: number; x: number; y: number; x2: number; y2: number; openingType: string } | null>(null);
    const [openingsNaming, setOpeningsNaming] = useState(false);
    const [openingTypeName, setOpeningTypeName] = useState('');
    const [openingTypeId, setOpeningTypeId] = useState('');
    const [openingsFound, setOpeningsFound] = useState<{ id?: number; tag: string; callout?: string | null; opening_type: string; quantity: string; width: string | null; height: string | null; location: string | null }[]>([]);
    const [selectedOpeningIds, setSelectedOpeningIds] = useState<number[]>([]);
    const [savedSectionId, setSavedSectionId] = useState<number | null>(null);
    const [savedMarkupId, setSavedMarkupId] = useState<number | null>(null);
    const [selectionRemoval, setSelectionRemoval] = useState<{ markupId: number | null; openingIds: number[] } | null>(null);
    const [copyRemovalId, setCopyRemovalId] = useState<number | null>(null);
    const [selectedOpeningId, setSelectedOpeningId] = useState<number | null>(null);
    const [selectedDocumentId, setSelectedDocumentId] = useState<number | null>(() => {
        try {
            const saved = Number(localStorage.getItem(`gateway.takeoff-drawing.${takeoff.uuid}`));

            if (takeoff.documents.some((item) => item.id === saved)) {
                return saved;
            }
        } catch {
            // Keep the first drawing when stored choices cannot be read.
        }

        return takeoff.documents[0]?.id ?? null;
    });

    useEffect(() => {
        if (!selectedDocumentId) {
            return;
        }

        try {
            localStorage.setItem(`gateway.takeoff-drawing.${takeoff.uuid}`, String(selectedDocumentId));
        } catch {
            // The drawing still stays selected for this visit.
        }
    }, [selectedDocumentId, takeoff.uuid]);
    const [sheetPage, setSheetPage] = useState(1);
    const [markCategories, setMarkCategories] = useState<string[]>(['Doors', 'Windows']);
    const sheetScan = useDrawingScan();

    useEffect(() => () => {
        sheetScan.reset();
    }, [sheetPage, selectedDocumentId, sheetScan.reset]);
    const [uploadingPdf, setUploadingPdf] = useState(false);
    const [uploadError, setUploadError] = useState<string | null>(null);
    const [replaceOpen, setReplaceOpen] = useState(false);
    const [replaceNotice, setReplaceNotice] = useState<string | null>(null);
    const replaceFileRef = useRef<HTMLInputElement>(null);
    const replaceConfirmed = useRef(false);
    const [countTool, setCountTool] = useState<CountTool>(() => savedCountTool());
    const [activeProposal, setActiveProposal] = useState<OpeningProposal | null>(null);

    useEffect(() => {
        if (activeProposal && activeProposal.document_id !== selectedDocumentId) {
            setSelectedDocumentId(activeProposal.document_id);
        }
    }, [activeProposal, selectedDocumentId]);

    const undoKey = `gateway.takeoff-undo.${takeoff.uuid}`;
    const [undoIds, setUndoIds] = useState<number[]>(() => {
        try {
            const parsed = JSON.parse(sessionStorage.getItem(undoKey) ?? '[]') as unknown;

            return Array.isArray(parsed) ? parsed.filter((id): id is number => typeof id === 'number') : [];
        } catch {
            return [];
        }
    });
    const documentIds = useRef(takeoff.documents.map((document) => document.id));
    const [paletteView, setPaletteView] = useState<'drawing' | 'inspector'>('drawing');
    const [creating, setCreating] = useState(false);
    const [newOpeningErrors, setNewOpeningErrors] = useState<Record<string, string>>({});

    useEffect(() => {
        if (selectedOpeningId || creating) {
            setPaletteView('inspector');
        }
    }, [selectedOpeningId, creating]);
    const [pendingMarker, setPendingMarker] = useState<PdfPoint | null>(null);
    const [drafts, setDrafts] = useState<Record<string, OpeningForm>>({});
    const [query, setQuery] = useState('');
    const [category, setCategory] = useState('');
    const [editingOpeningId, setEditingOpeningId] = useState<number | null>(null);
    const [rowForm, setRowForm] = useState<OpeningForm | null>(null);
    const [rowErrors, setRowErrors] = useState<Record<string, string>>({});
    const [rowSaving, setRowSaving] = useState(false);
    const catalogPage = usePage<PageProps<{ openingCategories?: { id: number | null; name: string }[] }>>();
    const categoryNames = useMemo(() => {
        const names = new Map<string, string>();
        const add = (value: string | null | undefined) => {
            const name = (value ?? '').trim();
            const key = name.toLowerCase();

            if (name !== '' && !names.has(key)) {
                names.set(key, name);
            }
        };

        (catalogPage.props.openingCategories ?? []).forEach((item) => add(item.name));
        takeoff.openings.forEach((opening) => add(opening.product_category));

        return [...names.values()].sort((left, right) => left.localeCompare(right, undefined, { sensitivity: 'base' }));
    }, [catalogPage.props.openingCategories, takeoff.openings]);
    const [location, setLocation] = useState('');
    const [scope, setScope] = useState('');
    const [review, setReview] = useState('');
    const [groupName, setGroupName] = useState('Assembly');
    const [checked, setChecked] = useState<number[]>([]);
    const [quotationId, setQuotationId] = useState(quotations[0] ? String(quotations[0].id) : '');
    const [lines, setLines] = useState<ConversionLine[]>([]);
    const [chosen, setChosen] = useState<string[]>([]);
    const [replace, setReplace] = useState(false);
    const [previewError, setPreviewError] = useState('');
    const [importFile, setImportFile] = useState<File | null>(null);
    const [duplicateMode, setDuplicateMode] = useState<'reject' | 'flag'>('reject');
    const [importPreview, setImportPreview] = useState<{ errors: { row: number; messages: string[] }[]; duplicates: string[]; rows: unknown[] } | null>(null);
    const currentUserName = catalogPage.props.auth.user.name;
    const startingRevisions: TakeoffRevisionDraft[] = (takeoff.revisions ?? []).length > 0
        ? takeoff.revisions
        : [{
            id: null,
            number: String(takeoff.revision_number ?? 1),
            status: takeoff.status,
            revised_by: currentUserName,
            notes: '',
            revised_on: todayInputValue(),
        }];
    const [revisionFocus, setRevisionFocus] = useState<number | null>(null);
    const details = useForm({
        title: takeoff.title,
        revision_number: String(takeoff.revision_number ?? 1),
        revision_label: takeoff.revision_label ?? '',
        revisions: startingRevisions,
        notes: takeoff.notes ?? '',
        status: takeoff.status,
        pricing_method: takeoff.pricing_method,
        markup_percent: takeoff.markup_percent ?? '',
        margin_percent: takeoff.margin_percent ?? '',
        install_pricing_method: takeoff.install_pricing_method ?? 'markup',
        install_markup_percent: takeoff.install_markup_percent ?? '',
        install_margin_percent: takeoff.install_margin_percent ?? '',
        transaction_fee_applicable: takeoff.transaction_fee_applicable ?? false,
        ...emptyNda(),
        is_nda: Boolean(takeoff.nda ?? takeoff.is_nda),
        nda_signed_at: ndaDate(takeoff.nda_signed_at),
        nda_expires_at: ndaDate(takeoff.nda_expires_at),
        nda_notes: takeoff.nda_notes ?? '',
        nda_user_ids: takeoff.nda_user_ids ?? [],
    });
    const selected = takeoff.openings.find((opening) => opening.id === selectedOpeningId) ?? null;
    const unsavedCount = Object.keys(drafts).length;
    const rememberDraft = useCallback((key: string, form: OpeningForm | null) => {
        if (key === 'new' && form && (form.is_bulk || form.tag.trim() !== '')) {
            setNewOpeningErrors((current) => {
                if (!current.tag) {
                    return current;
                }

                const next = { ...current };
                delete next.tag;

                return next;
            });
        }

        setDrafts((current) => {
            if (form === null) {
                if (!(key in current)) {
                    return current;
                }

                const next = { ...current };
                delete next[key];

                return next;
            }

            return { ...current, [key]: form };
        });
    }, []);

    useEffect(() => {
        if (unsavedCount === 0) {
            return;
        }

        const warn = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };

        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [unsavedCount]);

    useEffect(() => {
        if (!countedOpeningId) {
            return;
        }

        const opening = takeoff.openings.find((item) => item.id === Number(countedOpeningId));

        if (!opening) {
            return;
        }

        setSelectedOpeningId(opening.id);
        setCreating(false);
        setPaletteView('inspector');
        setSection('workspace');
        setUndoIds((current) => {
            if (current.at(-1) === opening.id) {
                return current;
            }

            const next = [...current, opening.id].slice(-30);

            try {
                sessionStorage.setItem(undoKey, JSON.stringify(next));
            } catch {
                // Undo still works until the page is closed.
            }

            return next;
        });
    }, [countedOpeningId, takeoff.openings, undoKey]);

    useEffect(() => {
        const ids = takeoff.documents.map((document) => document.id);
        const added = ids.find((id) => !documentIds.current.includes(id));
        documentIds.current = ids;

        if (added) {
            setSelectedDocumentId(added);
        }
    }, [takeoff.documents]);

    const uploadPdf = (file: File, replace = false) => {
        const data = new FormData();
        data.append('file', file);
        data.append('document_type', 'drawing');

        if (replace) {
            data.append('replace', '1');
        }

        setUploadError(null);
        setReplaceNotice(null);
        setUploadingPdf(true);
        router.post(route('admin.takeoffs.documents.store', takeoff.uuid), data, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                if (!replace) {
                    return;
                }

                sheetScan.reset();
                setReaderOpen(false);
                setSelectedOpeningId(null);
                setSelectedOpeningIds([]);
                setSelectedSectionId(null);
                setActiveProposal(null);
                setViewingSection(null);
                setCreating(false);
                setPaletteView('drawing');
                setPendingMarker(null);
                setDrafts({});
                setQuery('');
                setCategory('');
                setLocation('');
                setScope('');
                setReview('');
                setEditingOpeningId(null);
                setRowForm(null);
                setRowErrors({});
                setNewOpeningErrors({});
                setUndoIds([]);
                clearOpeningSelection();

                try {
                    sessionStorage.removeItem(undoKey);
                } catch {
                    // The cleared list still comes back from the server.
                }
            },
            onError: (errors) => setUploadError(errors.file ?? 'The PDF could not be uploaded.'),
            onFinish: () => setUploadingPdf(false),
        });
    };

    const closeReplaceDialog = () => {
        replaceConfirmed.current = true;
        setReplaceOpen(false);
    };

    const chooseReplacementPdf = () => {
        const input = replaceFileRef.current;

        if (!input) {
            setReplaceNotice('The file picker could not be opened. The current drawing was kept.');
            closeReplaceDialog();

            return;
        }

        setReplaceNotice(null);
        setUploadError(null);
        input.click();
    };

    const keepCurrentDrawing = () => {
        setReplaceOpen(false);
        setReplaceNotice('The current drawing was kept.');
    };

    const replacementChosen = (file: File | null) => {
        if (!file) {
            setReplaceNotice('No file was chosen. The current drawing was kept.');
            closeReplaceDialog();

            return;
        }

        const pdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');

        if (!pdf) {
            setReplaceNotice('Choose a PDF file. The current drawing was kept.');
            closeReplaceDialog();

            return;
        }

        closeReplaceDialog();
        uploadPdf(file, true);
    };

    const lineByOpening = useMemo(
        () => new Map(takeoff.openings.map((opening, index) => [opening.id, index + 1])),
        [takeoff.openings],
    );
    const filtered = useMemo(() => takeoff.openings.filter((opening) => {
        const haystack = `${opening.tag ?? ''} ${opening.label}`.toLowerCase();

        if (query && !haystack.includes(query.toLowerCase())) {
            return false;
        }

        if (category && (opening.product_category ?? '').toLowerCase() !== category.toLowerCase()) {
            return false;
        }

        if (location && (opening.location ?? '') !== location) {
            return false;
        }

        if (scope && opening.scope !== scope) {
            return false;
        }

        if (review === 'flagged' && opening.flags.length === 0) {
            return false;
        }

        if (review === 'clear' && opening.flags.length > 0) {
            return false;
        }

        return !review || review === 'flagged' || review === 'clear' || opening.disposition === review;
    }), [takeoff.openings, query, category, location, scope, review]);
    const openingTotals = useMemo(() => {
        const amount = (value: string | number | null | undefined) => {
            const parsed = Number(String(value ?? '').replace(/,/g, ''));

            return Number.isFinite(parsed) ? parsed : 0;
        };
        const format = (value: number) => value.toLocaleString('en-US', { maximumFractionDigits: 2 });
        let doors = 0;
        let windows = 0;
        let all = 0;

        filtered.forEach((opening) => {
            const draft = drafts[String(opening.id)];
            const kind = (draft?.opening_type ?? opening.opening_type ?? '').trim().toLowerCase();
            const quantity = amount(draft?.quantity ?? opening.quantity);

            all += quantity;

            if (kind.includes('window')) {
                windows += quantity;
            } else if (kind.includes('door')) {
                doors += quantity;
            }
        });

        return {
            doors: format(doors),
            windows: format(windows),
            total: format(all),
            openings: String(filtered.length),
        };
    }, [drafts, filtered]);
    const doorPricesByState = useMemo(() => {
        const groups = new Map<string, number>();

        filtered.forEach((opening) => {
            const draft = drafts[String(opening.id)];
            const kind = (draft?.opening_type ?? opening.opening_type ?? '').trim().toLowerCase();

            if (kind.includes('window') || !kind.includes('door')) {
                return;
            }

            const quantity = Number(String(draft?.quantity ?? opening.quantity ?? '').replace(/,/g, ''));
            const doors = Number.isFinite(quantity) ? quantity : 0;

            (opening.inclusions ?? []).forEach((item) => {
                if (item.inclusion === 'excluded' || item.unit_price === null || item.unit_price === '') {
                    return;
                }

                const price = Number(String(item.unit_price).replace(/,/g, ''));

                if (!Number.isFinite(price)) {
                    return;
                }

                const state = item.state_name || 'No state';
                groups.set(state, (groups.get(state) ?? 0) + (price * doors));
            });
        });

        return [...groups.entries()]
            .map(([state, total]) => ({ state, total }))
            .sort((left, right) => left.state.localeCompare(right.state));
    }, [drafts, filtered]);

    const openOpening = (id: number) => {
        const opening = takeoff.openings.find((item) => item.id === id);

        setSelectedOpeningId(id);
        setCreating(false);
        setPaletteView('inspector');
        const marker = opening?.markers[0];

        if (marker) {
            setSelectedDocumentId(marker.document_id);
        }
    };

    const countOpening = (point: PdfPoint, tool: 'door' | 'window', box?: { x: number; y: number; x2: number; y2: number }) => {
        if (!can.update || takeoff.status === 'archived') {
            return;
        }

        router.post(route('admin.takeoffs.counts.store', takeoff.uuid), {
            opening_type: tool,
            document_id: point.documentId,
            page: point.page,
            x: box?.x ?? point.x,
            y: box?.y ?? point.y,
            ...(box ? { x2: box.x2, y2: box.y2 } : {}),
        }, { preserveScroll: true });
    };

    const undoLastCount = () => {
        const openingId = undoIds.at(-1);

        if (!openingId) {
            return;
        }

        const next = undoIds.slice(0, -1);
        setUndoIds(next);

        try {
            sessionStorage.setItem(undoKey, JSON.stringify(next));
        } catch {
            // The count is still removed for this visit.
        }

        if (selectedOpeningId === openingId) {
            setSelectedOpeningId(null);
        }

        router.delete(route('admin.takeoffs.openings.destroy', [takeoff.uuid, openingId]), { preserveScroll: true });
    };

    const saveMarkDetails = (openingId: number, details: { opening_type: string; width: string; height: string; notes: string; callout: string | null }) => {
        const opening = takeoff.openings.find((item) => item.id === openingId);

        if (!opening) {
            return;
        }

        const calloutChanged = (opening.callout?.trim() || null) !== details.callout;

        router.patch(route('admin.takeoffs.openings.update', [takeoff.uuid, opening.id]), openingPayload({
            ...openingForm(opening, false),
            opening_type: details.opening_type,
            width: details.width,
            height: details.height,
            notes: details.notes,
        }, opening.updated_at, null), {
            preserveScroll: true,
            onSuccess: () => {
                if (!calloutChanged) {
                    return;
                }

                router.patch(route('admin.takeoffs.openings.callout', [takeoff.uuid, opening.id]), {
                    callout: details.callout,
                }, { preserveScroll: true });
            },
        });
    };

    const copyAbort = useRef<AbortController | null>(null);
    const csrf = () => decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');

    const reloadDrawing = async () => {
        if (!selectedDocumentId || scanning) {
            return;
        }

        const token = crypto.randomUUID();
        const seen = { current: 0 };
        setScanning(true);
        setScanOpen(true);
        setScanError(null);
        setScanPercent(0);
        setScanLabel('Opening the drawing');

        const apply = (percent: number, label: string) => {
            if (percent < seen.current) {
                return;
            }

            seen.current = percent;
            setScanPercent(percent);
            setScanLabel(label || 'Reading the drawing');
        };

        try {
            const response = await fetch(route('admin.takeoffs.documents.scan', [takeoff.uuid, selectedDocumentId]), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'text/event-stream',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({ progress: token }),
            });

            if (!response.ok || !response.body) {
                const body = await response.json().catch(() => ({ message: 'The drawing could not be read.' })) as { message?: string };
                setScanError(body.message || 'The drawing could not be read.');

                return;
            }

            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            let message = 'Drawing scanned.';
            let failed = false;
            const readEvents = (block: string) => {
                block.split('\n\n').forEach((part) => {
                    const line = part.split('\n').find((item) => item.startsWith('data: '));

                    if (!line) {
                        return;
                    }

                    try {
                        const event = JSON.parse(line.slice(6)) as { percent?: number; label?: string; message?: string; error?: boolean };
                        apply(event.percent ?? seen.current, event.label || 'Reading the drawing');

                        if (event.message) {
                            message = event.message;
                        }

                        if (event.error) {
                            failed = true;
                        }
                    } catch {
                        // A split chunk is completed by the next read.
                    }
                });
            };

            while (true) {
                const chunk = await reader.read();

                if (chunk.done) {
                    break;
                }

                buffer += decoder.decode(chunk.value, { stream: true });
                const parts = buffer.split('\n\n');
                buffer = parts.pop() ?? '';
                readEvents(parts.join('\n\n'));
            }

            readEvents(buffer);

            if (failed || seen.current < 100) {
                setScanError(failed ? message : 'The drawing read stopped before it finished.');

                return;
            }

            apply(100, message);
            router.reload({ preserveScroll: true });
        } catch {
            setScanError('The drawing could not be read.');
        } finally {
            setScanning(false);
        }
    };

    const copyText = async (text: string, key: string) => {
        try {
            await navigator.clipboard.writeText(text);
            setCopiedKey(key);
            setClipboardNote(null);
            window.setTimeout(() => setCopiedKey((current) => (current === key ? null : current)), 1600);
        } catch {
            setClipboardNote('The browser blocked the copy. Select the text and copy it.');
        }
    };

    const discardSelection = () => {
        copyAbort.current?.abort();
        copyAbort.current = null;
        const removing = editingSectionId;
        setCopyOpen(false);
        setCopyReading(false);
        setCopyRegion(null);
        setEditingSectionId(null);

        if (removing) {
            router.delete(route('admin.takeoffs.sections.destroy', [takeoff.uuid, removing]), { preserveScroll: true });
        }
    };

    const readRegion = async (region: { documentId: number; page: number; x: number; y: number; x2: number; y2: number }) => {
        copyAbort.current?.abort();
        const controller = new AbortController();
        copyAbort.current = controller;
        const seen = { current: 0 };
        setCopyRegion(region);
        setEditingSectionId(null);
        setCopyOpen(true);
        setCopyReading(true);
        setCopyError(null);
        setClipboardNote(null);
        setCopyPercent(0);
        setCopyLabel('Opening the marked area');
        setCopyTitle('');
        setCopyBody('');

        const apply = (percent: number, label: string) => {
            if (percent < seen.current) {
                return;
            }

            seen.current = percent;
            setCopyPercent(percent);
            setCopyLabel(label || 'Reading the marked area');
        };

        try {
            const response = await fetch(route('admin.takeoffs.sections.read', takeoff.uuid), {
                method: 'POST',
                credentials: 'same-origin',
                signal: controller.signal,
                headers: {
                    Accept: 'text/event-stream',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({
                    document_id: region.documentId,
                    page: region.page,
                    x: region.x,
                    y: region.y,
                    x2: region.x2,
                    y2: region.y2,
                }),
            });

            if (!response.ok || !response.body) {
                const body = await response.json().catch(() => ({ message: 'That part of the drawing could not be read.' })) as { message?: string };
                setCopyError(body.message || 'That part of the drawing could not be read.');

                return;
            }

            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            let title = '';
            let copied = '';
            let failed = false;
            let message = 'That part of the drawing could not be read.';
            const readEvents = (block: string) => {
                block.split('\n\n').forEach((part) => {
                    const line = part.split('\n').find((item) => item.startsWith('data: '));

                    if (!line) {
                        return;
                    }

                    try {
                        const event = JSON.parse(line.slice(6)) as { percent?: number; label?: string; title?: string; body?: string; message?: string; error?: boolean };
                        apply(event.percent ?? seen.current, event.label || 'Reading the marked area');

                        if (event.title) {
                            title = event.title;
                        }

                        if (event.body) {
                            copied = event.body;
                        }

                        if (event.message) {
                            message = event.message;
                        }

                        if (event.error) {
                            failed = true;
                        }
                    } catch {
                        // A split chunk is completed by the next read.
                    }
                });
            };

            while (true) {
                const chunk = await reader.read();

                if (chunk.done) {
                    break;
                }

                buffer += decoder.decode(chunk.value, { stream: true });
                const parts = buffer.split('\n\n');
                buffer = parts.pop() ?? '';
                readEvents(parts.join('\n\n'));
            }

            readEvents(buffer);

            if (failed || !copied) {
                setCopyError(message);

                return;
            }

            apply(100, 'Section ready');
            setCopyTitle(title || 'Copied section');
            setCopyBody(copied);
        } catch (error) {
            if (error instanceof DOMException && error.name === 'AbortError') {
                return;
            }

            setCopyError('That part of the drawing could not be read.');
        } finally {
            if (copyAbort.current === controller) {
                setCopyReading(false);
            }
        }
    };

    const normalizeOpeningType = (value: string) => {
        const trimmed = value.trim();
        const lower = trimmed.toLowerCase();

        if (lower === 'door' || lower === 'doors') {
            return 'door';
        }

        if (lower === 'window' || lower === 'windows') {
            return 'window';
        }

        return trimmed;
    };

    const beginOpeningSelection = (region: { documentId: number; page: number; x: number; y: number; x2: number; y2: number }) => {
        copyAbort.current?.abort();
        setOpeningsBox({ ...region, openingType: '' });
        setOpeningTypeName('');
        setOpeningTypeId('');
        setOpeningsFound([]);
        setSelectedOpeningIds([]);
        setOpeningsDragError(null);
        setOpeningsDragReading(false);
        setOpeningsNaming(true);
        setOpeningsDragOpen(true);
        setOpeningsDragPercent(0);
        const wholePage = region.x === 0 && region.y === 0 && region.x2 === 1 && region.y2 === 1;
        setOpeningsDragLabel(wholePage ? 'Name the openings on this page.' : 'Name the openings in this selection.');
    };

    const readOpenings = async (region: { documentId: number; page: number; x: number; y: number; x2: number; y2: number }, openingType: string) => {
        copyAbort.current?.abort();
        const controller = new AbortController();
        copyAbort.current = controller;
        const seen = { current: 0 };
        const named = openingType === 'window' ? 'Window' : openingType === 'door' ? 'Door' : openingType;
        setOpeningsBox({ ...region, openingType });
        setOpeningsNaming(false);
        setOpeningsFound([]);
        setSelectedOpeningIds([]);
        setOpeningsDragOpen(true);
        setOpeningsDragReading(true);
        setOpeningsDragError(null);
        setOpeningsDragPercent(0);
        const wholePage = region.x === 0 && region.y === 0 && region.x2 === 1 && region.y2 === 1;
        setOpeningsDragLabel(wholePage ? `Reading the ${named.toLowerCase()}s on this page` : `Reading the ${named.toLowerCase()} selection`);

        const apply = (percent: number, label: string) => {
            if (percent < seen.current) {
                return;
            }

            seen.current = percent;
            setOpeningsDragPercent(percent);
            setOpeningsDragLabel(label || `Reading the ${named.toLowerCase()}s`);
        };

        try {
            const response = await fetch(route('admin.takeoffs.sections.read', takeoff.uuid), {
                method: 'POST',
                credentials: 'same-origin',
                signal: controller.signal,
                headers: {
                    Accept: 'text/event-stream',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({
                    document_id: region.documentId,
                    page: region.page,
                    x: region.x,
                    y: region.y,
                    x2: region.x2,
                    y2: region.y2,
                }),
            });

            if (!response.ok || !response.body) {
                const body = await response.json().catch(() => ({ message: 'That part of the drawing could not be read.' })) as { message?: string };
                setOpeningsDragError(body.message || 'That part of the drawing could not be read.');
                setOpeningsDragReading(false);

                return;
            }

            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            let title = '';
            let copied = '';
            let failed = false;
            let message = 'That part of the drawing could not be read.';
            const readEvents = (block: string) => {
                block.split('\n\n').forEach((part) => {
                    const line = part.split('\n').find((item) => item.startsWith('data: '));

                    if (!line) {
                        return;
                    }

                    try {
                        const event = JSON.parse(line.slice(6)) as { percent?: number; label?: string; title?: string; body?: string; message?: string; error?: boolean };
                        apply(event.percent ?? seen.current, event.label || 'Reading the marked area');

                        if (event.title) {
                            title = event.title;
                        }

                        if (event.body) {
                            copied = event.body;
                        }

                        if (event.message) {
                            message = event.message;
                        }

                        if (event.error) {
                            failed = true;
                        }
                    } catch {
                        // A split chunk is completed by the next read.
                    }
                });
            };

            while (true) {
                const chunk = await reader.read();

                if (chunk.done) {
                    break;
                }

                buffer += decoder.decode(chunk.value, { stream: true });
                const parts = buffer.split('\n\n');
                buffer = parts.pop() ?? '';
                readEvents(parts.join('\n\n'));
            }

            readEvents(buffer);

            if (failed || !copied) {
                setOpeningsDragError(message);
                setOpeningsDragReading(false);

                return;
            }

            apply(100, `Adding the ${named.toLowerCase()}s to the list`);
            router.post(route('admin.takeoffs.openings.from-text', takeoff.uuid), {
                document_id: region.documentId,
                page: region.page,
                opening_type: openingType,
                title: title || named,
                body: copied,
                x: region.x,
                y: region.y,
                x2: region.x2,
                y2: region.y2,
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    const flash = (page.props.flash ?? {}) as {
                        success?: string | null;
                        error?: string | null;
                        created_section_id?: number | null;
                        created_openings?: { id?: number; tag: string; callout?: string | null; opening_type: string; quantity: string; width: string | null; height: string | null; location: string | null }[];
                        created_markup_id?: number | null;
                    };
                    const created = flash.created_openings ?? [];
                    setOpeningsDragReading(false);
                    setSavedSectionId(typeof flash.created_section_id === 'number' ? flash.created_section_id : null);
                    setSavedMarkupId(typeof flash.created_markup_id === 'number' ? flash.created_markup_id : null);
                    setOpeningsBox(null);

                    if (flash.error) {
                        setOpeningsFound([]);
                        setSelectedOpeningIds([]);
                        setOpeningsDragError(flash.error);

                        return;
                    }

                    setOpeningsDragError(null);
                    setOpeningsDragLabel(flash.success || `${named} openings were added to the list.`);
                    setOpeningsFound(created);
                    setSelectedOpeningIds(created.map((item) => item.id).filter((id): id is number => typeof id === 'number' && id > 0));
                    window.setTimeout(() => window.document.getElementById('takeoff-openings')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }), 200);
                },
                onError: () => {
                    setOpeningsDragReading(false);
                    setOpeningsFound([]);
                    setOpeningsDragError(`This ${named.toLowerCase()} selection cannot be created.`);
                },
            });
        } catch (error) {
            if (error instanceof DOMException && error.name === 'AbortError') {
                return;
            }

            setOpeningsDragError('That part of the drawing could not be read.');
            setOpeningsDragReading(false);
        }
    };

    const clearOpeningSelection = () => {
        copyAbort.current?.abort();
        setOpeningsBox(null);
        setOpeningsFound([]);
        setSelectedOpeningIds([]);
        setSavedSectionId(null);
        setSavedMarkupId(null);
        setSelectionRemoval(null);
        setOpeningsNaming(false);
        setOpeningTypeName('');
        setOpeningTypeId('');
        setOpeningsDragOpen(false);
        setOpeningsDragError(null);
    };

    const confirmOpeningType = () => {
        const type = normalizeOpeningType(openingTypeName);

        if (!type || !openingsBox) {
            return;
        }

        void readOpenings(openingsBox, type);
    };

    const askToRemoveSelection = () => {
        if (selectedOpeningIds.length === 0 && savedMarkupId === null) {
            clearOpeningSelection();

            return;
        }

        setSelectionRemoval({
            markupId: savedMarkupId,
            openingIds: selectedOpeningIds,
        });
    };

    const removeSelection = () => {
        const request = selectionRemoval;

        if (!request) {
            return;
        }

        setSelectionRemoval(null);

        if (request.markupId) {
            router.delete(route('admin.takeoffs.markups.destroy', [takeoff.uuid, request.markupId]), {
                data: { opening_ids: request.openingIds },
                preserveScroll: true,
                preserveState: false,
                onSuccess: () => clearOpeningSelection(),
            });

            return;
        }

        if (request.openingIds.length === 0) {
            clearOpeningSelection();

            return;
        }

        router.post(route('admin.takeoffs.openings.forget', takeoff.uuid), { ids: request.openingIds, section_id: savedSectionId }, {
            preserveScroll: true,
            onSuccess: () => clearOpeningSelection(),
        });
    };

    const saveSection = () => {
        const title = copyTitle.trim();
        const body = copyBody.trim();

        if (!title || !body) {
            return;
        }

        void copyText(body, 'draft');

        if (editingSectionId) {
            router.patch(route('admin.takeoffs.sections.update', [takeoff.uuid, editingSectionId]), { title, body }, {
                preserveScroll: true,
                onSuccess: () => setCopyOpen(false),
            });

            return;
        }

        if (!copyRegion) {
            return;
        }

        router.post(route('admin.takeoffs.sections.store', takeoff.uuid), {
            document_id: copyRegion.documentId,
            page: copyRegion.page,
            title,
            body,
            x: copyRegion.x,
            y: copyRegion.y,
            x2: copyRegion.x2,
            y2: copyRegion.y2,
        }, {
            preserveScroll: true,
            onSuccess: () => setCopyOpen(false),
        });
    };

    const loadPreview = async () => {
        setPreviewError('');
        const body = new FormData();
        body.append('quotation_id', quotationId);
        const response = await fetch(route('admin.takeoffs.convert.preview', takeoff.uuid), {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body,
        });
        const payload = await response.json();

        if (!response.ok) {
            setPreviewError(payload?.errors?.quotation_id?.[0] ?? payload?.message ?? 'The preview could not be loaded.');
            setLines([]);

            return;
        }

        setLines(payload.lines ?? []);
        setChosen([]);
    };

    const previewImport = async (event: FormEvent) => {
        event.preventDefault();

        if (!importFile) {
            return;
        }

        const body = new FormData();
        body.append('file', importFile);
        const response = await fetch(route('admin.takeoffs.import.preview', takeoff.uuid), {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body,
        });
        setImportPreview(await response.json());
    };

    const applyRevisions = (revisions: TakeoffRevisionDraft[]) => {
        const latest = revisions.at(-1);

        details.setData({
            ...details.data,
            revisions,
            status: latest?.status ?? details.data.status,
            revision_number: latest?.number || details.data.revision_number,
        });
    };

    const saveDetails = (event: FormEvent) => {
        event.preventDefault();
        const activeKey = creating ? 'new' : selectedOpeningId ? String(selectedOpeningId) : '';
        const openings = Object.fromEntries(Object.entries(drafts).map(([key, form]) => {
            const opening = takeoff.openings.find((item) => String(item.id) === key) ?? null;

            return [key, openingPayload(form, opening?.updated_at ?? null, key === activeKey ? pendingMarker : null)];
        }));

        details.transform((data) => {
            const next: Record<string, unknown> = {
                ...data,
                ...(can.viewOpenings && Object.keys(openings).length > 0 ? { openings } : {}),
            };

            if (!can.viewRevisions) {
                delete next.revisions;
                delete next.revision_number;
                delete next.revision_label;
            }

            if (!can.viewPricingMethod) {
                delete next.pricing_method;
                delete next.markup_percent;
                delete next.margin_percent;
                delete next.install_pricing_method;
                delete next.install_markup_percent;
                delete next.install_margin_percent;
                delete next.transaction_fee_applicable;
            }

            return next;
        });
        details.patch(route('admin.takeoffs.update', takeoff.uuid), {
            preserveScroll: true,
            onSuccess: () => setDrafts({}),
            onError: (errors) => revealOpeningErrors(errors),
        });
    };

    const revealOpeningEditor = () => {
        setSection('workspace');
        setPaletteView('inspector');
        window.setTimeout(() => {
            window.document.getElementById('takeoff-drawing')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }, 40);
        window.setTimeout(() => requestValidationScroll(), 420);
    };

    const revealOpeningErrors = (errors: Record<string, string>) => {
        const newOpening = Object.entries(errors).filter(([name]) => name === 'tag' || name.startsWith('openings.new'));

        if (newOpening.length > 0) {
            setCreating(true);
            setSelectedOpeningId(null);
            setNewOpeningErrors(Object.fromEntries(newOpening.map(([name, message]) => [
                name.replace(/^openings\.new\./, ''),
                message,
            ])));
        } else {
            const openingId = Object.keys(errors)
                .map((name) => name.match(/^openings\.(\d+)\./)?.[1])
                .find((id) => id !== undefined);

            if (openingId) {
                setCreating(false);
                setSelectedOpeningId(Number(openingId));
            }
        }

        revealOpeningEditor();
    };

    const addOpening = () => {
        if (!editable) {
            return;
        }

        const form = drafts.new ?? openingForm(null, true);
        setCreating(true);
        setSelectedOpeningId(null);

        if (!form.is_bulk && form.tag.trim() === '') {
            setNewOpeningErrors({
                tag: 'A tagged opening needs an opening tag. Use a bulk record for quantity-only items.',
            });
            revealOpeningEditor();

            return;
        }

        setNewOpeningErrors({});
        router.post(route('admin.takeoffs.openings.store', takeoff.uuid), openingPayload(form, null, pendingMarker), {
            preserveScroll: true,
            onSuccess: () => {
                setCreating(false);
                setPendingMarker(null);
                setDrafts((current) => {
                    if (!('new' in current)) {
                        return current;
                    }

                    const next = { ...current };
                    delete next.new;

                    return next;
                });
            },
            onError: (errors) => revealOpeningErrors(errors),
        });
    };

    const fieldErrorsFor = (key: string) => {
        const prefix = `openings.${key}.`;
        const errors: Record<string, string> = {};

        Object.entries(details.errors).forEach(([name, message]) => {
            if (name.startsWith(prefix) && typeof message === 'string') {
                errors[name.slice(prefix.length)] = message;
            }
        });

        return errors;
    };

    const editable = can.update && takeoff.status !== 'archived';

    useEffect(() => {
        const input = replaceFileRef.current;

        if (!input) {
            return;
        }

        const onCancel = () => {
            setReplaceNotice('No file was chosen. The current drawing was kept.');
            closeReplaceDialog();
        };
        input.addEventListener('cancel', onCancel);

        return () => input.removeEventListener('cancel', onCancel);
    }, [section, can.viewDrawings, editable, replaceOpen]);
    const openingColumnCount = 8 + (can.viewOpeningQuotes ? 1 : 0) + (can.viewOpeningProducts ? 1 : 0) + (editable ? 1 : 0);

    const editOpening = (id: number) => {
        const opening = takeoff.openings.find((item) => item.id === id);

        if (!opening) {
            return;
        }

        if (!editable) {
            openOpening(id);

            return;
        }

        setEditingOpeningId(id);
        setRowForm(drafts[String(id)] ?? openingForm(opening, false));
        setRowErrors({});
        setSelectedOpeningId(id);
        setCreating(false);
    };

    const closeOpeningEditor = () => {
        setEditingOpeningId(null);
        setRowForm(null);
        setRowErrors({});
    };

    const saveOpeningRow = (inclusions?: InclusionDraft[] | null, formPatch?: Partial<OpeningForm> | null) => {
        if (editingOpeningId === null || rowForm === null) {
            return;
        }

        const opening = takeoff.openings.find((item) => item.id === editingOpeningId);

        if (!opening) {
            return;
        }

        const form = formPatch ? { ...rowForm, ...formPatch } : rowForm;

        if (!form.is_bulk && form.tag.trim() === '') {
            setRowErrors({
                tag: 'A tagged opening needs an opening tag. Use a bulk record for quantity-only items.',
            });
            window.setTimeout(() => requestValidationScroll(), 40);

            return;
        }

        const products = (inclusions ?? []).filter((item) => item.product_id);

        setRowSaving(true);
        router.patch(route('admin.takeoffs.openings.update', [takeoff.uuid, opening.id]), {
            ...openingPayload(form, opening.updated_at, null),
            ...(products.length > 0 ? {
                inclusions: products.map((item) => ({
                    product_id: Number(item.product_id),
                    door_configuration_id: item.door_configuration_id ? Number(item.door_configuration_id) : null,
                    handing: item.handing ?? '',
                    frame_type: item.frame_type ?? '',
                    door_panel: item.door_panel ?? '',
                    finish: item.finish ?? '',
                    door_hinge: item.door_hinge ?? '',
                    sound_seal: item.sound_seal ?? '',
                    vision_light: item.vision_light ?? '',
                    door_threshold: item.door_threshold ?? '',
                    tax_state_id: item.tax_state_id ? Number(item.tax_state_id) : null,
                    supplier_quote_id: item.supplier_quote_id ? Number(item.supplier_quote_id) : null,
                    supplier_quotation_id: item.supplier_quotation_id ? Number(item.supplier_quotation_id) : null,
                    supplier_name: item.supplier_name,
                    unit_price: item.unit_price,
                    notes: item.notes,
                    ...(can.pricing ? { inclusion: item.inclusion ?? 'pending' } : {}),
                })),
            } : {}),
        }, {
            preserveScroll: true,
            onSuccess: () => {
                setEditingOpeningId(null);
                setRowForm(null);
                setRowErrors({});
                setDrafts((current) => {
                    if (!(String(opening.id) in current)) {
                        return current;
                    }

                    const next = { ...current };
                    delete next[String(opening.id)];

                    return next;
                });
            },
            onError: (errors) => {
                const next: Record<string, string> = {};

                Object.entries(errors).forEach(([name, message]) => {
                    const text = Array.isArray(message) ? message[0] : message;

                    if (typeof text === 'string') {
                        next[name.replace(/^openings\.\d+\./, '')] = text;
                    }
                });
                setRowErrors(next);
                window.setTimeout(() => requestValidationScroll(), 40);
            },
            onFinish: () => setRowSaving(false),
        });
    };

    const editingOpening = takeoff.openings.find((opening) => opening.id === editingOpeningId) ?? null;
    const openingSummary = takeoff.openings.slice(0, 40).map((opening) => {
        const size = [opening.width, opening.height, opening.depth].filter(Boolean).join(' x ');

        return [
            opening.tag || opening.label,
            opening.opening_type,
            opening.quantity && opening.quantity !== '1' ? `qty ${opening.quantity}` : null,
            size ? `${size} ${opening.dimension_unit}` : null,
            opening.location,
        ].filter(Boolean).join(' · ');
    }).join('\n');

    return (
        <AuthenticatedLayout
            stickyTitle={takeoff.title}
            header={
                <div>
                    <nav
                        aria-label="Breadcrumb"
                        className="flex flex-wrap items-center gap-2 text-sm font-medium text-muted-foreground"
                    >
                        <span>Administration</span>
                        <span>/</span>
                        <Link
                            href={route('admin.takeoffs.index')}
                            className="transition hover:text-foreground"
                        >
                            Takeoffs
                        </Link>
                        {takeoff.project ? (
                            <>
                                <span>/</span>
                                <Link
                                    href={route('admin.projects.show', takeoff.project.uuid)}
                                    className="transition hover:text-foreground"
                                >
                                    {[takeoff.project.project_number, takeoff.project.name].filter(Boolean).join(' — ')}
                                </Link>
                            </>
                        ) : null}
                        <span>/</span>
                        <span className="text-foreground">{takeoff.title}</span>
                    </nav>
                    <h2 className="flex flex-wrap items-center gap-2 text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        {takeoff.title}
                        {takeoff.nda ? <NdaBadge /> : null}
                    </h2>
                </div>
            }
        >
            <Head title={takeoff.title} />
            {existsNotice
                ? createPortal(
                    <div className="fixed inset-0 z-[300] flex items-center justify-center bg-slate-950/55 p-4">
                        <div role="alertdialog" aria-modal="true" aria-labelledby="existing-takeoff-title" className="w-full max-w-md rounded-xl border border-border bg-background px-6 py-6 text-center shadow-2xl">
                            <p id="existing-takeoff-title" className="text-lg font-semibold text-foreground">{existsNotice}</p>
                            <p className="mt-2 text-sm text-muted-foreground">This takeoff is already here. Nothing new was created.</p>
                            <button type="button" className="mt-5 inline-flex h-10 items-center rounded-full bg-emerald-700 px-5 text-sm font-semibold text-white hover:bg-emerald-800" onClick={() => setExistsNotice(null)}>Close</button>
                        </div>
                    </div>,
                    window.document.body,
                )
                : null}
            <div className="space-y-4 px-4 py-6 pb-28 sm:px-6 lg:px-8">
                {takeoff.nda ? <NdaBanner /> : null}
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            {takeoff.project?.project_number} {takeoff.project?.name}
                            {can.viewRevisions ? ` · Revision ${takeoff.revision_number}${takeoff.revision_label ? ` ${takeoff.revision_label}` : ''}` : ''}
                        </p>
                        <p className="mt-1 text-sm font-medium text-gray-800 dark:text-gray-100">
                            Scope of work: {takeoff.openings.length === 0 ? 'mark each opening on the drawing' : `${takeoff.openings.length} ${takeoff.openings.length === 1 ? 'opening' : 'openings'} marked on the drawing`}
                        </p>
                        <Badge variant="outline">{statusLabel[takeoff.status] ?? takeoff.status}</Badge>
                        <p className="mt-2 max-w-3xl text-sm text-muted-foreground">Estimates are internal. Approval means this takeoff was reviewed inside Gateway. It does not certify that a product meets the specification.</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-1.5">
                        {can.export ? (
                            <Button type="button" variant="outline" size="sm" asChild>
                                <a href={route('admin.takeoffs.export', takeoff.uuid)}>
                                    <DownloadIcon data-icon="inline-start" />
                                    Export CSV
                                </a>
                            </Button>
                        ) : null}
                    </div>
                </div>
                {takeoff.guide ? (
                    <TakeoffSteps
                        guide={takeoff.guide}
                        onOpen={(step) => {
                            setSection(step.section);
                            if (step.key === 'commercial') {
                                document.getElementById('takeoff-pricing')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                            }
                        }}
                    />
                ) : null}
                {can.viewSummarization && takeoff.show_pricing && takeoff.estimate ? (
                    <section id="takeoff-summarization" className="flex flex-col gap-3">
                        <h2 className="text-base font-semibold text-foreground">Summarization</h2>
                        <div className="grid gap-3 sm:grid-cols-4">
                            <Estimate label="Estimated cost" value={money(takeoff.estimate.cost)} />
                            <Estimate label="Estimated selling price" value={money(takeoff.estimate.selling)} />
                            <Estimate label="Estimated gross profit" value={money(takeoff.estimate.profit)} />
                            <Estimate label="Estimated gross margin" value={marginLabel(takeoff.estimate.margin)} />
                        </div>
                    </section>
                ) : null}
                <form id="takeoff-details" onSubmit={saveDetails} className="grid gap-3 rounded-lg border p-3 md:grid-cols-4 border-sky-200 bg-sky-50/70 dark:border-sky-900 dark:bg-sky-950/30">
                    <FormActionFab
                        form="takeoff-details"
                        cancelHref={route('admin.takeoffs.index')}
                        saveLabel="Save takeoff"
                        attention={unsavedCount > 0}
                        disabled={!editable || details.processing}
                        onCancel={unsavedCount > 0 ? () => {
                            if (window.confirm('Openings on this takeoff are not saved. Leave without saving them?')) {
                                router.visit(route('admin.takeoffs.index'));
                            }
                        } : undefined}
                    />
                    <AiDraftButton
                        surface="takeoff"
                        facts={{
                            title: takeoff.title,
                            project: takeoff.project?.name ?? '',
                            project_number: takeoff.project?.project_number ?? '',
                            status: statusLabel[takeoff.status] ?? takeoff.status,
                            revision: [String(takeoff.revision_number), takeoff.revision_label].filter(Boolean).join(' '),
                            openings: String(takeoff.openings.length),
                        }}
                        currentText={[details.data.notes, openingSummary].filter(Boolean).join('\n')}
                        onDraft={(text) => {
                            const incoming = notesToHtml(text.trim());

                            if (incoming === '') {
                                return;
                            }

                            const notes = details.data.notes.trim();
                            details.setData('notes', notes === '' ? incoming : `${notes}${incoming}`);
                        }}
                    />
                    <label className="text-sm md:col-span-4">
                        Title
                        <textarea
                            rows={2}
                            className="mt-1 w-full resize-y rounded-md border-gray-300 px-3 py-2 text-base leading-6 shadow-sm"
                            value={details.data.title}
                            onChange={(event) => details.setData('title', event.target.value)}
                        />
                    </label>
                    <div className="md:col-span-4">
                        <NdaFields
                            value={{
                                is_nda: Boolean(details.data.is_nda),
                                nda_signed_at: details.data.nda_signed_at,
                                nda_expires_at: details.data.nda_expires_at,
                                nda_notes: details.data.nda_notes,
                                nda_user_ids: details.data.nda_user_ids,
                            }}
                            users={ndaUsers}
                            currentUserId={catalogPage.props.auth.user.id}
                            errors={details.errors}
                            onChange={(next) => details.setData({ ...details.data, ...next })}
                        />
                    </div>
                    <div className="text-sm md:col-span-4">
                        Notes
                        <div className="mt-1">
                            <RichTextEditor
                                id="takeoff-notes"
                                compact
                                showPlaceholders={false}
                                allowSideToolbar={false}
                                value={notesToHtml(details.data.notes)}
                                onChange={(html) => details.setData('notes', html)}
                                placeholder="Notes for this takeoff"
                            />
                        </div>
                    </div>
                    <div className="md:col-span-4 flex gap-2">
                        {details.errors.status ? <p className="text-sm text-destructive">{details.errors.status}</p> : null}
                    </div>
                </form>
                <div data-section-stack className="z-20 flex flex-col gap-2 bg-background pb-2 md:sticky md:top-[var(--app-sticky-top,4.75rem)]">
                <nav aria-label="Takeoff sections" data-document-toolbar data-pinned="true" className="rounded-xl border border-[#c5d0dc] bg-[#eef3f8] p-1.5 text-[#0a2540] shadow-sm dark:border-[#353a42] dark:bg-[#212429] dark:text-[#e6e8eb]">
                    <div className="flex gap-1 overflow-x-auto">
                        {sections.map((item, index) => {
                            const active = section === item.id;

                            return (
                                <button
                                    key={item.id}
                                    type="button"
                                    aria-current={active ? 'location' : undefined}
                                    className={cn(
                                        'inline-flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition',
                                        active ? 'bg-emerald-600 text-white' : 'bg-white text-[#0a2540] hover:bg-[#d6e6f8] dark:bg-[#2b2f36] dark:text-[#e6e8eb] dark:hover:bg-[#353a42]',
                                    )}
                                    onClick={() => setSection(item.id)}
                                >
                                    <span className={cn(
                                        'flex size-5 items-center justify-center rounded-full text-[11px] font-semibold',
                                        active ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
                                    )}>
                                        {index + 1}
                                    </span>
                                    {item.label}
                                    {item.id === 'review' && takeoff.flags.length > 0 ? ` (${takeoff.flags.length})` : ''}
                                </button>
                            );
                        })}
                    </div>
                </nav>
                {section === 'workspace' ? (
                    <div className="flex flex-wrap gap-2 rounded-xl border border-[#c5d0dc] bg-[#eef3f8] p-1.5 shadow-sm dark:border-[#353a42] dark:bg-[#212429]">
                        {can.viewOpenings ? (
                            <button type="button" onClick={() => document.getElementById('takeoff-openings')?.scrollIntoView({ behavior: 'smooth' })} className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700">
                                <ListIcon className="size-4" />
                                Openings
                            </button>
                        ) : null}
                        {can.viewDrawings ? (
                            <button type="button" onClick={() => document.getElementById('takeoff-drawing')?.scrollIntoView({ behavior: 'smooth' })} className="inline-flex items-center gap-2 rounded-lg bg-sky-700 px-3 py-2 text-sm font-medium text-white hover:bg-sky-800">
                                <DraftingCompassIcon className="size-4" />
                                Drawings
                            </button>
                        ) : null}
                        <Link href={route('admin.takeoffs.analysis', takeoff.uuid)} className="inline-flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm font-medium text-[#0a2540] hover:bg-[#d6e6f8] dark:bg-[#2b2f36] dark:text-[#e6e8eb]">
                            <EyeIcon className="size-4" />
                            Analysis
                        </Link>
                        <Link href={route('admin.takeoffs.rfq', takeoff.uuid)} className="inline-flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm font-medium text-[#0a2540] hover:bg-[#d6e6f8] dark:bg-[#2b2f36] dark:text-[#e6e8eb]">
                            <FileTextIcon className="size-4" />
                            RFQ
                        </Link>
                        {can.viewDrawings && editable && takeoff.documents.length > 0 ? (
                            <button type="button" onClick={() => setCrossOpen(true)} className="inline-flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm font-medium text-[#0a2540] hover:bg-[#d6e6f8] dark:bg-[#2b2f36] dark:text-[#e6e8eb]">
                                <EyeIcon className="size-4" />
                                Cross-check
                            </button>
                        ) : null}
                        {can.viewDrawings && editable && selectedDocumentId ? (
                            <button type="button" onClick={reloadDrawing} disabled={scanning} className="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-60">
                                <RefreshCwIcon className={`size-4 ${scanning ? 'animate-spin' : ''}`} />
                                Reload
                            </button>
                        ) : null}
                        {can.viewDrawings ? <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <button type="button" className="inline-flex items-center gap-2 rounded-lg bg-amber-600 px-3 py-2 text-sm font-medium text-white hover:bg-amber-700">
                                    <BookmarkIcon className="size-4" />
                                    Sections
                                    <ChevronDownIcon className="size-4" />
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="start" className="max-h-80 min-w-64 overflow-y-auto">
                                {editable ? (
                                    <>
                                        <DropdownMenuItem onSelect={() => {
                                            setCountTool('copy');
                                            setPaletteView('drawing');
                                            document.getElementById('takeoff-drawing')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                                        }}>
                                            <CopyIcon />
                                            Copy
                                        </DropdownMenuItem>
                                        <DropdownMenuItem onSelect={() => {
                                            setCountTool('openings');
                                            setPaletteView('drawing');
                                            document.getElementById('takeoff-drawing')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                                        }}>
                                            <DoorOpenIcon />
                                            Openings
                                        </DropdownMenuItem>
                                    </>
                                ) : null}
                                {editable ? <DropdownMenuSeparator /> : null}
                                <DropdownMenuLabel>Select a section</DropdownMenuLabel>
                                {(takeoff.sections ?? []).length === 0 ? (
                                    <p className="px-2 py-2 text-sm text-muted-foreground">Copy a part of the drawing to save a section.</p>
                                ) : (takeoff.sections ?? []).map((item) => (
                                    <DropdownMenuItem key={item.id} onSelect={() => {
                                        setSelectedSectionId(item.id);
                                        setSelectedDocumentId(item.document_id);
                                        document.getElementById('takeoff-drawing')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                                    }}>
                                        {selectedSectionId === item.id ? <CheckIcon /> : <span className="size-4" />}
                                        <span className="min-w-0 flex-1 truncate">{item.title}</span>
                                        <span className="text-xs text-muted-foreground">p. {item.page}</span>
                                    </DropdownMenuItem>
                                ))}
                            </DropdownMenuContent>
                        </DropdownMenu> : null}
                    </div>
                ) : null}
                </div>
                {openingsDragOpen ? (
                    <div className="pointer-events-none fixed inset-0 z-40 flex items-center justify-center p-4">
                    <div className="pointer-events-auto w-[min(24rem,calc(100vw-2rem))] rounded-xl border border-[#b7ebc9] bg-[#e7f8ee] p-4 text-neutral-950 shadow-xl">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <p className="text-base font-semibold">{openingsNaming ? (openingsBox && openingsBox.x === 0 && openingsBox.y === 0 && openingsBox.x2 === 1 && openingsBox.y2 === 1 ? 'Name this page' : 'Name this selection') : openingsDragError ? 'This selection cannot be created' : openingsDragReading ? 'Reading the selection' : openingsDragLabel.toLowerCase().includes('already') && openingsFound.length === 0 ? 'Already on the list' : openingsFound.length > 0 ? 'Openings added' : 'Selection checked'}</p>
                                <p className="mt-1 text-sm text-neutral-700">{openingsDragError ?? openingsDragLabel}</p>
                            </div>
                            {openingsDragReading ? null : (
                                <button
                                    type="button"
                                    className="rounded-full p-1 text-neutral-600 hover:bg-[#d4f3e1] hover:text-neutral-950"
                                    aria-label="Close"
                                    onClick={clearOpeningSelection}
                                >
                                    <XIcon className="size-4" />
                                </button>
                            )}
                        </div>
                        {openingsNaming ? (
                            <form className="mt-3 grid gap-3" onSubmit={(event) => { event.preventDefault(); confirmOpeningType(); }}>
                                <CreatableSelect
                                    id="opening-type-name"
                                    label="These openings are"
                                    value={openingTypeId}
                                    options={openingTypes}
                                    createRoute={route('admin.takeoffs.opening-types.store')}
                                    optionsProp="openingTypes"
                                    entityLabel="opening type"
                                    placeholder="Search or add a type"
                                    compact
                                    autoFocus
                                    onChange={(id, option) => {
                                        setOpeningTypeId(id);
                                        setOpeningTypeName(option?.name ?? '');
                                    }}
                                />
                                <div className="flex justify-end gap-2">
                                    <Button type="button" variant="outline" size="sm" className="rounded-full" onClick={clearOpeningSelection}>Cancel</Button>
                                    <Button type="submit" variant="create" size="sm" className="rounded-full" disabled={normalizeOpeningType(openingTypeName) === ''}>Add openings</Button>
                                </div>
                            </form>
                        ) : null}
                        {openingsDragReading ? (
                            <div className="mt-3 grid gap-3">
                                <p className="text-3xl font-semibold tabular-nums">{openingsDragPercent}%</p>
                                <div className="relative h-3 overflow-hidden rounded-full bg-neutral-200 dark:bg-neutral-700" role="progressbar" aria-valuenow={openingsDragPercent} aria-valuemin={0} aria-valuemax={100} aria-label="Opening read progress">
                                    <div className="h-full rounded-full bg-indigo-600 transition-[width] duration-500 ease-out" style={{ width: `${openingsDragPercent}%` }} />
                                </div>
                            </div>
                        ) : null}
                        {openingsDragReading || openingsNaming ? null : (
                            <div className="mt-3 flex items-center justify-end gap-3">
                                {selectedOpeningIds.length > 0 ? <p className="mr-auto text-xs text-neutral-500">Removes these openings from the list.</p> : null}
                                <Button type="button" variant="outline" size="sm" className="rounded-full" onClick={askToRemoveSelection}>
                                    Cancel selection
                                </Button>
                            </div>
                        )}
                        {openingsFound.length > 0 ? (
                            <ul className="mt-3 max-h-64 overflow-y-auto rounded-md border">
                                {openingsFound.map((item) => (
                                    <li key={item.tag} className="grid grid-cols-[3.25rem_4.5rem_1fr] items-center gap-2 border-b px-3 py-2 text-sm last:border-b-0">
                                        <span className="font-semibold tabular-nums">{item.callout || item.tag}</span>
                                        <span className="truncate">{item.callout ? item.tag : (item.opening_type === 'window' ? 'Window' : item.opening_type === 'door' ? 'Door' : item.opening_type)}</span>
                                        <span className="truncate text-neutral-500">{[
                                            item.callout ? (item.opening_type === 'window' ? 'Window' : item.opening_type === 'door' ? 'Door' : item.opening_type) : null,
                                            [item.width, item.height].filter(Boolean).join(' x ') || null,
                                            item.location,
                                        ].filter(Boolean).join(' · ')}</span>
                                    </li>
                                ))}
                            </ul>
                        ) : null}
                    </div>
                    </div>
                ) : null}
                {selectionRemoval ? (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                        <div className="w-[min(24rem,calc(100vw-2rem))] rounded-xl border border-[#b7ebc9] bg-[#e7f8ee] p-4 text-neutral-950 shadow-xl">
                            <p className="text-base font-semibold">Remove this selection?</p>
                            <p className="mt-1 text-sm text-neutral-700">The openings from this box will be removed from the Openings list.</p>
                            <div className="mt-4 flex justify-end gap-2">
                                <Button type="button" variant="outline" size="sm" className="rounded-full" onClick={() => setSelectionRemoval(null)}>Keep selection</Button>
                                <Button type="button" size="sm" className="rounded-full bg-red-700 text-white hover:bg-red-800" onClick={removeSelection}>Remove selection</Button>
                            </div>
                        </div>
                    </div>
                ) : null}
                {copyRemovalId ? (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                        <div className="w-[min(24rem,calc(100vw-2rem))] rounded-xl border border-[#b7ebc9] bg-[#e7f8ee] p-4 text-neutral-950 shadow-xl">
                            <p className="text-base font-semibold">Remove this copy?</p>
                            <p className="mt-1 text-sm text-neutral-700">
                                {(takeoff.sections ?? []).find((item) => item.id === copyRemovalId)?.title || 'This copied section'} will be removed from the drawing.
                            </p>
                            <div className="mt-4 flex justify-end gap-2">
                                <Button type="button" variant="outline" size="sm" className="rounded-full" onClick={() => setCopyRemovalId(null)}>Keep it</Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    className="rounded-full bg-red-700 text-white hover:bg-red-800"
                                    onClick={() => {
                                        const sectionId = copyRemovalId;
                                        setCopyRemovalId(null);
                                        router.delete(route('admin.takeoffs.sections.destroy', [takeoff.uuid, sectionId]), { preserveScroll: true });
                                    }}
                                >
                                    Remove copy
                                </Button>
                            </div>
                        </div>
                    </div>
                ) : null}
                <Dialog open={scanOpen} onOpenChange={(next) => {
                    if (!next && scanning) {
                        return;
                    }

                    setScanOpen(next);
                }}>
                    <DialogContent className="sm:max-w-md" showCloseButton={!scanning} onPointerDownOutside={(event) => {
                        if (scanning) {
                            event.preventDefault();
                        }
                    }} onEscapeKeyDown={(event) => {
                        if (scanning) {
                            event.preventDefault();
                        }
                    }}>
                        <DialogHeader>
                            <DialogTitle>{scanError ? 'The drawing could not be read' : scanning ? 'Reading the drawing' : 'Drawing read'}</DialogTitle>
                            <DialogDescription>
                                {scanError ?? scanLabel}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-3">
                            <div className="flex items-end justify-between gap-3">
                                <p className="text-3xl font-semibold tabular-nums text-foreground">{scanPercent}%</p>
                                <p className="pb-1 text-sm text-muted-foreground">{scanning ? 'Reading' : 'Finished'}</p>
                            </div>
                            <div className="relative h-3 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuenow={scanPercent} aria-valuemin={0} aria-valuemax={100} aria-label="Drawing read progress">
                                <div className="h-full rounded-full bg-emerald-600 transition-[width] duration-500 ease-out" style={{ width: `${scanPercent}%` }} />
                                {scanning ? <div className="absolute inset-0 animate-pulse bg-white/25" /> : null}
                            </div>
                            <ol className="grid gap-1.5">
                                {scanStages.map((stage) => {
                                    const activeAt = scanStages.find((item) => scanPercent < item.at)?.at ?? scanStages[scanStages.length - 1].at;
                                    const current = scanning && stage.at === activeAt;
                                    const reached = scanPercent >= stage.at && !current;

                                    return (
                                        <li key={stage.label} className={`flex items-center gap-2 text-sm ${reached || current ? 'text-foreground' : 'text-muted-foreground'}`}>
                                            <span className={`flex size-5 items-center justify-center rounded-full text-[11px] font-semibold ${reached ? 'bg-emerald-600 text-white' : current ? 'bg-emerald-100 text-emerald-800 animate-pulse dark:bg-emerald-950 dark:text-emerald-200' : 'bg-muted text-muted-foreground'}`}>
                                                {reached ? '✓' : current ? '…' : ''}
                                            </span>
                                            {stage.label}
                                        </li>
                                    );
                                })}
                            </ol>
                        </div>
                        {scanning ? null : (
                            <Button type="button" onClick={() => setScanOpen(false)}>Close</Button>
                        )}
                    </DialogContent>
                </Dialog>
                <DocumentAnalysisDialog
                    takeoffUuid={takeoff.uuid}
                    documentId={selectedDocumentId}
                    open={analysisOpen}
                    onOpenChange={setAnalysisOpen}
                />
                <CrossReferenceDialog
                    takeoffUuid={takeoff.uuid}
                    open={crossOpen}
                    onOpenChange={setCrossOpen}
                />
                <Dialog open={copyOpen} onOpenChange={(next) => {
                    if (!next) {
                        copyAbort.current?.abort();
                        copyAbort.current = null;
                        setCopyReading(false);
                    }

                    setCopyOpen(next);
                }}>
                    <DialogContent className="sm:max-w-xl">
                        <DialogHeader>
                            <DialogTitle>{editingSectionId ? 'Edit section' : 'Save copied section'}</DialogTitle>
                            <DialogDescription>
                                {copyReading ? copyLabel : copyError ?? 'The text inside the mark is below. Save it as a section, copy it, or remove the selection.'}
                            </DialogDescription>
                        </DialogHeader>
                        {copyReading ? (
                            <div className="grid gap-2">
                                <div className="flex items-end justify-between gap-3">
                                    <p className="text-2xl font-semibold tabular-nums text-foreground">{copyPercent}%</p>
                                    <p className="pb-1 text-sm text-muted-foreground">{copyLabel}</p>
                                </div>
                                <div className="relative h-2.5 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuenow={copyPercent} aria-valuemin={0} aria-valuemax={100} aria-label="Copied section progress">
                                    <div className="h-full rounded-full bg-emerald-600 transition-[width] duration-500 ease-out" style={{ width: `${copyPercent}%` }} />
                                </div>
                                <Button type="button" variant="outline" onClick={discardSelection}>Remove selection</Button>
                            </div>
                        ) : copyError && !copyBody ? (
                            <Button type="button" variant="outline" onClick={discardSelection}>Remove selection</Button>
                        ) : (
                            <div className="grid gap-3">
                                <label className="grid gap-1 text-sm font-medium text-foreground">
                                    Section name
                                    <input value={copyTitle} onChange={(event) => setCopyTitle(event.target.value)} className="h-11 rounded-md border border-border bg-background px-3 text-sm" />
                                </label>
                                <div className="grid gap-1">
                                    <p className="text-sm font-medium text-foreground">Information</p>
                                    <div className="overflow-hidden rounded-xl border border-border">
                                        <SectionSheet body={copyBody} onChange={setCopyBody} />
                                    </div>
                                </div>
                                {clipboardNote ? <p className="text-sm text-amber-700">{clipboardNote}</p> : null}
                                <div className="flex flex-wrap gap-2">
                                    {editable ? (
                                        <Button type="button" disabled={!copyTitle.trim() || !copyBody.trim()} onClick={saveSection}>Save section</Button>
                                    ) : null}
                                    <Button type="button" variant="outline" disabled={!copyBody.trim()} onClick={() => copyText(copyBody, 'draft')}>
                                        <CopyIcon className="size-4" />
                                        {copiedKey === 'draft' ? 'Copied' : 'Copy'}
                                    </Button>
                                    <Button type="button" variant="outline" onClick={discardSelection}>Remove selection</Button>
                                </div>
                            </div>
                        )}
                    </DialogContent>
                </Dialog>
                <Dialog open={viewingSection !== null} onOpenChange={(next) => {
                    if (!next) {
                        setViewingSection(null);
                    }
                }}>
                    <DialogContent className="sm:max-w-2xl">
                        <DialogHeader>
                            <DialogTitle>{viewingSection?.title ?? 'Section'}</DialogTitle>
                            <DialogDescription>
                                {viewingSection ? `Page ${viewingSection.page}` : ''}
                            </DialogDescription>
                        </DialogHeader>
                        {viewingSection ? (
                            <div className="grid gap-3">
                                <div className="overflow-hidden rounded-xl border border-border">
                                    <SectionSheet body={viewingSection.body} />
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button type="button" variant="outline" onClick={() => copyText(viewingSection.body, `view-${viewingSection.id}`)}>
                                        <CopyIcon className="size-4" />
                                        {copiedKey === `view-${viewingSection.id}` ? 'Copied' : 'Copy'}
                                    </Button>
                                    <Button type="button" variant="outline" onClick={() => setViewingSection(null)}>Close</Button>
                                </div>
                            </div>
                        ) : null}
                    </DialogContent>
                </Dialog>

                {section === 'workspace' ? (
                    <div className="flex flex-col gap-3">
                            <div className="flex min-w-0 flex-col gap-4">
                            {can.viewDrawings ? (
                            <div id="takeoff-drawing" className="min-w-0">
                                <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                    <h3 className="flex items-center gap-2 text-base font-semibold text-sky-800 dark:text-sky-200">
                                        <DraftingCompassIcon className="size-4" />
                                        Drawings
                                    </h3>
                                    {takeoff.documents.length > 0 ? (
                                        <div className="flex flex-wrap items-center gap-2">
                                            {editable ? (
                                                <button type="button" onClick={() => { setReplaceNotice(null); setReplaceOpen(true); }} disabled={uploadingPdf} className="inline-flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm font-medium text-[#0a2540] ring-1 ring-sky-200 hover:bg-sky-50 disabled:opacity-60 dark:bg-[#2b2f36] dark:text-[#e6e8eb] dark:ring-sky-900">
                                                    <UploadIcon className="size-4" />
                                                    {uploadingPdf ? 'Uploading…' : 'Replace PDF'}
                                                </button>
                                            ) : null}
                                            <button type="button" onClick={() => setReaderOpen(true)} className="inline-flex items-center gap-2 rounded-lg bg-sky-700 px-3 py-2 text-sm font-medium text-white hover:bg-sky-800">
                                                <Maximize2Icon className="size-4" />
                                                Open Fullscreen
                                            </button>
                                        </div>
                                    ) : null}
                                </div>
                                {replaceNotice ? <p className="mb-2 text-sm text-muted-foreground">{replaceNotice}</p> : null}
                                <Dialog open={replaceOpen} onOpenChange={(next) => {
                                    setReplaceOpen(next);

                                    if (next) {
                                        return;
                                    }

                                    if (replaceConfirmed.current) {
                                        replaceConfirmed.current = false;

                                        return;
                                    }

                                    setReplaceNotice('The current drawing was kept.');
                                }}>
                                    <DialogContent className="sm:max-w-lg">
                                        <input
                                            ref={replaceFileRef}
                                            type="file"
                                            accept=".pdf,application/pdf"
                                            className="hidden"
                                            onChange={(event) => {
                                                const file = event.target.files?.[0] ?? null;
                                                event.target.value = '';
                                                replacementChosen(file);
                                            }}
                                        />
                                        <DialogHeader>
                                            <DialogTitle>Replace this drawing?</DialogTitle>
                                            <DialogDescription>
                                                Re-uploading a new PDF will clear the existing openings, detected marks, sections, and active selections for this takeoff. The current drawing stays in place until you choose a new PDF.
                                            </DialogDescription>
                                        </DialogHeader>
                                        <DialogFooter>
                                            <Button type="button" variant="outline" onClick={keepCurrentDrawing}>Keep current drawing</Button>
                                            <Button type="button" onClick={chooseReplacementPdf}>Choose a new PDF</Button>
                                        </DialogFooter>
                                    </DialogContent>
                                </Dialog>
                                <DrawingReader
                                    open={readerOpen}
                                    takeoffUuid={takeoff.uuid}
                                    documents={takeoff.documents}
                                    openings={takeoff.openings.map((opening) => ({
                                        id: opening.id,
                                        tag: opening.tag,
                                        label: opening.label,
                                    }))}
                                    documentId={selectedDocumentId}
                                    canEdit={editable}
                                    onClose={() => setReaderOpen(false)}
                                />
                                <OpeningReview
                                    proposals={takeoff.proposals ?? []}
                                    canEdit={editable}
                                    onActive={setActiveProposal}
                                    onConfirm={(proposal, kind) => {
                                        router.post(route('admin.takeoffs.proposals.confirm', [takeoff.uuid, proposal.document_id]), {
                                            tag: proposal.tag,
                                            opening_type: kind,
                                        }, { preserveScroll: true });
                                    }}
                                    onDismiss={(proposal) => {
                                        router.post(route('admin.takeoffs.proposals.dismiss', [takeoff.uuid, proposal.document_id]), {
                                            tag: proposal.tag,
                                        }, { preserveScroll: true });
                                    }}
                                />
                                <div className="mb-2 flex flex-wrap items-center gap-1.5">
                                    {['Doors', 'Windows', 'Acoustic Doors', 'Sliders'].map((name) => {
                                        const selected = markCategories.includes(name);

                                        return (
                                            <button
                                                key={name}
                                                type="button"
                                                className={`rounded-full px-2.5 py-1 text-xs font-medium ${selected ? 'bg-emerald-600 text-white' : 'bg-sky-50 text-sky-900 dark:bg-sky-950 dark:text-sky-100'}`}
                                                onClick={() => setMarkCategories((current) => (
                                                    current.includes(name) ? current.filter((item) => item !== name) : [...current, name]
                                                ))}
                                            >
                                                {name}
                                            </button>
                                        );
                                    })}
                                    <button
                                        type="button"
                                        className="rounded-full bg-emerald-600 px-3 py-1 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-60"
                                        disabled={!selectedDocumentId || (!sheetScan.active && markCategories.length === 0)}
                                        onClick={() => {
                                            if (!selectedDocumentId) {
                                                return;
                                            }

                                            if (sheetScan.active) {
                                                sheetScan.cancel();

                                                return;
                                            }

                                            void sheetScan.start({
                                                takeoffUuid: takeoff.uuid,
                                                documentId: selectedDocumentId,
                                                page: sheetPage,
                                                categories: markCategories,
                                            });
                                        }}
                                    >
                                        {sheetScan.active ? 'Stop scan' : 'Find marks'}
                                    </button>
                                    {sheetScan.message ? <span className="text-xs text-muted-foreground">{sheetScan.message}</span> : null}
                                </div>
                                <PdfWorkspace
                                    documents={takeoff.documents}
                                    openings={takeoff.openings}
                                    review={activeProposal?.markers[0] ? {
                                        tag: activeProposal.tag,
                                        page: activeProposal.markers[0].page,
                                        x: activeProposal.markers[0].x,
                                        y: activeProposal.markers[0].y,
                                    } : null}
                                    markups={takeoff.markups ?? []}
                                    onMarkup={editable ? (markup) => {
                                        router.post(route('admin.takeoffs.markups.store', takeoff.uuid), {
                                            document_id: markup.documentId,
                                            page: markup.page,
                                            kind: markup.kind,
                                            color: markup.color,
                                            points: markup.points,
                                        }, { preserveScroll: true, preserveState: true });
                                    } : undefined}
                                    onDeleteMarkup={editable ? (markupId) => {
                                        router.delete(route('admin.takeoffs.markups.destroy', [takeoff.uuid, markupId]), {
                                            preserveScroll: true,
                                            preserveState: true,
                                        });
                                    } : undefined}
                                    onRemoveOpeningMark={editable ? (markupId) => {
                                        const markup = (takeoff.markups ?? []).find((item) => item.id === markupId);

                                        setSelectionRemoval({
                                            markupId,
                                            openingIds: markup?.opening_ids ?? [],
                                        });
                                    } : undefined}
                                    selectedDocumentId={selectedDocumentId}
                                    onPageChange={setSheetPage}
                                    scan={sheetScan.active || sheetScan.detections.length > 0 ? {
                                        active: sheetScan.active,
                                        step: sheetScan.step,
                                        categories: sheetScan.categories.length > 0 ? sheetScan.categories : markCategories,
                                        boxes: sheetScan.detections,
                                        highlight: sheetScan.highlight,
                                        onCancel: sheetScan.cancel,
                                    } : null}
                                    selectedOpeningId={selectedOpeningId}
                                    selectedMarkerId={selected?.markers[0]?.id ?? null}
                                    canEdit={editable}
                                    onSelectDocument={setSelectedDocumentId}
                                    onSelectOpening={openOpening}
                                    onCount={countOpening}
                                    onDelete={(openingId) => {
                                        if (selectedOpeningId === openingId) {
                                            setSelectedOpeningId(null);
                                        }

                                        router.delete(route('admin.takeoffs.openings.destroy', [takeoff.uuid, openingId]), { preserveScroll: true });
                                    }}
                                    onPlace={(markerId, point) => router.patch(route('admin.takeoffs.markers.update', [takeoff.uuid, markerId]), {
                                        x: point.x,
                                        y: point.y,
                                        page: point.page,
                                        label_x: point.labelX,
                                        label_y: point.labelY,
                                        ...(point.x2 != null && point.y2 != null ? { x2: point.x2, y2: point.y2 } : {}),
                                    }, { preserveScroll: true })}
                                    onRename={(openingId, callout) => router.patch(route('admin.takeoffs.openings.callout', [takeoff.uuid, openingId]), { callout }, { preserveScroll: true })}
                                    onRemove={(markerId) => router.delete(route('admin.takeoffs.markers.destroy', [takeoff.uuid, markerId]), { preserveScroll: true })}
                                    onUpload={editable ? uploadPdf : undefined}
                                    onReplace={editable && takeoff.documents.length > 0 ? () => { setReplaceNotice(null); setReplaceOpen(true); } : undefined}
                                    uploadNotice={replaceNotice}
                                    onScan={editable && selectedDocumentId ? reloadDrawing : undefined}
                                    onAnalyze={editable && selectedDocumentId ? () => setAnalysisOpen(true) : undefined}
                                    sections={takeoff.sections ?? []}
                                    focusedSection={(() => {
                                        const focused = (takeoff.sections ?? []).find((item) => item.id === selectedSectionId);

                                        return focused ? { id: focused.id, page: focused.page, documentId: focused.document_id } : null;
                                    })()}
                                    onCopyRegion={editable ? readRegion : undefined}
                                    onOpeningsRegion={editable ? beginOpeningSelection : undefined}
                                    openingsBox={openingsBox}
                                    onDeleteSection={editable ? (sectionId) => setCopyRemovalId(sectionId) : undefined}
                                    uploading={uploadingPdf}
                                    uploadError={uploadError}
                                    tool={countTool}
                                    onToolChange={setCountTool}
                                    onSaveDetails={saveMarkDetails}
                                    onUndo={editable ? undoLastCount : undefined}
                                    canUndo={undoIds.length > 0}
                                    onSaveRotation={editable ? (documentId, rotation) => {
                                        router.patch(route('admin.takeoffs.documents.rotation', [takeoff.uuid, documentId]), { rotation }, {
                                            preserveScroll: true,
                                            preserveState: true,
                                        });
                                    } : undefined}
                                    paletteView={paletteView}
                                    onPaletteView={setPaletteView}
                                    inspector={(
                                        <div className="flex flex-col gap-3">
                                                <OpeningEditor
                                                    takeoffUuid={takeoff.uuid}
                                                    opening={creating ? null : selected}
                                                    openings={takeoff.openings}
                                                    creating={creating}
                                                    documents={takeoff.documents}
                                                    pendingMarker={pendingMarker}
                                                    canEdit={editable}
                                                    tool={countTool}
                                                    unsavedIds={Object.keys(drafts).filter((key) => key !== 'new').map((key) => Number(key))}
                                                    newUnsaved={Boolean(drafts.new)}
                                                    fieldErrors={{
                                                        ...fieldErrorsFor(creating ? 'new' : String(selectedOpeningId ?? '')),
                                                        ...(creating ? newOpeningErrors : {}),
                                                    }}
                                                    draft={creating ? drafts.new ?? null : selectedOpeningId ? drafts[String(selectedOpeningId)] ?? null : null}
                                                    quotes={takeoff.supplier_quotes}
                                                    canConfigure={editable && can.pricing}
                                                    embedded
                                                    onToolChange={setCountTool}
                                                    onDraft={rememberDraft}
                                                    onSelect={(choice) => {
                                                        if (choice !== null && choice !== 'new') {
                                                            openOpening(choice);
                                                            return;
                                                        }

                                                        if (choice === 'new') {
                                                            setCreating(true);
                                                            setPaletteView('inspector');
                                                            setSelectedOpeningId(null);
                                                            return;
                                                        }

                                                        setPendingMarker(null);
                                                        setCreating(false);
                                                        setSelectedOpeningId(null);
                                                    }}
                                                />
                                            {selected && !creating ? (
                                                <form className="grid gap-2" onSubmit={(event) => {
                                                    event.preventDefault();
                                                    const data = Object.fromEntries(new FormData(event.currentTarget).entries());
                                                    router.post(route('admin.takeoffs.references.store', [takeoff.uuid, selected.id]), data, { preserveScroll: true });
                                                    event.currentTarget.reset();
                                                }}>
                                                    <p className="text-sm font-semibold">References for {selected.label}</p>
                                                    <p className="text-sm text-muted-foreground">Add a schedule or specification reference. This does not change quantity.</p>
                                                    <select name="document_id" className="h-12 rounded-md border-gray-300 py-2 text-sm leading-6">
                                                        <option value="">Document</option>
                                                        {takeoff.documents.map((item) => <option key={item.id} value={item.id}>{item.original_filename}</option>)}
                                                    </select>
                                                    <TextInput name="page" placeholder="Page" />
                                                    <TextInput name="section" placeholder="Section" />
                                                    <TextInput name="note" placeholder="Note" />
                                                    {editable ? <Button type="submit" variant="outline" size="sm">Add reference</Button> : null}
                                                    <ul className="text-sm text-muted-foreground">
                                                        {selected.references.map((reference) => <li key={reference.id}>{reference.section || 'Reference'} {reference.page ? `p. ${reference.page}` : ''} {reference.note}</li>)}
                                                    </ul>
                                                </form>
                                            ) : (
                                                <p className="text-sm text-muted-foreground">Select an opening on the drawing, then add its schedule or specification references here.</p>
                                            )}
                                        </div>
                                    )}
                                />
                            </div>
                            ) : null}
                            <div id="takeoff-sections" className="flex flex-col gap-3">
                                <div>
                                    <h3 className="flex items-center gap-2 text-base font-semibold text-amber-800 dark:text-amber-200">
                                        <BookmarkIcon className="size-4" />
                                        Sections
                                    </h3>
                                    <p className="text-sm text-muted-foreground">Marked parts of the drawing. Use Openings, next to Copy, to drag a schedule or to read this whole page. Name it as a door, a window, or another type, and those marks are added to the list.</p>
                                </div>
                                {(takeoff.sections ?? []).length === 0 ? (
                                    <p className="rounded-xl border border-dashed border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">Choose Copy on the drawing tools and drag around the part you want to keep.</p>
                                ) : (
                                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                                        {(takeoff.sections ?? []).map((item) => {
                                            const lines = copiedLines(item.body).length;

                                            return (
                                                <article id={`takeoff-section-${item.id}`} className={cn('flex min-w-0 flex-col overflow-hidden rounded-xl border bg-card shadow-sm', selectedSectionId === item.id ? 'border-amber-500 ring-2 ring-amber-500' : 'border-border')}>
                                                    <div className="border-b border-amber-200 bg-amber-50 px-3 py-2 dark:border-amber-900 dark:bg-amber-950/40">
                                                        <div className="min-w-0">
                                                            <h4 className="truncate text-sm font-semibold text-foreground">{item.title}</h4>
                                                            <p className="text-[11px] text-muted-foreground">Page {item.page} · {lines === 1 ? '1 line' : `${lines} lines`}</p>
                                                        </div>
                                                        <div className="mt-2 flex flex-nowrap items-center gap-1 overflow-x-auto">
                                                            <Button type="button" variant="outline" size="xs" onClick={() => setViewingSection(item)}>
                                                                <EyeIcon className="size-3.5" />
                                                                View
                                                            </Button>
                                                            <Button type="button" variant="outline" size="xs" aria-label={copiedKey === String(item.id) ? 'Copied' : 'Copy'} onClick={() => copyText(item.body, String(item.id))}>
                                                                <CopyIcon className="size-3.5" />
                                                                {copiedKey === String(item.id) ? 'Copied' : 'Copy'}
                                                            </Button>
                                                            {editable ? (
                                                                <>
                                                                    <Button type="button" variant="outline" size="xs" onClick={() => {
                                                                        setEditingSectionId(item.id);
                                                                        setCopyTitle(item.title);
                                                                        setCopyBody(item.body);
                                                                        setCopyError(null);
                                                                        setClipboardNote(null);
                                                                        setCopyReading(false);
                                                                        setCopyOpen(true);
                                                                    }}>
                                                                        <PencilIcon className="size-3.5" />
                                                                        Edit
                                                                    </Button>
                                                                    <Button type="button" variant="outline" size="xs" onClick={() => router.delete(route('admin.takeoffs.sections.destroy', [takeoff.uuid, item.id]), { preserveScroll: true })}>
                                                                        <Trash2Icon className="size-3.5" />
                                                                        Remove
                                                                    </Button>
                                                                </>
                                                            ) : null}
                                                        </div>
                                                    </div>
                                                    <SectionSheet body={item.body} compact />
                                                </article>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>
                            {can.pricing && can.viewPricingMethod ? (
                                <div id="takeoff-pricing" className="flex flex-col gap-3 rounded-lg border border-emerald-200 bg-emerald-50/70 p-3 dark:border-emerald-900 dark:bg-emerald-950/30">
                                    <div>
                                        <h3 className="flex items-center gap-2 text-base font-semibold text-emerald-800 dark:text-emerald-200">
                                            <BadgeDollarSignIcon className="size-4" />
                                            Pricing method
                                        </h3>
                                        <p className="text-sm text-muted-foreground">Markup adds a percent on top of cost. Target gross margin sets the profit as a percent of the selling price. Supply rates price the products. Install rates price the labor. Fees stay in the cost.</p>
                                    </div>
                                    <div className="grid gap-3 md:grid-cols-4">
                                        <label className="text-sm">Pricing method
                                            <select className="mt-1 h-12 w-full rounded-md border-gray-300 py-2 text-sm leading-6 shadow-sm" value={details.data.pricing_method} disabled={!editable} onChange={(event) => details.setData('pricing_method', event.target.value as 'markup' | 'margin')}>
                                                <option value="markup">Markup</option>
                                                <option value="margin">Target gross margin</option>
                                            </select>
                                        </label>
                                        {details.data.pricing_method === 'markup'
                                            ? <label className="text-sm">Supply markup percent<TextInput className="mt-1 w-full" value={details.data.markup_percent} disabled={!editable} onChange={(event) => details.setData('markup_percent', event.target.value)} /></label>
                                            : <label className="text-sm">Supply target margin percent<TextInput className="mt-1 w-full" value={details.data.margin_percent} disabled={!editable} onChange={(event) => details.setData('margin_percent', event.target.value)} /></label>}
                                        <label className="text-sm">Install pricing
                                            <select className="mt-1 h-12 w-full rounded-md border-gray-300 py-2 text-sm leading-6 shadow-sm" value={details.data.install_pricing_method} disabled={!editable} onChange={(event) => details.setData('install_pricing_method', event.target.value as 'markup' | 'margin')}>
                                                <option value="markup">Markup</option>
                                                <option value="margin">Target gross margin</option>
                                            </select>
                                        </label>
                                        {details.data.install_pricing_method === 'markup'
                                            ? <label className="text-sm">Install markup percent<TextInput className="mt-1 w-full" value={details.data.install_markup_percent} placeholder="Same as supply" disabled={!editable} onChange={(event) => details.setData('install_markup_percent', event.target.value)} /></label>
                                            : <label className="text-sm">Install target margin percent<TextInput className="mt-1 w-full" value={details.data.install_margin_percent} placeholder="Same as supply" disabled={!editable} onChange={(event) => details.setData('install_margin_percent', event.target.value)} /></label>}
                                        <label className="flex items-center gap-2 text-sm md:col-span-2">
                                            <input type="checkbox" checked={details.data.transaction_fee_applicable} disabled={!editable} onChange={(event) => details.setData('transaction_fee_applicable', event.target.checked)} />
                                            A transaction fee applies to this estimate
                                        </label>
                                    </div>
                                    {details.errors.pricing_method ? <p className="text-sm text-destructive">{details.errors.pricing_method}</p> : null}
                                    {details.errors.install_pricing_method ? <p className="text-sm text-destructive">{details.errors.install_pricing_method}</p> : null}
                                    {details.errors.margin_percent ? <p className="text-sm text-destructive">{details.errors.margin_percent}</p> : null}
                                </div>
                            ) : null}
                            {can.viewOpenings ? (
                            <div id="takeoff-openings" className="flex flex-col gap-3">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <h3 className="flex items-center gap-2 text-base font-semibold text-indigo-800 dark:text-indigo-200">
                                            <ListIcon className="size-4" />
                                            Openings
                                        </h3>
                                        <p className="text-sm text-muted-foreground">Every opening on this takeoff is one row. Quotes linked to that opening show beside it. Click a quote to approve it, or click an approved quote to disapprove it. The opening stays linked to that quote.</p>
                                    </div>
                                    {editable && takeoff.openings.length > 0 ? <QuoteRequestDialog takeoffUuid={takeoff.uuid} /> : null}
                                </div>
                                <div className="grid gap-2 md:grid-cols-2">
                                    <TextInput value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Opening tag" />
                                    <select className="h-12 rounded-md border-gray-300 py-2 text-sm leading-6" value={category} onChange={(event) => setCategory(event.target.value)}>
                                        <option value="">All categories</option>
                                        {categoryNames.map((name) => <option key={name} value={name}>{name}</option>)}
                                    </select>
                                    <TextInput value={location} onChange={(event) => setLocation(event.target.value)} placeholder="Location" />
                                    <select className="h-12 rounded-md border-gray-300 py-2 text-sm leading-6" value={scope} onChange={(event) => setScope(event.target.value)}>
                                        <option value="">All scopes</option>
                                        <option value="supply">Supply only</option>
                                        <option value="installation">Installation only</option>
                                        <option value="both">Supply and installation</option>
                                    </select>
                                    <select className="h-12 rounded-md border-gray-300 py-2 text-sm leading-6" value={review} onChange={(event) => setReview(event.target.value)}>
                                        <option value="">All review states</option>
                                        <option value="flagged">Has review flags</option>
                                        <option value="clear">No flags</option>
                                        <option value="active">Active</option>
                                        <option value="excluded">Excluded</option>
                                        <option value="not_applicable">Not applicable</option>
                                    </select>
                                </div>
                                <div className="flex w-full flex-wrap items-center gap-2">
                                    {unsavedCount > 0 ? (
                                        <p className="mr-auto rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm font-semibold text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-100">
                                            {unsavedCount === 1 ? '1 opening is not saved.' : `${unsavedCount} openings are not saved.`} Open Actions and choose Save takeoff to keep them.
                                        </p>
                                    ) : null}
                                    {editable ? (
                                        <Button type="button" variant="create" size="sm" className="ml-auto rounded-full px-4" onClick={addOpening}>
                                            <PlusIcon data-icon="inline-start" />
                                            Add opening
                                        </Button>
                                    ) : null}
                                </div>
                                <div className="max-h-[32rem] overflow-x-auto overflow-y-auto rounded-lg border border-indigo-200 bg-background shadow-sm dark:border-indigo-900">
                                    <table className="w-max min-w-full border-separate border-spacing-0 text-sm">
                                        <colgroup>
                                            <col className="w-12" />
                                            <col className="w-44" />
                                            <col className="w-32" />
                                            <col className="w-36" />
                                            <col className="w-16" />
                                            <col className="w-40" />
                                            <col className="w-40" />
                                            {can.viewOpeningQuotes ? <col className="w-56" /> : null}
                                            {can.viewOpeningProducts ? <col className="w-[42rem]" /> : null}
                                            <col className="w-16" />
                                            {editable ? <col className="w-24" /> : null}
                                        </colgroup>
                                        <thead className="sticky top-0 z-10 text-left text-indigo-950 dark:text-indigo-100">
                                            <tr>
                                                <th className="border-b border-indigo-200 bg-indigo-50 px-3 py-2.5 text-right text-xs font-semibold tracking-wide whitespace-nowrap uppercase dark:border-indigo-900 dark:bg-indigo-950">#</th>
                                                <th className="border-b border-indigo-200 bg-indigo-50 px-3 py-2.5 text-xs font-semibold tracking-wide whitespace-nowrap uppercase dark:border-indigo-900 dark:bg-indigo-950">No.</th>
                                                {['Type', 'Category', 'Qty', 'Size', 'Location'].map((heading) => (
                                                    <th key={heading} className="border-b border-indigo-200 bg-indigo-50 px-3 py-2.5 text-xs font-semibold tracking-wide whitespace-nowrap uppercase dark:border-indigo-900 dark:bg-indigo-950">{heading}</th>
                                                ))}
                                                {can.viewOpeningQuotes ? <th className="border-b border-indigo-200 bg-indigo-50 px-3 py-2.5 text-xs font-semibold tracking-wide whitespace-nowrap uppercase dark:border-indigo-900 dark:bg-indigo-950">Quotes</th> : null}
                                                {can.viewOpeningProducts ? <th className="border-b border-indigo-200 bg-indigo-50 px-3 py-2.5 text-xs font-semibold tracking-wide whitespace-nowrap uppercase dark:border-indigo-900 dark:bg-indigo-950">Products</th> : null}
                                                <th className="border-b border-indigo-200 bg-indigo-50 px-3 py-2.5 text-xs font-semibold tracking-wide whitespace-nowrap uppercase dark:border-indigo-900 dark:bg-indigo-950">Flags</th>
                                                {editable ? <th className="border-b border-indigo-200 bg-indigo-50 px-3 py-2.5 text-right text-xs font-semibold tracking-wide uppercase dark:border-indigo-900 dark:bg-indigo-950">Actions</th> : null}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {filtered.length === 0 ? (
                                                <tr>
                                                    <td className="px-3 py-8 text-center text-muted-foreground" colSpan={openingColumnCount}>No openings yet. Choose Count door or Count window, then click a door on the sheet.</td>
                                                </tr>
                                            ) : null}
                                            {drafts.new ? (
                                                <tr className="cursor-pointer bg-red-50 text-red-950 dark:bg-red-950/50 dark:text-red-100" onClick={() => { setCreating(true); setSelectedOpeningId(null); }}>
                                                    <td className="border-b border-red-100 px-3 py-2.5 text-right font-semibold"> </td>
                                                    <td className="border-b border-red-100 px-3 py-2.5 whitespace-nowrap">
                                                        <span className="inline-flex items-center gap-2 font-semibold">
                                                            <span>{drafts.new.tag || 'New opening'}</span>
                                                            <span className="rounded bg-red-600 px-1.5 py-0.5 text-[11px] font-semibold text-white">Not saved</span>
                                                        </span>
                                                    </td>
                                                    <td className="border-b border-red-100 px-3 py-2.5 whitespace-nowrap">{drafts.new.opening_type === 'window' ? 'Window' : drafts.new.opening_type === 'door' ? 'Door' : drafts.new.opening_type}</td>
                                                    <td className="border-b border-red-100 px-3 py-2.5">{drafts.new.product_category || '—'}</td>
                                                    <td className="border-b border-red-100 px-3 py-2.5 tabular-nums">{drafts.new.quantity}</td>
                                                    <td className="border-b border-red-100 px-3 py-2.5 whitespace-nowrap">{[drafts.new.width, drafts.new.height, drafts.new.depth].filter(Boolean).join(' × ')} {drafts.new.dimension_unit}</td>
                                                    <td className="border-b border-red-100 px-3 py-2.5 dark:border-red-900">{drafts.new.location || '—'}</td>
                                                    {can.viewOpeningQuotes ? <td className="border-b border-red-100 px-3 py-2.5 text-muted-foreground dark:border-red-900">—</td> : null}
                                                    {can.viewOpeningProducts ? <td className="min-w-[42rem] border-b border-red-100 px-3 py-2.5 text-muted-foreground dark:border-red-900">—</td> : null}
                                                    <td className="border-b border-red-100 px-3 py-2.5 text-muted-foreground dark:border-red-900">—</td>
                                                    {editable ? <td className="border-b border-red-100 px-3 py-2.5" /> : null}
                                                </tr>
                                            ) : null}
                                            {filtered.map((opening) => {
                                                const draft = drafts[String(opening.id)];
                                                const unsaved = Boolean(draft);
                                                const tag = draft?.tag ?? opening.tag;
                                                const locationText = draft?.location ?? opening.location;
                                                const quantity = draft?.quantity ?? opening.quantity;
                                                const width = draft?.width || opening.width;
                                                const height = draft?.height || opening.height;
                                                const depth = draft?.depth || opening.depth;
                                                const unit = draft?.dimension_unit ?? opening.dimension_unit;
                                                const kind = draft?.opening_type ?? opening.opening_type;

                                                const rowTone = unsaved
                                                    ? 'bg-red-50 text-red-950 dark:bg-red-950/50 dark:text-red-100'
                                                    : selectedOpeningIds.includes(opening.id)
                                                        ? 'bg-sky-50 dark:bg-sky-950/40'
                                                        : selectedOpeningId === opening.id
                                                            ? 'bg-emerald-50 dark:bg-emerald-950/40'
                                                            : 'bg-background hover:bg-indigo-50/70 dark:hover:bg-indigo-950/40';
                                                const cell = unsaved ? 'border-b border-red-100 px-3 py-2.5 align-top' : 'border-b border-border px-3 py-2.5 align-top';
                                                const typeLabel = kind === 'door' ? (opening.door_type || 'Door') : kind === 'window' ? 'Window' : kind;

                                                return (
                                                <tr key={opening.id} className={`cursor-pointer ${rowTone}`} onClick={() => editable ? editOpening(opening.id) : openOpening(opening.id)}>
                                                    <td className={`${cell} text-right font-semibold tabular-nums text-muted-foreground`}>{countMark(opening.callout, lineByOpening.get(opening.id) ?? 1)}</td>
                                                    <td className={`${cell} whitespace-nowrap`}>
                                                        <span className="inline-flex items-center gap-2 font-medium">
                                                            <span>{opening.is_bulk ? `Bulk ${tag ?? ''}`.trim() : tag}</span>
                                                            {unsaved ? <span className="rounded bg-red-600 px-1.5 py-0.5 text-[11px] font-semibold text-white">Not saved</span> : null}
                                                        </span>
                                                    </td>
                                                    <td className={`${cell} whitespace-nowrap`}>
                                                        <span className="inline-flex rounded-md bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-950 dark:bg-indigo-950 dark:text-indigo-100">{typeLabel}</span>
                                                    </td>
                                                    <td className={cell}>{draft?.product_category || opening.product_category || '—'}</td>
                                                    <td className={`${cell} tabular-nums`}>{quantity}</td>
                                                    <td className={`${cell} whitespace-nowrap`}>{[width, height, depth].filter(Boolean).join(' × ')} {unit}</td>
                                                    <td className={`${cell} ${selectedOpeningId === opening.id ? 'font-medium' : ''}`}>{locationText || '—'}</td>
                                                    {can.viewOpeningQuotes ? <td className={cell}><OpeningQuotes quotes={supplierQuotations} openingId={opening.id} takeoffUuid={takeoff.uuid} editable={editable} /></td> : null}
                                                    {can.viewOpeningProducts ? <td className={`${cell} min-w-[42rem]`}><OpeningProducts inclusions={opening.inclusions ?? []} opening={opening} quotes={supplierQuotations} takeoffUuid={takeoff.uuid} editable={editable && can.pricing} showPricing={can.pricing} /></td> : null}
                                                    <td className={`${cell} tabular-nums`}>{opening.flags.length || '—'}</td>
                                                    {editable ? (
                                                        <td className={cell}>
                                                            <div className="flex justify-end gap-1">
                                                            <ActionHint hint="Edit opening">
                                                            <Button
                                                                type="button"
                                                                size="icon"
                                                                variant="outline"
                                                                className="size-8 rounded-lg"
                                                                aria-label={`Edit ${tag || 'opening'}`}
                                                                onClick={(event) => {
                                                                    event.stopPropagation();
                                                                    editOpening(opening.id);
                                                                }}
                                                            >
                                                                <PencilIcon className="size-4" />
                                                            </Button>
                                                            </ActionHint>
                                                            <ActionHint hint="Remove opening">
                                                            <Button
                                                                type="button"
                                                                size="icon"
                                                                variant="ghost"
                                                                className="size-8 rounded-lg text-red-600 hover:bg-red-50 hover:text-red-700"
                                                                aria-label={`Remove ${tag || 'opening'}`}
                                                                onClick={(event) => {
                                                                    event.stopPropagation();

                                                                    if (selectedOpeningId === opening.id) {
                                                                        setSelectedOpeningId(null);
                                                                    }

                                                                    setDrafts((current) => {
                                                                        if (!(String(opening.id) in current)) {
                                                                            return current;
                                                                        }

                                                                        const next = { ...current };
                                                                        delete next[String(opening.id)];

                                                                        return next;
                                                                    });
                                                                    router.delete(route('admin.takeoffs.openings.destroy', [takeoff.uuid, opening.id]), { preserveScroll: true });
                                                                    if (editingOpeningId === opening.id) {
                                                                        closeOpeningEditor();
                                                                    }
                                                                }}
                                                            >
                                                                <Trash2Icon className="size-4" />
                                                            </Button>
                                                            </ActionHint>
                                                            </div>
                                                        </td>
                                                    ) : null}
                                                </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                                <dl className="grid grid-cols-2 rounded-md border bg-muted/40 px-2 py-3 lg:grid-cols-4">
                                    {([
                                        ['Total doors', openingTotals.doors],
                                        ['Total windows', openingTotals.windows],
                                        ['Total quantity', openingTotals.total],
                                        ['Openings', openingTotals.openings],
                                    ] as const).map(([label, value]) => (
                                        <div key={label} className="px-4 even:border-l even:border-border lg:[&:nth-child(4n+3)]:border-l lg:[&:nth-child(4n+3)]:border-border lg:[&:nth-child(4n+1)]:border-l-0">
                                            <dt className="text-xs uppercase tracking-wide text-muted-foreground">{label}</dt>
                                            <dd className="mt-1 text-right text-lg font-semibold tabular-nums">{value}</dd>
                                        </div>
                                    ))}
                                </dl>
                                {can.pricing ? (
                                    <div className="rounded-md border bg-muted/40 px-4 py-3">
                                        <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">Door prices by state</p>
                                        {doorPricesByState.length === 0 ? (
                                            <p className="mt-2 text-sm text-muted-foreground">No door prices selected yet.</p>
                                        ) : (
                                            <ul className="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                                {doorPricesByState.map((row) => (
                                                    <li key={row.state} className="flex items-baseline justify-between gap-3">
                                                        <span className="text-sm font-medium text-foreground">{row.state}</span>
                                                        <span className="text-lg font-semibold tabular-nums">{money(row.total.toFixed(2))}</span>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                ) : null}
                                {editable ? (
                                    <form className="space-y-2 rounded-md border p-3" onSubmit={previewImport}>
                                        <p className="text-sm font-medium">Spreadsheet import</p>
                                        <a className="text-sm text-indigo-700 dark:text-indigo-300" href={route('admin.takeoffs.import-template')}>Download the import template</a>
                                        <input type="file" accept=".csv,text/csv" onChange={(event) => setImportFile(event.target.files?.[0] ?? null)} />
                                        <label className="block text-sm">Duplicate tags
                                            <select className="mt-1 h-12 w-full rounded-md border-gray-300 py-2 text-sm leading-6" value={duplicateMode} onChange={(event) => setDuplicateMode(event.target.value as 'reject' | 'flag')}>
                                                <option value="reject">Reject the file</option>
                                                <option value="flag">Import and keep them flagged</option>
                                            </select>
                                        </label>
                                        <Button type="submit" variant="outline" size="sm">Preview import</Button>
                                        {importPreview ? (
                                            <div className="space-y-1 text-sm">
                                                <p>{importPreview.rows?.length ?? 0} valid row(s). {importPreview.errors?.length ?? 0} error row(s).</p>
                                                {importPreview.errors?.map((error) => <p key={error.row} className="text-destructive">Row {error.row}: {error.messages.join(' ')}</p>)}
                                                {importPreview.duplicates?.map((message) => <p key={message}>{message}</p>)}
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="create"
                                                    disabled={!importFile || (importPreview.errors?.length ?? 0) > 0 || (duplicateMode === 'reject' && (importPreview.duplicates?.length ?? 0) > 0)}
                                                    onClick={() => {
                                                        if (!importFile) {
                                                            return;
                                                        }

                                                        const data = new FormData();
                                                        data.append('file', importFile);
                                                        data.append('duplicate_mode', duplicateMode);
                                                        router.post(route('admin.takeoffs.import', takeoff.uuid), data, { forceFormData: true, preserveScroll: true });
                                                    }}
                                                >
                                                    Import
                                                </Button>
                                            </div>
                                        ) : null}
                                    </form>
                                ) : null}
                            </div>
                            ) : null}
                            {can.viewOpenings && rowForm && editingOpening ? (
                                <OpeningRowDialog
                                    open
                                    title={editingOpening.is_bulk ? `Bulk ${rowForm.tag}`.trim() || editingOpening.label : rowForm.tag || editingOpening.label}
                                    form={rowForm}
                                    errors={rowErrors}
                                    saving={rowSaving}
                                    onChange={(patch) => {
                                        setRowForm((current) => current ? { ...current, ...patch } : current);
                                        setRowErrors((current) => {
                                            const next = { ...current };

                                            Object.keys(patch).forEach((key) => {
                                                delete next[key];
                                            });

                                            return next;
                                        });
                                    }}
                                    onClose={closeOpeningEditor}
                                    onSave={saveOpeningRow}
                                    takeoffUuid={takeoff.uuid}
                                    openingId={editingOpening.id}
                                    inclusions={editingOpening.inclusions ?? []}
                                    quotes={supplierQuotations}
                                    canConfigure={editable && can.pricing}
                                />
                            ) : null}
                            </div>
                    </div>
                ) : null}

                {section === 'assemblies' ? (
                    <div className="space-y-4">
                        <section className="rounded-xl border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-900 dark:bg-amber-950/30">
                            <div className="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                                <div className="min-w-0 max-w-2xl">
                                    <h2 className="text-base font-semibold text-amber-950 dark:text-amber-100">Assemblies</h2>
                                    <p className="mt-1 text-sm text-muted-foreground">Check the openings, then group them. Matching openings can be grouped together. A manual group with different configurations stays separate and shows a warning. One-time costs, such as freight, are not multiplied by quantity.</p>
                                </div>
                                {editable ? (
                                    <div className="flex shrink-0 flex-col items-stretch gap-2 sm:items-end">
                                        <Button type="button" variant="outline" size="xs" onClick={() => router.post(route('admin.takeoffs.groups.auto', takeoff.uuid), {}, { preserveScroll: true })}>Group matching openings</Button>
                                        <div className="flex items-center gap-2">
                                            <TextInput value={groupName} onChange={(event) => setGroupName(event.target.value)} placeholder="Group name" className="h-8 w-36 text-sm" />
                                            <Button type="button" variant="create" size="xs" disabled={checked.length === 0} onClick={() => router.post(route('admin.takeoffs.groups.store', takeoff.uuid), { name: groupName, opening_ids: checked }, { preserveScroll: true })}>
                                                Group selected{checked.length > 0 ? ` (${checked.length})` : ''}
                                            </Button>
                                        </div>
                                    </div>
                                ) : null}
                            </div>
                        </section>

                        <div className="grid gap-4 xl:grid-cols-2">
                            <section className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 dark:border-emerald-900 dark:bg-emerald-950/30">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <h3 className="font-medium text-emerald-800 dark:text-emerald-200">1. Choose openings</h3>
                                        <p className="text-xs text-muted-foreground">Select the openings that belong in one assembly.</p>
                                    </div>
                                    <p className="shrink-0 text-xs font-medium text-emerald-800 dark:text-emerald-200">{checked.length} selected</p>
                                </div>
                                {takeoff.openings.length === 0 ? (
                                    <p className="mt-3 text-sm text-muted-foreground">No openings on this takeoff yet.</p>
                                ) : (
                                    <ul className="mt-3 flex max-h-80 flex-col gap-1.5 overflow-auto">
                                        {takeoff.openings.map((opening) => {
                                            const assembly = takeoff.groups.find((group) => group.opening_ids.includes(opening.id));

                                            return (
                                                <li key={opening.id}>
                                                    <label className="flex items-start gap-2 rounded-lg border border-emerald-200/80 bg-background/80 px-2.5 py-2 text-sm dark:border-emerald-900">
                                                        <input
                                                            type="checkbox"
                                                            className="mt-0.5"
                                                            checked={checked.includes(opening.id)}
                                                            onChange={(event) => setChecked((current) => event.target.checked ? [...current, opening.id] : current.filter((id) => id !== opening.id))}
                                                        />
                                                        <span className="min-w-0 flex-1">
                                                            <span className="block font-medium text-foreground">{opening.label}</span>
                                                            <span className="block truncate text-xs text-muted-foreground">{openingSpecs(opening)}</span>
                                                        </span>
                                                        {assembly ? <Badge variant="outline" className="shrink-0">{assembly.name}</Badge> : null}
                                                    </label>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                )}
                            </section>

                            <section className="rounded-xl border border-amber-200 bg-background p-4 dark:border-amber-900">
                                <h3 className="font-medium text-amber-950 dark:text-amber-100">2. Assemblies</h3>
                                <p className="text-xs text-muted-foreground">Each assembly keeps its openings and costs together.</p>
                                {takeoff.groups.length === 0 ? (
                                    <p className="mt-3 text-sm text-muted-foreground">No assemblies yet. Group matching openings, or select openings and name a group.</p>
                                ) : (
                                    <div className="mt-3 space-y-3">
                                        {takeoff.groups.map((group) => (
                                            <div key={group.id} className="rounded-lg border border-amber-200 bg-amber-50/70 p-3 dark:border-amber-900 dark:bg-amber-950/30">
                                                <div className="flex items-start justify-between gap-3">
                                                    <div className="min-w-0">
                                                        <h4 className="font-medium">{group.name}</h4>
                                                        <div className="mt-1 flex flex-wrap gap-1">
                                                            {group.manual ? <Badge variant="outline">Manual</Badge> : <Badge variant="outline">Matched</Badge>}
                                                            {group.mismatch ? <Badge variant="outline">Configurations differ</Badge> : null}
                                                        </div>
                                                    </div>
                                                    {editable ? (
                                                        <Button type="button" variant="outline" size="xs" className="shrink-0" onClick={() => router.delete(route('admin.takeoffs.groups.destroy', [takeoff.uuid, group.id]), { preserveScroll: true })}>Ungroup</Button>
                                                    ) : null}
                                                </div>
                                                <p className="mt-2 text-sm">{group.opening_ids.map((id) => takeoff.openings.find((opening) => opening.id === id)?.label).filter(Boolean).join(', ') || 'No openings'}</p>
                                                {group.mismatch ? <p className="mt-1 text-xs text-amber-800 dark:text-amber-200">These openings are not the same configuration. Review them before pricing the group.</p> : null}
                                                {group.estimate ? (
                                                    <dl className="mt-2 grid grid-cols-3 gap-2 text-xs">
                                                        <div>
                                                            <dt className="text-muted-foreground">Quantity</dt>
                                                            <dd className="font-medium">{group.estimate.quantity}</dd>
                                                        </div>
                                                        <div>
                                                            <dt className="text-muted-foreground">Cost</dt>
                                                            <dd className="font-medium">{money(group.estimate.cost)}</dd>
                                                        </div>
                                                        <div>
                                                            <dt className="text-muted-foreground">Selling</dt>
                                                            <dd className="font-medium">{money(group.estimate.selling)}</dd>
                                                        </div>
                                                    </dl>
                                                ) : null}
                                                {can.pricing ? <CostForm takeoffUuid={takeoff.uuid} groupId={group.id} products={costProducts} /> : null}
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </section>
                        </div>

                        <section className="rounded-xl border p-4">
                            <h3 className="font-medium">Opening costs</h3>
                            {can.pricing && selected ? (
                                <>
                                    <p className="text-xs text-muted-foreground">Add a unit cost for {selected.label}. One-time costs stay flat when the quantity changes.</p>
                                    <CostForm takeoffUuid={takeoff.uuid} openingId={selected.id} products={costProducts} />
                                    <div className="mt-4">
                                        <OpeningInclusions
                                            takeoffUuid={takeoff.uuid}
                                            openingId={selected.id}
                                            inclusions={selected.inclusions ?? []}
                                            quotes={takeoff.supplier_quotes}
                                            canEdit={editable}
                                        />
                                    </div>
                                </>
                            ) : (
                                <p className="mt-1 text-sm text-muted-foreground">Select an opening on the schedule to add its unit costs.</p>
                            )}
                        </section>

                        <section className="rounded-xl border border-violet-200 bg-violet-50/70 p-4 dark:border-violet-900 dark:bg-violet-950/30">
                            <h3 className="font-medium text-violet-800 dark:text-violet-200">Assembly templates</h3>
                            <p className="text-sm text-muted-foreground">Applying a template copies it onto the selected opening. Later template edits do not change this estimate.</p>
                            {templates.length === 0 ? (
                                <p className="mt-3 text-sm text-muted-foreground">No templates saved yet.</p>
                            ) : (
                                <ul className="mt-3 divide-y divide-violet-200 dark:divide-violet-900">
                                    {templates.map((template) => (
                                        <li key={template.id} className="flex items-center justify-between gap-3 py-2">
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium">{template.name}</p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {[template.opening_type, template.frame_type, template.hardware_set, template.glazing].filter(Boolean).join(' · ') || 'No details'}
                                                </p>
                                            </div>
                                            {editable && selected ? (
                                                <Button type="button" size="xs" variant="outline" className="shrink-0" onClick={() => router.post(route('admin.takeoffs.templates.apply', [takeoff.uuid, selected.id]), { template_id: template.id }, { preserveScroll: true })}>Apply</Button>
                                            ) : null}
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {editable && !selected ? <p className="mt-2 text-xs text-muted-foreground">Select an opening on the schedule before applying a template.</p> : null}
                            {editable ? (
                                <form className="mt-3 border-t border-violet-200 pt-3 dark:border-violet-900" onSubmit={(event) => {
                                    event.preventDefault();
                                    const data = Object.fromEntries(new FormData(event.currentTarget).entries());
                                    router.post(route('admin.takeoffs.templates.store', takeoff.uuid), {
                                        ...data,
                                        default_costs: data.amount ? [{ kind: 'material', basis: 'per_unit', amount: data.amount, description: data.name }] : [],
                                    }, { preserveScroll: true });
                                    event.currentTarget.reset();
                                }}>
                                    <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                        <TextInput name="name" placeholder="Template name" required className="h-8 text-sm" />
                                        <select name="opening_type" className="h-12 rounded-md border-gray-300 py-2 text-sm leading-6" defaultValue="door"><option value="door">Door</option><option value="window">Window</option></select>
                                        <TextInput name="frame_type" placeholder="Frame" className="h-8 text-sm" />
                                        <TextInput name="hardware_set" placeholder="Hardware" className="h-8 text-sm" />
                                        <TextInput name="glazing" placeholder="Glazing" className="h-8 text-sm" />
                                        <TextInput name="amount" placeholder="Default material cost" className="h-8 text-sm" />
                                    </div>
                                    <div className="mt-2 flex justify-end">
                                        <Button type="submit" variant="create" size="xs">Save template</Button>
                                    </div>
                                </form>
                            ) : null}
                        </section>
                    </div>
                ) : null}

                {section === 'review' ? (
                    <div className="space-y-2">
                        {takeoff.flags.length === 0 ? <p className="text-sm">No review flags.</p> : null}
                        {takeoff.flags.map((flag, index) => (
                            <button key={`${flag.code}-${flag.opening_id}-${index}`} type="button" className="block w-full rounded-md border p-3 text-left text-sm" onClick={() => { if (flag.opening_id) { openOpening(flag.opening_id); setSection('workspace'); } }}>
                                {flag.message}
                            </button>
                        ))}
                        {takeoff.previous ? (
                            <div className="rounded-md border p-3 text-sm border-sky-200 bg-sky-50/70 dark:border-sky-900 dark:bg-sky-950/30">
                                <h3 className="font-medium text-sky-800 dark:text-sky-200">Compared with revision {takeoff.previous.revision_number}</h3>
                                <p>Added: {takeoff.previous.diff.added.map((item) => item.label).join(', ') || 'None'}</p>
                                <p>Removed: {takeoff.previous.diff.removed.map((item) => item.label).join(', ') || 'None'}</p>
                                <p>Changed: {takeoff.previous.diff.changed.map((item) => item.label).join(', ') || 'None'}</p>
                                <p className="mt-2">Previous documents, for a manual comparison:</p>
                                <ul>
                                    {takeoff.previous.documents.map((document) => <li key={document.id}><a className="text-indigo-700" href={document.download_url ?? '#'}>{document.original_filename}</a></li>)}
                                </ul>
                                <Link className="text-indigo-700" href={route('admin.takeoffs.show', takeoff.previous.uuid)}>Open revision {takeoff.previous.revision_number}</Link>
                            </div>
                        ) : null}
                    </div>
                ) : null}

                {section === 'convert' ? (
                    <div className="space-y-3">
                        {can.convert ? (
                            <>
                                <p className="text-sm text-muted-foreground">Selling prices are copied onto the quotation. Internal costs and supplier files stay on the takeoff. Later takeoff edits do not change the quotation unless you replace the transferred lines.</p>
                                <select className="h-12 w-full rounded-md border-gray-300 py-2 text-sm leading-6" value={quotationId} onChange={(event) => setQuotationId(event.target.value)}>
                                    {quotations.map((quotation) => <option key={quotation.id} value={quotation.id}>{quotation.number} — {quotation.title}</option>)}
                                </select>
                                <Button type="button" variant="outline" size="sm" onClick={() => void loadPreview()}>Preview lines</Button>
                                {previewError ? <p className="text-sm text-destructive">{previewError}</p> : null}
                                {lines.map((line) => (
                                    <label key={line.key} className={`block rounded-md border p-3 text-sm ${line.flags.length ? 'border-amber-400' : ''}`}>
                                        <input type="checkbox" checked={chosen.includes(line.key)} onChange={(event) => setChosen((current) => event.target.checked ? [...current, line.key] : current.filter((key) => key !== line.key))} />
                                        <span className="ml-2 font-medium">{line.label}</span>
                                        <span className="ml-2">Qty {line.quantity}</span>
                                        <span className="ml-2">{money(line.extended)}</span>
                                        {line.already_transferred ? <Badge variant="outline">Already transferred</Badge> : null}
                                        <p>{line.description}</p>
                                        <p>{line.scope}</p>
                                        {line.flags.map((flag) => <p key={flag.code} className="text-amber-700">{flag.message}</p>)}
                                    </label>
                                ))}
                                <label className="flex items-center gap-2 text-sm">
                                    <input type="checkbox" checked={replace} onChange={(event) => setReplace(event.target.checked)} />
                                    Replace previously transferred lines
                                </label>
                                <Button type="button" variant="create" size="sm" disabled={chosen.length === 0 || !quotationId} onClick={() => router.post(route('admin.takeoffs.convert', takeoff.uuid), { quotation_id: Number(quotationId), keys: chosen, replace }, { preserveScroll: true })}>
                                    <PlusIcon data-icon="inline-start" />
                                    Add to quotation
                                </Button>
                            </>
                        ) : <p className="text-sm">Quotation conversion is available to admins who can update quotations and see takeoff pricing.</p>}
                    </div>
                ) : null}

                {section === 'history' ? (
                    <ul className="space-y-2 text-sm">
                        {takeoff.audits.map((audit) => (
                            <li key={audit.id} className="rounded-md border p-3">
                                <span className="font-medium">{audit.summary}</span>
                                <span className="text-muted-foreground"> · {audit.user ?? 'System'} · {audit.created_at ?? ''}</span>
                            </li>
                        ))}
                    </ul>
                ) : null}

                {can.viewRevisions ? (
                <div id="takeoff-revisions" className="flex flex-col gap-3 rounded-lg border border-rose-200 bg-rose-50/70 p-3 dark:border-rose-900 dark:bg-rose-950/30">
                    <div className="flex items-center justify-between gap-3">
                        <div>
                            <h3 className="flex items-center gap-2 text-base font-semibold text-rose-800 dark:text-rose-200">
                                <HistoryIcon className="size-4" />
                                Revisions
                            </h3>
                            <p className="text-sm text-muted-foreground">Each revision keeps its number, status, date, and notes. The latest one is the takeoff status.</p>
                        </div>
                        {editable ? (
                            <Button type="button" variant="create" size="sm" className="shrink-0 rounded-lg" onClick={() => {
                                const latest = details.data.revisions.at(-1);
                                const nextNumber = String((Number(latest?.number) || takeoff.revision_number || 0) + 1);
                                setRevisionFocus(details.data.revisions.length);
                                applyRevisions([...details.data.revisions, {
                                    id: null,
                                    number: nextNumber,
                                    status: latest?.status ?? details.data.status,
                                    revised_by: currentUserName,
                                    notes: '',
                                    revised_on: todayInputValue(),
                                }]);
                            }}>
                                <PlusIcon data-icon="inline-start" />
                                Add revision
                            </Button>
                        ) : null}
                    </div>
                    {details.data.revisions.length === 0 ? <p className="text-sm text-muted-foreground">No revisions yet.</p> : null}
                    <div className="grid gap-2">
                        {details.data.revisions.map((revision, index) => (
                            <div key={revision.id ?? `new-${index}`} className="flex flex-wrap items-end gap-2">
                                <label className="w-24 shrink-0 text-sm">Number
                                    <TextInput
                                        className="mt-1 h-12 w-full text-sm"
                                        inputMode="numeric"
                                        value={revision.number}
                                        disabled={!editable}
                                        isFocused={revisionFocus === index}
                                        onChange={(event) => applyRevisions(details.data.revisions.map((item, itemIndex) => itemIndex === index ? { ...item, number: event.target.value.replace(/\D/g, '').slice(0, 4) } : item))}
                                    />
                                </label>
                                <label className="w-40 shrink-0 text-sm">Status
                                    <select
                                        className="mt-1 h-12 w-full rounded-md border-gray-300 py-2 text-sm leading-6 shadow-sm disabled:cursor-not-allowed disabled:bg-muted"
                                        value={revision.status}
                                        disabled={!editable}
                                        onChange={(event) => applyRevisions(details.data.revisions.map((item, itemIndex) => itemIndex === index ? { ...item, status: event.target.value } : item))}
                                    >
                                        {Object.entries(statusLabel).map(([value, label]) => <option key={value} value={value} disabled={value === 'approved' && !can.approve}>{label}</option>)}
                                    </select>
                                </label>
                                <label className="w-40 shrink-0 text-sm">Date
                                    <DateMaskInput
                                        className="mt-1 h-12 w-full text-sm"
                                        value={revision.revised_on}
                                        disabled={!editable}
                                        onValueChange={(value) => applyRevisions(details.data.revisions.map((item, itemIndex) => itemIndex === index ? { ...item, revised_on: value } : item))}
                                    />
                                </label>
                                <label className="w-44 shrink-0 text-sm">User
                                    <TextInput className="mt-1 h-12 w-full text-sm disabled:cursor-not-allowed disabled:bg-muted disabled:text-muted-foreground" value={revision.revised_by} disabled />
                                </label>
                                <label className="min-w-48 flex-1 text-sm">Notes
                                    <TextInput
                                        className="mt-1 h-12 w-full text-sm"
                                        value={revision.notes}
                                        disabled={!editable}
                                        onChange={(event) => applyRevisions(details.data.revisions.map((item, itemIndex) => itemIndex === index ? { ...item, notes: event.target.value } : item))}
                                    />
                                </label>
                                {editable ? (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-12 shrink-0 rounded-lg text-red-600 hover:bg-red-50 hover:text-red-700"
                                        aria-label={`Remove revision ${revision.number || index + 1}`}
                                        onClick={() => applyRevisions(details.data.revisions.filter((_, itemIndex) => itemIndex !== index))}
                                    >
                                        <Trash2Icon className="size-4" />
                                    </Button>
                                ) : null}
                            </div>
                        ))}
                    </div>
                    {details.errors.status ? <p className="text-sm text-destructive">{details.errors.status}</p> : null}
                </div>
                ) : null}
            </div>
        </AuthenticatedLayout>
    );
}

function Estimate({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-md border p-3">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="text-lg font-semibold">{value}</p>
        </div>
    );
}

function CostForm({ takeoffUuid, openingId, groupId, products = [] }: { takeoffUuid: string; openingId?: number; groupId?: number; products?: { id: number; name: string; sku: string | null }[] }) {
    return (
        <form className="mt-3" onSubmit={(event) => {
            event.preventDefault();
            const data = Object.fromEntries(new FormData(event.currentTarget).entries());
            router.post(route('admin.takeoffs.costs.store', takeoffUuid), {
                ...data,
                product_id: data.product_id || null,
                opening_id: openingId ?? null,
                group_id: groupId ?? null,
            }, { preserveScroll: true });
            event.currentTarget.reset();
        }}>
            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <select name="kind" className="h-12 rounded-md border-gray-300 py-2 text-sm leading-6" defaultValue="material">
                    <option value="material">Material</option>
                    <option value="labor">Labor</option>
                    <option value="freight">Freight</option>
                    <option value="handling">Handling</option>
                    <option value="equipment">Equipment</option>
                    <option value="subcontract">Subcontract</option>
                    <option value="contingency">Contingency</option>
                    <option value="transaction_fee">Transaction fee</option>
                    <option value="other">Other</option>
                </select>
                <select name="price_scope" className="h-12 rounded-md border-gray-300 py-2 text-sm leading-6" defaultValue="supply">
                    <option value="supply">Supply</option>
                    <option value="install">Install</option>
                    <option value="fee">Fee, not marked up</option>
                </select>
                <select name="basis" className="h-12 rounded-md border-gray-300 py-2 text-sm leading-6" defaultValue="per_unit">
                    <option value="per_unit">Per unit</option>
                    <option value="one_time">One time</option>
                </select>
                <select name="product_id" className="h-12 rounded-md border-gray-300 py-2 text-sm leading-6" defaultValue="">
                    <option value="">No catalog product</option>
                    {products.map((product) => (
                        <option key={product.id} value={product.id}>{product.sku ? `${product.sku} · ${product.name}` : product.name}</option>
                    ))}
                </select>
                <TextInput name="amount" placeholder="Amount" className="h-8 text-sm" />
                <TextInput name="labor_hours" placeholder="Labor hours" className="h-8 text-sm" />
                <TextInput name="hourly_rate" placeholder="Hourly rate" className="h-8 text-sm" />
                <TextInput name="description" placeholder="Description" className="h-8 text-sm" />
            </div>
            <div className="mt-2 flex justify-end">
                <Button type="submit" variant="outline" size="xs">Add cost</Button>
            </div>
        </form>
    );
}
