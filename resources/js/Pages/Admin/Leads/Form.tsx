import AddressAutocomplete from '@/Components/AddressAutocomplete';
import CreatableSelect, { type CreatableOption } from '@/Components/CreatableSelect';
import FormActionFab from '@/Components/FormActionFab';
import { FormPageHeader } from '@/Components/FormPage';
import FormSection from '@/Components/ContactDirectory/FormSection';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import MenuSelect from '@/Components/MenuSelect';
import PhoneInput from '@/Components/PhoneInput';
import RichTextEditor from '@/Components/RichTextEditor';
import TextInput from '@/Components/TextInput';
import { mergeSelectedRequests, scanRequest, type RequestFinding, type RequestKeyword } from '@/lib/leadRequestScan';
import { notesToHtml } from '@/lib/notesHtml';
import ApprovedRequests from '@/Pages/Admin/Leads/RequestItems';
import { collapseRequestText } from '@/lib/requestMarks';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { BellIcon, BookmarkIcon, BriefcaseIcon, Building2Icon, MapPinIcon, NotebookPenIcon, PlusIcon, Trash2Icon, UserPlusIcon, UsersIcon } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

type Choice = { value: string; label: string };
type ProjectChoice = { id: number; label: string };
type ContractorChoice = CreatableOption & {
    role?: string | null;
    contact_name?: string | null;
    email?: string | null;
    phone_number?: string | null;
};

type Lead = {
    uuid: string;
    lead_sender_id?: number | null;
    sender_name?: string | null;
    contractor_id?: number | null;
    company_name?: string | null;
    party_role?: string | null;
    contact_name?: string | null;
    email?: string | null;
    phone?: string | null;
    source: string;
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
    received_on: string;
    project_id?: number | null;
};

type Props = {
    lead: Lead | null;
    today: string;
    sources: Choice[];
    statuses: Choice[];
    partyRoles: Choice[];
    senders: CreatableOption[];
    contractors: ContractorChoice[];
    phoneTypes: string[];
    projects: ProjectChoice[];
    details?: { label: string; value: string }[];
    followUps?: FollowUpRow[];
    followUpKinds?: Choice[];
    followUpTypes?: Choice[];
    followUpOutcomes?: Choice[];
    requestKeywords?: RequestKeyword[];
};

type DetailRow = { label: string; value: string };

type FollowUpRow = {
    date: string;
    kind: string;
    type: string;
    subject: string;
    outcome: string;
    note: string;
    next_on: string;
};

const detailSuggestions = ['Final bid email'];

type ContractorDraft = {
    role: string;
    name: string;
    website: string;
    address_line_1: string;
    city: string;
    state: string;
    postal_code: string;
    contact_name: string;
    email: string;
    phone: string;
    phone_type: string;
};

const emptyContractorDraft = (role: string): ContractorDraft => ({
    role: role === 'subcontractor' ? 'subcontractor' : 'contractor',
    name: '',
    website: '',
    address_line_1: '',
    city: '',
    state: '',
    postal_code: '',
    contact_name: '',
    email: '',
    phone: '',
    phone_type: 'office',
});

function roleLabel(role?: string | null): string {
    if (role === 'subcontractor') {
        return 'Subcontractor';
    }
    if (role === 'owner') {
        return 'Owner of the project';
    }
    return 'Contractor';
}

const fieldClass = 'h-11 w-full';
const areaClass = 'min-h-28 w-full rounded-md border-input bg-background text-foreground shadow-sm placeholder:text-muted-foreground focus:border-ring focus:ring-ring';
const selectClass = 'h-11 w-full rounded-md border border-border bg-background px-3 text-sm text-foreground shadow-sm focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring';

