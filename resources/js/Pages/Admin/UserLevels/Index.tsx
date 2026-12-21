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
import { cn } from '@/lib/utils';
import { ManagementStats } from '@/Components/ManagementIndex';
import { LevelHeader } from '@/Pages/Admin/UserLevels/Partials/LevelChrome';
import { flattenDirectory, LevelDragHandle, nestDirectory, useLevelDrag } from '@/lib/userLevelOrder';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import {
    EyeIcon,
    FolderTreeIcon,
    LayersIcon,
    LockIcon,
    PencilIcon,
    PlusIcon,
    SearchIcon,
    ShieldCheckIcon,
    SlidersHorizontalIcon,
    Trash2Icon,
    UsersIcon,
} from 'lucide-react';
import { useMemo, useState } from 'react';

type LevelRow = {
    uuid: string;
    name: string;
    kind: 'category' | 'subcategory';
    locked: boolean;
    scope?: 'internal' | 'client' | 'system';
    deprecated?: boolean;
    parent_name: string | null;
    users_count: number;
    permission_mode: 'default' | 'override' | 'none';
    granted_count?: number;
    created_on?: string | null;
    updated_on?: string | null;
    children: LevelRow[];
};

type PermissionFilter = 'all' | 'default' | 'override';
type ScopeFilter = 'all' | 'internal' | 'client' | 'system';

