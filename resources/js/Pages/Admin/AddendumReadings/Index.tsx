import FormSection from '@/Components/ContactDirectory/FormSection';
import ActionHint from '@/Components/ActionHint';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import PaginationNav, { type Paginator } from '@/Components/PaginationNav';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/Components/ui/dialog';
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
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { EyeIcon, FileSearchIcon, PencilIcon, PlusIcon, SearchIcon, Trash2Icon } from 'lucide-react';
import { FormEvent, useState } from 'react';
import type { Scanner } from './scanner';

type Reading = {
    uuid: string;
    title: string;
    link_kind: 'project' | 'lead' | 'none';
    link_label: string;
    source_kind: string;
    source_label: string;
    keywords: string[];
    match_count: number;
    missing_count: number;
    pages_saved: number;
    author?: string | null;
    updated_at?: string | null;
};

type Props = {
    filters: { search?: string };
    readings: Paginator & { data: Reading[] };
    scanner: Scanner;
};

function Keywords({ keywords, onShowAll }: { keywords: string[]; onShowAll: () => void }) {
    if (keywords.length === 0) {
        return <span className="text-xs text-muted-foreground">No keywords</span>;
    }

    const preview = keywords.slice(0, 2);
    const hidden = keywords.length - preview.length;

    return (
        <div className="flex max-w-56 items-center gap-1">
            {preview.map((keyword, index) => (
                <Badge key={`${keyword}-${index}`} variant="secondary" className="max-w-24" title={keyword}>
                    <span className="truncate">{keyword}</span>
                </Badge>
            ))}
            {hidden > 0 ? (
                <Button type="button" variant="outline" size="sm" className="h-6 shrink-0 px-2 text-xs" onClick={onShowAll}>
                    Show all
                </Button>
            ) : null}
        </div>
    );
}

