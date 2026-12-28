import CreatableSelect, { type CreatableOption } from '@/Components/CreatableSelect';
import InspectorSelect from '@/Components/InspectorSelect';
import InputError from '@/Components/InputError';
import { Button } from '@/Components/ui/button';
import { router, usePage } from '@inertiajs/react';
import { AppWindowIcon, DoorOpenIcon, HandIcon, MousePointer2Icon, SearchIcon, Trash2Icon } from 'lucide-react';
import { createContext, ReactNode, useContext, useEffect, useState } from 'react';
import { countMark } from '../pinLabels';
import type { SupplierQuote, TakeoffDocument, TakeoffOpening } from '../types';
import DrawingSpecFields from './DrawingSpecFields';
import OpeningInclusions from './OpeningInclusions';
import type { PdfPoint } from './PdfWorkspace';
import type { CountTool } from './PdfWorkspace';

type Errors = Record<string, string>;

type Props = {
    takeoffUuid: string;
    opening: TakeoffOpening | null;
    openings: TakeoffOpening[];
    creating: boolean;
    documents: TakeoffDocument[];
    pendingMarker: PdfPoint | null;
    canEdit: boolean;
    tool: CountTool;
    unsavedIds: number[];
    newUnsaved: boolean;
    fieldErrors: Errors;
    draft: OpeningForm | null;
    onToolChange: (tool: CountTool) => void;
    onDraft: (key: string, form: OpeningForm | null) => void;
    onSelect: (choice: number | 'new' | null) => void;
    panel?: 'basics' | 'size' | 'specs' | 'requirements' | 'notes';
    embedded?: boolean;
    quotes?: SupplierQuote[];
    canConfigure?: boolean;
};

export function openingForm(opening: TakeoffOpening | null, creating: boolean) {
    const waived: Record<string, string> = opening?.waived_checks && !Array.isArray(opening.waived_checks) ? opening.waived_checks : {};

    if (!opening || creating) {
        return empty;
    }

    return {
        ...empty,
        tag: opening.tag ?? '',
        is_bulk: opening.is_bulk,
        opening_type: opening.opening_type,
        door_configuration_id: opening.door_configuration_id ? String(opening.door_configuration_id) : '',
        location: opening.location ?? '',
        building_name: opening.building_name ?? '',
        quantity: opening.quantity,
        product_category: opening.product_category ?? '',
        width: opening.width ?? '',
        height: opening.height ?? '',
        depth: opening.depth ?? '',
        scheduled_thickness: opening.scheduled_thickness ?? '',
        thickness_uncertain: opening.thickness_uncertain ?? false,
        dimension_unit: opening.dimension_unit,
        frame_type: opening.frame_type ?? '',
        frame_width: opening.frame_width ?? '',
        frame_height: opening.frame_height ?? '',
        frame_depth: opening.frame_depth ?? '',
        handing: opening.handing ?? '',
        hardware_set: opening.hardware_set ?? '',
        glazing: opening.glazing ?? '',
        finish: opening.finish ?? '',
        door_panel: opening.door_panel ?? '',
        door_hinge: opening.door_hinge ?? '',
        sound_seal: opening.sound_seal ?? '',
        vision_light: opening.vision_light ?? '',
        door_threshold: opening.door_threshold ?? '',
        manufacturer: opening.manufacturer ?? '',
        product_model: opening.product_model ?? '',
        product_id: opening.product_id ? String(opening.product_id) : '',
        scope: opening.scope,
        commercial_status: opening.commercial_status ?? 'unverified',
        price_override: opening.price_override ?? '',
        price_override_reason: opening.price_override_reason ?? '',
        notes: opening.notes ?? '',
        exclusions: opening.exclusions ?? '',
        assumptions: opening.assumptions ?? '',
        disposition: opening.disposition,
        disposition_reason: opening.disposition_reason ?? '',
        acoustic_requirement: opening.acoustic_requirement ?? '',
        rf_requirement: opening.rf_requirement ?? '',
        fire_requirement: opening.fire_requirement ?? '',
        ballistic_requirement: opening.ballistic_requirement ?? '',
        other_requirements: opening.other_requirements ?? '',
        verified_acoustic: opening.verified_acoustic ?? '',
        verified_rf: opening.verified_rf ?? '',
        verified_fire: opening.verified_fire ?? '',
        verified_ballistic: opening.verified_ballistic ?? '',
        verification_status: opening.verification_status,
        requirement_document_id: opening.requirement_document_id ? String(opening.requirement_document_id) : '',
        requirement_page: opening.requirement_page ? String(opening.requirement_page) : '',
        requirement_section: opening.requirement_section ?? '',
        group_id: opening.group_id ? String(opening.group_id) : '',
        needs_review: opening.needs_review,
        waive_dimensions: waived.dimensions ?? '',
        waive_product: waived.product ?? '',
        waive_technical: waived.technical ?? '',
        waive_hardware: waived.hardware ?? '',
        waive_pricing: waived.pricing ?? '',
        waive_handing: waived.handing ?? '',
    };
}

