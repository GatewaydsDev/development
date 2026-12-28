import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import FormActionFab from '@/Components/FormActionFab';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import MaskedDecimalInput from '@/Components/MaskedDecimalInput';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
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
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { cn } from '@/lib/utils';
import PhoneInput, { formatPhoneNumber } from '@/Components/PhoneInput';
import CreatableSelect from '@/Components/CreatableSelect';
import RfqSection from '@/Pages/Admin/SupplierQuotations/Rfq';
import { notesToHtml } from '@/lib/notesHtml';
import OpeningLinePicker, { type OpeningLine } from '@/Pages/Admin/SupplierQuotations/OpeningLinePicker';
import { productSummaryLine } from '@/Pages/Admin/Takeoffs/Partials/ProductPicker';
import { money } from '@/Pages/Admin/Takeoffs/types';
import type { CatalogProduct } from '@/Pages/Admin/Takeoffs/Partials/OpeningInclusions';
import type { PageProps } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/Components/ui/collapsible';
import { BadgeDollarSignIcon, ChevronRightIcon, FileSearchIcon, FileTextIcon, HistoryIcon, PlusIcon, Trash2Icon, type LucideIcon } from 'lucide-react';
import { FormEvent, useMemo, useRef, useState, type ReactNode } from 'react';
import { toast } from 'sonner';

type QuoteProduct = {
    product_id: string;
    unit_price: string;
    notes: string;
};

type SupplierEmail = { id: number; email: string; label: string; is_primary: boolean };
type SupplierOption = { id: number; label: string; manufacturer_id: number | null; company?: string; contact?: string; email?: string; emails?: SupplierEmail[] };
type ManufacturerOption = { id: number; name: string };
type CatalogItem = CatalogProduct & { manufacturer_id?: number | null };
type CompanyOption = { id: number; name: string };

type QuoteRevision = {
    label: string;
    notes: string;
    revised_by: string;
    revised_on: string;
};

type QuoteDraft = {
    clientKey: string;
    contact_id: string;
    quote_number: string;
    opening_ids: string[];
    revisions: QuoteRevision[];
    quote_date: string;
    expires_at: string;
    included_scope: string;
    exclusions: string;
    pricing_notes: string;
    products: QuoteProduct[];
    opening_lines: OpeningLine[];
    file: File | null;
};

type PageForm = {
    takeoff_id: string;
    quotes: QuoteDraft[];
};

type TakeoffOption = {
    id: number;
    label: string;
    title?: string;
    project_id?: number | null;
    project_label?: string | null;
    project_name?: string | null;
    project_number?: string | null;
    openings?: { id: number; label: string; opening_type?: string | null; quantity?: string | null; fire_requirement?: string | null; ballistic_requirement?: string | null; scheduled_thickness?: string | null }[];
    used_supplier_ids?: number[];
    nda?: boolean;
};

type Quotation = {
    uuid: string;
    takeoff_id: number;
    contact_id: number | null;
    supplier_name: string;
    quote_number: string | null;
    opening_ids?: number[];
    revisions: QuoteRevision[];
    quote_date: string | null;
    expires_at: string | null;
    included_scope: string | null;
    exclusions: string | null;
    pricing_notes: string | null;
    original_filename: string | null;
    file_url: string | null;
    products: { product_id: number; product_name: string | null; unit_price: string; notes: string | null }[];
    opening_lines?: { opening_id: number; product_id: number | null; service_id: number | null; unit_price: string; notes: string | null }[];
    email_category?: string | null;
};

const fieldClass = 'mt-1 h-11 w-full text-sm';

const sectionTones = {
    sky: {
        section: 'border-sky-200 bg-sky-50/70 dark:border-sky-900 dark:bg-sky-950/30',
        icon: 'bg-sky-600 text-white',
        title: 'text-sky-800 dark:text-sky-200',
    },
    emerald: {
        section: 'border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30',
        icon: 'bg-emerald-600 text-white',
        title: 'text-emerald-800 dark:text-emerald-200',
    },
    amber: {
        section: 'border-amber-200 bg-amber-50/70 dark:border-amber-900 dark:bg-amber-950/30',
        icon: 'bg-amber-600 text-white',
        title: 'text-amber-800 dark:text-amber-200',
    },
    rose: {
        section: 'border-rose-200 bg-rose-50/70 dark:border-rose-900 dark:bg-rose-950/30',
        icon: 'bg-rose-600 text-white',
        title: 'text-rose-800 dark:text-rose-200',
    },
    violet: {
        section: 'border-violet-200 bg-violet-50/70 dark:border-violet-900 dark:bg-violet-950/30',
        icon: 'bg-violet-600 text-white',
        title: 'text-violet-800 dark:text-violet-200',
    },
} as const;

function Section({
    title,
    icon: Icon,
    tone,
    children,
}: {
    title: string;
    icon: LucideIcon;
    tone: keyof typeof sectionTones;
    children: ReactNode;
}) {
    const colors = sectionTones[tone];

    return (
        <section className={cn('min-w-0 overflow-hidden rounded-lg border p-4', colors.section)}>
            <h3 className={cn('mb-3 flex items-center gap-2 text-sm font-semibold', colors.title)}>
                <span className={cn('flex size-7 items-center justify-center rounded-md', colors.icon)}>
                    <Icon className="size-4" />
                </span>
                {title}
            </h3>
            {children}
        </section>
    );
}

function findingTerms(link: { keyword?: string | null; matched?: string | null }) {
    return [...new Set(
        [link.keyword, link.matched]
            .flatMap((value) => (value ?? '').split(','))
            .map((term) => term.trim())
            .filter((term) => term !== ''),
    )].sort((left, right) => right.length - left.length);
}

function MarkedFinding({ text, terms }: { text: string; terms: string[] }) {
    const lookup = new Set(terms.map((term) => term.toLowerCase()));
    const parts = terms.length === 0
        ? [text]
        : text.split(new RegExp(`(${terms.map((term) => term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')})`, 'ig'));

    return (
        <p className="whitespace-pre-wrap text-sm leading-6">
            {parts.map((part, index) => (
                lookup.has(part.toLowerCase())
                    ? <mark key={index} className="rounded-sm bg-amber-300 px-0.5 font-semibold text-amber-950">{part}</mark>
                    : <span key={index}>{part}</span>
            ))}
        </p>
    );
}

const emptySupplier = {
    first_name: '',
    last_name: '',
    job_title: '',
    company_id: '',
    manufacturer_id: '',
    phone_number: '',
    country: 'US',
    email_address: '',
    product_name: '',
    service_name: '',
};

function nextQuoteKey(): string {
    return `quote-${Math.random().toString(36).slice(2, 10)}`;
}

function quoteTabLabel(quote: QuoteDraft, index: number): string {
    const number = quote.quote_number.trim();

    return number || `Quote ${index + 1}`;
}

function quoteItemTotal(quote: QuoteDraft): { count: number; total: number } {
    const lines = [
        ...quote.products.filter((line) => line.product_id),
        ...quote.opening_lines.filter((line) => quote.opening_ids.includes(line.opening_id) && (line.product_id || line.service_id)),
    ];

    return {
        count: lines.length,
        total: lines.reduce((sum, line) => sum + (Number(line.unit_price.replace(/[$,\s]/g, '')) || 0), 0),
    };
}

function QuoteHeading({ quote, index }: { quote: QuoteDraft; index: number }) {
    const summary = quoteItemTotal(quote);

    return (
        <div>
            <h3 className="text-base font-semibold text-foreground">{quoteTabLabel(quote, index)}</h3>
            <p className="text-sm tabular-nums text-muted-foreground">
                {summary.count} {summary.count === 1 ? 'item' : 'items'} · {summary.count === 0 ? '—' : money(summary.total.toFixed(2))}
            </p>
        </div>
    );
}

function followingQuoteNumber(seed: string, used: string[]): string {
    const match = seed.match(/^(.*?)(\d+)$/);

    if (!match) {
        return used.includes(seed) ? '' : seed;
    }

    const prefix = match[1];
    const width = match[2].length;
    let highest = Number(match[2]) - 1;

    used.forEach((number) => {
        const current = number.trim().match(/^(.*?)(\d+)$/);

        if (!current || current[1] !== prefix) {
            return;
        }

        highest = Math.max(highest, Number(current[2]));
    });

    return `${prefix}${String(highest + 1).padStart(width, '0')}`;
}

