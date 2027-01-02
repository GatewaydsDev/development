import CreatableSelect from '@/Components/CreatableSelect';
import { FormAddButton, FormSectionHeading, formRemoveButtonClassName } from '@/Components/ContactDirectory/FormSection';
import InputLabel from '@/Components/InputLabel';
import MaskedDecimalInput from '@/Components/MaskedDecimalInput';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/Components/ui/collapsible';
import {
    convertLaborQuantity,
    emptyPayload,
    laborQuantityLabel,
    laborRateTypeLabel,
    lineSubtotal,
    packageTotals,
    sectionLabels,
    type EstimatePackage,
    type EstimateSection,
} from '@/lib/installationEstimate';
import { formatCurrency, parseDecimal } from '@/lib/money';
import { focusFirstField } from '@/lib/focusFirstField';
import { projectSectionScrollClass } from '@/lib/projectSectionNav';
import { cn } from '@/lib/utils';
import { Link, router } from '@inertiajs/react';
import { CalculatorIcon, ChevronDownIcon, CopyIcon, DownloadIcon, FileTextIcon, PrinterIcon, Trash2Icon } from 'lucide-react';
import { memo, useEffect, useMemo, useState } from 'react';
import {
    blankEstimatePackage,
    type ProjectEstimatePackageFormData,
    type ProjectOptions,
    type ProjectPayload,
} from '../types';

const sections: EstimateSection[] = ['labor', 'equipment', 'opening_prep', 'hardware'];
type TakeoffOpeningOption = NonNullable<ProjectPayload['takeoff_openings']>[number];
type LaborSkillOption = NonNullable<ProjectOptions['laborSkills']>[number];
type LaborRateOption = NonNullable<LaborSkillOption['rates']>[number];

const standardLaborRates: LaborRateOption[] = [
    { id: 'hourly::', rate_type: 'hourly', custom_rate_type: null, amount: '' },
    { id: 'half_day::', rate_type: 'half_day', custom_rate_type: null, amount: '' },
    { id: 'daily::', rate_type: 'daily', custom_rate_type: null, amount: '' },
    { id: 'overtime::', rate_type: 'overtime', custom_rate_type: null, amount: '' },
    { id: 'day_off::', rate_type: 'day_off', custom_rate_type: null, amount: '' },
    { id: 'union::', rate_type: 'union', custom_rate_type: null, amount: '' },
];

function laborRateOptions(skill?: LaborSkillOption): LaborRateOption[] {
    return skill?.rates && skill.rates.length > 0 ? skill.rates : standardLaborRates;
}

function laborRateOptionName(rate: LaborRateOption): string {
    const label = laborRateTypeLabel(rate.rate_type, rate.custom_rate_type);

    return rate.amount ? `${label} · ${formatCurrency(Number(rate.amount))}` : label;
}

function selectedLaborRate(payload: Record<string, string>, rates: LaborRateOption[]): LaborRateOption | null {
    const rateType = payload.rate_type || 'hourly';
    const customRateType = payload.custom_rate_type || '';
    const amount = parseDecimal(String(payload.hourly_rate ?? ''));

    return rates.find((rate) => (
        rate.rate_type === rateType
        && (rate.custom_rate_type ?? '') === customRateType
        && (rate.amount === '' || Number(rate.amount) === amount)
    )) ?? rates.find((rate) => (
        rate.rate_type === rateType
        && (rate.custom_rate_type ?? '') === customRateType
    )) ?? null;
}

function preferredLaborRate(rates: LaborRateOption[]): LaborRateOption | null {
    return rates.find((rate) => rate.rate_type === 'hourly') ?? rates[0] ?? null;
}

function openingTag(opening: TakeoffOpeningOption): string {
    return opening.tag || opening.label;
}

function openingPrepLine(opening: TakeoffOpeningOption): ProjectEstimatePackageFormData['lines'][number] {
    return {
        uuid: `new-${crypto.randomUUID()}`,
        section: 'opening_prep',
        payload: {
            opening_tag: openingTag(opening),
            prep_task: 'Prepare existing opening',
            qty: opening.quantity || '1',
            unit_cost: '0',
            labor_hours: '0',
            labor_rate: '0',
            material_cost: '0',
        },
    };
}

function mergeTakeoffOpenings(
    estimatePackage: ProjectEstimatePackageFormData,
    openings: TakeoffOpeningOption[],
): ProjectEstimatePackageFormData {
    const existing = new Set(
        estimatePackage.lines
            .filter((line) => line.section === 'opening_prep')
            .map((line) => (line.payload.opening_tag ?? '').trim().toLowerCase())
            .filter(Boolean),
    );
    const missing = openings.filter((opening) => !existing.has(openingTag(opening).trim().toLowerCase()));

    if (missing.length === 0) {
        return estimatePackage;
    }

    return {
        ...estimatePackage,
        lines: [...estimatePackage.lines, ...missing.map(openingPrepLine)],
    };
}

