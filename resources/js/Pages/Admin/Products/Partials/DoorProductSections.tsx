import FormSection from '@/Components/ContactDirectory/FormSection';
import OneToOneSelect, {
    fireLabelChoices,
    stcRatingChoices,
    thicknessChoices,
} from '@/Pages/Admin/Products/Partials/OneToOneSelect';
import CreatableSelect from '@/Components/CreatableSelect';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import RichTextEditor from '@/Components/RichTextEditor';
import TextInput from '@/Components/TextInput';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogMedia,
    AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Switch } from '@/Components/ui/switch';
import {
    Trace,
    TraceCollapsible,
    TraceCollapsibleContent,
    TraceCollapsibleTrigger,
    TraceDescription,
    TraceIcon,
    TraceLine,
    TraceTitle,
} from '@/Components/ui/trace';
import { isScifConfigurationDoor, isScifHollowMetalDoor } from '@/lib/productSpecs';
import { notesToHtml } from '@/lib/notesHtml';
import { cn } from '@/lib/utils';
import {
    AppWindowIcon,
    ArrowLeftRightIcon,
    AudioLinesIcon,
    CheckCheckIcon,
    Columns3Icon,
    ChevronDownIcon,
    DoorOpenIcon,
    FileTextIcon,
    FlameIcon,
    FrameIcon,
    ListChecksIcon,
    PaintbrushIcon,
    RulerIcon,
    ShieldCheckIcon,
    ShieldIcon,
    TagIcon,
    PanelTopIcon,
    RectangleHorizontalIcon,
    UnfoldHorizontalIcon,
    XIcon,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { FieldErrors, FieldPath, PathValue } from 'react-hook-form';
import type {
    DoorConfigurationOption,
    ManufacturerOption,
    ProductCategoryOption,
    ProductFormData,
    ProductSubcategoryOption,
} from '../types';

type DoorProductSectionsProps = {
    data: ProductFormData;
    categories: ProductCategoryOption[];
    subcategories: ProductSubcategoryOption[];
    manufacturers: ManufacturerOption[];
    configurations: DoorConfigurationOption[];
    handings: DoorConfigurationOption[];
    frames: DoorConfigurationOption[];
    panels: DoorConfigurationOption[];
    finishes: DoorConfigurationOption[];
    hinges: DoorConfigurationOption[];
    soundSeals: DoorConfigurationOption[];
    visionLights: DoorConfigurationOption[];
    thresholds: DoorConfigurationOption[];
    thicknesses: string[];
    sciStandards: string[];
    camLiftHinges: string[];
    stcRatings: string[];
    fireLabels: string[];
    inputClassName: string;
    errors: FieldErrors<ProductFormData>;
    setData: <Field extends FieldPath<ProductFormData>>(
        field: Field,
        value: PathValue<ProductFormData, Field>,
    ) => void;
    clearNameError: () => void;
    onModelBlur: (value: string) => void;
};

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

export default function DoorProductSections({
    data,
    categories,
    subcategories,
    manufacturers,
    configurations,
    handings,
    frames,
    panels,
    finishes,
    hinges,
    soundSeals,
    visionLights,
    thresholds,
    thicknesses,
    sciStandards,
    camLiftHinges,
    stcRatings,
    fireLabels,
    inputClassName,
    errors,
    setData,
    clearNameError,
    onModelBlur,
}: DoorProductSectionsProps) {
    const configurationRows = data.configurations ?? [];
    const handingRows = data.handings ?? [];
    const frameRows = data.frames ?? [];
    const panelRows = data.panels ?? [];
    const finishRows = data.finishes ?? [];
    const hingeRows = data.hinges ?? [];
    const soundSealRows = data.sound_seals ?? [];
    const visionLightRows = data.vision_lights ?? [];
    const thresholdRows = data.thresholds ?? [];
    const formAnchorRef = useRef<HTMLDivElement>(null);
    const [pendingRemove, setPendingRemove] = useState<{
        label: string;
        name: string;
        remove: () => void;
    } | null>(null);
    const markUnsaved = () => {
        formAnchorRef.current?.closest('form')?.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const catalogs: Array<
        Omit<CatalogCardProps, 'error' | 'onAdd' | 'onAskRemove'>
    > = [
        {
            id: 'product-configuration',
            icon: Columns3Icon,
            title: 'Configurations',
            description:
                'Available in single, uneven paired, and double door assemblies. Two-panel options come with an astragal or removable mullion.',
            tone: 'sky',
            field: 'configurations',
            idKey: 'configuration_id',
            rows: configurationRows,
            options: configurations,
            createRoute: route('admin.door-configurations.store'),
            catalogKey: 'configurations',
            entityLabel: 'configuration',
            placeholder: 'Select or add a configuration',
        },
        {
            id: 'product-handing',
            icon: ArrowLeftRightIcon,
            title: 'Handing',
            description:
                'Left hand, right hand, and reverse swings. A door can be offered in more than one handing.',
            tone: 'amber',
            field: 'handings',
            idKey: 'handing_id',
            rows: handingRows,
            options: handings,
            createRoute: route('admin.door-handings.store'),
            catalogKey: 'handings',
            entityLabel: 'handing',
            placeholder: 'Left Hand, Right Hand...',
        },
        {
            id: 'product-frame',
            icon: FrameIcon,
            title: 'Frame',
            description:
                'Innovative frame design includes slip-in with trim, Z anchor, nailing straps, T anchor, and punch & dimple.',
            tone: 'amber',
            field: 'frames',
            idKey: 'frame_id',
            rows: frameRows,
            options: frames,
            createRoute: route('admin.door-frames.store'),
            catalogKey: 'frames',
            entityLabel: 'frame',
            placeholder: 'Select or add a frame',
        },
        {
            id: 'product-panel',
            icon: PanelTopIcon,
            title: 'Door panel',
            description:
                'Typical 1¾″ thick panel with seamless edge on top and sides, and adjustable door bottom. ADA-compliant for push/pull maximum force.',
            tone: 'violet',
            field: 'panels',
            idKey: 'panel_id',
            rows: panelRows,
            options: panels,
            createRoute: route('admin.door-panels.store'),
            catalogKey: 'panels',
            entityLabel: 'door panel',
            placeholder: 'Select or add a door panel',
        },
        {
            id: 'product-finish',
            icon: PaintbrushIcon,
            title: 'Custom finishes',
            description:
                'Wood veneer available. See separate cut sheet for details.',
            tone: 'emerald',
            field: 'finishes',
            idKey: 'finish_id',
            rows: finishRows,
            options: finishes,
            createRoute: route('admin.door-finishes.store'),
            catalogKey: 'finishes',
            entityLabel: 'finish',
            placeholder: 'Select or add a finish',
        },
        {
            id: 'product-hinge',
            icon: UnfoldHorizontalIcon,
            title: 'Standard hinge',
            description:
                'Krieger’s standard hinge comes with doors rated up to STC 45; option to add an electrified hinge.',
            tone: 'sky',
            field: 'hinges',
            idKey: 'hinge_id',
            rows: hingeRows,
            options: hinges,
            createRoute: route('admin.door-hinges.store'),
            catalogKey: 'hinges',
            entityLabel: 'hinge',
            placeholder: 'Select or add a hinge',
        },
        {
            id: 'product-sound-seal',
            icon: AudioLinesIcon,
            title: 'Sound seal',
            description:
                'Unique seal system includes NC3 perimeter seal and NC2 door bottom seal for optimal sound control, even on uneven floors.',
            tone: 'amber',
            field: 'sound_seals',
            idKey: 'sound_seal_id',
            rows: soundSealRows,
            options: soundSeals,
            createRoute: route('admin.door-sound-seals.store'),
            catalogKey: 'soundSeals',
            entityLabel: 'sound seal',
            placeholder: 'Select or add a sound seal',
        },
        {
            id: 'product-vision-light',
            icon: AppWindowIcon,
            title: 'Vision lights',
            description:
                'Available with fully customizable vision lights, side lights, and transoms.',
            tone: 'violet',
            field: 'vision_lights',
            idKey: 'vision_light_id',
            rows: visionLightRows,
            options: visionLights,
            createRoute: route('admin.door-vision-lights.store'),
            catalogKey: 'visionLights',
            entityLabel: 'vision light',
            placeholder: 'Select or add a vision light',
        },
        {
            id: 'product-threshold',
            icon: RectangleHorizontalIcon,
            title: 'Threshold',
            description:
                'Krieger’s ¼″ aluminum threshold meets ADA requirements and guarantees the acoustical rating.',
            tone: 'emerald',
            field: 'thresholds',
            idKey: 'threshold_id',
            rows: thresholdRows,
            options: thresholds,
            createRoute: route('admin.door-thresholds.store'),
            catalogKey: 'thresholds',
            entityLabel: 'threshold',
            placeholder: 'Select or add a threshold',
        },
    ];
    const categoryName =
        categories.find(
            (option) =>
                String(option.id) === String(data.product_category_id ?? ''),
        )?.name ?? '';
    const subcategoryName =
        subcategories.find(
            (option) =>
                String(option.id) === String(data.product_subcategory_id ?? ''),
        )?.name ?? '';
    const orderedCatalogs = orderCatalogs(catalogs, subcategoryName);
    const acousticalDoorFields = usesAcousticalDoorFields(subcategoryName);
    const scifDoor = isScifHollowMetalDoor(subcategoryName);
    const scifConfigurationDoor = isScifConfigurationDoor(subcategoryName);
    const stcLabel = scifDoor ? 'STC Ratings' : 'STC Rating';
    const manufacturerName =
        manufacturers.find(
            (option) => String(option.id) === String(data.manufacturer_id ?? ''),
        )?.name ?? '';
    const summaryHeadline = [
        categoryName,
        subcategoryName,
        manufacturerName,
        data.name?.trim() ?? '',
    ].filter((value) => value !== '');
    const summaryFacts = [
        ...(scifDoor
            ? [
                  {
                      key: 'sci',
                      icon: ShieldIcon,
                      title: 'SCI standard',
                      description: data.sci_standard?.trim() ?? '',
                      iconClassName: 'text-emerald-600 dark:text-emerald-300',
                  },
              ]
            : []),
        ...(scifConfigurationDoor
            ? [
                  {
                      key: 'cam-lift',
                      icon: UnfoldHorizontalIcon,
                      title: 'Cam lift hinges',
                      description: data.cam_lift_hinge?.trim() ?? '',
                      iconClassName: 'text-sky-600 dark:text-sky-300',
                  },
              ]
            : []),
        {
            key: 'stc',
            icon: AudioLinesIcon,
            title: scifDoor ? 'STC ratings' : 'STC rating',
            description: data.stc_rating?.trim() ?? '',
            iconClassName: 'text-sky-600 dark:text-sky-300',
        },
        {
            key: 'ada',
            icon: ShieldCheckIcon,
            title: 'ADA compliant',
            description:
                data.ada === '1' ? 'Yes' : data.ada === '0' ? 'No' : '',
            iconClassName: 'text-emerald-600 dark:text-emerald-300',
        },
        {
            key: 'fire',
            icon: FlameIcon,
            title: 'Fire label',
            description: data.fire_label?.trim() ?? '',
            iconClassName: 'text-amber-600 dark:text-amber-300',
        },
        {
            key: 'thickness',
            icon: RulerIcon,
            title: 'Thickness',
            description: data.thickness?.trim() ?? '',
            iconClassName: 'text-violet-600 dark:text-violet-300',
        },
        {
            key: 'sku',
            icon: TagIcon,
            title: 'SKU',
            description: data.sku?.trim() ?? '',
            iconClassName: 'text-sky-600 dark:text-sky-300',
        },
    ].filter((row) => row.description !== '');
    const summaryCatalogs = orderedCatalogs
        .map((catalog) => ({
            ...catalog,
            names: selectedNames(catalog.rows, catalog.idKey, catalog.options),
        }))
        .filter((catalog) => catalog.names.length > 0);
    const totalOptionCount = orderedCatalogs.reduce(
        (count, catalog) => count + catalog.options.length,
        0,
    );
    const selectedOptionCount = orderedCatalogs.reduce((count, catalog) => {
        const optionIds = new Set(
            catalog.options.map((option) => String(option.id)),
        );

        return (
            count +
            catalog.rows.filter((row) =>
                optionIds.has(String(row[catalog.idKey] ?? '')),
            ).length
        );
    }, 0);
    const allCatalogsSelected =
        totalOptionCount > 0 && selectedOptionCount === totalOptionCount;
    const someCatalogsSelected =
        selectedOptionCount > 0 && !allCatalogsSelected;
    const selectEveryCatalog = (checked: boolean) => {
        orderedCatalogs.forEach((catalog) => {
            setData(
                catalog.field,
                (checked
                    ? catalog.options.map((option) => ({
                          [catalog.idKey]: String(option.id),
                      }))
                    : []) as never,
            );
        });
        markUnsaved();
    };
    const doorFields = {
        manufacturer: (
            <CreatableSelect
                id="product-manufacturer"
                label="Manufacturer"
                value={data.manufacturer_id ?? ''}
                options={manufacturers}
                popup={!acousticalDoorFields}
                createRoute={route('admin.manufacturers.store')}
                catalogKey="manufacturers"
                entityLabel="manufacturer"
                placeholder="Select or add a manufacturer"
                error={errorMessage(errors, 'manufacturer_id')}
                onChange={(manufacturerId) =>
                    setData('manufacturer_id', manufacturerId)
                }
            />
        ),
        model: (
            <Field
                id="product-model"
                label="Model"
                value={data.name ?? ''}
                placeholder="KriegerShield 40 dB Hollow Metal Door"
                className={inputClassName}
                hint="A model is unique for its category, subcategory, and manufacturer. We check the database for that combination."
                error={errorMessage(errors, 'name')}
                onChange={(value) => {
                    setData('name', value);
                    clearNameError();
                }}
                onBlur={onModelBlur}
            />
        ),
        abbreviation: (
            <Field
                id="product-abbreviation"
                label="Abbreviation"
                value={data.abbreviation ?? ''}
                placeholder="RF-HM-40dB"
                className={inputClassName}
                error={errorMessage(errors, 'abbreviation')}
                onChange={(value) => setData('abbreviation', value)}
            />
        ),
        sci: (
            <OneToOneSelect
                id="product-sci-standard"
                label="SCI Standard"
                value={data.sci_standard ?? ''}
                presets={[]}
                saved={sciStandards}
                placeholder="Select SCI standard"
                error={errorMessage(errors, 'sci_standard')}
                onChange={(value) => setData('sci_standard', value)}
            />
        ),
        stc: (
            <OneToOneSelect
                id="product-stc-rating"
                label={stcLabel}
                value={data.stc_rating ?? ''}
                presets={stcRatingChoices}
                saved={stcRatings}
                placeholder="Select STC"
                hint="STC-Rated Doors (Sound Transmission Class) are specially designed doors that reduce the amount of sound passing from one room to another."
                error={errorMessage(errors, 'stc_rating')}
                normalize={(value) => value.toUpperCase()}
                onChange={(value) => setData('stc_rating', value)}
            />
        ),
        ada: (
            <div className="flex flex-col gap-2">
                <InputLabel
                    htmlFor="product-ada"
                    value="ADA Compliant"
                    className="text-emerald-700 dark:text-emerald-300"
                />
                <div className="flex h-8 w-fit items-center gap-2 rounded-md border border-border bg-background px-2">
                    <span
                        className={cn(
                            'text-xs font-medium',
                            data.ada === '1'
                                ? 'text-emerald-700 dark:text-emerald-300'
                                : 'text-muted-foreground',
                        )}
                    >
                        {data.ada === '1'
                            ? 'Yes'
                            : data.ada === '0'
                              ? 'No'
                              : 'Not set'}
                    </span>
                    <Switch
                        id="product-ada"
                        checked={data.ada === '1'}
                        onCheckedChange={(checked) =>
                            setData('ada', checked ? '1' : '0')
                        }
                        aria-label="ADA Compliant"
                        className="data-[state=checked]:bg-emerald-600 dark:data-[state=checked]:bg-emerald-500"
                    />
                </div>
                <p className="text-sm text-muted-foreground">
                    ADA-compliant doors are doors designed to meet the
                    Americans with Disabilities Act (ADA) requirements,
                    making them accessible to people with disabilities.
                </p>
                <InputError message={errorMessage(errors, 'ada')} />
            </div>
        ),
        fire: (
            <OneToOneSelect
                id="product-fire-label"
                label="Fire Label"
                value={data.fire_label ?? ''}
                presets={fireLabelChoices}
                saved={fireLabels}
                placeholder="Select fire label"
                hint="Fire-Rated Doors are doors designed and tested to resist fire and heat for a specific period, such as 20, 45, 60, 90, or 180 minutes."
                error={errorMessage(errors, 'fire_label')}
                onChange={(value) => setData('fire_label', value)}
            />
        ),
        thickness: (
            <OneToOneSelect
                id="product-thickness"
                label="Thickness"
                value={data.thickness ?? ''}
                presets={thicknessChoices}
                saved={thicknesses}
                placeholder="Select thickness"
                error={errorMessage(errors, 'thickness')}
                onChange={(value) => setData('thickness', value)}
            />
        ),
        sku: (
            <Field
                id="product-sku"
                label="SKU"
                value={data.sku ?? ''}
                placeholder="Supplier catalog number"
                className={inputClassName}
                error={errorMessage(errors, 'sku')}
                onChange={(value) => setData('sku', value)}
            />
        ),
    };

    return (
        <>
            <FormSection
                icon={DoorOpenIcon}
                title="Door"
                description="Manufacturer, model, and the ratings for this door."
                tone="emerald"
            >
                <div className="grid gap-5 lg:grid-cols-2">
                    {(acousticalDoorFields
                        ? [
                              'manufacturer',
                              'model',
                              'abbreviation',
                              'stc',
                              'ada',
                              'fire',
                              'thickness',
                              'sku',
                          ]
                        : [
                              'manufacturer',
                              'abbreviation',
                              'model',
                              'stc',
                              'ada',
                              'fire',
                              'thickness',
                              'sku',
                          ]
                    )
                        .flatMap((key) =>
                            scifDoor && key === 'stc' ? ['sci', 'stc'] : [key],
                        )
                        .map((key) => (
                        <div
                            key={key}
                            className={
                                acousticalDoorFields && key === 'manufacturer'
                                    ? 'lg:col-span-2'
                                    : undefined
                            }
                        >
                            {doorFields[key as keyof typeof doorFields]}
                        </div>
                    ))}
                </div>
            </FormSection>

            <FormSection
                icon={CheckCheckIcon}
                title="Select all"
                description="Check this to add every option in the lists below. Uncheck it to clear them."
                tone="emerald"
            >
                <SelectAllCheckbox
                    id="product-configurations-select-all"
                    label="Select all items"
                    checked={allCatalogsSelected}
                    indeterminate={someCatalogsSelected}
                    disabled={totalOptionCount === 0}
                    className="w-fit rounded-md px-1 py-1"
                    onChange={selectEveryCatalog}
                />
            </FormSection>

            <div ref={formAnchorRef} className="grid gap-4 md:grid-cols-2">
                {orderedCatalogs.flatMap((catalog) => {
                    const card = (
                    <CatalogCard
                        key={catalog.id}
                        id={catalog.id}
                        icon={catalog.icon}
                        title={catalog.title}
                        description={catalog.description}
                        tone={catalog.tone}
                        options={catalog.options}
                        rows={catalog.rows}
                        idKey={catalog.idKey}
                        createRoute={catalog.createRoute}
                        catalogKey={catalog.catalogKey}
                        entityLabel={catalog.entityLabel}
                        placeholder={catalog.placeholder}
                        error={errorMessage(errors, catalog.field)}
                        onChangeSelected={(ids) =>
                            setData(
                                catalog.field,
                                ids.map((selectedId) => ({
                                    [catalog.idKey]: selectedId,
                                })) as never,
                            )
                        }
                        onAskRemove={(name, optionId) =>
                            setPendingRemove({
                                label: catalog.entityLabel,
                                name,
                                remove: () => {
                                    setData(
                                        catalog.field,
                                        catalog.rows.filter(
                                            (row) =>
                                                String(row[catalog.idKey] ?? '') !==
                                                optionId,
                                        ) as never,
                                    );
                                    markUnsaved();
                                },
                            })
                        }
                    />
                    );

                    if (!scifConfigurationDoor || catalog.id !== 'product-configuration') {
                        return [card];
                    }

                    return [
                        card,
                        <FormSection
                            key="product-cam-lift-hinge"
                            icon={UnfoldHorizontalIcon}
                            title="Cam Lift Hinges"
                            description="One cam lift hinge for this door. Search the list, or type a new one to add it."
                            tone="sky"
                        >
                            <OneToOneSelect
                                id="product-cam-lift-hinge"
                                label="Cam Lift Hinges"
                                value={data.cam_lift_hinge ?? ''}
                                presets={[]}
                                saved={camLiftHinges}
                                placeholder="Select cam lift hinge"
                                error={errorMessage(errors, 'cam_lift_hinge')}
                                onChange={(value) => setData('cam_lift_hinge', value)}
                            />
                        </FormSection>,
                    ];
                })}
            </div>

            <FormSection
                icon={FileTextIcon}
                title="Additional description/notes"
                description="Extra description and notes for this door."
                tone="sky"
            >
                <div className="flex flex-col gap-2">
                        <InputLabel
                            htmlFor="product-description"
                            value="Description"
                            className="text-sky-700 dark:text-sky-300"
                        />
                        <RichTextEditor
                            id="product-description"
                            compact
                            showPlaceholders={false}
                            allowSideToolbar={false}
                            value={notesToHtml(data.description)}
                            onChange={(html) => setData('description', html)}
                            error={errorMessage(errors, 'description')}
                        />
                        <InputError message={errorMessage(errors, 'description')} />
                </div>
            </FormSection>

            <FormSection
                icon={ListChecksIcon}
                title="Final door configuration"
                description="Manufacturer, model, abbreviation, and the specifications chosen for this door."
                tone="emerald"
            >
            <Trace>
                <TraceLine className="w-full">
                    <TraceIcon className="text-emerald-600 dark:text-emerald-300">
                        <DoorOpenIcon />
                    </TraceIcon>
                    <TraceTitle className="whitespace-normal">
                        {summaryHeadline.length > 0
                            ? summaryHeadline.join(' - ')
                            : 'Final door configuration'}
                    </TraceTitle>
                </TraceLine>
                <div className="mb-1 ml-2 mt-2 min-w-0 border-l border-border py-1 pl-4">
                    {summaryFacts.length > 0 || summaryCatalogs.length > 0 ? (
                        <Trace>
                            {summaryFacts.map((row) => (
                                <TraceLine key={row.key}>
                                    <TraceIcon className={row.iconClassName}>
                                        <row.icon />
                                    </TraceIcon>
                                    <TraceTitle>{row.title}</TraceTitle>
                                    <TraceDescription>
                                        {row.description}
                                    </TraceDescription>
                                </TraceLine>
                            ))}
                            {summaryCatalogs.map((catalog) => (
                                <TraceCollapsible
                                    key={catalog.id}
                                    defaultOpen
                                >
                                    <TraceCollapsibleTrigger>
                                        <TraceLine>
                                            <TraceIcon
                                                className={
                                                    summaryIconClass[
                                                        catalog.tone
                                                    ]
                                                }
                                            >
                                                <catalog.icon />
                                            </TraceIcon>
                                            <TraceTitle>
                                                {catalog.title}
                                            </TraceTitle>
                                            <TraceDescription>
                                                {catalog.names.length}
                                            </TraceDescription>
                                        </TraceLine>
                                    </TraceCollapsibleTrigger>
                                    <TraceCollapsibleContent>
                                        <Trace>
                                            {catalog.names.map((name) => (
                                                <TraceLine
                                                    key={`${catalog.id}-${name}`}
                                                >
                                                    <TraceTitle>
                                                        {name}
                                                    </TraceTitle>
                                                </TraceLine>
                                            ))}
                                        </Trace>
                                    </TraceCollapsibleContent>
                                </TraceCollapsible>
                            ))}
                        </Trace>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            No specifications yet.
                        </p>
                    )}
                </div>
            </Trace>
            </FormSection>

            <AlertDialog
                open={pendingRemove !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingRemove(null);
                    }
                }}
            >
                <AlertDialogContent className="max-w-xs bg-popover p-4 text-popover-foreground sm:max-w-sm sm:p-4">
                    <AlertDialogHeader>
                        <AlertDialogMedia>
                            <XIcon />
                        </AlertDialogMedia>
                        <AlertDialogTitle>
                            Remove this {pendingRemove?.label}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {pendingRemove?.name} will be taken off this door.
                            You can add it again later.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>No, keep it</AlertDialogCancel>
                        <AlertDialogAction
                            variant="destructive"
                            onClick={(event) => {
                                event.preventDefault();
                                pendingRemove?.remove();
                                setPendingRemove(null);
                            }}
                        >
                            Yes, remove
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}

type CatalogCardProps = {
    id: string;
    icon: LucideIcon;
    title: string;
    description: string;
    tone: 'emerald' | 'sky' | 'amber' | 'violet';
    field: FieldPath<ProductFormData>;
    idKey: string;
    rows: Array<Record<string, string>>;
    options: DoorConfigurationOption[];
    createRoute: string;
    catalogKey: string;
    entityLabel: string;
    placeholder: string;
    error?: string;
    onChangeSelected: (ids: string[]) => void;
    onAskRemove: (name: string, optionId: string) => void;
};

const summaryIconClass: Record<CatalogCardProps['tone'], string> = {
    emerald: 'text-emerald-600 dark:text-emerald-300',
    sky: 'text-sky-600 dark:text-sky-300',
    amber: 'text-amber-600 dark:text-amber-300',
    violet: 'text-violet-600 dark:text-violet-300',
};

const badgeToneClass: Record<CatalogCardProps['tone'], string> = {
    emerald:
        'border-emerald-300 bg-emerald-100 text-emerald-950 dark:border-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-50',
    sky: 'border-sky-300 bg-sky-100 text-sky-950 dark:border-sky-800 dark:bg-sky-900/60 dark:text-sky-50',
    amber: 'border-amber-300 bg-amber-100 text-amber-950 dark:border-amber-800 dark:bg-amber-900/60 dark:text-amber-50',
    violet: 'border-violet-300 bg-violet-100 text-violet-950 dark:border-violet-800 dark:bg-violet-900/60 dark:text-violet-50',
};

function SelectAllCheckbox({
    id,
    label,
    checked,
    indeterminate,
    disabled = false,
    className,
    onChange,
}: {
    id: string;
    label: string;
    checked: boolean;
    indeterminate: boolean;
    disabled?: boolean;
    className?: string;
    onChange: (checked: boolean) => void;
}) {
    const inputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (inputRef.current) {
            inputRef.current.indeterminate = indeterminate;
        }
    }, [indeterminate]);

    return (
        <label
            htmlFor={id}
            className={cn(
                'flex min-w-0 cursor-pointer items-center gap-2 text-sm font-medium',
                disabled && 'cursor-not-allowed opacity-60',
                className,
            )}
        >
            <input
                ref={inputRef}
                id={id}
                type="checkbox"
                className="size-3.5 shrink-0 rounded border-input"
                checked={checked}
                disabled={disabled}
                onChange={(event) => onChange(event.target.checked)}
            />
            <span>{label}</span>
        </label>
    );
}

