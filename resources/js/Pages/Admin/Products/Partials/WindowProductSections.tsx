import FormSection from '@/Components/ContactDirectory/FormSection';
import CreatableSelect from '@/Components/CreatableSelect';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import RichTextEditor from '@/Components/RichTextEditor';
import TextInput from '@/Components/TextInput';
import { Badge } from '@/Components/ui/badge';
import { notesToHtml } from '@/lib/notesHtml';
import {
    type DoorConfigurationOption,
    type ProductFormData,
    type ProductOptions,
} from '@/Pages/Admin/Products/types';
import { AppWindowIcon, Columns3Icon, FileTextIcon, XIcon } from 'lucide-react';
import { FieldErrors, FieldPath, PathValue } from 'react-hook-form';

type WindowProductSectionsProps = {
    data: ProductFormData;
    options: ProductOptions;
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

function ManyChoices({
    id,
    label,
    hint,
    placeholder,
    entityLabel,
    options,
    selectedIds,
    createRoute,
    catalogKey,
    error,
    onChange,
}: {
    id: string;
    label: string;
    hint: string;
    placeholder: string;
    entityLabel: string;
    options: DoorConfigurationOption[];
    selectedIds: string[];
    createRoute: string;
    catalogKey: string;
    error?: string;
    onChange: (ids: string[]) => void;
}) {
    return (
        <div className="flex flex-col gap-3">
            <CreatableSelect
                id={id}
                label={label}
                value=""
                options={options}
                disabledIds={selectedIds}
                createRoute={createRoute}
                catalogKey={catalogKey}
                entityLabel={entityLabel}
                clearOnSelect
                placeholder={placeholder}
                hint={hint}
                error={error}
                onChange={(selectedId) => {
                    if (!selectedId || selectedIds.includes(selectedId)) {
                        return;
                    }

                    onChange([...selectedIds, selectedId]);
                }}
            />
            {selectedIds.length > 0 ? (
                <div className="flex flex-wrap gap-2">
                    {selectedIds.map((selectedId) => {
                        const selected = options.find(
                            (option) => String(option.id) === selectedId,
                        );

                        return (
                            <Badge
                                key={selectedId}
                                variant="outline"
                                className="h-7 gap-1.5 border-sky-200 bg-background pr-1 text-sm dark:border-sky-900/70"
                            >
                                {selected?.name ?? entityLabel}
                                <button
                                    type="button"
                                    className="rounded-full p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                    aria-label={`Remove ${selected?.name ?? entityLabel}`}
                                    onClick={() =>
                                        onChange(
                                            selectedIds.filter(
                                                (value) => value !== selectedId,
                                            ),
                                        )
                                    }
                                >
                                    <XIcon className="size-3.5" />
                                </button>
                            </Badge>
                        );
                    })}
                </div>
            ) : null}
        </div>
    );
}

export default function WindowProductSections({
    data,
    options,
    inputClassName,
    errors,
    setData,
    clearNameError,
    onModelBlur,
}: WindowProductSectionsProps) {
    const stcIds = (data.window_stc_ratings ?? []).map(
        (item) => item.stc_rating_id,
    );
    const thicknessIds = (data.window_thicknesses ?? []).map(
        (item) => item.thickness_id,
    );
    const weightIds = (data.window_weights ?? []).map((item) => item.weight_id);
    const classTypeIds = (data.window_class_types ?? []).map(
        (item) => item.class_type_id,
    );
    const finishIds = (data.finishes ?? []).map((item) => item.finish_id);
    const glassIds = (data.window_glasses ?? []).map(
        (item) => item.glass_type_id,
    );

    return (
        <>
            <FormSection
                icon={AppWindowIcon}
                title="Window"
                description="Model and the specifications for this window. Category, subcategory, and manufacturer are chosen above."
                tone="sky"
            >
                <div className="grid gap-5 lg:grid-cols-2">
                    <div className="flex flex-col gap-2 lg:col-span-2">
                        <InputLabel
                            htmlFor="product-model"
                            value="Model"
                            className="text-sky-700 dark:text-sky-300"
                        />
                        <TextInput
                            id="product-model"
                            value={data.name ?? ''}
                            className={inputClassName}
                            placeholder="KriegerShield 46 dB Window"
                            onChange={(event) => {
                                setData('name', event.target.value);
                                clearNameError();
                            }}
                            onBlur={(event) => onModelBlur(event.target.value)}
                        />
                        <p className="text-sm text-muted-foreground">
                            A model is unique for its category, subcategory,
                            and manufacturer.
                        </p>
                        <InputError message={errorMessage(errors, 'name')} />
                    </div>
                    <div className="flex w-full max-w-xs flex-col gap-2">
                        <InputLabel
                            htmlFor="product-abbreviation"
                            value="Abbreviation"
                            className="text-sky-700 dark:text-sky-300"
                        />
                        <TextInput
                            id="product-abbreviation"
                            value={data.abbreviation ?? ''}
                            className={inputClassName}
                            placeholder="RF-W-46"
                            onChange={(event) =>
                                setData('abbreviation', event.target.value)
                            }
                        />
                        <InputError
                            message={errorMessage(errors, 'abbreviation')}
                        />
                    </div>
                    <ManyChoices
                        id="product-window-stc"
                        label="STC"
                        hint="A window can have more than one STC rating. Search the list, or type a new one to add it."
                        placeholder="Select STC"
                        entityLabel="STC"
                        options={options.windowStcRatings ?? []}
                        selectedIds={stcIds}
                        createRoute={route('admin.window-stc-ratings.store')}
                        catalogKey="windowStcRatings"
                        error={errorMessage(errors, 'window_stc_ratings')}
                        onChange={(ids) =>
                            setData(
                                'window_stc_ratings',
                                ids.map((stc_rating_id) => ({ stc_rating_id })),
                            )
                        }
                    />
                    <ManyChoices
                        id="product-window-thickness"
                        label="Thickness"
                        hint="A window can have more than one thickness."
                        placeholder="Select thickness"
                        entityLabel="thickness"
                        options={options.windowThicknesses ?? []}
                        selectedIds={thicknessIds}
                        createRoute={route('admin.window-thicknesses.store')}
                        catalogKey="windowThicknesses"
                        error={errorMessage(errors, 'window_thicknesses')}
                        onChange={(ids) =>
                            setData(
                                'window_thicknesses',
                                ids.map((thickness_id) => ({ thickness_id })),
                            )
                        }
                    />
                    <ManyChoices
                        id="product-window-weight"
                        label="Weight"
                        hint="A window can have more than one weight."
                        placeholder="Select weight"
                        entityLabel="weight"
                        options={options.windowWeights ?? []}
                        selectedIds={weightIds}
                        createRoute={route('admin.window-weights.store')}
                        catalogKey="windowWeights"
                        error={errorMessage(errors, 'window_weights')}
                        onChange={(ids) =>
                            setData(
                                'window_weights',
                                ids.map((weight_id) => ({ weight_id })),
                            )
                        }
                    />
                    <div className="flex flex-col gap-2">
                        <InputLabel
                            htmlFor="product-area-tested"
                            value="Area Tested"
                            className="text-sky-700 dark:text-sky-300"
                        />
                        <TextInput
                            id="product-area-tested"
                            value={data.area_tested ?? ''}
                            className={inputClassName}
                            placeholder="18 SQ. FT."
                            onChange={(event) =>
                                setData('area_tested', event.target.value)
                            }
                        />
                        <InputError
                            message={errorMessage(errors, 'area_tested')}
                        />
                    </div>
                    <ManyChoices
                        id="product-window-class-type"
                        label="Class Type"
                        hint="A window can have more than one class type."
                        placeholder="Select class type"
                        entityLabel="class type"
                        options={options.windowClassTypes ?? []}
                        selectedIds={classTypeIds}
                        createRoute={route('admin.window-class-types.store')}
                        catalogKey="windowClassTypes"
                        error={errorMessage(errors, 'window_class_types')}
                        onChange={(ids) =>
                            setData(
                                'window_class_types',
                                ids.map((class_type_id) => ({
                                    class_type_id,
                                })),
                            )
                        }
                    />
                </div>
            </FormSection>
            <FormSection
                icon={Columns3Icon}
                title="Configurations"
                description="Finishes and glass for this window. A window can use more than one of each."
                tone="emerald"
            >
                <div className="grid gap-5 lg:grid-cols-2">
                    <ManyChoices
                        id="product-window-finish"
                        label="Finishes"
                        hint="Prime Painted, Stainless Steel, and Historic Designs are in this list."
                        placeholder="Select a finish"
                        entityLabel="finish"
                        options={options.finishes ?? []}
                        selectedIds={finishIds}
                        createRoute={route('admin.door-finishes.store')}
                        catalogKey="finishes"
                        error={errorMessage(errors, 'finishes')}
                        onChange={(ids) =>
                            setData(
                                'finishes',
                                ids.map((finish_id) => ({ finish_id })),
                            )
                        }
                    />
                    <ManyChoices
                        id="product-window-glass"
                        label="Glass"
                        hint="Glass Options is in this list. A window can have more than one."
                        placeholder="Select glass"
                        entityLabel="glass"
                        options={options.glassTypes ?? []}
                        selectedIds={glassIds}
                        createRoute={route('admin.window-glass-types.store')}
                        catalogKey="glassTypes"
                        error={errorMessage(errors, 'window_glasses')}
                        onChange={(ids) =>
                            setData(
                                'window_glasses',
                                ids.map((glass_type_id) => ({ glass_type_id })),
                            )
                        }
                    />
                </div>
            </FormSection>
            <FormSection
                icon={FileTextIcon}
                title="Additional description/notes"
                description="Extra description and notes for this window."
                tone="violet"
            >
                <div className="flex flex-col gap-2">
                    <InputLabel
                        htmlFor="product-description"
                        value="Description"
                        className="text-violet-700 dark:text-violet-300"
                    />
                    <RichTextEditor
                        id="product-description"
                        compact
                        showPlaceholders={false}
                        allowSideToolbar={false}
                        value={notesToHtml(data.description)}
                        onChange={(html) => setData('description', html)}
                    />
                    <InputError message={errorMessage(errors, 'description')} />
                </div>
            </FormSection>
        </>
    );
}