export default function Index({ levels }: { levels: LevelRow[] }) {
    const [deleting, setDeleting] = useState<LevelRow | null>(null);
    const [busy, setBusy] = useState(false);
    const [query, setQuery] = useState('');
    const [permissionFilter, setPermissionFilter] = useState<PermissionFilter>('all');
    const [scopeFilter, setScopeFilter] = useState<ScopeFilter>('all');
    const term = query.trim().toLowerCase();
    const identity = levels.map((level) => `${level.uuid}:${level.children.map((child) => child.uuid).join(',')}`).join('|');
    const levelDrag = useLevelDrag(flattenDirectory(levels), identity);
    const ordered = useMemo(() => nestDirectory(levelDrag.rows), [levelDrag.rows]);
    const dragEnabled = term === '' && permissionFilter === 'all' && scopeFilter === 'all';
    const totals = useMemo(() => {
        const subcategories = ordered.reduce((count, level) => count + level.children.length, 0);
        const rows = ordered.flatMap((level) => [level, ...level.children]);

        return {
            categories: levels.length,
            subcategories,
            users: rows.reduce((count, level) => count + level.users_count, 0),
            defaults: rows
                .filter((level) => level.permission_mode === 'default')
                .reduce((count, level) => count + (level.granted_count ?? 0), 0),
            overrides: rows
                .filter((level) => level.permission_mode === 'override')
                .reduce((count, level) => count + (level.granted_count ?? 0), 0),
        };
    }, [ordered]);
    const visible = useMemo(
        () =>
            ordered.flatMap((level) => {
                const children = level.children.filter((child) => matches(child, term, permissionFilter, scopeFilter));
                const self = matches(level, term, permissionFilter, scopeFilter);

                if (!self && children.length === 0) {
                    return [];
                }

                return [{ ...level, children }];
            }),
        [ordered, permissionFilter, scopeFilter, term],
    );

    const confirmDelete = () => {
        if (!deleting) {
            return;
        }

        setBusy(true);
        router.delete(route('admin.user-levels.destroy', deleting.uuid), {
            preserveScroll: true,
            onFinish: () => {
                setBusy(false);
                setDeleting(null);
            },
        });
    };

    return (
        <AuthenticatedLayout
            header={
                <LevelHeader
                    title="User levels"
                    description="Categories, the subcategories under them, and whether each level uses default permissions or an override."
                    actions={
                        <Button asChild>
                            <Link href={route('admin.user-levels.create')}>
                                <PlusIcon data-icon="inline-start" />
                                Add user level
                            </Link>
                        </Button>
                    }
                />
            }
        >
            <Head title="User Levels" />
            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <ManagementStats
                        groups={[
                            {
                                title: 'Levels',
                                hint: `${totals.categories + totals.subcategories} levels`,
                                items: [
                                    { label: 'Categories', value: totals.categories },
                                    { label: 'Subcategories', value: totals.subcategories },
                                    { label: 'Assigned users', value: totals.users },
                                ],
                            },
                            {
                                title: 'Permissions',
                                hint: 'How levels are granted',
                                items: [
                                    { label: 'Default', value: totals.defaults },
                                    { label: 'Override', value: totals.overrides },
                                ],
                            },
                        ]}
                    />

                    <div className="rounded-xl border border-border bg-card p-4 shadow-sm">
                        <p className="text-sm font-medium text-foreground">Parent company staff and external users stay separate.</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            System levels belong to Gateway Door Systems. Company / Field levels belong to a specific company or crew. Client levels open only that client company’s portal projects.
                        </p>
                    </div>

                    <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
                        <label className="relative min-w-0 flex-1">
                            <SearchIcon className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <input
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                                placeholder="Search categories and subcategories"
                                className="h-10 w-full rounded-md border border-border bg-background pl-9 pr-3 text-sm text-foreground"
                            />
                        </label>
                        <div className="flex flex-wrap gap-2">
                            {(
                                [
                                    ['all', 'All'],
                                    ['default', 'Default'],
                                    ['override', 'Override'],
                                ] as const
                            ).map(([value, label]) => (
                                <button
                                    key={value}
                                    type="button"
                                    onClick={() => setPermissionFilter(value)}
                                    className={cn(
                                        'inline-flex h-10 items-center gap-2 rounded-full border px-3 text-sm font-medium',
                                        permissionFilter === value
                                            ? 'border-emerald-600 bg-emerald-600 text-white'
                                            : 'border-border bg-background text-foreground hover:bg-muted',
                                    )}
                                >
                                    {label}
                                    {value === 'default' && <span className="tabular-nums">{totals.defaults.toLocaleString()}</span>}
                                    {value === 'override' && <span className="tabular-nums">{totals.overrides.toLocaleString()}</span>}
                                </button>
                            ))}
                            {(
                                [
                                    ['all', 'All scopes'],
                                    ['internal', 'Company / Field'],
                                    ['client', 'Client'],
                                    ['system', 'System / Parent'],
                                ] as const
                            ).map(([value, label]) => (
                                <button
                                    key={value}
                                    type="button"
                                    onClick={() => setScopeFilter(value)}
                                    className={cn(
                                        'inline-flex h-10 items-center gap-2 rounded-full border px-3 text-sm font-medium',
                                        scopeFilter === value
                                            ? 'border-emerald-600 bg-emerald-600 text-white'
                                            : 'border-border bg-background text-foreground hover:bg-muted',
                                    )}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                    </div>

                    {levels.length === 0 ? (
                        <EmptyState />
                    ) : visible.length === 0 ? (
                        <p className="rounded-xl border border-dashed border-border px-4 py-12 text-center text-sm text-muted-foreground">
                            No levels match that search.
                        </p>
                    ) : (
                        <div className="flex flex-col gap-6">
                            {([
                                ['system', 'System / Parent Company', 'Internal team members who manage the platform and operations globally.'],
                                ['internal', 'Company / Field Team', 'Operational users assigned to a company or crew.'],
                                ['client', 'Client Portal', 'External customer portal access, grouped under Client.'],
                            ] as const).map(([scope, title, description]) => {
                                const scoped = visible.filter((level) => (level.scope ?? 'internal') === scope);

                                if (scoped.length === 0) {
                                    return null;
                                }

                                return (
                                    <section key={scope} className="flex flex-col gap-3">
                                        <div>
                                            <h2 className="text-base font-semibold text-foreground">{title}</h2>
                                            <p className="text-sm text-muted-foreground">{description}</p>
                                        </div>
                                        {scoped.map((level) => {
                                const nesting = dragEnabled && levelDrag.over?.uuid === level.uuid && levelDrag.over.mode === "nest";
                                const before = dragEnabled && levelDrag.over?.uuid === level.uuid && levelDrag.over.mode === "before";

                                return (
                                <article
                                    key={level.uuid}
                                    className={cn(
                                        "overflow-hidden rounded-xl border border-border bg-card shadow-sm",
                                        nesting && "border-emerald-600 bg-emerald-50 ring-2 ring-emerald-600 dark:bg-emerald-950/40",
                                    )}
                                >
                                    <LevelCard
                                        level={level}
                                        before={before}
                                        onDelete={setDeleting}
                                        drag={dragEnabled ? levelDrag.handleProps(level.uuid) : undefined}
                                        drop={dragEnabled ? levelDrag.rowProps(level.uuid) : undefined}
                                    />
                                    {level.children.length > 0 && (
                                        <div className="border-t border-border bg-muted/20">
                                            {level.children.map((child, index) => {
                                                const childNesting = dragEnabled && levelDrag.over?.uuid === child.uuid && levelDrag.over.mode === "nest";
                                                const childBefore = dragEnabled && levelDrag.over?.uuid === child.uuid && levelDrag.over.mode === "before";
                                                const childDrop = dragEnabled ? levelDrag.rowProps(child.uuid) : undefined;

                                                return (
                                                <LevelCard
                                                    key={child.uuid}
                                                    level={child}
                                                    nested
                                                    last={index === level.children.length - 1}
                                                    before={childBefore}
                                                    nesting={childNesting}
                                                    onDelete={setDeleting}
                                                    drag={dragEnabled ? levelDrag.handleProps(child.uuid) : undefined}
                                                    drop={childDrop ? {
                                                        ...childDrop,
                                                        onDragOver: (event) => {
                                                            event.stopPropagation();
                                                            childDrop.onDragOver(event);
                                                        },
                                                        onDrop: (event) => {
                                                            event.stopPropagation();
                                                            childDrop.onDrop(event);
                                                        },
                                                    } : undefined}
                                                />
                                                );
                                            })}
                                        </div>
                                    )}
                                </article>
                                );
                            })}
                                    </section>
                                );
                            })}
                            <div
                                {...(dragEnabled ? levelDrag.endProps : {})}
                                className={cn(
                                    "h-2 rounded-full",
                                    dragEnabled && levelDrag.dragging && "h-3 border border-dashed border-emerald-600/60",
                                    levelDrag.over?.mode === "end" && "bg-emerald-600",
                                )}
                            />
                        </div>
                    )}
                </div>
            </div>
            <AlertDialog open={deleting !== null} onOpenChange={(open) => !open && setDeleting(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete {deleting?.name}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            This removes the user level. A category with subcategories, or a level assigned to users, stays in place.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={busy}>Cancel</AlertDialogCancel>
                        <AlertDialogAction disabled={busy} onClick={confirmDelete}>
                            Delete level
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}

function matches(level: LevelRow, term: string, permissionFilter: PermissionFilter, scopeFilter: ScopeFilter) {
    const text = term === '' || level.name.toLowerCase().includes(term) || (level.parent_name ?? '').toLowerCase().includes(term);

    return text
        && (permissionFilter === 'all' || level.permission_mode === permissionFilter)
        && (scopeFilter === 'all' || level.scope === scopeFilter);
}

function EmptyState() {
    return (
        <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed border-border px-4 py-16 text-center">
            <span className="flex size-12 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                <LayersIcon className="size-6" />
            </span>
            <div>
                <p className="font-medium text-foreground">No user levels yet</p>
                <p className="mt-1 text-sm text-muted-foreground">Add a category, then place subcategories under it.</p>
            </div>
            <Button asChild>
                <Link href={route('admin.user-levels.create')}>
                    <PlusIcon data-icon="inline-start" />
                    Add user level
                </Link>
            </Button>
        </div>
    );
}

function LevelCard({
    level,
    nested = false,
    last = false,
    before = false,
    nesting = false,
    onDelete,
    drag,
    drop,
}: {
    level: LevelRow;
    nested?: boolean;
    last?: boolean;
    before?: boolean;
    nesting?: boolean;
    onDelete: (level: LevelRow) => void;
    drag?: ReturnType<ReturnType<typeof useLevelDrag>["handleProps"]>;
    drop?: ReturnType<ReturnType<typeof useLevelDrag>["rowProps"]>;
}) {
    const granted = level.granted_count ?? 0;
    const permissionLabel = level.permission_mode === 'default' ? 'Default' : level.permission_mode === 'override' ? 'Override' : 'No permissions';

    return (
        <div
            {...drop}
            className={cn(
                'group relative grid items-center gap-3 px-4 py-4 sm:grid-cols-[minmax(0,1fr)_8.5rem_11rem_14.5rem]',
                nested && 'border-t border-border/70',
                nesting && 'bg-emerald-50 ring-2 ring-inset ring-emerald-600 dark:bg-emerald-950/40',
            )}
        >
            {before && <span className="absolute inset-x-4 top-0 z-10 h-0.5 rounded-full bg-emerald-600" />}
            <div className={cn('relative flex min-w-0 items-center gap-3', nested && 'pl-8')}>
                {drag && <LevelDragHandle label={level.name} {...drag} />}
                {nested && (
                    <>
                        <span
                            className="absolute left-3 w-px bg-emerald-600/70"
                            style={{ top: last ? '-1rem' : '-1rem', bottom: last ? '50%' : '-1rem' }}
                        />
                        <span className="absolute left-3 top-1/2 h-px w-4 bg-emerald-600/70" />
                    </>
                )}
                <span
                    className={cn(
                        'flex size-10 shrink-0 items-center justify-center rounded-lg',
                        nested
                            ? 'bg-background text-emerald-700 ring-1 ring-emerald-600/30 dark:text-emerald-300'
                            : 'bg-emerald-600 text-white',
                    )}
                >
                    {nested ? <FolderTreeIcon className="size-4" /> : <LayersIcon className="size-4" />}
                </span>
                <div className="min-w-0">
                    <div className="flex min-w-0 items-center gap-2">
                        <p className="truncate text-sm font-semibold text-foreground">{level.name}</p>
                        {level.locked && (
                            <Badge variant="secondary">
                                <LockIcon className="size-3" />
                                Locked
                            </Badge>
                        )}
                        {level.scope && (
                            <Badge variant="outline">{level.scope}</Badge>
                        )}
                        {level.deprecated && (
                            <Badge variant="secondary">Deprecated</Badge>
                        )}
                    </div>
                    <p className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground">
                        <UsersIcon className="size-3.5" />
                        {level.users_count.toLocaleString()} {level.users_count === 1 ? 'user' : 'users'}
                        {!nested && level.children.length > 0
                            ? ` · ${level.children.length} ${level.children.length === 1 ? 'subcategory' : 'subcategories'}`
                            : ''}
                        {level.parent_name ? ` · under ${level.parent_name}` : ''}
                        {level.created_on ? ` · ${level.created_on}` : ''}
                    </p>
                </div>
            </div>
            <Badge variant={nested ? 'outline' : 'secondary'} className="w-full justify-center">
                {level.kind === 'category' ? 'Category' : 'Subcategory'}
            </Badge>
            <Badge variant="outline" className="w-full justify-center gap-1">
                {level.permission_mode === 'override' ? (
                    <SlidersHorizontalIcon className="size-3" />
                ) : (
                    <ShieldCheckIcon className="size-3" />
                )}
                {permissionLabel}
                {level.permission_mode !== 'none' && (
                    <span className="tabular-nums" title={`${granted.toLocaleString()} granted permissions`}>
                        {granted.toLocaleString()}
                    </span>
                )}
            </Badge>
            <div className="flex shrink-0 justify-end gap-1">
                <Button variant="outline" size="sm" asChild>
                    <Link href={route('admin.user-levels.show', level.uuid)} aria-label={`View ${level.name}`}>
                        <EyeIcon data-icon="inline-start" />
                        View
                    </Link>
                </Button>
                {!level.locked && (
                    <>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('admin.user-levels.edit', level.uuid)} aria-label={`Update ${level.name}`}>
                                <PencilIcon data-icon="inline-start" />
                                Update
                            </Link>
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            className="text-destructive hover:text-destructive"
                            aria-label={`Delete ${level.name}`}
                            onClick={() => onDelete(level)}
                        >
                            <Trash2Icon className="size-4" />
                        </Button>
                    </>
                )}
            </div>
        </div>
    );
}