const acousticalDoorOrder = [
    'product-configuration',
    'product-hinge',
    'product-frame',
    'product-sound-seal',
    'product-panel',
    'product-vision-light',
    'product-finish',
    'product-threshold',
];

const scifConfigurationOrder = [
    'product-configuration',
    'product-panel',
    'product-finish',
    'product-frame',
    'product-threshold',
    'product-sound-seal',
];

const subcategoryLayouts: Array<{
    match: string;
    order: string[];
    exclusive?: boolean;
    titles?: Record<string, string>;
}> = [
    {
        match: 'acoustical hollow metal doors',
        order: acousticalDoorOrder,
    },
    {
        match: 'acoustical wood veneer doors',
        order: acousticalDoorOrder,
        titles: {
            'product-finish': 'Wood finishes',
        },
    },
    {
        match: 'scif compliant hollow metal doors',
        order: scifConfigurationOrder,
        exclusive: true,
    },
    {
        match: 'scif compliant wood veneer doors',
        order: scifConfigurationOrder,
        exclusive: true,
    },
];

function usesAcousticalDoorFields(subcategoryName: string): boolean {
    const name = subcategoryName.toLowerCase();

    return (
        name.includes('acoustical hollow metal doors') ||
        name.includes('acoustical wood veneer doors')
    );
}