export default function Index({ filters, readings, scanner }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [pendingDelete, setPendingDelete] = useState<Reading | null>(null);
    const [openKeywords, setOpenKeywords] = useState<Reading | null>(null);

    const submitSearch = (event: FormEvent) => {
        event.preventDefault();
        router.get(route(scanner.routes.index), { search }, { preserveState: true, replace: true });
    };

    return (
        <AuthenticatedLayout
            stickyTitle={scanner.title}
            header={(
                <div>
                    <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:gap-2 sm:text-sm">
                        <span>Work</span>
                        <span>/</span>
                        <span className="text-foreground">{scanner.title}</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{scanner.title}</h2>
                </div>
            )}
        >
            <Head title={scanner.title} />
            <div className="py-3 sm:py-6">
                <div className="mx-auto max-w-screen-2xl space-y-3 px-3 sm:space-y-4 sm:px-6 lg:px-8">
                    <FormSection
                        title={scanner.listTitle}
                        icon={FileSearchIcon}
                        tone="emerald"
                        description={scanner.listDescription}
                        action={(
                            <Button asChild className="w-full sm:w-auto">
                                <Link href={route(scanner.routes.create)}>
                                    <PlusIcon className="size-4" />
                                    New scan
                                </Link>
                            </Button>
                        )}
                    >
                        <div className="space-y-3">
                            <form onSubmit={submitSearch} className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                <ListSearchInput value={search} onChange={setSearch} placeholder="Search title or source" className="min-w-0 flex-1" />
                                <Button type="submit" className={listSearchButtonClassName}>
                                    <SearchIcon className="size-4" />
                                    Search
                                </Button>
                            </form>
                            <div className="divide-y overflow-hidden rounded-md border bg-background lg:hidden">
                                {readings.data.length === 0 ? (
                                    <p className="px-3 py-6 text-center text-sm text-muted-foreground">No scans yet.</p>
                                ) : readings.data.map((reading) => (
                                    <article key={reading.uuid} className="space-y-1 px-3 py-2.5">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium">{reading.title}</p>
                                                <p className="truncate text-xs text-muted-foreground">{reading.source_label || 'No source'}</p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {reading.link_kind === 'none' ? 'None' : `${reading.link_kind === 'project' ? 'Project' : 'Lead'} · ${reading.link_label}`}
                                                </p>
                                            </div>
                                            <div className="flex shrink-0">
                                                <Button variant="ghost" size="icon" asChild>
                                                    <Link href={route(scanner.routes.show, reading.uuid)} aria-label="View"><EyeIcon className="size-4" /></Link>
                                                </Button>
                                                <Button variant="ghost" size="icon" asChild>
                                                    <Link href={route(scanner.routes.edit, reading.uuid)} aria-label="Edit"><PencilIcon className="size-4" /></Link>
                                                </Button>
                                                <Button variant="ghost" size="icon" aria-label="Remove" onClick={() => setPendingDelete(reading)}>
                                                    <Trash2Icon className="size-4" />
                                                </Button>
                                            </div>
                                        </div>
                                        <Keywords keywords={reading.keywords} onShowAll={() => setOpenKeywords(reading)} />
                                        <p className="text-xs">
                                            {reading.pages_saved} page{reading.pages_saved === 1 ? '' : 's'} saved
                                            {' · '}
                                            {reading.match_count} match{reading.match_count === 1 ? '' : 'es'}
                                            {reading.missing_count > 0 ? <span className="text-rose-600"> · {reading.missing_count} missing</span> : null}
                                        </p>
                                    </article>
                                ))}
                            </div>
                            <div className="hidden max-h-[calc(100dvh-14rem)] overflow-auto rounded-md border lg:block">
                                <table className="w-full min-w-[68rem] border-separate border-spacing-0 text-sm">
                                    <thead>
                                        <tr className="text-left text-muted-foreground">
                                            <th className="sticky left-0 top-0 z-30 w-64 min-w-64 border-b border-r border-border bg-muted px-3 py-2 font-medium">Title</th>
                                            <th className="sticky top-0 z-20 min-w-44 border-b border-border bg-muted px-3 py-2 font-medium">Link</th>
                                            <th className="sticky top-0 z-20 min-w-56 border-b border-border bg-muted px-3 py-2 font-medium">Source</th>
                                            <th className="sticky top-0 z-20 min-w-56 border-b border-border bg-muted px-3 py-2 font-medium">Keywords</th>
                                            <th className="sticky top-0 z-20 min-w-36 border-b border-border bg-muted px-3 py-2 font-medium">Matches</th>
                                            <th className="sticky top-0 z-20 min-w-32 border-b border-border bg-muted px-3 py-2 font-medium">Pages saved</th>
                                            <th className="sticky top-0 z-20 min-w-36 border-b border-border bg-muted px-3 py-2 text-right font-medium">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {readings.data.length === 0 ? (
                                            <tr>
                                                <td colSpan={7} className="px-3 py-8 text-center text-muted-foreground">No scans yet.</td>
                                            </tr>
                                        ) : readings.data.map((reading) => (
                                            <tr key={reading.uuid}>
                                                <td className="sticky left-0 z-10 w-64 min-w-64 max-w-64 border-b border-r border-border bg-background px-3 py-3 font-medium">
                                                    <span className="block truncate">{reading.title}</span>
                                                </td>
                                                <td className="max-w-xs border-b border-border bg-background px-3 py-3">
                                                    {reading.link_kind === 'none' ? (
                                                        <span className="text-muted-foreground">None</span>
                                                    ) : (
                                                        <span className="block min-w-0">
                                                            <span className="text-xs text-muted-foreground">{reading.link_kind === 'project' ? 'Project' : 'Lead'}</span>
                                                            <span className="block truncate">{reading.link_label}</span>
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="max-w-xs truncate border-b border-border bg-background px-3 py-3 text-muted-foreground">{reading.source_label}</td>
                                                <td className="border-b border-border bg-background px-3 py-3"><Keywords keywords={reading.keywords} onShowAll={() => setOpenKeywords(reading)} /></td>
                                                <td className="whitespace-nowrap border-b border-border bg-background px-3 py-3">
                                                    {reading.match_count}
                                                    {reading.missing_count > 0 ? <span className="text-rose-600"> · {reading.missing_count} missing</span> : null}
                                                </td>
                                                <td className="border-b border-border bg-background px-3 py-3 tabular-nums">{reading.pages_saved}</td>
                                                <td className="border-b border-border bg-background px-3 py-3">
                                                    <div className="flex justify-end gap-1">
                                                        <ActionHint hint="View">
                                                            <Button variant="ghost" size="icon" asChild>
                                                                <Link href={route(scanner.routes.show, reading.uuid)}><EyeIcon className="size-4" /></Link>
                                                            </Button>
                                                        </ActionHint>
                                                        <ActionHint hint="Edit">
                                                            <Button variant="ghost" size="icon" asChild>
                                                                <Link href={route(scanner.routes.edit, reading.uuid)}><PencilIcon className="size-4" /></Link>
                                                            </Button>
                                                        </ActionHint>
                                                        <ActionHint hint="Remove">
                                                            <Button variant="ghost" size="icon" onClick={() => setPendingDelete(reading)}>
                                                                <Trash2Icon className="size-4" />
                                                            </Button>
                                                        </ActionHint>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <PaginationNav paginator={readings} itemLabel="readings" />
                        </div>
                    </FormSection>
                </div>
            </div>
            <Dialog open={openKeywords !== null} onOpenChange={(open) => { if (!open) setOpenKeywords(null); }}>
                <DialogContent className="max-w-lg">
                    <DialogTitle className="pr-8">{openKeywords?.title ?? 'Keywords'}</DialogTitle>
                    <div className="flex flex-wrap gap-1.5">
                        {openKeywords?.keywords.map((keyword, index) => (
                            <Badge key={`${keyword}-${index}`} variant="secondary">{keyword}</Badge>
                        ))}
                    </div>
                </DialogContent>
            </Dialog>
            <AlertDialog open={pendingDelete !== null} onOpenChange={(open) => { if (!open) setPendingDelete(null); }}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove this reading?</AlertDialogTitle>
                        <AlertDialogDescription>{pendingDelete?.title} and its saved file will be deleted.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={() => {
                            if (pendingDelete) {
                                router.delete(route(scanner.routes.destroy, pendingDelete.uuid));
                            }
                            setPendingDelete(null);
                        }}>
                            Remove
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
