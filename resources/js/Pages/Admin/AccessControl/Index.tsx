import InputError from "@/Components/InputError";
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
import { Badge } from "@/Components/ui/badge";
import { Button } from "@/Components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/Components/ui/dialog";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { LevelDragHandle, useLevelDrag } from "@/lib/userLevelOrder";
import { cn } from "@/lib/utils";
import { Head, Link, router, useForm } from "@inertiajs/react";
import {
    FolderTreeIcon,
    LayersIcon,
    LockIcon,
    PencilIcon,
    PlusIcon,
    ShieldCheckIcon,
    SmartphoneIcon,
    Trash2Icon,
    UsersIcon,
} from "lucide-react";
import { FormEventHandler, useState } from "react";

type Level = {
    id: number;
    uuid: string;
    name: string;
    parent_id: number | null;
    parent_name: string | null;
    kind: "category" | "subcategory";
    locked: boolean;
    scope?: "system" | "internal" | "client";
    users_count: number;
    permissions_count: number;
    mobile_count: number;
};

type IndexProps = {
    levels: Level[];
    totalPermissions: number;
};

const levelTableColumns =
    "grid-cols-[minmax(9rem,1.3fr)_minmax(5.5rem,0.55fr)_minmax(8.5rem,1fr)_minmax(9.5rem,1fr)_minmax(12rem,1.15fr)] sm:grid-cols-[minmax(11rem,1.3fr)_minmax(6.5rem,0.55fr)_minmax(10rem,1fr)_minmax(11rem,1fr)_minmax(16rem,1.15fr)] md:grid-cols-[minmax(12rem,1.3fr)_minmax(7rem,0.55fr)_minmax(11rem,1fr)_minmax(12rem,1fr)_minmax(18rem,1.15fr)] lg:grid-cols-[minmax(14rem,1.3fr)_minmax(8rem,0.55fr)_minmax(12rem,1fr)_minmax(13rem,1fr)_minmax(20rem,1.15fr)]";
const levelColumnCell =
    "sticky left-0 z-10 flex min-w-0 items-center self-stretch bg-card pl-4 shadow-[1rem_0_0_0_var(--card)] group-hover:bg-[color-mix(in_oklch,var(--muted)_30%,var(--card))] group-hover:shadow-[1rem_0_0_0_color-mix(in_oklch,var(--muted)_30%,var(--card))]";
const levelColumnHead =
    "sticky left-0 z-40 flex items-center self-stretch bg-muted pl-4 shadow-[1rem_0_0_0_var(--muted)]";

function Meter({ value, total }: { value: number; total: number }) {
    const percent = total > 0 ? Math.round((value / total) * 100) : 0;

    return (
        <div className="flex items-center gap-2">
            <div className="h-1.5 w-24 overflow-hidden rounded-full bg-muted">
                <div
                    className="h-full rounded-full bg-emerald-600"
                    style={{ width: `${percent}%` }}
                />
            </div>
            <span className="text-xs text-muted-foreground">
                {value}/{total}
            </span>
        </div>
    );
}

