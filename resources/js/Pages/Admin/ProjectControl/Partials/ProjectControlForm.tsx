import AddressAutocomplete from '@/Components/AddressAutocomplete';
import FormActionFab from '@/Components/FormActionFab';
import CreatableSelect, { type CreatableOption } from '@/Components/CreatableSelect';
import InputError from '@/Components/InputError';
import MaskedDecimalInput from '@/Components/MaskedDecimalInput';
import RichTextEditor from '@/Components/RichTextEditor';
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
import { Button } from '@/Components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { BellIcon, CheckIcon, MailIcon, PencilIcon, PlusIcon, RulerIcon, Trash2Icon } from 'lucide-react';
import { FormEvent, ReactNode, useEffect, useState } from 'react';
import ReminderCards, { displayReminderWhen, type ScheduledReminder } from './ReminderCards';
import { emailTyping, isEmailAddress, reminderEmails, type ReminderPerson } from './ReminderDialog';

export type BidDraft = {
    name: string;
    quoted_on: string;
    amount: string;
    standing: string;
    count_rule: string;
    document: string;
    notes: string;
};

export type OpeningDraft = {
    id?: number | null;
    category: string;
    category_id: string;
    description: string;
    mark: string;
    size: string;
    quantity: string;
    requirement: string;
    procurement_status: string;
    procurement_status_id: string;
    supplier: string;
    unit_sell: string;
    hardware: string;
    additional_needed: string;
    notes: string;
};

export type ProcurementDraft = {
    assembly: string;
    quantity: string;
    manufacturer: string;
    quote_number: string;
    quoted_on: string;
    supplier_cost: string;
    order_status: string;
    order_status_id: string;
    po_number: string;
    lead_time: string;
    lead_time_id: string;
    next_action: string;
};

export type ControlDraft = {
    uuid?: string;
    job_code: string;
    name: string;
    customer: string;
    location: string;
    bid_date: string;
    current_value: string;
    pipeline_status: string;
    status_note: string;
    award_status: string;
    award_status_id: string;
    probability: string;
    probability_id: string;
    scope_summary: string;
    assembly_count: string;
    pricing_class: string;
    pricing_class_id: string;
    material_cost: string;
    freight_cost: string;
    labor_cost: string;
    other_cost: string;
    deposit_percent: string;
    bid_due_date: string;
    next_follow_up_date: string;
    material_payment_date: string;
    customer_payment_date: string;
    lead_time: string;
    lead_time_id: string;
    bonding_required: string;
    bonding_option_id: string;
    payment_plan: string;
    cash_flag: string;
    cash_flag_id: string;
    next_step: string;
    bid_document: string;
    counts_in_demonstrated: boolean;
    remind_at: string;
    reminder_note: string;
    notify_popup: boolean;
    notify_email: boolean;
    reminder_email: string;
    reminder_user_ids: number[];
    bids: BidDraft[];
    openings: OpeningDraft[];
    procurements: ProcurementDraft[];
};

export type ConnectedTakeoff = {
    title: string;
    url: string;
    openings: number;
};

export type ControlTerms = {
    awardStatuses: CreatableOption[];
    pricingClasses: CreatableOption[];
    bondingOptions: CreatableOption[];
    probabilities: CreatableOption[];
    cashFlags: CreatableOption[];
    leadTimes: CreatableOption[];
    openingCategories: CreatableOption[];
    procurementStatuses: CreatableOption[];
    orderStatuses: CreatableOption[];
};

const fieldClass =
    'h-11 w-full rounded-md border border-border bg-background px-3 text-base text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring sm:text-sm dark:[color-scheme:dark]';

const reminderInputClass =
    'h-8 w-full rounded-md border border-border bg-background px-3 py-1 text-sm leading-none text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring dark:[color-scheme:dark]';

const blankBid = (): BidDraft => ({
    name: '',
    quoted_on: '',
    amount: '',
    standing: 'current',
    count_rule: '',
    document: '',
    notes: '',
});

const blankOpening = (): OpeningDraft => ({
    id: null,
    category: '',
    category_id: '',
    description: '',
    mark: '',
    size: '',
    quantity: '',
    requirement: '',
    procurement_status: '',
    procurement_status_id: '',
    supplier: '',
    unit_sell: '',
    hardware: '',
    additional_needed: '',
    notes: '',
});

const blankProcurement = (): ProcurementDraft => ({
    assembly: '',
    quantity: '',
    manufacturer: '',
    quote_number: '',
    quoted_on: '',
    supplier_cost: '',
    order_status: '',
    order_status_id: '',
    po_number: '',
    lead_time: '',
    lead_time_id: '',
    next_action: '',
});

const amount = (value: string) => {
    if (value.trim() === '') {
        return null;
    }

    const parsed = Number(value);

    return Number.isFinite(parsed) ? parsed : null;
};

const tally = (value: number) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(value);

const displayDate = (value: string) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value.trim());

    return match ? `${match[2]}/${match[3]}/${match[1]}` : value.trim();
};

const cell = (value: string) => {
    const text = value.trim();

    if (text === '') {
        return <span className="text-muted-foreground">—</span>;
    }

    return <span className="line-clamp-2" title={text}>{text}</span>;
};

const bidStandings = [
    { value: 'current', label: 'Current' },
    { value: 'subset', label: 'Subset' },
    { value: 'superseded', label: 'Superseded' },
    { value: 'historical', label: 'Historical' },
];

const standingLabel = (value: string) => bidStandings.find((item) => item.value === value)?.label ?? (value || '—');

const summarizeBids = (bids: BidDraft[]) => {
    const priced = (standing: string | null) => bids.filter((bid) => (standing === null ? bid.standing !== 'current' : bid.standing === standing) && amount(bid.amount) !== null);
    const sum = (rows: BidDraft[]) => rows.reduce((total, bid) => total + (amount(bid.amount) ?? 0), 0);
    const currentRows = priced('current');
    const outsideRows = priced(null);
    const dates = bids.map((bid) => bid.quoted_on).filter((date) => date !== '').sort();

    return {
        count: bids.length,
        current: currentRows.length === 0 ? null : sum(currentRows),
        outside: outsideRows.length === 0 ? null : sum(outsideRows),
        latest: dates.at(-1) ?? '',
    };
};

const summarizeProcurements = (rows: ProcurementDraft[]) => {
    const costRows = rows.filter((row) => amount(row.supplier_cost) !== null);
    const cost = costRows.reduce((total, row) => {
        const unit = amount(row.supplier_cost) ?? 0;
        const qty = amount(row.quantity);

        return total + unit * (qty === null || qty === 0 ? 1 : qty);
    }, 0);

    return {
        count: rows.length,
        quantity: rows.reduce((total, row) => total + (amount(row.quantity) ?? 0), 0),
        cost: costRows.length === 0 ? null : cost,
        unordered: rows.filter((row) => row.po_number.trim() === '').length,
    };
};

const summarizeOpenings = (openings: OpeningDraft[]) => {
    let sell: number | null = null;

    const quantity = openings.reduce((sum, opening) => sum + (amount(opening.quantity) ?? 0), 0);
    openings.forEach((opening) => {
        const unit = amount(opening.unit_sell);

        if (unit === null) {
            return;
        }

        const qty = amount(opening.quantity);
        sell = (sell ?? 0) + unit * (qty === null || qty === 0 ? 1 : qty);
    });

    return {
        count: openings.length,
        quantity,
        categories: new Set(openings.map((opening) => opening.category.trim()).filter((name) => name !== '')).size,
        sell,
    };
};

const money = (value: number | null) => {
    if (value === null) {
        return '—';
    }

    return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(value);
};

type QueuedReminder = {
    remind_at: string;
    note: string;
    user_ids: number[];
    notify_popup: boolean;
    notify_email: boolean;
    reminder_email: string;
};

function isUnorderedStatus(status: string, poNumber = ''): boolean {
    if (poNumber.trim() !== '') {
        return false;
    }

    const text = status.trim().toLowerCase();

    if (text.includes('inactive') || text.includes('closed') || text.includes('lost') || text.includes('building detail')) {
        return false;
    }

    if (/\bnot ordered\b/.test(text)) {
        return true;
    }

    if (text.includes('ordered')) {
        return false;
    }

    return true;
}

const addButtonClass = 'bg-emerald-600 text-white hover:bg-emerald-700';
const takeoffButtonClass = 'bg-sky-600 text-white hover:bg-sky-700';