function orderCatalogs<T extends { id: string; title: string }>(
    catalogs: T[],
    subcategoryName: string,
): T[] {
    const layout = subcategoryLayouts.find((item) =>
        subcategoryName.toLowerCase().includes(item.match),
    );

    if (!layout) {
        return catalogs;
    }

    const ranked = layout.order.flatMap((id) => {
        const catalog = catalogs.find((item) => item.id === id);

        if (!catalog) {
            return [];
        }

        const title = layout.titles?.[id];

        return [title && title !== catalog.title ? { ...catalog, title } : catalog];
    });
    if (layout.exclusive) {
        return ranked;
    }

    const rest = catalogs.filter((catalog) => !layout.order.includes(catalog.id));

    return [...ranked, ...rest];
}

function selectedNames(
    rows: Array<Record<string, string>>,
    idKey: string,
    options: DoorConfigurationOption[],
) {
    return rows
        .map(
            (row) =>
                options.find((option) => String(option.id) === String(row[idKey] ?? ''))
                    ?.name ?? '',
        )
        .filter((name) => name !== '');
}

function CatalogCard({
    id,
    icon,
    title,
    description,
    tone,
    rows,
    idKey,
    options,
    createRoute,
    catalogKey,
    entityLabel,
    placeholder,
    error,
    onChangeSelected,
    onAskRemove,
}: CatalogCardProps) {
    const rootRef = useRef<HTMLDivElement>(null);
    const [open, setOpen] = useState(false);
    const optionIds = options.map((option) => String(option.id));
    const selectedIds = rows
        .map((row) => String(row[idKey] ?? ''))
        .filter((value) => value !== '');
    const allChecked =
        optionIds.length > 0 &&
        optionIds.every((optionId) => selectedIds.includes(optionId));
    const someChecked = selectedIds.some((optionId) => optionIds.includes(optionId)) && !allChecked;
    const selectedOptions = selectedIds.map((optionId) => {
        const match = options.find((option) => String(option.id) === optionId);

        return { id: optionId, name: match?.name || entityLabel };
    });

    const toggle = (optionId: string) => {
        onChangeSelected(
            selectedIds.includes(optionId)
                ? selectedIds.filter((value) => value !== optionId)
                : [...selectedIds, optionId],
        );
    };

    useEffect(() => {
        if (!open) {
            return;
        }

        const onPointerDown = (event: PointerEvent) => {
            const target = event.target as HTMLElement | null;

            if (rootRef.current?.contains(target)) {
                return;
            }

            if (target?.closest('[role="listbox"], [role="option"], [role="dialog"], [role="alertdialog"]')) {
                return;
            }

            setOpen(false);
        };

        window.document.addEventListener('pointerdown', onPointerDown);

        return () => window.document.removeEventListener('pointerdown', onPointerDown);
    }, [open]);

    return (
        <FormSection
            icon={icon}
            title={title}
            description={description}
            tone={tone}
        >
            <div ref={rootRef} className="grid min-w-0 gap-2">
                <div
                    id={id}
                    role="combobox"
                    aria-expanded={open}
                    aria-label={placeholder}
                    className="flex min-h-11 w-full min-w-0 cursor-pointer items-center justify-between gap-2 rounded-md border border-border bg-background px-3 py-1.5 text-left"
                    onClick={() => setOpen((current) => !current)}
                >
                    <span className="flex min-w-0 flex-1 flex-wrap gap-1">
                        {selectedOptions.length > 0 ? selectedOptions.map((option) => (
                            <span key={option.id} className={cn('inline-flex max-w-full items-center gap-1 rounded-md border py-0.5 pl-2 pr-1 text-sm font-medium wrap-break-word', badgeToneClass[tone])}>
                                {option.name}
                                <button
                                    type="button"
                                    className="rounded-full p-0.5 text-rose-700 hover:bg-rose-50 hover:text-rose-800 dark:text-rose-300 dark:hover:bg-rose-950/40"
                                    aria-label={`Remove ${option.name}`}
                                    onClick={(event) => {
                                        event.stopPropagation();
                                        onAskRemove(option.name, option.id);
                                    }}
                                >
                                    <XIcon className="size-3.5" />
                                </button>
                            </span>
                        )) : (
                            <span className="text-sm text-muted-foreground">{placeholder}</span>
                        )}
                    </span>
                    <ChevronDownIcon className={cn('size-4 shrink-0 text-muted-foreground transition-transform', open && 'rotate-180')} />
                </div>
                {open ? (
                    <div className="overflow-hidden rounded-md border border-border bg-background shadow-sm">
                        <div className="border-b border-border p-2" onClick={(event) => event.stopPropagation()}>
                            <CreatableSelect
                                id={`${id}-create`}
                                label=""
                                ariaLabel={placeholder}
                                value=""
                                options={options}
                                clearOnSelect
                                disabledIds={selectedIds}
                                createRoute={createRoute}
                                catalogKey={catalogKey}
                                entityLabel={entityLabel}
                                placeholder={placeholder}
                                onChange={(selectedId) => {
                                    if (!selectedId || selectedIds.includes(selectedId)) {
                                        return;
                                    }

                                    onChangeSelected([...selectedIds, selectedId]);
                                }}
                            />
                        </div>
                        {options.length > 0 ? (
                            <div className="border-b border-border px-1.5 py-1">
                                <SelectAllCheckbox
                                    id={`${id}-select-all`}
                                    label="Select all"
                                    checked={allChecked}
                                    indeterminate={someChecked}
                                    className="rounded-md px-2 py-1.5 hover:bg-muted"
                                    onChange={(checked) =>
                                        onChangeSelected(checked ? optionIds : [])
                                    }
                                />
                            </div>
                        ) : null}
                        <div role="group" aria-label={title} className="grid max-h-56 gap-0.5 overflow-y-auto p-1.5">
                            {options.map((option) => {
                                const optionId = String(option.id);
                                const checked = selectedIds.includes(optionId);

                                return (
                                    <label key={option.id} className={cn('flex min-w-0 cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm', checked && 'bg-emerald-50 dark:bg-emerald-950/40')}>
                                        <input
                                            type="checkbox"
                                            name={id}
                                            className="size-3.5 shrink-0 rounded border-input"
                                            checked={checked}
                                            onChange={() => toggle(optionId)}
                                        />
                                        <span className="min-w-0 wrap-break-word">{option.name}</span>
                                    </label>
                                );
                            })}
                            {options.length === 0 ? <p className="px-2 py-2 text-sm text-muted-foreground">No {entityLabel}s yet.</p> : null}
                        </div>
                    </div>
                ) : null}
                <InputError message={error} />
            </div>
        </FormSection>
    );
}

function Field({
    id,
    label,
    value,
    placeholder,
    className,
    hint,
    error,
    onChange,
    onBlur,
}: {
    id: string;
    label: string;
    value: string;
    placeholder: string;
    className: string;
    hint?: string;
    error?: string;
    onChange: (value: string) => void;
    onBlur?: (value: string) => void;
}) {
    return (
        <div className="flex flex-col gap-2">
            <InputLabel
                htmlFor={id}
                value={label}
                className="text-emerald-700 dark:text-emerald-300"
            />
            <TextInput
                id={id}
                value={value}
                className={className}
                placeholder={placeholder}
                onChange={(event) => onChange(event.target.value)}
                onBlur={
                    onBlur
                        ? (event) => onBlur(event.target.value)
                        : undefined
                }
            />
            {hint ? (
                <p className="text-sm text-muted-foreground">{hint}</p>
            ) : null}
            <InputError message={error} />
        </div>
    );
}
