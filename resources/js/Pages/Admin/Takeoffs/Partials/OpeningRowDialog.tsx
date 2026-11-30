import InputError from '@/Components/InputError';
import MaskedDecimalInput from '@/Components/MaskedDecimalInput';
import { Button } from '@/Components/ui/button';
import { cn } from '@/lib/utils';
import {
    AppWindowIcon,
    AudioLinesIcon,
    ChevronDownIcon,
    DoorOpenIcon,
    FlameIcon,
    HashIcon,
    PackageIcon,
    RulerIcon,
    Trash2Icon,
    XIcon,
    type LucideIcon,
} from 'lucide-react';
import type { PageProps } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import type { OpeningForm } from './OpeningEditor';
import { type CatalogProduct, type InclusionDraft } from './OpeningInclusions';
import { type OpeningInclusion, type SupplierQuote } from '../types';

function text(value: unknown): string {
    return typeof value === 'string' || typeof value === 'number' ? String(value).trim() : '';
}

function namesOf(rows: { name: string }[] | undefined): string[] {
    return (rows ?? []).map((row) => row.name).filter((name) => name.trim() !== '');
}

function percent(value: string | null | undefined): string {
    if (value === null || value === undefined || value.trim() === '') {
        return '';
    }

    const number = Number(value);

    return Number.isFinite(number) ? `${number}%` : '';
}

const controlClass = 'h-10 w-full rounded-md border-input bg-background px-3 text-sm text-foreground shadow-sm';

function SingleCheck({ name, value, options, onChange, invalid = false }: { name: string; value: string; options: { value: string; label: string }[]; onChange: (value: string) => void; invalid?: boolean }) {
    return (
        <div role="group" className={cn('flex min-w-0 flex-wrap gap-1 rounded-md', invalid && 'bg-red-50 p-1 ring-1 ring-red-500 dark:bg-red-950/40')}>
            {options.map((option) => {
                const checked = String(option.value) === String(value);

                return (
                    <label key={option.value} className={cn('inline-flex max-w-full min-w-0 cursor-pointer items-center gap-1 rounded-md bg-background/80 px-2 py-1 text-xs font-medium text-foreground', checked ? 'bg-emerald-50 ring-1 ring-emerald-600 dark:bg-emerald-950/40' : '', invalid && !checked ? 'ring-1 ring-red-400' : '')}>
                        <input
                            type="checkbox"
                            name={name}
                            className="size-3.5 shrink-0 rounded border-input"
                            checked={checked}
                            onChange={() => onChange(checked ? '' : option.value)}
                        />
                        <span className="min-w-0 wrap-break-word">{option.label}</span>
                    </label>
                );
            })}
        </div>
    );
}

const sectionTones = {
    emerald: {
        section: 'border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30',
        icon: 'bg-emerald-600 text-white',
        title: 'text-emerald-800 dark:text-emerald-200',
    },
    sky: {
        section: 'border-sky-200 bg-sky-50/70 dark:border-sky-900 dark:bg-sky-950/30',
        icon: 'bg-sky-600 text-white',
        title: 'text-sky-800 dark:text-sky-200',
    },
    amber: {
        section: 'border-amber-200 bg-amber-50/70 dark:border-amber-900 dark:bg-amber-950/30',
        icon: 'bg-amber-600 text-white',
        title: 'text-amber-800 dark:text-amber-200',
    },
    violet: {
        section: 'border-violet-200 bg-violet-50/70 dark:border-violet-900 dark:bg-violet-950/30',
        icon: 'bg-violet-600 text-white',
        title: 'text-violet-800 dark:text-violet-200',
    },
} as const;

function productKind(product: CatalogProduct): { label: string; icon: LucideIcon; tone: keyof typeof sectionTones } {
    if (product.kind === 'window') {
        return { label: 'Window', icon: AppWindowIcon, tone: 'sky' };
    }

    if (product.kind === 'part') {
        return { label: 'Part', icon: PackageIcon, tone: 'amber' };
    }

    return { label: 'Door', icon: DoorOpenIcon, tone: 'emerald' };
}