export default function ProjectControlForm({
    action,
    method,
    control,
    people = [],
    terms,
    connectedTakeoff = null,
    reminders = [],
    children,
}: {
    action: string;
    method: 'post' | 'patch';
    control: ControlDraft;
    people?: ReminderPerson[];
    terms: ControlTerms;
    connectedTakeoff?: ConnectedTakeoff | null;
    reminders?: ScheduledReminder[];
    children?: ReactNode;
}) {
    const userId = usePage().props.auth.user.id;
    const form = useForm<ControlDraft>({
        ...control,
        reminder_user_ids: control.reminder_user_ids?.length ? control.reminder_user_ids : [userId],
    });
    const [confirmingDelete, setConfirmingDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [openingIndex, setOpeningIndex] = useState<number | null>(null);
    const [openingDraft, setOpeningDraft] = useState<OpeningDraft | null>(null);
    const [openingDraftError, setOpeningDraftError] = useState('');
    const [bidIndex, setBidIndex] = useState<number | null>(null);
    const [bidDraft, setBidDraft] = useState<BidDraft | null>(null);
    const [bidDraftError, setBidDraftError] = useState('');
    const [procurementIndex, setProcurementIndex] = useState<number | null>(null);
    const [procurementDraft, setProcurementDraft] = useState<ProcurementDraft | null>(null);
    const [procurementDraftError, setProcurementDraftError] = useState('');
    const [queuedReminders, setQueuedReminders] = useState<QueuedReminder[]>([]);
    const [savingReminder, setSavingReminder] = useState(false);
    const [reminderSaved, setReminderSaved] = useState(false);
    const costs = [form.data.material_cost, form.data.freight_cost, form.data.labor_cost, form.data.other_cost]
        .map(amount)
        .filter((value): value is number => value !== null);
    const direct = costs.length === 0 ? null : costs.reduce((sum, value) => sum + value, 0);
    const current = amount(form.data.current_value) ?? 0;
    const profit = direct === null ? null : current - direct;
    const margin = direct === null || current <= 0 ? null : (profit ?? 0) / current * 100;
    const depositPercent = amount(form.data.deposit_percent);
    const deposit = depositPercent === null || depositPercent <= 0 ? null : current * depositPercent / 100;
    const reminderActive = form.data.remind_at.trim() !== '';
    const emailChoices = people.flatMap((person) => reminderEmails(person).map((email) => ({ person, email })));
    const sender = people.find((person) => person.id === userId);
    const reminderAddress = form.data.reminder_email.trim();
    const emailBlocked = reminderActive && form.data.notify_email && (!isEmailAddress(reminderAddress) || !sender?.mailbox);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => {
            const remindAt = data.remind_at ? new Date(data.remind_at) : null;

            return {
                ...data,
                remind_at: remindAt && !Number.isNaN(remindAt.getTime()) ? remindAt.toISOString() : '',
                reminders: queuedReminders.map((reminder) => ({
                    ...reminder,
                    remind_at: new Date(reminder.remind_at).toISOString(),
                })),
            };
        });

        if (method === 'post') {
            form.post(action);

            return;
        }

        form.patch(action);
    };

    const reminderBlocked = !reminderActive
        || emailBlocked
        || (!form.data.notify_popup && !form.data.notify_email)
        || (form.data.notify_popup && form.data.reminder_user_ids.length === 0)
        || (form.data.notify_email && reminderAddress === '');

    const clearReminderDraft = () => {
        form.setData((data) => ({
            ...data,
            remind_at: '',
            reminder_note: '',
        }));
        form.clearErrors('remind_at', 'reminder_note', 'reminder_user_ids', 'notify_popup', 'notify_email', 'reminder_email');
    };

    const addReminder = () => {
        if (reminderBlocked) {
            return;
        }

        const draft: QueuedReminder = {
            remind_at: form.data.remind_at,
            note: form.data.reminder_note,
            user_ids: form.data.reminder_user_ids,
            notify_popup: form.data.notify_popup,
            notify_email: form.data.notify_email,
            reminder_email: form.data.reminder_email,
        };

        if (!control.uuid) {
            setQueuedReminders((current) => [...current, draft]);
            clearReminderDraft();
            setReminderSaved(true);

            return;
        }

        setSavingReminder(true);
        setReminderSaved(false);
        router.post(route('admin.project-control.reminders.store'), {
            project_control_id: control.uuid,
            remind_at: new Date(draft.remind_at).toISOString(),
            note: draft.note,
            user_ids: draft.user_ids,
            notify_popup: draft.notify_popup,
            notify_email: draft.notify_email,
            reminder_email: draft.reminder_email,
        }, {
            preserveScroll: true,
            preserveState: true,
            only: ['reminders'],
            onSuccess: () => {
                clearReminderDraft();
                setReminderSaved(true);
            },
            onError: (errors) => {
                const fields = {
                    remind_at: errors.remind_at,
                    reminder_note: errors.note,
                    reminder_user_ids: errors.user_ids,
                    notify_popup: errors.notify_popup,
                    notify_email: errors.notify_email,
                    reminder_email: errors.reminder_email,
                } as const;

                (Object.keys(fields) as Array<keyof typeof fields>).forEach((field) => {
                    const message = fields[field];

                    if (message) {
                        form.setError(field, message);
                    }
                });
            },
            onFinish: () => setSavingReminder(false),
        });
    };

    const toggleReminderPerson = (id: number) => {
        const ids = form.data.reminder_user_ids.includes(id)
            ? form.data.reminder_user_ids.filter((item) => item !== id)
            : [...form.data.reminder_user_ids, id];

        form.setData('reminder_user_ids', ids);
    };

    const lineError = (prefix: string, index: number) => {
        const key = Object.keys(form.errors).find((name) => name.startsWith(`${prefix}.${index}.`));

        return key ? form.errors[key as keyof typeof form.errors] : undefined;
    };

    const openOpening = (index: number | null) => {
        setOpeningDraftError('');
        setOpeningIndex(index);
        setOpeningDraft(index === null ? blankOpening() : { ...form.data.openings[index] });
    };

    const closeOpening = () => {
        setOpeningDraft(null);
        setOpeningIndex(null);
        setOpeningDraftError('');
    };

    const saveOpening = () => {
        if (!openingDraft || openingDraft.description.trim() === '') {
            setOpeningDraftError('Enter a description for this opening.');

            return;
        }

        if (openingIndex === null) {
            form.setData('openings', [...form.data.openings, openingDraft]);
        } else {
            updateOpening(form, openingIndex, openingDraft);
        }

        closeOpening();
    };

    const removeOpening = () => {
        if (openingIndex === null) {
            closeOpening();

            return;
        }

        form.setData('openings', form.data.openings.filter((_, item) => item !== openingIndex));
        closeOpening();
    };

    const unorderedProblems = [
        ...form.data.openings.flatMap((opening, index) => {
            if (!isUnorderedStatus(opening.procurement_status)) {
                return [];
            }

            const status = opening.procurement_status.trim() || 'Not set';

            return [{
                kind: 'opening' as const,
                index,
                title: [opening.mark, opening.description].filter((part) => part.trim() !== '').join(' · ') || `Opening ${index + 1}`,
                detail: `Procurement status is ${status}. Set it to ordered, or mark the opening closed.`,
            }];
        }),
        ...form.data.procurements.flatMap((procurement, index) => {
            if (!isUnorderedStatus(procurement.order_status, procurement.po_number)) {
                return [];
            }

            const status = procurement.order_status.trim() || 'Not set';
            const missingPo = procurement.po_number.trim() === '';

            return [{
                kind: 'procurement' as const,
                index,
                title: procurement.assembly.trim() || `Procurement ${index + 1}`,
                detail: missingPo
                    ? `No purchase order. Status is ${status}. Add a PO, or set the status to ordered.`
                    : `Status is ${status}. Set it to ordered, or mark the line closed.`,
            }];
        }),
    ];

    useEffect(() => {
        if (window.location.hash !== '#unordered') {
            return;
        }

        document.getElementById('unordered')?.scrollIntoView({ block: 'start' });
    }, [unorderedProblems.length]);

    const openingTotals = summarizeOpenings(form.data.openings);
    const bidTotals = summarizeBids(form.data.bids);
    const procurementTotals = summarizeProcurements(form.data.procurements);

    const openBid = (index: number | null) => {
        setBidDraftError('');
        setBidIndex(index);
        setBidDraft(index === null ? blankBid() : { ...form.data.bids[index] });
    };

    const closeBid = () => {
        setBidDraft(null);
        setBidIndex(null);
        setBidDraftError('');
    };

    const saveBid = () => {
        if (!bidDraft || bidDraft.name.trim() === '') {
            setBidDraftError('Enter a name for this revision.');

            return;
        }

        if (bidIndex === null) {
            form.setData('bids', [...form.data.bids, bidDraft]);
        } else {
            updateBid(form, bidIndex, bidDraft);
        }

        closeBid();
    };

    const removeBid = () => {
        if (bidIndex === null) {
            closeBid();

            return;
        }

        form.setData('bids', form.data.bids.filter((_, item) => item !== bidIndex));
        closeBid();
    };

    const openProcurement = (index: number | null) => {
        setProcurementDraftError('');
        setProcurementIndex(index);
        setProcurementDraft(index === null ? blankProcurement() : { ...form.data.procurements[index] });
    };

    const closeProcurement = () => {
        setProcurementDraft(null);
        setProcurementIndex(null);
        setProcurementDraftError('');
    };

    const saveProcurement = () => {
        if (!procurementDraft || procurementDraft.assembly.trim() === '') {
            setProcurementDraftError('Enter an assembly for this line.');

            return;
        }

        if (procurementIndex === null) {
            form.setData('procurements', [...form.data.procurements, procurementDraft]);
        } else {
            updateProcurement(form, procurementIndex, procurementDraft);
        }

        closeProcurement();
    };

    const removeProcurement = () => {
        if (procurementIndex === null) {
            closeProcurement();

            return;
        }

        form.setData('procurements', form.data.procurements.filter((_, item) => item !== procurementIndex));
        closeProcurement();
    };

    const removeJob = () => {
        if (!control.uuid) {
            return;
        }

        setDeleting(true);
        router.delete(route('admin.project-control.destroy', control.uuid), {
            onFinish: () => setDeleting(false),
        });
    };

    return (
        <>
        <form id="project-control-form" onSubmit={submit} className="space-y-6 pb-24">
            {unorderedProblems.length > 0 ? (
                <section id="unordered" className="scroll-mt-24 rounded-lg border border-rose-300 bg-rose-50 p-4 dark:border-rose-900 dark:bg-rose-950/40 sm:p-6">
                    <h3 className="text-lg font-semibold text-foreground">Still unordered</h3>
                    <p className="mt-1 text-sm text-muted-foreground">
                        These lines are why this job is on the unordered list. Open one, fix the status or purchase order, then save the job.
                    </p>
                    <ul className="mt-4 space-y-2">
                        {unorderedProblems.map((problem) => (
                            <li key={`${problem.kind}-${problem.index}`} className="flex flex-col gap-3 rounded-lg border border-rose-200 bg-background p-3 sm:flex-row sm:items-center sm:justify-between dark:border-rose-900">
                                <div className="min-w-0">
                                    <p className="text-xs font-semibold uppercase tracking-wide text-rose-700 dark:text-rose-300">
                                        {problem.kind === 'opening' ? 'Opening' : 'Procurement'}
                                    </p>
                                    <p className="break-words font-medium text-foreground">{problem.title}</p>
                                    <p className="break-words text-sm text-muted-foreground">{problem.detail}</p>
                                </div>
                                <Button
                                    type="button"
                                    className="min-h-11 shrink-0 bg-rose-700 text-white hover:bg-rose-800"
                                    onClick={() => (problem.kind === 'opening' ? openOpening(problem.index) : openProcurement(problem.index))}
                                >
                                    <PencilIcon className="h-4 w-4" />
                                    Fix
                                </Button>
                            </li>
                        ))}
                    </ul>
                </section>
            ) : null}
            {children}
            <section className="rounded-lg border border-emerald-200 bg-emerald-50/70 p-4 dark:border-emerald-900 dark:bg-emerald-950/30 sm:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 className="text-lg font-semibold text-foreground">Job</h3>
                        <p className="mt-1 text-sm text-muted-foreground">The current value is the only number that enters the pipeline.</p>
                    </div>
                    <div className="w-full max-w-xs sm:text-right">
                        <Field label="Job number" error={form.errors.job_code}>
                            <input
                                value={form.data.job_code}
                                onChange={(event) => form.setData('job_code', event.target.value)}
                                className={`${fieldClass} sm:text-right`}
                                placeholder="Leave blank for the next J-number"
                            />
                        </Field>
                    </div>
                </div>
                <div className="mt-4 grid gap-4 md:grid-cols-2">
                    <Field label="Project" error={form.errors.name} className="md:col-span-2">
                        <input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} className={fieldClass} />
                    </Field>
                    <Field label="Customer / prime" error={form.errors.customer}>
                        <input value={form.data.customer} onChange={(event) => form.setData('customer', event.target.value)} className={fieldClass} />
                    </Field>
                    <Field label="Location" error={form.errors.location}>
                        <AddressAutocomplete
                            id="job-location"
                            value={form.data.location}
                            className={fieldClass}
                            valueMode="label"
                            placeholder="Street, city, state"
                            onChange={(value) => form.setData('location', value)}
                        />
                    </Field>
                    <Field label="Status" error={form.errors.pipeline_status}>
                        <select value={form.data.pipeline_status} onChange={(event) => form.setData('pipeline_status', event.target.value)} className={fieldClass}>
                            <option value="active">Active</option>
                            <option value="on_hold">On hold</option>
                            <option value="lost">Lost</option>
                        </select>
                    </Field>
                    <TermSelect
                        id="award-status"
                        label="Award / PO"
                        kind="award_status"
                        catalogKey="awardStatuses"
                        value={form.data.award_status_id}
                        options={terms.awardStatuses}
                        error={form.errors.award_status_id || form.errors.award_status}
                        onChange={(id, option) => form.setData({ ...form.data, award_status_id: id, award_status: option?.name ?? '' })}
                    />
                    <Field label="Bid date" error={form.errors.bid_date}>
                        <input type="date" value={form.data.bid_date} onChange={(event) => form.setData('bid_date', event.target.value)} className={fieldClass} />
                    </Field>
                    <TermSelect
                        id="probability"
                        label="Probability"
                        kind="probability"
                        catalogKey="probabilities"
                        value={form.data.probability_id}
                        options={terms.probabilities}
                        error={form.errors.probability_id || form.errors.probability}
                        onChange={(id, option) => form.setData({ ...form.data, probability_id: id, probability: option?.name ?? '' })}
                    />
                    <Field label="Current value" error={form.errors.current_value}>
                        <MaskedDecimalInput id="current_value" value={form.data.current_value} onChange={(value) => form.setData('current_value', value)} prefix="$" className={fieldClass} />
                    </Field>
                    <Field label="Next follow-up" error={form.errors.next_follow_up_date}>
                        <input type="date" value={form.data.next_follow_up_date} onChange={(event) => form.setData('next_follow_up_date', event.target.value)} className={fieldClass} />
                    </Field>
                    <Field label="Next step" error={form.errors.next_step} className="md:col-span-2" asLabel={false}>
                        <RichTextEditor
                            id="next-step"
                            compact
                            showPlaceholders={false}
                            value={form.data.next_step}
                            onChange={(html) => form.setData('next_step', html)}
                            placeholder="What happens next"
                            error={form.errors.next_step}
                        />
                    </Field>
                    <Field label="Status note" error={form.errors.status_note} className="md:col-span-2" asLabel={false}>
                        <RichTextEditor
                            id="status-note"
                            compact
                            showPlaceholders={false}
                            value={form.data.status_note}
                            onChange={(html) => form.setData('status_note', html)}
                            placeholder="Status note"
                            error={form.errors.status_note}
                        />
                    </Field>
                </div>
            </section>

            <section className="rounded-lg border border-sky-200 bg-sky-50/70 p-4 dark:border-sky-900 dark:bg-sky-950/30 sm:p-6">
                <h3 className="text-lg font-semibold text-foreground">Cost, deposit, and cash</h3>
                <p className="mt-1 text-sm text-muted-foreground">
                    Direct cost {money(direct)} · Profit {money(profit)} · Margin {margin === null ? '—' : `${margin.toFixed(2)}%`} · Deposit due {money(deposit)}
                </p>
                <div className="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <MoneyField label="Material / supplier" id="material_cost" value={form.data.material_cost} error={form.errors.material_cost} onChange={(value) => form.setData('material_cost', value)} />
                    <MoneyField label="Freight / handling" id="freight_cost" value={form.data.freight_cost} error={form.errors.freight_cost} onChange={(value) => form.setData('freight_cost', value)} />
                    <MoneyField label="Labor" id="labor_cost" value={form.data.labor_cost} error={form.errors.labor_cost} onChange={(value) => form.setData('labor_cost', value)} />
                    <MoneyField label="Other / contingency" id="other_cost" value={form.data.other_cost} error={form.errors.other_cost} onChange={(value) => form.setData('other_cost', value)} />
                    <Field label="Deposit %" error={form.errors.deposit_percent}>
                        <input value={form.data.deposit_percent} onChange={(event) => form.setData('deposit_percent', event.target.value.replace(/[^0-9.]/g, ''))} inputMode="decimal" className={fieldClass} />
                    </Field>
                    <TermSelect
                        id="pricing-class"
                        label="Pricing class"
                        kind="pricing_class"
                        catalogKey="pricingClasses"
                        value={form.data.pricing_class_id}
                        options={terms.pricingClasses}
                        error={form.errors.pricing_class_id || form.errors.pricing_class}
                        onChange={(id, option) => form.setData({ ...form.data, pricing_class_id: id, pricing_class: option?.name ?? '' })}
                    />
                    <Field label="Bid due" error={form.errors.bid_due_date}>
                        <input type="date" value={form.data.bid_due_date} onChange={(event) => form.setData('bid_due_date', event.target.value)} className={fieldClass} />
                    </Field>
                    <TermSelect
                        id="lead-time"
                        label="Lead time"
                        kind="lead_time"
                        catalogKey="leadTimes"
                        value={form.data.lead_time_id}
                        options={terms.leadTimes}
                        error={form.errors.lead_time_id || form.errors.lead_time}
                        onChange={(id, option) => form.setData({ ...form.data, lead_time_id: id, lead_time: option?.name ?? '' })}
                    />
                    <Field label="Material payment" error={form.errors.material_payment_date}>
                        <input type="date" value={form.data.material_payment_date} onChange={(event) => form.setData('material_payment_date', event.target.value)} className={fieldClass} />
                    </Field>
                    <Field label="Customer payment" error={form.errors.customer_payment_date}>
                        <input type="date" value={form.data.customer_payment_date} onChange={(event) => form.setData('customer_payment_date', event.target.value)} className={fieldClass} />
                    </Field>
                    <TermSelect
                        id="bonding"
                        label="Bonding"
                        kind="bonding"
                        catalogKey="bondingOptions"
                        value={form.data.bonding_option_id}
                        options={terms.bondingOptions}
                        error={form.errors.bonding_option_id || form.errors.bonding_required}
                        onChange={(id, option) => form.setData({ ...form.data, bonding_option_id: id, bonding_required: option?.name ?? '' })}
                    />
                    <TermSelect
                        id="cash-flag"
                        label="Cash flag"
                        kind="cash_flag"
                        catalogKey="cashFlags"
                        value={form.data.cash_flag_id}
                        options={terms.cashFlags}
                        error={form.errors.cash_flag_id || form.errors.cash_flag}
                        onChange={(id, option) => form.setData({ ...form.data, cash_flag_id: id, cash_flag: option?.name ?? '' })}
                    />
                    <Field label="Assemblies" error={form.errors.assembly_count}>
                        <input value={form.data.assembly_count} onChange={(event) => form.setData('assembly_count', event.target.value.replace(/[^0-9]/g, ''))} inputMode="numeric" className={fieldClass} />
                    </Field>
                    <label className="flex items-center gap-2 pt-7 text-sm text-foreground">
                        <input
                            type="checkbox"
                            checked={form.data.counts_in_demonstrated}
                            onChange={(event) => form.setData('counts_in_demonstrated', event.target.checked)}
                            className="h-4 w-4 rounded border-border"
                        />
                        Counts in demonstrated value
                    </label>
                    <Field label="Payment plan" error={form.errors.payment_plan} className="md:col-span-2 xl:col-span-4" asLabel={false}>
                        <RichTextEditor
                            id="payment-plan"
                            compact
                            showPlaceholders={false}
                            value={form.data.payment_plan}
                            onChange={(html) => form.setData('payment_plan', html)}
                            placeholder="Payment plan"
                            error={form.errors.payment_plan}
                        />
                    </Field>
                    <Field label="Scope summary" error={form.errors.scope_summary} className="md:col-span-2 xl:col-span-4" asLabel={false}>
                        <RichTextEditor
                            id="scope-summary"
                            compact
                            showPlaceholders={false}
                            value={form.data.scope_summary}
                            onChange={(html) => form.setData('scope_summary', html)}
                            placeholder="Scope summary"
                            error={form.errors.scope_summary}
                        />
                    </Field>
                    <Field label="Current bid document" error={form.errors.bid_document} className="md:col-span-2 xl:col-span-4">
                        <input value={form.data.bid_document} onChange={(event) => form.setData('bid_document', event.target.value)} className={fieldClass} />
                    </Field>
                </div>
            </section>

            <LineSection
                title="Bid revisions"
                description="Each revision is one row. Click a row to edit it. Mark one revision Current. A subset or superseded bid stays out of the pipeline total."
                className="border-amber-200 bg-amber-50/70 dark:border-amber-900 dark:bg-amber-950/30"
                onAdd={() => openBid(null)}
            >
                <div className="mt-4 grid gap-2 md:hidden">
                    {form.data.bids.length === 0 ? (
                        <p className="rounded-lg border border-amber-200 bg-background p-4 text-sm text-muted-foreground">
                            No revisions yet. Use Add to enter the first one.
                        </p>
                    ) : form.data.bids.map((bid, index) => {
                        const error = lineError('bids', index);

                        return (
                            <button
                                key={`${bid.name}-${index}`}
                                type="button"
                                className={`w-full rounded-lg border bg-background p-3 text-left shadow-sm ${error ? 'border-red-400 bg-red-50 dark:bg-red-950/30' : 'border-amber-200'}`}
                                onClick={() => openBid(index)}
                            >
                                <span className="flex items-start justify-between gap-2">
                                    <span className="min-w-0 break-words font-semibold text-foreground">{cell(bid.name)}</span>
                                    <span className="shrink-0 text-sm font-semibold text-foreground">{amount(bid.amount) === null ? '—' : money(amount(bid.amount))}</span>
                                </span>
                                <span className="mt-2 grid grid-cols-2 gap-2 text-xs text-muted-foreground">
                                    <span>{displayDate(bid.quoted_on)}</span>
                                    <span className="text-right">{standingLabel(bid.standing)}</span>
                                </span>
                                {bid.document ? <span className="mt-2 block break-words text-sm text-muted-foreground">{bid.document}</span> : null}
                                {error ? <span className="mt-2 block text-sm text-destructive">{error}</span> : null}
                            </button>
                        );
                    })}
                </div>
                <div className="mt-4 hidden overflow-x-auto rounded-lg border border-amber-200 bg-background md:block dark:border-amber-900">
                    <table className="w-full min-w-[40rem] border-collapse text-left text-sm">
                        <thead className="bg-amber-100/80 text-xs uppercase tracking-wide text-amber-950 dark:bg-amber-950/60 dark:text-amber-100">
                            <tr>
                                <th className="px-3 py-2 font-medium">Revision</th>
                                <th className="px-3 py-2 text-right font-medium">Date</th>
                                <th className="px-3 py-2 text-right font-medium">Amount</th>
                                <th className="px-3 py-2 font-medium">Standing</th>
                                <th className="px-3 py-2 font-medium">Document</th>
                                <th className="px-3 py-2 font-medium"><span className="sr-only">Edit</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            {form.data.bids.length === 0 ? (
                                <tr>
                                    <td colSpan={6} className="px-3 py-8 text-center text-muted-foreground">
                                        No revisions yet. Use Add to enter the first one.
                                    </td>
                                </tr>
                            ) : form.data.bids.map((bid, index) => {
                                const error = lineError('bids', index);

                                return (
                                    <tr
                                        key={`${bid.name}-${index}`}
                                        className={`cursor-pointer border-t border-border hover:bg-amber-50 dark:hover:bg-amber-950/40 ${error ? 'bg-red-50 dark:bg-red-950/30' : ''}`}
                                        onClick={() => openBid(index)}
                                    >
                                        <td className="max-w-[16rem] px-3 py-3 align-top font-medium text-foreground">{cell(bid.name)}</td>
                                        <td className="whitespace-nowrap px-3 py-3 text-right align-top tabular-nums">{cell(displayDate(bid.quoted_on))}</td>
                                        <td className="whitespace-nowrap px-3 py-3 text-right align-top tabular-nums">{amount(bid.amount) === null ? cell('') : money(amount(bid.amount))}</td>
                                        <td className="whitespace-nowrap px-3 py-3 align-top">{standingLabel(bid.standing)}</td>
                                        <td className="max-w-[14rem] px-3 py-3 align-top">{cell(bid.document)}</td>
                                        <td className="px-3 py-3 align-top">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                aria-label={`Edit revision ${bid.name || index + 1}`}
                                                onClick={(event) => {
                                                    event.stopPropagation();
                                                    openBid(index);
                                                }}
                                            >
                                                <PencilIcon className="h-4 w-4" />
                                                Edit
                                            </Button>
                                            {error ? <InputError message={error} className="mt-1 max-w-40" /> : null}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
                <dl className="mt-4 grid grid-cols-2 rounded-lg border border-amber-200 bg-amber-100/50 px-2 py-3 lg:grid-cols-4 dark:border-amber-900 dark:bg-amber-950/40">
                    <SummaryStat label="Revisions" value={String(bidTotals.count)} tone="amber" />
                    <SummaryStat label="Current" value={money(bidTotals.current)} tone="amber" />
                    <SummaryStat label="Outside the total" value={money(bidTotals.outside)} tone="amber" />
                    <SummaryStat label="Latest date" value={bidTotals.latest ? displayDate(bidTotals.latest) : '—'} tone="amber" />
                </dl>
            </LineSection>

            <LineSection
                title="Openings"
                description="Openings from the connected takeoff are listed in this table. Click a row to edit it."
                className="border-violet-200 bg-violet-50/70 dark:border-violet-900 dark:bg-violet-950/30"
                onAdd={() => openOpening(null)}
            >
                <div className="mt-4 rounded-lg border border-violet-300 bg-white px-3 py-3 text-sm dark:border-violet-800 dark:bg-violet-950/40">
                    {connectedTakeoff ? (
                        <p className="text-foreground">
                            Connected takeoff:{' '}
                            <Link href={connectedTakeoff.url} className="font-semibold text-sky-700 underline dark:text-sky-300">
                                {connectedTakeoff.title}
                            </Link>
                            {' '}· {connectedTakeoff.openings} {connectedTakeoff.openings === 1 ? 'opening' : 'openings'} on that takeoff
                        </p>
                    ) : (
                        <p className="text-muted-foreground">No takeoff is connected to this job yet. Save an opening, then use Takeoff inside the row.</p>
                    )}
                </div>
                <div className="mt-4 grid max-h-[32rem] gap-2 overflow-y-auto md:hidden">
                    {form.data.openings.length === 0 ? (
                        <p className="rounded-lg border border-violet-200 bg-background p-4 text-sm text-muted-foreground">
                            No openings yet. Use Add to enter the first one.
                        </p>
                    ) : form.data.openings.map((opening, index) => {
                        const error = lineError('openings', index);
                        const unordered = isUnorderedStatus(opening.procurement_status);

                        return (
                            <button
                                key={opening.id ?? `new-${index}`}
                                type="button"
                                className={`w-full rounded-lg border bg-background p-3 text-left shadow-sm ${error ? 'border-red-400 bg-red-50 dark:bg-red-950/30' : unordered ? 'border-rose-400 bg-rose-50 dark:bg-rose-950/30' : 'border-violet-200'}`}
                                onClick={() => openOpening(index)}
                            >
                                <span className="flex items-start justify-between gap-2">
                                    <span className="font-semibold text-foreground">{cell(opening.mark)}</span>
                                    <span className="shrink-0 text-sm text-muted-foreground">Qty {cell(opening.quantity)}</span>
                                </span>
                                <span className="mt-1 block break-words text-sm text-foreground">{cell(opening.description)}</span>
                                {unordered ? <span className="mt-2 inline-flex rounded-full bg-rose-700 px-2 py-0.5 text-xs font-medium text-white">Unordered</span> : null}
                                <span className="mt-2 block text-xs text-muted-foreground">
                                    {[opening.size, opening.category, opening.requirement, opening.supplier].filter(Boolean).join(' · ') || 'No additional details'}
                                </span>
                                {error ? <span className="mt-2 block text-sm text-destructive">{error}</span> : null}
                            </button>
                        );
                    })}
                </div>
                <div className="mt-4 hidden max-h-96 overflow-x-auto overflow-y-auto rounded-lg border border-violet-200 bg-background md:block dark:border-violet-900">
                    <table className="w-full min-w-[44rem] border-collapse text-left text-sm">
                        <thead className="sticky top-0 z-10 bg-violet-100/80 text-xs uppercase tracking-wide text-violet-950 dark:bg-violet-950/60 dark:text-violet-100">
                            <tr>
                                <th className="px-3 py-2 font-medium">Mark</th>
                                <th className="px-3 py-2 font-medium">Description</th>
                                <th className="px-3 py-2 font-medium">Size</th>
                                <th className="px-3 py-2 text-right font-medium">Qty</th>
                                <th className="px-3 py-2 font-medium">Category</th>
                                <th className="px-3 py-2 font-medium">Requirement</th>
                                <th className="px-3 py-2 font-medium">Supplier</th>
                                <th className="px-3 py-2 font-medium"><span className="sr-only">Edit</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            {form.data.openings.length === 0 ? (
                                <tr>
                                    <td colSpan={8} className="px-3 py-8 text-center text-muted-foreground">
                                        No openings yet. Use Add to enter the first one.
                                    </td>
                                </tr>
                            ) : form.data.openings.map((opening, index) => {
                                const error = lineError('openings', index);
                                const unordered = isUnorderedStatus(opening.procurement_status);

                                return (
                                    <tr
                                        key={opening.id ?? `new-${index}`}
                                        className={`cursor-pointer border-t border-border hover:bg-violet-50 dark:hover:bg-violet-950/40 ${error ? 'bg-red-50 dark:bg-red-950/30' : unordered ? 'bg-rose-50 dark:bg-rose-950/30' : ''}`}
                                        onClick={() => openOpening(index)}
                                    >
                                        <td className="max-w-[7rem] px-3 py-3 align-top font-medium text-foreground">{cell(opening.mark)}</td>
                                        <td className="max-w-[16rem] px-3 py-3 align-top text-foreground">
                                            {cell(opening.description)}
                                            {unordered ? <span className="mt-1 inline-flex rounded-full bg-rose-700 px-2 py-0.5 text-xs font-medium text-white">Unordered</span> : null}
                                        </td>
                                        <td className="whitespace-nowrap px-3 py-3 align-top">{cell(opening.size)}</td>
                                        <td className="whitespace-nowrap px-3 py-3 text-right align-top tabular-nums">{cell(opening.quantity)}</td>
                                        <td className="max-w-[10rem] px-3 py-3 align-top">{cell(opening.category)}</td>
                                        <td className="max-w-[12rem] px-3 py-3 align-top">{cell(opening.requirement)}</td>
                                        <td className="max-w-[10rem] px-3 py-3 align-top">{cell(opening.supplier)}</td>
                                        <td className="px-3 py-3 align-top">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                aria-label={`Edit opening ${opening.mark || index + 1}`}
                                                onClick={(event) => {
                                                    event.stopPropagation();
                                                    openOpening(index);
                                                }}
                                            >
                                                <PencilIcon className="h-4 w-4" />
                                                Edit
                                            </Button>
                                            {error ? <InputError message={error} className="mt-1 max-w-40" /> : null}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
                <dl className="mt-4 grid grid-cols-2 rounded-lg border border-violet-200 bg-violet-100/50 px-2 py-3 lg:grid-cols-4 dark:border-violet-900 dark:bg-violet-950/40">
                    <SummaryStat label="Openings" value={String(openingTotals.count)} />
                    <SummaryStat label="Total quantity" value={tally(openingTotals.quantity)} />
                    <SummaryStat label="Categories" value={String(openingTotals.categories)} />
                    <SummaryStat label="Extended sell" value={openingTotals.sell === null ? '—' : money(openingTotals.sell)} />
                </dl>
            </LineSection>

            <LineSection
                title="Procurement"
                description="Each supplier line is one row. Click a row to edit it. A line with no PO stays on the unordered list."
                className="border-orange-200 bg-orange-50/70 dark:border-orange-900 dark:bg-orange-950/30"
                onAdd={() => openProcurement(null)}
            >
                <div className="mt-4 grid gap-2 md:hidden">
                    {form.data.procurements.length === 0 ? (
                        <p className="rounded-lg border border-orange-200 bg-background p-4 text-sm text-muted-foreground">
                            No procurement lines yet. Use Add to enter the first one.
                        </p>
                    ) : form.data.procurements.map((procurement, index) => {
                        const error = lineError('procurements', index);
                        const unordered = isUnorderedStatus(procurement.order_status, procurement.po_number);

                        return (
                            <button
                                key={`${procurement.assembly}-${index}`}
                                type="button"
                                className={`w-full rounded-lg border bg-background p-3 text-left shadow-sm ${error ? 'border-red-400 bg-red-50 dark:bg-red-950/30' : unordered ? 'border-rose-400 bg-rose-50 dark:bg-rose-950/30' : 'border-orange-200'}`}
                                onClick={() => openProcurement(index)}
                            >
                                <span className="flex items-start justify-between gap-2">
                                    <span className="min-w-0 break-words font-semibold text-foreground">{cell(procurement.assembly)}</span>
                                    <span className="shrink-0 text-sm font-semibold text-foreground">
                                        {amount(procurement.supplier_cost) === null ? '—' : money(amount(procurement.supplier_cost))}
                                    </span>
                                </span>
                                <span className="mt-2 grid grid-cols-2 gap-2 text-xs text-muted-foreground">
                                    <span>Qty {cell(procurement.quantity)}</span>
                                    <span className="text-right">{cell(procurement.order_status)}</span>
                                </span>
                                <span className="mt-2 block break-words text-sm text-muted-foreground">
                                    {[procurement.manufacturer, procurement.po_number ? `PO ${procurement.po_number}` : ''].filter(Boolean).join(' · ') || 'No additional details'}
                                </span>
                                {unordered ? <span className="mt-2 inline-flex rounded-full bg-rose-700 px-2 py-0.5 text-xs font-medium text-white">Unordered</span> : null}
                                {error ? <span className="mt-2 block text-sm text-destructive">{error}</span> : null}
                            </button>
                        );
                    })}
                </div>
                <div className="mt-4 hidden overflow-x-auto rounded-lg border border-orange-200 bg-background md:block dark:border-orange-900">
                    <table className="w-full min-w-[44rem] border-collapse text-left text-sm">
                        <thead className="bg-orange-100/80 text-xs uppercase tracking-wide text-orange-950 dark:bg-orange-950/60 dark:text-orange-100">
                            <tr>
                                <th className="px-3 py-2 font-medium">Assembly</th>
                                <th className="px-3 py-2 text-right font-medium">Qty</th>
                                <th className="px-3 py-2 font-medium">Manufacturer</th>
                                <th className="px-3 py-2 text-right font-medium">Supplier cost</th>
                                <th className="px-3 py-2 font-medium">Status</th>
                                <th className="px-3 py-2 font-medium">PO</th>
                                <th className="px-3 py-2 font-medium"><span className="sr-only">Edit</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            {form.data.procurements.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="px-3 py-8 text-center text-muted-foreground">
                                        No procurement lines yet. Use Add to enter the first one.
                                    </td>
                                </tr>
                            ) : form.data.procurements.map((procurement, index) => {
                                const error = lineError('procurements', index);
                                const unordered = isUnorderedStatus(procurement.order_status, procurement.po_number);

                                return (
                                    <tr
                                        key={`${procurement.assembly}-${index}`}
                                        className={`cursor-pointer border-t border-border hover:bg-orange-50 dark:hover:bg-orange-950/40 ${error ? 'bg-red-50 dark:bg-red-950/30' : unordered ? 'bg-rose-50 dark:bg-rose-950/30' : ''}`}
                                        onClick={() => openProcurement(index)}
                                    >
                                        <td className="max-w-[16rem] px-3 py-3 align-top font-medium text-foreground">
                                            {cell(procurement.assembly)}
                                            {unordered ? <span className="mt-1 block w-fit rounded-full bg-rose-700 px-2 py-0.5 text-xs font-medium text-white">Unordered</span> : null}
                                        </td>
                                        <td className="whitespace-nowrap px-3 py-3 text-right align-top tabular-nums">{cell(procurement.quantity)}</td>
                                        <td className="max-w-[12rem] px-3 py-3 align-top">{cell(procurement.manufacturer)}</td>
                                        <td className="whitespace-nowrap px-3 py-3 text-right align-top tabular-nums">{amount(procurement.supplier_cost) === null ? cell('') : money(amount(procurement.supplier_cost))}</td>
                                        <td className="max-w-[12rem] px-3 py-3 align-top">{cell(procurement.order_status)}</td>
                                        <td className="whitespace-nowrap px-3 py-3 align-top">{cell(procurement.po_number)}</td>
                                        <td className="px-3 py-3 align-top">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                aria-label={`Edit procurement ${procurement.assembly || index + 1}`}
                                                onClick={(event) => {
                                                    event.stopPropagation();
                                                    openProcurement(index);
                                                }}
                                            >
                                                <PencilIcon className="h-4 w-4" />
                                                Edit
                                            </Button>
                                            {error ? <InputError message={error} className="mt-1 max-w-40" /> : null}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
                <dl className="mt-4 grid grid-cols-2 rounded-lg border border-orange-200 bg-orange-100/50 px-2 py-3 lg:grid-cols-4 dark:border-orange-900 dark:bg-orange-950/40">
                    <SummaryStat label="Lines" value={String(procurementTotals.count)} tone="orange" />
                    <SummaryStat label="Total quantity" value={tally(procurementTotals.quantity)} tone="orange" />
                    <SummaryStat label="Supplier cost" value={money(procurementTotals.cost)} tone="orange" />
                    <SummaryStat label="Without a PO" value={String(procurementTotals.unordered)} tone="orange" />
                </dl>
            </LineSection>

            <section className="rounded-lg border border-rose-200 bg-rose-50/70 p-4 dark:border-rose-900 dark:bg-rose-950/30 sm:p-6">
                <h3 className="text-lg font-semibold text-foreground">Follow-up reminder</h3>
                <p className="mt-1 text-sm text-muted-foreground">
                    {control.uuid
                        ? 'Fill in a reminder and choose Add reminder. It is saved right away, and the form stays open so you can add another.'
                        : 'Fill in a reminder and choose Add reminder. Each one stays in the list and is saved when you save the job.'}
                </p>
                {method === 'patch' ? (
                    <div className="mt-4">
                        <ReminderCards reminders={reminders} />
                    </div>
                ) : null}
                {queuedReminders.length > 0 ? (
                    <ul className="mt-4 space-y-2">
                        {queuedReminders.map((reminder, index) => (
                            <li key={`${reminder.remind_at}-${index}`} className="flex items-start justify-between gap-3 rounded-lg border border-rose-200 bg-background px-3 py-2 dark:border-rose-900">
                                <span className="min-w-0">
                                    <span className="block text-sm font-medium text-foreground">{displayReminderWhen(reminder.remind_at)}</span>
                                    <span className="block break-words text-sm text-muted-foreground">{reminder.note.trim() || 'No note'}</span>
                                </span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setQueuedReminders((current) => current.filter((_, item) => item !== index))}
                                >
                                    Remove
                                </Button>
                            </li>
                        ))}
                    </ul>
                ) : null}
                <div className="mt-4 grid gap-4">
                    <div className="grid sm:grid-cols-12">
                        <Field label="When" error={form.errors.remind_at} className="sm:col-span-3">
                            <input
                                type="datetime-local"
                                value={form.data.remind_at}
                                onChange={(event) => {
                                    setReminderSaved(false);
                                    form.setData('remind_at', event.target.value);
                                }}
                                className={reminderInputClass}
                            />
                        </Field>
                    </div>
                    <Field label="Reminder note" error={form.errors.reminder_note}>
                        <textarea
                            value={form.data.reminder_note}
                            onChange={(event) => form.setData('reminder_note', event.target.value)}
                            rows={3}
                            className={`${reminderInputClass} h-auto min-h-20 py-2 leading-normal`}
                            placeholder="What should they remember?"
                        />
                    </Field>
                    <fieldset>
                        <legend className="text-sm font-medium text-foreground">How should they be notified?</legend>
                        <div className="mt-2 grid items-start gap-2 sm:grid-cols-2">
                            <NotifyChoice
                                pressed={form.data.notify_popup}
                                icon={<BellIcon className="size-4" />}
                                title="Popup in Gateway"
                                detail="Shows while they are signed in."
                                onClick={() => form.setData('notify_popup', !form.data.notify_popup)}
                            />
                            <NotifyChoice
                                pressed={form.data.notify_email}
                                icon={<MailIcon className="size-4" />}
                                title="Personal email"
                                detail="Choose one address or type another. Sent from your Microsoft 365 mailbox."
                                onClick={() => form.setData('notify_email', !form.data.notify_email)}
                            />
                        </div>
                        {form.data.notify_email ? (
                            <div className="mt-2 space-y-2 rounded-xl border border-rose-200 bg-background p-3 dark:border-rose-900">
                                <div className="max-h-40 space-y-2 overflow-auto pl-4">
                                    {emailChoices.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">No personal email is on file.</p>
                                    ) : null}
                                    {emailChoices.map(({ person, email }) => (
                                        <label key={`${person.id}-${email}`} className="flex items-start gap-3 pl-1 text-sm">
                                            <input
                                                type="radio"
                                                name="project-control-reminder-email"
                                                checked={form.data.reminder_email === email}
                                                onChange={() => form.setData('reminder_email', email)}
                                                className="mt-1 h-4 w-4 border-border"
                                            />
                                            <span>
                                                <span className="font-medium text-foreground">{email}</span>
                                                <span className="block text-muted-foreground">{person.name}</span>
                                            </span>
                                        </label>
                                    ))}
                                </div>
                                <div className="pl-5">
                                    <input
                                        type="email"
                                        inputMode="email"
                                        autoComplete="email"
                                        spellCheck={false}
                                        pattern="^[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}$"
                                        value={emailChoices.some((choice) => choice.email === form.data.reminder_email) ? '' : form.data.reminder_email}
                                        onChange={(event) => form.setData('reminder_email', emailTyping(event.target.value))}
                                        className={reminderInputClass}
                                        placeholder="Or type an email"
                                    />
                                    {emailChoices.some((choice) => choice.email === reminderAddress) || reminderAddress === '' || isEmailAddress(reminderAddress) ? null : (
                                        <p className="mt-1 text-sm text-destructive">Enter an email address like name@example.com.</p>
                                    )}
                                </div>
                                <InputError message={form.errors.reminder_email} />
                                {emailBlocked && (emailChoices.some((choice) => choice.email === reminderAddress) || reminderAddress === '' || isEmailAddress(reminderAddress)) ? (
                                    <p className="text-sm text-destructive">
                                        {sender?.mailbox
                                            ? 'Choose an email from the list or type one.'
                                            : 'Your Microsoft 365 mailbox is required to send this email.'}
                                    </p>
                                ) : null}
                            </div>
                        ) : null}
                        <InputError message={form.errors.notify_popup || form.errors.notify_email} className="mt-1" />
                    </fieldset>
                    <fieldset>
                        <legend className="text-sm font-medium text-foreground">Who</legend>
                        <div className="mt-2 max-h-40 space-y-2 overflow-auto rounded-md border border-rose-200 bg-background p-2 dark:border-rose-900">
                            {people.map((person) => (
                                <label key={person.id} className="flex items-start gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={form.data.reminder_user_ids.includes(person.id)}
                                        onChange={() => toggleReminderPerson(person.id)}
                                        className="mt-1 h-4 w-4 rounded border-border"
                                    />
                                    <span>
                                        <span className="font-medium text-foreground">{person.name}</span>
                                        <span className="block text-muted-foreground">
                                            {person.email || 'No personal email'}
                                            {person.mailbox ? ' · Microsoft 365 ready' : ' · No Microsoft 365 mailbox'}
                                        </span>
                                    </span>
                                </label>
                            ))}
                        </div>
                        <InputError message={form.errors.reminder_user_ids} className="mt-1" />
                    </fieldset>
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-end">
                        {reminderSaved ? (
                            <p className="text-sm text-emerald-700 sm:mr-auto dark:text-emerald-300">
                                {control.uuid ? 'Reminder saved. Add another, or keep working on the job.' : 'Reminder added. Add another, then save the job.'}
                            </p>
                        ) : null}
                        <Button
                            type="button"
                            className="min-h-11 bg-sky-600 text-white hover:bg-sky-700"
                            disabled={savingReminder || reminderBlocked}
                            onClick={addReminder}
                        >
                            <PlusIcon className="h-4 w-4" />
                            Add reminder
                        </Button>
                    </div>
                </div>
            </section>

            {control.uuid ? (
                <div>
                    <Button type="button" variant="destructive" onClick={() => setConfirmingDelete(true)}>
                        <Trash2Icon className="h-4 w-4" />
                        Remove job
                    </Button>
                </div>
            ) : null}

            <FormActionFab cancelHref={route('admin.project-control.index')} form="project-control-form" disabled={form.processing || emailBlocked} />
        </form>

            <Dialog open={bidDraft !== null} onOpenChange={(open) => { if (!open) closeBid(); }}>
                <DialogContent className="flex max-h-[calc(100dvh-2rem)] max-w-3xl flex-col gap-0 overflow-hidden p-0 sm:p-0">
                    <DialogHeader className="shrink-0 px-4 pt-4 pr-14 pb-2 sm:px-6 sm:pt-6">
                        <DialogTitle>{bidIndex === null ? 'Add revision' : `Revision ${bidDraft?.name || bidIndex + 1}`}</DialogTitle>
                        <DialogDescription>
                            Name, amount, and standing for this bid revision. Save the job afterward to keep the change.
                        </DialogDescription>
                    </DialogHeader>
                    {bidDraft ? (
                        <div className="grid min-h-0 flex-1 gap-3 overflow-y-auto px-4 py-3 sm:grid-cols-2 sm:px-6">
                            <Field label="Revision" error={bidDraftError} className="sm:col-span-2">
                                <input value={bidDraft.name} onChange={(event) => setBidDraft({ ...bidDraft, name: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Date">
                                <input type="date" value={bidDraft.quoted_on} onChange={(event) => setBidDraft({ ...bidDraft, quoted_on: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Amount">
                                <input value={bidDraft.amount} onChange={(event) => setBidDraft({ ...bidDraft, amount: event.target.value.replace(/[^0-9.]/g, '') })} inputMode="decimal" className={fieldClass} />
                            </Field>
                            <Field label="Standing" className="sm:col-span-2">
                                <select value={bidDraft.standing} onChange={(event) => setBidDraft({ ...bidDraft, standing: event.target.value })} className={fieldClass}>
                                    {bidStandings.map((item) => (
                                        <option key={item.value} value={item.value}>{item.label}</option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Double-count rule" className="sm:col-span-2">
                                <input value={bidDraft.count_rule} onChange={(event) => setBidDraft({ ...bidDraft, count_rule: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Document" className="sm:col-span-2">
                                <input value={bidDraft.document} onChange={(event) => setBidDraft({ ...bidDraft, document: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Notes" className="sm:col-span-2">
                                <textarea value={bidDraft.notes} onChange={(event) => setBidDraft({ ...bidDraft, notes: event.target.value })} rows={3} className={`${fieldClass} h-auto py-2`} />
                            </Field>
                            {bidIndex !== null ? <InputError message={lineError('bids', bidIndex)} className="sm:col-span-2" /> : null}
                        </div>
                    ) : null}
                    <DialogFooter className="shrink-0 flex-row flex-wrap items-center justify-end gap-2 border-t border-border bg-background px-4 py-3 sm:justify-between sm:px-6">
                        <div className="flex flex-wrap gap-2">
                            {bidIndex !== null ? (
                                <Button type="button" variant="destructive" className="shrink-0" onClick={removeBid}>
                                    <Trash2Icon className="h-4 w-4" />
                                    Remove
                                </Button>
                            ) : null}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline" className="shrink-0">Close</Button>
                            </DialogClose>
                            <Button type="button" className={`${addButtonClass} shrink-0`} onClick={saveBid}>
                                Save revision
                            </Button>
                        </div>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={procurementDraft !== null} onOpenChange={(open) => { if (!open) closeProcurement(); }}>
                <DialogContent className="flex max-h-[calc(100dvh-2rem)] max-w-3xl flex-col gap-0 overflow-hidden p-0 sm:p-0">
                    <DialogHeader className="shrink-0 px-4 pt-4 pr-14 pb-2 sm:px-6 sm:pt-6">
                        <DialogTitle>{procurementIndex === null ? 'Add procurement line' : `Procurement ${procurementDraft?.assembly || procurementIndex + 1}`}</DialogTitle>
                        <DialogDescription>
                            {procurementDraft && isUnorderedStatus(procurementDraft.order_status, procurementDraft.po_number)
                                ? 'This line is still unordered. Add a purchase order or set the status to ordered, then save the job.'
                                : 'Assembly, supplier cost, and purchase order for this line. Save the job afterward to keep the change.'}
                        </DialogDescription>
                    </DialogHeader>
                    {procurementDraft ? (
                        <div className="grid min-h-0 flex-1 gap-3 overflow-y-auto px-4 py-3 sm:grid-cols-2 sm:px-6">
                            <Field label="Assembly" error={procurementDraftError} className="sm:col-span-2">
                                <input value={procurementDraft.assembly} onChange={(event) => setProcurementDraft({ ...procurementDraft, assembly: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Qty">
                                <input value={procurementDraft.quantity} onChange={(event) => setProcurementDraft({ ...procurementDraft, quantity: event.target.value.replace(/[^0-9.]/g, '') })} inputMode="decimal" className={fieldClass} />
                            </Field>
                            <Field label="Manufacturer">
                                <input value={procurementDraft.manufacturer} onChange={(event) => setProcurementDraft({ ...procurementDraft, manufacturer: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Quote number">
                                <input value={procurementDraft.quote_number} onChange={(event) => setProcurementDraft({ ...procurementDraft, quote_number: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Quote date">
                                <input type="date" value={procurementDraft.quoted_on} onChange={(event) => setProcurementDraft({ ...procurementDraft, quoted_on: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Supplier cost">
                                <input value={procurementDraft.supplier_cost} onChange={(event) => setProcurementDraft({ ...procurementDraft, supplier_cost: event.target.value.replace(/[^0-9.]/g, '') })} inputMode="decimal" className={fieldClass} />
                            </Field>
                            <TermSelect
                                id="procurement-editor-order"
                                label="Order status"
                                kind="order_status"
                                catalogKey="orderStatuses"
                                value={procurementDraft.order_status_id}
                                options={terms.orderStatuses}
                                onChange={(id, option) => setProcurementDraft({ ...procurementDraft, order_status_id: id, order_status: option?.name ?? '' })}
                            />
                            <Field label="PO number">
                                <input value={procurementDraft.po_number} onChange={(event) => setProcurementDraft({ ...procurementDraft, po_number: event.target.value })} className={fieldClass} />
                            </Field>
                            <TermSelect
                                id="procurement-editor-lead"
                                label="Lead time"
                                kind="lead_time"
                                catalogKey="leadTimes"
                                value={procurementDraft.lead_time_id}
                                options={terms.leadTimes}
                                onChange={(id, option) => setProcurementDraft({ ...procurementDraft, lead_time_id: id, lead_time: option?.name ?? '' })}
                            />
                            <Field label="Next action" className="sm:col-span-2">
                                <input value={procurementDraft.next_action} onChange={(event) => setProcurementDraft({ ...procurementDraft, next_action: event.target.value })} className={fieldClass} />
                            </Field>
                            {procurementIndex !== null ? <InputError message={lineError('procurements', procurementIndex)} className="sm:col-span-2" /> : null}
                        </div>
                    ) : null}
                    <DialogFooter className="shrink-0 flex-row flex-wrap items-center justify-end gap-2 border-t border-border bg-background px-4 py-3 sm:justify-between sm:px-6">
                        <div className="flex flex-wrap gap-2">
                            {procurementIndex !== null ? (
                                <Button type="button" variant="destructive" className="shrink-0" onClick={removeProcurement}>
                                    <Trash2Icon className="h-4 w-4" />
                                    Remove
                                </Button>
                            ) : null}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline" className="shrink-0">Close</Button>
                            </DialogClose>
                            <Button type="button" className={`${addButtonClass} shrink-0`} onClick={saveProcurement}>
                                Save line
                            </Button>
                        </div>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={openingDraft !== null} onOpenChange={(open) => { if (!open) closeOpening(); }}>
                <DialogContent className="flex max-h-[calc(100dvh-2rem)] max-w-3xl flex-col gap-0 overflow-hidden p-0 sm:p-0">
                    <DialogHeader className="shrink-0 px-4 pt-4 pr-14 pb-2 sm:px-6 sm:pt-6">
                        <DialogTitle>{openingIndex === null ? 'Add opening' : `Opening ${openingDraft?.mark || openingIndex + 1}`}</DialogTitle>
                        <DialogDescription>
                            {openingDraft && isUnorderedStatus(openingDraft.procurement_status)
                                ? 'This opening is still unordered. Set the procurement status to ordered, or mark it closed, then save the job.'
                                : 'Mark, size, hardware, and the other details for this opening. Save the job afterward to keep the change.'}
                        </DialogDescription>
                    </DialogHeader>
                    {openingDraft ? (
                        <div className="grid min-h-0 flex-1 gap-3 overflow-y-auto px-4 py-3 sm:grid-cols-2 sm:px-6">
                            <Field label="Description" error={openingDraftError} className="sm:col-span-2">
                                <input value={openingDraft.description} onChange={(event) => setOpeningDraft({ ...openingDraft, description: event.target.value })} className={fieldClass} />
                            </Field>
                            <TermSelect
                                id="opening-editor-category"
                                label="Category"
                                kind="opening_category"
                                catalogKey="openingCategories"
                                value={openingDraft.category_id}
                                options={terms.openingCategories}
                                onChange={(id, option) => setOpeningDraft({ ...openingDraft, category_id: id, category: option?.name ?? '' })}
                            />
                            <Field label="Mark / building">
                                <input value={openingDraft.mark} onChange={(event) => setOpeningDraft({ ...openingDraft, mark: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Size">
                                <input value={openingDraft.size} onChange={(event) => setOpeningDraft({ ...openingDraft, size: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Qty">
                                <input value={openingDraft.quantity} onChange={(event) => setOpeningDraft({ ...openingDraft, quantity: event.target.value.replace(/[^0-9.]/g, '') })} inputMode="decimal" className={fieldClass} />
                            </Field>
                            <Field label="Requirement" className="sm:col-span-2">
                                <input value={openingDraft.requirement} onChange={(event) => setOpeningDraft({ ...openingDraft, requirement: event.target.value })} className={fieldClass} />
                            </Field>
                            <TermSelect
                                id="opening-editor-procurement"
                                label="Procurement status"
                                kind="procurement_status"
                                catalogKey="procurementStatuses"
                                value={openingDraft.procurement_status_id}
                                options={terms.procurementStatuses}
                                onChange={(id, option) => setOpeningDraft({ ...openingDraft, procurement_status_id: id, procurement_status: option?.name ?? '' })}
                            />
                            <Field label="Supplier">
                                <input value={openingDraft.supplier} onChange={(event) => setOpeningDraft({ ...openingDraft, supplier: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Unit sell">
                                <input value={openingDraft.unit_sell} onChange={(event) => setOpeningDraft({ ...openingDraft, unit_sell: event.target.value.replace(/[^0-9.]/g, '') })} inputMode="decimal" className={fieldClass} />
                            </Field>
                            <Field label="Hardware">
                                <input value={openingDraft.hardware} onChange={(event) => setOpeningDraft({ ...openingDraft, hardware: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Still needed" className="sm:col-span-2">
                                <input value={openingDraft.additional_needed} onChange={(event) => setOpeningDraft({ ...openingDraft, additional_needed: event.target.value })} className={fieldClass} />
                            </Field>
                            <Field label="Notes" className="sm:col-span-2">
                                <textarea value={openingDraft.notes ?? ''} onChange={(event) => setOpeningDraft({ ...openingDraft, notes: event.target.value })} rows={3} className={`${fieldClass} h-auto py-2`} />
                            </Field>
                            {openingIndex !== null ? <InputError message={lineError('openings', openingIndex)} className="sm:col-span-2" /> : null}
                        </div>
                    ) : null}
                    <DialogFooter className="shrink-0 flex-row flex-wrap items-center justify-end gap-2 border-t border-border bg-background px-4 py-3 sm:justify-between sm:px-6">
                        <div className="flex flex-wrap gap-2">
                            {openingIndex !== null ? (
                                <Button type="button" variant="destructive" className="shrink-0" onClick={removeOpening}>
                                    <Trash2Icon className="h-4 w-4" />
                                    Remove
                                </Button>
                            ) : null}
                            {openingDraft?.id && control.uuid ? (
                                <Button asChild className={`${takeoffButtonClass} shrink-0`}>
                                    <Link href={route('admin.project-control.openings.takeoff', [control.uuid, openingDraft.id])}>
                                        <RulerIcon className="h-4 w-4" />
                                        Takeoff
                                    </Link>
                                </Button>
                            ) : null}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline" className="shrink-0">Close</Button>
                            </DialogClose>
                            <Button type="button" className={`${addButtonClass} shrink-0`} onClick={saveOpening}>
                                Save opening
                            </Button>
                        </div>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <AlertDialog open={confirmingDelete} onOpenChange={setConfirmingDelete}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove this job?</AlertDialogTitle>
                        <AlertDialogDescription>
                            This removes the job, its bid versions, openings, and procurement lines from project control.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Close</AlertDialogCancel>
                        <AlertDialogAction onClick={removeJob} disabled={deleting}>
                            Remove job
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}

function Field({
    label,
    error,
    className,
    asLabel = true,
    children,
}: {
    label: string;
    error?: string;
    className?: string;
    asLabel?: boolean;
    children: ReactNode;
}) {
    const Tag = asLabel ? 'label' : 'div';

    return (
        <Tag className={`block text-sm font-medium text-foreground ${className ?? ''}`}>
            {label}
            <div className="mt-1 font-normal">{children}</div>
            <InputError message={error} className="mt-1" />
        </Tag>
    );
}

function MoneyField({
    label,
    id,
    value,
    error,
    onChange,
}: {
    label: string;
    id: string;
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <Field label={label} error={error}>
            <MaskedDecimalInput id={id} value={value} onChange={onChange} prefix="$" className={fieldClass} />
        </Field>
    );
}

function SummaryStat({ label, value, tone = 'violet' }: { label: string; value: string; tone?: 'violet' | 'amber' | 'orange' }) {
    const labelClass = tone === 'amber'
        ? 'text-amber-900/70 dark:text-amber-200/80'
        : tone === 'orange'
            ? 'text-orange-900/70 dark:text-orange-200/80'
            : 'text-violet-900/70 dark:text-violet-200/80';
    const lineClass = tone === 'amber'
        ? 'border-amber-300 dark:border-amber-800'
        : tone === 'orange'
            ? 'border-orange-300 dark:border-orange-800'
            : 'border-violet-300 dark:border-violet-800';

    return (
        <div className={`px-4 even:border-l lg:[&:nth-child(4n+3)]:border-l lg:[&:nth-child(4n+1)]:border-l-0 ${lineClass}`}>
            <dt className={`text-xs uppercase tracking-wide ${labelClass}`}>{label}</dt>
            <dd className="mt-1 text-right text-lg font-semibold tabular-nums text-foreground">{value}</dd>
        </div>
    );
}

function LineSection({
    title,
    description,
    className,
    onAdd,
    children,
}: {
    title: string;
    description: string;
    className: string;
    onAdd: () => void;
    children: ReactNode;
}) {
    return (
        <section className={`rounded-lg border p-4 sm:p-6 ${className}`}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="text-lg font-semibold text-foreground">{title}</h3>
                    <p className="mt-1 text-sm text-muted-foreground">{description}</p>
                </div>
                <Button type="button" className={`${addButtonClass} min-h-11 w-full sm:w-auto`} onClick={onAdd}>
                    <PlusIcon className="h-4 w-4" />
                    Add
                </Button>
            </div>
            <div>{children}</div>
        </section>
    );
}

function NotifyChoice({
    pressed,
    icon,
    title,
    detail,
    onClick,
}: {
    pressed: boolean;
    icon: ReactNode;
    title: string;
    detail: string;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            aria-pressed={pressed}
            onClick={onClick}
            className={
                pressed
                    ? 'relative rounded-xl border border-rose-700 bg-rose-100 p-3 pr-9 text-left dark:bg-rose-950/50'
                    : 'relative rounded-xl border border-border bg-background p-3 pr-9 text-left hover:bg-muted'
            }
        >
            {pressed ? <CheckIcon className="absolute top-2 right-2 size-4 text-rose-700 dark:text-rose-300" aria-hidden /> : null}
            <span className="flex items-center gap-2 font-medium text-foreground">
                {icon}
                {title}
            </span>
            <span className="mt-1 block text-sm text-muted-foreground">{detail}</span>
        </button>
    );
}

function TermSelect({
    id,
    label,
    kind,
    catalogKey,
    value,
    options,
    error,
    onChange,
}: {
    id: string;
    label: string;
    kind: string;
    catalogKey: keyof ControlTerms;
    value: string;
    options: CreatableOption[];
    error?: string;
    onChange: (id: string, option?: CreatableOption) => void;
}) {
    return (
        <CreatableSelect
            id={id}
            label={label}
            compact
            value={value}
            options={options}
            createRoute={route('admin.project-control.terms.store')}
            optionsProp="terms"
            catalogKey={catalogKey}
            createExtras={{ kind }}
            entityLabel={label.toLowerCase()}
            placeholder="Type to search or add"
            error={error}
            onChange={onChange}
        />
    );
}

function updateBid(
    form: { data: ControlDraft; setData: (key: 'bids', value: BidDraft[]) => void },
    index: number,
    patch: Partial<BidDraft>,
) {
    form.setData('bids', form.data.bids.map((bid, item) => (item === index ? { ...bid, ...patch } : bid)));
}

function updateOpening(
    form: { data: ControlDraft; setData: (key: 'openings', value: OpeningDraft[]) => void },
    index: number,
    patch: Partial<OpeningDraft>,
) {
    form.setData('openings', form.data.openings.map((opening, item) => (item === index ? { ...opening, ...patch } : opening)));
}

function updateProcurement(
    form: { data: ControlDraft; setData: (key: 'procurements', value: ProcurementDraft[]) => void },
    index: number,
    patch: Partial<ProcurementDraft>,
) {
    form.setData('procurements', form.data.procurements.map((procurement, item) => (item === index ? { ...procurement, ...patch } : procurement)));
}