function phoneTypeLabel(value: string): string {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

const emptyFollowUp = (): FollowUpRow => ({
    date: '',
    kind: 'follow_up',
    type: 'phone',
    subject: '',
    outcome: '',
    note: '',
    next_on: '',
});

export default function Form({ lead, today, sources, statuses, partyRoles, senders, contractors, phoneTypes, projects, details = [], followUps = [], followUpKinds = [], followUpTypes = [], followUpOutcomes = [], requestKeywords = [] }: Props) {
    const editing = lead !== null;
    const form = useForm({
        lead_sender_id: lead?.lead_sender_id ? String(lead.lead_sender_id) : '',
        party_role: lead?.party_role === 'subcontractor' ? 'subcontractor' : 'contractor',
        contractor_id: lead?.contractor_id ? String(lead.contractor_id) : '',
        company_name: lead?.company_name ?? '',
        contact_name: lead?.contact_name ?? '',
        email: lead?.email ?? '',
        phone: lead?.phone ?? '',
        source: lead?.source ?? 'phone',
        job_name: lead?.job_name ?? '',
        city: lead?.city ?? '',
        information: lead?.information ?? '',
        arrival_phone: lead?.arrival_phone ?? '',
        email_from: lead?.email_from ?? '',
        email_sent_at: lead?.email_sent_at ?? '',
        email_to: lead?.email_to ?? '',
        email_cc: lead?.email_cc ?? '',
        email_subject: lead?.email_subject ?? '',
        arrival_website: lead?.arrival_website ?? '',
        referred_by: lead?.referred_by ?? '',
        arrival_detail: lead?.arrival_detail ?? '',
        message: lead?.message ?? '',
        notes: lead?.notes ?? '',
        status: lead?.status ?? 'new',
        received_on: lead?.received_on ?? today,
        project_id: lead?.project_id ? String(lead.project_id) : '',
        details: details.map((detail): DetailRow => ({ label: detail.label, value: detail.value })),
        follow_ups: followUps.map((row): FollowUpRow => ({
            date: row.date ?? '',
            kind: row.kind || 'follow_up',
            type: row.type || 'phone',
            subject: row.subject ?? '',
            outcome: row.outcome ?? '',
            note: row.note ?? '',
            next_on: row.next_on ?? '',
        })),
        request_items: (lead?.request_items ?? []).map((item) => ({
            term: item.term,
            group: item.group,
            excerpt: item.excerpt,
            status: item.status,
        })),
    });
    const errors = form.errors as Record<string, string | undefined>;
    const cancelHref = lead ? route('admin.leads.show', lead.uuid) : route('admin.leads.index');
    const [contractorOpen, setContractorOpen] = useState(false);
    const [contractorSaving, setContractorSaving] = useState(false);
    const [contractorDraft, setContractorDraft] = useState<ContractorDraft>(() => emptyContractorDraft(form.data.party_role));
    const [contractorErrors, setContractorErrors] = useState<Record<string, string>>({});
    const selectedContractor = contractors.find((item) => String(item.id) === form.data.contractor_id);
    const requestFindings = useMemo(() => {
        const decisions = Object.fromEntries(form.data.request_items.map((item) => [item.term, item.status])) as Record<string, RequestFinding['status']>;

        return mergeSelectedRequests(
            form.data.message,
            scanRequest(form.data.message, requestKeywords, decisions),
            form.data.request_items,
        );
    }, [form.data.message, form.data.request_items, requestKeywords]);

    const decideRequest = (term: string, status: RequestFinding['status']) => {
        const clean = collapseRequestText(term);
        const index = requestFindings.findIndex((item) => collapseRequestText(item.term) === clean);

        if (index >= 0) {
            form.setData('request_items', requestFindings.map((item, itemIndex) => (itemIndex === index ? { ...item, status } : item)));

            return;
        }

        if (clean.length < 3) {
            return;
        }

        form.setData('request_items', [
            ...requestFindings,
            { term: clean, group: 'Selected', excerpt: clean, status },
        ]);
    };
    const approvedRequests = requestFindings.filter((item) => item.status === 'approved');

    const applyContractor = (contractorId: string, option?: ContractorChoice) => {
        if (contractorId === '') {
            form.setData((data) => ({
                ...data,
                contractor_id: '',
                company_name: '',
                contact_name: '',
                email: '',
                phone: '',
            }));
            return;
        }
        const chosen = contractors.find((item) => String(item.id) === contractorId) ?? option;
        form.setData((data) => ({
            ...data,
            contractor_id: contractorId,
            company_name: chosen?.name ?? '',
            party_role: chosen?.role === 'subcontractor' ? 'subcontractor' : 'contractor',
            contact_name: chosen?.contact_name ?? '',
            email: chosen?.email ?? '',
            phone: chosen?.phone_number ?? '',
        }));
    };

    const openContractorDialog = () => {
        setContractorDraft(emptyContractorDraft(form.data.party_role));
        setContractorErrors({});
        setContractorOpen(true);
    };

    const saveContractor = () => {
        const name = contractorDraft.name.trim();
        if (name === '') {
            setContractorErrors({ name: 'Enter a company name.' });
            return;
        }
        if (contractorDraft.phone.trim() !== '' && contractorDraft.phone_type === '') {
            setContractorErrors({ 'contacts.0.phone_type': 'Select a phone type.' });
            return;
        }

        const hasContact = contractorDraft.contact_name.trim() !== '' || contractorDraft.email.trim() !== '' || contractorDraft.phone.trim() !== '';
        setContractorSaving(true);
        setContractorErrors({});
        router.post(route('admin.contractors.inline'), {
            name,
            role: contractorDraft.role,
            website: contractorDraft.website.trim() || null,
            address_line_1: contractorDraft.address_line_1.trim() || null,
            city: contractorDraft.city.trim() || null,
            state: contractorDraft.state.trim() || null,
            postal_code: contractorDraft.postal_code.trim() || null,
            contacts: hasContact ? [{
                name: contractorDraft.contact_name.trim(),
                email: contractorDraft.email.trim() || null,
                phone_number: contractorDraft.phone.trim() || null,
                phone_type: contractorDraft.phone.trim() ? contractorDraft.phone_type : null,
                is_primary: true,
            }] : [],
        }, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                router.reload({
                    only: ['contractors'],
                    onSuccess: (page) => {
                        const list = (page.props.contractors ?? []) as ContractorChoice[];
                        const created = list.find((item) => item.name.toLowerCase() === name.toLowerCase());
                        if (created) {
                            applyContractor(String(created.id), created);
                        }
                        setContractorOpen(false);
                    },
                });
            },
            onError: (responseErrors) => {
                const next: Record<string, string> = {};
                Object.entries(responseErrors).forEach(([key, message]) => {
                    next[key] = Array.isArray(message) ? String(message[0]) : String(message);
                });
                setContractorErrors(next);
            },
            onFinish: () => setContractorSaving(false),
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            lead_sender_id: data.lead_sender_id || null,
            contractor_id: data.contractor_id || null,
            company_name: data.company_name || null,
            contact_name: data.contact_name || null,
            email: data.email || null,
            phone: data.phone || null,
            job_name: data.job_name || null,
            city: data.city || null,
            information: data.information || null,
            arrival_phone: data.source === 'phone' ? (data.arrival_phone || null) : null,
            email_from: data.source === 'email' ? (data.email_from || null) : null,
            email_sent_at: data.source === 'email' ? (data.email_sent_at || null) : null,
            email_to: data.source === 'email' ? (data.email_to || null) : null,
            email_cc: data.source === 'email' ? (data.email_cc || null) : null,
            email_subject: data.source === 'email' ? (data.email_subject || null) : null,
            arrival_website: data.source === 'website' ? (data.arrival_website || null) : null,
            referred_by: data.source === 'referral' ? (data.referred_by || null) : null,
            arrival_detail: data.source === 'other' ? (data.arrival_detail || null) : null,
            message: data.message || null,
            notes: data.notes || null,
            project_id: data.project_id || null,
            details: data.details
                .map((detail) => ({ label: detail.label.trim(), value: detail.value.trim() }))
                .filter((detail) => detail.label !== '' || detail.value !== ''),
            follow_ups: data.follow_ups
                .map((row) => ({
                    date: row.date,
                    kind: row.kind || 'follow_up',
                    type: row.type || null,
                    subject: row.subject.trim() || null,
                    outcome: row.outcome || null,
                    note: row.note.trim() || null,
                    next_on: row.next_on || null,
                }))
                .filter((row) => row.date !== '' || row.subject || row.note || row.next_on || row.outcome),
        }));
        const options = { onError: () => requestAnimationFrame(() => document.querySelector('[role="alert"]')?.scrollIntoView({ block: 'center', behavior: 'smooth' })) };
        if (lead) {
            form.patch(route('admin.leads.update', lead.uuid), options);
            return;
        }
        form.post(route('admin.leads.store'), options);
    };

    return (
        <AuthenticatedLayout
            fullWidth
            header={(
                <FormPageHeader
                    section="Work"
                    resource="Leads"
                    resourceHref={route('admin.leads.index')}
                    current={editing ? 'Edit' : 'Add new'}
                    title={editing ? 'Edit lead' : 'Add new lead'}
                />
            )}
        >
            <Head title={editing ? 'Edit lead' : 'Add new lead'} />
            <div className="w-full px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
                <form id="lead-form" onSubmit={submit} className="mx-auto flex w-full min-w-0 max-w-screen-2xl flex-col gap-4 pb-28 sm:pb-6">
                    <FormActionFab form="lead-form" cancelHref={cancelHref} saveLabel={editing ? 'Save changes' : 'Save lead'} disabled={form.processing} />
                    {Object.keys(errors).length > 0 && (
                        <div role="alert" className="rounded-lg border border-destructive/50 bg-destructive/5 p-4 text-sm text-destructive">
                            Please correct the highlighted fields before saving.
                        </div>
                    )}
                    <FormSection title="Who sent the lead" description="One sender for this lead. Type a new name to save it, then add any other information." icon={UserPlusIcon} tone="sky">
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            <CreatableSelect
                                id="lead-sender"
                                label="Name"
                                compact
                                value={form.data.lead_sender_id}
                                options={senders}
                                optionsProp="senders"
                                createRoute={route('admin.leads.senders.store')}
                                entityLabel="sender"
                                placeholder="Type a name to search or add"
                                error={errors.lead_sender_id}
                                autoFocus
                                onChange={(senderId) => form.setData('lead_sender_id', senderId)}
                            />
                            <div className="space-y-2">
                                <InputLabel htmlFor="source" value="How it arrived" />
                                <MenuSelect id="source" value={form.data.source} options={sources} onChange={(source) => form.setData('source', source)} />
                                <InputError message={errors.source} />
                            </div>
                            {form.data.source === 'phone' ? (
                                <div className="space-y-2 w-full max-w-56">
                                    <InputLabel htmlFor="arrival_phone" value="Phone" />
                                    <PhoneInput id="arrival_phone" value={form.data.arrival_phone} className={fieldClass} onValueChange={(phone) => form.setData('arrival_phone', phone)} />
                                    <InputError message={errors.arrival_phone} />
                                </div>
                            ) : null}
                            {form.data.source === 'email' ? (
                                <>
                                    <div className="space-y-2 md:col-span-2">
                                        <InputLabel htmlFor="email_from" value="From" />
                                        <TextInput id="email_from" value={form.data.email_from} className={fieldClass} onChange={(event) => form.setData('email_from', event.target.value)} />
                                        <InputError message={errors.email_from} />
                                    </div>
                                    <div className="space-y-2">
                                        <InputLabel htmlFor="email_sent_at" value="Received" />
                                        <TextInput id="email_sent_at" type="datetime-local" value={form.data.email_sent_at} className={fieldClass} onChange={(event) => form.setData('email_sent_at', event.target.value)} />
                                        <InputError message={errors.email_sent_at} />
                                    </div>
                                    <div className="space-y-2 md:col-span-2 xl:col-span-3">
                                        <InputLabel htmlFor="email_to" value="To" />
                                        <TextInput id="email_to" value={form.data.email_to} className={fieldClass} onChange={(event) => form.setData('email_to', event.target.value)} />
                                        <InputError message={errors.email_to} />
                                    </div>
                                    <div className="space-y-2 md:col-span-2 xl:col-span-3">
                                        <InputLabel htmlFor="email_cc" value="Cc" />
                                        <TextInput id="email_cc" value={form.data.email_cc} className={fieldClass} onChange={(event) => form.setData('email_cc', event.target.value)} />
                                        <InputError message={errors.email_cc} />
                                    </div>
                                    <div className="space-y-2 md:col-span-2 xl:col-span-3">
                                        <InputLabel htmlFor="email_subject" value="Subject" />
                                        <TextInput id="email_subject" value={form.data.email_subject} className={fieldClass} onChange={(event) => form.setData('email_subject', event.target.value)} />
                                        <InputError message={errors.email_subject} />
                                    </div>
                                </>
                            ) : null}
                            {form.data.source === 'website' ? (
                                <div className="space-y-2 md:col-span-2 xl:col-span-3">
                                    <InputLabel htmlFor="arrival_website" value="Website" />
                                    <TextInput id="arrival_website" type="url" value={form.data.arrival_website} className={fieldClass} placeholder="https://" onChange={(event) => form.setData('arrival_website', event.target.value)} />
                                    <InputError message={errors.arrival_website} />
                                </div>
                            ) : null}
                            {form.data.source === 'referral' ? (
                                <div className="space-y-2 md:col-span-2 xl:col-span-3">
                                    <InputLabel htmlFor="referred_by" value="Referred by" />
                                    <TextInput id="referred_by" value={form.data.referred_by} className={fieldClass} onChange={(event) => form.setData('referred_by', event.target.value)} />
                                    <InputError message={errors.referred_by} />
                                </div>
                            ) : null}
                            {form.data.source === 'other' ? (
                                <div className="space-y-2 md:col-span-2 xl:col-span-3">
                                    <InputLabel htmlFor="arrival_detail" value="Details" />
                                    <textarea id="arrival_detail" value={form.data.arrival_detail} className={areaClass} onChange={(event) => form.setData('arrival_detail', event.target.value)} />
                                    <InputError message={errors.arrival_detail} />
                                </div>
                            ) : null}
                            <div className="space-y-2 md:col-span-2 xl:col-span-3">
                                <InputLabel htmlFor="information" value="Information" />
                                <textarea id="information" value={form.data.information} className={areaClass} onChange={(event) => form.setData('information', event.target.value)} />
                                <InputError message={errors.information} />
                            </div>
                        </div>
                    </FormSection>
                    <FormSection title="Contractor or subcontractor" description="Pick one saved contractor. Add a new one in the popup so the same company can be used again." icon={Building2Icon} tone="violet">
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="md:col-span-2">
                                <CreatableSelect
                                    id="lead-contractor"
                                    label="Company"
                                    compact
                                    allowCreate={false}
                                    value={form.data.contractor_id}
                                    options={contractors}
                                    placeholder="Type a company to search"
                                    error={errors.company_name || errors.contractor_id}
                                    labelAction={(
                                        <Button type="button" variant="outline" size="sm" onClick={openContractorDialog}>
                                            <PlusIcon data-icon="inline-start" />
                                            Add contractor
                                        </Button>
                                    )}
                                    onChange={(contractorId, option) => applyContractor(contractorId, option as ContractorChoice | undefined)}
                                />
                            </div>
                            {form.data.contractor_id ? (
                                <dl className="grid gap-3 rounded-lg border border-border bg-muted/40 p-4 text-sm md:col-span-2 md:grid-cols-2 xl:grid-cols-4">
                                    <div>
                                        <dt className="text-muted-foreground">Role</dt>
                                        <dd>{roleLabel(selectedContractor?.role ?? form.data.party_role)}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Contact</dt>
                                        <dd>{form.data.contact_name || '—'}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Email</dt>
                                        <dd className="break-all">{form.data.email || '—'}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Phone</dt>
                                        <dd>{form.data.phone || '—'}</dd>
                                    </div>
                                </dl>
                            ) : null}
                            <InputError message={errors.contact_name || errors.email || errors.phone || errors.party_role} />
                        </div>
                    </FormSection>
                    <FormSection title="The job" description="What they want priced, and where this lead stands." icon={BriefcaseIcon} tone="emerald">
                        <div className="grid gap-4 md:grid-cols-12">
                            <div className="space-y-2 md:col-span-7">
                                <InputLabel htmlFor="job_name" value="Job name" />
                                <TextInput id="job_name" value={form.data.job_name} className={fieldClass} onChange={(event) => form.setData('job_name', event.target.value)} />
                                <InputError message={errors.job_name} />
                            </div>
                            <div className="space-y-2 md:col-span-3">
                                <InputLabel htmlFor="city" value="City" />
                                <AddressAutocomplete id="city" value={form.data.city} className={fieldClass} autoComplete="address-level2" placeholder="City or jobsite address" onChange={(value) => form.setData('city', value)} onSelect={(suggestion) => form.setData('city', suggestion.city || suggestion.label)} />
                                <InputError message={errors.city} />
                            </div>
                            <div className="space-y-2 md:col-span-2">
                                <InputLabel htmlFor="received_on" value="Received" />
                                <TextInput id="received_on" type="date" value={form.data.received_on} className={fieldClass} onChange={(event) => form.setData('received_on', event.target.value)} />
                                <InputError message={errors.received_on} />
                            </div>
                            <div className="space-y-2 md:col-span-4">
                                <InputLabel htmlFor="status" value="Status" />
                                <MenuSelect id="status" value={form.data.status} options={statuses} onChange={(status) => form.setData('status', status)} />
                                <InputError message={errors.status} />
                            </div>
                            <div className="space-y-2 md:col-span-8">
                                <InputLabel htmlFor="project_id" value="Project" />
                                <MenuSelect id="project_id" value={form.data.project_id} placeholder="No project yet" options={projects.map((project) => ({ value: String(project.id), label: project.label }))} onChange={(projectId) => form.setData('project_id', projectId)} />
                                <InputError message={errors.project_id} />
                            </div>
                        </div>
                    </FormSection>
                    <FormSection title="Reminders" description="Add each follow-up or reminder for this lead. A lead can have as many as you need." icon={BellIcon} tone="amber">
                        <div className="space-y-3">
                            {form.data.follow_ups.map((row, index) => (
                                <div key={index} className="grid gap-3 rounded-lg border border-border bg-background p-3 lg:grid-cols-12 lg:items-end">
                                    <div className="space-y-2 lg:col-span-3">
                                        <InputLabel htmlFor={`follow-up-date-${index}`} value="Date" />
                                        <TextInput id={`follow-up-date-${index}`} type="date" value={row.date} className={fieldClass} onChange={(event) => form.setData('follow_ups', form.data.follow_ups.map((item, itemIndex) => itemIndex === index ? { ...item, date: event.target.value } : item))} />
                                        <InputError message={errors[`follow_ups.${index}.date`]} />
                                    </div>
                                    <div className="space-y-2 lg:col-span-3">
                                        <InputLabel htmlFor={`follow-up-kind-${index}`} value="Kind" />
                                        <MenuSelect id={`follow-up-kind-${index}`} value={row.kind} options={followUpKinds} onChange={(kind) => form.setData('follow_ups', form.data.follow_ups.map((item, itemIndex) => itemIndex === index ? { ...item, kind } : item))} />
                                        <InputError message={errors[`follow_ups.${index}.kind`]} />
                                    </div>
                                    <div className="space-y-2 lg:col-span-3">
                                        <InputLabel htmlFor={`follow-up-type-${index}`} value="Type" />
                                        <MenuSelect id={`follow-up-type-${index}`} value={row.type} options={followUpTypes} onChange={(type) => form.setData('follow_ups', form.data.follow_ups.map((item, itemIndex) => itemIndex === index ? { ...item, type } : item))} />
                                        <InputError message={errors[`follow_ups.${index}.type`]} />
                                    </div>
                                    <div className="space-y-2 lg:col-span-3">
                                        <InputLabel htmlFor={`follow-up-next-${index}`} value="Next date" />
                                        <TextInput id={`follow-up-next-${index}`} type="date" value={row.next_on} className={fieldClass} onChange={(event) => form.setData('follow_ups', form.data.follow_ups.map((item, itemIndex) => itemIndex === index ? { ...item, next_on: event.target.value } : item))} />
                                        <InputError message={errors[`follow_ups.${index}.next_on`]} />
                                    </div>
                                    <div className="space-y-2 lg:col-span-4">
                                        <InputLabel htmlFor={`follow-up-subject-${index}`} value="Subject" />
                                        <TextInput id={`follow-up-subject-${index}`} value={row.subject} className={fieldClass} onChange={(event) => form.setData('follow_ups', form.data.follow_ups.map((item, itemIndex) => itemIndex === index ? { ...item, subject: event.target.value } : item))} />
                                        <InputError message={errors[`follow_ups.${index}.subject`]} />
                                    </div>
                                    <div className="space-y-2 lg:col-span-4">
                                        <InputLabel htmlFor={`follow-up-outcome-${index}`} value="Outcome" />
                                        <MenuSelect id={`follow-up-outcome-${index}`} value={row.outcome} placeholder="No outcome yet" options={[{ value: '', label: 'No outcome yet' }, ...followUpOutcomes]} onChange={(outcome) => form.setData('follow_ups', form.data.follow_ups.map((item, itemIndex) => itemIndex === index ? { ...item, outcome } : item))} />
                                        <InputError message={errors[`follow_ups.${index}.outcome`]} />
                                    </div>
                                    <div className="space-y-2 lg:col-span-4">
                                        <InputLabel htmlFor={`follow-up-note-${index}`} value="Note" />
                                        <TextInput id={`follow-up-note-${index}`} value={row.note} className={fieldClass} onChange={(event) => form.setData('follow_ups', form.data.follow_ups.map((item, itemIndex) => itemIndex === index ? { ...item, note: event.target.value } : item))} />
                                        <InputError message={errors[`follow_ups.${index}.note`]} />
                                    </div>
                                    <div className="lg:col-span-12">
                                        <Button type="button" variant="outline" onClick={() => form.setData('follow_ups', form.data.follow_ups.filter((_, itemIndex) => itemIndex !== index))}>
                                            <Trash2Icon className="size-4" />
                                            Remove
                                        </Button>
                                    </div>
                                </div>
                            ))}
                            <Button type="button" variant="outline" onClick={() => form.setData('follow_ups', [...form.data.follow_ups, emptyFollowUp()])}>
                                <PlusIcon className="size-4" />
                                Add reminder
                            </Button>
                        </div>
                    </FormSection>
                    <FormSection title="Important information" description="Save each fact on its own line. Add the email that should receive the final bid, and any other detail this lead needs later." icon={BookmarkIcon} tone="violet">
                        <div className="space-y-3">
                            {form.data.details.map((detail, index) => (
                                <div key={index} className="grid gap-3 rounded-lg border border-border bg-background p-3 md:grid-cols-[minmax(0,14rem)_minmax(0,1fr)_auto] md:items-end">
                                    <div className="space-y-2">
                                        <InputLabel htmlFor={`detail-label-${index}`} value="What it is" />
                                        <TextInput id={`detail-label-${index}`} list="lead-detail-labels" value={detail.label} className={fieldClass} onChange={(event) => form.setData('details', form.data.details.map((row, rowIndex) => rowIndex === index ? { ...row, label: event.target.value } : row))} />
                                        <InputError message={errors[`details.${index}.label`]} />
                                    </div>
                                    <div className="space-y-2">
                                        <InputLabel htmlFor={`detail-value-${index}`} value="Information" />
                                        <TextInput id={`detail-value-${index}`} type={detail.label.toLowerCase().includes('email') ? 'email' : 'text'} value={detail.value} className={fieldClass} onChange={(event) => form.setData('details', form.data.details.map((row, rowIndex) => rowIndex === index ? { ...row, value: event.target.value } : row))} />
                                        <InputError message={errors[`details.${index}.value`]} />
                                    </div>
                                    <Button type="button" variant="outline" onClick={() => form.setData('details', form.data.details.filter((_, rowIndex) => rowIndex !== index))}>
                                        <Trash2Icon className="size-4" />
                                        Remove
                                    </Button>
                                </div>
                            ))}
                            <datalist id="lead-detail-labels">
                                {detailSuggestions.map((label) => <option key={label} value={label} />)}
                            </datalist>
                            <div className="flex flex-wrap gap-2">
                                <Button type="button" variant="outline" onClick={() => form.setData('details', [...form.data.details, { label: 'Final bid email', value: '' }])}>
                                    <PlusIcon className="size-4" />
                                    Final bid email
                                </Button>
                                <Button type="button" variant="outline" onClick={() => form.setData('details', [...form.data.details, { label: '', value: '' }])}>
                                    <PlusIcon className="size-4" />
                                    Add information
                                </Button>
                            </div>
                        </div>
                    </FormSection>
                    <FormSection title="What they need" description="Keep the request and any notes with the lead." icon={NotebookPenIcon} tone="amber">
                        <div className="space-y-4">
                            <div className="space-y-2">
                                <InputLabel htmlFor="message" value="Request" />
                                <p className="text-xs text-muted-foreground">Select any text to approve or disapprove it.</p>
                                <RichTextEditor id="message" compact showPlaceholders={false} value={notesToHtml(form.data.message)} onChange={(html) => form.setData('message', html)} error={errors.message} requestMarks={requestFindings.map((item) => ({ term: item.term, status: item.status, manual: item.group === 'Selected' }))} onRequestDecision={decideRequest} />
                                <InputError message={errors.message} />
                                {requestFindings.length > 0 ? (
                                    <div className="space-y-2 rounded-md border border-emerald-200 bg-emerald-50/70 p-3 dark:border-emerald-900 dark:bg-emerald-950/30">
                                        <p className="text-sm font-medium">Approved</p>
                                        <ApprovedRequests items={approvedRequests} />
                                    </div>
                                ) : null}
                            </div>
                            <div className="space-y-2">
                                <InputLabel htmlFor="notes" value="Notes" />
                                <RichTextEditor id="notes" compact showPlaceholders={false} value={notesToHtml(form.data.notes)} onChange={(html) => form.setData('notes', html)} error={errors.notes} />
                                <InputError message={errors.notes} />
                            </div>
                        </div>
                    </FormSection>
                </form>
                <Dialog open={contractorOpen} onOpenChange={setContractorOpen}>
                    <DialogContent className="flex max-h-[calc(100dvh-2rem)] max-w-3xl flex-col gap-0 overflow-hidden p-0 sm:max-w-3xl sm:p-0">
                        <DialogHeader className="shrink-0 border-b border-border px-4 pt-4 pr-16 pb-4 sm:px-6 sm:pt-6">
                            <DialogTitle>New contractor</DialogTitle>
                            <DialogDescription>Save the company in Contractors. The next lead can pick the same record.</DialogDescription>
                        </DialogHeader>
                        <div className="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-4 sm:px-6">
                            <section className="grid gap-4 rounded-xl border border-sky-200 bg-sky-50/70 p-4 dark:border-sky-900/60 dark:bg-sky-950/30 sm:grid-cols-2 sm:p-5">
                                <h3 className="flex items-center gap-2 text-base font-semibold text-foreground sm:col-span-2">
                                    <Building2Icon className="size-5 text-sky-600 dark:text-sky-300" aria-hidden="true" />
                                    Company information
                                </h3>
                                <div className="space-y-2 sm:col-span-2">
                                    <InputLabel htmlFor="new-contractor-role" value="Who is this?" />
                                    <select id="new-contractor-role" value={contractorDraft.role} className={selectClass} onChange={(event) => setContractorDraft((current) => ({ ...current, role: event.target.value }))}>
                                        {partyRoles.map((role) => (
                                            <option key={role.value} value={role.value}>{role.label}</option>
                                        ))}
                                    </select>
                                </div>
                                <div className="space-y-2">
                                    <InputLabel htmlFor="new-contractor-name" value="Company name" />
                                    <TextInput id="new-contractor-name" value={contractorDraft.name} className={fieldClass} onChange={(event) => setContractorDraft((current) => ({ ...current, name: event.target.value }))} />
                                    <InputError message={contractorErrors.name} />
                                </div>
                                <div className="space-y-2">
                                    <InputLabel htmlFor="new-contractor-website" value="Website" />
                                    <TextInput id="new-contractor-website" type="url" value={contractorDraft.website} className={fieldClass} placeholder="https://" onChange={(event) => setContractorDraft((current) => ({ ...current, website: event.target.value }))} />
                                    <InputError message={contractorErrors.website} />
                                </div>
                            </section>
                            <section className="grid gap-4 rounded-xl border border-violet-200 bg-violet-50/70 p-4 dark:border-violet-900/60 dark:bg-violet-950/30 sm:grid-cols-2 sm:p-5">
                                <h3 className="flex items-center gap-2 text-base font-semibold text-foreground sm:col-span-2">
                                    <MapPinIcon className="size-5 text-violet-600 dark:text-violet-300" aria-hidden="true" />
                                    Address
                                </h3>
                                <div className="space-y-2 sm:col-span-2">
                                    <InputLabel htmlFor="new-contractor-address" value="Street" />
                                    <AddressAutocomplete
                                        id="new-contractor-address"
                                        value={contractorDraft.address_line_1}
                                        className={fieldClass}
                                        autofill={{
                                            street: 'new-contractor-address',
                                            city: 'new-contractor-city',
                                            state: 'new-contractor-state',
                                            postcode: 'new-contractor-postal',
                                        }}
                                        onChange={(value) => setContractorDraft((current) => ({ ...current, address_line_1: value }))}
                                        onSelect={(suggestion) => setContractorDraft((current) => ({
                                            ...current,
                                            address_line_1: suggestion.address_line1 || suggestion.label,
                                            city: suggestion.city || current.city,
                                            state: suggestion.state || current.state,
                                            postal_code: suggestion.postcode || current.postal_code,
                                        }))}
                                    />
                                    <InputError message={contractorErrors.address_line_1} />
                                </div>
                                <div className="space-y-2">
                                    <InputLabel htmlFor="new-contractor-city" value="City" />
                                    <TextInput id="new-contractor-city" value={contractorDraft.city} className={fieldClass} onChange={(event) => setContractorDraft((current) => ({ ...current, city: event.target.value }))} />
                                    <InputError message={contractorErrors.city} />
                                </div>
                                <div className="grid grid-cols-2 gap-4">
                                    <div className="space-y-2">
                                        <InputLabel htmlFor="new-contractor-state" value="State" />
                                        <TextInput id="new-contractor-state" value={contractorDraft.state} maxLength={2} className={fieldClass} onChange={(event) => setContractorDraft((current) => ({ ...current, state: event.target.value.toUpperCase() }))} />
                                        <InputError message={contractorErrors.state} />
                                    </div>
                                    <div className="space-y-2">
                                        <InputLabel htmlFor="new-contractor-postal" value="Postal code" />
                                        <TextInput id="new-contractor-postal" value={contractorDraft.postal_code} className={fieldClass} onChange={(event) => setContractorDraft((current) => ({ ...current, postal_code: event.target.value }))} />
                                        <InputError message={contractorErrors.postal_code} />
                                    </div>
                                </div>
                            </section>
                            <section className="grid gap-4 rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 dark:border-emerald-900/60 dark:bg-emerald-950/30 sm:grid-cols-2 sm:p-5">
                                <div className="sm:col-span-2">
                                    <h3 className="flex items-center gap-2 text-base font-semibold text-foreground">
                                        <UsersIcon className="size-5 text-emerald-600 dark:text-emerald-300" aria-hidden="true" />
                                        Contact information
                                    </h3>
                                    <p className="mt-1 text-sm text-muted-foreground">The primary person for this contractor. You can add more contacts later.</p>
                                </div>
                                <div className="space-y-2">
                                    <InputLabel htmlFor="new-contractor-contact" value="Contact name" />
                                    <TextInput id="new-contractor-contact" value={contractorDraft.contact_name} className={fieldClass} onChange={(event) => setContractorDraft((current) => ({ ...current, contact_name: event.target.value }))} />
                                    <InputError message={contractorErrors['contacts.0.name']} />
                                </div>
                                <div className="space-y-2">
                                    <InputLabel htmlFor="new-contractor-email" value="Email address" />
                                    <TextInput id="new-contractor-email" type="email" value={contractorDraft.email} className={fieldClass} onChange={(event) => setContractorDraft((current) => ({ ...current, email: event.target.value }))} />
                                    <InputError message={contractorErrors['contacts.0.email']} />
                                </div>
                                <div className="space-y-2">
                                    <InputLabel htmlFor="new-contractor-phone" value="Phone number" />
                                    <PhoneInput id="new-contractor-phone" value={contractorDraft.phone} className={fieldClass} onValueChange={(phone) => setContractorDraft((current) => ({ ...current, phone }))} />
                                    <InputError message={contractorErrors['contacts.0.phone_number']} />
                                </div>
                                <div className="space-y-2">
                                    <InputLabel htmlFor="new-contractor-phone-type" value="Phone type" />
                                    <select
                                        id="new-contractor-phone-type"
                                        value={contractorDraft.phone_type}
                                        className={selectClass}
                                        onChange={(event) => setContractorDraft((current) => ({ ...current, phone_type: event.target.value }))}
                                    >
                                        <option value="">Select a type</option>
                                        {phoneTypes.map((type) => (
                                            <option key={type} value={type}>{phoneTypeLabel(type)}</option>
                                        ))}
                                    </select>
                                    <InputError message={contractorErrors['contacts.0.phone_type']} />
                                </div>
                            </section>
                        </div>
                        <DialogFooter className="shrink-0 border-t border-border px-4 py-4 sm:px-6">
                            <Button type="button" variant="outline" onClick={() => setContractorOpen(false)}>Cancel</Button>
                            <Button type="button" variant="create" disabled={contractorSaving} onClick={saveContractor}>{contractorSaving ? 'Saving…' : 'Save contractor'}</Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </AuthenticatedLayout>
    );
}
