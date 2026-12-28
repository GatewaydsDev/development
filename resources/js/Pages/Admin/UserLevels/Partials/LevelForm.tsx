import InputError from '@/Components/InputError';
import FormActionFab from '@/Components/FormActionFab';
import FormSection from '@/Components/ContactDirectory/FormSection';
import { Button } from '@/Components/ui/button';
import { cn } from '@/lib/utils';
import { LevelHeader } from '@/Pages/Admin/UserLevels/Partials/LevelChrome';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FolderTreeIcon, LayersIcon, PlusIcon, SearchIcon, ShieldCheckIcon, SlidersHorizontalIcon, SmartphoneIcon } from 'lucide-react';
import { FormEvent, useMemo, useState, type ReactNode } from 'react';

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
    scope: 'internal' | 'client' | 'system';
    permission_mode: 'default' | 'override';
    grant_mobile: boolean;
    permissions: Record<string, boolean>;
    created_on?: string | null;
    updated_on?: string | null;
};

type ChildLevel = {
    uuid: string;
    name: string;
    users_count: number;
    permission_mode: 'default' | 'override' | 'none';
    created_on?: string | null;
};

type LevelFormProps = {
    title: string;
    description: string;
    action: string;
    method: 'post' | 'patch';
    level?: LevelInput;
    categories: Array<{ uuid: string; name: string }>;
    permissions: Permission[];
    clientDenied?: string[];
    children?: ChildLevel[];
};

