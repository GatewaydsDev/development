import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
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
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import FormSection from '@/Components/ContactDirectory/FormSection';
import { notesToHtml } from '@/lib/notesHtml';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    AppWindowIcon,
    ArrowLeftRightIcon,
    AudioLinesIcon,
    Columns3Icon,
    EditIcon,
    FrameIcon,
    PackageIcon,
    PaintbrushIcon,
    PanelTopIcon,
    RectangleHorizontalIcon,
    TrashIcon,
    UnfoldHorizontalIcon,
} from 'lucide-react';
import {
    applyMarkup,
    applyTax,
    applyTaxTotal,
    formatCurrency,
} from '@/lib/money';
import {
    isAssemblyProduct,
    isWindowProduct,
    kindLabel,
    operationLabel,
    type ProductOptions,
    type ProductPayload,
} from './types';

type ShowProps = {
    product: ProductPayload;
    options: ProductOptions;
};

function DetailItem({
    label,
    value,
}: {
    label: string;
    value?: string | number | null;
}) {
    return (
        <div className="rounded-lg border border-border bg-background p-4">
            <dt className="text-sm font-medium text-muted-foreground">
                {label}
            </dt>
            <dd className="mt-1 text-base font-medium text-foreground">
                {value || 'Not added yet'}
            </dd>
        </div>
    );
}

