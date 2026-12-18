import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button } from '@/Components/ui/button';
import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import ConvertJobDialog, { type ConvertKind } from './Partials/ConvertJobDialog';
import { FolderPlusIcon, RulerIcon } from 'lucide-react';
import ProjectControlForm, { type ConnectedTakeoff, type ControlDraft, type ControlTerms } from './Partials/ProjectControlForm';
import type { ScheduledReminder } from './Partials/ReminderCards';
import type { ReminderPerson } from './Partials/ReminderDialog';

type HistoryLink = {
    source_urls: string[];
};

type BidVersionRow = HistoryLink & {
    version_label: string | null;
    quote_date: string | null;
    quoted_value: string | null;
    pricing_class: string | null;
    is_current: boolean;
    is_additive: boolean;
    scope_notes: string | null;
};

type LostBidRow = HistoryLink & {
    project_name: string | null;
    customer_company: string | null;
    closed_date: string | null;
    bid_value: string | null;
    supplier_cost: string | null;
    loss_reason: string | null;
    competitor_info: string | null;
    lessons_learned: string | null;
};

type HoldBidRow = HistoryLink & {
    project_name: string | null;
    customer_company: string | null;
    hold_date: string | null;
    last_contact_date: string | null;
    bid_value: string | null;
    hold_reason: string | null;
    reactivation_notes: string | null;
    next_check_in_date: string | null;
};

type JobHistory = {
    versions: BidVersionRow[];
    lost: LostBidRow[];
    hold: HoldBidRow[];
};

const emptyHistory: JobHistory = { versions: [], lost: [], hold: [] };

const historyDate = (value: string | null) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value ?? '');

    return match ? `${match[2]}/${match[3]}/${match[1]}` : '—';
};

const historyMoney = (value: string | null) => {
    if (value === null || value === '') {
        return '—';
    }

    return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(Number(value));
};