export default function LevelForm({
    title,
    description,
    action,
    method,
    level,
    categories,
    permissions,
    clientDenied = [],
    children = [],
}: LevelFormProps) {
    const form = useForm<LevelInput>({
        name: level?.name ?? '',
        kind: level?.kind ?? 'category',
        parent_uuid: level?.parent_uuid ?? '',
        scope: level?.scope ?? 'internal',
        permission_mode: level?.permission_mode ?? 'default',
        grant_mobile: level?.grant_mobile ?? true,
        permissions: level?.permissions ?? {},
    });
    const setPermission = (key: string, checked: boolean) => {
        form.setData((current) => ({
            ...current,
            permissions: { ...current.permissions, [key]: checked },
        }));
    };

    const setGroup = (keys: string[], checked: boolean) => {
        form.setData((current) => ({
            ...current,
            permissions: {
                ...current.permissions,
                ...Object.fromEntries(keys.map((key) => [key, checked])),
            },
        }));
    };

    const grantedCount = Object.values(form.data.permissions).filter(Boolean).length;
    const needsSelection = form.data.permission_mode === 'override' && grantedCount === 0;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(method, action);
    };

    return (
        <AuthenticatedLayout
            header={
                <LevelHeader
                    title={level ? 'Edit user level' : 'Add new user level'}
                    current={level ? 'Edit' : 'Add new'}
                    description={description}
                />
            }
        >
            <Head title={title} />
            <div className="py-6 sm:py-8">
                <form id="user-level-form" onSubmit={submit} className="flex w-full flex-col gap-6 px-4 pb-28 sm:px-6 sm:pr-24 lg:px-8">
                    <FormActionFab
                        form="user-level-form"
                        cancelHref={route('admin.user-levels.index')}
                        saveLabel="Save level"
                        disabled={form.processing || form.data.name.trim().length < 2 || needsSelection}
                        attention={form.isDirty}
                    />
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
                        <label className="flex max-w-xl flex-col gap-1.5 text-sm font-medium text-foreground">
                            Scope
                            <select
                                value={form.data.scope}
                                onChange={(event) => form.setData('scope', event.target.value as LevelInput['scope'])}
                                className="h-11 rounded-md border border-border bg-background px-3 text-sm font-normal"
                                disabled={form.data.scope === 'system'}
                            >
                                <option value="system">System / Parent Company</option>
                                <option value="internal">Company / Field Team</option>
                                <option value="client">Client Portal</option>
                            </select>
                            <InputError message={form.errors.scope} />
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
                        <label className="flex max-w-xl flex-col gap-1.5 text-sm font-medium text-foreground">
                            Parent category / level
                            <select
                                value={form.data.kind === 'subcategory' ? form.data.parent_uuid : ''}
                                onChange={(event) => {
                                    const parentUuid = event.target.value;
                                    form.setData({
                                        ...form.data,
                                        kind: parentUuid === '' ? 'category' : 'subcategory',
                                        parent_uuid: parentUuid,
                                    });
                                }}
                                className="h-11 rounded-md border border-border bg-background px-3 text-sm font-normal"
                            >
                                <option value="">None (Top-Level)</option>
                                {categories.map((category) => (
                                    <option key={category.uuid} value={category.uuid}>
                                        {category.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.parent_uuid} />
                        </label>
                    </FormSection>
                    {level?.uuid && level.kind === 'category' && (
                        <SubcategorySection
                            parentUuid={level.uuid}
                            children={children}
                            adding={form.data.kind === 'category'}
                            permissions={permissions}
                            clientDenied={clientDenied}
                            clientScope={form.data.scope === 'client'}
                        />
                    )}
                    <FormSection
                        icon={ShieldCheckIcon}
                        tone="violet"
                        title={level?.kind === 'category' ? 'Category permissions' : 'Permissions'}
                        description={
                            level?.kind === 'category'
                                ? 'These permissions belong to this category. A subcategory keeps its own access.'
                                : 'Keep the built-in access, or replace it for this level.'
                        }
                    >
                        <PermissionEditor
                            scope="level"
                            permissions={permissions}
                            mode={form.data.permission_mode}
                            values={form.data.permissions}
                            grantMobile={form.data.grant_mobile}
                            clientDenied={clientDenied}
                            clientScope={form.data.scope === 'client'}
                            modeError={form.errors.permission_mode}
                            onMode={(mode) => form.setData('permission_mode', mode)}
                            onToggle={setPermission}
                            onGroup={setGroup}
                            onGrantMobile={(checked) => form.setData('grant_mobile', checked)}
                        />
                        {needsSelection && (
                            <p className="mt-3 text-sm text-destructive">Select at least one permission before saving.</p>
                        )}
                        <InputError message={form.errors.permissions} />
                    </FormSection>
                </form>
            </div>
        </AuthenticatedLayout>
    );
}

function SubcategorySection({
    parentUuid,
    children,
    adding,
    permissions,
    clientDenied = [],
    clientScope = false,
}: {
    parentUuid: string;
    children: ChildLevel[];
    adding: boolean;
    permissions: Permission[];
    clientDenied?: string[];
    clientScope?: boolean;
}) {
    const child = useForm({
        name: '',
        kind: 'subcategory' as const,
        parent_uuid: parentUuid,
        permission_mode: 'default' as 'default' | 'override',
        grant_mobile: true,
        permissions: {} as Record<string, boolean>,
        return_to: parentUuid,
    });

    const childGranted = Object.values(child.data.permissions).filter(Boolean).length;
    const childNeedsSelection = child.data.permission_mode === 'override' && childGranted === 0;

    const add = (event: FormEvent) => {
        event.preventDefault();
        if (childNeedsSelection) {
            return;
        }
        child.post(route('admin.user-levels.store'), { preserveScroll: true });
    };

    return (
        <div data-fab-ignore>
        <FormSection
            icon={FolderTreeIcon}
            tone="sky"
            title="Subcategories"
            description="Add a level under this category and choose its permissions here. Saving the category does not change these."
        >
            {children.length === 0 ? (
                <p className="text-sm text-muted-foreground">No subcategories yet.</p>
            ) : (
                <ul className="overflow-hidden rounded-lg border border-sky-200 bg-card dark:border-sky-900">
                    {children.map((item, index) => (
                        <li key={item.uuid} className="border-b border-border last:border-b-0">
                            <div className="relative flex items-center justify-between gap-3 py-3 pl-12 pr-3">
                                <span
                                    className="absolute left-5 w-px bg-emerald-600/70"
                                    style={{ top: index === 0 ? '0.75rem' : 0, bottom: index === children.length - 1 ? '50%' : 0 }}
                                />
                                <span className="absolute left-5 top-1/2 h-px w-4 bg-emerald-600/70" />
                                <span className="min-w-0">
                                    <span className="block truncate text-sm font-medium text-foreground">{item.name}</span>
                                    <span className="block text-xs text-muted-foreground">
                                        {item.users_count.toLocaleString()} {item.users_count === 1 ? 'user' : 'users'}
                                        {item.created_on ? ` · ${item.created_on}` : ''}
                                        {` · ${item.permission_mode === 'none' ? 'No permissions' : item.permission_mode === 'default' ? 'Default' : 'Override'}`}
                                    </span>
                                </span>
                                <Button type="button" variant="outline" size="sm" asChild>
                                    <Link href={route('admin.user-levels.edit', item.uuid)}>Update</Link>
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {adding ? (
                <div className="mt-4 flex flex-col gap-3 border-t border-sky-200/80 pt-4 dark:border-sky-900">
                    <label className="flex max-w-xl flex-col gap-1.5 text-sm font-medium text-foreground">
                        New subcategory
                        <input
                            value={child.data.name}
                            onChange={(event) => child.setData('name', event.target.value)}
                            className="h-11 rounded-md border border-border bg-background px-3 text-sm font-normal"
                            placeholder="e.g. Client View"
                        />
                        <InputError message={child.errors.name} />
                        <InputError message={child.errors.parent_uuid} />
                    </label>
                    <PermissionEditor
                        scope="subcategory"
                        scrollPermissions
                        permissions={permissions}
                        mode={child.data.permission_mode}
                        values={child.data.permissions}
                        grantMobile={child.data.grant_mobile}
                        clientDenied={clientDenied}
                        clientScope={clientScope}
                        modeError={child.errors.permission_mode}
                        onMode={(mode) => child.setData('permission_mode', mode)}
                        onToggle={(key, checked) =>
                            child.setData((current) => ({
                                ...current,
                                permissions: { ...current.permissions, [key]: checked },
                            }))
                        }
                        onGroup={(keys, checked) =>
                            child.setData((current) => ({
                                ...current,
                                permissions: {
                                    ...current.permissions,
                                    ...Object.fromEntries(keys.map((key) => [key, checked])),
                                },
                            }))
                        }
                        onGrantMobile={(checked) => child.setData('grant_mobile', checked)}
                        action={
                            <div
                                className={cn(
                                    'flex flex-col gap-3 rounded-xl border p-3 sm:flex-row sm:items-center sm:justify-between',
                                    child.data.permission_mode === 'override'
                                        ? 'sticky top-20 z-30 border-sky-500 bg-background/95 shadow-lg backdrop-blur'
                                        : 'border-sky-200 bg-background dark:border-sky-900',
                                )}
                            >
                                <p className="text-sm text-foreground">
                                    {child.data.permission_mode === 'override'
                                        ? 'Click Add subcategory to save this new level with the permissions below. Save level only updates the category.'
                                        : 'Add subcategory saves this new level. Save level only updates the category.'}
                                </p>
                                <Button
                                    type="button"
                                    className="shrink-0"
                                    onClick={add}
                                    disabled={child.processing || child.data.name.trim().length < 2 || childNeedsSelection}
                                >
                                    <PlusIcon data-icon="inline-start" />
                                    Add subcategory
                                </Button>
                            </div>
                        }
                    />
                    {childNeedsSelection && (
                        <p className="text-sm text-destructive">Select at least one permission before adding this subcategory.</p>
                    )}
                    <InputError message={child.errors.permissions} />
                </div>
            ) : children.length > 0 ? (
                <p className="mt-4 text-sm text-muted-foreground">
                    This category has subcategories, so it stays a category until those are moved.
                </p>
            ) : null}
        </FormSection>
        </div>
    );
}

function PermissionEditor({
    scope,
    permissions,
    mode,
    values,
    grantMobile,
    clientDenied = [],
    clientScope = false,
    modeError,
    onMode,
    onToggle,
    onGroup,
    onGrantMobile,
    action,
    scrollPermissions = false,
}: {
    scope: string;
    permissions: Permission[];
    mode: 'default' | 'override';
    values: Record<string, boolean>;
    grantMobile: boolean;
    clientDenied?: string[];
    clientScope?: boolean;
    modeError?: string;
    onMode: (mode: 'default' | 'override') => void;
    onToggle: (key: string, checked: boolean) => void;
    onGroup: (keys: string[], checked: boolean) => void;
    onGrantMobile: (checked: boolean) => void;
    action?: ReactNode;
    scrollPermissions?: boolean;
}) {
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
    const selectedCount = selectable.filter((permission) => values[permission.key]).length;

    return (
        <div className="flex flex-col gap-3">
            <div className="grid gap-3 md:grid-cols-2">
                <ChoiceCard
                    selected={mode === 'default'}
                    icon={ShieldCheckIcon}
                    title="Use default permissions"
                    detail="This level follows the built-in access for its name."
                    onClick={() => onMode('default')}
                />
                <ChoiceCard
                    selected={mode === 'override'}
                    icon={SlidersHorizontalIcon}
                    title="Override permissions"
                    detail="Choose the website access. Mobile access can follow it."
                    onClick={() => onMode('override')}
                />
            </div>
            <InputError message={modeError} />
            {action}
            {mode === 'override' && (
                <div className="flex flex-col gap-3 border-t border-border pt-4">
                    <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <label className="relative min-w-0 flex-1">
                            <SearchIcon className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <input
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                                placeholder="Search permissions"
                                data-fab-ignore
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
                                    onGroup(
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
                            grantMobile ? 'border-emerald-600 bg-emerald-50/70 dark:bg-emerald-950/30' : 'border-border',
                        )}
                    >
                        <input
                            type="checkbox"
                            className="mt-1"
                            checked={grantMobile}
                            onChange={(event) => onGrantMobile(event.target.checked)}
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
                                        .querySelector(`[data-level-permission-group="${CSS.escape(`${scope}:${group}`)}"]`)
                                        ?.scrollIntoView({ behavior: 'smooth', block: 'start' })
                                }
                            >
                                {group}
                            </button>
                        ))}
                    </div>
                    <div className={cn('grid gap-3 md:grid-cols-2', scrollPermissions && 'max-h-[min(28rem,55vh)] overflow-y-auto pr-1')}>
                        {groups.map(([group, groupPermissions]) => {
                            const choosable = groupPermissions.filter(
                                (permission) => !permission.locked && !(clientScope && clientDenied.includes(permission.key)),
                            );
                            const chosen = choosable.filter((permission) => values[permission.key]).length;

                            return (
                                <fieldset key={group} data-level-permission-group={`${scope}:${group}`} className="rounded-xl border border-border bg-background p-3">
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
                                                onGroup(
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
                                        {groupPermissions.map((permission) => {
                                            const denied = Boolean(permission.locked) || (clientScope && clientDenied.includes(permission.key));

                                            return (
                                            <label
                                                key={permission.key}
                                                className={cn(
                                                    'flex items-start gap-2 rounded-md px-1 py-1 text-sm',
                                                    denied ? 'text-muted-foreground' : 'cursor-pointer text-foreground hover:bg-muted/60',
                                                )}
                                            >
                                                <input
                                                    type="checkbox"
                                                    className="mt-1"
                                                    disabled={denied}
                                                    checked={!denied && Boolean(values[permission.key])}
                                                    onChange={(event) => onToggle(permission.key, event.target.checked)}
                                                />
                                                <span>
                                                    <span className="block">{permission.name}</span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {permission.locked
                                                            ? 'Only Super Admin can use this.'
                                                            : denied
                                                              ? 'Internal staff only. Client levels use See my project, Project pictures, and Job progression.'
                                                              : permission.description}
                                                    </span>
                                                </span>
                                            </label>
                                            );
                                        })}
                                    </div>
                                </fieldset>
                            );
                        })}
                    </div>
                    {groups.length === 0 && <p className="text-sm text-muted-foreground">No permissions match that search.</p>}
                </div>
            )}
        </div>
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
