import { productCatalogImage } from '@/lib/productCatalogImage';
import { isScifConfigurationDoor } from '@/lib/productSpecs';
import DoorProductSections from '@/Pages/Admin/Products/Partials/DoorProductSections';
import WindowProductSections from '@/Pages/Admin/Products/Partials/WindowProductSections';
import ProductCatalogImage from '@/Pages/Admin/Products/Partials/ProductCatalogImage';
import CreatableSelect from '@/Components/CreatableSelect';
import FormActionFab from '@/Components/FormActionFab';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { cn } from '@/lib/utils';
import { zodResolver } from '@hookform/resolvers/zod';
import { router } from '@inertiajs/react';
import { CheckIcon } from 'lucide-react';
import { FormEventHandler, useEffect, useMemo, useRef, useState } from 'react';
import {
    FieldErrors,
    FieldPath,
    PathValue,
    useForm,
    useWatch,
} from 'react-hook-form';
import { toast } from 'sonner';
import { z } from 'zod';
import {
    productToFormData,
    type ProductFormData,
    type ProductOptions,
    type ProductPayload,
    type ProductTypeOption,
} from '../types';

type ProductFormProps = {
    action: string;
    method?: 'post' | 'patch';
    title: string;
    description: string;
    options: ProductOptions;
    product?: ProductPayload;
};

const schema = z.object({
    product_type_id: z.string().trim().min(1, 'Select Door, Window, or Parts.'),
    product_category_id: z.string().trim().min(1, 'Select a category.'),
    product_subcategory_id: z.string().trim().min(1, 'Select a subcategory.'),
    manufacturer_id: z.string(),
    name: z.string().trim().min(1, 'Enter a name.').max(255),
    abbreviation: z.string().trim().max(255),
    sku: z.string().trim().max(100),
    description: z.string().max(65000),
    description_title: z.string().trim().max(255),
    spec_sections: z.array(
        z.object({
            key: z.string(),
            title: z.string().max(255),
            body: z.string().max(65000),
        }),
    ),
    notes: z.string().max(65000),
    rf_shielding: z.string().max(255),
    sci_standard: z.string().max(255),
    cam_lift_hinge: z.string().max(255),
    stc_rating: z.string().max(255),
    ada: z.string(),
    fire_label: z.string().max(255),
    thickness: z.string().max(255),
    area_tested: z.string().max(255),
    weight: z.string().max(255),
    window_glass_type_id: z.string(),
    window_glazing_type_id: z.string(),
    window_seal_id: z.string(),
    window_stc_ratings: z.array(
        z.object({
            stc_rating_id: z.string(),
        }),
    ),
    window_thicknesses: z.array(
        z.object({
            thickness_id: z.string(),
        }),
    ),
    window_weights: z.array(
        z.object({
            weight_id: z.string(),
        }),
    ),
    window_class_types: z.array(
        z.object({
            class_type_id: z.string(),
        }),
    ),
    window_glasses: z.array(
        z.object({
            glass_type_id: z.string(),
        }),
    ),
    spec_pdf: z.union([z.instanceof(File), z.null()]),
    remove_spec_pdf: z.boolean(),
    state_prices: z.array(
        z.object({
            tax_state_id: z.string(),
            tax_rate: z.string(),
            price: z.string(),
            markup_percent: z.string(),
            min_markup_percent: z.string(),
        }),
    ),
    configurations: z.array(
        z.object({
            configuration_id: z.string(),
        }),
    ),
    frames: z.array(
        z.object({
            frame_id: z.string(),
        }),
    ),
    panels: z.array(
        z.object({
            panel_id: z.string(),
        }),
    ),
    finishes: z.array(
        z.object({
            finish_id: z.string(),
        }),
    ),
    hinges: z.array(
        z.object({
            hinge_id: z.string(),
        }),
    ),
    sound_seals: z.array(
        z.object({
            sound_seal_id: z.string(),
        }),
    ),
    vision_lights: z.array(
        z.object({
            vision_light_id: z.string(),
        }),
    ),
    thresholds: z.array(
        z.object({
            threshold_id: z.string(),
        }),
    ),
    handings: z.array(
        z.object({
            handing_id: z.string(),
        }),
    ),
    constructions: z.array(
        z.object({
            construction_id: z.string(),
        }),
    ),
    parts: z.array(
        z.object({
            part_id: z.string(),
        }),
    ),
});

