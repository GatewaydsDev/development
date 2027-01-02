import { isoToMaskedDate } from '@/Components/DateMaskInput';
import PaymentChangeWarning from '@/Components/PaymentChangeWarning';
import RecordEmailDrafts from '@/Components/RecordEmailDrafts';
import { isEmptyHtml } from '@/Pages/Admin/Bids/bidText';
import ActionHint from '@/Components/ActionHint';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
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
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import ClientCompanyCard, { type ClientCompanyData } from '@/Components/ClientCompanyCard';
import { Head, Link, router, usePage } from '@inertiajs/react';
import type { PageProps } from '@/types';
import { useMemo, useState } from 'react';
import { formatCurrency } from '@/lib/money';
import { projectSectionScrollClass } from '@/lib/projectSectionNav';
import { cn } from '@/lib/utils';
import ProjectSectionNav, { type ProjectSectionNavItem } from './Partials/ProjectSectionNav';
import { NdaBadge, NdaBanner } from '@/Components/NdaFields';
import {
    BriefcaseIcon,
    CalendarDaysIcon,
    EditIcon,
    FilePlus2Icon,
    FileTextIcon,
    HammerIcon,
    HistoryIcon,
    MapPinIcon,
    PrinterIcon,
    TrashIcon,
} from 'lucide-react';
import {
    bidDaysLeftLabel,
    formatBidTime,
    optionLabel,
    scopeTypeLabel,
    type ProjectOptions,
    type ProjectPayload,
} from './types';

type ShowProps = {
    project: ProjectPayload;
    options: ProjectOptions;
    clientCompany?: ClientCompanyData | null;
    clientCompanies?: { uuid: string; name: string }[];
};

function ProjectNote({
    value,
    empty,
}: {
    value?: string | null;
    empty: string;
}) {
    if (isEmptyHtml(value)) {
        return <p className="mt-2 text-sm text-muted-foreground">{empty}</p>;
    }

    if (value && /<[a-z][\s\S]*>/i.test(value)) {
        return (
            <div
                className="rich-text-content mt-2 text-sm text-foreground"
                dangerouslySetInnerHTML={{ __html: value }}
            />
        );
    }

    return (
        <p className="mt-2 whitespace-pre-wrap text-sm text-foreground">
            {value}
        </p>
    );
}

function ProjectActions({
    project,
    options,
    onRemove,
}: {
    project: ProjectPayload;
    options: ProjectOptions;
    onRemove: () => void;
}) {
    return (
        <div className="flex flex-wrap gap-2">
            <ActionHint hint="Print this project">
                <Button variant="outline" asChild>
                    <a
                        href={route('admin.projects.document.print', project.uuid)}
                        target="_blank"
                        rel="noreferrer"
                        aria-label="Print this project"
                    >
                        <PrinterIcon className="size-4" />
                        Print
                    </a>
                </Button>
            </ActionHint>
            <ActionHint hint="Download as PDF">
                <Button variant="outline" asChild>
                    <a
                        href={route('admin.projects.document.export.pdf', project.uuid)}
                        aria-label="Download as PDF"
                    >
                        <FileTextIcon className="size-4" />
                        PDF
                    </a>
                </Button>
            </ActionHint>
            <ActionHint hint="Download as Word">
                <Button variant="outline" asChild>
                    <a
                        href={route('admin.projects.document.export.word', project.uuid)}
                        aria-label="Download as Word"
                    >
                        <FileTextIcon className="size-4" />
                        Word 2026
                    </a>
                </Button>
            </ActionHint>
            {options.can.update && (
                <ActionHint hint="Edit this project">
                    <Button variant="outline" asChild>
                        <Link
                            href={route('admin.projects.edit', project.uuid)}
                            aria-label="Edit this project"
                        >
                            <EditIcon className="size-4" />
                            Edit
                        </Link>
                    </Button>
                </ActionHint>
            )}
            {options.can.delete && (
                <ActionHint hint="Remove this project">
                    <Button
                        type="button"
                        variant="destructive"
                        onClick={onRemove}
                        aria-label="Remove this project"
                    >
                        <TrashIcon className="size-4" />
                        Remove
                    </Button>
                </ActionHint>
            )}
        </div>
    );
}