export type OpeningForm = {
    tag: string;
    is_bulk: boolean;
    opening_type: string;
    door_configuration_id: string;
    location: string;
    building_name: string;
    quantity: string;
    product_category: string;
    width: string;
    height: string;
    depth: string;
    scheduled_thickness: string;
    thickness_uncertain: boolean;
    dimension_unit: string;
    frame_type: string;
    frame_width: string;
    frame_height: string;
    frame_depth: string;
    handing: string;
    hardware_set: string;
    glazing: string;
    finish: string;
    door_panel: string;
    door_hinge: string;
    sound_seal: string;
    vision_light: string;
    door_threshold: string;
    manufacturer: string;
    product_model: string;
    product_id: string;
    scope: string;
    commercial_status: string;
    price_override: string;
    price_override_reason: string;
    notes: string;
    exclusions: string;
    assumptions: string;
    disposition: string;
    disposition_reason: string;
    acoustic_requirement: string;
    rf_requirement: string;
    fire_requirement: string;
    ballistic_requirement: string;
    other_requirements: string;
    verified_acoustic: string;
    verified_rf: string;
    verified_fire: string;
    verified_ballistic: string;
    verification_status: string;
    requirement_document_id: string;
    requirement_page: string;
    requirement_section: string;
    group_id: string;
    needs_review: boolean;
    waive_dimensions: string;
    waive_product: string;
    waive_technical: string;
    waive_hardware: string;
    waive_pricing: string;
    waive_handing: string;
};

export function openingPayload(form: OpeningForm, updatedAt: string | null, marker: PdfPoint | null) {
    return {
        ...form,
        product_id: form.product_id || null,
        door_configuration_id: form.opening_type.toLowerCase().includes('door') && form.door_configuration_id ? form.door_configuration_id : null,
        requirement_document_id: form.requirement_document_id || null,
        group_id: form.group_id || null,
        width: form.width || null,
        height: form.height || null,
        depth: form.depth || null,
        requirement_page: form.requirement_page || null,
        waived_checks: {
            dimensions: form.waive_dimensions,
            product: form.waive_product,
            technical: form.waive_technical,
            hardware: form.waive_hardware,
            pricing: form.waive_pricing,
            handing: form.waive_handing,
        },
        updated_at: updatedAt,
        marker: marker
            ? {
                document_id: marker.documentId,
                page: marker.page,
                x: marker.x,
                y: marker.y,
            }
            : null,
    };
}

const empty: OpeningForm = {
    tag: '',
    is_bulk: false,
    opening_type: 'door',
    door_configuration_id: '',
    location: '',
    building_name: '',
    quantity: '1',
    product_category: '',
    width: '',
    height: '',
    depth: '',
    scheduled_thickness: '',
    thickness_uncertain: false,
    dimension_unit: 'in',
    frame_type: '',
    frame_width: '',
    frame_height: '',
    frame_depth: '',
    handing: '',
    hardware_set: '',
    glazing: '',
    finish: '',
    door_panel: '',
    door_hinge: '',
    sound_seal: '',
    vision_light: '',
    door_threshold: '',
    manufacturer: '',
    product_model: '',
    product_id: '',
    scope: 'both',
    commercial_status: 'unverified',
    price_override: '',
    price_override_reason: '',
    notes: '',
    exclusions: '',
    assumptions: '',
    disposition: 'active',
    disposition_reason: '',
    acoustic_requirement: '',
    rf_requirement: '',
    fire_requirement: '',
    ballistic_requirement: '',
    other_requirements: '',
    verified_acoustic: '',
    verified_rf: '',
    verified_fire: '',
    verified_ballistic: '',
    verification_status: 'recorded',
    requirement_document_id: '',
    requirement_page: '',
    requirement_section: '',
    group_id: '',
    needs_review: false,
    waive_dimensions: '',
    waive_product: '',
    waive_technical: '',
    waive_hardware: '',
    waive_pricing: '',
    waive_handing: '',
};

const inspectorInput = 'h-6 w-full bg-transparent px-1 text-[13px] text-[#1a3d8f] outline-none focus:bg-[#fff8dc] disabled:text-neutral-500';
const inspectorSelect = 'h-auto min-h-12 w-full bg-transparent px-1 py-1 text-sm leading-6 text-[#1a3d8f] outline-none focus:bg-[#fff8dc] disabled:text-neutral-500';
const InspectorQuery = createContext('');
const InspectorDepth = createContext(0);
const InspectorGroupMatch = createContext(false);

