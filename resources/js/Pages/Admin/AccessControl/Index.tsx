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
import { Head, Link, router, useForm } from "@inertiajs/react";
import { createPortal } from "react-dom";
import {
    LockIcon,
    PencilIcon,
    PlusIcon,
    ShieldCheckIcon,
    SmartphoneIcon,
    Trash2Icon,
    UsersIcon,
} from "lucide-react";
import { FormEventHandler, useEffect, useRef, useState } from "react";

type Level = {
    id: number;
    uuid: string;
    name: string;
    locked: boolean;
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
    "absolute inset-y-0 left-0 z-10 flex items-center bg-muted pl-4 shadow-[1rem_0_0_0_var(--muted)]";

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

    const createForm = useForm({ name: "" });
    const renameForm = useForm({ name: "" });
    const tableFrameRef = useRef<HTMLDivElement>(null);
    const tableBodyRef = useRef<HTMLDivElement>(null);
    const tableHeaderRef = useRef<HTMLDivElement>(null);
    const [tableHeader, setTableHeader] = useState({
        pinned: false,
        top: 76,
        left: 0,
        width: 0,
        scrollLeft: 0,
        levelWidth: 180,
        contentWidth: 0,
        height: 44,
    });

    useEffect(() => {
        const frame = tableFrameRef.current;
        const body = tableBodyRef.current;

        if (!frame || !body) {
            return;
        }

        const update = () => {
            const stickyTop = Number.parseFloat(
                getComputedStyle(document.documentElement).getPropertyValue("--app-sticky-top"),
            );
            const top = Number.isFinite(stickyTop) ? stickyTop : 76;
            const frameRect = frame.getBoundingClientRect();
            const bodyRect = body.getBoundingClientRect();
            const height = tableHeaderRef.current?.offsetHeight ?? 44;
            const levelWidth =
                body.querySelector<HTMLElement>("[data-level-column]")?.getBoundingClientRect().width ?? 180;
            const pinned = frameRect.top < top && frameRect.bottom > top + height;

            setTableHeader((current) => {
                const next = {
                    pinned,
                    top,
                    left: bodyRect.left,
                    width: bodyRect.width,
                    scrollLeft: body.scrollLeft,
                    levelWidth,
                    contentWidth: body.scrollWidth,
                    height,
                };

                if (
                    current.pinned === next.pinned
                    && Math.abs(current.top - next.top) < 0.5
                    && Math.abs(current.left - next.left) < 0.5
                    && Math.abs(current.width - next.width) < 0.5
                    && Math.abs(current.scrollLeft - next.scrollLeft) < 0.5
                    && Math.abs(current.levelWidth - next.levelWidth) < 0.5
                    && Math.abs(current.contentWidth - next.contentWidth) < 0.5
                    && Math.abs(current.height - next.height) < 0.5
                ) {
                    return current;
                }

                return next;
            });
        };

        update();
        window.addEventListener("scroll", update, { passive: true });
        window.addEventListener("resize", update);
        body.addEventListener("scroll", update, { passive: true });
        const observer = new ResizeObserver(update);
        observer.observe(frame);
        observer.observe(body);

        return () => {
            window.removeEventListener("scroll", update);
            window.removeEventListener("resize", update);
            body.removeEventListener("scroll", update);
            observer.disconnect();
        };
    }, [levels.length]);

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
                    <div className="flex gap-2">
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
                    <div ref={tableFrameRef} className="overflow-hidden rounded-lg border border-border bg-card shadow-sm">
                        <div style={tableHeader.pinned ? { height: tableHeader.height } : undefined}>
                            {(() => {
                                const headerBar = (
                                    <div
                                        ref={tableHeaderRef}
                                        className={`z-30 overflow-hidden border-b border-border bg-muted ${tableHeader.pinned ? "shadow-md" : ""}`}
                                        style={tableHeader.pinned ? {
                                            position: "fixed",
                                            top: tableHeader.top,
                                            left: tableHeader.left,
                                            width: tableHeader.width,
                                        } : undefined}
                                    >
                                        <div className="relative">
                                            <div
                                                className={`grid min-w-[44rem] items-center gap-4 py-3 pr-4 text-xs font-semibold uppercase tracking-wide text-muted-foreground sm:min-w-[54rem] md:min-w-[60rem] lg:min-w-full ${levelTableColumns}`}
                                                style={{
                                                    marginLeft: -tableHeader.scrollLeft,
                                                    width: tableHeader.contentWidth || undefined,
                                                }}
                                            >
                                                <div className="invisible pl-4">Level</div>
                                                <div>Users</div>
                                                <div>Website access</div>
                                                <div>Mobile access</div>
                                                <div className="text-right">Actions</div>
                                            </div>
                                            <div className={levelColumnHead} style={{ width: tableHeader.levelWidth }}>
                                                Level
                                            </div>
                                        </div>
                                    </div>
                                );

                                return tableHeader.pinned ? createPortal(headerBar, document.body) : headerBar;
                            })()}
                        </div>
                        <div ref={tableBodyRef} className="overflow-x-auto overscroll-x-contain">
                            <div className="min-w-[44rem] sm:min-w-[54rem] md:min-w-[60rem] lg:min-w-full">
                                {levels.map((level) => (
                                    <div
                                        key={level.id}
                                        className={`group grid items-center gap-4 border-b border-border py-3 pr-4 text-sm last:border-b-0 hover:bg-muted/30 ${levelTableColumns}`}
                                    >
                                        <div className={levelColumnCell} data-level-column>
                                            <div className="flex min-w-0 items-center gap-2 font-medium text-foreground">
                                                <span className="truncate">{level.name}</span>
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
                                ))}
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
                            <input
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