function seedTakeoffOpenings(
    packages: ProjectEstimatePackageFormData[],
    openings: TakeoffOpeningOption[],
): ProjectEstimatePackageFormData[] {
    if (openings.length === 0) {
        return packages;
    }

    return packages.map((estimatePackage) => mergeTakeoffOpenings(estimatePackage, openings));
}

const inputClassName =
    'h-11 w-full min-w-0 border-border bg-background text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring';
const fieldRowClassName = 'flex min-w-0 flex-wrap items-end gap-3 xl:grid xl:items-end xl:gap-2 [&>*]:min-w-0';
const wideFieldClassName = 'min-w-[11rem] flex-1 xl:min-w-0';
const compactFieldClassName = 'w-[5.5rem] shrink-0 xl:w-auto';
const laborRowClassName = `${fieldRowClassName} xl:grid-cols-[minmax(0,1.35fr)_minmax(0,1.35fr)_5.5rem_5.75rem_minmax(0,1fr)_5.75rem]`;
const equipmentRowClassName = `${fieldRowClassName} xl:grid-cols-[minmax(0,1.5fr)_5.5rem_5.75rem_7.5rem_minmax(0,1fr)_minmax(0,1fr)]`;
const openingPrepRowClassName = `${fieldRowClassName} xl:grid-cols-[minmax(0,1.15fr)_minmax(0,1.3fr)_5.5rem_minmax(0,1fr)_5.75rem_minmax(0,1fr)_minmax(0,1fr)]`;
const hardwareRowClassName = `${fieldRowClassName} xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)_minmax(0,1.35fr)_5.5rem_5.75rem_8.5rem_minmax(0,1fr)]`;
const labelClassName = 'text-emerald-700 dark:text-emerald-300';

function toEstimatePackage(estimatePackage: ProjectEstimatePackageFormData): EstimatePackage {
    return {
        uuid: estimatePackage.uuid,
        name: estimatePackage.name,
        status: estimatePackage.status,
        status_label: estimatePackage.status === 'review' ? 'Review' : estimatePackage.status === 'final' ? 'Final' : 'Draft',
        notes: estimatePackage.notes,
        contingency_enabled: estimatePackage.contingency_enabled,
        contingency_percent: Number(String(estimatePackage.contingency_percent).replace(/,/g, '')) || 0,
        overhead_enabled: estimatePackage.overhead_enabled,
        overhead_percent: Number(String(estimatePackage.overhead_percent).replace(/,/g, '')) || 0,
        lines: estimatePackage.lines.map((line, index) => ({
            uuid: line.uuid,
            section: line.section,
            sort_order: index + 1,
            payload: line.payload,
            subtotal: lineSubtotal(line.section, line.payload),
        })),
        totals: {
            labor: 0,
            equipment: 0,
            opening_prep: 0,
            hardware: 0,
            direct: 0,
            contingency: 0,
            overhead: 0,
            grand: 0,
        },
    };
}

function firstEstimateFieldId(section: EstimateSection, lineUuid: string): string {
    if (section === 'equipment') {
        return `estimate-equipment-item-${lineUuid}`;
    }

    if (section === 'opening_prep') {
        return `estimate-prep-opening-${lineUuid}`;
    }

    if (section === 'hardware') {
        return `estimate-hardware-opening-${lineUuid}`;
    }

    return `estimate-labor-skill-${lineUuid}`;
}

function focusEstimateField(id: string) {
    window.setTimeout(() => {
        const field = document.getElementById(id);

        if (field instanceof HTMLElement) {
            field.focus();

            if (field instanceof HTMLInputElement) {
                field.select();
            }

            return;
        }

        const row = document.querySelector(`[data-add-row] [id="${CSS.escape(id)}"]`)?.closest('[data-add-row]');
        focusFirstField(row);
    }, 40);
}

