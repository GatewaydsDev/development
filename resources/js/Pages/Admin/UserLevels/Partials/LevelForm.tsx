import InputError from '@/Components/InputError';
import FormSection from '@/Components/ContactDirectory/FormSection';
import { Button } from '@/Components/ui/button';
import { cn } from '@/lib/utils';
import { LevelHeader } from '@/Pages/Admin/UserLevels/Partials/LevelChrome';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FolderTreeIcon, LayersIcon, SearchIcon, ShieldCheckIcon, SlidersHorizontalIcon, SmartphoneIcon } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

type Permission = {
    key: string;
    name: string;
    group: string;
    description: string;
    locked?: boolean;
};

type LevelInput = {
    uuid?: string;
    name: string;
    kind: 'category' | 'subcategory';
    parent_uuid: string;
    permission_mode: 'default' | 'override';
    grant_mobile: boolean;
    permissions: Record<string, boolean>;
    created_on?: string | null;
    updated_on?: string | null;
};

type LevelFormProps = {
    title: string;
    description: string;
    action: string;
    method: 'post' | 'patch';
    level?: LevelInput;
    categories: Array<{ uuid: string; name: string }>;
    permissions: Permission[];
};

export default function LevelForm({
    title,
    description,
    action,
    method,
    level,
    categories,
    permissions,
}: LevelFormProps) {
    const form = useForm<LevelInput>({
        name: level?.name ?? '',
        kind: level?.kind ?? 'category',
        parent_uuid: level?.parent_uuid ?? '',
        permission_mode: level?.permission_mode ?? 'default',
        grant_mobile: level?.grant_mobile ?? true,
        permissions: level?.permissions ?? {},
    });
    const [query, setQuery] = useState('');
    const term = query.trim().toLowerCase();
    const groups = useMemo(() => {
        const grouped = new Map<string, Permission[]>();

        permissions.forEach((permission) => {
            const visible =
                term === '' ||
                permission.group.toLowerCase().includes(term) ||
                permission.name.toLowerCase().includes(term) ||
                permission.description.toLowerCase().includes(term);

            if (!visible) {
                return;
            }

            grouped.set(permission.group, [...(grouped.get(permission.group) ?? []), permission]);
        });

        return [...grouped.entries()];
    }, [permissions, term]);

    const selectable = permissions.filter((permission) => !permission.locked);
    const selectedCount = selectable.filter((permission) => form.data.permissions[permission.key]).length;

    const setPermission = (key: string, checked: boolean) => {
        form.setData('permissions', { ...form.data.permissions, [key]: checked });
    };

    const setGroup = (keys: string[], checked: boolean) => {
        form.setData('permissions', {
            ...form.data.permissions,
            ...Object.fromEntries(keys.map((key) => [key, checked])),
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(method, action);
    };

    return (
        <AuthenticatedLayout
            header={
                <LevelHeader
                    title={title}
                    current={title}
                    description={description}
                />
            }
        >
            <Head title={title} />
            <div className="py-6 sm:py-8">
                <form onSubmit={submit} className="flex w-full flex-col gap-6 px-4 pb-24 sm:px-6 lg:px-8">
                    {(level?.created_on || level?.updated_on) && (
                        <p className="text-sm text-muted-foreground">
                            {level?.created_on ? `Added ${level.created_on}` : ''}
                            {level?.created_on && level?.updated_on ? ' · ' : ''}
                            {level?.updated_on ? `Updated ${level.updated_on}` : ''}
                        </p>
                    )}
                    <FormSection icon={LayersIcon} tone="emerald" title="Level" description="Name the level and choose whether it is a category or a subcategory.">
                        <label className="flex max-w-xl flex-col gap-1.5 text-sm font-medium text-foreground">
                            Name
                            <input
                                value={form.data.name}
                                onChange={(event) => form.setData('name', event.target.value)}
                                className="h-11 rounded-md border border-border bg-background px-3 text-sm font-normal"
                                placeholder="e.g. Client Billing"
                            />
                            <InputError message={form.errors.name} />
                        </label>
                        <div className="grid gap-3 md:grid-cols-2">
                            <ChoiceCard
                                selected={form.data.kind === 'category'}
                                icon={LayersIcon}
                                title="Category"
                                detail="A top-level user level. Other levels can sit under it."
                                onClick={() => form.setData('kind', 'category')}
                            />
                            <ChoiceCard
                                selected={form.data.kind === 'subcategory'}
                                icon={FolderTreeIcon}
                                title="Subcategory"
                                detail="Listed under one category."
                                onClick={() => form.setData('kind', 'subcategory')}
                            />
                        </div>
                        <InputError message={form.errors.kind} />
                        {form.data.kind === 'subcategory' && (
                            <label className="flex max-w-xl flex-col gap-1.5 text-sm font-medium text-foreground">
                                Category
                                <select
                                    value={form.data.parent_uuid}
                                    onChange={(event) => form.setData('parent_uuid', event.target.value)}
                                    className="h-11 rounded-md border border-border bg-background px-3 text-sm font-normal"
                                >
                                    <option value="">Select a category</option>
                                    {categories.map((category) => (
                                        <option key={category.uuid} value={category.uuid}>
                                            {category.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.parent_uuid} />
                            </label>
                        )}
                    </FormSection>
                    <FormSection icon={ShieldCheckIcon} tone="violet" title="Permissions" description="Keep the built-in access, or replace it for this level.">
                        <div className="grid gap-3 md:grid-cols-2">
                            <ChoiceCard
                                selected={form.data.permission_mode === 'default'}
                                icon={ShieldCheckIcon}
                                title="Use default permissions"
                                detail="This level follows the built-in access for its name."
                                onClick={() => form.setData('permission_mode', 'default')}
                            />
                            <ChoiceCard
                                selected={form.data.permission_mode === 'override'}
                                icon={SlidersHorizontalIcon}
                                title="Override permissions"
                                detail="Choose the website access. Mobile access can follow it."
                                onClick={() => form.setData('permission_mode', 'override')}
                            />
                        </div>
                        <InputError message={form.errors.permission_mode} />
                        {form.data.permission_mode === 'override' && (
                            <div className="flex flex-col gap-3 border-t border-border pt-4">
                                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                                    <label className="relative min-w-0 flex-1">
                                        <SearchIcon className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <input
                                            value={query}
                                            onChange={(event) => setQuery(event.target.value)}
                                            placeholder="Search permissions"
                                            className="h-10 w-full rounded-md border border-border bg-background pl-9 pr-3 text-sm"
                                        />
                                    </label>
                                    <div className="flex flex-wrap items-center gap-3">
                                        <p className="text-xs font-medium text-muted-foreground">
                                            {selectedCount} of {selectable.length} selected
                                        </p>
                                        <button
                                            type="button"
                                            className="h-10 rounded-md border border-border px-3 text-sm font-medium hover:bg-muted"
                                            onClick={() =>
                                                setGroup(
                                                    selectable.map((permission) => permission.key),
                                                    selectedCount !== selectable.length,
                                                )
                                            }
                                        >
                                            {selectedCount === selectable.length && selectable.length > 0 ? 'Clear all' : 'Select all'}
                                        </button>
                                    </div>
                                </div>
                                <label
                                    className={cn(
                                        'flex items-start gap-3 rounded-lg border px-3 py-3 text-sm',
                                        form.data.grant_mobile ? 'border-emerald-600 bg-emerald-50/70 dark:bg-emerald-950/30' : 'border-border',
                                    )}
                                >
                                    <input
                                        type="checkbox"
                                        className="mt-1"
                                        checked={form.data.grant_mobile}
                                        onChange={(event) => form.setData('grant_mobile', event.target.checked)}
                                    />
                                    <span>
                                        <span className="flex items-center gap-2 font-medium text-foreground">
                                            <SmartphoneIcon className="size-4" />
                                            Use the same access on the mobile app
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            Leave this on to copy the checked permissions to the mobile app.
                                        </span>
                                    </span>
                                </label>
                                <div className="flex gap-2 overflow-x-auto pb-1">
                                    {groups.map(([group]) => (
                                        <button
                                            key={group}
                                            type="button"
                                            className="shrink-0 rounded-full border border-border px-3 py-1 text-xs font-medium hover:bg-muted"
                                            onClick={() =>
                                                document
                                                    .querySelector(`[data-level-permission-group="${CSS.escape(group)}"]`)
                                                    ?.scrollIntoView({ behavior: 'smooth', block: 'start' })
                                            }
                                        >
                                            {group}
                                        </button>
                                    ))}
                                </div>
                                <div className="grid gap-3 md:grid-cols-2">
                                    {groups.map(([group, groupPermissions]) => {
                                        const choosable = groupPermissions.filter((permission) => !permission.locked);
                                        const chosen = choosable.filter((permission) => form.data.permissions[permission.key]).length;

                                        return (
                                            <fieldset key={group} data-level-permission-group={group} className="rounded-xl border border-border bg-background p-3">
                                                <legend className="flex items-center gap-2 px-1 text-sm font-semibold">
                                                    <input
                                                        type="checkbox"
                                                        checked={choosable.length > 0 && chosen === choosable.length}
                                                        ref={(input) => {
                                                            if (input) {
                                                                input.indeterminate = chosen > 0 && chosen < choosable.length;
                                                            }
                                                        }}
                                                        disabled={choosable.length === 0}
                                                        onChange={(event) =>
                                                            setGroup(
                                                                choosable.map((permission) => permission.key),
                                                                event.target.checked,
                                                            )
                                                        }
                                                    />
                                                    {group}
                                                    <span className="text-xs font-medium text-muted-foreground">
                                                        {chosen}/{choosable.length}
                                                    </span>
                                                </legend>
                                                <div className="flex flex-col gap-2">
                                                    {groupPermissions.map((permission) => (
                                                        <label
                                                            key={permission.key}
                                                            className={cn(
                                                                'flex items-start gap-2 rounded-md px-1 py-1 text-sm',
                                                                permission.locked ? 'text-muted-foreground' : 'cursor-pointer text-foreground hover:bg-muted/60',
                                                            )}
                                                        >
                                                            <input
                                                                type="checkbox"
                                                                className="mt-1"
                                                                disabled={permission.locked}
                                                                checked={!permission.locked && Boolean(form.data.permissions[permission.key])}
                                                                onChange={(event) => setPermission(permission.key, event.target.checked)}
                                                            />
                                                            <span>
                                                                <span className="block">{permission.name}</span>
                                                                <span className="block text-xs text-muted-foreground">
                                                                    {permission.locked
                                                                        ? 'Only Super Admin can use this.'
                                                                        : permission.description}
                                                                </span>
                                                            </span>
                                                        </label>
                                                    ))}
                                                </div>
                                            </fieldset>
                                        );
                                    })}
                                </div>
                                {groups.length === 0 && (
                                    <p className="text-sm text-muted-foreground">No permissions match that search.</p>
                                )}
                            </div>
                        )}
                    </FormSection>
                    <div className="sticky bottom-4 z-20 flex justify-end gap-2 rounded-xl border border-border bg-background/95 p-3 shadow-lg backdrop-blur">
                        <Button type="button" variant="outline" asChild>
                            <Link href={route('admin.user-levels.index')}>Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing || form.data.name.trim().length < 2}>
                            Save level
                        </Button>
                    </div>
                </form>
            </div>
        </AuthenticatedLayout>
    );
}

function ChoiceCard({
    selected,
    icon: Icon,
    title,
    detail,
    onClick,
}: {
    selected: boolean;
    icon: typeof LayersIcon;
    title: string;
    detail: string;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={cn(
                'flex items-start gap-3 rounded-xl border p-4 text-left transition',
                selected
                    ? 'border-emerald-600 bg-emerald-50/80 ring-1 ring-emerald-600 dark:bg-emerald-950/40'
                    : 'border-border bg-background hover:bg-muted/50',
            )}
        >
            <span
                className={cn(
                    'flex size-10 shrink-0 items-center justify-center rounded-lg',
                    selected ? 'bg-emerald-600 text-white' : 'bg-muted text-muted-foreground',
                )}
            >
                <Icon className="size-4" />
            </span>
            <span>
                <span className="block text-sm font-semibold text-foreground">{title}</span>
                <span className="mt-1 block text-xs text-muted-foreground">{detail}</span>
            </span>
        </button>
    );
}
