import ActionHint from '@/Components/ActionHint';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import PaginationNav from '@/Components/PaginationNav';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { EyeIcon, PenLineIcon, PlusIcon, SearchIcon } from 'lucide-react';
import { FormEvent, Fragment, useState } from 'react';

type MeetingRow = {
    id: number;
    uuid: string;
    meeting_date: string | null;
    meeting_time: string | null;
    project_name: string | null;
    project_number: string | null;
    foreman_name: string | null;
    topic_title: string | null;
    osha_code: string | null;
    installation_type: string | null;
    signed_count: number;
    attendee_count: number;
};

type Paginator = {
    data: MeetingRow[];
    current_page: number;
    from: number | null;
    last_page: number;
    per_page: number;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
};

type IndexProps = {
    filters: { search: string; date: string; project_id: string; installation_type: string };
    meetings: Paginator;
    projects: { id: number; project_number: string | null; name: string }[];
    installationTypes: string[];
    canManage: boolean;
};

const headerCell = 'sticky top-0 z-20 border-b border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200';

export default function Index({ filters, meetings, projects, installationTypes }: IndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [date, setDate] = useState(filters.date ?? '');
    const [projectId, setProjectId] = useState(filters.project_id ?? '');
    const [installation, setInstallation] = useState(filters.installation_type ?? '');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            route('admin.osha-meetings.index'),
            { search, date, project_id: projectId, installation_type: installation },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <nav className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <span>Field operations</span>
                            <span>/</span>
                            <Link href={route('admin.osha-sections.index')} className="transition hover:text-foreground">
                                OSHA meetings
                            </Link>
                            <span>/</span>
                            <span className="text-foreground">Daily logs</span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Daily OSHA meetings
                        </h2>
                    </div>
                    <Button asChild variant="create">
                        <Link href={route('admin.osha-meetings.create')}>
                            <PlusIcon className="size-4" />
                            Record meeting
                        </Link>
                    </Button>
                </div>
            }
        >
            <Head title="Daily OSHA meetings" />
            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <Card className="border-sky-200 shadow-sm dark:border-sky-900">
                        <CardHeader className="gap-4">
                            <div>
                                <CardTitle className="flex items-center gap-2">
                                    <PenLineIcon className="size-4 text-sky-600 dark:text-sky-300" />
                                    Meeting log
                                </CardTitle>
                                <CardDescription>
                                    Search by project, foreman, topic, or the name that was signed.
                                </CardDescription>
                            </div>
                            <form onSubmit={submit} className="flex flex-col gap-2 lg:flex-row lg:items-center">
                                <ListSearchInput
                                    value={search}
                                    onChange={setSearch}
                                    onClear={() => {
                                        setSearch('');
                                        router.get(route('admin.osha-meetings.index'), {}, { preserveState: true, replace: true });
                                    }}
                                    placeholder="Search meetings"
                                />
                                <input
                                    type="date"
                                    aria-label="Meeting date"
                                    value={date}
                                    onChange={(event) => setDate(event.target.value)}
                                    className="h-11 rounded-md border border-border bg-background px-3 text-sm text-foreground"
                                />
                                <select
                                    value={projectId}
                                    aria-label="Project"
                                    onChange={(event) => setProjectId(event.target.value)}
                                    className="h-11 rounded-md border border-border bg-background px-3 text-sm text-foreground"
                                >
                                    <option value="">All projects</option>
                                    {projects.map((project) => (
                                        <option key={project.id} value={project.id}>{project.name}</option>
                                    ))}
                                </select>
                                <select
                                    value={installation}
                                    aria-label="Installation type"
                                    onChange={(event) => setInstallation(event.target.value)}
                                    className="h-11 rounded-md border border-border bg-background px-3 text-sm text-foreground"
                                >
                                    <option value="">All installation types</option>
                                    {installationTypes.map((type) => (
                                        <option key={type} value={type}>{type}</option>
                                    ))}
                                </select>
                                <Button type="submit" className={`${listSearchButtonClassName} bg-emerald-600 text-white hover:bg-emerald-700`}>
                                    <SearchIcon data-icon="inline-start" />
                                    Search
                                </Button>
                            </form>
                        </CardHeader>
                        <CardContent>
                            <div className="max-h-[calc(100dvh-12rem)] overflow-auto rounded-lg border border-border">
                                <div className="grid min-w-[80rem] grid-cols-[9rem_16rem_12rem_18rem_12rem_7rem_6rem] text-sm">
                                    <div className="sticky left-0 top-0 z-30 border-b border-r border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                                        Date
                                    </div>
                                    {['Project', 'Foreman', 'Topic', 'Installation', 'Signed'].map((label) => (
                                        <div key={label} className={headerCell}>{label}</div>
                                    ))}
                                    <div className={`${headerCell} text-right`}>Actions</div>
                                    {meetings.data.length === 0 ? (
                                        <p className="col-span-full px-4 py-8 text-sm text-muted-foreground">
                                            No daily meetings match that search.
                                        </p>
                                    ) : (
                                        meetings.data.map((meeting) => (
                                            <Fragment key={meeting.uuid}>
                                                <div className="sticky left-0 z-10 border-b border-r border-border bg-card px-4 py-4 font-medium text-foreground">
                                                    {meeting.meeting_date}
                                                    {meeting.meeting_time ? (
                                                        <p className="text-xs font-normal text-muted-foreground">{meeting.meeting_time}</p>
                                                    ) : null}
                                                </div>
                                                <div className="flex items-center border-b border-border px-4 py-4 text-foreground">
                                                    {meeting.project_number ? `${meeting.project_number} · ` : ''}
                                                    {meeting.project_name || '—'}
                                                </div>
                                                <div className="flex items-center border-b border-border px-4 py-4 text-muted-foreground">
                                                    {meeting.foreman_name || '—'}
                                                </div>
                                                <div className="flex items-center border-b border-border px-4 py-4 text-foreground">
                                                    <span>
                                                        {meeting.topic_title || '—'}
                                                        {meeting.osha_code ? (
                                                            <span className="mt-1 block text-xs text-muted-foreground">{meeting.osha_code}</span>
                                                        ) : null}
                                                    </span>
                                                </div>
                                                <div className="flex items-center border-b border-border px-4 py-4 text-muted-foreground">
                                                    {meeting.installation_type || '—'}
                                                </div>
                                                <div className="flex items-center border-b border-border px-4 py-4 text-muted-foreground">
                                                    {meeting.signed_count}/{meeting.attendee_count}
                                                </div>
                                                <div className="flex items-center justify-end border-b border-border px-4 py-4">
                                                    <ActionHint hint="Open this meeting">
                                                        <Button variant="outline" size="icon-sm" asChild>
                                                            <Link href={route('admin.osha-meetings.show', meeting.uuid)} aria-label="Open this meeting">
                                                                <EyeIcon className="size-4" />
                                                            </Link>
                                                        </Button>
                                                    </ActionHint>
                                                </div>
                                            </Fragment>
                                        ))
                                    )}
                                </div>
                            </div>
                            {meetings.last_page > 1 && (
                                <div className="mt-4">
                                    <PaginationNav paginator={meetings} itemLabel="meetings" />
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