function SelectedProductCard({
    product,
    onRemove,
    children,
}: {
    product: CatalogProduct;
    onRemove: () => void;
    children?: ReactNode;
}) {
    const kind = productKind(product);
    const tone = sectionTones[kind.tone];
    const Icon = kind.icon;
    const title = [
        product.category_name,
        product.subcategory_name,
        product.supplier_name,
        product.name,
    ].map((value) => text(value)).filter(Boolean).join(' - ');
    const chips = [
        { icon: HashIcon, label: product.sku ? `SKU ${product.sku}` : '' },
        { icon: AudioLinesIcon, label: product.stc_rating ? `STC ${product.stc_rating}` : '' },
        { icon: FlameIcon, label: product.fire_label ? `Fire ${product.fire_label}` : '' },
        { icon: RulerIcon, label: product.thickness ? product.thickness : '' },
        { icon: AppWindowIcon, label: [product.glass_type, product.glazing_type, product.seal].map((value) => text(value)).filter(Boolean).join(' · ') },
    ].filter((chip) => chip.label !== '');

    return (
        <div className={cn('rounded-lg border p-3', tone.section)}>
            <div className="flex items-start gap-2">
                <span className={cn('flex size-8 shrink-0 items-center justify-center rounded-md', tone.icon)}>
                    <Icon className="size-4" />
                </span>
                <div className="min-w-0 flex-1">
                    <p className={cn('text-xs font-semibold uppercase tracking-wide', tone.title)}>
                        Selected {kind.label}
                    </p>
                    <p className="text-sm font-semibold wrap-break-word text-foreground">
                        {title || product.name}
                    </p>
                    {product.abbreviation ? (
                        <p className="mt-1 text-sm text-muted-foreground">{product.abbreviation}</p>
                    ) : null}
                </div>
                <Button type="button" variant="outline" size="sm" onClick={onRemove}>
                    <Trash2Icon className="size-4" />
                    Remove
                </Button>
            </div>
            {chips.length > 0 ? (
                <div className="mt-2 flex flex-wrap gap-1">
                    {chips.map((chip) => (
                        <span key={chip.label} className="inline-flex items-center gap-1 rounded-md bg-background/80 px-2 py-1 text-xs font-medium text-foreground">
                            <chip.icon className="size-3.5 text-muted-foreground" />
                            {chip.label}
                        </span>
                    ))}
                </div>
            ) : null}
            {children}
        </div>
    );
}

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
        <section className={cn('min-w-0 overflow-hidden rounded-lg border p-3', colors.section)}>
            <h3 className={cn('mb-2 flex items-center gap-2 text-sm font-semibold', colors.title)}>
                <span className={cn('flex size-7 items-center justify-center rounded-md', colors.icon)}>
                    <Icon className="size-4" />
                </span>
                {title}
            </h3>
            {children}
        </section>
    );
}

function productChoice(product: CatalogProduct) {
    const ada = product.ada === true ? 'ADA yes' : product.ada === false ? 'ADA no' : '';

    return {
        group: [text(product.category_name), text(product.subcategory_name)].filter(Boolean).join(' - '),
        identity: [text(product.supplier_name), text(product.name)].filter(Boolean).join(' - '),
        specs: [
            text(product.stc_rating) ? `STC ${text(product.stc_rating)}` : '',
            ada,
            text(product.fire_label) ? `Fire ${text(product.fire_label)}` : '',
            text(product.thickness),
        ].filter(Boolean),
    };
}

