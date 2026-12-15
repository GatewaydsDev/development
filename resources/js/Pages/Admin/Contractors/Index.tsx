import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import ActionHint from '@/Components/ActionHint';
import DirectoryFieldLabel from '@/Components/DirectoryFieldLabel';
import PaginationNav from '@/Components/PaginationNav';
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
import { PageProps } from '@/types';
import { cn } from '@/lib/utils';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    BriefcaseIcon,
    EditIcon,
    HardHatIcon,
    PlusIcon,
    SearchIcon,
    Trash2Icon,
} from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import { phoneTypeLabel, type ContractorsPaginator } from './types';

type IndexProps = {
    filters: {
        search?: string;
        highlight?: string | null;
    };
    contractors: ContractorsPaginator;
};

export default function Index({ filters, contractors }: IndexProps) {
    const { auth } = usePage<PageProps>().props;
    const canCreateContractors = Boolean(auth.can?.createContractors);
    const canUpdateContractors = Boolean(auth.can?.updateContractors);
    const canDeleteContractors = Boolean(auth.can?.deleteContractors);
    const [search, setSearch] = useState(filters.search ?? '');
    const [pendingDeleteContractor, setPendingDeleteContractor] = useState<{
        uuid: string;
        name: string;
    } | null>(null);
    const highlightedContractorUuid = filters.highlight ?? null;

    useEffect(() => {
        if (!highlightedContractorUuid) {
            return;
        }

        document
            .getElementById(`contractor-row-${highlightedContractorUuid}`)
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, [highlightedContractorUuid]);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        router.get(
            route('admin.contractors.index'),
            { search },
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const destroyContractor = (contractorUuid: string) => {
        router.delete(route('admin.contractors.destroy', contractorUuid), {
            preserveScroll: true,
            onFinish: () => setPendingDeleteContractor(null),
        });
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <nav className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <span>Administration</span>
                            <span>/</span>
                            <span className="text-foreground">Contractors</span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Contractors
                        </h2>
                    </div>

                    {canCreateContractors && (
                        <Button asChild variant="create">
                            <Link href={route('admin.contractors.create')}>
                                <PlusIcon className="size-4" />
                                Add contractor
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Contractors" />

            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <div className="grid gap-4 md:ml-auto md:w-full md:max-w-sm">
                        <Card className="border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <HardHatIcon className="size-4 text-emerald-600 dark:text-emerald-300" />
                                    Total contractors
                                </CardTitle>
                                <CardDescription>
                                    Reusable general contractor records.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <p className="text-3xl font-semibold">
                                    {contractors.total}
                                </p>
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="border-sky-200 shadow-sm dark:border-sky-900">
                        <CardHeader className="gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,auto)] lg:items-start">
                            <div>
                                <CardTitle className="flex items-center gap-2"><BriefcaseIcon className="size-4 text-sky-600 dark:text-sky-300" />Contractor directory</CardTitle>
                                <CardDescription>
                                    Search, review, add, and update general
                                    contractor companies and contacts.
                                </CardDescription>
                            </div>
                            <form
                                onSubmit={submit}
                                className="flex w-full min-w-0 max-w-full flex-col gap-2 sm:flex-row sm:flex-wrap"
                            >
                                <ListSearchInput
                                    value={search}
                                    onChange={setSearch}
                                    onClear={() =>
                                        router.get(
                                            route('admin.contractors.index'),
                                            {},
                                            { preserveState: true, replace: true },
                                        )
                                    }
                                    placeholder="Search contractors"
                                />
                                <Button type="submit" className={`${listSearchButtonClassName} bg-emerald-600 text-white hover:bg-emerald-700`}>
                                    <SearchIcon data-icon="inline-start" />
                                    Search
                                </Button>
                            </form>
                        </CardHeader>

                        <CardContent>
                            <div className="overflow-x-auto rounded-lg border border-border">
                                <div className="hidden grid-cols-[1.3fr_1fr_1fr_1fr_auto] gap-4 border-b border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold uppercase text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200 tracking-wide lg:grid">
                                    <div>Contractor</div>
                                    <div>Primary contact</div>
                                    <div>Phone</div>
                                    <div>Projects</div>
                                    <div className="text-right">Actions</div>
                                </div>

                                {contractors.data.length > 0 ? (
                                    contractors.data.map((contractor) => {
                                        const primaryContact =
                                            contractor.contacts.find(
                                                (contact) => contact.is_primary,
                                            ) ?? contractor.contacts[0];

                                        return (
                                            <div
                                                id={`contractor-row-${contractor.uuid}`}
                                                key={contractor.id}
                                                className={cn(
                                                    'grid gap-3 border-b border-border px-4 py-4 last:border-b-0 lg:grid-cols-[1.3fr_1fr_1fr_1fr_auto] lg:items-center lg:gap-4',
                                                    highlightedContractorUuid ===
                                                        contractor.uuid &&
                                                        'bg-emerald-50 dark:bg-emerald-950/30',
                                                )}
                                            >
                                                <div>
                                                    <DirectoryFieldLabel>Contractor</DirectoryFieldLabel>
                                                    <p className="flex items-center gap-1.5 font-medium text-foreground">
                                                        <HardHatIcon className="size-4 text-emerald-600 dark:text-emerald-300" aria-hidden="true" />
                                                        {contractor.name}
                                                    </p>
                                                    {contractor.role ===
                                                    'owner' ? (
                                                        <p className="text-xs text-muted-foreground">
                                                            Owner of the
                                                            project
                                                        </p>
                                                    ) : null}
                                                    <p className="text-sm text-muted-foreground">
                                                        {primaryContact?.email ||
                                                            contractor.website ||
                                                            contractor.uuid}
                                                    </p>
                                                </div>
                                                <div className="text-sm text-muted-foreground">
                                                    <DirectoryFieldLabel>Primary contact</DirectoryFieldLabel>
                                                    {primaryContact?.name ||
                                                        'Not added'}
                                                    {primaryContact?.title ? (
                                                        <span className="block text-xs">
                                                            {primaryContact.title}
                                                        </span>
                                                    ) : null}
                                                </div>
                                                <div className="text-sm text-muted-foreground">
                                                    <DirectoryFieldLabel>Phone</DirectoryFieldLabel>
                                                    {primaryContact?.phone_number ? (
                                                        <>
                                                            {
                                                                primaryContact.phone_number
                                                            }
                                                            {primaryContact.phone_type ? (
                                                                <span className="block text-xs">
                                                                    {phoneTypeLabel(
                                                                        primaryContact.phone_type,
                                                                    )}
                                                                </span>
                                                            ) : null}
                                                        </>
                                                    ) : (
                                                        'Not added'
                                                    )}
                                                </div>
                                                <div>
                                                    <DirectoryFieldLabel>Projects</DirectoryFieldLabel>
                                                    {contractor.projects_count >
                                                    0 ? (
                                                        <Badge variant="outline" className="border-sky-200 bg-sky-100 text-sky-800 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-200">
                                                            <BriefcaseIcon className="size-3" />
                                                            {
                                                                contractor.projects_count
                                                            }
                                                        </Badge>
                                                    ) : (
                                                        <Badge variant="secondary">
                                                            No projects
                                                        </Badge>
                                                    )}
                                                </div>
                                                <div className="flex min-w-0 flex-col gap-1 md:items-end">
                                                    <DirectoryFieldLabel>Actions</DirectoryFieldLabel>
                                                    <div className="flex flex-wrap gap-1.5 md:justify-end">
                                                    {canUpdateContractors && (
                                                        <ActionHint hint="Edit this contractor">
                                                            <Button
                                                                variant="outline"
                                                                size="icon-sm"
                                                                className="border-amber-200 text-amber-600 hover:bg-amber-50 hover:text-amber-700 dark:border-amber-800/60 dark:text-amber-400 dark:hover:bg-amber-950/40"
                                                                asChild
                                                            >
                                                                <Link
                                                                    href={route(
                                                                        'admin.contractors.edit',
                                                                        contractor.uuid,
                                                                    )}
                                                                    aria-label="Edit this contractor"
                                                                >
                                                                    <EditIcon className="size-4" />
                                                                </Link>
                                                            </Button>
                                                        </ActionHint>
                                                    )}
                                                    {canDeleteContractors &&
                                                        contractor.projects_count ===
                                                            0 && (
                                                            <ActionHint hint="Delete this contractor">
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="icon-sm"
                                                                    className="border-destructive/30 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                                    onClick={() =>
                                                                        setPendingDeleteContractor(
                                                                            {
                                                                                uuid: contractor.uuid,
                                                                                name: contractor.name,
                                                                            },
                                                                        )
                                                                    }
                                                                    aria-label="Delete this contractor"
                                                                >
                                                                    <Trash2Icon className="size-4" />
                                                                </Button>
                                                            </ActionHint>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>
                                        );
                                    })
                                ) : (
                                    <div className="px-4 py-12 text-center">
                                        <HardHatIcon className="mx-auto size-10 text-muted-foreground" />
                                        <p className="mt-3 font-medium">
                                            No contractors found
                                        </p>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            Try another search or create the
                                            first contractor.
                                        </p>
                                    </div>
                                )}
                            </div>

                            <PaginationNav
                                paginator={contractors}
                                itemLabel="contractors"
                            />
                        </CardContent>
                    </Card>
                </div>
            </div>

            <AlertDialog
                open={pendingDeleteContractor !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingDeleteContractor(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete contractor?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to delete contractor record for “{pendingDeleteContractor?.name}”? This action cannot be undone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            type="button"
                            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                            onClick={() => {
                                if (pendingDeleteContractor) {
                                    destroyContractor(pendingDeleteContractor.uuid);
                                }
                            }}
                        >
                            Delete contractor
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