export default function Index({ levels, totalPermissions }: IndexProps) {
    const [createOpen, setCreateOpen] = useState(false);
    const [renaming, setRenaming] = useState<Level | null>(null);
    const [deleting, setDeleting] = useState<Level | null>(null);
    const [deleteBusy, setDeleteBusy] = useState(false);

    const createForm = useForm({ name: "", parent_uuid: "" });
    const levelIdentity = levels.map((level) => `${level.uuid}:${level.parent_id ?? ""}`).join("|");
    const levelDrag = useLevelDrag(levels, levelIdentity);
    const parents = levelDrag.rows.filter((level) => level.kind === "category" && !level.locked);
    const renameForm = useForm({ name: "" });

    const submitCreate: FormEventHandler = (event) => {
        event.preventDefault();
        createForm.post(route("admin.access-control.levels.store"), {
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    };

    const submitRename: FormEventHandler = (event) => {
        event.preventDefault();

        if (!renaming) {
            return;
        }

        renameForm.patch(
            route("admin.access-control.levels.rename", renaming.uuid),
            {
                preserveScroll: true,
                onSuccess: () => setRenaming(null),
            },
        );
    };

    const confirmDelete = () => {
        if (!deleting) {
            return;
        }

        setDeleteBusy(true);
        router.delete(
            route("admin.access-control.levels.destroy", deleting.uuid),
            {
                preserveScroll: true,
                onFinish: () => {
                    setDeleteBusy(false);
                    setDeleting(null);
                },
            },
        );
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <nav className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <span>Administration</span>
                            <span>/</span>
                            <span className="text-foreground">
                                Access Control
                            </span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            User levels
                        </h2>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={route("admin.access-control.edit")}>
                                <ShieldCheckIcon data-icon="inline-start" />
                                Permission matrix
                            </Link>
                        </Button>
                        <Button
                            onClick={() => {
                                createForm.reset();
                                createForm.clearErrors();
                                setCreateOpen(true);
                            }}
                        >
                            <PlusIcon data-icon="inline-start" />
                            Add user level
                        </Button>
                    </div>
                </div>
            }
        >
            <Head title="Access Control" />

            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
                    <div className="rounded-xl border border-border bg-card p-4 shadow-sm">
                        <p className="text-sm font-medium text-foreground">Super Admin bypasses all permission checks.</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Roles are grouped as System / Parent Company, Company / Field Team, and Client Portal. Client levels can receive client-safe permissions only.
                        </p>
                    </div>
                    <div className="scroll-edge max-h-[calc(100vh-12rem)] overflow-auto rounded-lg border border-border bg-card shadow-sm">
                        <div className="min-w-[56rem]">
                            <div className={`sticky top-0 z-30 grid items-center gap-4 border-b border-border bg-muted py-3 pr-4 text-xs font-semibold uppercase tracking-wide text-muted-foreground ${levelTableColumns}`}>
                                <div className={levelColumnHead}>Level</div>
                                <div>Users</div>
                                <div>Website access</div>
                                <div>Mobile access</div>
                                <div className="text-right">Actions</div>
                            </div>
                            <div>
                                {levelDrag.rows.map((level, index) => {
                                    const nested = level.kind === "subcategory";
                                    const last = nested && levelDrag.rows[index + 1]?.parent_id !== level.parent_id;
                                    const nesting = levelDrag.over?.uuid === level.uuid && levelDrag.over.mode === "nest";
                                    const before = levelDrag.over?.uuid === level.uuid && levelDrag.over.mode === "before";
                                    const scope = level.scope ?? (level.client ? "client" : "internal");
                                    const previousScope = index > 0
                                        ? (levelDrag.rows[index - 1].scope ?? (levelDrag.rows[index - 1].client ? "client" : "internal"))
                                        : null;
                                    const scopeLabel = scope === "system"
                                        ? "System / Parent Company"
                                        : scope === "client"
                                            ? "Client Portal"
                                            : "Company / Field Team";

                                    return (
                                    <div key={`${level.id}-group`}>
                                    {previousScope !== scope && (
                                        <div className="border-b border-border bg-muted/40 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                            {scopeLabel}
                                        </div>
                                    )}
                                    <div
                                        key={level.id}
                                        {...levelDrag.rowProps(level.uuid)}
                                        className={cn(
                                            "group relative grid items-center gap-4 border-b border-border py-3 pr-4 text-sm last:border-b-0 hover:bg-muted/30",
                                            levelTableColumns,
                                            nesting && "bg-emerald-50 ring-2 ring-inset ring-emerald-600 dark:bg-emerald-950/40",
                                        )}
                                    >
                                        {before && <span className="absolute inset-x-4 top-0 z-20 h-0.5 rounded-full bg-emerald-600" />}
                                        <div className={`${levelColumnCell} ${nested ? "bg-muted shadow-[1rem_0_0_0_var(--muted)] group-hover:bg-[color-mix(in_oklch,var(--muted)_55%,var(--card))] group-hover:shadow-[1rem_0_0_0_color-mix(in_oklch,var(--muted)_55%,var(--card))]" : ""}`} data-level-column>
                                            <div className={`relative flex min-w-0 items-center gap-2 font-medium text-foreground ${nested ? "pl-7" : ""}`}>
                                                <LevelDragHandle label={level.name} {...levelDrag.handleProps(level.uuid)} />
                                                {nested && (
                                                    <>
                                                        <span className={`absolute left-1 w-px bg-emerald-600/80 ${last ? "top-[-0.75rem] h-[calc(50%+0.75rem)]" : "top-[-0.75rem] bottom-[-0.75rem]"}`} />
                                                        <span className="absolute left-1 top-1/2 h-px w-4 bg-emerald-600/80" />
                                                        <FolderTreeIcon className="size-4 shrink-0 text-emerald-700 dark:text-emerald-300" />
                                                    </>
                                                )}
                                                {!nested && <LayersIcon className="size-4 shrink-0 text-emerald-700 dark:text-emerald-300" />}
                                                <span className="min-w-0">
                                                    <span className="block truncate">{level.name}</span>
                                                    {nested && level.parent_name && (
                                                        <span className="block truncate text-xs font-normal text-muted-foreground">under {level.parent_name}</span>
                                                    )}
                                                </span>
                                                {level.locked && (
                                                    <Badge variant="secondary">
                                                        <LockIcon className="size-3" />
                                                        Locked
                                                    </Badge>
                                                )}
                                            </div>
                                        </div>
                                        <div>
                                            <span className="inline-flex items-center gap-1.5 text-muted-foreground">
                                                <UsersIcon className="size-4" />
                                                {level.users_count}
                                            </span>
                                        </div>
                                        <div>
                                            <Meter
                                                value={level.permissions_count}
                                                total={totalPermissions}
                                            />
                                        </div>
                                        <div>
                                            <div className="flex items-center gap-2">
                                                <SmartphoneIcon className="size-4 text-muted-foreground" />
                                                <Meter
                                                    value={level.mobile_count}
                                                    total={totalPermissions}
                                                />
                                            </div>
                                        </div>
                                        <div>
                                            <div className="flex justify-end gap-1">
                                                <Button variant="ghost" size="sm" asChild>
                                                    <Link
                                                        href={route("admin.access-control.edit", {
                                                            level: level.uuid,
                                                        })}
                                                    >
                                                        <ShieldCheckIcon data-icon="inline-start" />
                                                        Permissions
                                                    </Link>
                                                </Button>
                                                {!level.locked && (
                                                    <>
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() => {
                                                                renameForm.setData("name", level.name);
                                                                renameForm.clearErrors();
                                                                setRenaming(level);
                                                            }}
                                                        >
                                                            <PencilIcon data-icon="inline-start" />
                                                            Rename
                                                        </Button>
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            className="text-destructive hover:text-destructive"
                                                            onClick={() => setDeleting(level)}
                                                        >
                                                            <Trash2Icon data-icon="inline-start" />
                                                            Delete
                                                        </Button>
                                                    </>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                    </div>
                                    );
                                })}
                                <div
                                    {...levelDrag.endProps}
                                    className={cn(
                                        "h-2",
                                        levelDrag.dragging && "mx-4 my-2 h-3 rounded-full border border-dashed border-emerald-600/60",
                                        levelDrag.over?.mode === "end" && "bg-emerald-600",
                                    )}
                                />
                                {levels.length === 0 && (
                                    <p className="px-4 py-10 text-center text-sm text-muted-foreground">
                                        No user levels yet.
                                    </p>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent>
                    <form
                        onSubmit={submitCreate}
                        className="flex flex-col gap-4"
                    >
                        <DialogHeader>
                            <DialogTitle>Add user level</DialogTitle>
                            <DialogDescription>
                                Name the level, then choose its permissions on
                                the next screen.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="flex flex-col gap-2">
                            <label className="text-sm font-medium text-foreground" htmlFor="new-level-name">
                                Name
                            </label>
                            <input
                                id="new-level-name"
                                autoFocus
                                value={createForm.data.name}
                                onChange={(event) =>
                                    createForm.setData(
                                        "name",
                                        event.target.value,
                                    )
                                }
                                placeholder="e.g. Estimator"
                                className="h-10 w-full rounded-md border border-border bg-background px-3 text-sm focus:border-ring focus:ring-ring"
                            />
                            <InputError message={createForm.errors.name} />
                        </div>
                        <div className="flex flex-col gap-2">
                            <label className="text-sm font-medium text-foreground" htmlFor="new-level-parent">
                                Parent category / level
                            </label>
                            <select
                                id="new-level-parent"
                                value={createForm.data.parent_uuid}
                                onChange={(event) => createForm.setData("parent_uuid", event.target.value)}
                                className="h-10 w-full rounded-md border border-border bg-background px-3 text-sm focus:border-ring focus:ring-ring"
                            >
                                <option value="">None (Top-Level)</option>
                                {parents.map((level) => (
                                    <option key={level.uuid} value={level.uuid}>
                                        {level.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={createForm.errors.parent_uuid} />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setCreateOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    createForm.processing ||
                                    createForm.data.name.trim().length < 2
                                }
                            >
                                Create level
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={renaming !== null}
                onOpenChange={(open) => !open && setRenaming(null)}
            >
                <DialogContent>
                    <form
                        onSubmit={submitRename}
                        className="flex flex-col gap-4"
                    >
                        <DialogHeader>
                            <DialogTitle>Rename user level</DialogTitle>
                            <DialogDescription>
                                Users keep this level after it is renamed.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="flex flex-col gap-2">
                            <input
                                autoFocus
                                value={renameForm.data.name}
                                onChange={(event) =>
                                    renameForm.setData(
                                        "name",
                                        event.target.value,
                                    )
                                }
                                className="h-10 w-full rounded-md border border-border bg-background px-3 text-sm focus:border-ring focus:ring-ring"
                            />
                            <InputError message={renameForm.errors.name} />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setRenaming(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    renameForm.processing ||
                                    renameForm.data.name.trim().length < 2
                                }
                            >
                                Save
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <AlertDialog
                open={deleting !== null}
                onOpenChange={(open) =>
                    !open && !deleteBusy && setDeleting(null)
                }
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Delete {deleting?.name}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {deleting && deleting.users_count > 0
                                ? `${deleting.users_count} user(s) still use this level. Reassign them before deleting it.`
                                : "This permanently removes the user level and its permissions."}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={deleteBusy}>
                            Cancel
                        </AlertDialogCancel>
                        <AlertDialogAction
                            disabled={deleteBusy}
                            onClick={(event) => {
                                event.preventDefault();
                                confirmDelete();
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
