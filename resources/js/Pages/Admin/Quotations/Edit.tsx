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
import { Button } from '@/Components/ui/button';
import { Head, Link, router } from '@inertiajs/react';
import { EyeIcon, FileTextIcon, PrinterIcon, Trash2Icon } from 'lucide-react';
import { useState } from 'react';
import QuotationForm from './Partials/QuotationForm';
import {
    DEFAULT_PROPOSAL_TITLE,
    quotationDocumentHref,
    type QuotationOptions,
    type QuotationPayload,
} from './types';

type EditProps = {
    quotation: QuotationPayload;
    options: QuotationOptions;
};

export default function Edit({ quotation, options }: EditProps) {
    const proposalTitle =
        quotation.proposal_title?.trim() || DEFAULT_PROPOSAL_TITLE;
    const [confirmDelete, setConfirmDelete] = useState(false);

    return (
        <AuthenticatedLayout
            fullWidth
            header={
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <nav
                            aria-label="Breadcrumb"
                            className="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                        >
                            <span>Administration</span>
                            <span>/</span>
                            <Link
                                href={route('admin.quotations.index')}
                                className="transition hover:text-foreground"
                            >
                                Quotations
                            </Link>
                            <span>/</span>
                            <span className="text-foreground">Edit</span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Edit quotation
                        </h2>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" asChild>
                            <a
                                href={quotationDocumentHref(
                                    'admin.quotations.print',
                                    quotation.uuid,
                                    proposalTitle,
                                )}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <PrinterIcon className="size-4" />
                                Print
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a
                                href={quotationDocumentHref(
                                    'admin.quotations.export.pdf',
                                    quotation.uuid,
                                    proposalTitle,
                                )}
                            >
                                <FileTextIcon className="size-4" />
                                PDF
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link
                                href={route(
                                    'admin.quotations.show',
                                    quotation.uuid,
                                )}
                            >
                                <EyeIcon className="size-4" />
                                View
                            </Link>
                        </Button>
                        {options.can.delete && (
                            <Button variant="outline" onClick={() => setConfirmDelete(true)}>
                                <Trash2Icon className="size-4" />
                                Delete
                            </Button>
                        )}
                    </div>
                </div>
            }
        >
            <Head title={`Edit ${quotation.quotation_number}`} />

            <div className="w-full px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
                <div className="w-full">
                    <QuotationForm
                        action={route('admin.quotations.update', quotation.uuid)}
                        method="patch"
                        title="Quotation information"
                        description="Update the project, contractor, and contacts. Previous versions stay in the quotation history as saved records."
                        options={options}
                        quotation={quotation}
                    />
                </div>
            </div>
            <AlertDialog open={confirmDelete} onOpenChange={setConfirmDelete}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete this quotation?</AlertDialogTitle>
                        <AlertDialogDescription>
                            {quotation.quotation_number} will be removed. This cannot be undone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>No, keep it</AlertDialogCancel>
                        <AlertDialogAction
                            variant="destructive"
                            onClick={(event) => {
                                event.preventDefault();
                                router.delete(route('admin.quotations.destroy', quotation.uuid));
                            }}
                        >
                            Yes, delete
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