function ProjectInstallationEstimatesSection({
    packages: initialPackages,
    project,
    laborSkills = [],
    takeoffOpenings = [],
    canUpdate,
    canPushQuotation,
    onChange,
}: {
    packages: ProjectEstimatePackageFormData[];
    project?: ProjectPayload;
    laborSkills?: ProjectOptions['laborSkills'];
    takeoffOpenings?: TakeoffOpeningOption[];
    canUpdate: boolean;
    canPushQuotation: boolean;
    onChange: (packages: ProjectEstimatePackageFormData[]) => void;
}) {
    const [packages, setPackages] = useState(() => seedTakeoffOpenings(initialPackages, takeoffOpenings));
    const [selectedUuid, setSelectedUuid] = useState(initialPackages[0]?.uuid ?? '');
    const [open, setOpen] = useState<Record<EstimateSection, boolean>>({
        labor: true,
        equipment: true,
        opening_prep: true,
        hardware: true,
    });
    const selected = packages.find((item) => item.uuid === selectedUuid) ?? packages[0] ?? null;
    const livePackages = useMemo(() => packages.map(toEstimatePackage), [packages]);
    const liveSelected = selected ? toEstimatePackage(selected) : null;
    const liveTotals = liveSelected ? packageTotals(liveSelected) : null;
    const projectTotal = livePackages.reduce((sum, item) => sum + packageTotals(item).grand, 0);

    useEffect(() => {
        onChange(packages);
    }, []);

    const commit = (next: ProjectEstimatePackageFormData[]) => {
        setPackages(next);
        onChange(next);
    };

    const updatePackage = (uuid: string, next: Partial<ProjectEstimatePackageFormData>) => {
        commit(packages.map((item) => (item.uuid === uuid ? { ...item, ...next } : item)));
    };

    const addPackage = () => {
        const next = mergeTakeoffOpenings(blankEstimatePackage(), takeoffOpenings);
        commit([...packages, next]);
        setSelectedUuid(next.uuid);
        focusEstimateField('estimate-package-name');
    };

    const duplicatePackage = (estimatePackage: ProjectEstimatePackageFormData) => {
        const copy = {
            ...estimatePackage,
            uuid: `new-${crypto.randomUUID()}`,
            name: `${estimatePackage.name || 'Package'} copy`,
            status: 'draft' as const,
            lines: estimatePackage.lines.map((line) => ({
                ...line,
                uuid: `new-${crypto.randomUUID()}`,
            })),
        };
        commit([...packages, copy]);
        setSelectedUuid(copy.uuid);
    };

    const addLine = (section: EstimateSection) => {
        if (!selected) {
            return;
        }

        const line = {
            uuid: `new-${crypto.randomUUID()}`,
            section,
            payload: Object.fromEntries(
                Object.entries(emptyPayload(section)).map(([key, value]) => [key, String(value)]),
            ),
        };

        updatePackage(selected.uuid, { lines: [...selected.lines, line] });
        setOpen((current) => ({ ...current, [section]: true }));
        focusEstimateField(firstEstimateFieldId(section, line.uuid));
    };

    const openLabor = () => {
        setOpen((current) => ({ ...current, labor: true }));

        if (!selected) {
            return;
        }

        const laborLine = selected.lines.find((line) => line.section === 'labor');

        if (laborLine) {
            focusEstimateField(firstEstimateFieldId('labor', laborLine.uuid));
            return;
        }

        if (canUpdate) {
            addLine('labor');
        }
    };

    return (
        <section
            id="installation-estimates"
            className={cn('flex flex-col gap-4 rounded-xl border border-emerald-200 bg-emerald-50/70 p-5 dark:border-emerald-900 dark:bg-emerald-950/30', projectSectionScrollClass)}
        >
            <FormSectionHeading
                icon={CalculatorIcon}
                title="Installation Estimates"
                description="Add estimate packages here with labor, equipment, opening preparation, and hardware installation. Save the project to keep the totals."
            />

            <div className="overflow-x-auto rounded-lg border border-border bg-background/70 p-3">
                <table className="w-full min-w-[36rem] text-sm">
                    <thead>
                        <tr className="border-b text-left text-muted-foreground">
                            <th className="py-2 pr-3">Package</th>
                            <th className="py-2 pr-3">Status</th>
                            <th className="py-2 pr-3 text-right">Labor</th>
                            <th className="py-2 pr-3 text-right">Equipment</th>
                            <th className="py-2 pr-3 text-right">Prep</th>
                            <th className="py-2 pr-3 text-right">Hardware</th>
                            <th className="py-2 text-right">Grand total</th>
                        </tr>
                    </thead>
                    <tbody>
                        {livePackages.map((item) => {
                            const totals = packageTotals(item);

                            return (
                                <tr key={item.uuid} className="border-b border-border/70">
                                    <td className="py-2 pr-3">
                                        <button
                                            type="button"
                                            className="font-medium text-emerald-800 underline dark:text-emerald-200"
                                            onClick={() => setSelectedUuid(item.uuid)}
                                        >
                                            {item.name || 'Untitled package'}
                                        </button>
                                    </td>
                                    <td className="py-2 pr-3">{item.status_label}</td>
                                    <td className="py-2 pr-3 text-right">{formatCurrency(totals.labor)}</td>
                                    <td className="py-2 pr-3 text-right">{formatCurrency(totals.equipment)}</td>
                                    <td className="py-2 pr-3 text-right">{formatCurrency(totals.opening_prep)}</td>
                                    <td className="py-2 pr-3 text-right">{formatCurrency(totals.hardware)}</td>
                                    <td className="py-2 text-right font-medium">{formatCurrency(totals.grand)}</td>
                                </tr>
                            );
                        })}
                        <tr>
                            <td className="py-2 pr-3 font-semibold" colSpan={6}>Project total</td>
                            <td className="py-2 text-right font-semibold">{formatCurrency(projectTotal)}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {takeoffOpenings.length > 0 ? (
                <p className="text-sm text-muted-foreground">
                    Existing opening preparation uses the {takeoffOpenings.length === 1 ? 'opening' : `${takeoffOpenings.length} openings`} from this project takeoff.
                </p>
            ) : (
                <p className="text-sm text-muted-foreground">
                    Add a takeoff to bring the project openings into existing opening preparation.
                </p>
            )}

            {canUpdate ? (
                <FormAddButton onClick={addPackage}>Add package</FormAddButton>
            ) : null}

            {selected ? (
                <div className="flex flex-col gap-4 rounded-lg border border-emerald-200 bg-background/80 p-4 dark:border-emerald-900">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p className="font-medium text-foreground">{selected.name || 'Untitled package'}</p>
                            <p className="text-sm text-muted-foreground">Edit this package and its line items, then save the project.</p>
                        </div>
                        {canUpdate ? (
                            <div className="flex flex-wrap gap-2">
                                <Button type="button" variant="outline" onClick={() => duplicatePackage(selected)}>
                                    <CopyIcon className="size-4" />
                                    Duplicate
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className={formRemoveButtonClassName}
                                    onClick={() => {
                                        const next = packages.filter((item) => item.uuid !== selected.uuid);
                                        commit(next);
                                        setSelectedUuid(next[0]?.uuid ?? '');
                                    }}
                                >
                                    Delete
                                </Button>
                            </div>
                        ) : null}
                    </div>

                    <div className="grid min-w-0 gap-3 md:grid-cols-3">
                        <div className="min-w-0">
                            <InputLabel htmlFor="estimate-package-name" value="Package name" className={labelClassName} />
                            <TextInput
                                id="estimate-package-name"
                                value={selected.name}
                                disabled={!canUpdate}
                                onChange={(event) => updatePackage(selected.uuid, { name: event.target.value })}
                                className={cn('mt-1', inputClassName)}
                            />
                        </div>
                        <div className="min-w-0">
                            <InputLabel htmlFor="estimate-package-status" value="Status" className={labelClassName} />
                            <select
                                id="estimate-package-status"
                                value={selected.status}
                                disabled={!canUpdate}
                                onChange={(event) => updatePackage(selected.uuid, { status: event.target.value as ProjectEstimatePackageFormData['status'] })}
                                className={cn('mt-1 rounded-md border px-3 text-sm', inputClassName)}
                            >
                                <option value="draft">Draft</option>
                                <option value="review">Review</option>
                                <option value="final">Final</option>
                            </select>
                        </div>
                        <div className="min-w-0 md:col-span-3">
                            <InputLabel htmlFor="estimate-package-notes" value="Notes" className={labelClassName} />
                            <textarea
                                id="estimate-package-notes"
                                value={selected.notes}
                                disabled={!canUpdate}
                                onChange={(event) => updatePackage(selected.uuid, { notes: event.target.value })}
                                className="mt-1 min-h-20 w-full rounded-md border border-border bg-background px-3 py-2 text-sm text-foreground focus:border-ring focus:ring-ring"
                            />
                        </div>
                    </div>

                    {sections.map((section) => (
                        <Collapsible
                            key={section}
                            open={open[section]}
                            onOpenChange={(next) => {
                                if (section === 'labor' && next) {
                                    openLabor();
                                    return;
                                }

                                setOpen((current) => ({ ...current, [section]: next }));
                            }}
                        >
                            <CollapsibleTrigger
                                className="flex w-full items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-left text-sm font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200"
                                onClick={() => {
                                    if (section === 'labor' && open.labor) {
                                        openLabor();
                                    }
                                }}
                            >
                                {sectionLabels[section]}
                                <ChevronDownIcon className={cn('size-4 transition', open[section] && 'rotate-180')} />
                            </CollapsibleTrigger>
                            <CollapsibleContent className="mt-3 space-y-3" data-add-scope="">
                                <div data-add-list="" className="space-y-3">
                                {selected.lines.filter((line) => line.section === section).map((line) => (
                                    <div key={line.uuid} data-add-row="" className="min-w-0 rounded-lg border border-border bg-muted/10 p-3">
                                        <div className="mb-2 flex items-center justify-between gap-2">
                                            <p className="text-sm font-medium">
                                                {line.payload.role || line.payload.item || line.payload.prep_task || line.payload.description || 'Line item'}
                                                {line.section === 'labor' && line.payload.rate_type
                                                    ? ` · ${laborRateTypeLabel(line.payload.rate_type, line.payload.custom_rate_type)}`
                                                    : ''}
                                            </p>
                                            <div className="flex items-center gap-2">
                                                <p className="text-sm">{formatCurrency(lineSubtotal(line.section, line.payload))}</p>
                                                {canUpdate ? (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="icon"
                                                        className={cn(formRemoveButtonClassName, 'size-9 px-0')}
                                                        aria-label="Delete row"
                                                        onClick={() => updatePackage(selected.uuid, {
                                                            lines: selected.lines.filter((item) => item.uuid !== line.uuid),
                                                        })}
                                                    >
                                                        <Trash2Icon className="size-4" />
                                                    </Button>
                                                ) : null}
                                            </div>
                                        </div>
                                        <LineFields
                                            section={section}
                                            lineUuid={line.uuid}
                                            payload={line.payload}
                                            laborSkills={laborSkills ?? []}
                                            takeoffOpenings={takeoffOpenings}
                                            disabled={!canUpdate}
                                            onChange={(payload) => updatePackage(selected.uuid, {
                                                lines: selected.lines.map((item) => item.uuid === line.uuid ? { ...item, payload } : item),
                                            })}
                                        />
                                    </div>
                                ))}
                                </div>
                                {canUpdate && section === 'opening_prep' && takeoffOpenings.length > 0 ? (
                                    <FormAddButton
                                        onClick={() => {
                                            if (!selected) {
                                                return;
                                            }

                                            const next = mergeTakeoffOpenings(selected, takeoffOpenings);
                                            updatePackage(selected.uuid, {
                                                lines: next.lines,
                                            });
                                            const firstOpening = next.lines.find((line) => line.section === 'opening_prep');

                                            if (firstOpening) {
                                                focusEstimateField(firstEstimateFieldId('opening_prep', firstOpening.uuid));
                                            }
                                        }}
                                    >
                                        Add takeoff openings
                                    </FormAddButton>
                                ) : null}
                                {canUpdate ? (
                                    <FormAddButton onClick={() => addLine(section)}>
                                        Add row
                                    </FormAddButton>
                                ) : null}
                            </CollapsibleContent>
                        </Collapsible>
                    ))}

                    <div className="grid gap-3 rounded-lg border border-emerald-200 bg-emerald-50/80 p-3 text-sm dark:border-emerald-900 dark:bg-emerald-950/40 md:grid-cols-2">
                        <div className="space-y-2">
                            <TotalRow label="Labor" value={liveTotals?.labor ?? 0} />
                            <TotalRow label="Equipment" value={liveTotals?.equipment ?? 0} />
                            <TotalRow label="Opening prep" value={liveTotals?.opening_prep ?? 0} />
                            <TotalRow label="Hardware install" value={liveTotals?.hardware ?? 0} />
                        </div>
                        <div className="space-y-2">
                            <label className="flex items-center justify-between gap-3">
                                <span>Contingency</span>
                                <input
                                    type="checkbox"
                                    checked={selected.contingency_enabled}
                                    disabled={!canUpdate}
                                    onChange={(event) => updatePackage(selected.uuid, { contingency_enabled: event.target.checked })}
                                />
                            </label>
                            <MaskedDecimalInput
                                id="estimate-contingency-percent"
                                value={selected.contingency_percent}
                                disabled={!canUpdate}
                                suffix="%"
                                withThousands={false}
                                className={inputClassName}
                                selectOnFocus
                                onChange={(value) => updatePackage(selected.uuid, { contingency_percent: value })}
                            />
                            <TotalRow label="Contingency amount" value={liveTotals?.contingency ?? 0} />
                            <label className="flex items-center justify-between gap-3">
                                <span>Overhead & profit</span>
                                <input
                                    type="checkbox"
                                    checked={selected.overhead_enabled}
                                    disabled={!canUpdate}
                                    onChange={(event) => updatePackage(selected.uuid, { overhead_enabled: event.target.checked })}
                                />
                            </label>
                            <MaskedDecimalInput
                                id="estimate-overhead-percent"
                                value={selected.overhead_percent}
                                disabled={!canUpdate}
                                suffix="%"
                                withThousands={false}
                                className={inputClassName}
                                selectOnFocus
                                onChange={(value) => updatePackage(selected.uuid, { overhead_percent: value })}
                            />
                            <TotalRow label="Overhead amount" value={liveTotals?.overhead ?? 0} />
                            <TotalRow label="Package grand total" value={liveTotals?.grand ?? 0} strong />
                            <TotalRow label="Project total" value={projectTotal} strong />
                        </div>
                    </div>
                </div>
            ) : (
                <p className="text-sm text-muted-foreground">Add a package such as Overhead Doors or Detention Hardware.</p>
            )}

            {project?.uuid ? (
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild>
                        <a href={route('admin.projects.installation-estimates.print', project.uuid)} target="_blank" rel="noreferrer">
                            <PrinterIcon className="size-4" />
                            Print estimate
                        </a>
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={route('admin.projects.installation-estimates.export.pdf', project.uuid)}>
                            <FileTextIcon className="size-4" />
                            PDF
                        </a>
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={route('admin.projects.installation-estimates.export.csv', project.uuid)}>
                            <DownloadIcon className="size-4" />
                            CSV
                        </a>
                    </Button>
                    {canPushQuotation ? (
                        <Button
                            type="button"
                            onClick={() => router.post(route('admin.projects.installation-estimates.push-quotation', project.uuid))}
                        >
                            Push to quotation draft
                        </Button>
                    ) : null}
                    {project.takeoff ? (
                        <Button variant="outline" asChild>
                            <Link href={route('admin.takeoffs.show', project.takeoff.uuid)}>Open takeoff</Link>
                        </Button>
                    ) : null}
                    {project.quotation ? (
                        <Button variant="outline" asChild>
                            <Link href={route('admin.quotations.show', project.quotation.uuid)}>Open quotation</Link>
                        </Button>
                    ) : null}
                </div>
            ) : (
                <p className="text-sm text-muted-foreground">Save the project to print, export, or push these totals into a quotation draft.</p>
            )}
        </section>
    );
}

