import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import ActionHint from '@/Components/ActionHint';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import DirectoryFieldLabel from '@/Components/DirectoryFieldLabel';
import PaginationNav from '@/Components/PaginationNav';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { Head, Link, router } from '@inertiajs/react';
import { applyMarkup, formatCurrency } from '@/lib/money';
import { cn } from '@/lib/utils';
import {
    EditIcon,
    EyeIcon,
    FileTextIcon,
    PackageIcon,
    PlusIcon,
    PrinterIcon,
    SearchIcon,
} from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import {
    isAssemblyProduct,
    isDoorProduct,
    isWindowProduct,
    kindLabel,
    type ProductOptions,
    type ProductPayload,
    type ProductsPaginator,
} from './types';

type IndexProps = {
    filters: {
        search?: string;
        type?: number | string;
        highlight?: string | null;
    };
    options: ProductOptions;
    products: ProductsPaginator;
};

const compactBadgeClassName =
    'h-4 max-w-full truncate rounded-full px-1.5 text-[10px] leading-none';

const productRowGridClassName =
    'xl:grid-cols-[minmax(14rem,1.4fr)_minmax(8rem,0.7fr)_5.25rem_minmax(22rem,2.6fr)_11rem]';

const doorSpecGroups: Array<{
    label: string;
    key:
        | 'configurations'
        | 'handings'
        | 'frames'
        | 'panels'
        | 'finishes'
        | 'hinges'
        | 'sound_seals'
        | 'vision_lights'
        | 'thresholds';
    className: string;
}> = [
    {
        label: 'Configuration',
        key: 'configurations',
        className:
            'border-sky-300 bg-sky-100 text-sky-950 dark:border-sky-800 dark:bg-sky-900/60 dark:text-sky-50',
    },
    {
        label: 'Handing',
        key: 'handings',
        className:
            'border-emerald-300 bg-emerald-100 text-emerald-950 dark:border-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-50',
    },
    {
        label: 'Frame',
        key: 'frames',
        className:
            'border-amber-300 bg-amber-100 text-amber-950 dark:border-amber-800 dark:bg-amber-900/60 dark:text-amber-50',
    },
    {
        label: 'Panel',
        key: 'panels',
        className:
            'border-violet-300 bg-violet-100 text-violet-950 dark:border-violet-800 dark:bg-violet-900/60 dark:text-violet-50',
    },
    {
        label: 'Finish',
        key: 'finishes',
        className:
            'border-emerald-300 bg-emerald-100 text-emerald-950 dark:border-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-50',
    },
    {
        label: 'Hinge',
        key: 'hinges',
        className:
            'border-sky-300 bg-sky-100 text-sky-950 dark:border-sky-800 dark:bg-sky-900/60 dark:text-sky-50',
    },
    {
        label: 'Seal',
        key: 'sound_seals',
        className:
            'border-amber-300 bg-amber-100 text-amber-950 dark:border-amber-800 dark:bg-amber-900/60 dark:text-amber-50',
    },
    {
        label: 'Vision',
        key: 'vision_lights',
        className:
            'border-violet-300 bg-violet-100 text-violet-950 dark:border-violet-800 dark:bg-violet-900/60 dark:text-violet-50',
    },
    {
        label: 'Threshold',
        key: 'thresholds',
        className:
            'border-emerald-300 bg-emerald-100 text-emerald-950 dark:border-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-50',
    },
];

