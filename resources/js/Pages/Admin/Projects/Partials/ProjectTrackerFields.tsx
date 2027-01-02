import DateMaskInput from '@/Components/DateMaskInput';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { FormAddButton, FormSectionHeading, formRemoveButtonClassName } from '@/Components/ContactDirectory/FormSection';
import { projectSectionScrollClass } from '@/lib/projectSectionNav';
import { cn } from '@/lib/utils';
import { BanknoteIcon, ClipboardListIcon, LinkIcon, NotebookPenIcon } from 'lucide-react';
import type { ProjectFormData, ProjectOptions } from '../types';

type Props = {
    data: ProjectFormData;
    setData: (key: keyof ProjectFormData, value: ProjectFormData[keyof ProjectFormData]) => void;
    options: ProjectOptions;
    canViewPrices: boolean;
    inputClassName: string;
    labelClassName: string;
};

const blankCost = () => ({
    id: '',
    cost_category: 'material',
    description: '',
    amount: '',
    vendor_company_id: '',
    is_active: true,
});

const blankMilestone = () => ({
    id: '',
    direction: 'receivable',
    label: '',
    percentage: '',
    amount: '',
    expected_date: '',
    paid_at: '',
});

const blankReference = () => ({
    id: '',
    reference_type: 'other',
    label: '',
    url_or_path: '',
});