function TotalRow({ label, value, strong = false }: { label: string; value: number; strong?: boolean }) {
    return (
        <div className={cn('flex items-center justify-between gap-3', strong && 'font-semibold')}>
            <span>{label}</span>
            <span>{formatCurrency(value)}</span>
        </div>
    );
}

function LineFields({
    section,
    lineUuid,
    payload,
    laborSkills,
    takeoffOpenings,
    onChange,
    disabled,
}: {
    section: EstimateSection;
    lineUuid: string;
    payload: Record<string, string>;
    laborSkills: NonNullable<ProjectOptions['laborSkills']>;
    takeoffOpenings: TakeoffOpeningOption[];
    onChange: (payload: Record<string, string>) => void;
    disabled: boolean;
}) {
    const openingOptions = takeoffOpenings.map((opening) => ({
        id: opening.uuid,
        name: openingTag(opening),
        description: [opening.opening_type, opening.location].filter(Boolean).join(' · ') || null,
    }));
    const selectedOpening = takeoffOpenings.find((opening) => openingTag(opening) === (payload.opening_tag ?? ''));
    const set = (key: string, value: string) => onChange({ ...payload, [key]: value });
    const selectedSkill = laborSkills.find((skill) => skill.name === (payload.role ?? ''));
    const rateOptions = laborRateOptions(selectedSkill);
    const selectedRate = selectedLaborRate(payload, rateOptions);
    const rateType = payload.rate_type || selectedRate?.rate_type || 'hourly';

    if (section === 'labor') {
        return (
            <div className={laborRowClassName}>
                <div className={wideFieldClassName}>
                <CreatableSelect
                    id={`estimate-labor-skill-${lineUuid}`}
                    label="Skill"
                    compact
                    value={selectedSkill ? String(selectedSkill.id) : ''}
                    options={laborSkills}
                    createRoute={route('admin.skills.store')}
                    catalogKey="laborSkills"
                    entityLabel="skill"
                    placeholder="Select or add a skill"
                    disabled={disabled}
                    keepTypedValue
                    onUseWithoutSaving={(name) => onChange({
                        ...payload,
                        role: name,
                        rate_type: payload.rate_type || 'hourly',
                    })}
                    onChange={(_id, option) => {
                        const skill = laborSkills.find((item) => String(item.id) === String(option?.id ?? _id));
                        const nextRate = preferredLaborRate(laborRateOptions(skill));
                        const nextRateType = nextRate?.rate_type ?? 'hourly';
                        onChange({
                            ...payload,
                            role: option?.name ?? skill?.name ?? '',
                            rate_type: nextRateType,
                            custom_rate_type: nextRate?.custom_rate_type ?? '',
                            hourly_rate: nextRate?.amount || payload.hourly_rate,
                            hours: convertLaborQuantity(payload.hours, payload.rate_type || 'hourly', nextRateType),
                        });
                    }}
                />
                </div>
                <div className={wideFieldClassName}>
                <CreatableSelect
                    id={`estimate-labor-rate-type-${lineUuid}`}
                    label="Rate"
                    compact
                    value={selectedRate?.id ?? ''}
                    options={rateOptions.map((rate) => ({
                        id: rate.id,
                        name: laborRateOptionName(rate),
                    }))}
                    allowCreate={false}
                    placeholder={selectedSkill || payload.role ? 'Select a rate' : 'Select a skill first'}
                    disabled={disabled || !(selectedSkill || payload.role)}
                    onChange={(id) => {
                        const rate = rateOptions.find((item) => item.id === id);
                        if (!rate) {
                            return;
                        }

                        onChange({
                            ...payload,
                            rate_type: rate.rate_type,
                            custom_rate_type: rate.custom_rate_type ?? '',
                            hourly_rate: rate.amount || payload.hourly_rate,
                            hours: convertLaborQuantity(payload.hours, rateType, rate.rate_type),
                        });
                    }}
                />
                </div>
                <NumberField compact id={`estimate-labor-qty-${lineUuid}`} label="Qty" value={payload.qty} onChange={(value) => set('qty', value)} disabled={disabled} />
                <NumberField compact id={`estimate-labor-hours-${lineUuid}`} label={laborQuantityLabel(rateType)} value={payload.hours} onChange={(value) => set('hours', value)} disabled={disabled} />
                <MoneyField className={wideFieldClassName} id={`estimate-labor-rate-${lineUuid}`} label="Rate amount" value={payload.hourly_rate} onChange={(value) => set('hourly_rate', value)} disabled={disabled} />
                <NumberField compact id={`estimate-labor-burden-${lineUuid}`} label="Burden %" value={payload.burden_percent} suffix="%" onChange={(value) => set('burden_percent', value)} disabled={disabled} />
            </div>
        );
    }

    if (section === 'equipment') {
        return (
            <div className={equipmentRowClassName}>
                <Field className={wideFieldClassName} id={`estimate-equipment-item-${lineUuid}`} label="Equipment" value={payload.item} onChange={(value) => set('item', value)} disabled={disabled} />
                <NumberField compact id={`estimate-equipment-qty-${lineUuid}`} label="Qty" value={payload.qty} onChange={(value) => set('qty', value)} disabled={disabled} />
                <NumberField compact id={`estimate-equipment-duration-${lineUuid}`} label="Days/Hours" value={payload.duration} onChange={(value) => set('duration', value)} disabled={disabled} />
                <SelectField className="w-[7.5rem] shrink-0 xl:w-auto" label="Duration unit" value={payload.duration_unit || 'days'} options={[['days', 'Days'], ['hours', 'Hours']]} onChange={(value) => set('duration_unit', value)} disabled={disabled} />
                <MoneyField className={wideFieldClassName} id={`estimate-equipment-rate-${lineUuid}`} label="Rate" value={payload.rate} onChange={(value) => set('rate', value)} disabled={disabled} />
                <MoneyField className={wideFieldClassName} id={`estimate-equipment-fee-${lineUuid}`} label="Delivery/Fuel" value={payload.delivery_fee} onChange={(value) => set('delivery_fee', value)} disabled={disabled} />
            </div>
        );
    }

    if (section === 'opening_prep') {
        return (
            <div className={openingPrepRowClassName}>
                {takeoffOpenings.length > 0 ? (
                    <div className={wideFieldClassName}>
                    <CreatableSelect
                        id={`estimate-prep-opening-${lineUuid}`}
                        label="Opening/Tag"
                        compact
                        value={selectedOpening?.uuid ?? ''}
                        options={openingOptions}
                        allowCreate={false}
                        placeholder="Select a takeoff opening"
                        disabled={disabled}
                        onChange={(_id, option) => {
                            const opening = takeoffOpenings.find((item) => item.uuid === String(option?.id ?? _id));
                            onChange({
                                ...payload,
                                opening_tag: opening ? openingTag(opening) : '',
                                qty: opening?.quantity || payload.qty,
                            });
                        }}
                    />
                    </div>
                ) : (
                    <Field className={wideFieldClassName} id={`estimate-prep-opening-${lineUuid}`} label="Opening/Tag" value={payload.opening_tag} onChange={(value) => set('opening_tag', value)} disabled={disabled} />
                )}
                <Field className={wideFieldClassName} label="Prep task" value={payload.prep_task} onChange={(value) => set('prep_task', value)} disabled={disabled} />
                <NumberField compact id={`estimate-prep-qty-${lineUuid}`} label="Qty" value={payload.qty} onChange={(value) => set('qty', value)} disabled={disabled} />
                <MoneyField className={wideFieldClassName} id={`estimate-prep-unit-${lineUuid}`} label="Unit cost" value={payload.unit_cost} onChange={(value) => set('unit_cost', value)} disabled={disabled} />
                <NumberField compact id={`estimate-prep-hours-${lineUuid}`} label="Labor hours" value={payload.labor_hours} onChange={(value) => set('labor_hours', value)} disabled={disabled} />
                <MoneyField className={wideFieldClassName} id={`estimate-prep-rate-${lineUuid}`} label="Labor rate" value={payload.labor_rate} onChange={(value) => set('labor_rate', value)} disabled={disabled} />
                <MoneyField className={wideFieldClassName} id={`estimate-prep-material-${lineUuid}`} label="Material cost" value={payload.material_cost} onChange={(value) => set('material_cost', value)} disabled={disabled} />
            </div>
        );
    }

    return (
        <div className={hardwareRowClassName}>
            {takeoffOpenings.length > 0 ? (
                <div className={wideFieldClassName}>
                <CreatableSelect
                    id={`estimate-hardware-opening-${lineUuid}`}
                    label="Opening/Tag"
                    compact
                    value={selectedOpening?.uuid ?? ''}
                    options={openingOptions}
                    allowCreate={false}
                    placeholder="Select a takeoff opening"
                    disabled={disabled}
                    onChange={(_id, option) => {
                        const opening = takeoffOpenings.find((item) => item.uuid === String(option?.id ?? _id));
                        onChange({
                            ...payload,
                            opening_tag: opening ? openingTag(opening) : '',
                            hardware_set: opening?.hardware_set || payload.hardware_set,
                            qty: opening?.quantity || payload.qty,
                            description: payload.description || (opening ? `Install hardware at ${openingTag(opening)}` : ''),
                        });
                    }}
                />
                </div>
            ) : (
                <Field className={wideFieldClassName} id={`estimate-hardware-opening-${lineUuid}`} label="Opening/Tag" value={payload.opening_tag} onChange={(value) => set('opening_tag', value)} disabled={disabled} />
            )}
            <Field className={wideFieldClassName} label="Hardware set" value={payload.hardware_set} onChange={(value) => set('hardware_set', value)} disabled={disabled} />
            <Field className={wideFieldClassName} label="Description" value={payload.description} onChange={(value) => set('description', value)} disabled={disabled} />
            <NumberField compact id={`estimate-hardware-qty-${lineUuid}`} label="Qty" value={payload.qty} onChange={(value) => set('qty', value)} disabled={disabled} />
            <NumberField compact id={`estimate-hardware-time-${lineUuid}`} label="Time per unit" value={payload.time_per_unit} onChange={(value) => set('time_per_unit', value)} disabled={disabled} />
            <SelectField className="w-[8.5rem] shrink-0 xl:w-auto" label="Minutes or hours" value={payload.time_unit || 'minutes'} options={[['minutes', 'Minutes'], ['hours', 'Hours']]} onChange={(value) => set('time_unit', value)} disabled={disabled} />
            <MoneyField className={wideFieldClassName} id={`estimate-hardware-rate-${lineUuid}`} label="Labor rate" value={payload.labor_rate} onChange={(value) => set('labor_rate', value)} disabled={disabled} />
        </div>
    );
}