function errorMessage(
    errors: FieldErrors<ProductFormData>,
    path: string,
): string | undefined {
    const parts = path.split('.');
    let current: unknown = errors;

    for (const part of parts) {
        if (!current || typeof current !== 'object') {
            return undefined;
        }

        current = (current as Record<string, unknown>)[part];
    }

    return typeof current === 'object' && current && 'message' in current
        ? String((current as { message?: string }).message)
        : undefined;
}

export default function ProductForm({
    action,
    method = 'post',
    description,
    options,
    product,
}: ProductFormProps) {
    const defaultValues = useMemo(
        () => productToFormData(product),
        [product],
    );
    const {
        control,
        handleSubmit,
        setValue,
        setError,
        clearErrors,
        formState: { errors: validationErrors, isSubmitting },
    } = useForm<ProductFormData>({
        resolver: zodResolver(schema),
        defaultValues,
    });

    const data = useWatch({
        control,
        defaultValue: defaultValues,
    }) as ProductFormData;
    const selectedType = (options.types ?? []).find(
        (type) => String(type.id) === String(data.product_type_id),
    );
    const selectedKind =
        selectedType?.kind ??
        (selectedType?.allows_parts ? 'door' : 'part');
    const isWindow = selectedKind === 'window';
    const isDoor = selectedKind === 'door';
    const isAssembly = isDoor || isWindow;
    const previousTypeNameRef = useRef(selectedType?.name ?? '');

    const setData = <Field extends FieldPath<ProductFormData>>(
        field: Field,
        value: PathValue<ProductFormData, Field>,
    ) => {
        setValue(field, value, {
            shouldDirty: true,
            shouldValidate: true,
        });
    };

    const applyTypeDefaults = (nextType?: {
        name?: string | null;
        kind?: string | null;
        allows_parts?: boolean | null;
    }) => {
        const nextTypeName = nextType?.name ?? '';

        if (
            !nextTypeName ||
            nextType?.allows_parts
        ) {
            previousTypeNameRef.current = nextTypeName;
            return;
        }

        const previousName = previousTypeNameRef.current;
        const currentName = (data.name ?? '').trim();
        const currentDescription = (data.description ?? '').trim();

        if (currentName === '' || currentName === previousName) {
            setData('name', nextTypeName);
        }

        if (currentDescription === '' || currentDescription === previousName) {
            setData('description', nextTypeName);
        }

        previousTypeNameRef.current = nextTypeName;
    };

    const selectType = (type: ProductTypeOption) => {
        setData('product_type_id', String(type.id));
        applyTypeDefaults(type);
    };

    const selectCategory = (categoryId: string) => {
        setData('product_category_id', categoryId);
        setData('product_subcategory_id', '');
        setData('product_type_id', '');
    };

    const selectSubcategory = (
        subcategoryId: string,
        option?: { product_category_id?: number | string; kind?: string | null },
    ) => {
        const saved = (options.subcategories ?? []).find(
            (item) => String(item.id) === String(subcategoryId),
        );
        const subcategory =
            saved ??
            (option?.kind
                ? {
                      id: Number(subcategoryId),
                      product_category_id: Number(option.product_category_id),
                      kind:
                          option.kind === 'window'
                              ? ('window' as const)
                              : ('door' as const),
                  }
                : undefined);

        setData('product_subcategory_id', subcategoryId);

        if (!subcategory) {
            return;
        }

        setData('product_category_id', String(subcategory.product_category_id));
    };

    const selectScreen = (kind: 'door' | 'window' | 'part') => {
        const type = (options.types ?? []).find((item) => item.kind === kind);

        if (type) {
            selectType(type);

            if (kind === 'door' && (data.ada ?? '') === '') {
                setData('ada', '1');
            }

            if (kind === 'part') {
                setData('configurations', []);
                setData('frames', []);
                setData('panels', []);
                setData('finishes', []);
                setData('hinges', []);
                setData('sound_seals', []);
                setData('vision_lights', []);
                setData('thresholds', []);
                setData('handings', []);
                setData('constructions', []);
                setData('window_stc_ratings', []);
                setData('window_thicknesses', []);
                setData('window_weights', []);
                setData('window_class_types', []);
                setData('window_glasses', []);
                setData('stc_rating', '');
                setData('fire_label', '');
                setData('thickness', '');
                setData('sci_standard', '');
                setData('cam_lift_hinge', '');
                setData('rf_shielding', '');
                setData('area_tested', '');
                setData('weight', '');
                setData('ada', '');
                setData('window_glass_type_id', '');
                setData('window_glazing_type_id', '');
                setData('window_seal_id', '');
            }
        }
    };

    const subcategoryOptions = (options.subcategories ?? []).filter(
        (item) =>
            String(item.product_category_id) ===
            String(data.product_category_id ?? ''),
    );
    const selectedCategoryName = (options.categories ?? []).find(
        (item) => String(item.id) === String(data.product_category_id ?? ''),
    )?.name;
    const selectedSubcategoryName = (options.subcategories ?? []).find(
        (item) =>
            String(item.id) === String(data.product_subcategory_id ?? ''),
    )?.name;
    const selectedManufacturerName = (options.manufacturers ?? []).find(
        (item) => String(item.id) === String(data.manufacturer_id ?? ''),
    )?.name;
    const catalogIdentityReady = Boolean(
        data.product_category_id &&
            data.product_subcategory_id &&
            data.manufacturer_id,
    );
    const catalogLabel = [
        selectedManufacturerName,
        selectedSubcategoryName,
        selectedCategoryName,
    ]
        .map((value) => (value ?? '').trim())
        .filter((value) => value !== '')
        .join(' · ');
    const uploadedCatalogImage = (options.catalogImages ?? []).find(
        (item) =>
            String(item.product_category_id) ===
                String(data.product_category_id ?? '') &&
            String(item.product_subcategory_id) ===
                String(data.product_subcategory_id ?? '') &&
            String(item.manufacturer_id) === String(data.manufacturer_id ?? ''),
    );
    const drawing = productCatalogImage({
        category: selectedCategoryName,
        subcategory: selectedSubcategoryName,
        manufacturer: selectedManufacturerName,
    });
    const [catalogPreview, setCatalogPreview] = useState<string | null>(null);
    const [uploadingCatalogImage, setUploadingCatalogImage] = useState(false);

    useEffect(() => {
        setCatalogPreview((current) => {
            if (current) {
                URL.revokeObjectURL(current);
            }

            return null;
        });
    }, [
        data.product_category_id,
        data.product_subcategory_id,
        data.manufacturer_id,
    ]);
    const shownCatalogImage = catalogPreview
        ? { src: catalogPreview, alt: catalogLabel }
        : uploadedCatalogImage
          ? { src: uploadedCatalogImage.url, alt: catalogLabel }
          : drawing;

    const uploadCatalogImage = (file: File) => {
        if (!catalogIdentityReady) {
            return;
        }

        const nextPreview = URL.createObjectURL(file);
        setCatalogPreview((current) => {
            if (current) {
                URL.revokeObjectURL(current);
            }

            return nextPreview;
        });
        setUploadingCatalogImage(true);
        router.post(
            route('admin.products.catalog-image.store'),
            {
                product_category_id: data.product_category_id,
                product_subcategory_id: data.product_subcategory_id,
                manufacturer_id: data.manufacturer_id,
                image: file,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    router.reload({
                        only: ['options'],
                        preserveScroll: true,
                        preserveState: true,
                        onFinish: () => {
                            setCatalogPreview((current) => {
                                if (current) {
                                    URL.revokeObjectURL(current);
                                }

                                return null;
                            });
                        },
                    });
                    toast.success('Image added.');
                },
                onError: (serverErrors) => {
                    setCatalogPreview((current) => {
                        if (current) {
                            URL.revokeObjectURL(current);
                        }

                        return null;
                    });
                    toast.error(
                        Object.values(serverErrors)[0] ||
                            'The image could not be added. Use a JPG, PNG, WEBP, or GIF under 5 MB.',
                    );
                },
                onFinish: () => setUploadingCatalogImage(false),
            },
        );
    };

    const modelCheckRequest = useRef(0);

    const checkModelName = async (
        typed: string,
        manufacturerId = data.manufacturer_id ?? '',
        categoryId = data.product_category_id ?? '',
        subcategoryId = data.product_subcategory_id ?? '',
    ) => {
        const trimmed = typed.trim();
        const requestId = ++modelCheckRequest.current;

        if (
            trimmed === '' ||
            manufacturerId.trim() === '' ||
            categoryId.trim() === '' ||
            subcategoryId.trim() === ''
        ) {
            clearErrors('name');

            return true;
        }

        const params = new URLSearchParams({
            name: trimmed,
            manufacturer_id: manufacturerId,
            product_category_id: categoryId,
            product_subcategory_id: subcategoryId,
        });

        if (product?.id) {
            params.set('product_id', String(product.id));
        }

        try {
            const response = await fetch(
                `${route('admin.products.model-availability')}?${params.toString()}`,
                {
                    headers: {
                        Accept: 'application/json',
                    },
                },
            );

            if (requestId !== modelCheckRequest.current) {
                return true;
            }

            if (!response.ok) {
                return true;
            }

            const result = (await response.json()) as { available: boolean };

            if (!result.available) {
                setError('name', {
                    type: 'server',
                    message:
                        'This category, subcategory, and manufacturer already have this model.',
                });

                return false;
            }

            clearErrors('name');

            return true;
        } catch {
            if (requestId !== modelCheckRequest.current) {
                return true;
            }

            return true;
        }
    };

    useEffect(() => {
        const timer = window.setTimeout(() => {
            void checkModelName(
                data.name ?? '',
                data.manufacturer_id ?? '',
                data.product_category_id ?? '',
                data.product_subcategory_id ?? '',
            );
        }, 350);

        return () => window.clearTimeout(timer);
    }, [
        data.name,
        data.manufacturer_id,
        data.product_category_id,
        data.product_subcategory_id,
    ]);

    const submit = handleSubmit(
        async (values) => {
            if (!values.manufacturer_id.trim()) {
                setError('manufacturer_id', {
                    type: 'manual',
                    message: 'Select a manufacturer.',
                });

                return;
            }

            if (
                !(await checkModelName(
                    values.name,
                    values.manufacturer_id,
                    values.product_category_id,
                    values.product_subcategory_id,
                ))
            ) {
                return;
            }

            const subcategoryName =
                (options.subcategories ?? []).find(
                    (item) =>
                        String(item.id) ===
                        String(values.product_subcategory_id ?? ''),
                )?.name ?? '';
            const isPart = !isDoor && !isWindow;
            const scifConfigurationDoor =
                isDoor && isScifConfigurationDoor(subcategoryName);
            const payload = {
                product_type_id: values.product_type_id,
                product_category_id: values.product_category_id.trim() || null,
                product_subcategory_id:
                    values.product_subcategory_id.trim() || null,
                manufacturer_id: values.manufacturer_id,
                name: values.name.trim(),
                abbreviation: values.abbreviation.trim() || null,
                sku: values.sku.trim() || null,
                description: values.description,
                description_title: values.description_title,
                spec_sections: isDoor ? values.spec_sections : [],
                notes: values.notes,
                parts: isWindow
                    ? undefined
                    : isDoor
                      ? undefined
                      : values.parts.filter((part) => part.part_id.trim() !== ''),
                window_stc_ratings: isPart
                    ? []
                    : isWindow
                      ? values.window_stc_ratings.filter(
                            (item) => item.stc_rating_id.trim() !== '',
                        )
                      : undefined,
                window_thicknesses: isPart
                    ? []
                    : isWindow
                      ? values.window_thicknesses.filter(
                            (item) => item.thickness_id.trim() !== '',
                        )
                      : undefined,
                window_weights: isPart
                    ? []
                    : isWindow
                      ? values.window_weights.filter(
                            (item) => item.weight_id.trim() !== '',
                        )
                      : undefined,
                window_class_types: isPart
                    ? []
                    : isWindow
                      ? values.window_class_types.filter(
                            (item) => item.class_type_id.trim() !== '',
                        )
                      : undefined,
                window_glasses: isPart
                    ? []
                    : isWindow
                      ? values.window_glasses.filter(
                            (item) => item.glass_type_id.trim() !== '',
                        )
                      : undefined,
                constructions: isPart
                    ? []
                    : isDoor
                      ? undefined
                      : values.constructions.filter(
                            (item) => item.construction_id.trim() !== '',
                      ),
                configurations: isPart || isWindow
                    ? []
                    : values.configurations.filter(
                          (item) => item.configuration_id.trim() !== '',
                      ),
                frames: isPart
                    ? []
                    : isDoor
                      ? values.frames.filter((item) => item.frame_id.trim() !== '')
                      : undefined,
                panels: isPart
                    ? []
                    : isDoor
                      ? values.panels.filter((item) => item.panel_id.trim() !== '')
                      : undefined,
                finishes: isPart
                    ? []
                    : isDoor || isWindow
                      ? values.finishes.filter((item) => item.finish_id.trim() !== '')
                      : undefined,
                hinges: isPart
                    ? []
                    : isDoor
                      ? scifConfigurationDoor
                          ? []
                          : values.hinges.filter((item) => item.hinge_id.trim() !== '')
                      : undefined,
                sound_seals: isPart
                    ? []
                    : isDoor
                      ? values.sound_seals.filter(
                            (item) => item.sound_seal_id.trim() !== '',
                        )
                      : undefined,
                vision_lights: isPart
                    ? []
                    : isDoor
                      ? scifConfigurationDoor
                          ? []
                          : values.vision_lights.filter(
                                (item) => item.vision_light_id.trim() !== '',
                            )
                      : undefined,
                thresholds: isPart
                    ? []
                    : isDoor
                      ? values.thresholds.filter(
                            (item) => item.threshold_id.trim() !== '',
                        )
                      : undefined,
                handings: isPart || scifConfigurationDoor
                    ? []
                    : values.handings.filter(
                          (item) => item.handing_id.trim() !== '',
                      ),
                rf_shielding: isDoor ? values.rf_shielding : null,
                sci_standard: isDoor ? values.sci_standard.trim() || null : null,
                cam_lift_hinge: scifConfigurationDoor
                    ? values.cam_lift_hinge.trim() || null
                    : null,
                stc_rating: isAssembly
                    ? values.stc_rating.trim().toUpperCase() || null
                    : null,
                ada: isDoor && values.ada !== '' ? values.ada === '1' : null,
                fire_label: isDoor ? values.fire_label : null,
                thickness: isAssembly ? values.thickness : null,
                area_tested: isWindow ? values.area_tested : null,
                weight: isWindow ? values.weight.trim() || null : null,
                window_glass_type_id: null,
                window_glazing_type_id: isWindow
                    ? values.window_glazing_type_id.trim() || null
                    : null,
                window_seal_id: isWindow
                    ? values.window_seal_id.trim() || null
                    : null,
                spec_pdf:
                    isAssembly && values.spec_pdf instanceof File
                        ? values.spec_pdf
                        : undefined,
                remove_spec_pdf: isAssembly ? values.remove_spec_pdf : false,
                ...(method === 'patch' ? { _method: 'patch' } : {}),
            };

            Object.keys(payload).forEach((key) => {
                if (payload[key as keyof typeof payload] === undefined) {
                    delete payload[key as keyof typeof payload];
                }
            });

            router.post(action, payload, {
                forceFormData: true,
                onError: (serverErrors: Record<string, string>) => {
                    Object.entries(serverErrors).forEach(([field, message]) => {
                        setError(field as FieldPath<ProductFormData>, {
                            type: 'server',
                            message: String(message),
                        });
                    });
                    toast.error(
                        Object.values(serverErrors)[0] ||
                            'The product could not be saved. Check the form and try again.',
                    );
                },
            });
        },
        () => {
            toast.error(
                'The product could not be saved. Check the highlighted fields and try again.',
            );
        },
    ) as FormEventHandler;

    const inputClassName =
        'h-11 w-full border-border bg-background text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring';

    return (
        <form onSubmit={submit} className="flex w-full min-w-0 max-w-full flex-col gap-6 pr-4 pb-28 sm:pr-20 lg:pb-6">
            <Card className="overflow-visible shadow-sm border-sky-200 bg-sky-50/70 dark:border-sky-900 dark:bg-sky-950/30">
                <CardHeader>
                    <CardTitle>Category</CardTitle>
                    <CardDescription>
                        {description} Choose the category and subcategory,
                        then click Door, Window, or Parts to open that form.
                    </CardDescription>
                </CardHeader>
                <CardContent className="flex flex-col items-stretch gap-4 lg:flex-row lg:items-start">
                    <div className="grid min-w-0 flex-1 items-start gap-4 sm:grid-cols-2">
                    <CreatableSelect
                        id="product-category"
                        label="Category"
                        value={data.product_category_id ?? ''}
                        options={options.categories ?? []}
                        popup
                        allowCreate
                        showCreateFooter
                        createRoute={route('admin.product-categories.store')}
                        catalogKey="categories"
                        entityLabel="category"
                        placeholder="Select or add a category"
                        hint="Select an existing category, or add a new one."
                        error={errorMessage(
                            validationErrors,
                            'product_category_id',
                        )}
                        onChange={(categoryId) => selectCategory(categoryId)}
                    />
                    <CreatableSelect
                        id="product-subcategory"
                        label="Subcategory"
                        value={data.product_subcategory_id ?? ''}
                        options={subcategoryOptions}
                        popup
                        allowCreate={Boolean(data.product_category_id)}
                        disabled={!data.product_category_id}
                        createRoute={route('admin.product-subcategories.store')}
                        createExtras={{
                            product_category_id: String(
                                data.product_category_id ?? '',
                            ),
                        }}
                        catalogKey="subcategories"
                        entityLabel="subcategory"
                        confirmOnLeave
                        savedUnder={selectedCategoryName}
                        placeholder={
                            data.product_category_id
                                ? 'Select or add a subcategory'
                                : 'Select a category first'
                        }
                        hint={
                            selectedCategoryName
                                ? `Type a new subcategory, then leave this field. It will be saved under ${selectedCategoryName}.`
                                : undefined
                        }
                        error={errorMessage(
                            validationErrors,
                            'product_subcategory_id',
                        )}
                        onChange={(subcategoryId, option) =>
                            selectSubcategory(subcategoryId, option)
                        }
                    />
                    <div className="sm:col-span-2">
                        <CreatableSelect
                            id="product-manufacturer"
                            label="Manufacturer"
                            value={data.manufacturer_id ?? ''}
                            options={options.manufacturers ?? []}
                            popup
                            createRoute={route('admin.manufacturers.store')}
                            catalogKey="manufacturers"
                            entityLabel="manufacturer"
                            placeholder="Select or add a manufacturer"
                            hint="Who makes this product, for example Krieger or LockMasters."
                            error={errorMessage(
                                validationErrors,
                                'manufacturer_id',
                            )}
                            onChange={(manufacturerId) =>
                                setData('manufacturer_id', manufacturerId)
                            }
                        />
                    </div>
                    {data.product_subcategory_id ? (
                        <div className="flex flex-col gap-2 sm:col-span-2">
                            <p className="text-sm font-medium text-sky-800 dark:text-sky-200">
                                Open a form
                            </p>
                            <div className="flex flex-wrap gap-5">
                                {(
                                    [
                                        {
                                            kind: 'door',
                                            label: 'Door',
                                            image: '/images/products/hollow-metal.svg',
                                            position: 'center',
                                        },
                                        {
                                            kind: 'window',
                                            label: 'Window',
                                            image: '/images/products/acoustic.svg',
                                            position: 'right',
                                        },
                                        {
                                            kind: 'part',
                                            label: 'Parts',
                                            image: '/images/products/lkm10k.svg',
                                            position: 'center',
                                        },
                                    ] as const
                                ).map((choice) => {
                                    const selected =
                                        selectedKind === choice.kind &&
                                        Boolean(selectedType);

                                    return (
                                        <button
                                            key={choice.kind}
                                            type="button"
                                            aria-pressed={selected}
                                            onClick={() =>
                                                selectScreen(choice.kind)
                                            }
                                            className={cn(
                                                'relative flex w-48 flex-col gap-2 rounded-xl border bg-white p-2.5 text-left shadow-sm transition dark:bg-slate-950',
                                                selected
                                                    ? 'border-emerald-500 ring-2 ring-emerald-500/25'
                                                    : 'border-sky-200 hover:border-emerald-300 hover:shadow dark:border-sky-800',
                                            )}
                                        >
                                            {selected ? (
                                                <span className="absolute top-2 right-2 flex size-5 items-center justify-center rounded-full bg-emerald-600 text-white">
                                                    <CheckIcon className="size-3" />
                                                </span>
                                            ) : null}
                                            <img
                                                src={choice.image}
                                                alt=""
                                                className={cn(
                                                    'h-24 w-full rounded-lg bg-slate-100 object-cover',
                                                    choice.position === 'right'
                                                        ? 'object-right'
                                                        : 'object-center',
                                                )}
                                            />
                                            <span className="px-1 pb-1 text-sm font-semibold text-foreground">
                                                {choice.label}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                            <InputError
                                message={errorMessage(
                                    validationErrors,
                                    'product_type_id',
                                )}
                            />
                        </div>
                    ) : null}
                    </div>
                    {catalogIdentityReady ? (
                        <ProductCatalogImage
                            image={shownCatalogImage}
                            label={catalogLabel}
                            hasPhoto={Boolean(uploadedCatalogImage || catalogPreview)}
                            uploading={uploadingCatalogImage}
                            onFile={uploadCatalogImage}
                        />
                    ) : null}
                </CardContent>
            </Card>

            {selectedType && isDoor ? (
                <DoorProductSections
                    data={data}
                    categories={options.categories ?? []}
                    subcategories={options.subcategories ?? []}
                    manufacturers={options.manufacturers ?? []}
                    configurations={options.configurations ?? []}
                    handings={options.handings ?? []}
                    frames={options.frames ?? []}
                    panels={options.panels ?? []}
                    finishes={options.finishes ?? []}
                    hinges={options.hinges ?? []}
                    soundSeals={options.soundSeals ?? []}
                    visionLights={options.visionLights ?? []}
                    thresholds={options.thresholds ?? []}
                    thicknesses={options.thicknesses ?? []}
                    sciStandards={options.sciStandards ?? []}
                    camLiftHinges={options.camLiftHinges ?? []}
                    stcRatings={options.stcRatings ?? []}
                    fireLabels={options.fireLabels ?? []}
                    inputClassName={inputClassName}
                    errors={validationErrors}
                    setData={setData}
                    clearNameError={() => clearErrors('name')}
                    onModelBlur={(value) => {
                        checkModelName(value);
                    }}
                />
            ) : null}

            {selectedType && isWindow ? (
                <WindowProductSections
                    data={data}
                    options={options}
                    inputClassName={inputClassName}
                    errors={validationErrors}
                    setData={setData}
                    clearNameError={() => clearErrors('name')}
                    onModelBlur={(value) => {
                        checkModelName(value);
                    }}
                />
            ) : null}


            <FormActionFab
                cancelHref={route('admin.products.index')}
                saveLabel="Save product"
                disabled={isSubmitting}
            />
        </form>
    );
}
