import FormSection from '@/Components/ContactDirectory/FormSection';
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
import { notesToHtml } from '@/lib/notesHtml';
import { cn } from '@/lib/utils';
import {
    AppWindowIcon,
    ArrowLeftRightIcon,
    AudioLinesIcon,
    Columns3Icon,
    DoorOpenIcon,
    FileTextIcon,
    FlameIcon,
    FrameIcon,
    ListChecksIcon,
    PaintbrushIcon,
    RulerIcon,
    ShieldCheckIcon,
    TagIcon,
    PanelTopIcon,
    RectangleHorizontalIcon,
    UnfoldHorizontalIcon,
    XIcon,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';
import { FieldErrors, FieldPath, PathValue } from 'react-hook-form';
import {
    doorSpecSections,
    type DoorSpecSection,
} from '../doorSpecSections';
import type {
    DoorConfigurationOption,
    ManufacturerOption,
    ProductFormData,
} from '../types';

const sectionIcons: Record<string, { icon: LucideIcon; tone: 'emerald' | 'sky' | 'amber' | 'violet' }> = {
    configurations: { icon: Columns3Icon, tone: 'sky' },
    frame: { icon: FrameIcon, tone: 'amber' },
    door_panel: { icon: PanelTopIcon, tone: 'violet' },
    custom_finishes: { icon: PaintbrushIcon, tone: 'emerald' },
    standard_hinge: { icon: UnfoldHorizontalIcon, tone: 'sky' },
    sound_seal: { icon: AudioLinesIcon, tone: 'amber' },
    vision_lights: { icon: AppWindowIcon, tone: 'violet' },
    thresholds: { icon: RectangleHorizontalIcon, tone: 'emerald' },
};

type DoorProductSectionsProps = {
    data: ProductFormData;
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
    inputClassName,
    errors,
    setData,
    clearNameError,
    onModelBlur,
}: DoorProductSectionsProps) {
    const sections = (
        data.spec_sections?.length ? data.spec_sections : doorSpecSections()
    ).filter(
        (section) =>
            section.key !== 'configurations' &&
            section.key !== 'frame' &&
            section.key !== 'door_panel' &&
            section.key !== 'custom_finishes' &&
            section.key !== 'standard_hinge' &&
            section.key !== 'sound_seal' &&
            section.key !== 'vision_lights' &&
            section.key !== 'thresholds',
    );
    const configurationRows = data.configurations ?? [];
    const handingRows = data.handings ?? [];
    const frameRows = data.frames ?? [];
    const panelRows = data.panels ?? [];
    const finishRows = data.finishes ?? [];
    const hingeRows = data.hinges ?? [];
    const soundSealRows = data.sound_seals ?? [];
    const visionLightRows = data.vision_lights ?? [];
    const thresholdRows = data.thresholds ?? [];
    const [pendingRemove, setPendingRemove] = useState<{
        label: string;
        name: string;
        remove: () => void;
    } | null>(null);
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
    const manufacturerName =
        manufacturers.find(
            (option) => String(option.id) === String(data.manufacturer_id ?? ''),
        )?.name ?? '';
    const summaryHeadline = [
        manufacturerName,
        data.name?.trim() ?? '',
        data.abbreviation?.trim() ?? '',
    ].filter((value) => value !== '');
    const summaryFacts = [
        {
            key: 'stc',
            icon: AudioLinesIcon,
            title: 'STC rating',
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
    const summaryCatalogs = catalogs
        .map((catalog) => ({
            ...catalog,
            names: selectedNames(catalog.rows, catalog.idKey, catalog.options),
        }))
        .filter((catalog) => catalog.names.length > 0);

    return (
        <>
            <FormSection
                icon={DoorOpenIcon}
                title="Door"
                description="Manufacturer, model, and the ratings for this door."
                tone="emerald"
            >
                <div className="grid gap-5 lg:grid-cols-2">
                    <CreatableSelect
                        id="product-manufacturer"
                        label="Manufacturer"
                        value={data.manufacturer_id ?? ''}
                        options={manufacturers}
                        popup
                        createRoute={route('admin.manufacturers.store')}
                        catalogKey="manufacturers"
                        entityLabel="manufacturer"
                        placeholder="Select or add a manufacturer"
                        error={errorMessage(errors, 'manufacturer_id')}
                        onChange={(manufacturerId) =>
                            setData('manufacturer_id', manufacturerId)
                        }
                    />
                    <Field
                        id="product-abbreviation"
                        label="Abbreviation"
                        value={data.abbreviation ?? ''}
                        placeholder="RF-HM-40dB"
                        className={inputClassName}
                        error={errorMessage(errors, 'abbreviation')}
                        onChange={(value) => setData('abbreviation', value)}
                    />
                    <Field
                        id="product-model"
                        label="Model"
                        value={data.name ?? ''}
                        placeholder="KriegerShield 40 dB Hollow Metal Door"
                        className={inputClassName}
                        error={errorMessage(errors, 'name')}
                        onChange={(value) => {
                            setData('name', value);
                            clearNameError();
                        }}
                        onBlur={onModelBlur}
                    />
                    <Field
                        id="product-stc-rating"
                        label="STC Rating"
                        value={data.stc_rating ?? ''}
                        placeholder="45"
                        className={inputClassName}
                        error={errorMessage(errors, 'stc_rating')}
                        onChange={(value) => setData('stc_rating', value)}
                    />
                    <div className="flex flex-col gap-2">
                        <InputLabel
                            htmlFor="product-ada"
                            value="ADA Compliant"
                            className="text-emerald-700 dark:text-emerald-300"
                        />
                        <div className="flex h-11 items-center justify-between gap-3 rounded-md border border-border bg-background px-3">
                            <span
                                className={cn(
                                    'text-sm font-medium',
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
                        <InputError message={errorMessage(errors, 'ada')} />
                    </div>
                    <Field
                        id="product-fire-label"
                        label="Fire Label"
                        value={data.fire_label ?? ''}
                        placeholder="90 min"
                        className={inputClassName}
                        error={errorMessage(errors, 'fire_label')}
                        onChange={(value) => setData('fire_label', value)}
                    />
                    <Field
                        id="product-thickness"
                        label="Thickness"
                        value={data.thickness ?? ''}
                        placeholder='1 3/4"'
                        className={inputClassName}
                        error={errorMessage(errors, 'thickness')}
                        onChange={(value) => setData('thickness', value)}
                    />
                    <Field
                        id="product-sku"
                        label="SKU"
                        value={data.sku ?? ''}
                        placeholder="Supplier catalog number"
                        className={inputClassName}
                        error={errorMessage(errors, 'sku')}
                        onChange={(value) => setData('sku', value)}
                    />
                </div>
            </FormSection>

            <div className="grid gap-4 md:grid-cols-2">
                {catalogs.map((catalog) => (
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
                        onAdd={(selectedId) =>
                            setData(catalog.field, [
                                ...catalog.rows,
                                { [catalog.idKey]: selectedId },
                            ] as never)
                        }
                        onAskRemove={(name, index) =>
                            setPendingRemove({
                                label: catalog.entityLabel,
                                name,
                                remove: () =>
                                    setData(
                                        catalog.field,
                                        catalog.rows.filter(
                                            (_row, rowIndex) =>
                                                rowIndex !== index,
                                        ) as never,
                                    ),
                            })
                        }
                    />
                ))}
            </div>

            {sections.map((section, index) => {
                const presentation = sectionIcons[section.key] ?? {
                    icon: FileTextIcon,
                    tone: 'sky' as const,
                };

                return (
                    <FormSection
                        key={section.key || index}
                        icon={presentation.icon}
                        title={section.title}
                        tone={presentation.tone}
                    >
                        <RichTextEditor
                            id={`product-spec-${section.key || index}`}
                            compact
                            showPlaceholders={false}
                            allowSideToolbar={false}
                            value={notesToHtml(section.body)}
                            onChange={(html) =>
                                updateSection(sections, index, html, setData)
                            }
                        />
                    </FormSection>
                );
            })}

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
                <TraceCollapsible>
                    <TraceCollapsibleTrigger>
                        <TraceLine>
                            <TraceIcon className="text-emerald-600 dark:text-emerald-300">
                                <DoorOpenIcon />
                            </TraceIcon>
                            <TraceTitle>
                                {summaryHeadline.length > 0
                                    ? summaryHeadline.join(' · ')
                                    : 'Final door configuration'}
                            </TraceTitle>
                        </TraceLine>
                    </TraceCollapsibleTrigger>
                    <TraceCollapsibleContent>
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
                                    <TraceCollapsible key={catalog.id}>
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
                    </TraceCollapsibleContent>
                </TraceCollapsible>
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
    onAdd: (id: string) => void;
    onAskRemove: (name: string, index: number) => void;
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
    onAdd,
    onAskRemove,
}: CatalogCardProps) {
    const selectedRows = rows
        .map((row, index) => ({ row, index, id: row[idKey] ?? '' }))
        .filter((item) => item.id !== '');

    return (
        <FormSection
            icon={icon}
            title={title}
            description={description}
            tone={tone}
        >
            <div className="flex flex-col gap-3">
                <CreatableSelect
                    id={id}
                    label=""
                    ariaLabel={placeholder}
                    value=""
                    options={options}
                    popup
                    clearOnSelect
                    disabledIds={selectedRows.map((item) => item.id)}
                    createRoute={createRoute}
                    catalogKey={catalogKey}
                    entityLabel={entityLabel}
                    placeholder={placeholder}
                    error={error}
                    onChange={(selectedId) => {
                        if (
                            !selectedId ||
                            selectedRows.some((item) => item.id === selectedId)
                        ) {
                            return;
                        }

                        onAdd(selectedId);
                    }}
                />
                {selectedRows.length > 0 ? (
                    <div className="flex flex-col gap-2">
                        {selectedRows.map((item) => {
                            const name =
                                options.find(
                                    (option) => String(option.id) === item.id,
                                )?.name ?? title;

                            return (
                                <div
                                    key={`${id}-${item.id}`}
                                    className={cn(
                                        'flex h-9 min-w-0 items-center gap-1 rounded-md border px-2',
                                        badgeToneClass[tone],
                                    )}
                                >
                                    <span
                                        className="min-w-0 flex-1 truncate text-sm font-medium text-foreground"
                                        title={name}
                                    >
                                        {name}
                                    </span>
                                    <button
                                        type="button"
                                        className="rounded-full p-0.5 text-rose-700 hover:bg-rose-50 hover:text-rose-800 dark:text-rose-300 dark:hover:bg-rose-950/40"
                                        aria-label={`Remove ${name}`}
                                        onClick={() =>
                                            onAskRemove(name, item.index)
                                        }
                                    >
                                        <XIcon className="size-3.5" />
                                    </button>
                                </div>
                            );
                        })}
                    </div>
                ) : null}
            </div>
        </FormSection>
    );
}

function updateSection(
    sections: DoorSpecSection[],
    index: number,
    html: string,
    setData: DoorProductSectionsProps['setData'],
) {
    setData(
        'spec_sections',
        sections.map((section, sectionIndex) =>
            sectionIndex === index ? { ...section, body: html } : section,
        ),
    );
}

function Field({
    id,
    label,
    value,
    placeholder,
    className,
    error,
    onChange,
    onBlur,
}: {
    id: string;
    label: string;
    value: string;
    placeholder: string;
    className: string;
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
            <InputError message={error} />
        </div>
    );
}