function Field({
    id,
    label,
    value,
    onChange,
    disabled,
    className,
}: {
    id?: string;
    label: string;
    value: string | undefined;
    onChange: (value: string) => void;
    disabled: boolean;
    className?: string;
}) {
    return (
        <label className={cn('grid min-w-0 gap-1 text-xs', className)}>
            <span className={labelClassName}>{label}</span>
            <TextInput id={id} value={value ?? ''} onChange={(event) => onChange(event.target.value)} disabled={disabled} className={inputClassName} />
        </label>
    );
}

function NumberField({
    id,
    label,
    value,
    suffix,
    onChange,
    disabled,
    compact = false,
}: {
    id: string;
    label: string;
    value: string | undefined;
    suffix?: string;
    onChange: (value: string) => void;
    disabled: boolean;
    compact?: boolean;
}) {
    return (
        <label className={cn('grid min-w-0 gap-1 text-xs', compact && compactFieldClassName)}>
            <span className={labelClassName}>{label}</span>
            <MaskedDecimalInput
                id={id}
                value={value ?? ''}
                suffix={suffix}
                withThousands={!suffix}
                disabled={disabled}
                className={inputClassName}
                selectOnFocus
                onChange={onChange}
            />
        </label>
    );
}

function MoneyField({
    id,
    label,
    value,
    onChange,
    disabled,
    className,
}: {
    id: string;
    label: string;
    value: string | undefined;
    onChange: (value: string) => void;
    disabled: boolean;
    className?: string;
}) {
    return (
        <label className={cn('grid min-w-0 gap-1 text-xs', className)}>
            <span className={labelClassName}>{label}</span>
            <MaskedDecimalInput
                id={id}
                value={value ?? ''}
                prefix="$"
                disabled={disabled}
                className={inputClassName}
                selectOnFocus
                onChange={onChange}
            />
        </label>
    );
}

function SelectField({
    label,
    value,
    options,
    onChange,
    disabled,
    className,
}: {
    label: string;
    value: string;
    options: Array<[string, string]>;
    onChange: (value: string) => void;
    disabled: boolean;
    className?: string;
}) {
    return (
        <label className={cn('grid min-w-0 gap-1 text-xs', className)}>
            <span className={labelClassName}>{label}</span>
            <select
                value={value}
                disabled={disabled}
                onChange={(event) => onChange(event.target.value)}
                className={cn('rounded-md border px-3 text-sm', inputClassName)}
            >
                {options.map(([optionValue, optionLabel]) => (
                    <option key={optionValue} value={optionValue}>{optionLabel}</option>
                ))}
            </select>
        </label>
    );
}

export default memo(ProjectInstallationEstimatesSection);
