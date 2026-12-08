import FormSection from '@/Components/ContactDirectory/FormSection';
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
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { PencilIcon, SquarePenIcon, Trash2Icon, UserPlusIcon } from 'lucide-react';
import { useState } from 'react';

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
    status: string;
    status_label: string;
    received_on: string;
    recorded_by?: string | null;
    project_name?: string | null;
    project_uuid?: string | null;
};

const nextStep: Record<string, { text: string; label: string; href: string }> = {
    new: {
        text: 'Send the introduction email and ask for the drawings and the addendums.',
        label: 'Introduction email',
        href: 'compose',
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

export default function Show({ lead }: { lead: Lead }) {
    const [confirmDelete, setConfirmDelete] = useState(false);
    const sender = lead.sender_name || 'Lead';
    const step = nextStep[lead.status] ?? nextStep.new;
    const stepHref = step.href === 'compose'
        ? route('mailbox.index', { compose: 1 })
        : step.href === 'drawings'
            ? route('admin.drawing-scans.index')
            : step.href === 'project' && lead.project_uuid
                ? route('admin.projects.show', lead.project_uuid)
                : route('admin.leads.edit', lead.uuid);

    return (
        <AuthenticatedLayout
            stickyTitle={sender}
            header={(
                <div>
                    <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:gap-2 sm:text-sm">
                        <span>Work</span>
                        <span>/</span>
                        <Link href={route('admin.leads.index')} className="transition hover:text-foreground">Leads</Link>
                        <span>/</span>
                        <span className="text-foreground">{sender}</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{sender}</h2>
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
                        action={(
                            <div className="flex flex-wrap gap-2">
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
                            </div>
                        )}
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
                        <Button asChild className="shrink-0">
                            <Link href={stepHref}>
                                <SquarePenIcon className="size-4" />
                                {step.href === 'project' && !lead.project_uuid ? 'Link a project' : step.label}
                            </Link>
                        </Button>
                    </section>
                    <FormSection title="Information" icon={UserPlusIcon} tone="sky">
                        <p className="whitespace-pre-wrap text-sm">{lead.information || 'No other information yet.'}</p>
                    </FormSection>
                    <div className="grid gap-4 lg:grid-cols-2">
                        <FormSection title="Request" icon={UserPlusIcon} tone="amber">
                            <p className="whitespace-pre-wrap text-sm">{lead.message || 'No request was written down.'}</p>
                        </FormSection>
                        <FormSection title="Notes" icon={UserPlusIcon} tone="violet">
                            <p className="whitespace-pre-wrap text-sm">{lead.notes || 'No notes yet.'}</p>
                        </FormSection>
                    </div>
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
        </AuthenticatedLayout>
    );
}
