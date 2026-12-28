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
    EditIcon,
    PlusIcon,
    SearchIcon,
    Trash2Icon,
    WrenchIcon,
} from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import type { ServicesPaginator } from './types';

type IndexProps = {
    filters: {
        search?: string;
        highlight?: string | null;
    };
    services: ServicesPaginator;
};

export default function Index({ filters, services }: IndexProps) {
    const { auth } = usePage<PageProps>().props;
    const canCreateServices = Boolean(auth.can?.createServices);
    const canUpdateServices = Boolean(auth.can?.updateServices);
    const canDeleteServices = Boolean(auth.can?.deleteServices);
    const [search, setSearch] = useState(filters.search ?? '');
    const [pendingDeleteService, setPendingDeleteService] = useState<{
        uuid: string;
        name: string;
    } | null>(null);
    const highlightedServiceUuid = filters.highlight ?? null;

    useEffect(() => {
        if (!highlightedServiceUuid) {
            return;
        }

        document
            .getElementById(`service-row-${highlightedServiceUuid}`)
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, [highlightedServiceUuid]);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        router.get(
            route('admin.services.index'),
            { search },
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const destroyService = (serviceUuid: string) => {
        router.delete(route('admin.services.destroy', serviceUuid), {
            preserveScroll: true,
            onFinish: () => setPendingDeleteService(null),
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
                            <span className="text-foreground">Services</span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            Services
                        </h2>
                    </div>

                    {canCreateServices && (
                        <Button asChild variant="create">
                            <Link href={route('admin.services.create')}>
                                <PlusIcon className="size-4" />
                                Add service
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Services" />

            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <div className="grid gap-4 md:ml-auto md:w-full md:max-w-sm">
                        <Card className="border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <WrenchIcon className="size-4 text-emerald-600 dark:text-emerald-300" />
                                    Total services
                                </CardTitle>
                                <CardDescription>
                                    Reusable work performed on a product.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <p className="text-3xl font-semibold">
                                    {services.total}
                                </p>
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="border-sky-200 shadow-sm dark:border-sky-900">
                        <CardHeader className="gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,auto)] lg:items-start">
                            <div>
                                <CardTitle className="flex items-center gap-2"><WrenchIcon className="size-4 text-sky-600 dark:text-sky-300" />Service directory</CardTitle>
                                <CardDescription>
                                    Add and update services such as Assembly w/
                                    vision glazing, then pair them with a
                                    product on a bid.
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
                                            route('admin.services.index'),
                                            {},
                                            { preserveState: true, replace: true },
                                        )
                                    }
                                    placeholder="Search services"
                                />
                                <Button type="submit" className={`${listSearchButtonClassName} bg-emerald-600 text-white hover:bg-emerald-700`}>
                                    <SearchIcon data-icon="inline-start" />
                                    Search
                                </Button>
                            </form>
                        </CardHeader>

                        <CardContent>
                            <div className="overflow-x-auto rounded-lg border border-border">
                                <div className="hidden grid-cols-[1.4fr_1fr_auto] gap-4 border-b border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200 md:grid">
                                    <div>Service</div>
                                    <div>Used on bids</div>
                                    <div className="text-right">Actions</div>
                                </div>

                                {services.data.length > 0 ? (
                                    services.data.map((item) => (
                                        <div
                                            id={`service-row-${item.uuid}`}
                                            key={item.id}
                                            className={cn(
                                                'grid gap-3 border-b border-border px-4 py-4 last:border-b-0 md:grid-cols-[1.4fr_1fr_auto] md:items-center md:gap-4',
                                                highlightedServiceUuid ===
                                                    item.uuid &&
                                                    'bg-emerald-50 dark:bg-emerald-950/30',
                                            )}
                                        >
                                            <div className="min-w-0">
                                                <DirectoryFieldLabel hideFrom="md">
                                                    Service
                                                </DirectoryFieldLabel>
                                                <p className="flex items-center gap-1.5 font-medium text-foreground wrap-break-word">
                                                    <WrenchIcon className="size-4 shrink-0 text-emerald-600 dark:text-emerald-300" aria-hidden="true" />
                                                    {item.name}
                                                </p>
                                                {item.description ? (
                                                    <p className="mt-1 truncate text-sm text-muted-foreground">
                                                        {item.description}
                                                    </p>
                                                ) : null}
                                            </div>
                                            <div className="text-sm text-muted-foreground">
                                                <DirectoryFieldLabel hideFrom="md">
                                                    Used on bids
                                                </DirectoryFieldLabel>
                                                <Badge variant="outline" className="border-sky-200 bg-sky-100 text-sky-800 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-200">
                                                    {item.bid_count ?? 0}
                                                </Badge>
                                            </div>
                                            <div className="flex min-w-0 flex-col gap-1 md:items-end">
                                                <DirectoryFieldLabel hideFrom="md">
                                                    Actions
                                                </DirectoryFieldLabel>
                                                <div className="flex flex-wrap justify-end gap-1.5">
                                                {canUpdateServices && (
                                                    <ActionHint hint="Edit this service">
                                                        <Button
                                                            variant="outline"
                                                            size="icon-sm"
                                                            className="border-amber-200 text-amber-600 hover:bg-amber-50 hover:text-amber-700 dark:border-amber-800/60 dark:text-amber-400 dark:hover:bg-amber-950/40"
                                                            asChild
                                                        >
                                                            <Link
                                                                href={route(
                                                                    'admin.services.edit',
                                                                    item.uuid,
                                                                )}
                                                                aria-label="Edit this service"
                                                            >
                                                                <EditIcon className="size-4" />
                                                            </Link>
                                                        </Button>
                                                    </ActionHint>
                                                )}
                                                {canDeleteServices &&
                                                    (item.bid_count ?? 0) ===
                                                        0 && (
                                                        <ActionHint hint="Delete this service">
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="icon-sm"
                                                                className="border-destructive/30 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                                onClick={() =>
                                                                    setPendingDeleteService(
                                                                        {
                                                                            uuid: item.uuid,
                                                                            name: item.name,
                                                                        },
                                                                    )
                                                                }
                                                                aria-label="Delete this service"
                                                            >
                                                                <Trash2Icon className="size-4" />
                                                            </Button>
                                                        </ActionHint>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    ))
                                ) : (
                                    <div className="px-4 py-12 text-center">
                                        <WrenchIcon className="mx-auto size-10 text-muted-foreground" />
                                        <p className="mt-3 font-medium">
                                            No services found
                                        </p>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            Try another search or create the
                                            first service.
                                        </p>
                                    </div>
                                )}
                            </div>

                            <PaginationNav
                                paginator={services}
                                itemLabel="services"
                            />
                        </CardContent>
                    </Card>
                </div>
            </div>

            <AlertDialog
                open={pendingDeleteService !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingDeleteService(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete service?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to delete service “{pendingDeleteService?.name}”? This action cannot be undone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            type="button"
                            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                            onClick={() => {
                                if (pendingDeleteService) {
                                    destroyService(pendingDeleteService.uuid);
                                }
                            }}
                        >
                            Delete service
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
