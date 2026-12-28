import { isoToMaskedDate } from '@/Components/DateMaskInput';
import { useProjectListRefresh } from '@/hooks/useProjectListRefresh';
import { ManagementStats } from '@/Components/ManagementIndex';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import ActionHint from '@/Components/ActionHint';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import DirectoryFieldLabel from '@/Components/DirectoryFieldLabel';
import PaginationNav from '@/Components/PaginationNav';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { Head, Link, router } from '@inertiajs/react';
import { formatCurrency } from '@/lib/money';
import { cn } from '@/lib/utils';
import { NdaBadge } from '@/Components/NdaFields';
import {
    BriefcaseIcon,
    EditIcon,
    EyeIcon,
    FileSpreadsheetIcon,
    FileTextIcon,
    FileTypeIcon,
    PlusIcon,
    PrinterIcon,
    SearchIcon,
} from 'lucide-react';
import { FormEvent, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import {
    bidDaysLeftLabel,
    formatBidTime,
    type ProjectOptions,
    type ProjectsPaginator,
} from './types';

type IndexProps = {
    filters: {
        search?: string;
        status?: string;
        project_manager?: string;
        highlight?: string | null;
        per_page?: number;
    };
    options: ProjectOptions;
    projects: ProjectsPaginator;
    summary: {
        total: number;
        amount: string | null;
        in_quotation: number;
        in_bid: number;
        in_takeoff: number;
        to_bid: number;
        to_bid_amount: string | null;
        won: number;
        won_amount: string | null;
        lost: number;
        lost_amount: string | null;
    };
    listVersion: string;
};

const statusBadgeClassName = (status?: string | null) => {
    const colors: Record<string, string> = {
        lead: 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-900/70 dark:bg-sky-950/40 dark:text-sky-300',
        quoted: 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-900/70 dark:bg-indigo-950/40 dark:text-indigo-300',
        approved: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/70 dark:bg-emerald-950/40 dark:text-emerald-300',
        scheduled: 'border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-900/70 dark:bg-blue-950/40 dark:text-blue-300',
        in_progress: 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900/70 dark:bg-amber-950/40 dark:text-amber-300',
        completed: 'border-green-200 bg-green-50 text-green-700 dark:border-green-900/70 dark:bg-green-950/40 dark:text-green-300',
        cancelled: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900/70 dark:bg-rose-950/40 dark:text-rose-300',
    };

    return (
        (status && colors[status]) ||
        'border-border bg-muted text-muted-foreground'
    );
};

const priorityBadgeClassName = (priority?: string | null) => {
    const colors: Record<string, string> = {
        urgent: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900/70 dark:bg-rose-950/40 dark:text-rose-300',
        high: 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900/70 dark:bg-amber-950/40 dark:text-amber-300',
        normal: 'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-800 dark:bg-slate-900/40 dark:text-slate-300',
        low: 'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-800 dark:bg-slate-900/40 dark:text-slate-300',
    };

    return (
        colors[priority ?? ''] ?? 'border-border bg-muted text-muted-foreground'
    );
};

export default function Index({
    filters,
    options,
    projects,
    summary,
    listVersion,
}: IndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [projectManager, setProjectManager] = useState(
        filters.project_manager ?? '',
    );
    const highlightedProjectUuid = filters.highlight ?? null;
    const pageSize = [5, 10, 25, 50].includes(Number(projects.per_page ?? filters.per_page))
        ? Number(projects.per_page ?? filters.per_page)
        : 10;
    const listQuery = {
        search,
        status,
        project_manager: projectManager,
        ...(pageSize === 10 ? {} : { per_page: pageSize }),
    };
    const tableFrameRef = useRef<HTMLDivElement>(null);
    const tableBodyRef = useRef<HTMLDivElement>(null);
    const tableHeaderRef = useRef<HTMLDivElement>(null);
    const [tableHeader, setTableHeader] = useState({
        pinned: false,
        top: 76,
        left: 0,
        width: 0,
        scrollLeft: 0,
        projectWidth: 240,
        contentWidth: 0,
        height: 52,
    });

    useEffect(() => {
        if (!highlightedProjectUuid) {
            return;
        }

        document
            .getElementById(`project-row-${highlightedProjectUuid}`)
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, [highlightedProjectUuid]);

    useProjectListRefresh(listVersion, ['projects', 'summary', 'listVersion']);

    useEffect(() => {
        const frame = tableFrameRef.current;
        const body = tableBodyRef.current;

        if (!frame || !body) {
            return;
        }

        const update = () => {
            const stickyTop = Number.parseFloat(
                getComputedStyle(document.documentElement).getPropertyValue('--app-sticky-top'),
            );
            const top = Number.isFinite(stickyTop) ? stickyTop : 76;
            const frameRect = frame.getBoundingClientRect();
            const bodyRect = body.getBoundingClientRect();
            const height = tableHeaderRef.current?.offsetHeight ?? 52;
            const projectWidth = body.querySelector<HTMLElement>('[data-project-column]')?.getBoundingClientRect().width ?? 240;
            const wide = window.matchMedia('(min-width: 80rem)').matches;
            const pinned = wide && frameRect.top < top && frameRect.bottom > top + height;

            setTableHeader((current) => {
                const next = {
                    pinned,
                    top,
                    left: bodyRect.left,
                    width: bodyRect.width,
                    scrollLeft: body.scrollLeft,
                    projectWidth,
                    contentWidth: body.scrollWidth,
                    height,
                };

                if (
                    current.pinned === next.pinned
                    && Math.abs(current.top - next.top) < 0.5
                    && Math.abs(current.left - next.left) < 0.5
                    && Math.abs(current.width - next.width) < 0.5
                    && Math.abs(current.scrollLeft - next.scrollLeft) < 0.5
                    && Math.abs(current.projectWidth - next.projectWidth) < 0.5
                    && Math.abs(current.contentWidth - next.contentWidth) < 0.5
                    && Math.abs(current.height - next.height) < 0.5
                ) {
                    return current;
                }

                return next;
            });
        };

        update();
        window.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        body.addEventListener('scroll', update, { passive: true });
        const observer = new ResizeObserver(update);
        observer.observe(frame);
        observer.observe(body);

        return () => {
            window.removeEventListener('scroll', update);
            window.removeEventListener('resize', update);
            body.removeEventListener('scroll', update);
            observer.disconnect();
        };
    }, [projects.current_page, projects.data.length]);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        router.get(
            route('admin.projects.index'),
            listQuery,
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const exportQuery = {
        search: search || undefined,
        status: status || undefined,
        project_manager: projectManager || undefined,
    };

    const projectRowGridClassName =
        'w-full xl:grid-cols-[minmax(0,1.1fr)_minmax(0,0.95fr)_minmax(22rem,1.35fr)_minmax(12rem,1fr)_minmax(0,0.7fr)_minmax(0,7rem)_minmax(0,6rem)_12.5rem]';

    return (
        <AuthenticatedLayout
            fullWidth
            header={
                <div className="flex min-w-0 flex-col gap-3 lg:flex-row lg:flex-wrap lg:items-center lg:justify-between">
                    <div className="min-w-0">
                        <nav className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <span>Administration</span>
                            <span>/</span>
                            <span className="text-foreground">Projects</span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Projects
                        </h2>
                    </div>

                    <div className="flex w-full min-w-0 flex-col gap-2 lg:w-auto lg:max-w-full lg:flex-row lg:flex-wrap lg:items-center lg:justify-end">
                        <div className="grid w-full min-w-0 grid-cols-2 gap-2 sm:grid-cols-4 lg:flex lg:w-auto lg:flex-wrap">
                            <Button variant="outline" className="h-11 w-full min-w-0 whitespace-nowrap border-slate-200 px-2 text-slate-700 hover:bg-slate-50 hover:text-slate-800 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-900/50 sm:px-3 lg:h-9 lg:w-auto" asChild>
                                <a
                                    href={route(
                                        'admin.projects.print',
                                        exportQuery,
                                    )}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <PrinterIcon className="size-4 shrink-0" />
                                    Print
                                </a>
                            </Button>
                            <Button variant="outline" className="h-11 w-full min-w-0 whitespace-nowrap border-rose-200 px-2 text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:border-rose-800/60 dark:text-rose-400 dark:hover:bg-rose-950/40 sm:px-3 lg:h-9 lg:w-auto" asChild>
                                <a
                                    href={route(
                                        'admin.projects.export.pdf',
                                        exportQuery,
                                    )}
                                >
                                    <FileTextIcon className="size-4 shrink-0" />
                                    PDF
                                </a>
                            </Button>
                            <Button variant="outline" className="h-11 w-full min-w-0 whitespace-nowrap border-blue-200 px-2 text-blue-600 hover:bg-blue-50 hover:text-blue-700 dark:border-blue-800/60 dark:text-blue-400 dark:hover:bg-blue-950/40 sm:px-3 lg:h-9 lg:w-auto" asChild>
                                <a
                                    href={route(
                                        'admin.projects.export.word',
                                        exportQuery,
                                    )}
                                >
                                    <FileTypeIcon className="size-4 shrink-0" />
                                    Word
                                </a>
                            </Button>
                            <Button variant="outline" className="h-11 w-full min-w-0 whitespace-nowrap border-emerald-200 px-2 text-emerald-700 hover:bg-emerald-50 hover:text-emerald-800 dark:border-emerald-800/60 dark:text-emerald-300 dark:hover:bg-emerald-950/40 sm:px-3 lg:h-9 lg:w-auto" asChild>
                                <a
                                    href={route(
                                        'admin.projects.export.csv',
                                        exportQuery,
                                    )}
                                >
                                    <FileSpreadsheetIcon className="size-4 shrink-0" />
                                    CSV
                                </a>
                            </Button>
                        </div>

                        {options.can.create && (
                            <Button asChild variant="create" className="h-11 w-full shrink-0 lg:h-9 lg:w-auto">
                                <Link href={route('admin.projects.create')}>
                                    <PlusIcon className="size-4" />
                                    Add project
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>
            }
        >
            <Head title="Projects" />

            <div className="py-3 sm:py-8">
                <div className="flex w-full flex-col gap-4 px-3 sm:gap-6 sm:px-6 lg:px-8">
                    <ManagementStats
                        groups={[
                            {
                                title: 'Projects',
                                hint: `${summary.total} ${summary.total === 1 ? 'project' : 'projects'}`,
                                items: [
                                    { label: 'Total', value: summary.total, note: summary.amount ? formatCurrency(summary.amount) : null },
                                    { label: 'In quotation', value: summary.in_quotation },
                                    { label: 'In bid', value: summary.in_bid },
                                    { label: 'In takeoff', value: summary.in_takeoff },
                                ],
                            },
                            {
                                title: 'Outcome',
                                hint: 'Current totals',
                                items: [
                                    { label: 'To bid', value: summary.to_bid, note: summary.to_bid_amount ? formatCurrency(summary.to_bid_amount) : null },
                                    { label: 'Won', value: summary.won, note: summary.won_amount ? formatCurrency(summary.won_amount) : null },
                                    { label: 'Lost', value: summary.lost, note: summary.lost_amount ? formatCurrency(summary.lost_amount) : null },
                                ],
                            },
                        ]}
                    />

                    <Card className="border-sky-200 bg-sky-50/70 shadow-sm max-sm:rounded-none max-sm:border-x-0 dark:border-sky-900 dark:bg-sky-950/30">
                        <CardHeader className="gap-4 p-3 sm:p-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,auto)] lg:items-start">
                            <div>
                                <CardTitle>Project directory</CardTitle>
                                <CardDescription>
                                    Search, review, and update project records.
                                </CardDescription>
                            </div>
                            <div className="flex w-full min-w-0 max-w-full flex-col gap-2">
                                <form
                                    onSubmit={submit}
                                    className="flex w-full min-w-0 max-w-full flex-col gap-2 sm:flex-row sm:flex-wrap"
                                >
                                    <ListSearchInput
                                        value={search}
                                        onChange={setSearch}
                                        onClear={() =>
                                            router.get(
                                                route('admin.projects.index'),
                                                {
                                                    status,
                                                    project_manager: projectManager,
                                                    ...(pageSize === 10 ? {} : { per_page: pageSize }),
                                                },
                                                { preserveState: true, replace: true },
                                            )
                                        }
                                        placeholder="Search name, number, or manager"
                                    />
                                    <select
                                        value={projectManager}
                                        onChange={(event) =>
                                            setProjectManager(event.target.value)
                                        }
                                        aria-label="Project manager"
                                        className="h-11 w-full min-w-0 max-w-full shrink-0 rounded-md border border-border bg-background px-4 text-sm text-foreground sm:w-auto sm:min-w-[14rem] sm:max-w-sm"
                                    >
                                        <option value="">All project managers</option>
                                        {(options.projectManagers ?? []).map((manager) => (
                                            <option key={manager.id} value={manager.id}>
                                                {manager.name}
                                            </option>
                                        ))}
                                    </select>
                                    <select
                                        value={status}
                                        onChange={(event) =>
                                            setStatus(event.target.value)
                                        }
                                        className="h-11 w-full min-w-0 max-w-full shrink-0 rounded-md border border-border bg-background px-4 text-sm text-foreground sm:w-auto sm:min-w-[12rem] sm:max-w-xs"
                                    >
                                        <option value="">All statuses</option>
                                        {options.statuses.map((item) => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                    <Button type="submit" variant="outline" className={listSearchButtonClassName}>
                                        <SearchIcon data-icon="inline-start" />
                                        Search
                                    </Button>
                                </form>
                            </div>
                        </CardHeader>

                        <CardContent className="p-2 pt-0 sm:p-6 sm:pt-0">
                            <div ref={tableFrameRef} className="rounded-lg border border-emerald-200 bg-card max-xl:border-0 max-xl:bg-transparent dark:border-emerald-900">
                                <div className="hidden xl:block" style={tableHeader.pinned ? { height: tableHeader.height } : undefined}>
                                    {(() => {
                                        const headerBar = (
                                            <div
                                                ref={tableHeaderRef}
                                                className={`z-30 overflow-hidden border-b border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200 ${tableHeader.pinned ? 'shadow-md' : ''}`}
                                                style={tableHeader.pinned ? {
                                                    position: 'fixed',
                                                    top: tableHeader.top,
                                                    left: tableHeader.left,
                                                    width: tableHeader.width,
                                                } : undefined}
                                            >
                                                <div className="relative">
                                                    <div
                                                        className={cn(
                                                            'grid items-center gap-6 py-4 pr-5 text-xs font-semibold uppercase tracking-wide',
                                                            projectRowGridClassName,
                                                        )}
                                                        style={{
                                                            marginLeft: -tableHeader.scrollLeft,
                                                            width: tableHeader.contentWidth || undefined,
                                                        }}
                                                    >
                                                        <div className="invisible pl-5">Project</div>
                                                        <div>Contractors</div>
                                                        <div className="whitespace-nowrap tracking-normal">Quotation, bid, takeoff, schedule</div>
                                                        <div>Bid dates</div>
                                                        <div>Bid scope</div>
                                                        <div>Status</div>
                                                        <div>Priority</div>
                                                        <div className="text-right">Actions</div>
                                                    </div>
                                                    <div
                                                        className="absolute inset-y-0 left-0 z-10 flex items-center bg-emerald-50 pl-5 text-xs font-semibold uppercase tracking-wide shadow-[1rem_0_0_0_#ecfdf5] dark:bg-emerald-950 dark:shadow-[1rem_0_0_0_#022c22]"
                                                        style={{ width: tableHeader.projectWidth }}
                                                    >
                                                        Project
                                                    </div>
                                                </div>
                                            </div>
                                        );

                                        return tableHeader.pinned ? createPortal(headerBar, document.body) : headerBar;
                                    })()}
                                </div>
                                <div ref={tableBodyRef} className="overflow-x-auto overscroll-x-contain">
                                <div className="grid gap-3 xl:block xl:min-w-[112rem]">

                                {projects.data.length > 0 ? (
                                    projects.data.map((project) => (
                                        <div
                                            id={`project-row-${project.uuid}`}
                                            key={project.id}
                                            className={cn(
                                                'group relative grid gap-4 rounded-xl border border-border bg-card p-4 shadow-sm md:grid-cols-2 xl:min-h-24 xl:items-start xl:gap-6 xl:rounded-none xl:border-x-0 xl:border-t-0 xl:border-b xl:py-6 xl:pr-5 xl:shadow-none xl:last:border-b-0',
                                                projectRowGridClassName,
                                                options.can.update &&
                                                    'cursor-pointer hover:bg-muted/40',
                                                highlightedProjectUuid ===
                                                    project.uuid &&
                                                    'bg-emerald-50 dark:bg-emerald-950/30',
                                            )}
                                        >
                                            {options.can.update && (
                                                <Link
                                                    href={route(
                                                        'admin.projects.edit',
                                                        project.uuid,
                                                    )}
                                                    aria-label={`Edit ${project.name}`}
                                                    className="absolute inset-0 rounded-[inherit]"
                                                />
                                            )}
                                            <div
                                                data-project-column
                                                className={cn(
                                                    'relative flex min-w-0 flex-col gap-1 xl:sticky xl:left-0 xl:z-20 xl:self-stretch xl:pl-5',
                                                    highlightedProjectUuid === project.uuid
                                                        ? 'xl:bg-emerald-50 xl:shadow-[1rem_0_0_0_#ecfdf5] dark:xl:bg-emerald-950 dark:xl:shadow-[1rem_0_0_0_#022c22]'
                                                        : 'xl:bg-card xl:shadow-[1rem_0_0_0_var(--card)] xl:group-hover:bg-[color-mix(in_oklch,var(--muted)_40%,var(--card))] xl:group-hover:shadow-[1rem_0_0_0_color-mix(in_oklch,var(--muted)_40%,var(--card))]',
                                                )}
                                            >
                                                {options.can.update && (
                                                    <Link
                                                        href={route('admin.projects.edit', project.uuid)}
                                                        tabIndex={-1}
                                                        aria-hidden="true"
                                                        className="absolute inset-0 z-30"
                                                    />
                                                )}
                                                <DirectoryFieldLabel hideFrom="xl">
                                                    Project
                                                </DirectoryFieldLabel>
                                                <p className="flex flex-wrap items-center gap-2 break-words text-base font-semibold text-foreground xl:text-sm xl:font-medium">
                                                    <span className="xl:truncate">{project.name}</span>
                                                    {project.nda ? <NdaBadge /> : null}
                                                </p>
                                                <p className="break-words text-sm text-muted-foreground xl:truncate">
                                                    {project.project_number ||
                                                        'No project number'}
                                                </p>
                                                <p className="break-words text-sm text-muted-foreground xl:truncate">
                                                    Project manager:{' '}
                                                    {project.project_manager?.name ||
                                                        'Unassigned'}
                                                </p>
                                            </div>
                                            <div className="min-w-0 text-sm text-muted-foreground">
                                                <DirectoryFieldLabel hideFrom="xl">
                                                    Contractors
                                                </DirectoryFieldLabel>
                                                {options.can.viewCompanies && project.companies?.length ? (
                                                    <p className="mb-2 break-words font-medium text-foreground xl:truncate">
                                                        {project.companies.map((company) => company.name).join(', ')}
                                                    </p>
                                                ) : null}
                                                {project.contractors?.length ? (
                                                    <div className="flex flex-col gap-3">
                                                        {project.contractors.map(
                                                            (contractor) => (
                                                                <div
                                                                    key={
                                                                        contractor.id
                                                                    }
                                                                >
                                                                    <p className="break-words font-medium text-foreground xl:truncate">
                                                                        {contractor.name}
                                                                    </p>
                                                                    <p className="break-all xl:truncate">
                                                                        {contractor.phone_number ||
                                                                            'No phone'}
                                                                    </p>
                                                                    <p className="break-all xl:truncate">
                                                                        {contractor.email ||
                                                                            'No email'}
                                                                    </p>
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                ) : (
                                                    <p>No contractor</p>
                                                )}
                                            </div>
                                            <div className="min-w-0">
                                                <DirectoryFieldLabel hideFrom="xl">
                                                    {options.can.viewAddendums
                                                        ? 'Quotation, bid, takeoff, schedule, addendums'
                                                        : 'Quotation, bid, takeoff, schedule'}
                                                </DirectoryFieldLabel>
                                                <div className="grid grid-cols-2 gap-1.5 xl:grid-cols-4">
                                                <LinkedRecord
                                                    label="Quotation"
                                                    name={project.quotation?.number || project.quotation?.title}
                                                    status={project.quotation?.status_label}
                                                    href={
                                                        project.quotation
                                                            ? projectSectionHref(project.uuid, 'quotation')
                                                            : null
                                                    }
                                                    className="border-indigo-600 bg-indigo-100 text-indigo-950 dark:border-indigo-400 dark:bg-indigo-950 dark:text-indigo-50"
                                                />
                                                <LinkedRecord
                                                    label="Bid"
                                                    name={project.bid ? (project.bids_count && project.bids_count > 1 ? `Latest of ${project.bids_count}` : 'Bid') : null}
                                                    status={project.bid?.status}
                                                    href={
                                                        project.bid
                                                            ? projectSectionHref(project.uuid, 'bid')
                                                            : null
                                                    }
                                                    className="border-sky-600 bg-sky-100 text-sky-950 dark:border-sky-400 dark:bg-sky-950 dark:text-sky-50"
                                                />
                                                <LinkedRecord
                                                    label="Takeoff"
                                                    name={project.takeoff?.title}
                                                    status={project.takeoff?.status_label}
                                                    href={
                                                        project.takeoff
                                                            ? projectSectionHref(project.uuid, 'takeoff')
                                                            : null
                                                    }
                                                    className="border-amber-600 bg-amber-100 text-amber-950 dark:border-amber-400 dark:bg-amber-950 dark:text-amber-50"
                                                />
                                                <LinkedRecord
                                                    label="Schedule"
                                                    name={
                                                        project.work_schedule
                                                            ? `${project.work_schedule.starts_on ?? '—'} → ${project.work_schedule.ends_on ?? '—'} · ${project.work_schedule.employees_count} crew${project.work_schedule.schedules_count > 1 ? ` · latest of ${project.work_schedule.schedules_count}` : ''}`
                                                            : null
                                                    }
                                                    status={project.work_schedule?.status_label}
                                                    href={
                                                        project.work_schedule
                                                            ? projectSectionHref(project.uuid, 'schedule')
                                                            : null
                                                    }
                                                    className="border-emerald-600 bg-emerald-100 text-emerald-950 dark:border-emerald-400 dark:bg-emerald-950 dark:text-emerald-50"
                                                />
                                                {options.can.viewAddendums && project.addendums && project.addendums.length > 0 ? (
                                                    <Link
                                                        href={projectSectionHref(project.uuid, 'addendums')}
                                                        className="relative z-10 col-span-2 flex flex-col gap-1 rounded-md border-2 border-violet-600 bg-violet-100 px-2 py-1.5 text-violet-950 hover:brightness-95 dark:border-violet-400 dark:bg-violet-950 dark:text-violet-50 xl:col-span-4"
                                                    >
                                                        <span className="text-[10px] font-bold uppercase leading-tight tracking-wide">
                                                            Addendums
                                                        </span>
                                                        <ul className="flex flex-col gap-0.5">
                                                            {project.addendums.map((addendum) => (
                                                                <li key={addendum.id ?? addendum.number} className="text-xs font-medium leading-tight">
                                                                    No. {addendum.number}
                                                                    {' · '}
                                                                    {isoToMaskedDate(addendum.issued_on ?? '') || 'No date'}
                                                                </li>
                                                            ))}
                                                        </ul>
                                                    </Link>
                                                ) : null}
                                                </div>
                                            </div>
                                            <div className="min-w-0">
                                                <DirectoryFieldLabel hideFrom="xl">
                                                    Bid dates
                                                </DirectoryFieldLabel>
                                                {project.bid_dates && project.bid_dates.length > 0 ? (
                                                    <Link
                                                        href={projectSectionHref(project.uuid, 'bid-dates')}
                                                        className="relative z-10 flex flex-col gap-2 text-sm hover:text-foreground"
                                                    >
                                                        {project.bid_dates.map((bidDate, index) => (
                                                            <div key={bidDate.id ?? bidDate.bid_date ?? index}>
                                                                <p className="font-medium text-foreground">
                                                                    {index === 0 ? 'Current · ' : ''}
                                                                    {isoToMaskedDate(bidDate.bid_date ?? '') ||
                                                                        'Not set'}
                                                                    {formatBidTime(bidDate.bid_time)
                                                                        ? ` · ${formatBidTime(bidDate.bid_time)}`
                                                                        : ''}
                                                                </p>
                                                                {bidDaysLeftLabel(
                                                                    bidDate.bid_date,
                                                                    bidDate.bid_time,
                                                                ) ? (
                                                                    <p className="text-sm font-medium text-emerald-800 dark:text-emerald-200">
                                                                        {bidDaysLeftLabel(
                                                                            bidDate.bid_date,
                                                                            bidDate.bid_time,
                                                                        )}
                                                                    </p>
                                                                ) : null}
                                                                <p className="break-words text-muted-foreground">
                                                                    {bidDate.notes || 'No notes.'}
                                                                </p>
                                                            </div>
                                                        ))}
                                                    </Link>
                                                ) : (
                                                    <p className="text-sm text-muted-foreground">
                                                        No bid date
                                                    </p>
                                                )}
                                            </div>
                                            <div className="min-w-0">
                                                <DirectoryFieldLabel hideFrom="xl">
                                                    Bid scope
                                                </DirectoryFieldLabel>
                                                {project.bids_count &&
                                                project.bid_scopes &&
                                                project.bid_scopes.length >
                                                    0 ? (
                                                    <div className="flex flex-wrap gap-1">
                                                        {project.bid_scopes
                                                            .slice(0, 2)
                                                            .map((scope) => (
                                                                <Badge
                                                                    key={
                                                                        scope.id
                                                                    }
                                                                    variant="outline"
                                                                >
                                                                    {scope.name}
                                                                </Badge>
                                                            ))}
                                                        {project.bid_scopes
                                                            .length > 2 && (
                                                            <Badge variant="outline">
                                                                +
                                                                {project
                                                                    .bid_scopes
                                                                    .length -
                                                                    2}
                                                            </Badge>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="text-sm text-muted-foreground">
                                                        {project.bids_count
                                                            ? 'No bid scope'
                                                            : '—'}
                                                    </span>
                                                )}
                                            </div>
                                            <div className="min-w-0">
                                                <DirectoryFieldLabel hideFrom="xl">
                                                    Status
                                                </DirectoryFieldLabel>
                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        'h-auto max-w-full whitespace-normal break-words py-1 leading-snug',
                                                        statusBadgeClassName(
                                                            project.status_slug,
                                                        ),
                                                    )}
                                                >
                                                    {project.status ||
                                                        'Not set'}
                                                </Badge>
                                            </div>
                                            <div className="min-w-0">
                                                <DirectoryFieldLabel hideFrom="xl">
                                                    Priority
                                                </DirectoryFieldLabel>
                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        'h-auto max-w-full whitespace-normal break-words py-1 capitalize leading-snug',
                                                        priorityBadgeClassName(
                                                            project.priority,
                                                        ),
                                                    )}
                                                >
                                                    {project.priority ||
                                                        'Normal'}
                                                </Badge>
                                            </div>
                                            <div className="flex shrink-0 flex-col gap-2 md:col-span-2 xl:col-span-1 xl:items-end">
                                                <DirectoryFieldLabel hideFrom="xl">
                                                    Actions
                                                </DirectoryFieldLabel>
                                                <div className="relative z-10 grid grid-cols-5 gap-2 xl:flex xl:flex-nowrap xl:items-center xl:justify-end xl:gap-1.5 [&>*]:shrink-0">
                                                <ActionHint hint="Print this project">
                                                    <Button
                                                        variant="outline"
                                                        size="icon-sm"
                                                        className="size-11 border-sky-200 text-sky-600 hover:bg-sky-50 hover:text-sky-700 dark:border-sky-800/60 dark:text-sky-400 dark:hover:bg-sky-950/40 xl:size-8"
                                                        asChild
                                                    >
                                                        <a
                                                            href={route(
                                                                'admin.projects.document.print',
                                                                project.uuid,
                                                            )}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            aria-label="Print this project"
                                                        >
                                                            <PrinterIcon className="size-4" />
                                                        </a>
                                                    </Button>
                                                </ActionHint>
                                                <ActionHint hint="Download as PDF">
                                                    <Button
                                                        variant="outline"
                                                        size="icon-sm"
                                                        className="size-11 border-rose-200 text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:border-rose-800/60 dark:text-rose-400 dark:hover:bg-rose-950/40 xl:size-8"
                                                        asChild
                                                    >
                                                        <a
                                                            href={route(
                                                                'admin.projects.document.export.pdf',
                                                                project.uuid,
                                                            )}
                                                            aria-label="Download as PDF"
                                                        >
                                                            <FileTextIcon className="size-4" />
                                                        </a>
                                                    </Button>
                                                </ActionHint>
                                                <ActionHint hint="Download as Word">
                                                    <Button
                                                        variant="outline"
                                                        size="icon-sm"
                                                        className="size-11 border-blue-200 text-blue-600 hover:bg-blue-50 hover:text-blue-700 dark:border-blue-800/60 dark:text-blue-400 dark:hover:bg-blue-950/40 xl:size-8"
                                                        asChild
                                                    >
                                                        <a
                                                            href={route(
                                                                'admin.projects.document.export.word',
                                                                project.uuid,
                                                            )}
                                                            aria-label="Download as Word"
                                                        >
                                                            <FileTypeIcon className="size-4" />
                                                        </a>
                                                    </Button>
                                                </ActionHint>
                                                <ActionHint hint="View project details">
                                                    <Button
                                                        variant="outline"
                                                        size="icon-sm"
                                                        className="size-11 border-indigo-200 text-indigo-600 hover:bg-indigo-50 hover:text-indigo-700 dark:border-indigo-800/60 dark:text-indigo-400 dark:hover:bg-indigo-950/40 xl:size-8"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={route(
                                                                'admin.projects.show',
                                                                project.uuid,
                                                            )}
                                                            aria-label="View project details"
                                                        >
                                                            <EyeIcon className="size-4" />
                                                        </Link>
                                                    </Button>
                                                </ActionHint>
                                                {options.can.update && (
                                                    <ActionHint hint="Edit this project">
                                                        <Button
                                                            variant="outline"
                                                            size="icon-sm"
                                                            className="size-11 border-amber-200 text-amber-600 hover:bg-amber-50 hover:text-amber-700 dark:border-amber-800/60 dark:text-amber-400 dark:hover:bg-amber-950/40 xl:size-8"
                                                            asChild
                                                        >
                                                            <Link
                                                                href={route(
                                                                    'admin.projects.edit',
                                                                    project.uuid,
                                                                )}
                                                                aria-label="Edit this project"
                                                            >
                                                                <EditIcon className="size-4" />
                                                            </Link>
                                                        </Button>
                                                    </ActionHint>
                                                )}
                                                </div>
                                            </div>
                                        </div>
                                    ))
                                ) : (
                                    <div className="px-5 py-12 text-center">
                                        <BriefcaseIcon className="mx-auto size-10 text-muted-foreground" />
                                        <p className="mt-3 font-medium">
                                            No projects found
                                        </p>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            Try another search or create the
                                            first project.
                                        </p>
                                    </div>
                                )}
                                </div>
                            </div>
                            </div>

                            <PaginationNav
                                paginator={projects}
                                itemLabel="projects"
                                pageSize={{
                                    value: projects.per_page ?? pageSize,
                                    options: [5, 10, 25, 50],
                                    onChange: (value) => {
                                        router.get(
                                            route('admin.projects.index'),
                                            {
                                                ...listQuery,
                                                per_page: value === 10 ? undefined : value,
                                            },
                                            {
                                                preserveState: true,
                                                preserveScroll: true,
                                                replace: true,
                                            },
                                        );
                                    },
                                }}
                            />
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}

function projectSectionHref(uuid: string, section: string): string {
    return `${route('admin.projects.show', uuid)}?section=${section}`;
}

function LinkedRecord({
    label,
    name,
    status,
    href,
    className,
}: {
    label: string;
    name?: string | null;
    status?: string | null;
    href?: string | null;
    className: string;
}) {
    const present = Boolean(name);
    const content = (
        <span className="flex min-w-0 flex-col gap-0.5">
            <span className="flex min-w-0 items-center gap-1">
                <span
                    className={cn(
                        'size-1.5 shrink-0 rounded-full',
                        present ? 'bg-current' : 'bg-muted-foreground/40',
                    )}
                    aria-hidden
                />
                <span className="truncate text-[10px] font-bold uppercase leading-tight tracking-wide">
                    {label}
                </span>
            </span>
            <span className={cn('truncate text-xs font-medium leading-tight', !present && 'italic')}>
                {name || 'None'}
            </span>
            {present && status ? (
                <span className="truncate text-[10px] font-semibold leading-tight">{status}</span>
            ) : null}
        </span>
    );

    const boxClassName = cn(
        'block min-w-0 rounded-md border-2 px-2 py-1',
        present ? className : 'border-dashed border-border bg-muted/50 text-muted-foreground',
    );

    if (!name || !href) {
        return <div className={boxClassName}>{content}</div>;
    }

    return (
        <Link href={href} className={cn(boxClassName, 'relative z-10 hover:brightness-95')}>
            {content}
        </Link>
    );
}