function DoorCatalogTable({ product }: { product: ProductPayload }) {
    const groups = doorSpecGroups.flatMap((group) => {
        const items = product[group.key];

        if (!Array.isArray(items) || items.length === 0) {
            return [];
        }

        return [{ ...group, items }];
    });
    const ratings = [
        product.stc_rating ? `STC ${product.stc_rating}` : null,
        product.ada === true
            ? 'ADA yes'
            : product.ada === false
              ? 'ADA no'
              : null,
        product.fire_label ? `Fire ${product.fire_label}` : null,
        product.thickness ? product.thickness : null,
        product.sku ? `SKU ${product.sku}` : null,
    ].filter((line): line is string => Boolean(line));

    return (
        <div className="min-w-0 bg-transparent">
            {ratings.length > 0 ? (
                <p className="py-1.5 text-xs font-medium text-emerald-800 dark:text-emerald-200">
                    {ratings.join(' · ')}
                </p>
            ) : null}
            <table className="w-full border-collapse bg-transparent text-sm">
                <thead>
                    <tr className="text-left text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">
                        <th className="w-32 py-1.5 pr-3">Catalog</th>
                        <th className="py-1.5">Selected</th>
                    </tr>
                </thead>
                <tbody>
                    {groups.length > 0 ? (
                        groups.map((group) => (
                            <tr key={group.label}>
                                <th
                                    scope="row"
                                    className="py-1.5 pr-3 text-left text-xs font-semibold text-foreground"
                                >
                                    {group.label}
                                </th>
                                <td className="py-1.5">
                                    <div className="flex flex-wrap gap-1">
                                        {group.items.map((item) => (
                                            <Badge
                                                key={item.id}
                                                variant="outline"
                                                className={cn(
                                                    compactBadgeClassName,
                                                    group.className,
                                                )}
                                            >
                                                {item.name}
                                            </Badge>
                                        ))}
                                    </div>
                                </td>
                            </tr>
                        ))
                    ) : (
                        <tr>
                            <td
                                colSpan={2}
                                className="py-1.5 text-sm text-muted-foreground"
                            >
                                No specifications yet.
                            </td>
                        </tr>
                    )}
                </tbody>
            </table>
        </div>
    );
}

function CatalogBadges({
    items,
    className,
}: {
    items?: Array<{ id: number; name: string }>;
    className?: string;
}) {
    if (!items?.length) {
        return <span className="text-sm text-muted-foreground">—</span>;
    }

    return (
        <div className="flex flex-col items-start gap-1">
            {items.map((item) => (
                <Badge
                    key={item.id}
                    variant="outline"
                    className={cn(compactBadgeClassName, className)}
                >
                    {item.name}
                </Badge>
            ))}
        </div>
    );
}

