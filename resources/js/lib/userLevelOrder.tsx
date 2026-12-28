import { cn } from "@/lib/utils";
import { GripVerticalIcon } from "lucide-react";
import {
    DragEvent,
    useEffect,
    useRef,
    useState,
} from "react";
import { toast } from "sonner";

export type DropMode = "nest" | "before" | "end";

export type OrderableLevel = {
    uuid: string;
    name: string;
    parent_uuid?: string | null;
    parent_id?: number | null;
    id?: number;
    locked?: boolean;
    kind?: "category" | "subcategory";
    parent_name?: string | null;
    sort_order?: number;
};

type DropTarget = { uuid: string; mode: DropMode };

export function moveLevel<T extends OrderableLevel>(
    levels: T[],
    draggedUuid: string,
    targetUuid: string | null,
    mode: DropMode,
): { levels: T[] } | { error: string } {
    const dragged = levels.find((level) => level.uuid === draggedUuid);

    if (!dragged || (mode !== "end" && (!targetUuid || targetUuid === draggedUuid))) {
        return { error: "Drop the level in a new position." };
    }

    const hasChildren = levels.some((level) => level.parent_uuid === dragged.uuid);
    const target = targetUuid
        ? levels.find((level) => level.uuid === targetUuid) ?? null
        : null;
    const nextParent = ((): string | null => {
        if (mode === "nest") {
            return target?.uuid ?? null;
        }

        if (mode === "before") {
            return target?.parent_uuid ?? null;
        }

        return null;
    })();

    if (dragged.locked && nextParent) {
        return { error: "Super Admin stays at the top level." };
    }

    if (nextParent) {
        const parent = levels.find((level) => level.uuid === nextParent);

        if (parent?.locked) {
            return { error: "Levels cannot sit under Super Admin." };
        }

        if (mode === "nest" && parent?.parent_uuid) {
            return { error: "Drop onto a top-level category." };
        }

        if (hasChildren) {
            return { error: "Move its subcategories out before nesting this level." };
        }

        if (nextParent === dragged.uuid) {
            return { error: "A level cannot sit under itself." };
        }
    }

    const moving = { ...dragged, parent_uuid: nextParent };
    const rest = levels.filter((level) => level.uuid !== draggedUuid);

    if (mode === "nest" && target) {
        const childIndexes = rest
            .map((level, index) => (level.parent_uuid === target.uuid ? index : -1))
            .filter((index) => index >= 0);
        const targetIndex = rest.findIndex((level) => level.uuid === target.uuid);
        const insertAt = childIndexes.length > 0 ? childIndexes[childIndexes.length - 1] + 1 : targetIndex + 1;
        rest.splice(insertAt, 0, moving);
    } else if (mode === "before" && target) {
        const insertAt = rest.findIndex((level) => level.uuid === target.uuid);
        rest.splice(Math.max(insertAt, 0), 0, moving);
    } else {
        rest.push(moving);
    }

    return { levels: renumber(rest) };
}

export function nestDirectory<T extends OrderableLevel>(levels: T[]): Array<T & { children: T[] }> {
    return levels
        .filter((level) => !level.parent_uuid)
        .map((level) => ({
            ...level,
            kind: "category" as const,
            parent_name: null,
            children: levels
                .filter((child) => child.parent_uuid === level.uuid)
                .map((child) => ({
                    ...child,
                    kind: "subcategory" as const,
                    parent_name: level.name,
                    children: [],
                })),
        }));
}

export function flattenDirectory<T extends OrderableLevel & { children?: T[] }>(
    levels: T[],
): Array<T & { parent_uuid: string | null; children: [] }> {
    return levels.flatMap((level) => [
        { ...level, parent_uuid: null, children: [] as [] },
        ...(level.children ?? []).map((child) => ({
            ...child,
            parent_uuid: level.uuid,
            children: [] as [],
        })),
    ]);
}

function renumber<T extends OrderableLevel>(levels: T[]): T[] {
    const tops = levels.filter((level) => !level.parent_uuid);
    const flat: T[] = [];

    tops.forEach((level, index) => {
        const parent = { ...level, sort_order: index, parent_uuid: null, kind: "category" as const, parent_name: null };
        flat.push(parent);
        levels
            .filter((child) => child.parent_uuid === level.uuid)
            .forEach((child, childIndex) => {
                flat.push({
                    ...child,
                    sort_order: childIndex,
                    parent_uuid: level.uuid,
                    parent_id: typeof level.id === "number" ? level.id : null,
                    kind: "subcategory",
                    parent_name: level.name,
                });
            });
    });

    const byUuid = new Map(flat.map((level) => [level.uuid, level]));

    return flat.map((level) => {
        const parent = level.parent_uuid ? byUuid.get(level.parent_uuid) : undefined;

        return {
            ...level,
            parent_id: parent && typeof parent.id === "number" ? parent.id : null,
        };
    });
}

