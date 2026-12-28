import ActionHint from '@/Components/ActionHint';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import PaginationNav from '@/Components/PaginationNav';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { EditIcon, EyeIcon, PenLineIcon, PlusIcon, SearchIcon } from 'lucide-react';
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
    crew?: { name: string; position?: string | null; skills?: string[] }[];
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

const headerCell = 'sticky top-0 z-20 min-w-0 border-b border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200';
const bodyCell = 'min-w-0 border-b border-border px-4 py-4 break-words';

function CrewTree({ people }: { people: { name: string; position?: string | null; skills?: string[] }[] }) {
    if (people.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    const [foreman, ...employees] = people;

    return (
        <div className="min-w-0 leading-5">
            <p className="break-words font-semibold text-foreground">
                {foreman.name}
                <span className="ml-1 font-medium text-emerald-700 dark:text-emerald-300">(Foreman)</span>
            </p>
            {employees.length > 0 && (
                <table className="mt-2 w-full table-fixed border-0 border-separate border-spacing-0 bg-transparent text-left text-xs text-foreground">
                    <thead>
                        <tr className="text-[11px] uppercase tracking-wide text-muted-foreground">
                            <th className="w-[34%] border-0 bg-transparent px-0 py-1 font-medium">Name</th>
                            <th className="w-[28%] border-0 bg-transparent px-2 py-1 font-medium">Position</th>
                            <th className="border-0 bg-transparent px-0 py-1 font-medium">Skills</th>
                        </tr>
                    </thead>
                    <tbody>
                        {employees.map((person, index) => (
                            <tr key={`${person.name}-${index}`}>
                                <td className="border-0 bg-transparent py-1 pr-2 align-top break-words">
                                    <span className="mr-1 font-mono text-emerald-700/80 dark:text-emerald-300/80" aria-hidden="true">
                                        {index === employees.length - 1 ? '└─' : '├─'}
                                    </span>
                                    {person.name}
                                </td>
                                <td className="border-0 bg-transparent px-2 py-1 align-top break-words text-muted-foreground">{person.position || '—'}</td>
                                <td className="border-0 bg-transparent py-1 align-top break-words text-muted-foreground">
                                    {person.skills && person.skills.length > 0 ? person.skills.join(', ') : '—'}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </div>
    );
}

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
                    <Card className="w-full border-sky-200 shadow-sm dark:border-sky-900">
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
                            <form onSubmit={submit} className="flex w-full min-w-0 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                                <ListSearchInput
                                    value={search}
                                    onChange={setSearch}
                                    onClear={() => {
                                        setSearch('');
                                        router.get(route('admin.osha-meetings.index'), {}, { preserveState: true, replace: true });
                                    }}
                                    placeholder="Search meetings"
                                    className="max-w-full sm:shrink-0"
                                />
                                <input
                                    type="date"
                                    aria-label="Meeting date"
                                    value={date}
                                    onChange={(event) => setDate(event.target.value)}
                                    className="h-11 w-full min-w-0 max-w-full shrink-0 rounded-md border border-border bg-background px-3 text-sm text-foreground sm:w-44"
                                />
                                <select
                                    value={projectId}
                                    aria-label="Project"
                                    onChange={(event) => setProjectId(event.target.value)}
                                    className="h-11 w-full min-w-0 max-w-full rounded-md border border-border bg-background px-3 text-sm text-foreground sm:w-auto sm:max-w-xs sm:flex-1"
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
                                    className="h-11 w-full min-w-0 max-w-full shrink-0 rounded-md border border-border bg-background px-3 text-sm text-foreground sm:w-auto sm:min-w-[14rem] sm:max-w-sm"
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
                            <div className="scroll-edge w-full max-h-[calc(100dvh-12rem)] overflow-auto rounded-lg border border-border">
                                <div className="grid w-full min-w-[72rem] grid-cols-[minmax(7.5rem,0.7fr)_minmax(11rem,1.2fr)_minmax(22rem,2.2fr)_minmax(11rem,1.3fr)_minmax(8.5rem,0.9fr)_minmax(5rem,0.45fr)_7.5rem] text-sm">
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
                                                <div className="sticky left-0 z-10 min-w-0 border-b border-r border-border bg-card px-4 py-4 font-medium text-foreground">
                                                    {meeting.meeting_date}
                                                    {meeting.meeting_time ? (
                                                        <p className="text-xs font-normal text-muted-foreground">{meeting.meeting_time}</p>
                                                    ) : null}
                                                </div>
                                                <div className={`${bodyCell} text-foreground`}>
                                                    {meeting.project_number ? `${meeting.project_number} · ` : ''}
                                                    {meeting.project_name || '—'}
                                                </div>
                                                <div className={bodyCell}>
                                                    <CrewTree people={meeting.crew?.length ? meeting.crew : (meeting.foreman_name ? [{ name: meeting.foreman_name }] : [])} />
                                                </div>
                                                <div className={`${bodyCell} text-foreground`}>
                                                    <span className="min-w-0 break-words">
                                                        {meeting.topic_title || '—'}
                                                        {meeting.osha_code ? (
                                                            <span className="mt-1 block text-xs text-muted-foreground">{meeting.osha_code}</span>
                                                        ) : null}
                                                    </span>
                                                </div>
                                                <div className={`${bodyCell} text-muted-foreground`}>
                                                    {meeting.installation_type || '—'}
                                                </div>
                                                <div className={`${bodyCell} text-muted-foreground`}>
                                                    {meeting.signed_count}/{meeting.attendee_count}
                                                </div>
                                                <div className={`${bodyCell} flex justify-end gap-1.5`}>
                                                    <ActionHint hint="Open this meeting">
                                                        <Button variant="outline" size="icon-sm" asChild>
                                                            <Link href={route('admin.osha-meetings.show', meeting.uuid)} aria-label="Open this meeting">
                                                                <EyeIcon className="size-4" />
                                                            </Link>
                                                        </Button>
                                                    </ActionHint>
                                                    <ActionHint hint="Edit this meeting">
                                                        <Button
                                                            variant="outline"
                                                            size="icon-sm"
                                                            className="border-amber-200 text-amber-600 hover:bg-amber-50 hover:text-amber-700 dark:border-amber-800/60 dark:text-amber-400 dark:hover:bg-amber-950/40"
                                                            asChild
                                                        >
                                                            <Link href={route('admin.osha-meetings.edit', meeting.uuid)} aria-label="Edit this meeting">
                                                                <EditIcon className="size-4" />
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