function DetailItem({
    label,
    value,
}: {
    label: string;
    value?: string | number | null;
}) {
    return (
        <div className="rounded-lg border border-border bg-background p-4">
            <dt className="text-sm font-medium text-muted-foreground">
                {label}
            </dt>
            <dd className="mt-1 text-base font-medium text-foreground">
                {value || 'Not added yet'}
            </dd>
        </div>
    );
}

export default function Show({ project, options, clientCompany = null, clientCompanies = [] }: ShowProps) {
    const { auth } = usePage<PageProps>().props;
    const [section, setSection] = useState('');
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const sectionNavItems = useMemo<ProjectSectionNavItem[]>(() => {
        const items: ProjectSectionNavItem[] = [
            { id: 'details', label: 'Details' },
            { id: 'address', label: 'Address' },
            { id: 'quotation', label: 'Quotation' },
            { id: 'bid', label: 'Bid' },
            { id: 'takeoff', label: 'Takeoff' },
            { id: 'installation-estimates', label: 'Installation estimates' },
            { id: 'schedule', label: 'Schedule' },
            { id: 'bid-dates', label: 'Bid dates' },
        ];

        if (options.can.viewAddendums) {
            items.push({ id: 'addendums', label: 'Addendums' });
        }

        if (options.can.viewRevisions) {
            items.push({ id: 'revisions', label: 'Revisions' });
        }

        items.push(
            { id: 'contractors', label: 'Contractors' },
            { id: 'scope', label: 'Scope of work' },
            { id: 'notes', label: 'Notes' },
        );

        return items;
    }, [options.can.viewAddendums, options.can.viewRevisions]);
    const removeProject = () => {
        router.delete(route('admin.projects.destroy', project.uuid));
    };

    return (
        <AuthenticatedLayout
            fullWidth
            collapseSidebar
            stickyTitle={`Project details — ${project.name}`}
            stickyActions={
                <ProjectActions
                    project={project}
                    options={options}
                    onRemove={() => setIsDeleteOpen(true)}
                />
            }
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <nav
                            aria-label="Breadcrumb"
                            className="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                        >
                            <span>Administration</span>
                            <span>/</span>
                            <Link
                                href={route('admin.projects.index')}
                                className="transition hover:text-foreground"
                            >
                                Projects
                            </Link>
                            <span>/</span>
                            <span className="text-foreground">
                                {project.name}
                            </span>
                        </nav>
                        <h2 className="flex flex-wrap items-center gap-2 text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Project details
                            {project.nda ? <NdaBadge /> : null}
                        </h2>
                    </div>
                    <ProjectActions
                        project={project}
                        options={options}
                        onRemove={() => setIsDeleteOpen(true)}
                    />
                </div>
            }
        >
            <Head title={project.name} />

            <div className="w-full py-3">
                <div className="flex w-full flex-col gap-4 px-3 sm:px-4">
                    <PaymentChangeWarning />
                    <RecordEmailDrafts recordType="project" recordId={project.uuid} />
                    {project.nda ? <NdaBanner /> : null}
                    <ProjectSectionNav items={sectionNavItems} onNavigate={setSection} />
                    <Card id="details" className={cn('border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30', projectSectionScrollClass, section === 'details' && 'ring-2 ring-emerald-600')}>
                        <CardHeader className="gap-4 sm:grid sm:grid-cols-[1fr_auto] sm:items-start">
                            <div>
                                <CardTitle className="flex items-center gap-2">
                                    <BriefcaseIcon className="size-5 text-muted-foreground" />
                                    {project.name}
                                    {project.nda ? <NdaBadge /> : null}
                                </CardTitle>
                                <CardDescription>
                                    {project.project_number || project.uuid}
                                </CardDescription>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Badge variant="outline">
                                    {project.status || 'Not set'}
                                </Badge>
                                <Badge>{optionLabel(project.priority)}</Badge>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                                <DetailItem
                                    label="Status"
                                    value={project.status}
                                />
                                <DetailItem
                                    label="Priority"
                                    value={optionLabel(project.priority)}
                                />
                                <DetailItem
                                    label="Assigned to"
                                    value={project.assignee?.name}
                                />
                                <DetailItem
                                    label="Project manager"
                                    value={project.project_manager?.name ?? 'Unassigned'}
                                />
                                {options.can.viewPrices && (
                                    <div className="md:col-span-2 xl:col-span-4">
                                        <p className="text-sm font-medium text-emerald-700 dark:text-emerald-300">
                                            Prices
                                        </p>
                                        {project.prices && project.prices.length > 0 ? (
                                            <ul className="mt-2 flex flex-col gap-1 text-sm">
                                                {project.prices.map((price) => (
                                                    <li key={price.id}>
                                                        {price.label}
                                                        {' — '}
                                                        {formatCurrency(price.amount)}
                                                    </li>
                                                ))}
                                            </ul>
                                        ) : (
                                            <p className="mt-2 text-sm text-muted-foreground">
                                                {project.budget_amount
                                                    ? formatCurrency(project.budget_amount)
                                                    : 'No prices yet'}
                                            </p>
                                        )}
                                    </div>
                                )}
                                <DetailItem
                                    label="Bid date"
                                    value={
                                        project.bid_date
                                            ? [
                                                  isoToMaskedDate(project.bid_date) ||
                                                      project.bid_date,
                                                  formatBidTime(project.bid_dates?.[0]?.bid_time),
                                                  bidDaysLeftLabel(
                                                      project.bid_date,
                                                      project.bid_dates?.[0]?.bid_time,
                                                  ),
                                              ]
                                                  .filter(Boolean)
                                                  .join(' · ')
                                            : null
                                    }
                                />
                                <DetailItem
                                    label="Estimated start"
                                    value={project.estimated_start_date}
                                />
                                <DetailItem
                                    label="Estimated end"
                                    value={project.estimated_end_date}
                                />
                            </dl>

                            {options.can.viewRevisions && (
                            <div id="revisions" className={cn('mt-6 border-t border-border pt-5', projectSectionScrollClass, section === 'revisions' && 'rounded-lg ring-2 ring-sky-600')}>
                                <h3 className="mb-3 flex items-center gap-2 text-base font-semibold text-foreground">
                                    <HistoryIcon className="size-4 text-muted-foreground" />
                                    Revisions
                                </h3>
                                {project.revisions?.length > 0 ? (
                                    <div className="flex flex-col gap-3">
                                        {project.revisions.map((revision) => (
                                            <div
                                                key={
                                                    revision.id ??
                                                    revision.number
                                                }
                                                className="grid gap-3 rounded-lg border border-border bg-muted/30 p-4 sm:grid-cols-[8rem_10rem_minmax(10rem,0.9fr)_minmax(0,1fr)] sm:items-start"
                                            >
                                                <div>
                                                    <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                        Revision
                                                    </p>
                                                    <p className="mt-1 font-medium text-foreground">
                                                        {revision.number}
                                                    </p>
                                                </div>
                                                <div>
                                                    <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                        Date
                                                    </p>
                                                    <p className="mt-1 text-sm text-foreground">
                                                        {revision.revision_date ||
                                                            'Not set'}
                                                    </p>
                                                </div>
                                                <div>
                                                    <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                        Updated by
                                                    </p>
                                                    <p className="mt-1 text-sm text-foreground">
                                                        {revision.user?.name ||
                                                            'Not set'}
                                                    </p>
                                                </div>
                                                <div>
                                                    <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                        Notes
                                                    </p>
                                                    <p className="mt-1 text-sm text-foreground">
                                                        {revision.notes ||
                                                            'No notes added.'}
                                                    </p>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        No revisions added yet.
                                    </p>
                                )}
                            </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card id="address" className={cn('border-violet-200 bg-violet-50/70 dark:border-violet-900 dark:bg-violet-950/30', projectSectionScrollClass, section === 'address' && 'ring-2 ring-violet-600')}>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <MapPinIcon className="size-5 text-muted-foreground" />
                                Address
                            </CardTitle>
                            <CardDescription>
                                Where the project work will happen.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-4 md:grid-cols-2">
                                <DetailItem
                                    label="Address line 1"
                                    value={project.site_address_line_1}
                                />
                                <DetailItem
                                    label="Address line 2"
                                    value={project.site_address_line_2}
                                />
                                <DetailItem
                                    label="City"
                                    value={project.site_city}
                                />
                                <DetailItem
                                    label="State"
                                    value={project.site_state}
                                />
                            </dl>
                        </CardContent>
                    </Card>

                    <div className="grid gap-6 md:grid-cols-2">
                        <Card
                            id="quotation"
                            className={cn(
                                projectSectionScrollClass,
                                'border-indigo-200 bg-indigo-50/70 dark:border-indigo-900 dark:bg-indigo-950/30',
                                section === 'quotation' && 'ring-2 ring-indigo-600',
                            )}
                        >
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <FileTextIcon className="size-5 text-muted-foreground" />
                                    Quotation
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-3">
                                {project.quotation ? (
                                    <>
                                        <p className="font-medium text-foreground">
                                            {project.quotation.number || project.quotation.title || 'Quotation'}
                                        </p>
                                        <p className="text-sm text-muted-foreground">{project.quotation.status_label}</p>
                                        {auth.can?.viewQuotations ? (
                                            <Link
                                                href={route('admin.quotations.show', project.quotation.uuid)}
                                                className="text-sm font-medium text-indigo-800 underline dark:text-indigo-200"
                                            >
                                                Open quotation
                                            </Link>
                                        ) : null}
                                    </>
                                ) : (
                                    <p className="text-sm text-muted-foreground">No quotation yet.</p>
                                )}
                            </CardContent>
                        </Card>
                        <Card
                            id="bid"
                            className={cn(
                                projectSectionScrollClass,
                                'border-sky-200 bg-sky-50/70 dark:border-sky-900 dark:bg-sky-950/30',
                                section === 'bid' && 'ring-2 ring-sky-600',
                            )}
                        >
                            <CardHeader>
                                <CardTitle>Bid</CardTitle>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-3">
                                {project.bid ? (
                                    <>
                                        <p className="font-medium text-foreground">
                                            {project.bids_count && project.bids_count > 1
                                                ? `Latest of ${project.bids_count}`
                                                : 'Bid'}
                                        </p>
                                        <p className="text-sm text-muted-foreground">{project.bid.status}</p>
                                        {auth.can?.viewBids ? (
                                            <Link
                                                href={route('admin.bids.show', project.bid.uuid)}
                                                className="text-sm font-medium text-sky-800 underline dark:text-sky-200"
                                            >
                                                Open bid
                                            </Link>
                                        ) : null}
                                    </>
                                ) : (
                                    <p className="text-sm text-muted-foreground">No bid yet.</p>
                                )}
                            </CardContent>
                        </Card>
                        <Card
                            id="takeoff"
                            className={cn(
                                projectSectionScrollClass,
                                'border-amber-200 bg-amber-50/70 dark:border-amber-900 dark:bg-amber-950/30',
                                section === 'takeoff' && 'ring-2 ring-amber-600',
                            )}
                        >
                            <CardHeader>
                                <CardTitle>Takeoff</CardTitle>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-3">
                                {project.takeoff ? (
                                    <>
                                        <p className="font-medium text-foreground">{project.takeoff.title}</p>
                                        <p className="text-sm text-muted-foreground">{project.takeoff.status_label}</p>
                                        {auth.can?.viewTakeoffs ? (
                                            <Link
                                                href={route('admin.takeoffs.show', project.takeoff.uuid)}
                                                className="text-sm font-medium text-amber-800 underline dark:text-amber-200"
                                            >
                                                Open takeoff
                                            </Link>
                                        ) : null}
                                    </>
                                ) : (
                                    <p className="text-sm text-muted-foreground">No takeoff yet.</p>
                                )}
                            </CardContent>
                        </Card>
                        <Card
                            id="installation-estimates"
                            className={cn(
                                projectSectionScrollClass,
                                'border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30',
                                section === 'installation-estimates' && 'ring-2 ring-emerald-600',
                            )}
                        >
                            <CardHeader>
                                <CardTitle>Installation Estimates</CardTitle>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-3">
                                {project.installation_estimates ? (
                                    <>
                                        <p className="font-medium text-foreground">
                                            {project.installation_estimates.count === 1
                                                ? '1 package'
                                                : `${project.installation_estimates.count} packages`}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {formatCurrency(project.installation_estimates.total)}
                                        </p>
                                    </>
                                ) : (
                                    <p className="text-sm text-muted-foreground">No installation estimate yet.</p>
                                )}
                                <Link
                                    href={
                                        options.can.update
                                            ? `${route('admin.projects.edit', project.uuid)}?section=installation-estimates`
                                            : `${route('admin.projects.show', project.uuid)}?section=installation-estimates`
                                    }
                                    className="text-sm font-medium text-emerald-800 underline dark:text-emerald-200"
                                >
                                    {options.can.update ? 'Edit installation estimates' : 'View installation estimates'}
                                </Link>
                                {project.installation_estimates ? (
                                    <div className="flex flex-wrap gap-2">
                                        <Button variant="outline" asChild>
                                            <a href={route('admin.projects.installation-estimates.print', project.uuid)} target="_blank" rel="noreferrer">
                                                <PrinterIcon className="size-4" />
                                                Print estimate
                                            </a>
                                        </Button>
                                        <Button variant="outline" asChild>
                                            <a href={route('admin.projects.installation-estimates.export.pdf', project.uuid)}>
                                                <FileTextIcon className="size-4" />
                                                PDF
                                            </a>
                                        </Button>
                                        <Button variant="outline" asChild>
                                            <a href={route('admin.projects.installation-estimates.export.csv', project.uuid)}>
                                                CSV
                                            </a>
                                        </Button>
                                    </div>
                                ) : null}
                            </CardContent>
                        </Card>
                        <Card
                            id="schedule"
                            className={cn(
                                projectSectionScrollClass,
                                'border-blue-200 bg-blue-50/70 dark:border-blue-900 dark:bg-blue-950/30',
                                section === 'schedule' && 'ring-2 ring-blue-600',
                            )}
                        >
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <CalendarDaysIcon className="size-5 text-muted-foreground" />
                                    Schedule
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-3">
                                {project.work_schedule ? (
                                    <>
                                        <p className="font-medium text-foreground">
                                            {project.work_schedule.starts_on ?? '—'} → {project.work_schedule.ends_on ?? '—'}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {project.work_schedule.employees_count} crew
                                            {project.work_schedule.schedules_count > 1
                                                ? ` · latest of ${project.work_schedule.schedules_count}`
                                                : ''}
                                            {' · '}
                                            {project.work_schedule.status_label}
                                        </p>
                                        {auth.can?.viewEmployees ? (
                                            <Link
                                                href={route('admin.employee-schedules.edit', project.work_schedule.uuid)}
                                                className="text-sm font-medium text-blue-800 underline dark:text-blue-200"
                                            >
                                                Open schedule
                                            </Link>
                                        ) : null}
                                    </>
                                ) : (
                                    <p className="text-sm text-muted-foreground">No schedule yet.</p>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <Card
                        id="bid-dates"
                        className={cn(
                            projectSectionScrollClass,
                            'border-orange-200 bg-orange-50/70 dark:border-orange-900 dark:bg-orange-950/30',
                            section === 'bid-dates' && 'ring-2 ring-orange-600',
                        )}
                    >
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <CalendarDaysIcon className="size-5 text-muted-foreground" />
                                Bid dates
                            </CardTitle>
                            <CardDescription>
                                Every bid date stays on the project. The latest date is the current bid date.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {project.bid_dates && project.bid_dates.length > 0 ? (
                                <div className="flex flex-col gap-3">
                                    {project.bid_dates.map((bidDate, index) => (
                                        <div
                                            key={bidDate.id ?? bidDate.bid_date}
                                            className="grid gap-3 rounded-lg border border-border bg-muted/30 p-4 sm:grid-cols-[10rem_minmax(0,1.4fr)_minmax(10rem,0.9fr)] sm:items-start"
                                        >
                                            <div>
                                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                    {index === 0 ? 'Current bid date' : 'Earlier bid date'}
                                                </p>
                                                <p className="mt-1 font-medium text-foreground">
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
                                                    <p className="mt-1 text-sm font-medium text-emerald-800 dark:text-emerald-200">
                                                        {bidDaysLeftLabel(
                                                            bidDate.bid_date,
                                                            bidDate.bid_time,
                                                        )}
                                                    </p>
                                                ) : null}
                                            </div>
                                            <div>
                                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                    Notes
                                                </p>
                                                <p className="mt-1 text-sm text-foreground">
                                                    {bidDate.notes || 'No notes added.'}
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                    Recorded by
                                                </p>
                                                <p className="mt-1 text-sm text-foreground">
                                                    {bidDate.user?.name || 'Not set'}
                                                </p>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No bid dates added yet.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    {options.can.viewAddendums && (
                    <Card
                        id="addendums"
                        className={cn(
                            projectSectionScrollClass,
                            'border-violet-200 bg-violet-50/70 dark:border-violet-900 dark:bg-violet-950/30',
                            section === 'addendums' && 'ring-2 ring-violet-600',
                        )}
                    >
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <FilePlus2Icon className="size-5 text-muted-foreground" />
                                Addendums
                            </CardTitle>
                            <CardDescription>
                                Addendums issued for this project. A new bid date is added separately when an addendum moves the bid.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {project.addendums && project.addendums.length > 0 ? (
                                <div className="flex flex-col gap-3">
                                    {project.addendums.map((addendum) => (
                                        <div
                                            key={addendum.id ?? addendum.number}
                                            className="flex flex-col gap-4 rounded-lg border border-border bg-muted/30 p-4"
                                        >
                                            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-[8rem_10rem_minmax(0,1fr)_minmax(10rem,0.8fr)]">
                                            <div>
                                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                    Addendum
                                                </p>
                                                <p className="mt-1 font-medium text-foreground">
                                                    {addendum.number}
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                    Issued on
                                                </p>
                                                <p className="mt-1 text-sm text-foreground">
                                                    {addendum.issued_on || 'Not set'}
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                    Document
                                                </p>
                                                {addendum.document?.url ? (
                                                    <a
                                                        href={addendum.document.url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="mt-1 inline-block text-sm font-medium text-emerald-800 underline dark:text-emerald-200"
                                                    >
                                                        {addendum.document.name || 'Open document'}
                                                    </a>
                                                ) : (
                                                    <p className="mt-1 text-sm text-foreground">
                                                        No document
                                                    </p>
                                                )}
                                            </div>
                                            <div>
                                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                    Recorded by
                                                </p>
                                                <p className="mt-1 text-sm text-foreground">
                                                    {addendum.user?.name || 'Not set'}
                                                </p>
                                            </div>
                                            </div>
                                            <div>
                                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                    Notes
                                                </p>
                                                <ProjectNote
                                                    value={addendum.notes}
                                                    empty="No notes added."
                                                />
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No addendums added yet.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                    )}

                    <Card id="contractors" className={cn('border-sky-200 bg-sky-50/70 dark:border-sky-900 dark:bg-sky-950/30', projectSectionScrollClass, section === 'contractors' && 'ring-2 ring-sky-600')}>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <HammerIcon className="size-5 text-muted-foreground" />
                                Contractors
                            </CardTitle>
                            <CardDescription>
                                Contractors and their contacts for this job.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-6">
                            {options.can.viewCompanies && project.companies && project.companies.length > 0 && (
                                <div className="flex flex-wrap gap-2">
                                    {project.companies.map((company) => (
                                        <Badge key={company.uuid} variant="secondary">
                                            {company.name}
                                            {company.main_office ? ` · ${company.main_office}` : ''}
                                        </Badge>
                                    ))}
                                </div>
                            )}
                            {project.contractors?.length > 0 ? (
                                <div className="flex flex-col gap-3">
                                    {project.contractors.map(
                                        (contractor) => (
                                            <div
                                                key={contractor.id}
                                                className="rounded-lg border border-border bg-muted/30 p-4"
                                            >
                                                <dl className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                                                    <DetailItem
                                                        label="Company name"
                                                        value={contractor.name}
                                                    />
                                                    <DetailItem
                                                        label="Contact name"
                                                        value={
                                                            contractor.contact_name
                                                        }
                                                    />
                                                    <DetailItem
                                                        label="Phone number"
                                                        value={
                                                            contractor.phone_number
                                                        }
                                                    />
                                                    <DetailItem
                                                        label="Email address"
                                                        value={
                                                            contractor.email
                                                        }
                                                    />
                                                </dl>
                                            </div>
                                        ),
                                    )}
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No contractors added yet.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <Card id="scope" className={cn('border-amber-200 bg-amber-50/70 dark:border-amber-900 dark:bg-amber-950/30', projectSectionScrollClass, section === 'scope' && 'ring-2 ring-amber-600')}>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <BriefcaseIcon className="size-5 text-muted-foreground" />
                                    Scope of work
                                </CardTitle>
                                <CardDescription>
                                    Scope types for this project.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {project.scopes?.length > 0 ? (
                                    <div className="flex flex-col gap-3">
                                        {project.scopes.map((scope) => (
                                            <div
                                                key={scope.id ?? scope.type}
                                                className="rounded-lg border border-border bg-muted/30 p-4"
                                            >
                                                <p className="font-medium text-foreground">
                                                    {scopeTypeLabel(
                                                        scope.type,
                                                        options.scopeTypes,
                                                    )}
                                                </p>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        No scopes added yet.
                                    </p>
                                )}
                            </CardContent>
                        </Card>

                    <Card id="notes" className={cn('border-amber-200 bg-amber-50/70 dark:border-amber-900 dark:bg-amber-950/30', projectSectionScrollClass, section === 'notes' && 'ring-2 ring-amber-600')}>
                        <CardHeader>
                            <CardTitle>Notes</CardTitle>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-5">
                            <div>
                                <h3 className="text-sm font-medium text-muted-foreground">
                                    Project notes
                                </h3>
                                <ProjectNote
                                    value={project.public_notes}
                                    empty="No notes added."
                                />
                            </div>
                            {options.can.viewSensitiveFields && (
                                <div>
                                    <h3 className="text-sm font-medium text-muted-foreground">
                                        Internal notes
                                    </h3>
                                    <ProjectNote
                                        value={project.internal_notes}
                                        empty="No internal notes added."
                                    />
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {options.can.update && (
                        <ClientCompanyCard
                            projectUuid={project.uuid}
                            company={clientCompany}
                            companies={clientCompanies}
                        />
                    )}
                </div>
            </div>

            <AlertDialog open={isDeleteOpen} onOpenChange={setIsDeleteOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove project?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to remove project “{project.name}”? This action cannot be undone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            type="button"
                            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                            onClick={removeProject}
                        >
                            Remove project
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
