import FormSection from '@/Components/ContactDirectory/FormSection';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import MenuSelect from '@/Components/MenuSelect';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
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
import LeadMailDialog, { type LeadMailKind } from '@/Pages/Admin/Leads/LeadMailDialog';
import LeadMailList from '@/Pages/Admin/Leads/LeadMailList';
import MailPicker, { type LeadEmailTemplate } from '@/Pages/Admin/Leads/MailPicker';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { type RequestFinding } from '@/lib/leadRequestScan';
import { notesToHtml } from '@/lib/notesHtml';
import { collapseRequestText, markRequestHtml, selectedRequestText, type RequestMarkStatus } from '@/lib/requestMarks';
import ApprovedRequests, { RequestSelectionMenu } from '@/Pages/Admin/Leads/RequestItems';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeftIcon, BellIcon, BookmarkIcon, MailIcon, PencilIcon, PlusIcon, SquarePenIcon, Trash2Icon, UserPlusIcon } from 'lucide-react';
import { FormEvent, useRef, useState } from 'react';

type Lead = {
    uuid: string;
    sender_name?: string | null;
    company_name?: string | null;
    party_label?: string | null;
    contact_name?: string | null;
    email?: string | null;
    phone?: string | null;
    source_label: string;
    job_name?: string | null;
    city?: string | null;
    information?: string | null;
    arrival_phone?: string | null;
    email_from?: string | null;
    email_sent_at?: string | null;
    email_to?: string | null;
    email_cc?: string | null;
    email_subject?: string | null;
    arrival_website?: string | null;
    referred_by?: string | null;
    arrival_detail?: string | null;
    message?: string | null;
    notes?: string | null;
    request_items?: RequestFinding[];
    status: string;
    status_label: string;
    received_on: string;
    recorded_by?: string | null;
    project_name?: string | null;
    project_uuid?: string | null;
    introduction_template_id?: number | null;
    follow_up_template_id?: number | null;
};

type Reminder = {
    uuid: string;
    kind: string;
    kind_label: string;
    type_label?: string | null;
    subject?: string | null;
    outcome_label?: string | null;
    note?: string | null;
    next_on?: string | null;
    remind_at: string;
};

type Category = { id: string; name: string };

type Detail = { uuid: string; label: string; value: string };

const nextStep: Record<string, { text: string; label: string; href: string }> = {
    new: {
        text: 'Send the introduction email and ask for the drawings and the addendums.',
        label: 'Introduction email',
        href: '#introduction-email',
    },
    introduction_sent: {
        text: 'When they reply, mark this lead as waiting for drawings, or open the project.',
        label: 'Edit status',
        href: 'edit',
    },
    waiting_drawings: {
        text: 'When the files arrive, scan the drawings and the addendums.',
        label: 'Drawing scanner',
        href: 'drawings',
    },
    project: {
        text: 'The project is open. Keep the drawings, takeoff, and prices on that job.',
        label: 'Open project',
        href: 'project',
    },
    lost: {
        text: 'This lead is closed. It stays here so the request is not lost.',
        label: 'Edit lead',
        href: 'edit',
    },
};

function received(value: string): string {
    const [year, month, day] = value.split('-').map(Number);
    if (!year || !month || !day) {
        return value;
    }

    return new Date(year, month - 1, day).toLocaleDateString(undefined, {
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });
}

function Fact({ label, value }: { label: string; value?: string | null }) {
    return (
        <div className="min-w-0">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="truncate text-sm">{value || '—'}</p>
        </div>
    );
}

