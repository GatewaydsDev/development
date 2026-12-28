import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PaymentChangeWarning from '@/Components/PaymentChangeWarning';
import RecordEmailDrafts from '@/Components/RecordEmailDrafts';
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
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    ClipboardListIcon,
    EditIcon,
    FileTextIcon,
    HammerIcon,
    HistoryIcon,
    PrinterIcon,
    TrashIcon,
} from 'lucide-react';
import {
    combinedPriceAmountFromBid,
    formatMoney,
    type BidOptions,
    type BidPayload,
} from './types';

type ShowProps = {
    bid: BidPayload;
    options: BidOptions;
};

function DetailItem({
    label,
    value,
}: {
    label: string;
    value?: string | number | null;
}) {
    return (
        <div className="min-w-0 rounded-lg border border-border bg-background p-3 sm:p-4">
            <dt className="text-xs font-medium text-muted-foreground sm:text-sm">
                {label}
            </dt>
            <dd className="mt-1 break-words text-sm font-medium text-foreground sm:text-base">
                {value || 'Not added yet'}
            </dd>
        </div>
    );
}

export default function Show({ bid, options }: ShowProps) {
    const combinedPrice = combinedPriceAmountFromBid(bid);
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const removeBid = () => {
        router.delete(route('admin.bids.destroy', bid.uuid));
    };

    return (
        <AuthenticatedLayout
            stickyTitle={
                bid.project?.name
                    ? `Bid details — ${bid.project.name}`
                    : 'Bid details'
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
                                href={route('admin.bids.index')}
                                className="transition hover:text-foreground"
                            >
                                Bids
                            </Link>
                            <span>/</span>
                            <span className="text-foreground">
                                {bid.project?.name}
                            </span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Bid details
                        </h2>
                    </div>
                    <div className="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto sm:flex-wrap">
                        {options.can.viewPage && (
                        <>
                        <Button variant="outline" className="min-h-11 w-full sm:w-auto" asChild>
                            <a
                                href={route('admin.bids.print', bid.uuid)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <PrinterIcon className="size-4" />
                                Print
                            </a>
                        </Button>
                        <Button variant="outline" className="min-h-11 w-full sm:w-auto" asChild>
                            <a href={route('admin.bids.export.pdf', bid.uuid)}>
                                <FileTextIcon className="size-4" />
                                PDF
                            </a>
                        </Button>
                        <Button variant="outline" className="min-h-11 w-full text-xs sm:w-auto sm:text-sm" asChild>
                            <a href={route('admin.bids.export.word', bid.uuid)}>
                                <FileTextIcon className="size-4" />
                                Word 2026
                            </a>
                        </Button>
                        </>
                        )}
                        {options.can.update && (
                            <Button asChild className="min-h-11 w-full sm:w-auto">
                                <Link href={route('admin.bids.edit', bid.uuid)}>
                                    <EditIcon className="size-4" />
                                    Edit
                                </Link>
                            </Button>
                        )}
                        {bid.quotation ? (
                            <Button variant="outline" className="min-h-11 w-full sm:w-auto" asChild>
                                <Link
                                    href={route(
                                        'admin.quotations.show',
                                        bid.quotation.uuid,
                                    )}
                                >
                                    <ClipboardListIcon className="size-4" />
                                    Open quotation
                                </Link>
                            </Button>
                        ) : null}
                        {options.can.delete && (
                            <Button
                                variant="outline"
                                className="min-h-11 w-full sm:w-auto"
                                onClick={() => setIsDeleteOpen(true)}
                            >
                                <TrashIcon className="size-4" />
                                Remove
                            </Button>
                        )}
                    </div>
                </div>
            }
        >
            <Head title={`Bid: ${bid.project?.name ?? 'Details'}`} />

            <div className="py-3 sm:py-8">
                <div className="flex w-full flex-col gap-4 px-3 sm:gap-6 sm:px-6 lg:px-8">
                    <PaymentChangeWarning />
                    <RecordEmailDrafts recordType="bid" recordId={bid.uuid} />
                    <Card className="border-sky-200 bg-sky-50/70 max-sm:rounded-none max-sm:border-x-0 dark:border-sky-900 dark:bg-sky-950/30">
                        <CardHeader className="p-3 sm:p-6">
                            <CardTitle className="flex items-center gap-2">
                                <ClipboardListIcon className="size-4 text-sky-600 dark:text-sky-300" />
                                Project
                            </CardTitle>
                            <CardDescription>
                                The project this bid belongs to.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-3 pt-0 sm:p-6 sm:pt-0">
                            <dl className="grid grid-cols-2 gap-2 sm:gap-4 md:grid-cols-3">
                                <DetailItem
                                    label="Project name"
                                    value={bid.project?.name}
                                />
                                <DetailItem
                                    label="Authorized representative"
                                    value={bid.assignee?.name}
                                />
                                <DetailItem
                                    label="Project number"
                                    value={bid.project?.project_number}
                                />
                                <DetailItem
                                    label="Project address"
                                    value={bid.project?.site_address}
                                />
                                <DetailItem
                                    label="Source quotation"
                                    value={
                                        bid.quotation
                                            ? `${bid.quotation.quotation_number} — ${bid.quotation.title}`
                                            : null
                                    }
                                />
                                {options.can.viewStages && (
                                <DetailItem
                                    label="Current stage"
                                    value={bid.current_stage}
                                />
                                )}
                                <DetailItem
                                    label="Latest total"
                                    value={formatMoney(bid.latest_total)}
                                />
                                <DetailItem
                                    label="Combined price"
                                    value={
                                        combinedPrice
                                            ? formatMoney(combinedPrice)
                                            : null
                                    }
                                />
                            </dl>
                            {options.can.viewRevisions && (
                            <div className="mt-6 flex flex-col gap-3">
                                <h3 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                    <HistoryIcon className="size-4 text-muted-foreground" />
                                    Bid revisions
                                </h3>
                                {bid.revisions && bid.revisions.length > 0 ? (
                                    <div className="flex flex-col gap-3">
                                        {bid.revisions.map((revision) => (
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
                                                {revision.notes ? (
                                                    <div>
                                                        <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                            Notes
                                                        </p>
                                                        <p className="mt-1 text-sm text-foreground">
                                                            {revision.notes}
                                                        </p>
                                                    </div>
                                                ) : null}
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
                            {options.can.viewPage && (
                            <>
                                <p className="mt-4 text-sm font-medium text-foreground">
                                    Bid information
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Scope, shipping and handling, basis and
                                    qualification, and the rest of the bid
                                    wording.
                                </p>
                            {bid.notes ? (
                                <div
                                    className="rich-text-content mt-2 rounded-lg border border-border bg-background p-4"
                                    dangerouslySetInnerHTML={{
                                        __html: bid.notes,
                                    }}
                                />
                            ) : (
                                <p className="mt-2 text-sm text-muted-foreground">
                                    No bid information yet.
                                </p>
                            )}
                            </>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="border-amber-200 bg-amber-50/70 max-sm:rounded-none max-sm:border-x-0 dark:border-amber-900 dark:bg-amber-950/30">
                        <CardHeader className="p-3 sm:p-6">
                            <CardTitle className="flex items-center gap-2">
                                <HammerIcon className="size-4 text-muted-foreground" />
                                Contractors
                            </CardTitle>
                            <CardDescription>
                                Contractors on this job.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4 p-3 pt-0 sm:gap-6 sm:p-6 sm:pt-0">
                            {(bid.project?.contractors?.length ?? 0) > 0 ? (
                                bid.project?.contractors?.map((contractor) => (
                                    <dl
                                        key={contractor.id}
                                        className="grid grid-cols-2 gap-2 sm:gap-4 xl:grid-cols-4"
                                    >
                                        <DetailItem
                                            label="Company name"
                                            value={contractor.name}
                                        />
                                        <DetailItem
                                            label="Contact name"
                                            value={contractor.contact_name}
                                        />
                                        <DetailItem
                                            label="Phone number"
                                            value={contractor.phone_number}
                                        />
                                        <DetailItem
                                            label="Email address"
                                            value={contractor.email}
                                        />
                                    </dl>
                                ))
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No contractors added to this
                                    project yet.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    {options.can.viewStages && (
                    <Card className="border-violet-200 bg-violet-50/70 max-sm:rounded-none max-sm:border-x-0 dark:border-violet-900 dark:bg-violet-950/30">
                        <CardHeader className="p-3 sm:p-6">
                            <CardTitle>Stages</CardTitle>
                            <CardDescription>
                                One-to-many bid stages such as preliminary bid.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-3 p-3 pt-0 sm:p-6 sm:pt-0">
                            {bid.stages.length > 0 ? (
                                bid.stages.map((stage) => (
                                    <div
                                        key={stage.id ?? stage.stage_type_id}
                                        className="flex flex-col items-start gap-2 rounded-lg border border-border p-3 sm:flex-row sm:items-center sm:justify-between sm:gap-3 sm:p-4"
                                    >
                                        <div>
                                            <p className="font-medium text-foreground">
                                                {stage.name}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {stage.notes ||
                                                    'No stage notes'}
                                            </p>
                                        </div>
                                        <Badge variant="outline">
                                            {stage.stage_date || 'No date'}
                                        </Badge>
                                    </div>
                                ))
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No stages added yet.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                    )}

                </div>
            </div>

            <AlertDialog open={isDeleteOpen} onOpenChange={setIsDeleteOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove bid?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to remove this bid{bid.project?.name ? ` for “${bid.project.name}”` : ''}? This action cannot be undone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            type="button"
                            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                            onClick={removeBid}
                        >
                            Remove bid
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