function PropertyRow({ name, children }: { name: string; children: ReactNode }) {
    const query = useContext(InspectorQuery).trim().toLowerCase();
    const depth = useContext(InspectorDepth);
    const groupMatch = useContext(InspectorGroupMatch);

    if (query && !groupMatch && !name.toLowerCase().includes(query)) {
        return null;
    }

    return (
        <div className="grid grid-cols-[minmax(0,9.5rem)_minmax(0,1fr)] border-b border-[#d6d6d6] text-[13px] hover:bg-[#e7f0fb]">
            <div className="border-r border-[#d6d6d6] bg-[#f7f7f7] py-1 pr-2 text-neutral-900" style={{ paddingLeft: 8 + depth * 14 }}>
                {name}
            </div>
            <div className="min-w-0 bg-white">{children}</div>
        </div>
    );
}

function MarkField({ takeoffUuid, opening, openings, canEdit }: { takeoffUuid: string; opening: TakeoffOpening; openings: TakeoffOpening[]; canEdit: boolean }) {
    const line = openings.findIndex((item) => item.id === opening.id) + 1;
    const effective = countMark(opening.callout, Math.max(line, 1));
    const [value, setValue] = useState(effective);

    useEffect(() => {
        setValue(effective);
    }, [opening.id, effective]);

    const save = () => {
        const next = value.trim();
        const stored = next === '' || next === String(Math.max(line, 1)) ? null : next;
        const current = opening.callout?.trim() || null;

        if (stored === current) {
            setValue(effective);

            return;
        }

        router.patch(route('admin.takeoffs.openings.callout', [takeoffUuid, opening.id]), { callout: stored }, { preserveScroll: true });
    };

    return (
        <PropertyRow name="Mark">
            <input
                aria-label="Mark"
                className={inspectorInput}
                value={value}
                disabled={!canEdit}
                maxLength={12}
                onChange={(event) => setValue(event.target.value)}
                onBlur={save}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        event.currentTarget.blur();
                    }
                }}
            />
        </PropertyRow>
    );
}

function PropertyGroup({
    name,
    summary,
    children,
    defaultOpen = false,
}: {
    name: string;
    summary?: string;
    children: ReactNode;
    defaultOpen?: boolean;
}) {
    const query = useContext(InspectorQuery).trim().toLowerCase();
    const depth = useContext(InspectorDepth);
    const [open, setOpen] = useState(defaultOpen);
    const groupMatch = query.length > 0 && name.toLowerCase().includes(query);
    const expanded = query.length > 0 || open;

    return (
        <InspectorGroupMatch.Provider value={groupMatch}>
            <div>
                <button
                    type="button"
                    aria-expanded={expanded}
                    onClick={() => setOpen((current) => !current)}
                    className="grid w-full grid-cols-[minmax(0,9.5rem)_minmax(0,1fr)] border-b border-[#d6d6d6] text-left text-[13px] hover:bg-[#d7e6f8]"
                >
                    <span className="flex items-center gap-1 border-r border-[#d6d6d6] bg-[#f3f3f3] py-1 pr-1" style={{ paddingLeft: 4 + depth * 14 }}>
                        <span className="inline-flex size-3.5 shrink-0 items-center justify-center border border-[#9a9a9a] bg-white text-[11px] leading-none text-neutral-800">
                            {expanded ? '−' : '+'}
                        </span>
                        <span className="truncate">{name}</span>
                    </span>
                    <span className="truncate bg-white px-1 py-1 text-[#1a3d8f]">{summary}</span>
                </button>
                {expanded ? <InspectorDepth.Provider value={depth + 1}>{children}</InspectorDepth.Provider> : null}
            </div>
        </InspectorGroupMatch.Provider>
    );
}

type CatalogChoice = { value: string; label: string };

function storedOpeningType(name: string): string {
    const lower = name.trim().toLowerCase();

    if (lower === 'door' || lower === 'doors') {
        return 'door';
    }

    if (lower === 'window' || lower === 'windows') {
        return 'window';
    }

    return name.trim();
}

