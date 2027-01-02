import { inputToDecimal, parseDecimal } from '@/lib/money';

export type EstimateSection = 'labor' | 'equipment' | 'opening_prep' | 'hardware';

export type EstimateLine = {
    uuid: string;
    section: EstimateSection;
    sort_order: number;
    payload: Record<string, string | number | null>;
    subtotal: number;
};

export type EstimateTotals = {
    labor: number;
    equipment: number;
    opening_prep: number;
    hardware: number;
    direct: number;
    contingency: number;
    overhead: number;
    grand: number;
};

export type EstimatePackage = {
    uuid: string;
    name: string;
    status: 'draft' | 'review' | 'final';
    status_label: string;
    notes: string | null;
    contingency_enabled: boolean;
    contingency_percent: number;
    overhead_enabled: boolean;
    overhead_percent: number;
    lines: EstimateLine[];
    totals: EstimateTotals;
};

export const sectionLabels: Record<EstimateSection, string> = {
    labor: 'Labor',
    equipment: 'Equipment',
    opening_prep: 'Existing Opening Preparation',
    hardware: 'Hardware Installation',
};

function num(value: unknown): number {
    return parseDecimal(String(value ?? '')) ?? 0;
}

const numericPayloadKeys = new Set([
    'qty',
    'hours',
    'hourly_rate',
    'burden_percent',
    'duration',
    'rate',
    'delivery_fee',
    'unit_cost',
    'labor_hours',
    'labor_rate',
    'material_cost',
    'time_per_unit',
]);

export function unmaskEstimateNumber(value: string | number | null | undefined): string {
    return inputToDecimal(String(value ?? ''));
}

export function unmaskEstimatePayload(payload: Record<string, string>): Record<string, string> {
    return Object.fromEntries(
        Object.entries(payload).map(([key, value]) => [
            key,
            numericPayloadKeys.has(key) ? unmaskEstimateNumber(value) : value,
        ]),
    );
}

function money(value: number): number {
    return Math.round(value * 100) / 100;
}

export function lineSubtotal(section: EstimateSection, payload: Record<string, unknown>): number {
    if (section === 'labor') {
        return money(num(payload.qty) * num(payload.hours) * num(payload.hourly_rate) * (1 + num(payload.burden_percent) / 100));
    }

    if (section === 'equipment') {
        return money(num(payload.qty) * num(payload.duration) * num(payload.rate) + num(payload.delivery_fee));
    }

    if (section === 'opening_prep') {
        const work = num(payload.labor_hours) > 0
            ? num(payload.labor_hours) * num(payload.labor_rate)
            : num(payload.qty) * num(payload.unit_cost);

        return money(work + num(payload.material_cost));
    }

    const hours = payload.time_unit === 'hours' ? num(payload.time_per_unit) : num(payload.time_per_unit) / 60;

    return money(num(payload.qty) * hours * num(payload.labor_rate));
}

export function packageTotals(estimatePackage: EstimatePackage): EstimateTotals {
    const sections = {
        labor: 0,
        equipment: 0,
        opening_prep: 0,
        hardware: 0,
    };

    for (const line of estimatePackage.lines) {
        sections[line.section] += lineSubtotal(line.section, line.payload);
    }

    const labor = money(sections.labor);
    const equipment = money(sections.equipment);
    const openingPrep = money(sections.opening_prep);
    const hardware = money(sections.hardware);
    const direct = money(labor + equipment + openingPrep + hardware);
    const contingency = estimatePackage.contingency_enabled
        ? money(direct * (num(estimatePackage.contingency_percent) / 100))
        : 0;
    const overhead = estimatePackage.overhead_enabled
        ? money((direct + contingency) * (num(estimatePackage.overhead_percent) / 100))
        : 0;

    return {
        labor,
        equipment,
        opening_prep: openingPrep,
        hardware,
        direct,
        contingency,
        overhead,
        grand: money(direct + contingency + overhead),
    };
}

export function emptyPayload(section: EstimateSection): Record<string, string | number> {
    if (section === 'labor') {
        return { role: '', rate_type: 'hourly', custom_rate_type: '', qty: 1, hours: 8, hourly_rate: 0, burden_percent: 0 };
    }

    if (section === 'equipment') {
        return { item: '', qty: 1, duration: 1, duration_unit: 'days', rate: 0, delivery_fee: 0 };
    }

    if (section === 'opening_prep') {
        return { opening_tag: '', prep_task: '', qty: 1, unit_cost: 0, labor_hours: 0, labor_rate: 0, material_cost: 0 };
    }

    return { opening_tag: '', hardware_set: '', description: '', qty: 1, time_per_unit: 30, time_unit: 'minutes', labor_rate: 0 };
}

export function laborRateTypeLabel(rateType: string, customRateType?: string | null): string {
    if (rateType === 'custom') {
        return customRateType?.trim() || 'Custom';
    }

    return rateType
        .split('_')
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ');
}

export function laborQuantityLabel(rateType: string): string {
    if (rateType === 'half_day') {
        return 'Half days';
    }

    if (rateType === 'daily' || rateType === 'union' || rateType === 'day_off') {
        return 'Days';
    }

    return 'Hours';
}

function laborHoursPerUnit(rateType: string): number {
    if (rateType === 'half_day') {
        return 4;
    }

    if (rateType === 'daily' || rateType === 'union' || rateType === 'day_off') {
        return 8;
    }

    return 1;
}

export function convertLaborQuantity(value: unknown, fromRateType: string, toRateType: string): string {
    const amount = num(value);
    const hours = amount * laborHoursPerUnit(fromRateType || 'hourly');
    const converted = hours / laborHoursPerUnit(toRateType || 'hourly');

    return String(Math.round(converted * 100) / 100);
}

export function lineTitle(line: EstimateLine): string {
    const payload = line.payload;

    return String(payload.role || payload.item || payload.prep_task || payload.description || payload.opening_tag || 'Line item');
}