export default function Show({ lead, reminders = [], details = [], emailTemplates = [], emailCategories = [], mailTo = '', mailCc = '' }: { lead: Lead; reminders?: Reminder[]; details?: Detail[]; emailTemplates?: LeadEmailTemplate[]; emailCategories?: Category[]; mailTo?: string; mailCc?: string }) {
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [reminderKind, setReminderKind] = useState('follow_up');
    const [reminderAt, setReminderAt] = useState('');
    const [reminderNote, setReminderNote] = useState('');
    const [savingReminder, setSavingReminder] = useState(false);
    const [detailLabel, setDetailLabel] = useState('Final bid email');
    const [detailValue, setDetailValue] = useState('');
    const [detailError, setDetailError] = useState('');
    const [savingDetail, setSavingDetail] = useState(false);
    const [mailKind, setMailKind] = useState<LeadMailKind | null>(null);
    const [mailTemplateId, setMailTemplateId] = useState<number | null>(null);
    const requestTextRef = useRef<HTMLDivElement>(null);
    const [requestSelection, setRequestSelection] = useState<{ text: string; status: RequestMarkStatus; top: number; left: number } | null>(null);
    const canCompose = Boolean(usePage().props.can?.viewMailbox);
    const sender = lead.sender_name || 'Lead';
    const step = nextStep[lead.status] ?? nextStep.new;
    const stepHref = step.href.startsWith('#')
        ? step.href
        : step.href === 'drawings'
            ? route('admin.drawing-scans.index')
            : step.href === 'project' && lead.project_uuid
                ? route('admin.projects.show', lead.project_uuid)
                : route('admin.leads.edit', lead.uuid);

    const addDetail = (event: FormEvent) => {
        event.preventDefault();
        setSavingDetail(true);
        setDetailError('');
        router.post(route('admin.leads.details.store', lead.uuid), {
            label: detailLabel,
            value: detailValue,
        }, {
            preserveScroll: true,
            onSuccess: () => setDetailValue(''),
            onError: (responseErrors) => setDetailError(responseErrors.value || responseErrors.label || 'The information could not be saved.'),
            onFinish: () => setSavingDetail(false),
        });
    };

    const addReminder = (event: FormEvent) => {
        event.preventDefault();
        setSavingReminder(true);
        router.post(route('admin.leads.reminders.store', lead.uuid), {
            kind: reminderKind,
            remind_at: reminderAt,
            note: reminderNote,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                setReminderAt('');
                setReminderNote('');
            },
            onFinish: () => setSavingReminder(false),
        });
    };

    const goBack = () => {
        if (window.history.length > 1) {
            window.history.back();
            return;
        }

        router.visit(route('admin.leads.index'));
    };

    const returnButton = (
        <Button type="button" variant="outline" className="bg-background shadow-md" onClick={goBack}>
            <ArrowLeftIcon className="size-4" />
            Back
        </Button>
    );

    const leadActions = (
        <>
            <Button asChild variant="outline">
                <Link href={route('admin.leads.edit', lead.uuid)}>
                    <PencilIcon className="size-4" />
                    Edit
                </Link>
            </Button>
            <Button type="button" variant="outline" onClick={() => setConfirmDelete(true)}>
                <Trash2Icon className="size-4" />
                Remove
            </Button>
        </>
    );

    return (
        <AuthenticatedLayout
            stickyTitle={sender}
            stickyActions={leadActions}
            pinnedAction={returnButton}
            header={(
                <div className="flex items-start justify-between gap-3 pr-28">
                    <div className="min-w-0">
                        <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:gap-2 sm:text-sm">
                            <span>Work</span>
                            <span>/</span>
                            <Link href={route('admin.leads.index')} className="transition hover:text-foreground">Leads</Link>
                            <span>/</span>
                            <span className="text-foreground">{sender}</span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{sender}</h2>
                    </div>
                </div>
            )}
        >
            <Head title={sender} />
            <div className="py-3 sm:py-6">
                <div className="mx-auto flex max-w-screen-2xl flex-col gap-4 px-3 sm:px-6 lg:px-8">
                    <FormSection
                        title={lead.job_name || 'Lead'}
                        icon={UserPlusIcon}
                        tone="sky"
                        description={`${lead.status_label} · Received ${received(lead.received_on)}`}
                        action={<div className="flex flex-wrap gap-2">{leadActions}</div>}
                    >
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <Fact label="Sent by" value={lead.sender_name} />
                            <Fact label="Company" value={lead.company_name} />
                            <Fact label="Role" value={lead.party_label} />
                            <Fact label="Contact" value={lead.contact_name} />
                            <Fact label="Email" value={lead.email} />
                            <Fact label="Phone" value={lead.phone} />
                            <Fact label="City" value={lead.city} />
                            <Fact label="How it arrived" value={lead.source_label} />
                            <Fact label="Recorded by" value={lead.recorded_by} />
                            <Fact label="Project" value={lead.project_name} />
                        </div>
                    </FormSection>
                    {lead.source === 'phone' || lead.source === 'email' || lead.source === 'website' || lead.source === 'referral' || lead.source === 'other' ? (
                        <FormSection title={lead.source_label} icon={UserPlusIcon} tone="sky">
                            {lead.source === 'phone' ? <p className="text-sm">{lead.arrival_phone || 'No phone number yet.'}</p> : null}
                            {lead.source === 'email' ? (
                                <dl className="grid gap-2 text-sm">
                                    <div className="grid gap-1 sm:grid-cols-[5.5rem_minmax(0,1fr)]"><dt className="text-muted-foreground">From</dt><dd className="min-w-0 break-words">{lead.email_from || '—'}</dd></div>
                                    <div className="grid gap-1 sm:grid-cols-[5.5rem_minmax(0,1fr)]"><dt className="text-muted-foreground">Received</dt><dd>{lead.email_sent_at ? new Date(lead.email_sent_at).toLocaleString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—'}</dd></div>
                                    <div className="grid gap-1 sm:grid-cols-[5.5rem_minmax(0,1fr)]"><dt className="text-muted-foreground">To</dt><dd className="min-w-0 break-words">{lead.email_to || '—'}</dd></div>
                                    <div className="grid gap-1 sm:grid-cols-[5.5rem_minmax(0,1fr)]"><dt className="text-muted-foreground">Cc</dt><dd className="min-w-0 break-words">{lead.email_cc || '—'}</dd></div>
                                    <div className="grid gap-1 sm:grid-cols-[5.5rem_minmax(0,1fr)]"><dt className="text-muted-foreground">Subject</dt><dd className="min-w-0 break-words">{lead.email_subject || '—'}</dd></div>
                                </dl>
                            ) : null}
                            {lead.source === 'website' ? <p className="break-all text-sm">{lead.arrival_website || 'No website yet.'}</p> : null}
                            {lead.source === 'referral' ? <p className="text-sm">{lead.referred_by || 'No referral name yet.'}</p> : null}
                            {lead.source === 'other' ? <p className="whitespace-pre-wrap text-sm">{lead.arrival_detail || 'No details yet.'}</p> : null}
                        </FormSection>
                    ) : null}
                    <section className="flex flex-col gap-3 rounded-lg border border-sky-200 bg-sky-50/70 p-3 sm:flex-row sm:items-center sm:justify-between sm:p-4 dark:border-sky-900 dark:bg-sky-950/30">
                        <p className="text-sm text-sky-950 dark:text-sky-100">{step.text}</p>
                        {step.href === '#introduction-email' ? (
                            <Button type="button" className="shrink-0" onClick={() => { setMailTemplateId(null); setMailKind('introduction'); }}>
                                <SquarePenIcon className="size-4" />
                                {step.label}
                            </Button>
                        ) : (
                            <Button asChild className="shrink-0">
                                {step.href.startsWith('#') ? (
                                    <a href={stepHref}>
                                        <SquarePenIcon className="size-4" />
                                        {step.label}
                                    </a>
                                ) : (
                                    <Link href={stepHref}>
                                        <SquarePenIcon className="size-4" />
                                        {step.href === 'project' && !lead.project_uuid ? 'Link a project' : step.label}
                                    </Link>
                                )}
                            </Button>
                        )}
                    </section>
                    <FormSection title="Send email" icon={MailIcon} tone="sky" description="Choose a template. The letter opens here with this lead’s To, Cc, and details filled in. You can change the text before sending.">
                        <LeadMailList templates={emailTemplates} mailTo={mailTo || lead.email} mailCc={mailCc} onOpen={(template) => { setMailKind('template'); setMailTemplateId(template.id); }} />
                    </FormSection>
                    <div id="introduction-email" className="scroll-mt-24">
                    <FormSection title="Introduction email" icon={MailIcon} tone="sky" description="Click Introduction email, or a saved letter, to review the customer details and send it.">
                        <MailPicker
                            leadUuid={lead.uuid}
                            kind="introduction"
                            defaultCategory="Introduction email"
                            templates={emailTemplates}
                            categories={emailCategories}
                            selectedId={lead.introduction_template_id}
                            recipient={mailTo || lead.email}
                            copies={mailCc}
                            canCompose={canCompose}
                            onReview={() => { setMailTemplateId(null); setMailKind('introduction'); }}
                        />
                    </FormSection>
                    </div>
                    <div id="follow-up-email" className="scroll-mt-24">
                    <FormSection title="Follow up email" icon={MailIcon} tone="violet" description="Click Follow up email, or a saved letter, to review the customer details and send it.">
                        <MailPicker
                            leadUuid={lead.uuid}
                            kind="follow_up"
                            defaultCategory="Follow up email"
                            templates={emailTemplates}
                            categories={emailCategories}
                            selectedId={lead.follow_up_template_id}
                            recipient={mailTo || lead.email}
                            copies={mailCc}
                            canCompose={canCompose}
                            onReview={() => { setMailTemplateId(null); setMailKind('follow_up'); }}
                        />
                    </FormSection>
                    </div>
                    <FormSection title="Follow-ups and reminders" icon={BellIcon} tone="amber" description="Save a follow-up or a reminder for this lead.">
                        <form onSubmit={addReminder} className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                            <div className="space-y-2">
                                <InputLabel htmlFor="reminder-kind" value="Kind" />
                                <MenuSelect id="reminder-kind" value={reminderKind} options={[{ value: 'follow_up', label: 'Follow-up' }, { value: 'reminder', label: 'Reminder' }]} onChange={setReminderKind} />
                            </div>
                            <div className="space-y-2">
                                <InputLabel htmlFor="reminder-at" value="When" />
                                <TextInput id="reminder-at" type="datetime-local" value={reminderAt} className="h-11 w-full" onChange={(event) => setReminderAt(event.target.value)} required />
                            </div>
                            <div className="space-y-2 md:col-span-2">
                                <InputLabel htmlFor="reminder-note" value="Note" />
                                <TextInput id="reminder-note" value={reminderNote} className="h-11 w-full" onChange={(event) => setReminderNote(event.target.value)} />
                            </div>
                            <div className="md:col-span-2 xl:col-span-4">
                                <Button type="submit" disabled={savingReminder || reminderAt === ''}>{savingReminder ? 'Saving…' : 'Add'}</Button>
                            </div>
                        </form>
                        {reminders.length > 0 ? (
                            <ul className="mt-4 space-y-2">
                                {reminders.map((reminder) => (
                                    <li key={reminder.uuid} className="flex items-start justify-between gap-3 rounded-lg border border-border bg-background px-3 py-2 text-sm">
                                        <div className="min-w-0">
                                            <p className="font-medium">
                                                {[reminder.kind_label, reminder.type_label && reminder.type_label !== reminder.kind_label ? reminder.type_label : null, reminder.subject].filter(Boolean).join(' · ')}
                                                {' · '}
                                                {reminder.remind_at ? new Date(reminder.remind_at).toLocaleString(undefined, { month: 'long', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : ''}
                                            </p>
                                            {reminder.outcome_label || reminder.next_on ? (
                                                <p className="mt-1 text-muted-foreground">
                                                    {[reminder.outcome_label, reminder.next_on ? `Next ${reminder.next_on}` : null].filter(Boolean).join(' · ')}
                                                </p>
                                            ) : null}
                                            {reminder.note ? <p className="mt-1 whitespace-pre-wrap text-muted-foreground">{reminder.note}</p> : null}
                                        </div>
                                        <Button type="button" variant="outline" size="sm" onClick={() => router.delete(route('admin.leads.reminders.destroy', [lead.uuid, reminder.uuid]), { preserveScroll: true })}>
                                            <Trash2Icon className="size-4" />
                                            Remove
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="mt-4 text-sm text-muted-foreground">No follow-up or reminder yet.</p>
                        )}
                    </FormSection>
                    <FormSection title="Important information" icon={BookmarkIcon} tone="violet" description="Each line is one fact for this lead. Save the email that should receive the final bid, and any other detail you need later.">
                        <form onSubmit={addDetail} className="grid gap-3 md:grid-cols-[minmax(0,14rem)_minmax(0,1fr)_auto] md:items-end">
                            <div className="space-y-2">
                                <InputLabel htmlFor="detail-label" value="What it is" />
                                <TextInput id="detail-label" list="lead-detail-labels" value={detailLabel} className="h-11 w-full" onChange={(event) => setDetailLabel(event.target.value)} required />
                                <datalist id="lead-detail-labels">
                                    <option value="Final bid email" />
                                </datalist>
                            </div>
                            <div className="space-y-2">
                                <InputLabel htmlFor="detail-value" value="Information" />
                                <TextInput id="detail-value" type={detailLabel.toLowerCase().includes('email') ? 'email' : 'text'} value={detailValue} className="h-11 w-full" onChange={(event) => setDetailValue(event.target.value)} required />
                                <InputError message={detailError} />
                            </div>
                            <Button type="submit" disabled={savingDetail || detailLabel.trim() === '' || detailValue.trim() === ''}>
                                <PlusIcon className="size-4" />
                                {savingDetail ? 'Saving…' : 'Add'}
                            </Button>
                        </form>
                        {details.length > 0 ? (
                            <ul className="mt-4 space-y-2">
                                {details.map((detail) => (
                                    <li key={detail.uuid} className="flex items-start justify-between gap-3 rounded-lg border border-border bg-background px-3 py-2 text-sm">
                                        <div className="min-w-0">
                                            <p className="font-medium">{detail.label}</p>
                                            <p className="mt-1 break-all text-muted-foreground">{detail.value}</p>
                                        </div>
                                        <Button type="button" variant="outline" size="sm" onClick={() => router.delete(route('admin.leads.details.destroy', [lead.uuid, detail.uuid]), { preserveScroll: true })}>
                                            <Trash2Icon className="size-4" />
                                            Remove
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="mt-4 text-sm text-muted-foreground">No important information yet.</p>
                        )}
                    </FormSection>
                    <FormSection title="Information" icon={UserPlusIcon} tone="sky">
                        <p className="whitespace-pre-wrap text-sm">{lead.information || 'No other information yet.'}</p>
                    </FormSection>
                    <FormSection title="Request" icon={UserPlusIcon} tone="amber">
                        {lead.message?.trim() ? (
                            <p className="mb-2 text-xs text-muted-foreground">Select any text to approve or disapprove it.</p>
                        ) : null}
                        {lead.message?.trim() ? (
                            <div
                                ref={requestTextRef}
                                className="rich-text-content text-sm"
                                onMouseUp={() => {
                                    const root = requestTextRef.current;
                                    const text = root ? selectedRequestText(root) : null;
                                    const selection = window.getSelection();
                                    const range = selection && selection.rangeCount > 0 ? selection.getRangeAt(0) : null;

                                    if (!text || !range) {
                                        setRequestSelection(null);

                                        return;
                                    }

                                    const mark = (lead.request_items ?? []).find((item) => collapseRequestText(item.term) === text);
                                    const rect = range.getBoundingClientRect();

                                    setRequestSelection({
                                        text: mark?.term ?? text,
                                        status: mark?.status ?? 'pending',
                                        top: rect.top - 40,
                                        left: rect.left,
                                    });
                                }}
                                onClick={(event) => {
                                    const button = (event.target as HTMLElement).closest('button[data-request-index]');

                                    if (!(button instanceof HTMLButtonElement)) {
                                        return;
                                    }

                                    const item = (lead.request_items ?? [])[Number(button.dataset.requestIndex)];
                                    const choice = button.dataset.requestStatus as RequestMarkStatus | undefined;

                                    if (!item || (choice !== 'approved' && choice !== 'dismissed')) {
                                        return;
                                    }

                                    router.post(route('admin.leads.request-items.decide', lead.uuid), {
                                        term: item.term,
                                        status: item.status === choice ? 'pending' : choice,
                                    }, { preserveScroll: true });
                                }}
                                dangerouslySetInnerHTML={{ __html: markRequestHtml(notesToHtml(lead.message), (lead.request_items ?? []).map((item) => ({ term: item.term, status: item.status, manual: item.group === 'Selected' }))) }}
                            />
                        ) : (
                            <p className="text-sm text-muted-foreground">No request was written down.</p>
                        )}
                        {requestSelection ? (
                            <RequestSelectionMenu
                                top={requestSelection.top}
                                left={requestSelection.left}
                                status={requestSelection.status}
                                onChoose={(status) => {
                                    router.post(route('admin.leads.request-items.decide', lead.uuid), {
                                        term: requestSelection.text,
                                        status,
                                    }, { preserveScroll: true });
                                    setRequestSelection(null);
                                }}
                            />
                        ) : null}
                        {(lead.request_items ?? []).length > 0 ? (
                            <div className="mt-3 space-y-2 rounded-md border border-emerald-200 bg-emerald-50/70 p-3 dark:border-emerald-900 dark:bg-emerald-950/30">
                                <p className="text-sm font-medium">Approved</p>
                                <ApprovedRequests items={(lead.request_items ?? []).filter((item) => item.status === 'approved')} />
                            </div>
                        ) : null}
                    </FormSection>
                    <FormSection title="Notes" icon={UserPlusIcon} tone="violet">
                        {lead.notes?.trim() ? (
                            <div className="rich-text-content text-sm" dangerouslySetInnerHTML={{ __html: notesToHtml(lead.notes) }} />
                        ) : (
                            <p className="text-sm text-muted-foreground">No notes yet.</p>
                        )}
                    </FormSection>
                </div>
            </div>
            <AlertDialog open={confirmDelete} onOpenChange={setConfirmDelete}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove this lead?</AlertDialogTitle>
                        <AlertDialogDescription>{sender} will be removed from the lead list. The saved contractor contact stays available.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>No, keep it</AlertDialogCancel>
                        <AlertDialogAction
                            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                            onClick={() => router.delete(route('admin.leads.destroy', lead.uuid))}
                        >
                            Yes, remove
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
            <LeadMailDialog leadUuid={lead.uuid} kind={mailKind} templateId={mailTemplateId} onClose={() => { setMailKind(null); setMailTemplateId(null); }} />
        </AuthenticatedLayout>
    );
}
