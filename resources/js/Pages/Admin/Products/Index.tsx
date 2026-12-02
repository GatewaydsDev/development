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
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Head, Link, router } from '@inertiajs/react';
import { applyMarkup, formatCurrency } from '@/lib/money';
import { productCatalogImage } from '@/lib/productCatalogImage';
import { isScifConfigurationDoor, stcRatingLabel } from '@/lib/productSpecs';
import { cn } from '@/lib/utils';
import {
    ChevronDownIcon,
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
    type ProductCatalogImageOption,
    type ProductOptions,
    type ProductPayload,
    type ProductsPaginator,
} from './types';

type IndexProps = {
    filters: {
        search?: string;
        type?: number | string;
        category?: number | string;
        subcategory?: number | string;
        specs?: Record<string, number | string>;
        highlight?: string | null;
        per_page?: number;
    };
    options: ProductOptions;
    products: ProductsPaginator;
};

const doorSpecFilters: Array<{
    key: string;
    label: string;
    optionsKey: keyof ProductOptions;
}> = [
    { key: 'configuration', label: 'Configuration', optionsKey: 'configurations' },
    { key: 'handing', label: 'Handing', optionsKey: 'handings' },
    { key: 'frame', label: 'Frame', optionsKey: 'frames' },
    { key: 'panel', label: 'Panel', optionsKey: 'panels' },
    { key: 'finish', label: 'Finish', optionsKey: 'finishes' },
    { key: 'hinge', label: 'Hinge', optionsKey: 'hinges' },
    { key: 'sound_seal', label: 'Sound seal', optionsKey: 'soundSeals' },
    { key: 'vision_light', label: 'Vision light', optionsKey: 'visionLights' },
    { key: 'threshold', label: 'Threshold', optionsKey: 'thresholds' },
];

const specSelectClassName =
    'h-11 w-full min-w-0 rounded-md border border-border bg-background px-3 text-sm text-foreground';

function selectedSpecs(specs: Record<string, string>) {
    return Object.fromEntries(
        Object.entries(specs).filter(([, value]) => value !== ''),
    );
}

const compactBadgeClassName =
    'h-auto max-w-full truncate rounded-full px-2 py-1 text-sm leading-5';

const typeBadgeClassName = (kind?: string | null) =>
    cn(
        'h-auto max-w-full whitespace-normal rounded-md px-2.5 py-1 text-sm font-semibold leading-snug',
        kind === 'window'
            ? 'border-sky-300 bg-sky-100 text-sky-950 dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-100'
            : kind === 'part'
              ? 'border-amber-300 bg-amber-100 text-amber-950 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-100'
              : 'border-emerald-300 bg-emerald-100 text-emerald-950 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-100',
    );

const productRowGridClassName =
    'lg:grid-cols-[minmax(6rem,0.55fr)_minmax(12rem,1.15fr)_minmax(8rem,0.75fr)_minmax(32rem,2.8fr)_16rem_minmax(6.5rem,0.5fr)]';

