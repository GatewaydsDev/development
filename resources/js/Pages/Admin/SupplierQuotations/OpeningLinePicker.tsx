import MaskedDecimalInput from '@/Components/MaskedDecimalInput';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { cn } from '@/lib/utils';
import type { CatalogProduct } from '@/Pages/Admin/Takeoffs/Partials/OpeningInclusions';
import { productSummaryLine } from '@/Pages/Admin/Takeoffs/Partials/ProductPicker';
import { Trash2Icon } from 'lucide-react';
import { useMemo, useState } from 'react';

export type OpeningLine = {
    opening_id: string;
    product_id: string;
    service_id: string;
    unit_price: string;
    notes: string;
};

type ServiceOption = { id: number; name: string };
type OpeningOption = { id: number; label: string };
type Choice = { id: string; label: string; price: string; door: boolean };

function moneyText(value: unknown): string {
    return value === null || value === undefined ? '' : String(value);
}

export default function OpeningLinePicker({
    openings,
    selectedIds,
    onSelectedIds,
    products,
    services,
    lines,
    onChange,
    productsReady,
    onNewProduct,
}: {
    openings: OpeningOption[];
    selectedIds: string[];
    onSelectedIds: (ids: string[]) => void;
    products: CatalogProduct[];
    services: ServiceOption[];
    lines: OpeningLine[];
    onChange: (lines: OpeningLine[]) => void;
    productsReady: boolean;
    onNewProduct: () => void;
}) {
    const [chooser, setChooser] = useState<{ openingId: string; kind: 'product' | 'service' } | null>(null);
    const [query, setQuery] = useState('');
    const productChoices = useMemo<Choice[]>(() => products.map((product) => ({
        id: String(product.id),
        label: productSummaryLine(product),
        price: moneyText((product as CatalogProduct & { price?: string | null }).price),
        door: product.kind === 'door',
    })), [products]);
    const serviceChoices = useMemo<Choice[]>(() => services.map((service) => ({
        id: String(service.id),
        label: service.name,
        price: '',
        door: false,
    })), [services]);
    const chooserOpening = openings.find((opening) => String(opening.id) === chooser?.openingId);
    const needle = query.trim().toLowerCase();
    const choices = (chooser?.kind === 'service' ? serviceChoices : productChoices)
        .filter((item) => needle === '' || item.label.toLowerCase().includes(needle));
    const doors = choices.filter((item) => item.door);
    const others = choices.filter((item) => !item.door);

    const toggleOpening = (id: string, checked: boolean) => {
        onSelectedIds(checked ? selectedIds.filter((item) => item !== id) : [...selectedIds, id]);
    };

    const addLine = (choice: Choice) => {
        if (!chooser) {
            return;
        }

        const openingId = chooser.openingId;
        const sameItem = (line: OpeningLine) => chooser.kind === 'service' ? line.service_id === choice.id : line.product_id === choice.id;
        const usedElsewhere = lines.some((line) => line.opening_id !== openingId && sameItem(line));

        if (usedElsewhere) {
            return;
        }

        const exists = lines.some((line) => line.opening_id === openingId && sameItem(line));

        if (!exists) {
            onChange([...lines, {
                opening_id: openingId,
                product_id: chooser.kind === 'product' ? choice.id : '',
                service_id: chooser.kind === 'service' ? choice.id : '',
                unit_price: choice.price,
                notes: '',
            }]);
        }

        setChooser(null);
        setQuery('');
    };

    const labelFor = (line: OpeningLine) => {
        if (line.product_id) {
            return productChoices.find((item) => item.id === line.product_id)?.label || 'Product';
        }

        return serviceChoices.find((item) => item.id === line.service_id)?.label || 'Service';
    };

    const takenOn = (item: Choice): string => {
        const line = lines.find((row) => chooser?.kind === 'service' ? row.service_id === item.id : row.product_id === item.id);

        if (!line) {
            return '';
        }

        if (line.opening_id === chooser?.openingId) {
            return 'Already on this opening';
        }

        return `Already on ${openings.find((opening) => String(opening.id) === line.opening_id)?.label || 'another opening'}`;
    };

    const renderChoices = (title: string, items: Choice[]) => {
        if (items.length === 0) {
            return null;
        }

        return (
            <div className="grid gap-1">
                {chooser?.kind === 'product' ? <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{title}</p> : null}
                {items.map((item) => {
                    const taken = takenOn(item);

                    return (
                        <button key={item.id} type="button" disabled={taken !== ''} className="rounded-md px-2 py-2 text-left text-sm hover:bg-muted disabled:cursor-not-allowed disabled:text-muted-foreground disabled:hover:bg-transparent" onClick={() => addLine(item)}>
                            {item.label}{taken ? ` · ${taken}` : ''}
                        </button>
                    );
                })}
            </div>
        );
    };

    return (
        <>
            <div className="mt-2 flex flex-wrap gap-2">
                {openings.map((opening) => {
                    const id = String(opening.id);
                    const checked = selectedIds.includes(id);
                    const rows = lines.filter((line) => line.opening_id === id);

                    return (
                        <div key={opening.id} className={cn('flex w-64 shrink-0 flex-col rounded-md border px-2 py-1.5', checked ? 'border-emerald-600 bg-emerald-50 text-emerald-950 dark:border-emerald-500 dark:bg-emerald-950/40 dark:text-emerald-100' : 'border-input bg-background')}>
                            <div className="flex min-h-9 min-w-0 flex-wrap items-center gap-1.5">
                                <label className="flex min-w-0 flex-1 items-center gap-2">
                                    <input
                                        type="checkbox"
                                        className="size-4 shrink-0 rounded border-input"
                                        checked={checked}
                                        onChange={() => toggleOpening(id, checked)}
                                    />
                                    <span className="min-w-0 flex-1 truncate text-sm">{opening.label}</span>
                                </label>
                                {checked ? (
                                    <span className="flex shrink-0 gap-1">
                                        <Button type="button" variant="outline" size="sm" className="h-7 rounded-lg bg-background px-2 text-xs" onClick={() => { setQuery(''); setChooser({ openingId: id, kind: 'product' }); }}>
                                            Product
                                        </Button>
                                        <Button type="button" variant="outline" size="sm" className="h-7 rounded-lg bg-background px-2 text-xs" onClick={() => { setQuery(''); setChooser({ openingId: id, kind: 'service' }); }}>
                                            Service
                                        </Button>
                                    </span>
                                ) : null}
                            </div>
                            {checked && rows.length > 0 ? (
                                <div className="mt-1 grid gap-1 border-t border-emerald-200 pt-1 dark:border-emerald-900">
                                    {rows.map((line) => (
                                        <div key={`${line.product_id}-${line.service_id}`} className="grid grid-cols-[minmax(0,1fr)_5.5rem_auto] items-center gap-1">
                                            <p className="min-w-0 truncate text-xs">{labelFor(line)}</p>
                                            <MaskedDecimalInput
                                                className="h-7 w-full bg-background px-1.5 text-xs"
                                                prefix="$"
                                                value={line.unit_price}
                                                onChange={(value) => onChange(lines.map((item) => item === line ? { ...item, unit_price: value } : item))}
                                                placeholder="0.00"
                                            />
                                            <Button type="button" variant="outline" size="icon" className="size-7 rounded-lg bg-background" aria-label={`Remove ${labelFor(line)}`} onClick={() => onChange(lines.filter((item) => item !== line))}>
                                                <Trash2Icon className="size-3.5" />
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                            ) : null}
                        </div>
                    );
                })}
            </div>
            <Dialog open={chooser !== null} onOpenChange={(open) => { if (!open) { setChooser(null); setQuery(''); } }}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{chooser?.kind === 'service' ? 'Service' : 'Product'} for {chooserOpening?.label ?? 'this opening'}</DialogTitle>
                        <DialogDescription>
                            {chooser?.kind === 'service' ? 'Choose a service for this opening. A service already on another opening cannot be used again.' : 'Choose the door or product for this opening. A product already on another opening cannot be used again.'}
                        </DialogDescription>
                    </DialogHeader>
                    <input
                        className="h-11 w-full rounded-md border-input bg-background px-3 text-sm text-foreground shadow-sm"
                        value={query}
                        placeholder={chooser?.kind === 'service' ? 'Search services' : 'Search products'}
                        onChange={(event) => setQuery(event.target.value)}
                    />
                    <div className="max-h-72 space-y-3 overflow-y-auto">
                        {chooser?.kind === 'service' ? renderChoices('Services', choices) : (
                            <>
                                {renderChoices('Doors', doors)}
                                {renderChoices('Other products', others)}
                            </>
                        )}
                        {choices.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {chooser?.kind === 'service' ? 'No services yet.' : productsReady ? 'No products for this supplier yet.' : 'Select a supplier first.'}
                            </p>
                        ) : null}
                    </div>
                    {chooser?.kind === 'product' ? (
                        <Button type="button" variant="create" size="sm" className="rounded-lg" disabled={!productsReady} onClick={onNewProduct}>
                            New product
                        </Button>
                    ) : null}
                </DialogContent>
            </Dialog>
        </>
    );
}