function HistoryLinks({ urls }: { urls: string[] }) {
    if (urls.length === 0) {
        return null;
    }

    return (
        <div className="mt-1 flex flex-col gap-1">
            {urls.map((url) => (
                <a key={url} href={url} target="_blank" rel="noreferrer" className="truncate text-xs font-medium text-sky-700 hover:underline dark:text-sky-300">
                    {url.replace(/^https?:\/\//, '')}
                </a>
            ))}
        </div>
    );
}

function JobHistorySections({ history }: { history: JobHistory }) {
    const sections = [
        { title: 'Bid versions', count: history.versions.length, empty: 'No bid versions have been imported for this job.' },
        { title: 'Lost bids', count: history.lost.length, empty: 'No lost-bid history has been imported for this job.' },
        { title: 'On hold bids', count: history.hold.length, empty: 'No on-hold history has been imported for this job.' },
    ];

    return (
        <section className="space-y-3">
            <h3 className="text-base font-semibold text-foreground">Imported history</h3>
            {sections.map((section, index) => (
                <details key={section.title} className="rounded-lg border border-emerald-200 bg-card dark:border-emerald-900" open={index === 0 && section.count > 0}>
                    <summary className="cursor-pointer px-4 py-3 text-sm font-medium text-foreground">
                        {section.title} <span className="text-muted-foreground">({section.count})</span>
                    </summary>
                    <div className="border-t border-border px-4 py-3 text-sm">
                        {section.count === 0 ? <p className="text-muted-foreground">{section.empty}</p> : null}
                        {index === 0 ? history.versions.map((row) => (
                            <article key={`${row.version_label}-${row.quote_date}`} className="border-b border-border py-3 last:border-b-0">
                                <p className="font-medium text-foreground">{row.version_label || 'Version'}</p>
                                <p className="text-muted-foreground">{historyDate(row.quote_date)} · {historyMoney(row.quoted_value)} · {row.is_current ? 'Current' : 'Earlier'} · {row.is_additive ? 'Additive' : 'Not added to the project total'}</p>
                                {row.scope_notes ? <p className="mt-1 text-foreground">{row.scope_notes}</p> : null}
                                <HistoryLinks urls={row.source_urls ?? []} />
                            </article>
                        )) : null}
                        {index === 1 ? history.lost.map((row) => (
                            <article key={`${row.closed_date}-${row.project_name}`} className="border-b border-border py-3 last:border-b-0">
                                <p className="font-medium text-foreground">{row.project_name || 'Lost bid'}</p>
                                <p className="text-muted-foreground">{row.customer_company || 'Customer not set'} · {historyDate(row.closed_date)} · {historyMoney(row.bid_value)}</p>
                                {row.loss_reason ? <p className="mt-1 text-foreground">{row.loss_reason}</p> : null}
                                {row.competitor_info ? <p className="text-muted-foreground">Competitor: {row.competitor_info}</p> : null}
                                {row.lessons_learned ? <p className="text-foreground">{row.lessons_learned}</p> : null}
                                <HistoryLinks urls={row.source_urls ?? []} />
                            </article>
                        )) : null}
                        {index === 2 ? history.hold.map((row) => (
                            <article key={`${row.hold_date}-${row.project_name}`} className="border-b border-border py-3 last:border-b-0">
                                <p className="font-medium text-foreground">{row.project_name || 'On hold bid'}</p>
                                <p className="text-muted-foreground">{row.customer_company || 'Customer not set'} · Held {historyDate(row.hold_date)} · Next check {historyDate(row.next_check_in_date)} · {historyMoney(row.bid_value)}</p>
                                {row.hold_reason ? <p className="mt-1 text-foreground">{row.hold_reason}</p> : null}
                                {row.reactivation_notes ? <p className="text-foreground">{row.reactivation_notes}</p> : null}
                                <HistoryLinks urls={row.source_urls ?? []} />
                            </article>
                        )) : null}
                    </div>
                </details>
            ))}
        </section>
    );
}

export default function Edit({ control, people, terms, connectedTakeoff = null, reminders = [], projectUrl = null, canCreateProject = false, canCreateTakeoff = false, history = emptyHistory }: { projectUrl?: string | null; canCreateProject?: boolean; canCreateTakeoff?: boolean; control: ControlDraft & { uuid: string }; people: ReminderPerson[]; terms: ControlTerms; connectedTakeoff?: ConnectedTakeoff | null; reminders?: ScheduledReminder[]; history?: JobHistory }) {
    const [convert, setConvert] = useState<ConvertKind | null>(null);

    return (
        <AuthenticatedLayout
            fullWidth
            header={
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div>
                    <nav aria-label="Breadcrumb" className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                        <span>Work</span>
                        <span>/</span>
                        <Link href={route('admin.project-control.index')} className="transition hover:text-foreground">
                            Project control
                        </Link>
                        <span>/</span>
                        <span className="text-foreground">Edit</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        Edit job
                    </h2>
                  </div>
                </div>
            }
        >
            <Head title={control.name || 'Edit job'} />
            <div className="space-y-4 px-4 py-6 sm:space-y-6 sm:px-6 sm:py-8 lg:px-8">
                <ProjectControlForm
                    action={route('admin.project-control.update', control.uuid)}
                    method="patch"
                    control={control}
                    people={people}
                    terms={terms}
                    connectedTakeoff={connectedTakeoff}
                    reminders={reminders}
                >
                <section className="rounded-lg border border-emerald-200 bg-emerald-50/70 p-3 dark:border-emerald-900 dark:bg-emerald-950/30 sm:p-4">
                    <h3 className="text-base font-semibold text-foreground">Convert this job</h3>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Turn this job into a project and a takeoff without leaving this page. Save any edits below first.
                    </p>
                    <div className="mt-4 grid gap-3 md:grid-cols-2">
                        <div className="rounded-lg border border-border bg-background p-3">
                            <p className="text-sm font-medium text-foreground">Project</p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {projectUrl ? 'This job already has a project.' : 'Creates a project with the name, location, value, customer and notes from this job.'}
                            </p>
                            <div className="mt-3">
                                {projectUrl ? (
                                    <Button asChild variant="outline" className="min-h-11 w-full sm:w-auto">
                                        <Link href={projectUrl}><FolderPlusIcon data-icon="inline-start" />View project</Link>
                                    </Button>
                                ) : (
                                    <Button
                                        type="button"
                                        className="min-h-11 w-full sm:w-auto"
                                        disabled={!canCreateProject}
                                        onClick={() => setConvert('project')}
                                    >
                                        <FolderPlusIcon data-icon="inline-start" />
                                        Convert to project
                                    </Button>
                                )}
                            </div>
                        </div>
                        <div className="rounded-lg border border-border bg-background p-3">
                            <p className="text-sm font-medium text-foreground">Takeoff</p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {connectedTakeoff
                                    ? `Connected takeoff: ${connectedTakeoff.title}.`
                                    : 'Creates a takeoff from this job’s openings. A project is created first if the job has none.'}
                            </p>
                            <div className="mt-3">
                                {connectedTakeoff ? (
                                    <Button asChild variant="outline" className="min-h-11 w-full sm:w-auto">
                                        <Link href={connectedTakeoff.url}><RulerIcon data-icon="inline-start" />Open takeoff</Link>
                                    </Button>
                                ) : (
                                    <Button
                                        type="button"
                                        className="min-h-11 w-full sm:w-auto"
                                        disabled={!canCreateTakeoff}
                                        onClick={() => setConvert('takeoff')}
                                    >
                                        <RulerIcon data-icon="inline-start" />
                                        Convert to takeoff
                                    </Button>
                                )}
                            </div>
                        </div>
                    </div>
                </section>
                </ProjectControlForm>
                <JobHistorySections history={history} />
            </div>
            <ConvertJobDialog kind={convert} jobUuid={control.uuid} jobLabel={control.job_code} onClose={() => setConvert(null)} />
        </AuthenticatedLayout>
    );
}