function ProductPicker({
    products,
    value,
    onChange,
}: {
    products: CatalogProduct[];
    value: string;
    onChange: (id: string) => void;
}) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const selected = products.find((product) => String(product.id) === value) ?? null;
    const selectedChoice = selected ? productChoice(selected) : null;
    const needle = query.trim().toLowerCase();
    const matches = products.filter((product) => {
        if (needle === '') {
            return true;
        }

        const choice = productChoice(product);

        return [choice.group, choice.identity, ...choice.specs, product.name]
            .join(' ')
            .toLowerCase()
            .includes(needle);
    });

    return (
        <div className="grid min-w-0 gap-2">
            <button
                type="button"
                className={cn(controlClass, 'flex h-auto min-h-10 min-w-0 items-center justify-between gap-2 py-1.5 text-left')}
                aria-expanded={open}
                onClick={() => setOpen((current) => !current)}
            >
                <span className="min-w-0">
                    <span className="block wrap-break-word">
                        {selectedChoice?.identity || 'Select a product'}
                    </span>
                    {selectedChoice && (selectedChoice.group || selectedChoice.specs.length > 0) ? (
                        <span className="block wrap-break-word text-xs text-muted-foreground">
                            {[selectedChoice.group, selectedChoice.specs.join(' · ')].filter(Boolean).join(' · ')}
                        </span>
                    ) : null}
                </span>
                <ChevronDownIcon className={cn('size-4 shrink-0 text-muted-foreground transition-transform', open && 'rotate-180')} />
            </button>
            {open ? (
                <div className="overflow-hidden rounded-md border border-border bg-background shadow-sm">
                    <div className="border-b border-border p-2">
                        <input
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder="Search category, manufacturer, model, STC..."
                            aria-label="Search products"
                            className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            autoFocus
                        />
                    </div>
                    <div className="max-h-56 space-y-0.5 overflow-y-auto p-1.5">
                        <button
                            type="button"
                            className="block w-full rounded-md px-2.5 py-2 text-left text-sm text-muted-foreground hover:bg-muted"
                            onClick={() => {
                                onChange('');
                                setQuery('');
                                setOpen(false);
                            }}
                        >
                            No product
                        </button>
                        {matches.map((product) => {
                            const choice = productChoice(product);
                            const active = String(product.id) === value;

                            return (
                                <button
                                    key={product.id}
                                    type="button"
                                    className={cn(
                                        'block w-full min-w-0 rounded-md px-2.5 py-2 text-left hover:bg-emerald-50 dark:hover:bg-emerald-950/30',
                                        active && 'bg-emerald-50 dark:bg-emerald-950/40',
                                    )}
                                    onClick={() => {
                                        onChange(String(product.id));
                                        setQuery('');
                                        setOpen(false);
                                    }}
                                >
                                    {choice.group ? (
                                        <span className="block wrap-break-word text-xs font-semibold text-emerald-800 dark:text-emerald-200">
                                            {choice.group}
                                        </span>
                                    ) : null}
                                    <span className="block wrap-break-word text-sm font-medium text-foreground">
                                        {choice.identity || product.name}
                                    </span>
                                    {choice.specs.length > 0 ? (
                                        <span className="mt-0.5 block wrap-break-word text-xs text-muted-foreground">
                                            {choice.specs.join(' · ')}
                                        </span>
                                    ) : null}
                                </button>
                            );
                        })}
                        {matches.length === 0 ? (
                            <p className="px-2.5 py-3 text-sm text-muted-foreground">
                                No products match.
                            </p>
                        ) : null}
                    </div>
                </div>
            ) : null}
        </div>
    );
}

type ProductSpecs = {
    door_configuration_id: string;
    handing: string;
    frame_type: string;
    door_panel: string;
    finish: string;
    door_hinge: string;
    sound_seal: string;
    vision_light: string;
    door_threshold: string;
};

type QueuedProduct = InclusionDraft & ProductSpecs & {
    inclusionId?: number;
    label: string;
};

function emptySpecs(): ProductSpecs {
    return {
        door_configuration_id: '',
        handing: '',
        frame_type: '',
        door_panel: '',
        finish: '',
        door_hinge: '',
        sound_seal: '',
        vision_light: '',
        door_threshold: '',
    };
}

function specsFromForm(form: OpeningForm): ProductSpecs {
    return {
        door_configuration_id: form.door_configuration_id ? String(form.door_configuration_id) : '',
        handing: form.handing ?? '',
        frame_type: form.frame_type ?? '',
        door_panel: form.door_panel ?? '',
        finish: form.finish ?? '',
        door_hinge: form.door_hinge ?? '',
        sound_seal: form.sound_seal ?? '',
        vision_light: form.vision_light ?? '',
        door_threshold: form.door_threshold ?? '',
    };
}

function specsFromInclusion(item: OpeningInclusion, form: OpeningForm): ProductSpecs {
    const own: ProductSpecs = {
        door_configuration_id: item.door_configuration_id ? String(item.door_configuration_id) : '',
        handing: item.handing ?? '',
        frame_type: item.frame_type ?? '',
        door_panel: item.door_panel ?? '',
        finish: item.finish ?? '',
        door_hinge: item.door_hinge ?? '',
        sound_seal: item.sound_seal ?? '',
        vision_light: item.vision_light ?? '',
        door_threshold: item.door_threshold ?? '',
    };

    if (Object.values(own).some((value) => value.trim() !== '')) {
        return own;
    }

    return String(item.product_id ?? '') === String(form.product_id) ? specsFromForm(form) : own;
}

