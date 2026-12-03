import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { cn } from '@/lib/utils';
import { LevelHeader } from '@/Pages/Admin/UserLevels/Partials/LevelChrome';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import { CheckIcon, FolderTreeIcon, LayersIcon, LockIcon, PencilIcon, ShieldCheckIcon, UsersIcon } from 'lucide-react';

type Level = {
    uuid: string;
    name: string;
    kind: 'category' | 'subcategory';
    locked: boolean;
    parent: { uuid: string; name: string } | null;
    users_count: number;
    children_count: number;
    permission_mode: 'default' | 'override' | 'none';
    granted_count?: number;
    created_on?: string | null;
    updated_on?: string | null;
    users?: Array<{ uuid: string; name: string; email: string | null; created_on: string | null }>;
    children?: Array<{
        uuid: string;
        name: string;
        users_count: number;
        permission_mode: 'default' | 'override' | 'none';
        granted_count?: number;
        created_on?: string | null;
    }>;
    permission_groups: Array<{
        group: string;
        permissions: Array<{ name: string; description: string }>;
    }>;
};

export default function Show({ level }: { level: Level }) {
    const granted = level.permission_groups.reduce((count, group) => count + group.permissions.length, 0);

    return (
        <AuthenticatedLayout
            header={
                <LevelHeader
                    title={level.name}
                    current={level.name}
                    description={level.kind === 'category' ? 'Category' : `Subcategory of ${level.parent?.name ?? 'a category'}`}
                    actions={
                        !level.locked && (
                            <Button asChild>
                                <Link href={route('admin.user-levels.edit', level.uuid)}>
                                    <PencilIcon data-icon="inline-start" />
                                    Update
                                </Link>
                            </Button>
                        )
                    }
                />
            }
        >
            <Head title={level.name} />
            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <section className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
                        <div className="flex flex-wrap items-center gap-4 bg-emerald-50/80 px-5 py-5 dark:bg-emerald-950/40">
                            <span className="flex size-12 items-center justify-center rounded-xl bg-emerald-600 text-white">
                                {level.kind === 'category' ? <LayersIcon className="size-5" /> : <FolderTreeIcon className="size-5" />}
                            </span>
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h3 className="text-lg font-semibold text-foreground">{level.name}</h3>
                                    <Badge variant="secondary">{level.kind === 'category' ? 'Category' : 'Subcategory'}</Badge>
                                    <Badge variant="outline">
                                        {level.permission_mode === 'default'
                                            ? 'Default'
                                            : level.permission_mode === 'override'
                                              ? 'Override'
                                              : 'No permissions'}
                                        {level.permission_mode !== 'none' && ` ${(level.granted_count ?? 0).toLocaleString()}`}
                                    </Badge>
                                    {level.locked && (
                                        <Badge variant="secondary">
                                            <LockIcon className="size-3" />
                                            Locked
                                        </Badge>
                                    )}
                                </div>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {level.parent
                                        ? `Subcategory of ${level.parent.name}`
                                        : level.children_count > 0
                                          ? `${level.children_count} ${level.children_count === 1 ? 'subcategory' : 'subcategories'} under this category`
                                          : 'Top-level category'}
                                    {level.created_on ? ` · Added ${level.created_on}` : ''}
                                    {level.updated_on ? ` · Updated ${level.updated_on}` : ''}
                                </p>
                            </div>
                        </div>
                        <div className="grid gap-px bg-border sm:grid-cols-3">
                            <Metric icon={UsersIcon} label="Assigned users" value={level.users_count.toLocaleString()} />
                            <Metric
                                icon={level.kind === 'category' ? FolderTreeIcon : LayersIcon}
                                label={level.kind === 'category' ? 'Subcategories' : 'Parent category'}
                                value={level.kind === 'category' ? String(level.children_count) : (level.parent?.name ?? 'None')}
                            />
                            <Metric icon={ShieldCheckIcon} label="Granted permissions" value={granted.toLocaleString()} />
                        </div>
                    </section>

                    {level.locked && (
                        <div className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                            <LockIcon className="mt-0.5 size-4 shrink-0" />
                            Super Admin always has every permission. This level cannot be renamed or deleted.
                        </div>
                    )}

                    {level.kind === 'category' && (
                        <section className="overflow-hidden rounded-xl border border-sky-200 bg-sky-50/70 shadow-sm dark:border-sky-900 dark:bg-sky-950/30">
                            <div className="flex items-center justify-between gap-3 px-5 py-4">
                                <div>
                                    <h3 className="flex items-center gap-2 text-lg font-semibold text-foreground">
                                        <FolderTreeIcon className="size-5" />
                                        Subcategories
                                    </h3>
                                    <p className="mt-1 text-sm text-muted-foreground">Levels listed under {level.name}.</p>
                                </div>
                                <Badge variant="outline">{level.children_count}</Badge>
                            </div>
                            {(level.children ?? []).length === 0 ? (
                                <p className="border-t border-sky-200/80 px-5 py-8 text-center text-sm text-muted-foreground dark:border-sky-900">
                                    No subcategories yet.
                                </p>
                            ) : (
                                <ul className="border-t border-sky-200/80 bg-card dark:border-sky-900">
                                    {(level.children ?? []).map((child, index) => (
                                        <li key={child.uuid} className="border-b border-border last:border-b-0">
                                            <Link
                                                href={route('admin.user-levels.show', child.uuid)}
                                                className="relative flex items-center justify-between gap-3 py-3 pl-12 pr-4 hover:bg-muted/40"
                                            >
                                                <span
                                                    className="absolute left-5 w-px bg-emerald-600/70"
                                                    style={{ top: index === 0 ? '0.75rem' : 0, bottom: index === (level.children?.length ?? 0) - 1 ? '50%' : 0 }}
                                                />
                                                <span className="absolute left-5 top-1/2 h-px w-4 bg-emerald-600/70" />
                                                <span className="min-w-0">
                                                    <span className="block truncate text-sm font-medium text-foreground">{child.name}</span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {child.users_count.toLocaleString()} {child.users_count === 1 ? 'user' : 'users'}
                                                        {child.created_on ? ` · ${child.created_on}` : ''}
                                                    </span>
                                                </span>
                                                <Badge variant="outline">
                                                    {child.permission_mode === 'default'
                                                        ? 'Default'
                                                        : child.permission_mode === 'override'
                                                          ? 'Override'
                                                          : 'No permissions'}
                                                    {child.permission_mode !== 'none' && ` ${(child.granted_count ?? 0).toLocaleString()}`}
                                                </Badge>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    )}

                    <section className="overflow-hidden rounded-xl border border-amber-200 bg-amber-50/70 shadow-sm dark:border-amber-900 dark:bg-amber-950/30">
                        <div className="px-5 py-4">
                            <h3 className="flex items-center gap-2 text-lg font-semibold text-foreground">
                                <UsersIcon className="size-5" />
                                Users
                            </h3>
                            <p className="mt-1 text-sm text-muted-foreground">People assigned to this level.</p>
                        </div>
                        {(level.users ?? []).length === 0 ? (
                            <p className="border-t border-amber-200/80 px-5 py-8 text-center text-sm text-muted-foreground dark:border-amber-900">
                                No users are assigned to this level.
                            </p>
                        ) : (
                            <ul className="border-t border-amber-200/80 bg-card dark:border-amber-900">
                                {(level.users ?? []).map((user) => (
                                    <li key={user.uuid} className="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-3 last:border-b-0">
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium text-foreground">{user.name}</p>
                                            <p className="truncate text-xs text-muted-foreground">{user.email || 'No email'}</p>
                                        </div>
                                        {user.created_on && (
                                            <p className="text-xs text-muted-foreground">Added {user.created_on}</p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="flex flex-col gap-3 rounded-xl border border-violet-200 bg-violet-50/70 p-5 shadow-sm dark:border-violet-900 dark:bg-violet-950/30">
                        <div className="flex flex-wrap items-end justify-between gap-2">
                            <div>
                                <h3 className="flex items-center gap-2 text-lg font-semibold text-foreground">
                                    <ShieldCheckIcon className="size-5" />
                                    Granted permissions
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {level.permission_mode === 'default'
                                        ? 'These come from the built-in default for this level.'
                                        : level.permission_mode === 'override'
                                          ? 'These are the saved override for this level.'
                                          : 'No permissions are selected for this level.'}
                                </p>
                            </div>
                            <Badge variant="outline">{level.permission_groups.length} groups</Badge>
                        </div>
                        {level.permission_groups.length === 0 ? (
                            <p className="rounded-xl border border-dashed border-border px-4 py-10 text-center text-sm text-muted-foreground">
                                No permissions are granted.
                            </p>
                        ) : (
                            <div className="grid gap-3 md:grid-cols-2">
                                {level.permission_groups.map((group) => (
                                    <article key={group.group} className="rounded-xl border border-border bg-card p-4 shadow-sm">
                                        <div className="flex items-center justify-between gap-3">
                                            <h4 className="text-sm font-semibold text-foreground">{group.group}</h4>
                                            <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                                                {group.permissions.length}
                                            </span>
                                        </div>
                                        <ul className="mt-3 flex flex-col gap-3">
                                            {group.permissions.map((permission) => (
                                                <li key={permission.name} className="flex items-start gap-2">
                                                    <CheckIcon className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                                    <span>
                                                        <span className="block text-sm font-medium text-foreground">{permission.name}</span>
                                                        <span className="block text-xs text-muted-foreground">{permission.description}</span>
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    </article>
                                ))}
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}

function Metric({ icon: Icon, label, value }: { icon: typeof UsersIcon; label: string; value: string }) {
    return (
        <div className="flex items-center gap-3 bg-card px-5 py-4">
            <span className={cn('flex size-9 items-center justify-center rounded-lg bg-muted text-muted-foreground')}>
                <Icon className="size-4" />
            </span>
            <div className="min-w-0">
                <p className="truncate text-sm font-semibold text-foreground">{value}</p>
                <p className="text-xs text-muted-foreground">{label}</p>
            </div>
        </div>
    );
}