function supplierTaken(supplierId: number, quote: QuoteDraft, quotes: QuoteDraft[], takeoff: TakeoffOption | undefined, quotation: Quotation | null): boolean {
    if (String(supplierId) === quote.contact_id) {
        return false;
    }

    if (quotes.some((item) => item.clientKey !== quote.clientKey && item.contact_id === String(supplierId))) {
        return true;
    }

    const saved = (takeoff?.used_supplier_ids ?? []).map(String);
    const editingThisSupplier = Boolean(
        quotation
        && takeoff
        && String(quotation.takeoff_id) === String(takeoff.id)
        && String(quotation.contact_id ?? '') === String(supplierId),
    );

    return saved.includes(String(supplierId)) && !editingThisSupplier;
}

function todayInputValue(): string {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}

function daysUntil(iso: string): number | null {
    if (!iso) {
        return null;
    }

    const end = new Date(`${iso}T00:00:00`);
    const start = new Date();
    start.setHours(0, 0, 0, 0);

    if (Number.isNaN(end.getTime())) {
        return null;
    }

    return Math.round((end.getTime() - start.getTime()) / 86400000);
}

function daysLeftLabel(iso: string): string | null {
    const days = daysUntil(iso);

    if (days === null) {
        return null;
    }

    if (days === 0) {
        return 'Expires today';
    }

    if (days > 0) {
        return `${days} ${days === 1 ? 'day' : 'days'} left`;
    }

    const past = Math.abs(days);

    return `Expired ${past} ${past === 1 ? 'day' : 'days'} ago`;
}

function revisionDraft(revision: Partial<QuoteRevision> | undefined, revisedBy: string): QuoteRevision {
    return {
        label: revision?.label ?? '',
        notes: revision?.notes ?? '',
        revised_by: revision?.revised_by?.trim() ? revision.revised_by : revisedBy,
        revised_on: revision?.revised_on || todayInputValue(),
    };
}

function blankQuote(quoteNumber = ''): QuoteDraft {
    return {
        clientKey: nextQuoteKey(),
        contact_id: '',
        quote_number: quoteNumber,
        opening_ids: [],
        revisions: [],
        quote_date: '',
        expires_at: '',
        included_scope: '',
        exclusions: '',
        pricing_notes: '',
        products: [],
        opening_lines: [],
        file: null,
    };
}

function quoteFrom(quotation: Quotation | null, quoteNumber = '', revisedBy = ''): QuoteDraft {
    if (!quotation) {
        return blankQuote(quoteNumber);
    }

    return {
        clientKey: nextQuoteKey(),
        contact_id: quotation.contact_id ? String(quotation.contact_id) : '',
        quote_number: quotation.quote_number?.trim() ? quotation.quote_number : quoteNumber,
        opening_ids: (quotation.opening_ids ?? []).map((id) => String(id)),
        revisions: (quotation.revisions ?? []).map((revision) => revisionDraft(revision, revisedBy)),
        quote_date: quotation.quote_date ?? '',
        expires_at: quotation.expires_at ?? '',
        included_scope: notesToHtml(quotation.included_scope),
        exclusions: notesToHtml(quotation.exclusions),
        pricing_notes: notesToHtml(quotation.pricing_notes),
        products: (quotation.products ?? []).map((item) => ({
            product_id: String(item.product_id),
            unit_price: item.unit_price ?? '',
            notes: item.notes ?? '',
        })),
        opening_lines: (quotation.opening_lines ?? []).map((item) => ({
            opening_id: String(item.opening_id),
            product_id: item.product_id ? String(item.product_id) : '',
            service_id: item.service_id ? String(item.service_id) : '',
            unit_price: item.unit_price ?? '',
            notes: item.notes ?? '',
        })),
        file: null,
    };
}