function CatalogField({
    label,
    value,
    options,
    disabled,
    createRoute,
    catalogKey,
    error,
    onChange,
}: {
    label: string;
    value: string;
    options: CatalogChoice[];
    disabled?: boolean;
    createRoute: string;
    catalogKey: 'doorTypes' | 'openingCategories' | 'openingTypes';
    error?: string;
    onChange: (value: string) => void;
}) {
    const listed = options.some((option) => option.value === value)
        ? options
        : value
            ? [{ value, label: value }, ...options]
            : options;
    const seen = new Set<string>();
    const creatableOptions: CreatableOption[] = [];

    listed.forEach((option) => {
        if (option.value === '' || seen.has(option.value)) {
            return;
        }

        seen.add(option.value);
        creatableOptions.push({ id: option.value, name: option.label });
    });

    return (
        <CreatableSelect
            id={`inspector-${catalogKey}`}
            label=""
            ariaLabel={label}
            value={value}
            options={creatableOptions}
            disabled={disabled}
            allowCreate={!disabled}
            createRoute={route(createRoute)}
            optionsProp={catalogKey}
            entityLabel={label.toLowerCase()}
            placeholder="Search or add"
            compact
            keepTypedValue={catalogKey !== 'doorTypes'}
            error={error}
            inputClassName="!h-7 !min-h-0 !rounded-none !border-0 !bg-transparent !py-0 !pl-1 !pr-7 !text-[13px] !text-[#1a3d8f] !shadow-none focus:!bg-[#fff8dc] focus:!ring-0"
            onChange={(id, option) => {
                if (catalogKey === 'doorTypes') {
                    onChange(id);

                    return;
                }

                const chosen = option?.name ?? id;
                onChange(catalogKey === 'openingTypes' ? storedOpeningType(chosen) : chosen);
            }}
        />
    );
}

function InspectorCheck({
    checked,
    label,
    disabled,
    onChange,
}: {
    checked: boolean;
    label: string;
    disabled?: boolean;
    onChange: (checked: boolean) => void;
}) {
    return (
        <label className="flex h-6 items-center gap-1.5 px-1 text-[13px] text-[#1a3d8f]">
            <input
                type="checkbox"
                aria-label={label}
                checked={checked}
                disabled={disabled}
                onChange={(event) => onChange(event.target.checked)}
                className="size-3.5 accent-[#1a3d8f]"
            />
            {checked ? 'True' : 'False'}
        </label>
    );
}

