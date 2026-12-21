import ActionHint from '@/Components/ActionHint';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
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
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { EditIcon, EyeIcon, HardHatIcon, PlusIcon, SearchIcon, Trash2Icon } from 'lucide-react';
import { FormEvent, Fragment, useState } from 'react';

type SectionRow = {
    id: number;
    uuid: string;
    title: string;
    osha_code: string | null;
    category: string | null;
    installation_types: string[];
    is_active: boolean;
};

type Paginator = {
    data: SectionRow[];
    current_page: number;
    from: number | null;
    last_page: number;
    per_page: number;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
};

type IndexProps = {
    filters: { search: string; category: string; installation: string; status: string };
    categories: { id: number; name: string }[];
    installationTypes: string[];
    canManage: boolean;
    sections: Paginator;
};

export default function Index({ filters, categories, installationTypes, canManage, sections }: IndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [category, setCategory] = useState(filters.category ?? '');
    const [installation, setInstallation] = useState(filters.installation ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [pendingDelete, setPendingDelete] = useState<SectionRow | null>(null);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            route('admin.osha-sections.index'),
            {
                search,
                category,
                installation,
                ...(canManage ? { status } : {}),
            },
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
                            <span className="text-foreground">OSHA meetings</span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            OSHA safety meetings
                        </h2>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={route('admin.osha-meetings.index')}>Daily logs</Link>
                        </Button>
                        {canManage && (
                            <Button asChild variant="create">
                                <Link href={route('admin.osha-sections.create')}>
                                    <PlusIcon className="size-4" />
                                    Add topic
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>
            }
        >
            <Head title="OSHA safety meetings" />
            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <div className="grid gap-4 md:ml-auto md:w-full md:max-w-sm">
                        <Card className="border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <HardHatIcon className="size-4 text-emerald-600 dark:text-emerald-300" />
                                    Safety topics
                                </CardTitle>
                                <CardDescription>
                                    Topics a foreman presents at the daily safety meeting.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <p className="text-3xl font-semibold">{sections.total}</p>
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="border-sky-200 shadow-sm dark:border-sky-900">
                        <CardHeader className="gap-4">
                            <div>
                                <CardTitle className="flex items-center gap-2">
                                    <HardHatIcon className="size-4 text-sky-600 dark:text-sky-300" />
                                    OSHA topics
                                </CardTitle>
                                <CardDescription>
                                    Search by title, OSHA code, category, or installation type.
                                </CardDescription>
                            </div>
                            <form onSubmit={submit} className="flex flex-col gap-2 lg:flex-row lg:items-center">
                                <ListSearchInput
                                    value={search}
                                    onChange={setSearch}
                                    onClear={() => {
                                        setSearch('');
                                        router.get(route('admin.osha-sections.index'), {}, { preserveState: true, replace: true });
                                    }}
                                    placeholder="Search topics"
                                />
                                <select
                                    value={category}
                                    aria-label="Category"
                                    onChange={(event) => setCategory(event.target.value)}
                                    className="h-11 min-w-[12rem] shrink-0 rounded-md border border-border bg-background px-3 text-sm text-foreground"
                                >
                                    <option value="">All categories</option>
                                    {categories.map((item) => (
                                        <option key={item.id} value={item.id}>{item.name}</option>
                                    ))}
                                </select>
                                <select
                                    value={installation}
                                    aria-label="Installation type"
                                    onChange={(event) => setInstallation(event.target.value)}
                                    className="h-11 min-w-[14rem] shrink-0 rounded-md border border-border bg-background px-3 text-sm text-foreground"
                                >
                                    <option value="">All installation types</option>
                                    {installationTypes.map((type) => (
                                        <option key={type} value={type}>{type}</option>
                                    ))}
                                </select>
                                {canManage && (
                                    <select
                                        value={status}
                                        aria-label="Status"
                                        onChange={(event) => setStatus(event.target.value)}
                                        className="h-11 min-w-[12rem] shrink-0 rounded-md border border-border bg-background px-3 text-sm text-foreground"
                                    >
                                        <option value="">All statuses</option>
                                        <option value="active">Visible</option>
                                        <option value="inactive">Hidden</option>
                                    </select>
                                )}
                                <Button type="submit" className={`${listSearchButtonClassName} bg-emerald-600 text-white hover:bg-emerald-700`}>
                                    <SearchIcon data-icon="inline-start" />
                                    Search
                                </Button>
                            </form>
                        </CardHeader>
                        <CardContent>
                            <div className="scroll-edge max-h-[calc(100dvh-12rem)] overflow-auto rounded-lg border border-border">
                                <div className="grid min-w-[64rem] grid-cols-[minmax(18rem,1.6fr)_9rem_14rem_8rem_9rem] text-sm">
                                    <div className="sticky left-0 top-0 z-30 border-b border-r border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                                        Topic
                                    </div>
                                    {['Code', 'Category', 'Status'].map((label) => (
                                        <div
                                            key={label}
                                            className="sticky top-0 z-20 border-b border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200"
                                        >
                                            {label}
                                        </div>
                                    ))}
                                    <div className="sticky top-0 z-20 border-b border-emerald-200 bg-emerald-50 px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                                        Actions
                                    </div>
                                    {sections.data.length === 0 ? (
                                        <p className="col-span-full px-4 py-8 text-sm text-muted-foreground">
                                            No safety topics match that search.
                                        </p>
                                    ) : (
                                        sections.data.map((section) => (
                                            <Fragment key={section.uuid}>
                                                <div className="sticky left-0 z-10 border-b border-r border-border bg-card px-4 py-4">
                                                    <p className="font-medium text-foreground wrap-break-word">{section.title}</p>
                                                    {section.installation_types.length > 0 && (
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            {section.installation_types.join(', ')}
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="flex items-center border-b border-border px-4 py-4 text-muted-foreground">
                                                    {section.osha_code || '—'}
                                                </div>
                                                <div className="flex items-center border-b border-border px-4 py-4 text-muted-foreground">
                                                    {section.category || '—'}
                                                </div>
                                                <div className="flex items-center border-b border-border px-4 py-4">
                                                    <Badge
                                                        variant="outline"
                                                        className={cn(
                                                            section.is_active
                                                                ? 'border-emerald-200 bg-emerald-100 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                                                                : 'border-border bg-muted text-muted-foreground',
                                                        )}
                                                    >
                                                        {section.is_active ? 'Visible' : 'Hidden'}
                                                    </Badge>
                                                </div>
                                                <div className="flex items-center justify-end gap-1.5 border-b border-border px-4 py-4">
                                                    <ActionHint hint="Present this topic">
                                                        <Button variant="outline" size="icon-sm" asChild>
                                                            <Link href={route('admin.osha-sections.show', section.uuid)} aria-label="Present this topic">
                                                                <EyeIcon className="size-4" />
                                                            </Link>
                                                        </Button>
                                                    </ActionHint>
                                                    {canManage && (
                                                        <ActionHint hint="Edit this topic">
                                                            <Button
                                                                variant="outline"
                                                                size="icon-sm"
                                                                className="border-amber-200 text-amber-600 hover:bg-amber-50 hover:text-amber-700 dark:border-amber-800/60 dark:text-amber-400 dark:hover:bg-amber-950/40"
                                                                asChild
                                                            >
                                                                <Link href={route('admin.osha-sections.edit', section.uuid)} aria-label="Edit this topic">
                                                                    <EditIcon className="size-4" />
                                                                </Link>
                                                            </Button>
                                                        </ActionHint>
                                                    )}
                                                    {canManage && (
                                                        <ActionHint hint="Delete this topic">
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="icon-sm"
                                                                className="border-destructive/30 text-destructive hover:bg-destructive/10"
                                                                aria-label="Delete this topic"
                                                                onClick={() => setPendingDelete(section)}
                                                            >
                                                                <Trash2Icon className="size-4" />
                                                            </Button>
                                                        </ActionHint>
                                                    )}
                                                </div>
                                            </Fragment>
                                        ))
                                    )}
                                </div>
                            </div>
                            {sections.last_page > 1 && (
                                <div className="mt-4">
                                    <PaginationNav paginator={sections} itemLabel="topics" />
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>

            <AlertDialog open={pendingDelete !== null} onOpenChange={(open) => !open && setPendingDelete(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete this safety topic?</AlertDialogTitle>
                        <AlertDialogDescription>
                            {pendingDelete?.title} will be removed from the meetings a foreman can present.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                if (!pendingDelete) {
                                    return;
                                }
                                router.delete(route('admin.osha-sections.destroy', pendingDelete.uuid), {
                                    preserveScroll: true,
                                    onFinish: () => setPendingDelete(null),
                                });
                            }}
                        >
                            Delete
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