function savedPrice(value: string | null | undefined): string {
    const amount = Number(String(value ?? '').replace(/,/g, ''));

    return Number.isFinite(amount) && amount > 0 ? String(value) : '';
}

function productTitle(product: CatalogProduct | undefined, fallback: string): string {
    const title = [product?.category_name, product?.subcategory_name, product?.supplier_name, product?.name]
        .map((value) => text(value))
        .filter(Boolean)
        .join(' - ');

    return title || fallback || 'Product';
}

function choiceGroups(product: CatalogProduct | null) {
    return [
        { title: 'Frame', field: 'frame_type' as const, names: namesOf(product?.frames) },
        { title: 'Panel', field: 'door_panel' as const, names: namesOf(product?.panels) },
        { title: 'Finish', field: 'finish' as const, names: namesOf(product?.finishes) },
        { title: 'Hinge', field: 'door_hinge' as const, names: namesOf(product?.hinges) },
        { title: 'Seal', field: 'sound_seal' as const, names: namesOf(product?.sound_seals) },
        { title: 'Vision', field: 'vision_light' as const, names: namesOf(product?.vision_lights) },
        { title: 'Threshold', field: 'door_threshold' as const, names: namesOf(product?.thresholds) },
    ].filter((group) => group.names.length > 0);
}

function seedProducts(inclusions: OpeningInclusion[], form: OpeningForm, catalog: CatalogProduct[]): QueuedProduct[] {
    const rows = inclusions.flatMap((item): QueuedProduct[] => {
        if (!item.product_id) {
            return [];
        }

        const product = catalog.find((row) => row.id === item.product_id);

        return [{
            inclusionId: item.id,
            product_id: String(item.product_id),
            tax_state_id: item.tax_state_id ? String(item.tax_state_id) : '',
            supplier_quote_id: item.supplier_quote_id ? String(item.supplier_quote_id) : '',
            supplier_name: item.supplier_name ?? '',
            unit_price: savedPrice(item.unit_price),
            notes: item.notes ?? '',
            label: productTitle(product, item.product_name || 'Product'),
            ...specsFromInclusion(item, form),
        }];
    });

    if (form.product_id && !rows.some((item) => item.product_id === String(form.product_id))) {
        const product = catalog.find((row) => String(row.id) === String(form.product_id));
        rows.unshift({
            product_id: String(form.product_id),
            tax_state_id: '',
            supplier_quote_id: '',
            supplier_name: product?.supplier_name ?? form.manufacturer ?? '',
            unit_price: '',
            notes: '',
            label: productTitle(product, form.product_model || 'Product'),
            ...specsFromForm(form),
        });
    }

    return rows;
}

const shownErrors = new Set(['door_configuration_id']);

