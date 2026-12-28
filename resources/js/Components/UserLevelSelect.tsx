import InputError from "@/Components/InputError";
import InputLabel from "@/Components/InputLabel";
import TextInput from "@/Components/TextInput";
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from "@/Components/ui/alert-dialog";
import { levelMenuEntries } from "@/lib/clientLevels";
import { router } from "@inertiajs/react";
import { ChevronDownIcon, PlusIcon } from "lucide-react";
import { useEffect, useLayoutEffect, useMemo, useRef, useState, type CSSProperties } from "react";
import { createPortal } from "react-dom";

export type UserLevelOption = {
    id: number;
    name: string;
    description?: string | null;
    parent_id?: number | null;
    parent_name?: string | null;
};

export type AccessPermission = {
    key: string;
    name: string;
    group: string;
    description: string;
    parent_key?: string | null;
    locked?: boolean;
};

type UserLevelSelectProps = {
    id: string;
    label?: string;
    value: string;
    levels: UserLevelOption[];
    permissions?: AccessPermission[];
    canCreate?: boolean;
    reloadOnly?: string;
    emptyLabel: string;
    error?: string;
    onChange: (levelId: string) => void;
};

const reservedLevelNames = ["super admin", "super administrator"];

export default function UserLevelSelect({
    id,
    label = "User level",
    value,
    levels,
    permissions = [],
    canCreate = false,
    reloadOnly = "levels",
    emptyLabel,
    error,
    onChange,
}: UserLevelSelectProps) {
    const selected = levels.find((level) => String(level.id) === value);
    const [query, setQuery] = useState(selected?.name ?? "");
    const [open, setOpen] = useState(false);
    const [isEditing, setIsEditing] = useState(false);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [pendingName, setPendingName] = useState("");
    const [grantMobile, setGrantMobile] = useState(true);
    const [selectedPermissions, setSelectedPermissions] = useState<
        Record<string, boolean>
    >({});
    const [nameError, setNameError] = useState<string | undefined>();
    const [saving, setSaving] = useState(false);
    const [permissionQuery, setPermissionQuery] = useState("");
    const permissionListRef = useRef<HTMLDivElement>(null);
    const blurTimer = useRef<number | null>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const [menuStyle, setMenuStyle] = useState<CSSProperties>({});

    const cancelClose = () => {
        if (blurTimer.current !== null) {
            window.clearTimeout(blurTimer.current);
            blurTimer.current = null;
        }
    };

    useEffect(() => {
        if (!dialogOpen && !open) {
            setQuery(selected?.name ?? "");
            setIsEditing(false);
        }
    }, [dialogOpen, open, selected?.name]);

    useEffect(
        () => () => {
            if (blurTimer.current !== null) {
                window.clearTimeout(blurTimer.current);
            }
        },
        [],
    );

    const groupedPermissions = useMemo(
        () =>
            permissions.reduce<Record<string, AccessPermission[]>>(
                (groups, permission) => ({
                    ...groups,
                    [permission.group]: [
                        ...(groups[permission.group] ?? []),
                        permission,
                    ],
                }),
                {},
            ),
        [permissions],
    );
    const permissionTerm = permissionQuery.trim().toLowerCase();
    const visibleGroups = useMemo(
        () =>
            Object.entries(groupedPermissions)
                .map(([group, groupPermissions]) => {
                    const visible =
                        permissionTerm === ""
                            ? groupPermissions
                            : groupPermissions.filter(
                                  (permission) =>
                                      group
                                          .toLowerCase()
                                          .includes(permissionTerm) ||
                                      permission.name
                                          .toLowerCase()
                                          .includes(permissionTerm) ||
                                      permission.description
                                          .toLowerCase()
                                          .includes(permissionTerm),
                              );

                    return [group, visible] as const;
                })
                .filter(([, groupPermissions]) => groupPermissions.length > 0),
        [groupedPermissions, permissionTerm],
    );
    const selectablePermissions = permissions.filter(
        (permission) => !permission.locked,
    );
    const selectedCount = selectablePermissions.filter(
        (permission) => selectedPermissions[permission.key],
    ).length;

    const setPermissions = (keys: string[], checked: boolean) => {
        setSelectedPermissions((current) => ({
            ...current,
            ...Object.fromEntries(keys.map((key) => [key, checked])),
        }));
    };

    const menuEntries = levelMenuEntries(levels, isEditing ? query : "");
    const typedName = query.trim();
    const canAddTyped =
        canCreate &&
        isEditing &&
        typedName.length >= 2 &&
        !reservedLevelNames.includes(typedName.toLowerCase()) &&
        !levels.some(
            (level) => level.name.toLowerCase() === typedName.toLowerCase(),
        );
    const showMatches = open && (menuEntries.length > 0 || canAddTyped);

    useLayoutEffect(() => {
        if (!showMatches) {
            return;
        }

        const update = () => {
            const rect = inputRef.current?.getBoundingClientRect();

            if (!rect) {
                return;
            }

            const below = window.innerHeight - rect.bottom - 8;
            const above = rect.top - 8;
            const openUp = below < 224 && above > below;
            const maxHeight = Math.max(
                120,
                Math.min(380, openUp ? above : below),
            );

            setMenuStyle({
                position: "fixed",
                left: rect.left,
                width: rect.width,
                maxHeight,
                ...(openUp
                    ? { bottom: window.innerHeight - rect.top + 4 }
                    : { top: rect.bottom + 4 }),
            });
        };

        update();
        window.addEventListener("resize", update);
        window.addEventListener("scroll", update, true);

        return () => {
            window.removeEventListener("resize", update);
            window.removeEventListener("scroll", update, true);
        };
    }, [showMatches, menuEntries.length]);

    const chooseLevel = (level: UserLevelOption) => {
        cancelClose();
        onChange(String(level.id));
        setQuery(level.name);
        setIsEditing(false);
        setOpen(false);
        setNameError(undefined);
    };

    const clearLevel = () => {
        cancelClose();
        onChange("");
        setQuery("");
        setIsEditing(false);
        setOpen(false);
        setNameError(undefined);
    };

    const restoreSelection = () => {
        setQuery(selected?.name ?? "");
        setDialogOpen(false);
        setPendingName("");
        setNameError(undefined);
    };

    const openCreateDialog = (name: string) => {
        cancelClose();
        setOpen(false);
        setPendingName(name);
        setGrantMobile(true);
        setSelectedPermissions({});
        setPermissionQuery("");
        setNameError(undefined);
        setDialogOpen(true);
    };

    const finishTyping = () => {
        const typed = query.trim();
        const exact = levels.find(
            (level) => level.name.toLowerCase() === typed.toLowerCase(),
        );

        if (typed === "") {
            onChange("");
            setQuery("");
            return;
        }

        if (exact) {
            const grouping = levels.some(
                (candidate) => candidate.parent_id === exact.id,
            );

            if (!grouping) {
                chooseLevel(exact);
            }

            return;
        }

        if (
            canCreate &&
            typed.length >= 2 &&
            !reservedLevelNames.includes(typed.toLowerCase())
        ) {
            openCreateDialog(typed);
            return;
        }

        setQuery(selected?.name ?? "");
        setIsEditing(false);
        setNameError(
            reservedLevelNames.includes(typed.toLowerCase())
                ? "Super Admin already exists."
                : canCreate
                  ? undefined
                  : "Choose a user level that already exists.",
        );
    };

    const scheduleClose = () => {
        cancelClose();
        blurTimer.current = window.setTimeout(() => {
            blurTimer.current = null;
            setOpen(false);
            finishTyping();
        }, 180);
    };

    const createLevel = () => {
        const levelName = pendingName.trim();
        const existing = levels.find(
            (level) => level.name.toLowerCase() === levelName.toLowerCase(),
        );

        if (levelName.length < 2) {
            setNameError("Enter a level name with at least 2 characters.");
            return;
        }

        if (reservedLevelNames.includes(levelName.toLowerCase())) {
            setNameError("Super Admin already exists.");
            return;
        }

        if (existing) {
            chooseLevel(existing);
            setDialogOpen(false);
            return;
        }

        setSaving(true);
        setNameError(undefined);

        router.post(
            route("admin.access-control.levels.store"),
            {
                name: levelName,
                grant_mobile: grantMobile,
                permissions: selectedPermissions,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    router.reload({
                        only: [reloadOnly],
                        onSuccess: (page) => {
                            const updated = page.props[reloadOnly] as
                                UserLevelOption[] | undefined;
                            const created = updated?.find(
                                (level) =>
                                    level.name.toLowerCase() ===
                                    levelName.toLowerCase(),
                            );

                            if (created) {
                                onChange(String(created.id));
                                setQuery(created.name);
                                setDialogOpen(false);
                                setPendingName("");
                            }
                        },
                    });
                },
                onError: (errors) => {
                    setNameError(errors.name);
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <div className="flex flex-col gap-2">
            <InputLabel
                htmlFor={id}
                value={label}
                className="text-emerald-700 dark:text-emerald-300"
            />
            <div className="relative">
                <TextInput
                    ref={inputRef}
                    id={id}
                    value={query}
                    autoComplete="off"
                    role="combobox"
                    aria-expanded={open}
                    aria-controls={`${id}-options`}
                    placeholder={emptyLabel}
                    className="h-11 w-full border-border bg-background pe-11 text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                    onFocus={(event) => {
                        cancelClose();
                        setIsEditing(false);
                        setOpen(true);
                        event.currentTarget.select();
                    }}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setIsEditing(true);
                        setOpen(true);
                        setNameError(undefined);
                    }}
                    onBlur={scheduleClose}
                    onKeyDown={(event) => {
                        if (event.key === "Enter") {
                            event.preventDefault();
                            setOpen(false);
                            finishTyping();
                        }

                        if (event.key === "Escape") {
                            setQuery(selected?.name ?? "");
                            setIsEditing(false);
                            setOpen(false);
                        }
                    }}
                />
                <button
                    type="button"
                    className="absolute inset-y-0 end-0 flex items-center px-3 text-muted-foreground transition hover:text-foreground"
                    aria-label="Show user levels"
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => {
                        cancelClose();

                        if (open) {
                            setOpen(false);
                            finishTyping();
                            return;
                        }

                        setIsEditing(false);
                        setOpen(true);
                        inputRef.current?.focus();
                    }}
                >
                    <ChevronDownIcon className="size-4" />
                </button>
                {showMatches &&
                    createPortal(
                        <div
                            id={`${id}-options`}
                            role="listbox"
                            style={menuStyle}
                            className="z-[100] overflow-y-auto rounded-md border border-border bg-background shadow-md"
                            onMouseDown={(event) => {
                                event.preventDefault();
                                cancelClose();
                            }}
                        >
                            {emptyLabel !== "" && (
                                <button
                                    type="button"
                                    className="block w-full px-3 py-2 text-left text-sm text-muted-foreground hover:bg-muted"
                                    onClick={clearLevel}
                                >
                                    {emptyLabel}
                                </button>
                            )}
                            {menuEntries.map(({ item: level, nested, caption }) => {
                                const grouping =
                                    caption === "Category" &&
                                    levels.some(
                                        (candidate) =>
                                            candidate.parent_id === level.id,
                                    );

                                if (grouping) {
                                    return (
                                        <div
                                            key={level.id}
                                            className="px-3 py-2 text-left text-sm text-muted-foreground"
                                        >
                                            <span className="block font-medium text-foreground">
                                                {level.name}
                                            </span>
                                            <span className="block text-xs">
                                                {level.description || caption}
                                            </span>
                                        </div>
                                    );
                                }

                                return (
                                <button
                                    key={level.id}
                                    type="button"
                                    role="option"
                                    aria-selected={String(level.id) === value}
                                    className={`relative block w-full py-2 text-left text-sm hover:bg-muted ${
                                        nested ? "pl-8 pr-3" : "px-3"
                                    } ${
                                        String(level.id) === value
                                            ? "bg-muted font-medium text-foreground"
                                            : "text-foreground"
                                    }`}
                                    onClick={() => chooseLevel(level)}
                                >
                                    {nested && (
                                        <>
                                            <span className="absolute left-4 top-0 h-1/2 w-px bg-emerald-600/70" />
                                            <span className="absolute left-4 top-1/2 h-px w-3 bg-emerald-600/70" />
                                        </>
                                    )}
                                    <span className="block">{level.name}</span>
                                    {(level.description || caption) && (
                                        <span className="block text-xs text-muted-foreground">{level.description || caption}</span>
                                    )}
                                </button>
                                );
                            })}
                            {canAddTyped && (
                                <button
                                    type="button"
                                    className="flex w-full items-center gap-2 border-t border-border px-3 py-2 text-left text-sm font-medium text-emerald-700 hover:bg-muted dark:text-emerald-300"
                                    onClick={() => openCreateDialog(typedName)}
                                >
                                    <PlusIcon className="size-4 shrink-0" />
                                    Add “{typedName}”
                                </button>
                            )}
                        </div>,
                        document.body,
                    )}
            </div>
            {selected?.description ? (
                <p className="text-xs text-muted-foreground">{selected.description}</p>
            ) : null}
            <InputError message={error ?? nameError} />
            <AlertDialog
                open={dialogOpen}
                onOpenChange={(open) => {
                    if (!open && !saving) {
                        restoreSelection();
                    }
                }}
            >
                <AlertDialogContent className="flex max-h-[min(92dvh,52rem)] w-[calc(100%-1.5rem)] max-w-3xl flex-col gap-0 overflow-hidden p-0 sm:max-w-3xl">
                    <AlertDialogHeader className="gap-3 border-b border-border px-5 py-4 text-left">
                        <AlertDialogTitle>Create a user level</AlertDialogTitle>
                        <AlertDialogDescription>
                            Name the level, then check the access it should have. You can change these later in Access Control.
                        </AlertDialogDescription>
                        <div className="flex flex-col gap-2">
                            <InputLabel htmlFor={`${id}-new-level-name`} value="Level name" />
                            <TextInput
                                id={`${id}-new-level-name`}
                                value={pendingName}
                                className="h-11 border-border bg-background text-foreground"
                                onChange={(event) => {
                                    setPendingName(event.target.value);
                                    setNameError(undefined);
                                }}
                            />
                            <InputError message={nameError} />
                        </div>
                    </AlertDialogHeader>
                    <div className="flex flex-col gap-3 border-b border-border px-5 py-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <TextInput
                                value={permissionQuery}
                                placeholder="Search permissions"
                                className="h-9 min-w-48 flex-1 border-border bg-background text-sm"
                                onChange={(event) => setPermissionQuery(event.target.value)}
                            />
                            <button
                                type="button"
                                className="h-9 rounded-md border border-border px-3 text-sm font-medium hover:bg-muted"
                                onClick={() =>
                                    setPermissions(
                                        selectablePermissions.map((permission) => permission.key),
                                        selectedCount !== selectablePermissions.length,
                                    )
                                }
                            >
                                {selectedCount === selectablePermissions.length && selectablePermissions.length > 0
                                    ? "Clear all"
                                    : "Select all"}
                            </button>
                            <span className="text-xs text-muted-foreground">
                                {selectedCount} of {selectablePermissions.length} selected
                            </span>
                        </div>
                        <label className="flex items-start gap-2 text-sm text-foreground">
                            <input
                                type="checkbox"
                                className="mt-1"
                                checked={grantMobile}
                                onChange={(event) => setGrantMobile(event.target.checked)}
                            />
                            <span>
                                <span className="block font-medium">Use the same access on the mobile app</span>
                                <span className="block text-xs text-muted-foreground">
                                    Leave this on to copy the checked permissions to the mobile app.
                                </span>
                            </span>
                        </label>
                        <div className="flex gap-2 overflow-x-auto">
                            {visibleGroups.map(([group]) => (
                                <button
                                    key={group}
                                    type="button"
                                    className="shrink-0 rounded-full border border-border px-3 py-1 text-xs font-medium text-foreground hover:bg-muted"
                                    onClick={() => {
                                        permissionListRef.current
                                            ?.querySelector(`[data-permission-group="${CSS.escape(group)}"]`)
                                            ?.scrollIntoView({ behavior: "smooth", block: "start" });
                                    }}
                                >
                                    {group}
                                </button>
                            ))}
                        </div>
                    </div>
                    <div ref={permissionListRef} className="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                        <div className="grid gap-3 md:grid-cols-2">
                            {visibleGroups.map(([group, groupPermissions]) => {
                                const choosable = groupPermissions.filter((permission) => !permission.locked);
                                const chosen = choosable.filter(
                                    (permission) => selectedPermissions[permission.key],
                                ).length;

                                return (
                                    <fieldset
                                        key={group}
                                        data-permission-group={group}
                                        className="rounded-lg border border-border p-3"
                                    >
                                        <legend className="flex items-center gap-2 px-1 text-sm font-semibold text-foreground">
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
                                                    setPermissions(
                                                        choosable.map((permission) => permission.key),
                                                        event.target.checked,
                                                    )
                                                }
                                            />
                                            {group}
                                        </legend>
                                        <div className="flex flex-col gap-2">
                                            {groupPermissions.map((permission) => (
                                                <label
                                                    key={permission.key}
                                                    className={`flex items-start gap-2 text-sm ${
                                                        permission.locked
                                                            ? "cursor-not-allowed text-muted-foreground"
                                                            : "cursor-pointer text-foreground"
                                                    }`}
                                                >
                                                    <input
                                                        type="checkbox"
                                                        className="mt-1"
                                                        disabled={permission.locked}
                                                        checked={
                                                            !permission.locked &&
                                                            (selectedPermissions[permission.key] ?? false)
                                                        }
                                                        onChange={(event) =>
                                                            setPermissions([permission.key], event.target.checked)
                                                        }
                                                    />
                                                    <span>
                                                        <span className="block">{permission.name}</span>
                                                        <span className="block text-xs text-muted-foreground">
                                                            {permission.locked
                                                                ? "Only Super Admin can use this."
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
                        {visibleGroups.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No permissions match that search.</p>
                        ) : null}
                    </div>
                    <AlertDialogFooter className="border-t border-border bg-background px-5 py-4">
                        <AlertDialogCancel disabled={saving}>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            disabled={saving || pendingName.trim().length < 2}
                            onClick={(event) => {
                                event.preventDefault();
                                createLevel();
                            }}
                        >
                            {saving ? "Saving..." : "Add level"}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
