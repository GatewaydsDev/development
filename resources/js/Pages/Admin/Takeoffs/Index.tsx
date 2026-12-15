import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { EntityMark, ManagementCard, ManagementHeader, ManagementPage, managementCell, managementHeadCell } from '@/Components/ManagementIndex';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import PaginationNav, { type Paginator } from '@/Components/PaginationNav';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Head, Link, router } from '@inertiajs/react';
import { FilterIcon, PlusIcon } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { marginLabel, money, statusLabel, type TakeoffAbilities, type TakeoffSummary } from './types';
import { NdaBadge } from '@/Components/NdaFields';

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
                    toolbar={(
                <form onSubmit={submit} className="flex w-full flex-col gap-2 lg:w-auto lg:flex-row lg:items-center">
                    <ListSearchInput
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
                    <select className="h-11 w-full rounded-md border border-border bg-background px-3 text-sm text-foreground sm:w-44" value={status} onChange={(event) => setStatus(event.target.value)}>
                        <option value="">All statuses</option>
                        {Object.entries(statusLabel).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                    </select>
                    <select className="h-11 w-full max-w-full rounded-md border border-border bg-background px-3 text-sm text-foreground sm:w-64" value={projectId} onChange={(event) => setProjectId(event.target.value)}>
                        <option value="">All projects</option>
                        {projects.map((project) => <option key={project.id} value={project.id}>{project.project_number ? `${project.project_number} — ` : ''}{project.name}</option>)}
                    </select>
                    <Button type="submit" variant="outline" className={listSearchButtonClassName}>
                        <FilterIcon data-icon="inline-start" />
                        Search
                    </Button>
                </form>
                    )}
                >
                <div className="min-w-0 max-w-full overflow-x-auto overscroll-x-contain">
                    <table className="w-full min-w-[72rem] text-sm">
                        <thead>
                            <tr className="border-b text-left">
                                <th className={`${managementHeadCell} min-w-[18rem]`}>Takeoff</th>
                                <th className={`${managementHeadCell} min-w-[16rem]`}>Project</th>
                                <th className={`${managementHeadCell} w-px`}>Revision</th>
                                <th className={`${managementHeadCell} w-px`}>Status</th>
                                <th className={`${managementHeadCell} min-w-[14rem]`}>Next step</th>
                                {can.viewListOpenings ? <th className={`${managementHeadCell} w-px`}>Openings</th> : null}
                                {can.viewListSelling ? <th className={`${managementHeadCell} w-px`}>Estimated selling</th> : null}
                                <th className={`${managementHeadCell} w-px`}>Updated</th>
                            </tr>
                        </thead>
                        <tbody>
                            {takeoffs.data.map((takeoff) => (
                                <tr key={takeoff.uuid} className="align-top">
                                    <td className={`${managementCell} min-w-[18rem] align-top`}>
                                        <Link href={route('admin.takeoffs.show', takeoff.uuid)} className="block max-w-sm">
                                            <EntityMark wrap name={takeoff.title} subtitle={takeoff.project?.name} seed={takeoff.uuid.length} />
                                            {takeoff.nda ? <span className="mt-1 inline-flex"><NdaBadge /></span> : null}
                                        </Link>
                                    </td>
                                    <td className={`${managementCell} min-w-[16rem] align-top`}>
                                        {takeoff.project ? (
                                            <div className="flex max-w-xs flex-col gap-0.5">
                                                <p className="break-words font-medium leading-5 text-foreground">{takeoff.project.name}</p>
                                                {takeoff.project.project_number ? (
                                                    <p className="whitespace-nowrap text-xs leading-4 text-muted-foreground">{takeoff.project.project_number}</p>
                                                ) : null}
                                            </div>
                                        ) : '—'}
                                    </td>
                                    <td className={`${managementCell} w-px whitespace-nowrap align-middle tabular-nums`}>
                                        {takeoff.revision_number}{takeoff.revision_label ? ` ${takeoff.revision_label}` : ''}
                                    </td>
                                    <td className={`${managementCell} w-px whitespace-nowrap align-middle`}>
                                        <Badge variant="outline" className="whitespace-nowrap">{statusLabel[takeoff.status] ?? takeoff.status}</Badge>
                                    </td>
                                    <td className={`${managementCell} min-w-[14rem] align-top`}>
                                        <Link className="block max-w-xs break-words font-medium leading-5 text-emerald-800 dark:text-emerald-200" href={route('admin.takeoffs.show', takeoff.uuid)}>{takeoff.guide?.next ?? 'Open the takeoff'}</Link>
                                    </td>
                                    {can.viewListOpenings ? <td className={`${managementCell} w-px whitespace-nowrap align-middle tabular-nums`}>{takeoff.opening_count ?? '—'}</td> : null}
                                    {can.viewListSelling ? (
                                        <td className={`${managementCell} w-px whitespace-nowrap align-middle tabular-nums`}>
                                            {takeoff.estimate ? (
                                                <span title={`Estimated cost ${money(takeoff.estimate.cost)}, profit ${money(takeoff.estimate.profit)}, margin ${marginLabel(takeoff.estimate.margin)}`}>
                                                    {money(takeoff.estimate.selling)}
                                                </span>
                                            ) : '—'}
                                        </td>
                                    ) : null}
                                    <td className={`${managementCell} w-px whitespace-nowrap align-middle tabular-nums`}>{takeoff.updated_at || '—'}</td>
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
