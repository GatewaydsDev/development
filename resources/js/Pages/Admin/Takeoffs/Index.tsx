import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { EntityMark, ManagementCard, ManagementHeader, ManagementPage, managementCell } from '@/Components/ManagementIndex';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import PaginationNav, { type Paginator } from '@/Components/PaginationNav';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Head, Link, router } from '@inertiajs/react';
import { FilterIcon, PlusIcon } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { marginLabel, money, statusLabel, type TakeoffAbilities, type TakeoffSummary } from './types';
import { NdaBadge } from '@/Components/NdaFields';

const takeoffHead = 'whitespace-normal px-3 py-3 text-left align-bottom text-xs font-semibold uppercase tracking-wide text-muted-foreground';

type Props = {
    filters: { search: string; status: string; project_id: string | number };
    takeoffs: Paginator & { data: TakeoffSummary[] };
    projects: { id: number; name: string; project_number: string | null }[];
    can: TakeoffAbilities;
};

export default function Index({ filters, takeoffs, projects, can }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [projectId, setProjectId] = useState(String(filters.project_id ?? ''));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(route('admin.takeoffs.index'), { search, status, project_id: projectId }, { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={
                <ManagementHeader
                    section="Administration"
                    title="Takeoffs"
                    action={can.create ? (
                        <Button asChild variant="create">
                            <Link href={route('admin.takeoffs.create')}>
                                <PlusIcon data-icon="inline-start" />
                                Add new
                            </Link>
                        </Button>
                    ) : null}
                />
            }>
            <Head title="Takeoffs" />
            <ManagementPage>
                <ManagementCard
                    title="Takeoffs"
                    description="Search, review, and update internal door and window counts. Approval means the takeoff was reviewed internally."
                    stackToolbar
                    toolbar={(
                <form onSubmit={submit} className="grid w-full min-w-0 grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-[minmax(12rem,1.4fr)_minmax(8.5rem,0.7fr)_minmax(12rem,1.1fr)_auto] xl:items-center">
                    <ListSearchInput
                        className="w-full sm:col-span-2 sm:w-full xl:col-span-1"
                        value={search}
                        onChange={setSearch}
                        onClear={() =>
                            router.get(
                                route('admin.takeoffs.index'),
                                { status, project_id: projectId },
                                { preserveState: true },
                            )
                        }
                        placeholder="Search title or project"
                    />
                    <select className="h-11 w-full min-w-[12rem] rounded-md border border-border bg-background px-3 text-sm text-foreground" value={status} onChange={(event) => setStatus(event.target.value)}>
                        <option value="">All statuses</option>
                        {Object.entries(statusLabel).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                    </select>
                    <select className="h-11 w-full min-w-[12rem] rounded-md border border-border bg-background px-3 text-sm text-foreground" value={projectId} onChange={(event) => setProjectId(event.target.value)}>
                        <option value="">All projects</option>
                        {projects.map((project) => <option key={project.id} value={project.id}>{project.project_number ? `${project.project_number} — ` : ''}{project.name}</option>)}
                    </select>
                    <Button type="submit" variant="outline" className={`${listSearchButtonClassName} w-full sm:col-span-2 sm:w-full xl:col-span-1 xl:w-auto`}>
                        <FilterIcon data-icon="inline-start" />
                        Search
                    </Button>
                </form>
                    )}
                >
                <div className="min-w-0 max-w-full overflow-x-auto overscroll-x-contain">
                    <table className="w-full min-w-[36rem] table-fixed text-sm sm:min-w-[44rem] lg:min-w-full">
                        <thead>
                            <tr className="border-b text-left">
                                <th className={`${takeoffHead} w-[22%]`}>Takeoff</th>
                                <th className={`${takeoffHead} w-[18%]`}>Project</th>
                                <th className={takeoffHead}>Revision</th>
                                <th className={takeoffHead}>Status</th>
                                <th className={`${takeoffHead} w-[16%]`}>Next step</th>
                                {can.viewListOpenings ? <th className={takeoffHead}>Openings</th> : null}
                                {can.viewListSelling ? <th className={takeoffHead}>Estimated selling</th> : null}
                                <th className={takeoffHead}>Updated</th>
                            </tr>
                        </thead>
                        <tbody>
                            {takeoffs.data.map((takeoff) => (
                                <tr key={takeoff.uuid} className="align-top">
                                    <td className={`${managementCell} align-top`}>
                                        <Link href={route('admin.takeoffs.show', takeoff.uuid)} className="block min-w-0">
                                            <EntityMark wrap name={takeoff.title} subtitle={takeoff.project?.name} seed={takeoff.uuid.length} />
                                            {takeoff.nda ? <span className="mt-1 inline-flex"><NdaBadge /></span> : null}
                                        </Link>
                                    </td>
                                    <td className={`${managementCell} align-top`}>
                                        {takeoff.project ? (
                                            <div className="flex min-w-0 flex-col gap-0.5">
                                                <p className="break-words font-medium leading-5 text-foreground">{takeoff.project.name}</p>
                                                {takeoff.project.project_number ? (
                                                    <p className="break-all text-xs leading-4 text-muted-foreground">{takeoff.project.project_number}</p>
                                                ) : null}
                                            </div>
                                        ) : '—'}
                                    </td>
                                    <td className={`${managementCell} align-middle tabular-nums`}>
                                        <span className="break-words">{takeoff.revision_number}{takeoff.revision_label ? ` ${takeoff.revision_label}` : ''}</span>
                                    </td>
                                    <td className={`${managementCell} align-middle`}>
                                        <Badge variant="outline" className="h-auto whitespace-normal text-left">{statusLabel[takeoff.status] ?? takeoff.status}</Badge>
                                    </td>
                                    <td className={`${managementCell} align-top`}>
                                        <Link className="block min-w-0 break-words font-medium leading-5 text-emerald-800 dark:text-emerald-200" href={route('admin.takeoffs.show', takeoff.uuid)}>{takeoff.guide?.next ?? 'Open the takeoff'}</Link>
                                    </td>
                                    {can.viewListOpenings ? <td className={`${managementCell} align-middle tabular-nums`}>{takeoff.opening_count ?? '—'}</td> : null}
                                    {can.viewListSelling ? (
                                        <td className={`${managementCell} align-middle tabular-nums`}>
                                            {takeoff.estimate ? (
                                                <span className="break-words" title={`Estimated cost ${money(takeoff.estimate.cost)}, profit ${money(takeoff.estimate.profit)}, margin ${marginLabel(takeoff.estimate.margin)}`}>
                                                    {money(takeoff.estimate.selling)}
                                                </span>
                                            ) : '—'}
                                        </td>
                                    ) : null}
                                    <td className={`${managementCell} align-middle tabular-nums`}>
                                        <span className="break-words">{takeoff.updated_at || '—'}</span>
                                    </td>
                                </tr>
                            ))}
                            {takeoffs.data.length === 0 ? (
                                <tr><td className="px-3 py-6 text-muted-foreground" colSpan={6 + (can.viewListOpenings ? 1 : 0) + (can.viewListSelling ? 1 : 0)}>No takeoffs yet.</td></tr>
                            ) : null}
                        </tbody>
                    </table>
                </div>
                    <PaginationNav paginator={takeoffs} itemLabel="takeoffs" />
                </ManagementCard>
            </ManagementPage>
        </AuthenticatedLayout>
    );
}