export default function OpeningRowDialog({
    open,
    title,
    form,
    errors,
    saving,
    onChange,
    onClose,
    onSave,
    takeoffUuid = '',
    openingId = null,
    inclusions = [],
    quotes = [],
    canConfigure = false,
}: {
    open: boolean;
    title: string;
    form: OpeningForm;
    errors: Record<string, string>;
    saving: boolean;
    onChange: (patch: Partial<OpeningForm>) => void;
    onClose: () => void;
    onSave: (inclusions: InclusionDraft[], formPatch?: Partial<OpeningForm> | null) => void;
    takeoffUuid?: string;
    openingId?: number | null;
    inclusions?: OpeningInclusion[];
    quotes?: SupplierQuote[];
    canConfigure?: boolean;
}) {
    const page = usePage<PageProps<{
        doorTypes?: { id: number; name: string }[];
        costProducts?: CatalogProduct[];
        priceStates?: { id: number; name: string; abbreviation: string | null; rate?: string | null }[];
        priceStateId?: number | null;
    }>>();
    const catalogProducts = page.props.costProducts ?? [];
    const priceStates = page.props.priceStates ?? [];
    const doorTypes = page.props.doorTypes ?? [];
    const [choiceError, setChoiceError] = useState('');
    const [invalidChoice, setInvalidChoice] = useState<{ productId: string; field: string } | null>(null);
    const [queued, setQueued] = useState<QueuedProduct[]>(() => seedProducts(inclusions, form, catalogProducts));
    const extraErrors = Object.entries(errors).filter(([name, message]) => message && !shownErrors.has(name));
    const size = [form.width, form.height, form.depth].filter(Boolean).join(' × ');
    const summary = [
        form.opening_type === 'window' ? 'Window' : form.opening_type === 'door' ? 'Door' : form.opening_type,
        form.quantity ? `Qty ${form.quantity}` : null,
        size ? `${size} ${form.dimension_unit}` : null,
        form.location || null,
    ].filter(Boolean).join(' · ');

    const addProduct = (id: string) => {
        if (!id || queued.some((item) => item.product_id === id)) {
            return;
        }

        const product = catalogProducts.find((item) => String(item.id) === id);

        if (!product) {
            return;
        }

        setChoiceError('');
        setQueued((current) => [...current, {
            product_id: String(product.id),
            tax_state_id: '',
            supplier_quote_id: '',
            supplier_name: product.supplier_name ?? '',
            unit_price: '',
            notes: '',
            label: productTitle(product, product.name),
            ...emptySpecs(),
        }]);
    };

    const updateProduct = (productId: string, patch: Partial<QueuedProduct>) => {
        setChoiceError('');
        setInvalidChoice((current) => current?.productId === productId ? null : current);
        setQueued((current) => current.map((item) => item.product_id === productId ? { ...item, ...patch } : item));
    };

    const removeQueued = (productId: string) => {
        const linked = queued.find((item) => item.product_id === productId);
        setQueued((current) => current.filter((item) => item.product_id !== productId));

        if (linked?.inclusionId && takeoffUuid && openingId) {
            router.delete(route('admin.takeoffs.inclusions.destroy', [takeoffUuid, openingId, linked.inclusionId]), {
                preserveScroll: true,
            });
        }
    };

    const problemFor = (item: QueuedProduct): { field: string; message: string } | null => {
        const product = catalogProducts.find((row) => String(row.id) === item.product_id);

        if (!product) {
            return null;
        }

        const configurations = product.kind === 'door' ? product.configurations ?? [] : [];

        if (configurations.length > 0 && !item.door_configuration_id) {
            return { field: 'door_configuration_id', message: `Select the configuration for ${item.label}.` };
        }

        if (product.kind === 'door' && (product.handings ?? []).length > 0 && !item.handing) {
            return { field: 'handing', message: `Select the handing for ${item.label}.` };
        }

        const missing = choiceGroups(product).find((group) => (item[group.field] ?? '').trim() === '');

        if (missing) {
            return { field: missing.field, message: `Select the ${missing.title.toLowerCase()} for ${item.label}.` };
        }

        return null;
    };

    const saveOpening = () => {
        for (const item of queued) {
            const problem = problemFor(item);

            if (problem) {
                setChoiceError(problem.message);
                setInvalidChoice({ productId: item.product_id, field: problem.field });
                window.setTimeout(() => {
                    window.document.getElementById(`choice-${item.product_id}-${problem.field}`)?.scrollIntoView({ block: 'nearest' });
                }, 40);

                return;
            }
        }

        const first = queued[0];
        const product = first ? catalogProducts.find((row) => String(row.id) === first.product_id) : null;
        const glazing = product ? [product.glass_type, product.glazing_type, product.seal].filter(Boolean).join(' · ') : '';
        const patch: Partial<OpeningForm> = first ? {
            product_id: first.product_id,
            product_model: product?.name ?? first.label,
            manufacturer: product?.supplier_name ?? first.supplier_name,
            ...(product?.kind === 'door' || product?.kind === 'window' ? { opening_type: product.kind } : {}),
            door_configuration_id: first.door_configuration_id,
            handing: first.handing,
            frame_type: first.frame_type,
            door_panel: first.door_panel,
            finish: first.finish,
            door_hinge: first.door_hinge,
            sound_seal: first.sound_seal,
            vision_light: first.vision_light,
            door_threshold: first.door_threshold,
            ...(product?.kind === 'window' && glazing ? { glazing } : {}),
            ...(!form.scheduled_thickness && product?.thickness ? { scheduled_thickness: product.thickness } : {}),
        } : {
            product_id: '',
            product_model: '',
            manufacturer: '',
            door_configuration_id: '',
            handing: '',
            frame_type: '',
            door_panel: '',
            finish: '',
            door_hinge: '',
            sound_seal: '',
            vision_light: '',
            door_threshold: '',
        };

        setChoiceError('');
        setInvalidChoice(null);
        onSave(queued, patch);
    };

    useEffect(() => {
        if (!open) {
            return;
        }

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [onClose, open]);

    if (!open || typeof window === 'undefined') {
        return null;
    }

    return createPortal(
        <>
            <div className="fixed inset-0 z-50 bg-zinc-950/50" onClick={onClose} aria-hidden="true" />
            <aside className="fixed inset-y-0 right-0 z-50 flex w-full max-w-xl flex-col border-l border-border bg-background text-foreground shadow-2xl" role="dialog" aria-modal="true" aria-label={`Edit ${title}`}>
                <div className="flex h-full min-h-0 flex-col">
                <div className="shrink-0 border-b px-5 py-4">
                    <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <h2 className="text-lg font-semibold">Edit {title}</h2>
                            <p className="text-sm text-muted-foreground">{summary || 'Set the opening, then save it on this row.'}</p>
                        </div>
                        <Button type="button" variant="outline" size="icon" aria-label="Close" onClick={onClose}>
                            <XIcon />
                        </Button>
                    </div>
                </div>
                <form className="flex min-h-0 flex-1 flex-col" onSubmit={(event) => { event.preventDefault(); saveOpening(); }}>
                    <div className="shrink-0 border-b px-6 py-3">
                        <Section title="Product" icon={PackageIcon} tone="emerald">
                            <div className="grid min-w-0 gap-2 text-sm">
                                <span className="font-medium text-foreground">Verified product</span>
                                <ProductPicker products={catalogProducts} value="" onChange={addProduct} />
                                <p className="text-sm text-muted-foreground">Select a product. Each door or window keeps its configuration on its own panel.</p>
                            </div>
                        </Section>
                    </div>
                    <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-6 py-4">
                        {extraErrors.map(([name, message]) => <InputError key={name} message={message} />)}
                        <InputError message={choiceError} />
                        {queued.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No products on this opening yet.</p>
                        ) : null}
                        {queued.map((item) => {
                            const product = catalogProducts.find((row) => String(row.id) === item.product_id);

                            if (!product) {
                                return (
                                    <div key={item.product_id} className="flex items-start justify-between gap-2 rounded-lg border p-3">
                                        <p className="min-w-0 wrap-break-word text-sm font-semibold text-foreground">{item.label}</p>
                                        <Button type="button" variant="outline" size="sm" onClick={() => removeQueued(item.product_id)}>
                                            <Trash2Icon className="size-4" />
                                            Remove
                                        </Button>
                                    </div>
                                );
                            }

                            const configurationOptions = (product.kind === 'door' ? product.configurations ?? [] : [])
                                .map((type) => ({ value: String(type.id), label: type.name }));

                            if (item.door_configuration_id && !configurationOptions.some((option) => option.value === item.door_configuration_id)) {
                                const saved = doorTypes.find((type) => String(type.id) === item.door_configuration_id);

                                if (saved) {
                                    configurationOptions.unshift({ value: String(saved.id), label: saved.name });
                                }
                            }

                            const handingOptions = (product.handings ?? []).map((handing) => ({ value: handing.name, label: handing.name }));

                            if (item.handing && !handingOptions.some((option) => option.value === item.handing)) {
                                handingOptions.unshift({ value: item.handing, label: item.handing });
                            }

                            const groups = choiceGroups(product);
                            const stateChoices = priceStates.map((state) => {
                                const row = (product.state_prices ?? []).find((price) => price.tax_state_id === state.id);
                                const rate = percent(row?.tax_rate) || percent(state.rate);
                                const name = state.abbreviation ? `${state.abbreviation} — ${state.name}` : state.name;

                                return {
                                    value: String(state.id),
                                    label: rate ? `${name} · ${rate}` : name,
                                };
                            });

                            const productIndex = queued.indexOf(item);
                            const missing = (field: string) => (
                                (invalidChoice?.productId === item.product_id && invalidChoice.field === field)
                                || Boolean(errors[`inclusions.${productIndex}.${field}`])
                                || (productIndex === 0 && Boolean(errors[field]))
                            );
                            const priceInvalid = Boolean(errors['inclusion.unit_price'] || errors.unit_price || errors[`inclusions.${productIndex}.unit_price`]);

                            return (
                                <SelectedProductCard key={item.product_id} product={product} onRemove={() => removeQueued(item.product_id)}>
                                    <div className="mt-3 grid min-w-0 gap-3">
                                        {configurationOptions.length > 0 ? (
                                            <div id={`choice-${item.product_id}-door_configuration_id`} className="grid min-w-0 gap-1">
                                                <span className={cn('text-xs font-medium', missing('door_configuration_id') ? 'text-red-600' : 'text-foreground')}>Configuration</span>
                                                <SingleCheck
                                                    name={`opening-configuration-${item.product_id}`}
                                                    value={item.door_configuration_id}
                                                    options={configurationOptions}
                                                    invalid={missing('door_configuration_id')}
                                                    onChange={(value) => updateProduct(item.product_id, { door_configuration_id: value })}
                                                />
                                                <InputError message={errors.door_configuration_id} />
                                            </div>
                                        ) : null}
                                        {handingOptions.length > 0 ? (
                                            <div id={`choice-${item.product_id}-handing`} className="grid min-w-0 gap-1">
                                                <span className={cn('text-xs font-medium', missing('handing') ? 'text-red-600' : 'text-foreground')}>Handing</span>
                                                <SingleCheck
                                                    name={`opening-handing-${item.product_id}`}
                                                    value={item.handing}
                                                    options={handingOptions}
                                                    invalid={missing('handing')}
                                                    onChange={(value) => updateProduct(item.product_id, { handing: value })}
                                                />
                                            </div>
                                        ) : null}
                                        {groups.map((group) => (
                                            <div key={group.field} id={`choice-${item.product_id}-${group.field}`} className="grid min-w-0 gap-1">
                                                <span className={cn('text-xs font-medium', missing(group.field) ? 'text-red-600' : 'text-foreground')}>{group.title}</span>
                                                <SingleCheck
                                                    name={`opening-${group.field}-${item.product_id}`}
                                                    value={item[group.field]}
                                                    options={group.names.map((name) => ({ value: name, label: name }))}
                                                    invalid={missing(group.field)}
                                                    onChange={(value) => updateProduct(item.product_id, { [group.field]: value })}
                                                />
                                            </div>
                                        ))}
                                        {canConfigure ? (
                                            <div className="grid min-w-0 gap-1">
                                                <div className="flex min-w-0 flex-wrap items-end gap-2">
                                                    <label className="grid w-36 min-w-0 gap-1 text-xs font-medium text-foreground">
                                                        State tax
                                                        <select
                                                            className="h-8 w-full rounded-md border-input bg-background px-2 text-xs text-foreground shadow-sm"
                                                            value={item.tax_state_id}
                                                            onChange={(event) => updateProduct(item.product_id, { tax_state_id: event.target.value })}
                                                        >
                                                            <option value="">Select a state</option>
                                                            {stateChoices.map((choice) => (
                                                                <option key={choice.value} value={choice.value}>{choice.label}</option>
                                                            ))}
                                                        </select>
                                                    </label>
                                                    <label className={cn('grid min-w-0 flex-1 gap-1 text-xs font-medium', priceInvalid ? 'text-red-600' : 'text-foreground')}>
                                                        Price
                                                        <MaskedDecimalInput
                                                            id={`opening-product-price-${item.product_id}`}
                                                            className={cn('h-8', priceInvalid && 'ring-1 ring-red-500')}
                                                            prefix="$"
                                                            value={item.unit_price}
                                                            onChange={(value) => updateProduct(item.product_id, { unit_price: value })}
                                                            placeholder="0.00"
                                                        />
                                                    </label>
                                                </div>
                                                <InputError message={errors['inclusion.unit_price'] || errors.unit_price || errors[`inclusions.${productIndex}.unit_price`]} />
                                            </div>
                                        ) : null}
                                    </div>
                                </SelectedProductCard>
                            );
                        })}
                    </div>
                    <div className="flex shrink-0 flex-row justify-end gap-3 border-t bg-muted/30 px-5 py-4">
                        <Button type="button" variant="outline" onClick={onClose}>Close</Button>
                        <Button type="submit" variant="create" disabled={saving}>{saving ? 'Saving' : 'Save opening'}</Button>
                    </div>
                </form>
                </div>
            </aside>
        </>,
        window.document.body,
    );
}