function directoryProductImage(
    product: ProductPayload,
    images: ProductCatalogImageOption[],
): { src: string; preview: string } | null {
    const uploaded = images.find(
        (image) =>
            image.product_category_id === product.product_category_id &&
            image.product_subcategory_id === product.product_subcategory_id &&
            image.manufacturer_id === product.manufacturer_id,
    );

    if (uploaded) {
        return {
            src: uploaded.url,
            preview: uploaded.preview_url || uploaded.url,
        };
    }

    const drawing = productCatalogImage({
        category: product.category?.name,
        subcategory: product.subcategory?.name,
        manufacturer: product.manufacturer?.name,
    });

    if (!drawing) {
        return null;
    }

    return {
        src: drawing.src,
        preview: drawing.src,
    };
}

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
    const [open, setOpen] = useState(false);
    const scifConfigurationDoor = isScifConfigurationDoor(product.subcategory?.name);
    const scifSpecOrder = [
        'configurations',
        'panels',
        'finishes',
        'frames',
        'thresholds',
        'sound_seals',
    ] as const;
    const visibleSpecGroups = scifConfigurationDoor
        ? scifSpecOrder.flatMap((key) => {
              const group = doorSpecGroups.find((item) => item.key === key);

              return group ? [group] : [];
          })
        : doorSpecGroups;
    const groups = visibleSpecGroups.flatMap((group) => {
        const items = product[group.key];

        if (!Array.isArray(items) || items.length === 0) {
            return [];
        }

        return [{ ...group, items }];
    });
    const ratings = [
        product.sci_standard || null,
        product.cam_lift_hinge ? `Cam lift ${product.cam_lift_hinge}` : null,
        stcRatingLabel(product.stc_rating) || null,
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
                <p className="py-1.5 text-sm font-medium leading-6 wrap-break-word text-emerald-800 dark:text-emerald-200">
                    {ratings.join(' · ')}
                </p>
            ) : null}
            {groups.length > 0 ? (
                <>
                    <button
                        type="button"
                        aria-expanded={open}
                        onClick={() => setOpen((current) => !current)}
                        className="inline-flex items-center gap-1.5 py-1.5 text-left text-sm font-semibold uppercase leading-6 tracking-wide text-muted-foreground hover:text-foreground"
                    >
                        <ChevronDownIcon
                            className={cn(
                                'size-4 shrink-0 transition-transform duration-300 ease-out motion-reduce:transition-none',
                                open && 'rotate-180',
                            )}
                            aria-hidden
                        />
                        Catalog / Selected
                    </button>
                    <div
                        inert={!open}
                        aria-hidden={!open}
                        className={cn(
                            'grid motion-safe:transition-[grid-template-rows,opacity] motion-safe:duration-300 motion-safe:ease-out',
                            open ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0',
                        )}
                    >
                        <div className="overflow-hidden">
                            <table
                                className={cn(
                                    'w-full border-collapse bg-transparent text-sm motion-safe:transition-transform motion-safe:duration-300 motion-safe:ease-out',
                                    open ? 'translate-y-0' : '-translate-y-1',
                                )}
                            >
                                <thead className="hidden sm:table-header-group">
                                    <tr className="text-left text-sm font-semibold uppercase leading-6 tracking-wide text-muted-foreground">
                                        <th className="whitespace-nowrap py-2 pr-4">Catalog</th>
                                        <th className="py-2">Selected</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {groups.map((group) => (
                                        <tr key={group.label} className="block border-b border-border/70 py-1 last:border-b-0 sm:table-row sm:border-0 sm:py-0">
                                            <th
                                                scope="row"
                                                className="block whitespace-nowrap py-1 pr-4 text-left text-sm font-semibold text-foreground sm:table-cell sm:py-2"
                                            >
                                                {group.label}
                                            </th>
                                            <td className="block pb-2 sm:table-cell sm:py-2 sm:pb-0">
                                                <div className="flex flex-nowrap gap-1.5">
                                                    {group.items.map((item) => (
                                                        <Badge
                                                            key={item.id}
                                                            variant="outline"
                                                            className={cn(
                                                                'h-auto whitespace-nowrap rounded-full px-2.5 py-1 text-sm leading-5',
                                                                group.className,
                                                            )}
                                                        >
                                                            {item.name}
                                                        </Badge>
                                                    ))}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </>
            ) : ratings.length === 0 ? (
                <p className="py-1.5 text-sm text-muted-foreground">
                    No specifications yet.
                </p>
            ) : null}
        </div>
    );
}

function listSubcategoryName(name: string) {
    const withoutType = name.replace(/\s+doors?$/i, '').trim();

    return withoutType === '' ? name : withoutType;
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
    const [previewImage, setPreviewImage] = useState<{
        src: string;
        name: string;
    } | null>(null);
    const [search, setSearch] = useState(filters.search ?? '');
    const [searchOpen, setSearchOpen] = useState(false);
    const type = filters.type ? String(filters.type) : '';
    const [category, setCategory] = useState(
        filters.category ? String(filters.category) : '',
    );
    const [subcategory, setSubcategory] = useState(
        filters.subcategory ? String(filters.subcategory) : '',
    );
    const [specs, setSpecs] = useState<Record<string, string>>(() =>
        Object.fromEntries(
            doorSpecFilters.map((filter) => [
                filter.key,
                filters.specs?.[filter.key]
                    ? String(filters.specs[filter.key])
                    : '',
            ]),
        ),
    );
    const pageSize = [5, 10, 25, 50].includes(Number(filters.per_page))
        ? Number(filters.per_page)
        : 5;
    const pageSizeQuery = pageSize === 5 ? {} : { per_page: pageSize };
    const listQuery = {
        search,
        type,
        category,
        subcategory,
        ...pageSizeQuery,
        ...selectedSpecs(specs),
    };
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

        router.get(route('admin.products.index'), listQuery, {
            preserveState: true,
            replace: true,
        });
    };

    const clearSearch = () => {
        setSearch('');
        setCategory('');
        setSubcategory('');
        setSpecs(
            Object.fromEntries(
                doorSpecFilters.map((filter) => [filter.key, '']),
            ),
        );
        router.get(route('admin.products.index'), {}, {
            preserveState: true,
            replace: true,
        });
    };

    const exportQuery = {
        search: search || undefined,
        type: type || undefined,
        category: category || undefined,
        subcategory: subcategory || undefined,
        ...selectedSpecs(specs),
    };

    const addProductButton = options.can.create ? (
        <Button asChild variant="create">
            <Link href={route('admin.products.create')}>
                <PlusIcon className="size-4" />
                Add product
            </Link>
        </Button>
    ) : null;

    return (
        <AuthenticatedLayout
            stickyTitle="Products"
            stickyActions={addProductButton}
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <nav aria-label="Breadcrumb" className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <span>Administration</span>
                            <span>/</span>
                            <span className="text-foreground">Products</span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Products
                        </h2>
                    </div>

                    {addProductButton}
                </div>
            }
        >
            <Head title="Products" />

            <div className="flex flex-col gap-4 px-4 py-4 sm:gap-6 sm:px-6 sm:py-6 lg:px-8 lg:py-8">
                <div className="flex justify-end">
                    <Card
                        size="sm"
                        className="w-fit border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30"
                    >
                        <CardContent className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                            <PackageIcon className="row-span-3 size-4 text-emerald-600 dark:text-emerald-300" />
                            <p className="text-right text-sm font-medium">
                                Total products
                            </p>
                            <p className="text-right text-xl font-semibold tabular-nums leading-none">
                                {products.total}
                            </p>
                            <p className="text-right text-xs text-muted-foreground">
                                Reusable doors, windows, parts, and services.
                            </p>
                        </CardContent>
                    </Card>
                </div>
                <div
                    className={cn(
                        'flex w-full min-w-0 flex-col gap-4 sm:gap-6',
                        searchOpen && 'xl:flex-row xl:items-start',
                    )}
                >
                    <aside
                        className={cn(
                            'flex w-full min-w-0 shrink-0 flex-col gap-4',
                            searchOpen &&
                                'xl:sticky xl:top-4 xl:max-h-[calc(100dvh-2rem)] xl:w-72 xl:overflow-y-auto',
                        )}
                    >
                        <Card className="border-sky-200 shadow-sm dark:border-sky-900">
                            <CardHeader>
                                <button
                                    type="button"
                                    aria-expanded={searchOpen}
                                    aria-controls="product-search-panel"
                                    onClick={() => setSearchOpen((open) => !open)}
                                    className="flex w-full items-center justify-between gap-3 rounded-md text-left transition-colors duration-300 hover:text-sky-700 motion-safe:active:scale-[0.99] dark:hover:text-sky-200"
                                >
                                    <span className="min-w-0">
                                        <CardTitle className="flex items-center gap-2">
                                            <SearchIcon className="size-4 text-sky-600 dark:text-sky-300" />
                                            Search
                                        </CardTitle>
                                        <CardDescription
                                            className="transition-opacity duration-300 motion-reduce:transition-none"
                                        >
                                            {searchOpen
                                                ? 'Search by name, or choose door specifications for an exact match.'
                                                : 'Search is here. Open it to find a product by name or door specifications.'}
                                        </CardDescription>
                                    </span>
                                    <ChevronDownIcon
                                        className={cn(
                                            'size-4 shrink-0 text-muted-foreground transition-transform duration-300 ease-out motion-reduce:transition-none',
                                            searchOpen && 'rotate-180',
                                        )}
                                    />
                                </button>
                            </CardHeader>
                            <div
                                id="product-search-panel"
                                inert={!searchOpen}
                                aria-hidden={!searchOpen}
                                className={cn(
                                    'grid motion-safe:transition-[grid-template-rows,opacity,margin] motion-safe:duration-300 motion-safe:ease-out',
                                    searchOpen
                                        ? 'mt-0 grid-rows-[1fr] opacity-100'
                                        : '-mt-4 grid-rows-[0fr] opacity-0',
                                )}
                            >
                                <div className="overflow-hidden">
                            <CardContent
                                className={cn(
                                    'motion-safe:transition-transform motion-safe:duration-300 motion-safe:ease-out',
                                    searchOpen
                                        ? 'translate-y-0'
                                        : '-translate-y-2',
                                )}
                            >
                                <form
                                    onSubmit={submit}
                                    className="flex flex-col gap-3"
                                >
                                    <ListSearchInput
                                        value={search}
                                        onChange={setSearch}
                                        onClear={() =>
                                            router.get(
                                                route('admin.products.index'),
                                                {
                                                    type,
                                                    category,
                                                    subcategory,
                                                    ...pageSizeQuery,
                                                    ...selectedSpecs(specs),
                                                },
                                                { preserveState: true, replace: true },
                                            )
                                        }
                                        placeholder="Search products"
                                        className="sm:!w-full"
                                    />
                                    <select
                                        value={category}
                                        onChange={(event) => {
                                            setCategory(event.target.value);
                                            setSubcategory('');
                                        }}
                                        aria-label="Category"
                                        className="h-11 w-full rounded-md border border-border bg-background px-4 text-sm text-foreground"
                                    >
                                        <option value="">All categories</option>
                                        {(options.categories ?? []).map((item) => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                    <select
                                        value={subcategory}
                                        onChange={(event) =>
                                            setSubcategory(event.target.value)
                                        }
                                        aria-label="Subcategory"
                                        className="h-11 w-full rounded-md border border-border bg-background px-4 text-sm text-foreground"
                                    >
                                        <option value="">All subcategories</option>
                                        {(options.subcategories ?? [])
                                            .filter(
                                                (item) =>
                                                    category === '' ||
                                                    String(
                                                        item.product_category_id,
                                                    ) === category,
                                            )
                                            .map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.name}
                                                </option>
                                            ))}
                                    </select>
                                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-1">
                                        {doorSpecFilters.map((filter) => {
                                            const choices =
                                                (options[filter.optionsKey] as
                                                    | Array<{
                                                          id: number;
                                                          name: string;
                                                      }>
                                                    | undefined) ?? [];

                                            return (
                                                <select
                                                    key={filter.key}
                                                    value={specs[filter.key] ?? ''}
                                                    aria-label={filter.label}
                                                    className={specSelectClassName}
                                                    onChange={(event) => {
                                                        const next = {
                                                            ...specs,
                                                            [filter.key]:
                                                                event.target.value,
                                                        };
                                                        setSpecs(next);
                                                        router.get(
                                                            route(
                                                                'admin.products.index',
                                                            ),
                                                            {
                                                                search,
                                                                type,
                                                                category,
                                                                ...pageSizeQuery,
                                                                ...selectedSpecs(
                                                                    next,
                                                                ),
                                                            },
                                                            {
                                                                preserveState: true,
                                                                replace: true,
                                                            },
                                                        );
                                                    }}
                                                >
                                                    <option value="">
                                                        Any {filter.label.toLowerCase()}
                                                    </option>
                                                    {choices.map((item) => (
                                                        <option
                                                            key={item.id}
                                                            value={item.id}
                                                        >
                                                            {filter.label}: {item.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            );
                                        })}
                                    </div>
                                    <div className="flex flex-col gap-2 sm:flex-row">
                                        <Button type="submit" className={`${listSearchButtonClassName} bg-emerald-600 text-white hover:bg-emerald-700`}>
                                            <SearchIcon data-icon="inline-start" />
                                            Search
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className={listSearchButtonClassName}
                                            onClick={clearSearch}
                                        >
                                            Clear
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                                </div>
                            </div>
                        </Card>
                    </aside>

                    <div className="min-w-0 flex-1">
                    <Card className="border-sky-200 shadow-sm dark:border-sky-900">
                        <CardHeader className="gap-4">
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <CardTitle className="flex items-center gap-2"><PackageIcon className="size-4 text-sky-600 dark:text-sky-300" />Product directory</CardTitle>
                                <CardDescription>
                                    Doors, windows, parts, and services.
                                </CardDescription>
                            </div>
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
                            <div className="min-w-0 overflow-x-auto rounded-lg border border-border p-3 sm:p-4">
                                <div className={cn('hidden items-center gap-3 border-b border-emerald-200 bg-emerald-50 px-3 py-4 text-sm font-semibold uppercase leading-6 tracking-wide text-emerald-800 sm:px-4 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200 lg:grid', productRowGridClassName)}>
                                    <div>Type</div>
                                    <div>Category / Sub-category</div>
                                    <div>Manufacturer</div>
                                    <div>Specifications</div>
                                    <div>Image</div>
                                    <div className="text-right">Actions</div>
                                </div>

                                {products.data.length > 0 ? (
                                    products.data.map((product) => {
                                        const imageSrc = directoryProductImage(
                                            product,
                                            options.catalogImages ?? [],
                                        );

                                        return (
                                        <div
                                            id={`product-row-${product.uuid}`}
                                            key={product.id}
                                            className={cn(
                                                'grid gap-3 border-b border-border px-3 py-4 last:border-b-0 sm:px-4 lg:min-h-20 lg:items-start lg:gap-3',
                                                productRowGridClassName,
                                                highlightedProductUuid ===
                                                    product.uuid &&
                                                    'bg-emerald-50 dark:bg-emerald-950/30',
                                            )}
                                        >
                                            <div>
                                                <DirectoryFieldLabel hideFrom="lg">
                                                    Type
                                                </DirectoryFieldLabel>
                                                <Badge
                                                    variant="outline"
                                                    className={typeBadgeClassName(
                                                        product.type?.kind ||
                                                            product.kind,
                                                    )}
                                                >
                                                    {product.type?.name ||
                                                        kindLabel(product.kind)}
                                                </Badge>
                                            </div>
                                            <div className="min-w-0">
                                                <DirectoryFieldLabel hideFrom="lg">
                                                    Category / Sub-category
                                                </DirectoryFieldLabel>
                                                <div className="overflow-x-auto">
                                                    <p className="whitespace-nowrap text-sm font-semibold text-emerald-800 dark:text-emerald-200">
                                                        {product.category
                                                            ?.name ||
                                                            'No category'}
                                                    </p>
                                                    {product.subcategory
                                                        ?.name ? (
                                                        <p className="whitespace-nowrap text-sm font-medium text-foreground">
                                                            {listSubcategoryName(
                                                                product
                                                                    .subcategory
                                                                    .name,
                                                            )}
                                                        </p>
                                                    ) : null}
                                                </div>
                                                <p
                                                    className="line-clamp-3 font-medium leading-snug wrap-break-word text-foreground"
                                                    title={product.name}
                                                >
                                                    {product.name}
                                                </p>
                                                {product.abbreviation ? (
                                                    <p className="text-sm font-semibold wrap-break-word text-emerald-800 dark:text-emerald-200">
                                                        {product.abbreviation}
                                                    </p>
                                                ) : null}
                                                {product.created_by_name ||
                                                product.created_on ? (
                                                    <p className="text-xs wrap-break-word text-muted-foreground">
                                                        Created by{' '}
                                                        {product.created_by_name ||
                                                            '—'}
                                                        {product.created_on
                                                            ? ` · ${product.created_on}`
                                                            : ''}
                                                    </p>
                                                ) : null}
                                                {product.updated_by_name ||
                                                product.updated_on ? (
                                                    <p className="text-xs wrap-break-word text-muted-foreground">
                                                        Updated by{' '}
                                                        {product.updated_by_name ||
                                                            '—'}
                                                        {product.updated_on
                                                            ? ` · ${product.updated_on}`
                                                            : ''}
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
                                                <DirectoryFieldLabel hideFrom="lg">
                                                    Manufacturer
                                                </DirectoryFieldLabel>
                                                {product.manufacturer?.name ||
                                                    'Not added yet'}
                                            </div>
                                            {isDoorProduct(product) ? (
                                                <div className="min-w-[32rem]">
                                                    <DoorCatalogTable
                                                        product={product}
                                                    />
                                                </div>
                                            ) : isWindowProduct(product) ? (
                                                <div className="grid min-w-0 gap-2 text-sm text-muted-foreground">
                                                    <p>
                                                        <span className="font-semibold text-foreground">
                                                            STC{' '}
                                                        </span>
                                                        {(
                                                            product.window_stc_ratings ??
                                                            []
                                                        )
                                                            .map(
                                                                (item) =>
                                                                    item.name,
                                                            )
                                                            .join(', ') || '—'}
                                                    </p>
                                                    <p>
                                                        <span className="font-semibold text-foreground">
                                                            Thickness{' '}
                                                        </span>
                                                        {(
                                                            product.window_thicknesses ??
                                                            []
                                                        )
                                                            .map(
                                                                (item) =>
                                                                    item.name,
                                                            )
                                                            .join(', ') || '—'}
                                                    </p>
                                                    <p>
                                                        <span className="font-semibold text-foreground">
                                                            Weight{' '}
                                                        </span>
                                                        {(
                                                            product.window_weights ??
                                                            []
                                                        )
                                                            .map(
                                                                (item) =>
                                                                    item.name,
                                                            )
                                                            .join(', ') || '—'}
                                                    </p>
                                                    <p>
                                                        <span className="font-semibold text-foreground">
                                                            Area tested{' '}
                                                        </span>
                                                        {product.area_tested ||
                                                            '—'}
                                                    </p>
                                                    <p>
                                                        <span className="font-semibold text-foreground">
                                                            Class type{' '}
                                                        </span>
                                                        {(
                                                            product.window_class_types ??
                                                            []
                                                        )
                                                            .map(
                                                                (item) =>
                                                                    item.name,
                                                            )
                                                            .join(', ') || '—'}
                                                    </p>
                                                </div>
                                            ) : (
                                                <div className="grid min-w-0 gap-3 sm:grid-cols-2 lg:grid-cols-1 2xl:grid-cols-2">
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
                                            <div>
                                                <DirectoryFieldLabel hideFrom="lg">
                                                    Image
                                                </DirectoryFieldLabel>
                                                {imageSrc ? (
                                                    <button
                                                        type="button"
                                                        className="block w-full cursor-pointer rounded-md"
                                                        aria-label={`View a larger image of ${product.name}`}
                                                        onClick={() =>
                                                            setPreviewImage({
                                                                src: imageSrc.preview,
                                                                name: product.name,
                                                            })
                                                        }
                                                    >
                                                        <img
                                                            src={imageSrc.src}
                                                            alt={product.name}
                                                            className="h-40 w-full rounded-md border border-border bg-white object-contain"
                                                        />
                                                    </button>
                                                ) : (
                                                    <span className="text-sm text-muted-foreground">
                                                        —
                                                    </span>
                                                )}
                                            </div>
                                            <div className="flex min-w-0 flex-col gap-1 lg:items-end">
                                                <DirectoryFieldLabel hideFrom="lg">
                                                    Actions
                                                </DirectoryFieldLabel>
                                                <div className="flex flex-wrap gap-1.5 lg:justify-end">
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
                                        );
                                    })
                                ) : (
                                    <div className="px-4 py-10 text-center text-sm text-muted-foreground">
                                        No products found.
                                    </div>
                                )}
                            </div>

                            <PaginationNav
                                paginator={products}
                                itemLabel="products"
                                prominent
                                pageSize={{
                                    value: products.per_page ?? pageSize,
                                    options: [5, 10, 25, 50],
                                    onChange: (value) => {
                                        router.get(
                                            route('admin.products.index'),
                                            {
                                                ...listQuery,
                                                per_page:
                                                    value === 5
                                                        ? undefined
                                                        : value,
                                            },
                                            {
                                                preserveState: true,
                                                preserveScroll: true,
                                                replace: true,
                                            },
                                        );
                                    },
                                }}
                            />
                        </CardContent>
                    </Card>
                    </div>
                </div>
            </div>
            <Dialog
                open={previewImage !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPreviewImage(null);
                    }
                }}
            >
                <DialogContent className="max-w-5xl">
                    <DialogHeader>
                        <DialogTitle>{previewImage?.name}</DialogTitle>
                    </DialogHeader>
                    {previewImage ? (
                        <img
                            src={previewImage.src}
                            alt={previewImage.name}
                            className="max-h-[75vh] w-full object-contain"
                        />
                    ) : null}
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
