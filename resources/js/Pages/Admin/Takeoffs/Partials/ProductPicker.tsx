import { stcRatingLabel } from '@/lib/productSpecs';
import { cn } from '@/lib/utils';
import { ChevronDownIcon } from 'lucide-react';
import { useState } from 'react';
import type { CatalogProduct } from './OpeningInclusions';

export const controlClass = 'h-10 w-full rounded-md border-input bg-background px-3 text-sm text-foreground shadow-sm';

function text(value: unknown): string {
    return typeof value === 'string' || typeof value === 'number' ? String(value).trim() : '';
}

export function productSummaryLine(product: CatalogProduct): string {
    const ada = product.ada === true ? 'ADA' : product.ada === false ? 'No ADA' : '';

    return [
        text(product.category_name),
        text(product.subcategory_name),
        text(product.name),
        ada,
        text(product.fire_label),
        text(product.thickness),
    ].filter(Boolean).join(' - ');
}

export function productChoice(product: CatalogProduct) {
    const ada = product.ada === true ? 'ADA yes' : product.ada === false ? 'ADA no' : '';

    return {
        group: [text(product.category_name), text(product.subcategory_name)].filter(Boolean).join(' - '),
        identity: [text(product.supplier_name), text(product.name)].filter(Boolean).join(' - '),
        specs: [
            text(product.sci_standard),
            text(product.cam_lift_hinge) ? `Cam lift ${text(product.cam_lift_hinge)}` : '',
            stcRatingLabel(text(product.stc_rating)),
            ada,
            text(product.fire_label) ? `Fire ${text(product.fire_label)}` : '',
            text(product.thickness),
        ].filter(Boolean),
    };
}

export default function ProductPicker({
    products,
    value,
    onChange,
    placeholder = 'Select a product',
    layout = 'stacked',
}: {
    products: CatalogProduct[];
    value: string;
    onChange: (id: string) => void;
    placeholder?: string;
    layout?: 'stacked' | 'line';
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
        const line = productSummaryLine(product);

        return [choice.group, choice.identity, line, ...choice.specs, product.name]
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
                    <span className="block truncate">
                        {layout === 'line'
                            ? (selected ? productSummaryLine(selected) || placeholder : placeholder)
                            : (selectedChoice?.identity || placeholder)}
                    </span>
                    {layout === 'stacked' && selectedChoice && (selectedChoice.group || selectedChoice.specs.length > 0) ? (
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
                            className={controlClass}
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
                                    {layout === 'line' ? (
                                        <span className="block truncate text-sm text-foreground">
                                            {productSummaryLine(product) || product.name}
                                        </span>
                                    ) : (
                                        <>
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
                                        </>
                                    )}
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
