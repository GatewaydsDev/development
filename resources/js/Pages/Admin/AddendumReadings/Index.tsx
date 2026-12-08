import FormSection from '@/Components/ContactDirectory/FormSection';
import ActionHint from '@/Components/ActionHint';
import ListSearchInput, { listSearchButtonClassName } from '@/Components/ListSearchInput';
import PaginationNav, { type Paginator } from '@/Components/PaginationNav';
import { Button } from '@/Components/ui/button';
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
    source_kind: string;
    source_label: string;
    keywords: string[];
    match_count: number;
    missing_count: number;
    author?: string | null;
    updated_at?: string | null;
};

type Props = {
    filters: { search?: string };
    readings: Paginator & { data: Reading[] };
    scanner: Scanner;
};

function keywordLine(keywords: string[]): string {
    if (keywords.length === 0) {
        return 'No keywords';
    }

    const shown = keywords.slice(0, 3).join(', ');
    const extra = keywords.length - 3;

    return extra > 0 ? `${shown} +${extra}` : shown;
}

export default function Index({ filters, readings, scanner }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [pendingDelete, setPendingDelete] = useState<Reading | null>(null);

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
                <div className="mx-auto max-w-7xl space-y-3 px-3 sm:space-y-4 sm:px-6 lg:px-8">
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
                                        <p className="truncate text-xs text-muted-foreground" title={reading.keywords.join(', ')}>{keywordLine(reading.keywords)}</p>
                                        <p className="text-xs">
                                            {reading.match_count} match{reading.match_count === 1 ? '' : 'es'}
                                            {reading.missing_count > 0 ? <span className="text-rose-600"> · {reading.missing_count} missing</span> : null}
                                        </p>
                                    </article>
                                ))}
                            </div>
                            <div className="hidden overflow-x-auto lg:block">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-left text-muted-foreground">
                                            <th className="px-3 py-2 font-medium">Title</th>
                                            <th className="px-3 py-2 font-medium">Source</th>
                                            <th className="px-3 py-2 font-medium">Keywords</th>
                                            <th className="px-3 py-2 font-medium">Matches</th>
                                            <th className="px-3 py-2 text-right font-medium">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {readings.data.length === 0 ? (
                                            <tr>
                                                <td colSpan={5} className="px-3 py-8 text-center text-muted-foreground">No scans yet.</td>
                                            </tr>
                                        ) : readings.data.map((reading) => (
                                            <tr key={reading.uuid} className="border-b last:border-0">
                                                <td className="px-3 py-3 font-medium">{reading.title}</td>
                                                <td className="max-w-xs truncate px-3 py-3 text-muted-foreground">{reading.source_label}</td>
                                                <td className="max-w-xs truncate px-3 py-3" title={reading.keywords.join(', ')}>{keywordLine(reading.keywords)}</td>
                                                <td className="px-3 py-3">
                                                    {reading.match_count}
                                                    {reading.missing_count > 0 ? <span className="text-rose-600"> · {reading.missing_count} missing</span> : null}
                                                </td>
                                                <td className="px-3 py-3">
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