export default function Show({ product, options }: ShowProps) {
    const isDoor = product.kind === 'door' || product.type?.kind === 'door';
    const sellPrice = applyMarkup(product.price, product.markup_percent);
    const minSellPrice = applyMarkup(
        product.price,
        product.min_markup_percent,
    );
    const taxRate = product.tax_rate ?? null;
    const sellTax = applyTax(sellPrice, taxRate);
    const sellTotal = applyTaxTotal(sellPrice, taxRate);
    const minSellTax = applyTax(minSellPrice, taxRate);
    const minSellTotal = applyTaxTotal(minSellPrice, taxRate);
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const removeProduct = () => {
        router.delete(route('admin.products.destroy', product.uuid));
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <nav
                            aria-label="Breadcrumb"
                            className="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                        >
                            <span>Administration</span>
                            <span>/</span>
                            <Link
                                href={route('admin.products.index')}
                                className="transition hover:text-foreground"
                            >
                                Products
                            </Link>
                            <span>/</span>
                            <span className="text-foreground">
                                {product.name}
                            </span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Product details
                        </h2>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {options.can.update && (
                            <Button asChild>
                                <Link
                                    href={route(
                                        'admin.products.edit',
                                        product.uuid,
                                    )}
                                >
                                    <EditIcon className="size-4" />
                                    Edit
                                </Link>
                            </Button>
                        )}
                        {options.can.delete && (
                            <Button
                                variant="outline"
                                onClick={() => setIsDeleteOpen(true)}
                            >
                                <TrashIcon className="size-4" />
                                Remove
                            </Button>
                        )}
                    </div>
                </div>
            }
        >
            <Head title={product.name} />

            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <Card className="border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <PackageIcon className="size-4 text-emerald-600 dark:text-emerald-300" />
                                {product.name}
                            </CardTitle>
                            <CardDescription>
                                {product.abbreviation
                                    ? `${product.abbreviation} · `
                                    : ''}
                                Reusable{' '}
                                {(
                                    product.type?.name ||
                                    kindLabel(product.kind)
                                ).toLowerCase()}{' '}
                                record.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-4 md:grid-cols-2">
                                <DetailItem
                                    label="Model"
                                    value={product.name}
                                />
                                <DetailItem
                                    label="Abbreviation"
                                    value={product.abbreviation}
                                />
                                <DetailItem
                                    label="Manufacturer"
                                    value={product.manufacturer?.name}
                                />
                                <DetailItem
                                    label="Category"
                                    value={product.category?.name}
                                />
                                <DetailItem
                                    label="Subcategory"
                                    value={product.subcategory?.name}
                                />
                                <DetailItem
                                    label="Type"
                                    value={
                                        product.type?.name ||
                                        kindLabel(product.kind)
                                    }
                                />
                                <DetailItem
                                    label="Created"
                                    value={
                                        product.created_on
                                            ? `${product.created_on}${product.created_by_name ? ` by ${product.created_by_name}` : ''}`
                                            : product.created_by_name
                                    }
                                />
                                <DetailItem
                                    label="Updated"
                                    value={
                                        product.updated_on
                                            ? `${product.updated_on}${product.updated_by_name ? ` by ${product.updated_by_name}` : ''}`
                                            : product.updated_by_name
                                    }
                                />
                                {(product.operations ?? []).length > 0 ? (
                                    <div className="rounded-lg border border-border bg-background p-4 md:col-span-2">
                                        <p className="text-sm font-medium text-muted-foreground">
                                            History
                                        </p>
                                        <ul className="mt-2 flex flex-col gap-1 text-sm text-foreground">
                                            {product.operations?.map((entry) => (
                                                <li key={entry.id}>
                                                    {operationLabel(entry.operation)}
                                                    {entry.happened_on
                                                        ? ` ${entry.happened_on}`
                                                        : ''}
                                                    {entry.user_name
                                                        ? ` by ${entry.user_name}`
                                                        : ''}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                ) : null}
                                {isDoor ? (
                                    <>
                                        <DetailItem label="SKU" value={product.sku} />
                                        <DetailItem
                                            label={
                                                product.subcategory?.name?.toLowerCase() ===
                                                'scif compliant hollow metal doors'
                                                    ? 'STC Ratings'
                                                    : 'STC Rating'
                                            }
                                            value={product.stc_rating}
                                        />
                                        <DetailItem
                                            label="ADA Compliant"
                                            value={
                                                product.ada === true
                                                    ? 'Yes'
                                                    : product.ada === false
                                                      ? 'No'
                                                      : null
                                            }
                                        />
                                        <DetailItem label="Fire Label" value={product.fire_label} />
                                        <DetailItem label="Thickness" value={product.thickness} />
                                    </>
                                ) : (product.state_prices ?? []).length > 0 ? (
                                    <div className="md:col-span-2 flex flex-col gap-3">
                                        <p className="text-sm font-medium text-muted-foreground">
                                            State prices
                                        </p>
                                        <div className="flex flex-col gap-3">
                                            {product.state_prices?.map(
                                                (statePrice) => {
                                                    const sell = applyMarkup(
                                                        statePrice.price,
                                                        statePrice.markup_percent,
                                                    );
                                                    const minSell =
                                                        applyMarkup(
                                                            statePrice.price,
                                                            statePrice.min_markup_percent,
                                                        );
                                                    const rate =
                                                        statePrice.tax_rate ??
                                                        statePrice.tax_state
                                                            ?.rate ??
                                                        null;
                                                    const sellTaxAmount =
                                                        applyTax(sell, rate);
                                                    const sellTotalAmount =
                                                        applyTaxTotal(
                                                            sell,
                                                            rate,
                                                        );
                                                    const minSellTaxAmount =
                                                        applyTax(minSell, rate);
                                                    const minSellTotalAmount =
                                                        applyTaxTotal(
                                                            minSell,
                                                            rate,
                                                        );

                                                    return (
                                                        <div
                                                            key={
                                                                statePrice.id ??
                                                                statePrice.tax_state_id
                                                            }
                                                            className="rounded-lg border border-border bg-background p-4"
                                                        >
                                                            <p className="text-sm font-medium text-foreground">
                                                                {statePrice
                                                                    .tax_state
                                                                    ?.name ||
                                                                    'State'}
                                                                {rate !== null
                                                                    ? ` (${rate}%)`
                                                                    : ''}
                                                            </p>
                                                            <dl className="mt-3 grid gap-3 sm:grid-cols-2">
                                                                <DetailItem
                                                                    label="Price"
                                                                    value={
                                                                        statePrice.price
                                                                            ? formatCurrency(
                                                                                  statePrice.price,
                                                                              )
                                                                            : null
                                                                    }
                                                                />
                                                                <DetailItem
                                                                    label="Sell markup"
                                                                    value={
                                                                        statePrice.markup_percent
                                                                            ? `${statePrice.markup_percent}%`
                                                                            : null
                                                                    }
                                                                />
                                                                <DetailItem
                                                                    label="Minimum markup"
                                                                    value={
                                                                        statePrice.min_markup_percent
                                                                            ? `${statePrice.min_markup_percent}%`
                                                                            : null
                                                                    }
                                                                />
                                                                <DetailItem
                                                                    label="Sell price"
                                                                    value={
                                                                        sell ===
                                                                        null
                                                                            ? null
                                                                            : formatCurrency(
                                                                                  sell,
                                                                              )
                                                                    }
                                                                />
                                                                <DetailItem
                                                                    label="Minimum sell price"
                                                                    value={
                                                                        minSell ===
                                                                        null
                                                                            ? null
                                                                            : formatCurrency(
                                                                                  minSell,
                                                                              )
                                                                    }
                                                                />
                                                                <DetailItem
                                                                    label="Sell price with tax"
                                                                    value={
                                                                        sellTotalAmount ===
                                                                        null
                                                                            ? null
                                                                            : formatCurrency(
                                                                                  sellTotalAmount,
                                                                              )
                                                                    }
                                                                />
                                                                <DetailItem
                                                                    label="Minimum sell price with tax"
                                                                    value={
                                                                        minSellTotalAmount ===
                                                                        null
                                                                            ? null
                                                                            : formatCurrency(
                                                                                  minSellTotalAmount,
                                                                              )
                                                                    }
                                                                />
                                                            </dl>
                                                        </div>
                                                    );
                                                },
                                            )}
                                        </div>
                                    </div>
                                ) : (
                                    <>
                                <DetailItem
                                    label="Price"
                                    value={
                                        product.price
                                            ? formatCurrency(product.price)
                                            : null
                                    }
                                />
                                <DetailItem
                                    label="Sell markup"
                                    value={
                                        product.markup_percent
                                            ? `${product.markup_percent}%`
                                            : null
                                    }
                                />
                                <DetailItem
                                    label="Minimum markup"
                                    value={
                                        product.min_markup_percent
                                            ? `${product.min_markup_percent}%`
                                            : null
                                    }
                                />
                                <DetailItem
                                    label="Sell price"
                                    value={
                                        sellPrice === null
                                            ? null
                                            : formatCurrency(sellPrice)
                                    }
                                />
                                <DetailItem
                                    label="Minimum sell price"
                                    value={
                                        minSellPrice === null
                                            ? null
                                            : formatCurrency(minSellPrice)
                                    }
                                />
                                <DetailItem
                                    label="State tax"
                                    value={
                                        product.tax_state
                                            ? `${product.tax_state.name}${
                                                  product.tax_rate != null ||
                                                  product.tax_state.rate !=
                                                      null
                                                      ? ` (${product.tax_rate ?? product.tax_state.rate}%)`
                                                      : ''
                                              }`
                                            : null
                                    }
                                />
                                <DetailItem
                                    label="Sell tax"
                                    value={
                                        sellTax === null
                                            ? null
                                            : formatCurrency(sellTax)
                                    }
                                />
                                <DetailItem
                                    label="Sell price with tax"
                                    value={
                                        sellTotal === null
                                            ? null
                                            : formatCurrency(sellTotal)
                                    }
                                />
                                <DetailItem
                                    label="Minimum sell tax"
                                    value={
                                        minSellTax === null
                                            ? null
                                            : formatCurrency(minSellTax)
                                    }
                                />
                                <DetailItem
                                    label="Minimum sell price with tax"
                                    value={
                                        minSellTotal === null
                                            ? null
                                            : formatCurrency(minSellTotal)
                                    }
                                />
                                    </>
                                )}
                            </dl>
                        </CardContent>
                    </Card>

                    {isWindowProduct(product) ? null : isAssemblyProduct(product) && !isDoor ? (
                        <Card className="border-amber-200 bg-amber-50/70 dark:border-amber-900 dark:bg-amber-950/30">
                            <CardHeader>
                                <CardTitle>
                                    {product.type?.name ||
                                        kindLabel(product.kind)}{' '}
                                    information
                                </CardTitle>
                                <CardDescription>
                                    Configuration, handing, construction,
                                    ratings, and specification file for this{' '}
                                    {(
                                        product.type?.name ||
                                        kindLabel(product.kind)
                                    ).toLowerCase()}
                                    .
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-4">
                                <div className="flex flex-col gap-2">
                                    <p className="text-sm font-medium text-muted-foreground">
                                        Configuration
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        {(product.configurations ?? []).length >
                                        0 ? (
                                            product.configurations?.map(
                                                (item) => (
                                                    <Badge
                                                        key={item.id}
                                                        variant="outline"
                                                    >
                                                        {item.name}
                                                    </Badge>
                                                ),
                                            )
                                        ) : (
                                            <p className="text-sm text-muted-foreground">
                                                No configuration added yet.
                                            </p>
                                        )}
                                    </div>
                                </div>
                                <div className="flex flex-col gap-2">
                                    <p className="text-sm font-medium text-muted-foreground">
                                        Door handing
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        {(product.handings ?? []).length >
                                        0 ? (
                                            product.handings?.map((item) => (
                                                <Badge
                                                    key={item.id}
                                                    variant="outline"
                                                >
                                                    {item.name}
                                                </Badge>
                                            ))
                                        ) : (
                                            <p className="text-sm text-muted-foreground">
                                                No handing added yet.
                                            </p>
                                        )}
                                    </div>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {(product.constructions ?? []).length >
                                    0 ? (
                                        product.constructions?.map((item) => (
                                            <Badge
                                                key={item.id}
                                                variant="outline"
                                            >
                                                {item.name}
                                            </Badge>
                                        ))
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            No construction added yet.
                                        </p>
                                    )}
                                </div>
                                <dl className="grid gap-4 md:grid-cols-2">
                                    <DetailItem
                                        label="RF shielding"
                                        value={product.rf_shielding}
                                    />
                                    <DetailItem
                                        label="STC rating"
                                        value={product.stc_rating}
                                    />
                                    <DetailItem
                                        label="ADA"
                                        value={
                                            product.ada === true
                                                ? 'Yes'
                                                : product.ada === false
                                                  ? 'No'
                                                  : null
                                        }
                                    />
                                    <DetailItem
                                        label="Fire label"
                                        value={product.fire_label}
                                    />
                                    <DetailItem
                                        label="Thickness"
                                        value={product.thickness}
                                    />
                                </dl>
                            </CardContent>
                        </Card>
                    ) : null}

                    {isDoor ? (
                        <>
                            <FormSection
                                icon={Columns3Icon}
                                title="Configurations"
                                description="Available in single, uneven paired, and double door assemblies. Two-panel options come with an astragal or removable mullion."
                                tone="sky"
                            >
                                {(product.configurations ?? []).length > 0 ? (
                                    <ul className="flex flex-col gap-2">
                                        {product.configurations?.map((item) => (
                                            <li
                                                key={item.id}
                                                className="rounded-lg border border-border bg-background px-4 py-3 text-sm font-medium text-foreground"
                                            >
                                                {item.name}
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        No configurations added yet.
                                    </p>
                                )}
                            </FormSection>
                            <FormSection
                                icon={ArrowLeftRightIcon}
                                title="Handing"
                                description="Left hand, right hand, and reverse swings. A door can be offered in more than one handing."
                                tone="amber"
                            >
                                {(product.handings ?? []).length > 0 ? (
                                    <ul className="flex flex-col gap-2">
                                        {product.handings?.map((item) => (
                                            <li
                                                key={item.id}
                                                className="rounded-lg border border-border bg-background px-4 py-3 text-sm font-medium text-foreground"
                                            >
                                                {item.name}
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        No handings added yet.
                                    </p>
                                )}
                            </FormSection>
                            <FormSection
                                icon={FrameIcon}
                                title="Frame"
                                description="Innovative frame design includes slip-in with trim, Z anchor, nailing straps, T anchor, and punch & dimple."
                                tone="amber"
                            >
                                {(product.frames ?? []).length > 0 ? (
                                    <ul className="flex flex-col gap-2">
                                        {product.frames?.map((item) => (
                                            <li
                                                key={item.id}
                                                className="rounded-lg border border-border bg-background px-4 py-3 text-sm font-medium text-foreground"
                                            >
                                                {item.name}
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        No frames added yet.
                                    </p>
                                )}
                            </FormSection>
                            <FormSection
                                icon={PanelTopIcon}
                                title="Door panel"
                                description="Typical 1¾″ thick panel with seamless edge on top and sides, and adjustable door bottom. ADA-compliant for push/pull maximum force."
                                tone="violet"
                            >
                                {(product.panels ?? []).length > 0 ? (
                                    <ul className="flex flex-col gap-2">
                                        {product.panels?.map((item) => (
                                            <li
                                                key={item.id}
                                                className="rounded-lg border border-border bg-background px-4 py-3 text-sm font-medium text-foreground"
                                            >
                                                {item.name}
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        No door panels added yet.
                                    </p>
                                )}
                            </FormSection>
                            <FormSection
                                icon={PaintbrushIcon}
                                title="Custom finishes"
                                description="Wood veneer available. See separate cut sheet for details."
                                tone="emerald"
                            >
                                {(product.finishes ?? []).length > 0 ? (
                                    <ul className="flex flex-col gap-2">
                                        {product.finishes?.map((item) => (
                                            <li
                                                key={item.id}
                                                className="rounded-lg border border-border bg-background px-4 py-3 text-sm font-medium text-foreground"
                                            >
                                                {item.name}
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        No finishes added yet.
                                    </p>
                                )}
                            </FormSection>
                            <FormSection
                                icon={UnfoldHorizontalIcon}
                                title="Standard hinge"
                                description="Krieger’s standard hinge comes with doors rated up to STC 45; option to add an electrified hinge."
                                tone="sky"
                            >
                                {(product.hinges ?? []).length > 0 ? (
                                    <ul className="flex flex-col gap-2">
                                        {product.hinges?.map((item) => (
                                            <li
                                                key={item.id}
                                                className="rounded-lg border border-border bg-background px-4 py-3 text-sm font-medium text-foreground"
                                            >
                                                {item.name}
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        No hinges added yet.
                                    </p>
                                )}
                            </FormSection>
                            <FormSection
                                icon={AudioLinesIcon}
                                title="Sound seal"
                                description="Unique seal system includes NC3 perimeter seal and NC2 door bottom seal for optimal sound control, even on uneven floors."
                                tone="amber"
                            >
                                {(product.sound_seals ?? []).length > 0 ? (
                                    <ul className="flex flex-col gap-2">
                                        {product.sound_seals?.map((item) => (
                                            <li
                                                key={item.id}
                                                className="rounded-lg border border-border bg-background px-4 py-3 text-sm font-medium text-foreground"
                                            >
                                                {item.name}
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        No sound seals added yet.
                                    </p>
                                )}
                            </FormSection>
                            <FormSection
                                icon={AppWindowIcon}
                                title="Vision lights"
                                description="Available with fully customizable vision lights, side lights, and transoms."
                                tone="violet"
                            >
                                {(product.vision_lights ?? []).length > 0 ? (
                                    <ul className="flex flex-col gap-2">
                                        {product.vision_lights?.map((item) => (
                                            <li
                                                key={item.id}
                                                className="rounded-lg border border-border bg-background px-4 py-3 text-sm font-medium text-foreground"
                                            >
                                                {item.name}
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        No vision lights added yet.
                                    </p>
                                )}
                            </FormSection>
                            <FormSection
                                icon={RectangleHorizontalIcon}
                                title="Threshold"
                                description="Krieger’s ¼″ aluminum threshold meets ADA requirements and guarantees the acoustical rating."
                                tone="emerald"
                            >
                                {(product.thresholds ?? []).length > 0 ? (
                                    <ul className="flex flex-col gap-2">
                                        {product.thresholds?.map((item) => (
                                            <li
                                                key={item.id}
                                                className="rounded-lg border border-border bg-background px-4 py-3 text-sm font-medium text-foreground"
                                            >
                                                {item.name}
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        No thresholds added yet.
                                    </p>
                                )}
                            </FormSection>
                        </>
                    ) : !isAssemblyProduct(product) ? (
                        <Card className="border-sky-200 bg-sky-50/70 dark:border-sky-900 dark:bg-sky-950/30">
                            <CardHeader>
                                <CardTitle>
                                    {(product.type?.name ||
                                        kindLabel(product.kind))}{' '}
                                    details
                                </CardTitle>
                                <CardDescription>
                                    Default text for this{' '}
                                    {(
                                        product.type?.name ||
                                        kindLabel(product.kind)
                                    ).toLowerCase()}
                                    .
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <p className="text-base font-medium text-foreground">
                                    {product.description ||
                                        product.type?.name ||
                                        kindLabel(product.kind)}
                                </p>
                                {product.doors.length > 0 ? (
                                    <div className="mt-4 flex flex-wrap gap-2">
                                        {product.doors.map((door) => (
                                            <Badge
                                                key={door.id}
                                                variant="outline"
                                            >
                                                {door.name}
                                            </Badge>
                                        ))}
                                    </div>
                                ) : null}
                            </CardContent>
                        </Card>
                    ) : null}

                    <Card className="border-violet-200 bg-violet-50/70 dark:border-violet-900 dark:bg-violet-950/30">
                        <CardHeader>
                            <CardTitle>Additional description/notes</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {product.description ? (
                                <div
                                    className="prose prose-sm max-w-none text-foreground dark:prose-invert"
                                    dangerouslySetInnerHTML={{
                                        __html: notesToHtml(product.description),
                                    }}
                                />
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No additional description or notes yet.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>

            <AlertDialog open={isDeleteOpen} onOpenChange={setIsDeleteOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove product?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to remove product “{product.name}”? This action cannot be undone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            type="button"
                            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                            onClick={removeProduct}
                        >
                            Remove product
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