export default function OpeningEditor({
    takeoffUuid,
    opening,
    openings,
    creating,
    documents,
    pendingMarker,
    canEdit,
    tool,
    unsavedIds,
    newUnsaved,
    fieldErrors,
    draft,
    onToolChange,
    onDraft,
    onSelect,
    panel,
    embedded = false,
    quotes = [],
    canConfigure = false,
}: Props) {
    const selectionKey = creating ? 'new' : opening?.id ?? null;
    const [form, setForm] = useState<OpeningForm>(() => draft ?? openingForm(opening, creating));
    const [formSource, setFormSource] = useState<number | 'new' | null>(selectionKey);
    const [products, setProducts] = useState<{ id: number; name: string; manufacturer: string | null }[]>([]);
    const [changed, setChanged] = useState(draft !== null);
    const [query, setQuery] = useState('');
    const [inspectorTab, setInspectorTab] = useState<'tools' | 'properties'>(embedded || !canEdit ? 'properties' : 'tools');
    const page = usePage<{
        doorTypes?: { id: number; name: string }[];
        openingCategories?: { id: number | null; name: string }[];
        openingTypes?: { id: number; name: string }[];
    }>();
    const doorTypes = page.props.doorTypes ?? [];
    const openingCategories = page.props.openingCategories ?? [];
    const openingTypeOptions = (page.props.openingTypes ?? []).map((type) => ({
        value: storedOpeningType(type.name),
        label: type.name,
    }));
    const editing = Boolean(opening) || creating;

    if (formSource !== selectionKey) {
        setFormSource(selectionKey);
        setForm(draft ?? openingForm(opening, creating));
        setChanged(draft !== null);
    }

    useEffect(() => {
        if (selectionKey === null) {
            return;
        }

        onDraft(String(selectionKey), changed || selectionKey === 'new' ? form : null);
    }, [changed, form, onDraft, selectionKey]);

    useEffect(() => {
        if (draft !== null || selectionKey === null) {
            return;
        }

        setForm(openingForm(opening, creating));
        setChanged(false);
    }, [creating, draft, opening, selectionKey]);

    const set = (key: string, value: string | boolean) => {
        setForm((current) => {
            const next = { ...current, [key]: value };
            setChanged(JSON.stringify(next) !== JSON.stringify(openingForm(opening, creating)));

            return next;
        });
    };

    const searchProducts = (value: string) => {
        set('manufacturer', value);
        const token = decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
        void fetch(`${route('admin.takeoffs.products')}?q=${encodeURIComponent(value)}`, {
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        }).then((response) => response.json()).then((rows) => setProducts(Array.isArray(rows) ? rows : [])).catch(() => setProducts([]));
    };

    const text = (name: string, key: keyof OpeningForm) => (
        <PropertyRow name={name}>
            <input
                aria-label={name}
                className={inspectorInput}
                value={String(form[key] ?? '')}
                disabled={!canEdit}
                onChange={(event) => set(key, event.target.value)}
            />
            <InputError message={fieldErrors[key]} className="px-1" />
        </PropertyRow>
    );

    const area = (name: string, key: keyof OpeningForm) => (
        <PropertyRow name={name}>
            <textarea
                aria-label={name}
                rows={2}
                className="w-full bg-transparent px-1 py-1 text-[13px] text-[#1a3d8f] outline-none focus:bg-[#fff8dc] disabled:text-neutral-500"
                value={String(form[key] ?? '')}
                disabled={!canEdit}
                onChange={(event) => set(key, event.target.value)}
            />
            <InputError message={fieldErrors[key]} className="px-1" />
        </PropertyRow>
    );

    const messages = Object.values(fieldErrors).filter(Boolean);
    const sizeSummary = [form.width, form.height, form.depth].filter(Boolean).join(' × ');
    const scopeLabel = form.scope === 'supply' ? 'Supply' : form.scope === 'installation' ? 'Installation' : 'Supply and installation';
    const spotLabel = form.opening_type === 'window' ? 'window' : 'door';
    const needsSave = canEdit && editing && (changed || pendingMarker !== null);

    return (
        <aside aria-label="Object Inspector" className={panel || embedded ? 'bg-white' : 'object-inspector min-w-0'}>
            <div className={`bg-[#f0f0f0] text-neutral-900 ${panel || embedded ? '' : 'overflow-visible border border-[#b0b0b0] shadow-sm'}`}>
                {panel || embedded ? null : <div className={`flex items-center justify-between gap-2 border-b px-2 py-1.5 ${needsSave ? 'border-red-300 bg-red-600 text-white' : 'border-[#b0b0b0] bg-[#f4f4f4]'}`}>
                    <p className="text-sm font-semibold">Object Inspector</p>
                    {needsSave ? <span className="text-[12px] font-semibold uppercase tracking-wide">Not saved</span> : null}
                </div>}
                {needsSave ? (
                    <p className="border-b border-red-300 bg-red-50 px-2 py-1.5 text-[12px] font-semibold text-red-800">
                        This {spotLabel} is not saved. Save takeoff keeps it with every other change on this takeoff.
                    </p>
                ) : null}
                <div className="border-b border-[#b0b0b0] bg-white p-1">
                    <InspectorSelect
                        aria-label="Opening"
                        className="h-auto min-h-12 w-full border border-[#b0b0b0] bg-white px-2 py-1 text-sm font-semibold leading-6 text-neutral-900"
                        value={creating ? 'new' : opening ? String(opening.id) : ''}
                        onChange={(event) => {
                            const value = event.target.value;

                            if (value === 'new') {
                                onSelect('new');
                                return;
                            }

                            onSelect(value ? Number(value) : null);
                        }}
                    >
                        <option value="">Select an opening</option>
                        {canEdit ? <option value="new">New opening{newUnsaved ? ' · not saved' : ''}</option> : null}
                        {openings.map((item) => (
                            <option key={item.id} value={item.id}>
                                {(item.is_bulk ? `Bulk ${item.tag ?? item.label}`.trim() : item.label)}{unsavedIds.includes(item.id) ? ' · not saved' : ''}
                            </option>
                        ))}
                    </InspectorSelect>
                </div>
                {panel || embedded ? null : <div className="flex items-end border-b border-[#b0b0b0] bg-[#f0f0f0] px-1" role="tablist" aria-label="Object inspector">
                    {canEdit ? (
                        <button
                            type="button"
                            role="tab"
                            aria-selected={inspectorTab === 'tools'}
                            className={`-mb-px border px-3 py-1 text-sm ${inspectorTab === 'tools' ? 'border-[#b0b0b0] border-b-white bg-white font-semibold' : 'border-transparent text-neutral-600'}`}
                            onClick={() => setInspectorTab('tools')}
                        >
                            Tools
                        </button>
                    ) : null}
                    <button
                        type="button"
                        role="tab"
                        aria-selected={inspectorTab === 'properties'}
                        className={`-mb-px border px-3 py-1 text-sm ${inspectorTab === 'properties' ? 'border-[#b0b0b0] border-b-white bg-white font-semibold' : 'border-transparent text-neutral-600'}`}
                        onClick={() => setInspectorTab('properties')}
                    >
                        Properties
                    </button>
                </div>}
                {!embedded && !panel && inspectorTab === 'tools' && canEdit ? (
                    <div className="border-b border-[#b0b0b0] bg-white p-2">
                        <div role="group" aria-label="Drawing tools" className="grid grid-cols-2 gap-2">
                            <Button type="button" size="sm" className={`h-10 w-full ${tool === 'door' ? 'border-emerald-700 bg-emerald-600 text-white hover:bg-emerald-700 hover:text-white' : 'border-emerald-300 bg-emerald-50 text-emerald-900 hover:bg-emerald-100 hover:text-emerald-950'}`} variant="outline" aria-pressed={tool === 'door'} onClick={() => onToolChange('door')}>
                                <DoorOpenIcon data-icon="inline-start" />
                                Count door
                            </Button>
                            <Button type="button" size="sm" className={`h-10 w-full ${tool === 'window' ? 'border-sky-700 bg-sky-600 text-white hover:bg-sky-700 hover:text-white' : 'border-sky-300 bg-sky-50 text-sky-900 hover:bg-sky-100 hover:text-sky-950'}`} variant="outline" aria-pressed={tool === 'window'} onClick={() => onToolChange('window')}>
                                <AppWindowIcon data-icon="inline-start" />
                                Count window
                            </Button>
                            <Button type="button" size="sm" className={`h-10 w-full ${tool === 'select' ? 'border-amber-700 bg-amber-600 text-white hover:bg-amber-700 hover:text-white' : 'border-amber-300 bg-amber-50 text-amber-950 hover:bg-amber-100 hover:text-amber-950'}`} variant="outline" aria-pressed={tool === 'select'} onClick={() => onToolChange('select')}>
                                <MousePointer2Icon data-icon="inline-start" />
                                Select
                            </Button>
                            <Button type="button" size="sm" className={`h-10 w-full ${tool === 'hand' ? 'border-slate-700 bg-slate-600 text-white hover:bg-slate-700 hover:text-white' : 'border-slate-300 bg-slate-50 text-slate-900 hover:bg-slate-100 hover:text-slate-950'}`} variant="outline" aria-pressed={tool === 'hand'} onClick={() => onToolChange('hand')}>
                                <HandIcon data-icon="inline-start" />
                                Hand
                            </Button>
                            <Button type="button" size="sm" className={`h-10 w-full ${tool === 'remove' ? 'border-rose-700 bg-rose-600 text-white hover:bg-rose-700 hover:text-white' : 'border-rose-300 bg-rose-50 text-rose-900 hover:bg-rose-100 hover:text-rose-950'}`} variant="outline" aria-pressed={tool === 'remove'} onClick={() => onToolChange('remove')}>
                                <Trash2Icon data-icon="inline-start" />
                                Remove
                            </Button>
                        </div>
                        <p className="mt-2 text-[12px] leading-5 text-neutral-600">
                            Count door or Count window, then click the opening. The first number is 1, and removing a count closes the gap. Double-click a number to type a different one. Drag the number to stretch the arrow, or drag the point to move where it lands.
                        </p>
                    </div>
                ) : null}
                <div hidden={!embedded && !panel && inspectorTab === 'tools' && canEdit}>
                <label className="flex items-center gap-1.5 border-b border-[#b0b0b0] bg-white px-2">
                    <SearchIcon className="size-4 shrink-0 text-neutral-500" />
                    <input
                        aria-label="Search properties"
                        value={query}
                        placeholder="Search"
                        onChange={(event) => setQuery(event.target.value)}
                        className="h-8 w-full bg-transparent text-sm text-neutral-900 outline-none"
                    />
                </label>
                {messages.length > 0 ? (
                    <div className="border-b border-red-300 bg-red-50 px-2 py-1 text-[12px] text-red-700">
                        {messages.map((message) => <p key={message}>{message}</p>)}
                    </div>
                ) : null}
                <InspectorQuery.Provider value={query}>
                    <form id="opening-editor" onSubmit={(event) => event.preventDefault()} className="bg-white">
                        {editing ? (
                            <>
                                {(!panel || panel === 'basics') ? <PropertyGroup name="Basics" summary={form.tag || (creating ? 'New' : opening?.label)} defaultOpen>
                                    <PropertyRow name="Bulk quantity">
                                        <InspectorCheck label="Bulk quantity record" checked={form.is_bulk} disabled={!canEdit} onChange={(checked) => set('is_bulk', checked)} />
                                    </PropertyRow>
                                    {opening && !creating ? <MarkField takeoffUuid={takeoffUuid} opening={opening} openings={openings} canEdit={canEdit} /> : null}
                                    {text('Opening tag', 'tag')}
                                    {text('Location / floor', 'location')}
                                    <PropertyRow name="Opening">
                                        <CatalogField
                                            label="Opening"
                                            value={form.opening_type}
                                            options={openingTypeOptions}
                                            disabled={!canEdit}
                                            createRoute="admin.takeoffs.opening-types.store"
                                            catalogKey="openingTypes"
                                            error={fieldErrors.opening_type}
                                            onChange={(value) => {
                                                set('opening_type', value);
                                                if (value !== 'door') {
                                                    set('door_configuration_id', '');
                                                }
                                            }}
                                        />
                                    </PropertyRow>
                                    {form.opening_type === 'door' ? (
                                        <PropertyRow name="Type">
                                            <CatalogField
                                                label="Type"
                                                value={form.door_configuration_id}
                                                options={doorTypes.map((type) => ({ value: String(type.id), label: type.name }))}
                                                disabled={!canEdit}
                                                createRoute="admin.takeoffs.door-types.store"
                                                catalogKey="doorTypes"
                                                error={fieldErrors.door_configuration_id}
                                                onChange={(value) => set('door_configuration_id', value)}
                                            />
                                        </PropertyRow>
                                    ) : null}
                                    {text('Quantity', 'quantity')}
                                    <PropertyRow name="Category">
                                        <CatalogField
                                            label="Category"
                                            value={form.product_category}
                                            options={openingCategories.map((category) => ({ value: category.name, label: category.name }))}
                                            disabled={!canEdit}
                                            createRoute="admin.takeoffs.opening-categories.store"
                                            catalogKey="openingCategories"
                                            error={fieldErrors.product_category}
                                            onChange={(value) => set('product_category', value)}
                                        />
                                    </PropertyRow>
                                    <PropertyRow name="Scope">
                                        <InspectorSelect aria-label="Scope" className={inspectorSelect} value={form.scope} disabled={!canEdit} onChange={(event) => set('scope', event.target.value)}>
                                            <option value="both">Supply and installation</option>
                                            <option value="supply">Supply only</option>
                                            <option value="installation">Installation only</option>
                                        </InspectorSelect>
                                    </PropertyRow>
                                </PropertyGroup> : null}
                                {(!panel || panel === 'size') ? <PropertyGroup name="Size" summary={sizeSummary ? `${sizeSummary} ${form.dimension_unit}` : form.dimension_unit} defaultOpen={panel === 'size' || !panel}>
                                    {text('Width', 'width')}
                                    {text('Height', 'height')}
                                    <PropertyRow name="Thickness uncertain">
                                        <InspectorCheck label="Thickness is not confirmed" checked={form.thickness_uncertain} disabled={!canEdit} onChange={(checked) => set('thickness_uncertain', checked)} />
                                    </PropertyRow>
                                    <PropertyRow name="Unit">
                                        <InspectorSelect aria-label="Unit" className={inspectorSelect} value={form.dimension_unit} disabled={!canEdit} onChange={(event) => set('dimension_unit', event.target.value)}>
                                            <option value="in">Inches</option>
                                            <option value="ft">Feet</option>
                                            <option value="mm">Millimeters</option>
                                            <option value="cm">Centimeters</option>
                                        </InspectorSelect>
                                    </PropertyRow>
                                </PropertyGroup> : null}
                                {(!panel || panel === 'specs') ? <PropertyGroup name="Specs" summary={form.product_model || form.frame_type} defaultOpen={panel === 'specs'}>
                                    <div className="px-1 py-2">
                                        <DrawingSpecFields
                                            takeoffUuid={takeoffUuid}
                                            form={form}
                                            errors={fieldErrors}
                                            canEdit={canEdit}
                                            onChange={(patch) => {
                                                Object.entries(patch).forEach(([key, value]) => set(key as keyof OpeningForm, value as never));
                                            }}
                                        />
                                    </div>
                                    {text('Handing', 'handing')}
                                    <PropertyRow name="Commercial status">
                                        <InspectorSelect aria-label="Commercial status" className={inspectorSelect} value={form.commercial_status} disabled={!canEdit} onChange={(event) => set('commercial_status', event.target.value)}>
                                            <option value="unverified">Unverified</option>
                                            <option value="rfq_sent">RFQ sent</option>
                                            <option value="quoted">Quoted</option>
                                            <option value="approved">Approved</option>
                                        </InspectorSelect>
                                    </PropertyRow>
                                    {text('Sell price override', 'price_override')}
                                    {text('Override reason', 'price_override_reason')}
                                    {text('Product / model', 'product_model')}
                                    <PropertyRow name="Manufacturer">
                                        <input
                                            aria-label="Manufacturer"
                                            className={inspectorInput}
                                            value={form.manufacturer}
                                            placeholder="Search catalog or type a manufacturer"
                                            disabled={!canEdit}
                                            onChange={(event) => searchProducts(event.target.value)}
                                        />
                                    </PropertyRow>
                                    {products.length ? (
                                        <PropertyRow name="Catalog product">
                                            <InspectorSelect
                                                aria-label="Catalog product"
                                                className={inspectorSelect}
                                                value={form.product_id}
                                                disabled={!canEdit}
                                                onChange={(event) => {
                                                    const product = products.find((item) => String(item.id) === event.target.value);
                                                    set('product_id', event.target.value);
                                                    if (product) {
                                                        set('product_model', product.name);
                                                        set('manufacturer', product.manufacturer ?? '');
                                                    }
                                                }}
                                            >
                                                <option value="">No catalog product</option>
                                                {products.map((product) => <option key={product.id} value={product.id}>{product.manufacturer ? `${product.manufacturer} — ` : ''}{product.name}</option>)}
                                            </InspectorSelect>
                                        </PropertyRow>
                                    ) : null}
                                    {canConfigure && opening?.id ? (
                                        <div className="px-1 py-2">
                                            <OpeningInclusions
                                                takeoffUuid={takeoffUuid}
                                                openingId={opening.id}
                                                inclusions={opening.inclusions ?? []}
                                                quotes={quotes}
                                                canEdit={canEdit}
                                            />
                                        </div>
                                    ) : null}
                                </PropertyGroup> : null}
                                {(!panel || panel === 'requirements') ? <PropertyGroup name="Requirements" summary={form.verification_status} defaultOpen={panel === 'requirements'}>
                                    {area('Other', 'other_requirements')}
                                    <PropertyRow name="Source document">
                                        <InspectorSelect aria-label="Source document" className={inspectorSelect} value={form.requirement_document_id} disabled={!canEdit} onChange={(event) => set('requirement_document_id', event.target.value)}>
                                            <option value="">None</option>
                                            {documents.map((item) => <option key={item.id} value={item.id}>{item.original_filename}</option>)}
                                        </InspectorSelect>
                                    </PropertyRow>
                                    {text('Source page', 'requirement_page')}
                                    {text('Source section', 'requirement_section')}
                                    <PropertyRow name="Verification">
                                        <InspectorSelect aria-label="Verification" className={inspectorSelect} value={form.verification_status} disabled={!canEdit} onChange={(event) => set('verification_status', event.target.value)}>
                                            <option value="recorded">Requirement recorded</option>
                                            <option value="proposed">Product proposed</option>
                                            <option value="pending">Technical verification pending</option>
                                            <option value="completed">Technical verification completed</option>
                                        </InspectorSelect>
                                    </PropertyRow>
                                    {opening?.verified_by && form.verification_status === 'completed' ? (
                                        <PropertyRow name="Verified by">
                                            <p className="px-1 py-1 text-[13px] text-[#1a3d8f]">{opening.verified_by}</p>
                                        </PropertyRow>
                                    ) : null}
                                    {area('Verified acoustic', 'verified_acoustic')}
                                    {area('Verified RF', 'verified_rf')}
                                    {area('Verified fire', 'verified_fire')}
                                    {area('Verified ballistic', 'verified_ballistic')}
                                </PropertyGroup> : null}
                                {(!panel || panel === 'notes') ? <PropertyGroup name="Notes" summary={form.disposition === 'active' ? 'Active' : form.disposition === 'excluded' ? 'Excluded' : 'Not applicable'} defaultOpen={panel === 'notes'}>
                                    <PropertyRow name="Disposition">
                                        <InspectorSelect aria-label="Disposition" className={inspectorSelect} value={form.disposition} disabled={!canEdit} onChange={(event) => set('disposition', event.target.value)}>
                                            <option value="active">Active</option>
                                            <option value="excluded">Excluded</option>
                                            <option value="not_applicable">Not applicable</option>
                                        </InspectorSelect>
                                    </PropertyRow>
                                    {text('Disposition reason', 'disposition_reason')}
                                    {text('Waive dimensions', 'waive_dimensions')}
                                    {text('Waive product', 'waive_product')}
                                    {text('Waive technical', 'waive_technical')}
                                    {text('Waive hardware', 'waive_hardware')}
                                    {text('Waive pricing', 'waive_pricing')}
                                    {text('Waive handing', 'waive_handing')}
                                    {area('Notes', 'notes')}
                                    {area('Exclusions', 'exclusions')}
                                    {area('Assumptions', 'assumptions')}
                                    <PropertyRow name="Needs review">
                                        <InspectorCheck label="Still needs review after a document change" checked={form.needs_review} disabled={!canEdit} onChange={(checked) => set('needs_review', checked)} />
                                    </PropertyRow>
                                </PropertyGroup> : null}
                            </>
                        ) : (
                            <p className="px-2 py-3 text-sm text-neutral-600">
                                Select an opening on the drawing or in the list, or choose one above.
                            </p>
                        )}
                    </form>
                </InspectorQuery.Provider>
                </div>
                <div hidden={!embedded && !panel && inspectorTab === 'tools' && canEdit} className="border-t border-[#b0b0b0] bg-[#f4f4f4] px-2 py-1 text-[11px] text-neutral-600">
                    {query.trim()
                        ? `Showing matches for “${query.trim()}”`
                        : editing
                            ? needsSave
                                ? `This ${spotLabel} is marked not saved. Save takeoff keeps every change.`
                                : `${form.is_bulk ? 'Bulk quantity record.' : 'Tagged opening.'} ${scopeLabel}. Changes stay marked until Save takeoff.`
                            : 'All shown'}
                </div>
            </div>
        </aside>
    );
}