function prepare<T extends OrderableLevel>(levels: T[]): T[] {
    const byId = new Map<number, string>();
    levels.forEach((level) => {
        if (typeof level.id === "number") {
            byId.set(level.id, level.uuid);
        }
    });

    return levels.map((level) => ({
        ...level,
        parent_uuid:
            level.parent_uuid
            ?? (typeof level.parent_id === "number" ? byId.get(level.parent_id) ?? null : null),
    }));
}

async function saveLevelOrder(levels: OrderableLevel[]): Promise<void> {
    const token = decodeURIComponent(
        document.cookie.split("; ").find((row) => row.startsWith("XSRF-TOKEN="))?.split("=")[1] ?? "",
    );
    const response = await fetch(route("admin.access-control.levels.order"), {
        method: "PATCH",
        credentials: "same-origin",
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-Requested-With": "XMLHttpRequest",
            "X-XSRF-TOKEN": token,
        },
        body: JSON.stringify({
            levels: levels.map((level) => ({
                uuid: level.uuid,
                parent_uuid: level.parent_uuid,
                sort_order: level.sort_order ?? 0,
            })),
        }),
    });

    if (!response.ok) {
        const body = await response.json().catch(() => ({}));
        throw new Error(body?.message ?? "Could not save the level order.");
    }
}

export function useLevelDrag<T extends OrderableLevel>(levels: T[], identity: string) {
    const source = useRef(levels);
    source.current = levels;
    const [rows, setRows] = useState(() => prepare(levels));
    const dragUuid = useRef<string | null>(null);
    const [dragging, setDragging] = useState(false);
    const [over, setOver] = useState<DropTarget | null>(null);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setRows(prepare(source.current));
    }, [identity]);

    const finish = async (dragged: string | null, targetUuid: string | null, mode: DropMode) => {
        dragUuid.current = null;
        setDragging(false);
        setOver(null);

        if (!dragged || saving) {
            return;
        }

        const result = moveLevel(rows, dragged, targetUuid, mode);

        if ("error" in result) {
            toast.error(result.error);
            return;
        }

        const previous = rows;
        setRows(result.levels);
        setSaving(true);

        try {
            await saveLevelOrder(result.levels);
            toast.success("Level order saved.");
        } catch (error) {
            setRows(previous);
            toast.error(error instanceof Error ? error.message : "Could not save the level order.");
        } finally {
            setSaving(false);
        }
    };

    const modeFrom = (event: DragEvent<HTMLElement>): DropMode => {
        const rect = event.currentTarget.getBoundingClientRect();
        const ratio = rect.height === 0 ? 1 : (event.clientY - rect.top) / rect.height;

        return ratio < 0.28 ? "before" : "nest";
    };

    return {
        rows,
        dragging,
        over,
        saving,
        handleProps(uuid: string) {
            return {
                draggable: !saving,
                onDragStart(event: DragEvent<HTMLElement>) {
                    event.stopPropagation();
                    event.dataTransfer.effectAllowed = "move";
                    event.dataTransfer.setData("text/plain", uuid);
                    dragUuid.current = uuid;
                    setDragging(true);
                },
                onDragEnd() {
                    dragUuid.current = null;
                    setDragging(false);
                    setOver(null);
                },
                onClick(event: { stopPropagation(): void; preventDefault(): void }) {
                    event.stopPropagation();
                    event.preventDefault();
                },
            };
        },
        rowProps(uuid: string) {
            return {
                onDragOver(event: DragEvent<HTMLElement>) {
                    if (!dragUuid.current || dragUuid.current === uuid || saving) {
                        return;
                    }

                    event.preventDefault();
                    event.dataTransfer.dropEffect = "move";
                    const mode = modeFrom(event);
                    setOver((current) =>
                        current?.uuid === uuid && current.mode === mode ? current : { uuid, mode },
                    );
                },
                onDrop(event: DragEvent<HTMLElement>) {
                    event.preventDefault();
                    event.stopPropagation();
                    void finish(event.dataTransfer.getData("text/plain") || dragUuid.current, uuid, modeFrom(event));
                },
            };
        },
        endProps: {
            onDragOver(event: DragEvent<HTMLElement>) {
                if (!dragUuid.current || saving) {
                    return;
                }

                event.preventDefault();
                setOver({ uuid: "", mode: "end" });
            },
            onDrop(event: DragEvent<HTMLElement>) {
                event.preventDefault();
                void finish(event.dataTransfer.getData("text/plain") || dragUuid.current, null, "end");
            },
        },
    };
}

export function LevelDragHandle({
    label,
    className,
    ...props
}: {
    label: string;
    className?: string;
} & ReturnType<ReturnType<typeof useLevelDrag>["handleProps"]>) {
    return (
        <span
            {...props}
            aria-label={`Drag ${label}`}
            title="Drag to reorder or nest"
            className={cn(
                "inline-flex size-6 shrink-0 cursor-grab items-center justify-center rounded text-muted-foreground opacity-0 transition hover:bg-muted group-hover:opacity-100 max-lg:opacity-60 active:cursor-grabbing",
                className,
            )}
        >
            <GripVerticalIcon className="size-3.5" />
        </span>
    );
}