export default function Index({ filters, options, products }: IndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [type, setType] = useState(
        filters.type ? String(filters.type) : '',
    );
    const highlightedProductUuid = filters.highlight ?? null;

    useEffect(() => {
        if (!highlightedProductUuid) {
            return;
        }

        document
            .getElementById(`product-row-${highlightedProductUuid}`)
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, [highlightedProductUuid]);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        router.get(
            route('admin.products.index'),
            { search, type },
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const exportQuery = {
        search: search || undefined,
        type: type || undefined,
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <nav className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <span>Administration</span>
                            <span>/</span>
                            <span className="text-foreground">Products</span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Products
                        </h2>
                    </div>

                    {options.can.create && (
                        <Button asChild variant="create">
                            <Link href={route('admin.products.create')}>
                                <PlusIcon className="size-4" />
                                Add product
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Products" />

            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <div className="grid gap-4 md:ml-auto md:w-full md:max-w-sm">
                        <Card className="border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <PackageIcon className="size-4 text-emerald-600 dark:text-emerald-300" />
                                    Total products
                                </CardTitle>
                                <CardDescription>
                                    Reusable doors, windows, parts, and
                                    services.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <p className="text-3xl font-semibold">
                                    {products.total}
                                </p>
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="border-sky-200 shadow-sm dark:border-sky-900">
                        <CardHeader className="gap-4 md:grid-cols-[1fr_auto] md:items-center">
                            <div>
                                <CardTitle className="flex items-center gap-2"><PackageIcon className="size-4 text-sky-600 dark:text-sky-300" />Product directory</CardTitle>
                                <CardDescription>
                                    Search doors, windows, parts, and services.
                                </CardDescription>
                            </div>
                            <div className="flex w-full flex-col gap-2 sm:w-auto">
                                <form
                                    onSubmit={submit}
                                    className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row"
                                >
                                    <ListSearchInput
                                        value={search}
                                        onChange={setSearch}
                                        onClear={() =>
                                            router.get(
                                                route('admin.products.index'),
                                                { type },
                                                { preserveState: true, replace: true },
                                            )
                                        }
                                        placeholder="Search products"
                                    />
                                    <select
                                        value={type}
                                        onChange={(event) =>
                                            setType(event.target.value)
                                        }
                                        className="h-11 min-w-[8.5rem] rounded-md border border-border bg-background px-4 text-sm text-foreground"
                                    >
                                        <option value="">All types</option>
                                        {(options.types ?? []).map((item) => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                    <Button type="submit" className={`${listSearchButtonClassName} bg-emerald-600 text-white hover:bg-emerald-700`}>
                                        <SearchIcon data-icon="inline-start" />
                                        Search
                                    </Button>
                                </form>
                                <div className="flex flex-wrap gap-2 sm:justify-end">
                                    <Button variant="outline" asChild>
                                        <a
                                            href={route(
                                                'admin.products.print',
                                                exportQuery,
                                            )}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <PrinterIcon className="size-4" />
                                            Print
                                        </a>
                                    </Button>
                                    <Button variant="outline" asChild>
                                        <a
                                            href={route(
                                                'admin.products.export.pdf',
                                                exportQuery,
                                            )}
                                        >
                                            <FileTextIcon className="size-4" />
                                            PDF
                                        </a>
                                    </Button>
                                    <Button variant="outline" asChild>
                                        <a
                                            href={route(
                                                'admin.products.export.word',
                                                exportQuery,
                                            )}
                                        >
                                            <FileTextIcon className="size-4" />
                                            Word 2026
                                        </a>
                                    </Button>
                                </div>
                            </div>
                        </CardHeader>

                        <CardContent>
                            <div className="overflow-x-auto rounded-lg border border-border">
                                <div className={cn('hidden items-center gap-3 border-b border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200 xl:grid', productRowGridClassName)}>
                                    <div>Model</div>
                                    <div>Manufacturer</div>
                                    <div>Type</div>
                                    <div>Specifications</div>
                                    <div className="text-right">Actions</div>
                                </div>

                                {products.data.length > 0 ? (
                                    products.data.map((product) => (
                                        <div
                                            id={`product-row-${product.uuid}`}
                                            key={product.id}
                                            className={cn(
                                                'grid gap-3 border-b border-border px-4 py-4 last:border-b-0 xl:min-h-20 xl:items-start xl:gap-3',
                                                productRowGridClassName,
                                                highlightedProductUuid ===
                                                    product.uuid &&
                                                    'bg-emerald-50 dark:bg-emerald-950/30',
                                            )}
                                        >
                                            <div className="min-w-0">
                                                <DirectoryFieldLabel hideFrom="xl">
                                                    Model
                                                </DirectoryFieldLabel>
                                                <p className="font-medium text-foreground wrap-break-word">
                                                    {product.name}
                                                </p>
                                                {product.abbreviation ? (
                                                    <p className="truncate text-sm font-medium text-emerald-700 dark:text-emerald-300">
                                                        {product.abbreviation}
                                                    </p>
                                                ) : null}
                                                {product.constructions
                                                    ?.length &&
                                                !isWindowProduct(product) ? (
                                                    <div className="mt-1">
                                                        <CatalogBadges
                                                            items={
                                                                product.constructions
                                                            }
                                                        />
                                                    </div>
                                                ) : null}
                                            </div>
                                            <div className="min-w-0 text-sm text-muted-foreground">
                                                <DirectoryFieldLabel hideFrom="xl">
                                                    Manufacturer
                                                </DirectoryFieldLabel>
                                                {product.manufacturer?.name ||
                                                    'Not added yet'}
                                            </div>
                                            <div>
                                                <DirectoryFieldLabel hideFrom="xl">
                                                    Type
                                                </DirectoryFieldLabel>
                                                <Badge
                                                    variant="outline"
                                                    className={
                                                        compactBadgeClassName
                                                    }
                                                >
                                                    {product.type?.name ||
                                                        kindLabel(product.kind)}
                                                </Badge>
                                            </div>
                                            {isDoorProduct(product) ? (
                                                <div className="min-w-0">
                                                    <DoorCatalogTable
                                                        product={product}
                                                    />
                                                </div>
                                            ) : (
                                                <div className="grid min-w-0 gap-3 sm:grid-cols-2">
                                            <div className="min-w-0">
                                                <p className="mb-1 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                                    {isWindowProduct(product)
                                                        ? 'Glass type'
                                                        : 'Configuration'}
                                                </p>
                                                {isWindowProduct(product) ? (
                                                    <p className="truncate text-sm text-muted-foreground">
                                                        {product.glass_type
                                                            ?.name || '—'}
                                                    </p>
                                                ) : (
                                                    <CatalogBadges
                                                        items={
                                                            product.configurations
                                                        }
                                                    />
                                                )}
                                            </div>
                                            <div className="min-w-0">
                                                <p className="mb-1 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                                    {isWindowProduct(product)
                                                        ? 'Glazing'
                                                        : 'Handing'}
                                                </p>
                                                {isWindowProduct(product) ? (
                                                    <p className="truncate text-sm text-muted-foreground">
                                                        {product.glazing_type
                                                            ?.name || '—'}
                                                    </p>
                                                ) : (
                                                    <CatalogBadges
                                                        items={product.handings}
                                                    />
                                                )}
                                            </div>
                                                <div className="min-w-0 text-sm text-muted-foreground">
                                                    <p className="mb-1 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                                        Sell price
                                                    </p>
                                                    {(product.state_prices ?? [])
                                                        .length > 0 ? (
                                                        <div className="flex flex-col gap-1">
                                                            {product.state_prices?.map(
                                                                (statePrice) => {
                                                                    const sellPrice =
                                                                        applyMarkup(
                                                                            statePrice.price,
                                                                            statePrice.markup_percent,
                                                                        );

                                                                    return (
                                                                        <p
                                                                            key={
                                                                                statePrice.id ??
                                                                                statePrice.tax_state_id
                                                                            }
                                                                        >
                                                                            {statePrice
                                                                                .tax_state
                                                                                ?.name
                                                                                ? `${statePrice.tax_state.name} `
                                                                                : ''}
                                                                            {sellPrice ===
                                                                            null
                                                                                ? '—'
                                                                                : formatCurrency(
                                                                                      sellPrice,
                                                                                  )}
                                                                        </p>
                                                                    );
                                                                },
                                                            )}
                                                        </div>
                                                    ) : product.price ? (
                                                        formatCurrency(
                                                            product.price,
                                                        )
                                                    ) : (
                                                        '—'
                                                    )}
                                                </div>
                                                <div className="text-sm text-muted-foreground">
                                                    <p className="mb-1 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                                        Linked
                                                    </p>
                                                    {isAssemblyProduct(product)
                                                        ? `${product.part_count ?? 0} parts`
                                                        : `${product.door_count ?? 0} doors`}
                                                </div>
                                                </div>
                                            )}
                                            <div className="flex min-w-0 flex-col gap-1 md:items-end">
                                                <DirectoryFieldLabel hideFrom="xl">
                                                    Actions
                                                </DirectoryFieldLabel>
                                                <div className="flex flex-wrap gap-1.5 md:justify-end">
                                                <ActionHint hint="View product details">
                                                    <Button
                                                        variant="outline"
                                                        size="icon-sm"
                                                        className="border-indigo-200 text-indigo-600 hover:bg-indigo-50 hover:text-indigo-700 dark:border-indigo-800/60 dark:text-indigo-400 dark:hover:bg-indigo-950/40"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={route(
                                                                'admin.products.show',
                                                                product.uuid,
                                                            )}
                                                            aria-label="View product details"
                                                        >
                                                            <EyeIcon className="size-4" />
                                                        </Link>
                                                    </Button>
                                                </ActionHint>
                                                {options.can.update && (
                                                    <ActionHint hint="Edit this product">
                                                        <Button
                                                            variant="outline"
                                                            size="icon-sm"
                                                            className="border-amber-200 text-amber-600 hover:bg-amber-50 hover:text-amber-700 dark:border-amber-800/60 dark:text-amber-400 dark:hover:bg-amber-950/40"
                                                            asChild
                                                        >
                                                            <Link
                                                                href={route(
                                                                    'admin.products.edit',
                                                                    product.uuid,
                                                                )}
                                                                aria-label="Edit this product"
                                                            >
                                                                <EditIcon className="size-4" />
                                                            </Link>
                                                        </Button>
                                                    </ActionHint>
                                                )}
                                                </div>
                                            </div>
                                        </div>
                                    ))
                                ) : (
                                    <div className="px-4 py-10 text-center text-sm text-muted-foreground">
                                        No products found.
                                    </div>
                                )}
                            </div>

                            <PaginationNav
                                paginator={products}
                                itemLabel="products"
                            />
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