export default function ProjectTrackerFields({
    data,
    setData,
    options,
    canViewPrices,
    inputClassName,
    labelClassName,
}: Props) {
    const updateRow = <K extends 'cost_items' | 'payment_milestones' | 'references'>(
        key: K,
        index: number,
        field: string,
        value: string | boolean,
    ) => {
        const rows = [...(data[key] ?? [])];
        rows[index] = { ...rows[index], [field]: value };
        setData(key, rows as ProjectFormData[K]);
    };

    return (
        <div className="flex flex-col gap-4">
            <section id="pipeline" className={cn('grid min-w-0 gap-4 rounded-lg border border-sky-200 bg-sky-50/70 p-4 dark:border-sky-900 dark:bg-sky-950/30 md:grid-cols-2 xl:grid-cols-4', projectSectionScrollClass)}>
                <div className="md:col-span-2 xl:col-span-4">
                    <FormSectionHeading icon={ClipboardListIcon} title="Pipeline & Award" description="Job code, award status, probability, and follow-up for this project." />
                </div>
                <label className="grid gap-2">
                    <InputLabel value="Job code" className={labelClassName} />
                    <TextInput value={data.job_code} className={inputClassName} onChange={(event) => setData('job_code', event.target.value)} />
                </label>
                <label className="grid gap-2">
                    <InputLabel value="Award status" className={labelClassName} />
                    <select value={data.award_status} className={`${inputClassName} rounded-md border px-3`} onChange={(event) => setData('award_status', event.target.value)}>
                        <option value="pending">Pending</option>
                        <option value="not_awarded">Not awarded</option>
                        <option value="awarded_po">Awarded / PO</option>
                        <option value="closed_lost">Closed lost</option>
                        <option value="on_hold">On hold</option>
                    </select>
                </label>
                <label className="grid gap-2">
                    <InputLabel value="Probability %" className={labelClassName} />
                    <TextInput value={data.probability} className={inputClassName} inputMode="numeric" onChange={(event) => setData('probability', event.target.value)} />
                </label>
                <label className="flex items-center gap-2 pt-7 text-sm">
                    <input type="checkbox" checked={data.include_in_pipeline} onChange={(event) => setData('include_in_pipeline', event.target.checked)} />
                    Include in pipeline
                </label>
                <label className="grid gap-2">
                    <InputLabel value="Bid / quote date" className={labelClassName} />
                    <DateMaskInput value={data.bid_quote_date} onValueChange={(value) => setData('bid_quote_date', value)} />
                </label>
                <label className="grid gap-2">
                    <InputLabel value="Next follow-up" className={labelClassName} />
                    <DateMaskInput value={data.next_follow_up_date} onValueChange={(value) => setData('next_follow_up_date', value)} />
                </label>
                <label className="grid gap-2">
                    <InputLabel value="Bonding required" className={labelClassName} />
                    <select value={data.bonding_required} className={`${inputClassName} rounded-md border px-3`} onChange={(event) => setData('bonding_required', event.target.value)}>
                        <option value="tbd">TBD</option>
                        <option value="yes">Yes</option>
                        <option value="no">No</option>
                    </select>
                </label>
                <label className="grid gap-2">
                    <InputLabel value="Assembly count" className={labelClassName} />
                    <TextInput value={data.assembly_count} className={inputClassName} inputMode="numeric" onChange={(event) => setData('assembly_count', event.target.value)} />
                </label>
                <label className="grid gap-2 md:col-span-2 xl:col-span-4">
                    <InputLabel value="Scope summary" className={labelClassName} />
                    <textarea value={data.scope_summary} className={`${inputClassName} min-h-24 rounded-md border px-3 py-2`} onChange={(event) => setData('scope_summary', event.target.value)} />
                </label>
                <label className="grid gap-2 md:col-span-2 xl:col-span-4">
                    <InputLabel value="Next step" className={labelClassName} />
                    <textarea value={data.next_step} className={`${inputClassName} min-h-20 rounded-md border px-3 py-2`} onChange={(event) => setData('next_step', event.target.value)} />
                </label>
            </section>

            {canViewPrices ? (
                <section id="pricing-class" data-add-scope="" className={cn('grid gap-4 rounded-lg border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-900 dark:bg-amber-950/30', projectSectionScrollClass)}>
                    <FormSectionHeading icon={BanknoteIcon} title="Pricing Class & Cost Items" description="Direct costs stay as separate lines. Totals are calculated from the active rows." />
                    <div className="flex flex-wrap gap-2">
                        {(data.flags ?? []).map((flag) => (
                            <span key={flag} className="rounded-full bg-amber-200 px-2.5 py-1 text-xs font-semibold text-amber-950 dark:bg-amber-900 dark:text-amber-100">{flag}</span>
                        ))}
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <p className="rounded-md border border-border bg-background px-3 py-2 text-sm">Total Direct Cost: {data.est_total_direct_cost || '0.00'}</p>
                        <p className="rounded-md border border-border bg-background px-3 py-2 text-sm">Gross Profit: {data.est_gross_profit || '—'}</p>
                        <p className="rounded-md border border-border bg-background px-3 py-2 text-sm">Gross Margin %: {data.est_gross_margin_pct || '—'}</p>
                        <p className="rounded-md border border-border bg-background px-3 py-2 text-sm">Deposit Required: {data.deposit_required_amount || '—'}</p>
                    </div>
                    <label className="grid max-w-sm gap-2">
                        <InputLabel value="Pricing class" className={labelClassName} />
                        <select value={data.pricing_class_id} className={`${inputClassName} rounded-md border px-3`} onChange={(event) => setData('pricing_class_id', event.target.value)}>
                            <option value="">Select a pricing class</option>
                            {(options.pricingClasses ?? []).map((item) => (
                                <option key={item.id} value={String(item.id)}>{item.name}</option>
                            ))}
                        </select>
                    </label>
                    <label className="grid max-w-sm gap-2">
                        <InputLabel value="Customer deposit %" className={labelClassName} />
                        <TextInput value={data.customer_deposit_pct} className={inputClassName} onChange={(event) => setData('customer_deposit_pct', event.target.value)} />
                    </label>
                    <div data-add-list="" className="grid gap-3">
                    {(data.cost_items ?? []).map((item, index) => (
                        <div key={`${item.id}-${index}`} data-add-row="" className="grid min-w-0 gap-3 rounded-lg border border-border p-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                            <select value={item.cost_category} className={`${inputClassName} rounded-md border px-3`} onChange={(event) => updateRow('cost_items', index, 'cost_category', event.target.value)}>
                                <option value="material">Material</option>
                                <option value="freight_handling">Freight / handling</option>
                                <option value="labor_burden">Labor / burden</option>
                                <option value="other_direct">Other direct</option>
                                <option value="contingency">Contingency</option>
                            </select>
                            <TextInput value={item.description} placeholder="Description" className={inputClassName} onChange={(event) => updateRow('cost_items', index, 'description', event.target.value)} />
                            <TextInput value={item.amount} placeholder="Amount" className={inputClassName} onChange={(event) => updateRow('cost_items', index, 'amount', event.target.value)} />
                            <select value={item.vendor_company_id} className={`${inputClassName} rounded-md border px-3`} onChange={(event) => updateRow('cost_items', index, 'vendor_company_id', event.target.value)}>
                                <option value="">Vendor</option>
                                {(options.vendorCompanies ?? []).map((company) => (
                                    <option key={company.id} value={String(company.id)}>{company.name}</option>
                                ))}
                            </select>
                            <div className="flex items-center justify-between gap-2">
                                <label className="flex items-center gap-2 text-sm">
                                    <input type="checkbox" checked={item.is_active} onChange={(event) => updateRow('cost_items', index, 'is_active', event.target.checked)} />
                                    Active
                                </label>
                                <button type="button" className={formRemoveButtonClassName} onClick={() => setData('cost_items', data.cost_items.filter((_, row) => row !== index))}>Remove</button>
                            </div>
                        </div>
                    ))}
                    </div>
                    <FormAddButton onClick={() => setData('cost_items', [...data.cost_items, blankCost()])}>Add cost item</FormAddButton>
                </section>
            ) : null}

            {canViewPrices ? (
                <section id="payment-milestones" data-add-scope="" className={cn('grid gap-4 rounded-lg border border-border p-4', projectSectionScrollClass)}>
                    <FormSectionHeading icon={BanknoteIcon} title="Payment Milestones" description="Receivable and payable dates for deposits, draws, and supplier releases." />
                    <label className="grid gap-2">
                        <InputLabel value="Payment / billing plan" className={labelClassName} />
                        <textarea value={data.payment_billing_plan} className={`${inputClassName} min-h-20 rounded-md border px-3 py-2`} onChange={(event) => setData('payment_billing_plan', event.target.value)} />
                    </label>
                    <div data-add-list="" className="grid gap-3">
                    {(data.payment_milestones ?? []).map((item, index) => (
                        <div key={`${item.id}-${index}`} data-add-row="" className="grid min-w-0 gap-3 rounded-lg border border-border p-3 sm:grid-cols-2 lg:grid-cols-3">
                            <select value={item.direction} className={`${inputClassName} rounded-md border px-3`} onChange={(event) => updateRow('payment_milestones', index, 'direction', event.target.value)}>
                                <option value="receivable">Receivable</option>
                                <option value="payable">Payable</option>
                            </select>
                            <TextInput value={item.label} placeholder="Deposit" className={inputClassName} onChange={(event) => updateRow('payment_milestones', index, 'label', event.target.value)} />
                            <TextInput value={item.percentage} placeholder="%" className={inputClassName} onChange={(event) => updateRow('payment_milestones', index, 'percentage', event.target.value)} />
                            <TextInput value={item.amount} placeholder="Amount" className={inputClassName} onChange={(event) => updateRow('payment_milestones', index, 'amount', event.target.value)} />
                            <DateMaskInput value={item.expected_date} onValueChange={(value) => updateRow('payment_milestones', index, 'expected_date', value)} />
                            <button type="button" className={formRemoveButtonClassName} onClick={() => setData('payment_milestones', data.payment_milestones.filter((_, row) => row !== index))}>Remove</button>
                        </div>
                    ))}
                    </div>
                    <FormAddButton onClick={() => setData('payment_milestones', [...data.payment_milestones, blankMilestone()])}>Add milestone</FormAddButton>
                </section>
            ) : null}

            <section id="lead-time" className={cn('grid min-w-0 gap-4 rounded-lg border border-border p-4 sm:grid-cols-2 lg:grid-cols-3', projectSectionScrollClass)}>
                <div className="md:col-span-3">
                    <FormSectionHeading icon={ClipboardListIcon} title="Lead Time" description="Minimum and maximum weeks, plus any lead-time notes." />
                </div>
                <label className="grid gap-2">
                    <InputLabel value="Weeks min" className={labelClassName} />
                    <TextInput value={data.lead_time_weeks_min} className={inputClassName} onChange={(event) => setData('lead_time_weeks_min', event.target.value)} />
                </label>
                <label className="grid gap-2">
                    <InputLabel value="Weeks max" className={labelClassName} />
                    <TextInput value={data.lead_time_weeks_max} className={inputClassName} onChange={(event) => setData('lead_time_weeks_max', event.target.value)} />
                </label>
                <label className="grid gap-2">
                    <InputLabel value="Lead time notes" className={labelClassName} />
                    <TextInput value={data.lead_time_notes} className={inputClassName} onChange={(event) => setData('lead_time_notes', event.target.value)} />
                </label>
            </section>

            <section id="references" data-add-scope="" className={cn('grid gap-4 rounded-lg border border-border p-4', projectSectionScrollClass)}>
                <FormSectionHeading icon={LinkIcon} title="References" description="Email threads, quote PDFs, drawings, and addenda stay as separate rows." />
                <div data-add-list="" className="grid gap-3">
                {(data.references ?? []).map((item, index) => (
                    <div key={`${item.id}-${index}`} data-add-row="" className="grid min-w-0 gap-3 rounded-lg border border-border p-3 sm:grid-cols-2 lg:grid-cols-[10rem_minmax(0,1fr)_minmax(0,1.4fr)_auto]">
                        <select value={item.reference_type} className={`${inputClassName} rounded-md border px-3`} onChange={(event) => updateRow('references', index, 'reference_type', event.target.value)}>
                            <option value="email_thread">Email thread</option>
                            <option value="quote_pdf">Quote PDF</option>
                            <option value="drawing">Drawing</option>
                            <option value="addendum">Addendum</option>
                            <option value="other">Other</option>
                        </select>
                        <TextInput value={item.label} placeholder="Label" className={inputClassName} onChange={(event) => updateRow('references', index, 'label', event.target.value)} />
                        <TextInput value={item.url_or_path} placeholder="URL or path" className={inputClassName} onChange={(event) => updateRow('references', index, 'url_or_path', event.target.value)} />
                        <button type="button" className={formRemoveButtonClassName} onClick={() => setData('references', data.references.filter((_, row) => row !== index))}>Remove</button>
                    </div>
                ))}
                </div>
                <FormAddButton onClick={() => setData('references', [...data.references, blankReference()])}>Add reference</FormAddButton>
            </section>

            <section id="status-updates" className={cn('grid gap-4 rounded-lg border border-border p-4', projectSectionScrollClass)}>
                <FormSectionHeading icon={NotebookPenIcon} title="Status Updates" description="Each update is saved as its own dated row." />
                <div className="grid min-w-0 gap-3 sm:grid-cols-[12rem_minmax(0,1fr)]">
                    <select value={data.status_update_type} className={`${inputClassName} rounded-md border px-3`} onChange={(event) => setData('status_update_type', event.target.value)}>
                        <option value="note">Note</option>
                        <option value="status_change">Status change</option>
                        <option value="follow_up">Follow-up</option>
                        <option value="pricing">Pricing</option>
                    </select>
                    <TextInput value={data.status_update_body} placeholder="Add a status update" className={inputClassName} onChange={(event) => setData('status_update_body', event.target.value)} />
                </div>
                <ol className="grid gap-2">
                    {(data.status_updates ?? []).map((update) => (
                        <li key={update.id} className="rounded-md border border-border px-3 py-2 text-sm">
                            <p className="font-medium">{update.user_name || 'Staff'} · {update.update_type} · {update.recorded_at}</p>
                            <p className="mt-1 whitespace-pre-wrap text-muted-foreground">{update.body}</p>
                        </li>
                    ))}
                </ol>
            </section>
        </div>
    );
}