function csrf(): string {
    const match = window.document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export default function Form({
    quotation,
    products,
    services,
    takeoffs,
    suppliers: supplierOptions,
    companies,
    manufacturers: manufacturerOptions,
    selectedTakeoffId = null,
    nextQuoteNumber = '',
    emailTemplates = [],
    emailCategories = [],
    projects: availableProjects = [],
    companyName = '',
    companyWebsite = '',
    companyAddress = '',
    sender = { name: '', title: '', phone: '', email: '' },
    addendumLinks = [],
}: {
    quotation: Quotation | null;
    products: CatalogProduct[];
    services: { id: number; name: string }[];
    takeoffs: TakeoffOption[];
    suppliers: SupplierOption[];
    companies: CompanyOption[];
    manufacturers: ManufacturerOption[];
    selectedTakeoffId?: number | null;
    nextQuoteNumber?: string;
    emailTemplates?: { id: number; uuid: string; name: string; subject?: string | null; category?: string | null; body: string }[];
    emailCategories?: { id: string; name: string }[];
    companyName?: string;
    companyWebsite?: string;
    companyAddress?: string;
    projects?: { id: number; name: string; project_number: string | null; label: string; address?: string | null; nda?: boolean }[];
    sender?: { name: string; title: string; phone: string; email: string; mailbox?: string; role?: string };
    addendumLinks?: { uuid: string; kind: string; page?: number | null; location: string; keyword?: string | null; matched?: string | null; excerpt: string; reading?: string | null }[];
}) {
    const revisedByName = usePage<PageProps>().props.auth.user.name;
    const letterRef = useRef<{ subject: string; body: string; recipients: string[]; templateUuid: string | null; files: File[]; category: string } | null>(null);
    const sendChoice = useRef(false);
    const ndaConfirmed = useRef(false);
    const [ndaWarning, setNdaWarning] = useState(false);
    const [askSend, setAskSend] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [suppliers, setSuppliers] = useState(supplierOptions);
    const [manufacturers, setManufacturers] = useState(manufacturerOptions);
    const [catalog, setCatalog] = useState<CatalogItem[]>(products);
    const [serviceOptions, setServiceOptions] = useState(services);
    const [productOpen, setProductOpen] = useState(false);
    const [productQuoteIndex, setProductQuoteIndex] = useState(0);
    const [productName, setProductName] = useState('');
    const [productSaving, setProductSaving] = useState(false);
    const [productError, setProductError] = useState('');
    const [quickOpen, setQuickOpen] = useState(false);
    const [quickSupplier, setQuickSupplier] = useState('');
    const [quickProduct, setQuickProduct] = useState('');
    const [quickError, setQuickError] = useState('');
    const [quickSaving, setQuickSaving] = useState(false);
    const [supplierOpen, setSupplierOpen] = useState(false);
    const [supplierDraft, setSupplierDraft] = useState(emptySupplier);
    const [supplierErrors, setSupplierErrors] = useState<Record<string, string>>({});
    const [supplierSaving, setSupplierSaving] = useState(false);
    const [supplierQuoteIndex, setSupplierQuoteIndex] = useState(0);
    const [readingQuote, setReadingQuote] = useState<number | null>(null);
    const [revisionFocus, setRevisionFocus] = useState<string | null>(null);
    const [startingQuote] = useState(() => quoteFrom(quotation, nextQuoteNumber, revisedByName));
    const [activeQuote, setActiveQuote] = useState(startingQuote.clientKey);
    const startingTakeoffId = quotation?.takeoff_id ? String(quotation.takeoff_id) : (selectedTakeoffId ? String(selectedTakeoffId) : '');
    const startingTakeoff = takeoffs.find((item) => String(item.id) === startingTakeoffId);
    const [projectId, setProjectId] = useState(startingTakeoff?.project_id != null ? String(startingTakeoff.project_id) : (startingTakeoff ? 'none' : ''));
    const form = useForm<PageForm>({
        takeoff_id: startingTakeoffId,
        quotes: [startingQuote],
    });
    const errors = form.errors as Record<string, string | undefined>;
    const projects = useMemo(() => {
        const rows = new Map<string, { id: string; label: string; name: string; project_number: string; address: string }>();

        availableProjects.forEach((project) => {
            rows.set(String(project.id), {
                id: String(project.id),
                label: project.label,
                name: project.name,
                project_number: project.project_number ?? '',
                address: project.address ?? '',
            });
        });

        takeoffs.forEach((takeoff) => {
            if (takeoff.project_id == null || rows.has(String(takeoff.project_id))) {
                return;
            }

            rows.set(String(takeoff.project_id), {
                id: String(takeoff.project_id),
                label: takeoff.project_label || takeoff.project_name || 'Project',
                name: takeoff.project_name ?? '',
                project_number: takeoff.project_number ?? '',
                address: '',
            });
        });

        return [...rows.values()].sort((left, right) => left.label.localeCompare(right.label));
    }, [availableProjects, takeoffs]);
    const hasUnassignedTakeoff = takeoffs.some((takeoff) => takeoff.project_id == null);
    const projectTakeoffs = takeoffs.filter((takeoff) => (
        projectId === 'none'
            ? takeoff.project_id == null
            : projectId !== '' && String(takeoff.project_id ?? '') === projectId
    ));

    const applyTakeoff = (takeoffId: string) => {
        const used = new Set((takeoffs.find((item) => String(item.id) === takeoffId)?.used_supplier_ids ?? []).map(String));

        if (quotation && String(quotation.takeoff_id) === takeoffId && quotation.contact_id) {
            used.delete(String(quotation.contact_id));
        }

        form.setData((current) => ({
            ...current,
            takeoff_id: takeoffId,
            quotes: current.quotes.map((quote) => ({
                ...quote,
                opening_ids: takeoffId === current.takeoff_id ? quote.opening_ids : [],
                opening_lines: takeoffId === current.takeoff_id ? quote.opening_lines : [],
                contact_id: used.has(quote.contact_id) ? '' : quote.contact_id,
            })),
        }));
    };

    const chooseProject = (nextProjectId: string) => {
        setProjectId(nextProjectId);
        const matches = nextProjectId === ''
            ? []
            : takeoffs.filter((takeoff) => (
                nextProjectId === 'none'
                    ? takeoff.project_id == null
                    : String(takeoff.project_id ?? '') === nextProjectId
            ));
        const currentStillMatches = matches.some((takeoff) => String(takeoff.id) === form.data.takeoff_id);
        const nextTakeoffId = currentStillMatches
            ? form.data.takeoff_id
            : (matches[0] ? String(matches[0].id) : '');

        if (nextTakeoffId !== form.data.takeoff_id) {
            applyTakeoff(nextTakeoffId);
        }
    };

    const manufacturerIdFor = (contactId: string): number | null => suppliers.find((supplier) => String(supplier.id) === contactId)?.manufacturer_id ?? null;

    const productsFor = (contactId: string): CatalogItem[] => {
        const manufacturerId = manufacturerIdFor(contactId);

        return manufacturerId ? catalog.filter((product) => product.manufacturer_id === manufacturerId) : [];
    };

    const patchQuote = (index: number, patch: Partial<QuoteDraft>) => {
        form.setData((current) => ({
            ...current,
            quotes: current.quotes.map((item, itemIndex) => itemIndex === index ? { ...item, ...patch } : item),
        }));
    };

    const updateRevision = (quoteIndex: number, index: number, patch: Partial<QuoteRevision>) => {
        const quote = form.data.quotes[quoteIndex];

        if (!quote) {
            return;
        }

        patchQuote(quoteIndex, {
            revisions: quote.revisions.map((item, itemIndex) => itemIndex === index ? { ...item, ...patch } : item),
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setAskSend(true);
    };

    const postQuotation = (send: boolean) => {
        const letter = letterRef.current;

        if (send && (letter?.recipients.length ?? 0) === 0) {
            toast.error('Choose at least one email address before sending.');
            return;
        }

        sendChoice.current = send;
        setAskSend(false);
        const hasFile = form.data.quotes.some((quote) => quote.file instanceof File) || (letter?.files.length ?? 0) > 0;
        form.transform((data) => {
            const quotes = data.quotes.map(({ clientKey: _clientKey, file, ...quote }) => (
                file instanceof File ? { ...quote, file } : quote
            ));
            const payload = quotation && quotes.length === 1
                ? { takeoff_id: data.takeoff_id, ...quotes[0] }
                : { takeoff_id: data.takeoff_id, quotes };

            return {
                ...payload,
                email_subject: letter?.subject ?? '',
                email_body: letter?.body ?? '',
                email_recipients: letter?.recipients ?? [],
                email_template: letter?.templateUuid ?? '',
                email_category: letter?.category ?? '',
                email_files: letter?.files ?? [],
                send_request: sendChoice.current ? 1 : 0,
                nda_confirmed: ndaConfirmed.current ? 1 : 0,
            };
        });
        const url = quotation
            ? route('admin.supplier-quotations.update', quotation.uuid)
            : route('admin.supplier-quotations.store');
        form.post(url, { forceFormData: hasFile });
    };

    const addQuote = () => {
        const next = blankQuote(followingQuoteNumber(nextQuoteNumber, form.data.quotes.map((item) => item.quote_number)));
        form.setData('quotes', [...form.data.quotes, next]);
        setActiveQuote(next.clientKey);
    };

    const removeQuote = (key: string) => {
        const quotes = form.data.quotes.filter((item) => item.clientKey !== key);
        form.setData('quotes', quotes);

        if (activeQuote === key) {
            setActiveQuote(quotes[0]?.clientKey ?? '');
        }
    };

    const readQuotePdf = async (index: number, file: File | null) => {
        patchQuote(index, { file });

        if (!file) {
            return;
        }

        setReadingQuote(index);
        const data = new FormData();
        data.append('file', file);

        try {
            const response = await fetch(route('admin.supplier-quotations.read-pdf'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: data,
            });
            const body = await response.json().catch(() => ({}));

            if (!response.ok) {
                return;
            }

            form.setData((current) => ({
                ...current,
                quotes: current.quotes.map((item, itemIndex) => {
                    if (itemIndex !== index) {
                        return item;
                    }

                    const supplierId = body.contact_id ? String(body.contact_id) : item.contact_id;
                    const manufacturerId = suppliers.find((supplier) => String(supplier.id) === supplierId)?.manufacturer_id ?? null;
                    const allowed = new Set(catalog.filter((product) => manufacturerId && product.manufacturer_id === manufacturerId).map((product) => product.id));
                    const products = Array.isArray(body.products) && body.products.length > 0 && item.products.length === 0
                        ? body.products
                            .filter((product: { product_id: number }) => allowed.has(product.product_id))
                            .map((product: { product_id: number; unit_price: string | null }) => ({
                                product_id: String(product.product_id),
                                unit_price: product.unit_price ?? '',
                                notes: '',
                            }))
                        : item.products.filter((line) => allowed.has(Number(line.product_id)));

                    return {
                        ...item,
                        file,
                        contact_id: body.contact_id ? String(body.contact_id) : item.contact_id,
                        quote_date: body.quote_date || item.quote_date,
                        expires_at: body.expires_at || item.expires_at,
                        revisions: Array.isArray(body.revisions) && body.revisions.length > 0 && item.revisions.length === 0
                            ? body.revisions.map((revision: Partial<QuoteRevision>) => revisionDraft(revision, revisedByName))
                            : item.revisions,
                        included_scope: body.included_scope || item.included_scope,
                        exclusions: body.exclusions || item.exclusions,
                        pricing_notes: body.pricing_notes || item.pricing_notes,
                        products,
                    };
                }),
            }));
        } finally {
            setReadingQuote(null);
        }
    };

    const saveSupplier = async () => {
        setSupplierSaving(true);
        setSupplierErrors({});

        try {
            const response = await fetch(route('admin.supplier-quotations.suppliers.store'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({
                    first_name: supplierDraft.first_name,
                    last_name: supplierDraft.last_name,
                    job_title: supplierDraft.job_title,
                    company_id: supplierDraft.company_id || null,
                    manufacturer_id: supplierDraft.manufacturer_id || null,
                    phone_number: supplierDraft.phone_number,
                    country: supplierDraft.country,
                    email_address: supplierDraft.email_address,
                    product_name: supplierDraft.product_name.trim() || null,
                    service_name: supplierDraft.service_name.trim() || null,
                }),
            });
            const body = await response.json().catch(() => ({}));

            if (response.status === 422) {
                const errors = (body.errors ?? {}) as Record<string, string[]>;
                setSupplierErrors(Object.fromEntries(Object.entries(errors).map(([key, messages]) => [key, messages[0] ?? 'Check this field.'])));

                return;
            }

            if (!response.ok || !body.supplier) {
                setSupplierErrors({ first_name: 'The supplier could not be saved.' });

                return;
            }

            const supplier = body.supplier as SupplierOption;
            const product = body.product as CatalogItem | undefined;
            const service = body.service as { id: number; name: string } | undefined;
            setSuppliers((current) => current.some((item) => item.id === supplier.id) ? current : [...current, supplier].sort((a, b) => a.label.localeCompare(b.label)));

            if (product) {
                rememberProduct(product);
            }

            if (service) {
                setServiceOptions((current) => current.some((item) => item.id === service.id) ? current : [...current, service].sort((left, right) => left.name.localeCompare(right.name)));
            }

            form.setData((current) => ({
                ...current,
                quotes: current.quotes.map((item, itemIndex) => {
                    if (itemIndex !== supplierQuoteIndex) {
                        return item;
                    }

                    const products = product && !item.products.some((line) => line.product_id === String(product.id))
                        ? [...item.products, { product_id: String(product.id), unit_price: '', notes: '' }]
                        : item.products;
                    const openingLines = service
                        ? item.opening_ids.reduce<OpeningLine[]>((lines, openingId) => {
                            if (lines.some((line) => line.opening_id === openingId && line.service_id === String(service.id))) {
                                return lines;
                            }

                            return [...lines, { opening_id: openingId, product_id: '', service_id: String(service.id), unit_price: '', notes: '' }];
                        }, item.opening_lines)
                        : item.opening_lines;

                    return { ...item, contact_id: String(supplier.id), products, opening_lines: openingLines };
                }),
            }));
            setSupplierDraft(emptySupplier);
            setSupplierOpen(false);
        } finally {
            setSupplierSaving(false);
        }
    };

    const saveManufacturer = async (name: string): Promise<ManufacturerOption | null> => {
        const trimmed = name.trim();

        if (trimmed === '') {
            return null;
        }

        try {
            const response = await fetch(route('admin.supplier-quotations.manufacturers.store'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({ name: trimmed }),
            });
            const body = await response.json().catch(() => ({}));

            if (!response.ok || !body.manufacturer) {
                return null;
            }

            const manufacturer = body.manufacturer as ManufacturerOption;
            setManufacturers((current) => current.some((item) => item.id === manufacturer.id) ? current : [...current, manufacturer].sort((a, b) => a.name.localeCompare(b.name)));

            return manufacturer;
        } catch {
            return null;
        }
    };

    const linkManufacturer = async (contactId: string, manufacturerId: string) => {
        if (!contactId || !manufacturerId) {
            return;
        }

        const response = await fetch(route('admin.supplier-quotations.suppliers.manufacturer', contactId), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrf(),
            },
            body: JSON.stringify({ manufacturer_id: manufacturerId }),
        });
        const body = await response.json().catch(() => ({}));

        if (!response.ok || !body.supplier) {
            return;
        }

        const supplier = body.supplier as SupplierOption;
        setSuppliers((current) => current.map((item) => item.id === supplier.id ? supplier : item));
    };

    const rememberSupplier = (supplier: SupplierOption) => {
        setSuppliers((current) => current.some((item) => item.id === supplier.id)
            ? current.map((item) => item.id === supplier.id ? supplier : item)
            : [...current, supplier].sort((left, right) => left.label.localeCompare(right.label)));
    };

    const rememberManufacturer = (manufacturer: ManufacturerOption) => {
        setManufacturers((current) => current.some((item) => item.id === manufacturer.id) ? current : [...current, manufacturer].sort((left, right) => left.name.localeCompare(right.name)));
    };

    const rememberProduct = (product: CatalogItem) => {
        setCatalog((current) => current.some((item) => item.id === product.id) ? current : [...current, product].sort((left, right) => left.name.localeCompare(right.name)));
    };

    const saveNamedProduct = async (payload: { name: string; manufacturer_id?: number; contact_id?: string; supplier_name?: string }) => {
        const response = await fetch(route('admin.supplier-quotations.products.store'), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrf(),
            },
            body: JSON.stringify(payload),
        });
        const body = await response.json().catch(() => ({}));

        if (!response.ok || !body.product) {
            return null;
        }

        if (body.manufacturer) {
            rememberManufacturer(body.manufacturer as ManufacturerOption);
        }

        if (body.supplier) {
            rememberSupplier(body.supplier as SupplierOption);
        }

        const product = body.product as CatalogItem;
        rememberProduct(product);

        return {
            product,
            supplier: body.supplier as SupplierOption | undefined,
        };
    };

    const saveProduct = async () => {
        const quote = form.data.quotes[productQuoteIndex];
        const name = productName.trim();
        const manufacturerId = quote ? manufacturerIdFor(quote.contact_id) : null;

        if (!quote || !quote.contact_id || name === '') {
            setProductError(name === '' ? 'Enter a product name.' : 'Select a supplier first.');

            return;
        }

        setProductSaving(true);
        setProductError('');

        try {
            const saved = await saveNamedProduct({
                name,
                ...(manufacturerId ? { manufacturer_id: manufacturerId } : { contact_id: quote.contact_id }),
            });

            if (!saved) {
                setProductError('The product could not be saved.');

                return;
            }

            setProductName('');
            setProductOpen(false);
        } finally {
            setProductSaving(false);
        }
    };

    const saveSupplierAndProduct = async () => {
        const supplierName = quickSupplier.trim();
        const productNameValue = quickProduct.trim();

        if (supplierName === '' || productNameValue === '') {
            setQuickError('Enter the supplier name and the product name.');

            return;
        }

        setQuickSaving(true);
        setQuickError('');

        try {
            const saved = await saveNamedProduct({
                name: productNameValue,
                supplier_name: supplierName,
            });

            if (!saved?.supplier) {
                setQuickError('The supplier and product could not be saved.');

                return;
            }

            const quote = form.data.quotes[productQuoteIndex];
            const takeoff = takeoffs.find((item) => String(item.id) === form.data.takeoff_id);

            if (quote && supplierTaken(saved.supplier.id, quote, form.data.quotes, takeoff, quotation)) {
                setQuickError('This supplier already has a quote on this takeoff.');

                return;
            }

            patchQuote(productQuoteIndex, {
                contact_id: String(saved.supplier.id),
                products: quote?.products.some((line) => line.product_id === String(saved.product.id))
                    ? quote.products
                    : [...(quote?.products ?? []), { product_id: String(saved.product.id), unit_price: '', notes: '' }],
            });
            setQuickSupplier('');
            setQuickProduct('');
            setQuickOpen(false);
        } finally {
            setQuickSaving(false);
        }
    };

    return (
        <AuthenticatedLayout header={
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <nav aria-label="Breadcrumb" className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                        <span>Administration</span>
                        <span>/</span>
                        <button type="button" className="underline-offset-4 transition hover:text-foreground hover:underline" onClick={() => setAskSend(true)}>Supplier quotations</button>
                        <span>/</span>
                        <span className="text-foreground">{quotation ? 'Edit' : 'Add new'}</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        {quotation ? 'Edit supplier quotation' : 'Add new supplier quotation'}
                    </h2>
                </div>
                {quotation ? (
                    <Button type="button" variant="outline" onClick={() => setConfirmDelete(true)}>
                        <Trash2Icon className="size-4" />
                        Delete
                    </Button>
                ) : null}
            </div>
        }>
            <Head title={quotation ? 'Edit supplier quotation' : 'Add supplier quotation'} />
            <div className="py-3 sm:py-8">
                <div className="w-full px-3 sm:px-6 lg:px-8">
                    <Card className="shadow-sm">
                        <CardHeader>
                            <CardTitle>Project</CardTitle>
                            <CardDescription>Choose the project by name. A takeoff is optional when you are only sending a quotation request.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="flex w-full min-w-0 flex-col gap-6 pb-28">
                                <FormActionFab
                                    cancelHref={route('admin.supplier-quotations.index')}
                                    onCancel={() => setAskSend(true)}
                                    saveLabel={form.processing ? 'Saving…' : 'Save quotation'}
                                    disabled={form.processing}
                                />
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <CreatableSelect
                                            id="supplier-quotation-project"
                                            label="Project"
                                            value={projectId}
                                            allowCreate={false}
                                            entityLabel="project"
                                            placeholder="Search projects"
                                            hint="Type a project name or number. If that project has a takeoff, it is selected for you."
                                            options={[
                                                ...projects.map((project) => ({
                                                    id: project.id,
                                                    name: project.label,
                                                })),
                                                ...(hasUnassignedTakeoff ? [{ id: 'none', name: 'No project' }] : []),
                                            ]}
                                            onChange={(id) => chooseProject(id)}
                                        />
                                    </div>
                                    <div>
                                        <CreatableSelect
                                            id="supplier-quotation-takeoff"
                                            label="Takeoff"
                                            value={form.data.takeoff_id}
                                            allowCreate={false}
                                            disabled={projectId === ''}
                                            entityLabel="takeoff"
                                            placeholder={projectId === '' ? 'Select a project first' : (projectTakeoffs.length === 0 ? 'No takeoff yet' : 'Search takeoffs')}
                                            options={projectTakeoffs.map((takeoff) => ({
                                                id: takeoff.id,
                                                name: takeoff.title || takeoff.label,
                                            }))}
                                            onChange={(id) => applyTakeoff(id)}
                                        />
                                        {projectId !== '' && projectId !== 'none' && projectTakeoffs.length === 0 ? (
                                            <p className="mt-1 text-sm text-muted-foreground">This project has no takeoff. You can still send the quotation request.</p>
                                        ) : null}
                                        <InputError message={errors.takeoff_id} />
                                    </div>
                                </div>
                                <Tabs value={activeQuote} onValueChange={setActiveQuote}>
                                    <div className="flex items-center justify-between gap-3">
                                        <TabsList className="h-auto w-auto min-w-0 flex-1 flex-wrap justify-start">
                                            {form.data.quotes.map((quote, quoteIndex) => (
                                                <TabsTrigger key={quote.clientKey} value={quote.clientKey}>
                                                    {quoteTabLabel(quote, quoteIndex)}
                                                </TabsTrigger>
                                            ))}
                                        </TabsList>
                                        <Button type="button" variant="create" size="sm" className="shrink-0 rounded-lg" onClick={addQuote}>
                                            <PlusIcon data-icon="inline-start" />
                                            Add quote
                                        </Button>
                                    </div>
                                    {form.data.quotes.map((quote, quoteIndex) => (
                                    <TabsContent key={quote.clientKey} value={quote.clientKey} className="flex-none data-[state=inactive]:hidden">
                                        <div className="grid gap-4">
                                        <div className="flex items-center justify-between gap-3">
                                            <QuoteHeading quote={quote} index={quoteIndex} />
                                            {form.data.quotes.length > 1 ? (
                                                <Button type="button" variant="create" size="sm" className="rounded-lg" onClick={() => removeQuote(quote.clientKey)}>
                                                    <Trash2Icon data-icon="inline-start" />
                                                    Remove quote
                                                </Button>
                                            ) : null}
                                        </div>
                                        <Section title="Quote PDF" icon={FileTextIcon} tone="sky">
                                            <input
                                                type="file"
                                                accept="application/pdf"
                                                className="mt-1 text-sm text-foreground file:mr-3 file:h-11 file:rounded-md file:border-0 file:bg-sky-600 file:px-3 file:text-sm file:text-white"
                                                onChange={(event) => readQuotePdf(quoteIndex, event.target.files?.[0] ?? null)}
                                            />
                                            <p className="mt-2 text-sm text-muted-foreground">
                                                {readingQuote === quoteIndex ? 'Reading the PDF…' : quote.file ? `Selected: ${quote.file.name}` : 'Choose a PDF and the quote fields fill in from what can be read.'}
                                            </p>
                                            {quoteIndex === 0 && quotation?.original_filename ? (
                                                <p className="mt-1 text-sm text-muted-foreground">
                                                    Current file: {quotation.file_url ? <a className="font-medium text-sky-800 underline-offset-2 hover:underline dark:text-sky-200" href={quotation.file_url}>{quotation.original_filename}</a> : quotation.original_filename}
                                                </p>
                                            ) : null}
                                            <InputError message={errors[`quotes.${quoteIndex}.file`] || (form.data.quotes.length === 1 ? errors.file : undefined)} />
                                        </Section>
                                        <Section title="Quotation" icon={BadgeDollarSignIcon} tone="emerald">
                                            <div className="grid gap-4 sm:grid-cols-2">
                                                <div className="sm:col-span-2">
                                                    <div className="flex items-end justify-between gap-2">
                                                        <div className="min-w-0 flex-1">
                                                            <InputLabel className={sectionTones.emerald.title} value="Supplier" />
                                                            <select
                                                                className="mt-1 h-11 w-full rounded-md border-input bg-background px-3 text-sm text-foreground shadow-sm"
                                                                value={quote.contact_id}
                                                                onChange={(event) => {
                                                                    const contactId = event.target.value;
                                                                    const allowed = new Set(productsFor(contactId).map((product) => String(product.id)));
                                                                    patchQuote(quoteIndex, {
                                                                        contact_id: contactId,
                                                                        products: quote.products.filter((line) => allowed.has(line.product_id)),
                                                                        opening_lines: quote.opening_lines.filter((line) => line.service_id !== '' || allowed.has(line.product_id)),
                                                                    });
                                                                }}
                                                            >
                                                                <option value="">Select a supplier</option>
                                                                {suppliers.map((supplier) => {
                                                                    const taken = supplierTaken(supplier.id, quote, form.data.quotes, takeoffs.find((item) => String(item.id) === form.data.takeoff_id), quotation);

                                                                    return (
                                                                        <option key={supplier.id} value={supplier.id} disabled={taken}>
                                                                            {taken ? `${supplier.label} · already on this takeoff` : supplier.label}
                                                                        </option>
                                                                    );
                                                                })}
                                                            </select>
                                                        </div>
                                                        <Button type="button" variant="create" size="sm" className="shrink-0 rounded-lg" onClick={() => { setSupplierErrors({}); setSupplierQuoteIndex(quoteIndex); setSupplierOpen(true); }}>
                                                            <PlusIcon data-icon="inline-start" />
                                                            Add supplier
                                                        </Button>
                                                        <Button type="button" variant="outline" size="sm" className="shrink-0 rounded-lg" onClick={() => { setQuickError(''); setQuickSupplier(''); setQuickProduct(''); setProductQuoteIndex(quoteIndex); setQuickOpen(true); }}>
                                                            Add supplier and product
                                                        </Button>
                                                    </div>
                                                    <p className="mt-1 text-sm text-muted-foreground">Select a supplier before the openings. If the supplier is not in the list, add the supplier name and the product name together.</p>
                                                    {quote.contact_id && !manufacturerIdFor(quote.contact_id) ? (
                                                        <div className="mt-3">
                                                            <CreatableSelect
                                                                id={`quote-manufacturer-${quote.clientKey}`}
                                                                label="Manufacturer"
                                                                value=""
                                                                options={manufacturers}
                                                                popup
                                                                showCreateFooter
                                                                entityLabel="manufacturer"
                                                                placeholder="Select or add a manufacturer"
                                                                hint="Select an existing manufacturer, or add a new one."
                                                                onChange={(manufacturerId) => {
                                                                    if (manufacturerId) {
                                                                        void linkManufacturer(quote.contact_id, manufacturerId);
                                                                    }
                                                                }}
                                                                onCreateName={(name) => {
                                                                    void saveManufacturer(name).then((manufacturer) => {
                                                                        if (manufacturer) {
                                                                            void linkManufacturer(quote.contact_id, String(manufacturer.id));
                                                                        }
                                                                    });
                                                                }}
                                                            />
                                                        </div>
                                                    ) : null}
                                                    {quote.contact_id && manufacturerIdFor(quote.contact_id) ? (
                                                        <p className="mt-1 text-sm text-muted-foreground">Manufacturer: {manufacturers.find((manufacturer) => manufacturer.id === manufacturerIdFor(quote.contact_id))?.name}</p>
                                                    ) : null}
                                                    {quoteIndex === 0 && quotation && !quotation.contact_id && quotation.supplier_name ? (
                                                        <p className="mt-1 text-sm text-muted-foreground">Saved earlier as {quotation.supplier_name}. Choose the matching contact.</p>
                                                    ) : null}
                                                    <InputError message={errors[`quotes.${quoteIndex}.contact_id`] || (form.data.quotes.length === 1 ? errors.contact_id : undefined)} />
                                                </div>
                                                <div className="sm:col-span-2">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <InputLabel className={sectionTones.emerald.title} value="Openings" />
                                                        {(() => {
                                                            const takeoffOpenings = takeoffs.find((item) => String(item.id) === form.data.takeoff_id)?.openings ?? [];
                                                            const allSelected = takeoffOpenings.length > 0 && takeoffOpenings.every((opening) => quote.opening_ids.includes(String(opening.id)));

                                                            if (takeoffOpenings.length === 0) {
                                                                return null;
                                                            }

                                                            return (
                                                                <Button type="button" variant="outline" size="sm" className="rounded-lg" onClick={() => patchQuote(quoteIndex, {
                                                                    opening_ids: allSelected ? [] : takeoffOpenings.map((opening) => String(opening.id)),
                                                                })}>
                                                                    {allSelected ? 'Clear openings' : 'All openings'}
                                                                </Button>
                                                            );
                                                        })()}
                                                    </div>
                                                    <p className="mt-1 text-sm text-muted-foreground">Choose the openings on this quote. Product and Service on a selected opening add that item to just that opening.</p>
                                                    {(() => {
                                                        const takeoffOpenings = takeoffs.find((item) => String(item.id) === form.data.takeoff_id)?.openings ?? [];

                                                        if (!form.data.takeoff_id) {
                                                            return <p className="mt-2 text-sm text-muted-foreground">{projectId === '' ? 'Select a project first.' : 'Select a takeoff first.'}</p>;
                                                        }

                                                        if (takeoffOpenings.length === 0) {
                                                            return <p className="mt-2 text-sm text-muted-foreground">This takeoff has no openings yet.</p>;
                                                        }

                                                        return (
                                                            <OpeningLinePicker
                                                                openings={takeoffOpenings}
                                                                selectedIds={quote.opening_ids}
                                                                onSelectedIds={(ids) => patchQuote(quoteIndex, { opening_ids: ids })}
                                                                products={productsFor(quote.contact_id)}
                                                                services={serviceOptions}
                                                                lines={quote.opening_lines}
                                                                productsReady={Boolean(quote.contact_id)}
                                                                onChange={(openingLines) => patchQuote(quoteIndex, { opening_lines: openingLines })}
                                                                onNewProduct={() => { setProductError(''); setProductName(''); setProductQuoteIndex(quoteIndex); setProductOpen(true); }}
                                                            />
                                                        );
                                                    })()}
                                                    <InputError message={errors[`quotes.${quoteIndex}.opening_ids`] || (form.data.quotes.length === 1 ? errors.opening_ids : undefined)} />
                                                    <InputError message={errors[`quotes.${quoteIndex}.opening_lines`] || (form.data.quotes.length === 1 ? errors.opening_lines : undefined)} />
                                                    {quote.products.length > 0 ? (
                                                        <div className="mt-3 grid gap-2">
                                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                                <p className="text-sm text-muted-foreground">These products are still on the whole quote.</p>
                                                                <Button type="button" variant="outline" size="sm" className="rounded-lg" disabled={quote.opening_ids.length === 0} onClick={() => {
                                                                    const next = [...quote.opening_lines];
                                                                    const used = new Set(next.map((line) => line.product_id).filter(Boolean));

                                                                    quote.products.forEach((product) => {
                                                                        const openingId = quote.opening_ids.find((id) => !used.has(product.product_id));

                                                                        if (!product.product_id || !openingId || used.has(product.product_id)) {
                                                                            return;
                                                                        }

                                                                        next.push({
                                                                            opening_id: openingId,
                                                                            product_id: product.product_id,
                                                                            service_id: '',
                                                                            unit_price: product.unit_price,
                                                                            notes: product.notes,
                                                                        });
                                                                        used.add(product.product_id);
                                                                    });

                                                                    patchQuote(quoteIndex, { opening_lines: next, products: [] });
                                                                }}>
                                                                    Put on selected openings
                                                                </Button>
                                                            </div>
                                                            {quote.products.map((line) => {
                                                                const product = catalog.find((item) => String(item.id) === line.product_id);

                                                                return (
                                                                    <div key={line.product_id} className="grid gap-2 rounded-md border bg-background p-3 sm:grid-cols-[minmax(0,1fr)_8rem_auto] sm:items-center">
                                                                        <p className="min-w-0 truncate text-sm">{product ? productSummaryLine(product) : 'Product'}</p>
                                                                        <MaskedDecimalInput
                                                                            className="h-9 w-full text-sm"
                                                                            prefix="$"
                                                                            value={line.unit_price}
                                                                            onChange={(value) => patchQuote(quoteIndex, { products: quote.products.map((item) => item.product_id === line.product_id ? { ...item, unit_price: value } : item) })}
                                                                            placeholder="0.00"
                                                                        />
                                                                        <Button type="button" variant="outline" size="sm" className="rounded-lg" onClick={() => patchQuote(quoteIndex, { products: quote.products.filter((item) => item.product_id !== line.product_id) })}>
                                                                            <Trash2Icon className="size-4" />
                                                                            Remove
                                                                        </Button>
                                                                    </div>
                                                                );
                                                            })}
                                                            <InputError message={errors[`quotes.${quoteIndex}.products`] || (form.data.quotes.length === 1 ? errors.products : undefined)} />
                                                        </div>
                                                    ) : null}
                                                </div>
                                                <div className="sm:col-span-2 sm:max-w-sm">
                                                    <InputLabel className={sectionTones.emerald.title} value="Quote number" />
                                                    <TextInput className={fieldClass} value={quote.quote_number} onChange={(event) => patchQuote(quoteIndex, { quote_number: event.target.value })} />
                                                    <p className="mt-1 text-sm text-muted-foreground">New quotes continue from the last quote number.</p>
                                                    <InputError message={errors[`quotes.${quoteIndex}.quote_number`] || (form.data.quotes.length === 1 ? errors.quote_number : undefined)} />
                                                </div>
                                                <div className="sm:col-span-2">
                                                    <div className="flex flex-wrap items-end gap-3">
                                                        <div>
                                                            <InputLabel className={sectionTones.emerald.title} value="Quote date" />
                                                            <TextInput className="mt-1 h-11 w-40 text-sm" type="date" value={quote.quote_date} onChange={(event) => patchQuote(quoteIndex, { quote_date: event.target.value })} />
                                                        </div>
                                                        <div>
                                                            <InputLabel className={sectionTones.emerald.title} value="Expires" />
                                                            <TextInput className="mt-1 h-11 w-40 text-sm" type="date" value={quote.expires_at} onChange={(event) => patchQuote(quoteIndex, { expires_at: event.target.value })} />
                                                        </div>
                                                        {quote.expires_at && daysLeftLabel(quote.expires_at) ? (
                                                            <p className={cn('pb-2.5 text-sm', (daysUntil(quote.expires_at) ?? 0) < 0 ? 'font-medium text-destructive' : 'text-muted-foreground')}>
                                                                {daysLeftLabel(quote.expires_at)}
                                                            </p>
                                                        ) : null}
                                                    </div>
                                                </div>
                                            </div>
                                        </Section>
                                        <Section title="Revisions" icon={HistoryIcon} tone="rose">
                                            <div className="grid gap-2">
                                                <div className="flex items-center justify-between gap-3">
                                                    <p className="text-sm text-muted-foreground">A quotation can keep several revisions. The latest one is shown on the takeoff.</p>
                                                    <Button type="button" variant="create" size="sm" className="shrink-0 rounded-lg" onClick={() => {
                                                        const index = quote.revisions.length;
                                                        setRevisionFocus(`${quote.clientKey}-${index}`);
                                                        patchQuote(quoteIndex, { revisions: [...quote.revisions, revisionDraft(undefined, revisedByName)] });
                                                    }}>
                                                        <PlusIcon data-icon="inline-start" />
                                                        Add revision
                                                    </Button>
                                                </div>
                                                {quote.revisions.length === 0 ? <p className="text-sm text-muted-foreground">No revisions yet.</p> : null}
                                                {quote.revisions.map((revision, index) => (
                                                    <div key={index} className="flex items-end gap-2">
                                                        <div className="w-28 shrink-0">
                                                            <InputLabel className={sectionTones.rose.title} value="Revision" />
                                                            <TextInput
                                                                className="mt-1 h-11 w-full text-sm"
                                                                value={revision.label}
                                                                placeholder="1, A, etc"
                                                                isFocused={revisionFocus === `${quote.clientKey}-${index}`}
                                                                onChange={(event) => updateRevision(quoteIndex, index, { label: event.target.value })}
                                                            />
                                                            <InputError message={errors[`quotes.${quoteIndex}.revisions.${index}.label`] || (form.data.quotes.length === 1 ? errors[`revisions.${index}.label`] : undefined)} />
                                                        </div>
                                                        <div className="w-36 shrink-0">
                                                            <InputLabel className={sectionTones.rose.title} value="Revision date" />
                                                            <TextInput
                                                                className="mt-1 h-11 w-full text-sm"
                                                                type="date"
                                                                value={revision.revised_on}
                                                                onChange={(event) => updateRevision(quoteIndex, index, { revised_on: event.target.value })}
                                                            />
                                                            <InputError message={errors[`quotes.${quoteIndex}.revisions.${index}.revised_on`] || (form.data.quotes.length === 1 ? errors[`revisions.${index}.revised_on`] : undefined)} />
                                                        </div>
                                                        <div className="w-40 shrink-0">
                                                            <InputLabel className={sectionTones.rose.title} value="Revised by" />
                                                            <TextInput className="mt-1 h-11 w-full text-sm disabled:cursor-not-allowed disabled:bg-muted disabled:text-muted-foreground" value={revision.revised_by} disabled />
                                                        </div>
                                                        <div className="min-w-0 flex-1">
                                                            <InputLabel className={sectionTones.rose.title} value="Revision notes" />
                                                            <TextInput
                                                                className="mt-1 h-11 w-full text-sm"
                                                                value={revision.notes}
                                                                onChange={(event) => updateRevision(quoteIndex, index, { notes: event.target.value })}
                                                            />
                                                            <InputError message={errors[`quotes.${quoteIndex}.revisions.${index}.notes`] || (form.data.quotes.length === 1 ? errors[`revisions.${index}.notes`] : undefined)} />
                                                        </div>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            className="size-11 shrink-0 rounded-lg text-red-600 hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-950/40"
                                                            aria-label={`Remove revision ${index + 1}`}
                                                            onClick={() => patchQuote(quoteIndex, { revisions: quote.revisions.filter((_, itemIndex) => itemIndex !== index) })}
                                                        >
                                                            <Trash2Icon className="size-4" />
                                                        </Button>
                                                    </div>
                                                ))}
                                            </div>
                                        </Section>
                                        </div>
                                    </TabsContent>
                                    ))}
                                </Tabs>
                            </form>
                            {quotation && addendumLinks.length > 0 ? (
                                <Section title="Addendum and drawing findings" icon={FileSearchIcon} tone="amber">
                                    <div className="grid gap-2">
                                        {addendumLinks.map((link) => {
                                            const terms = findingTerms(link);

                                            return (
                                                <Collapsible key={link.uuid} className="rounded-md border bg-background">
                                                    <div className="flex items-center gap-2 px-3 py-2">
                                                        <CollapsibleTrigger className="group flex min-w-0 flex-1 items-center gap-2 text-left text-sm font-medium">
                                                            <ChevronRightIcon className="size-4 shrink-0 transition-transform group-data-[state=open]:rotate-90" />
                                                            <span className="min-w-0 truncate">
                                                                {[link.reading || 'Addendum', link.page ? `Page ${link.page}` : link.location].filter(Boolean).join(' - ')}
                                                                {link.keyword ? <> - <mark className="rounded-sm bg-amber-300 px-0.5 font-semibold text-amber-950">{link.keyword}</mark></> : null}
                                                            </span>
                                                        </CollapsibleTrigger>
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() => router.delete(route('admin.supplier-quotations.addendum-links.destroy', [quotation.uuid, link.uuid]), { preserveScroll: true })}
                                                        >
                                                            <Trash2Icon className="size-4" />
                                                            Remove
                                                        </Button>
                                                    </div>
                                                    <CollapsibleContent className="border-t px-3 py-3">
                                                        <MarkedFinding text={link.excerpt} terms={terms} />
                                                    </CollapsibleContent>
                                                </Collapsible>
                                            );
                                        })}
                                    </div>
                                </Section>
                            ) : null}
                            <RfqSection
                                sender={sender}
                                companyName={companyName}
                                companyWebsite={companyWebsite}
                                companyAddress={companyAddress}
                                onLetter={(letter) => {
                                    letterRef.current = letter;
                                }}
                                templates={emailTemplates}
                                categories={emailCategories}
                                emailCategory={quotation?.email_category ?? ''}
                                details={(() => {
                                    const quote = form.data.quotes.find((item) => item.clientKey === activeQuote) ?? form.data.quotes[0];
                                    const selectedTakeoff = takeoffs.find((item) => String(item.id) === form.data.takeoff_id);
                                    const selectedIds = new Set(quote?.opening_ids ?? []);
                                    const quoteIndex = Math.max(0, form.data.quotes.findIndex((item) => item.clientKey === (quote?.clientKey ?? '')));
                                    const supplierProducts = productsFor(quote?.contact_id ?? '');
                                    const assigned = (quote?.opening_lines ?? []).filter((line) => selectedIds.has(line.opening_id) && (line.product_id || line.service_id));

                                    return {
                                        scope: quote?.included_scope ?? '',
                                        exclusions: quote?.exclusions ?? '',
                                        notes: quote?.pricing_notes ?? '',
                                        openings: (selectedTakeoff?.openings ?? []).flatMap((opening) => {
                                            const items = assigned
                                                .filter((line) => line.opening_id === String(opening.id))
                                                .map((line) => {
                                                    if (line.product_id) {
                                                        const product = supplierProducts.find((item) => String(item.id) === line.product_id)
                                                            ?? catalog.find((item) => String(item.id) === line.product_id);

                                                        return { kind: 'Product' as const, productId: line.product_id, label: product ? productSummaryLine(product) : 'Product', price: line.unit_price, notes: line.notes ?? '' };
                                                    }

                                                    const service = serviceOptions.find((item) => String(item.id) === line.service_id);

                                                    return { kind: 'Service' as const, productId: '', label: service?.name || 'Service', price: line.unit_price, notes: line.notes ?? '' };
                                                });

                                            return items.length === 0 ? [] : [{ ...opening, items }];
                                        }),
                                        onScope: (value: string) => patchQuote(quoteIndex, { included_scope: value }),
                                        onExclusions: (value: string) => patchQuote(quoteIndex, { exclusions: value }),
                                        onNotes: (value: string) => patchQuote(quoteIndex, { pricing_notes: value }),
                                        onAttachProducts: (items: { productId: string; price: string; notes: string }[]) => {
                                            const current = form.data.quotes[quoteIndex];
                                            const seen = new Set((current?.products ?? []).map((product) => product.product_id));
                                            const added = items.filter((item) => item.productId !== '' && !seen.has(item.productId));

                                            if (!current || added.length === 0) {
                                                return 0;
                                            }

                                            patchQuote(quoteIndex, {
                                                products: [
                                                    ...current.products,
                                                    ...added.map((item) => ({ product_id: item.productId, unit_price: item.price, notes: item.notes })),
                                                ],
                                            });

                                            return added.length;
                                        },
                                    };
                                })()}
                                supplier={(() => {
                                    const quote = form.data.quotes.find((item) => item.clientKey === activeQuote) ?? form.data.quotes[0];
                                    const chosen = suppliers.find((item) => String(item.id) === quote?.contact_id);

                                    return {
                                        company: chosen?.company || chosen?.label || quotation?.supplier_name || '',
                                        contact: chosen?.contact || '',
                                        email: chosen?.email || '',
                                        emails: chosen?.emails ?? [],
                                    };
                                })()}
                                quotationUuid={quotation?.uuid ?? null}
                                quotationFile={quotation?.file_url ? { name: quotation.original_filename || 'supplier-quotation.pdf', url: quotation.file_url } : null}
                                pendingFile={form.data.quotes.find((item) => item.clientKey === activeQuote)?.file ?? form.data.quotes[0]?.file ?? null}
                                values={{
                                    project_name: takeoffs.find((item) => String(item.id) === form.data.takeoff_id)?.project_name || projects.find((project) => project.id === projectId)?.name || '',
                                    project_address: projects.find((project) => project.id === projectId)?.address || '',
                                    project_number: takeoffs.find((item) => String(item.id) === form.data.takeoff_id)?.project_number || projects.find((project) => project.id === projectId)?.project_number || '',
                                    takeoff: takeoffs.find((item) => String(item.id) === form.data.takeoff_id)?.title ?? '',
                                    supplier: quotation?.supplier_name || suppliers.find((supplier) => String(supplier.id) === form.data.quotes[0]?.contact_id)?.label || '',
                                    quote_number: quotation?.quote_number || form.data.quotes[0]?.quote_number || '',
                                    quote_date: quotation?.quote_date || form.data.quotes[0]?.quote_date || '',
                                    expires_at: quotation?.expires_at || form.data.quotes[0]?.expires_at || '',
                                }}
                            />
                        </CardContent>
                    </Card>
                </div>
            </div>
            <Dialog open={supplierOpen} onOpenChange={setSupplierOpen}>
                <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>New supplier</DialogTitle>
                        <DialogDescription>Save this person in Contacts as a supplier. Add a product or a service for them at the same time.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel className={sectionTones.emerald.title} value="First name" />
                            <TextInput className={fieldClass} value={supplierDraft.first_name} onChange={(event) => setSupplierDraft({ ...supplierDraft, first_name: event.target.value })} />
                            <InputError message={supplierErrors.first_name} />
                        </div>
                        <div>
                            <InputLabel className={sectionTones.emerald.title} value="Last name" />
                            <TextInput className={fieldClass} value={supplierDraft.last_name} onChange={(event) => setSupplierDraft({ ...supplierDraft, last_name: event.target.value })} />
                            <InputError message={supplierErrors.last_name} />
                        </div>
                        <div>
                            <InputLabel className={sectionTones.emerald.title} value="Job title" />
                            <TextInput className={fieldClass} value={supplierDraft.job_title} onChange={(event) => setSupplierDraft({ ...supplierDraft, job_title: event.target.value })} />
                        </div>
                        <div>
                            <InputLabel className={sectionTones.emerald.title} value="Company" />
                            <select
                                className="mt-1 h-11 w-full rounded-md border-input bg-background px-3 text-sm text-foreground shadow-sm"
                                value={supplierDraft.company_id}
                                onChange={(event) => setSupplierDraft({ ...supplierDraft, company_id: event.target.value })}
                            >
                                <option value="">No company</option>
                                {companies.map((company) => (
                                    <option key={company.id} value={company.id}>{company.name}</option>
                                ))}
                            </select>
                            <InputError message={supplierErrors.company_id} />
                        </div>
                        <div className="sm:col-span-2">
                            <CreatableSelect
                                id="new-supplier-manufacturer"
                                label="Manufacturer"
                                value={supplierDraft.manufacturer_id}
                                options={manufacturers}
                                popup
                                showCreateFooter
                                entityLabel="manufacturer"
                                placeholder="Select or add a manufacturer"
                                hint="Select an existing manufacturer, or type a new name and add it."
                                error={supplierErrors.manufacturer_id}
                                onChange={(manufacturerId) => setSupplierDraft((current) => ({ ...current, manufacturer_id: manufacturerId }))}
                                onCreateName={(name) => {
                                    void saveManufacturer(name).then((manufacturer) => {
                                        if (manufacturer) {
                                            setSupplierDraft((current) => ({ ...current, manufacturer_id: String(manufacturer.id) }));
                                        }
                                    });
                                }}
                            />
                        </div>
                        <div>
                            <InputLabel className={sectionTones.violet.title} value="Product name" />
                            <TextInput className={fieldClass} value={supplierDraft.product_name} placeholder="Optional" onChange={(event) => setSupplierDraft({ ...supplierDraft, product_name: event.target.value })} />
                            <InputError message={supplierErrors.product_name} />
                        </div>
                        <div>
                            <InputLabel className={sectionTones.violet.title} value="Service name" />
                            <TextInput className={fieldClass} value={supplierDraft.service_name} placeholder="Optional" onChange={(event) => setSupplierDraft({ ...supplierDraft, service_name: event.target.value })} />
                            <InputError message={supplierErrors.service_name} />
                        </div>
                        <div className="sm:col-span-2">
                            <InputLabel className={sectionTones.emerald.title} value="Phone" />
                            <div className="mt-1">
                                <PhoneInput
                                    value={supplierDraft.phone_number}
                                    country={supplierDraft.country}
                                    onValueChange={(value) => setSupplierDraft({ ...supplierDraft, phone_number: value })}
                                    onCountryChange={(country) => setSupplierDraft({ ...supplierDraft, country, phone_number: formatPhoneNumber(supplierDraft.phone_number, country) })}
                                    stackOnMobile
                                    className="sm:h-11 sm:w-56 sm:rounded-r-md"
                                />
                            </div>
                            <InputError message={supplierErrors.phone_number} />
                        </div>
                        <div>
                            <InputLabel className={sectionTones.emerald.title} value="Email" />
                            <TextInput className={fieldClass} type="email" value={supplierDraft.email_address} onChange={(event) => setSupplierDraft({ ...supplierDraft, email_address: event.target.value })} />
                            <InputError message={supplierErrors.email_address} />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setSupplierOpen(false)}>Cancel</Button>
                        <Button type="button" variant="create" disabled={supplierSaving} onClick={saveSupplier}>{supplierSaving ? 'Saving…' : 'Save supplier'}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            <Dialog open={quickOpen} onOpenChange={setQuickOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Supplier and product</DialogTitle>
                        <DialogDescription>The supplier is not in the list yet. Save the supplier name and the product name, then choose the openings.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4">
                        <div>
                            <InputLabel className={sectionTones.emerald.title} value="Supplier name" />
                            <TextInput className={fieldClass} value={quickSupplier} onChange={(event) => setQuickSupplier(event.target.value)} />
                        </div>
                        <div>
                            <InputLabel className={sectionTones.violet.title} value="Product name" />
                            <TextInput className={fieldClass} value={quickProduct} onChange={(event) => setQuickProduct(event.target.value)} />
                        </div>
                        <InputError message={quickError} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setQuickOpen(false)}>Cancel</Button>
                        <Button type="button" variant="create" disabled={quickSaving} onClick={saveSupplierAndProduct}>{quickSaving ? 'Saving…' : 'Save supplier and product'}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            <Dialog open={productOpen} onOpenChange={setProductOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>New product</DialogTitle>
                        <DialogDescription>Save a product for this supplier’s manufacturer. It is added to the catalog and to this quote.</DialogDescription>
                    </DialogHeader>
                    <div>
                        <InputLabel className={sectionTones.violet.title} value="Product name" />
                        <TextInput className={fieldClass} value={productName} onChange={(event) => setProductName(event.target.value)} />
                        <InputError message={productError} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setProductOpen(false)}>Cancel</Button>
                        <Button type="button" variant="create" disabled={productSaving} onClick={saveProduct}>{productSaving ? 'Saving…' : 'Save product'}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            <Dialog open={askSend} onOpenChange={setAskSend}>
                <DialogContent className="max-w-xl sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Send this quotation?</DialogTitle>
                        <DialogDescription>
                            The quotation is saved either way. Send the request now, or save it and return to the list.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Button type="button" className="h-11 w-full" disabled={form.processing} onClick={() => {
                            const linkedNda = takeoffs.some((takeoff) => String(takeoff.id) === form.data.takeoff_id && takeoff.nda)
                                || availableProjects.some((project) => String(project.id) === projectId && project.nda);
                            if (linkedNda && !ndaConfirmed.current) {
                                setAskSend(false);
                                setNdaWarning(true);
                                return;
                            }
                            postQuotation(true);
                        }}>Send the quotation</Button>
                        <Button type="button" variant="outline" className="h-11 w-full" disabled={form.processing} onClick={() => postQuotation(false)}>Save and return to the list</Button>
                        <Button type="button" variant="outline" className="h-11 w-full" onClick={() => setAskSend(false)}>Stay here</Button>
                    </div>
                </DialogContent>
            </Dialog>
            <Dialog open={ndaWarning} onOpenChange={setNdaWarning}>
                <DialogContent className="max-w-xl border-amber-600 bg-amber-50 sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle className="text-red-950">This project is under NDA</DialogTitle>
                        <DialogDescription className="text-base font-medium text-red-950">
                            Confidential Project under NDA — Access & downloads are logged. Sending these files leaves the company. Confirm only if the recipient is allowed to receive them.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Button type="button" className="h-11 w-full bg-red-700 text-white hover:bg-red-800" disabled={form.processing} onClick={() => {
                            ndaConfirmed.current = true;
                            setNdaWarning(false);
                            postQuotation(true);
                        }}>Send the confidential files</Button>
                        <Button type="button" variant="outline" className="h-11 w-full" onClick={() => setNdaWarning(false)}>Keep the files here</Button>
                    </div>
                </DialogContent>
            </Dialog>
            {quotation ? (
                <AlertDialog open={confirmDelete} onOpenChange={setConfirmDelete}>
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>Delete this quotation?</AlertDialogTitle>
                            <AlertDialogDescription>
                                {[quotation.supplier_name, quotation.quote_number].filter(Boolean).join(' ') || 'This quotation'} will be removed. This cannot be undone.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel>No, keep it</AlertDialogCancel>
                            <AlertDialogAction
                                variant="destructive"
                                onClick={(event) => {
                                    event.preventDefault();
                                    router.delete(route('admin.supplier-quotations.destroy', quotation.uuid));
                                }}
                            >
                                Yes, delete
                            </AlertDialogAction>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            ) : null}
        </AuthenticatedLayout>
    );
}
