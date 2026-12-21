import FormActionFab from "@/Components/FormActionFab";
import InputError from "@/Components/InputError";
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
import { Head, Link, useForm } from "@inertiajs/react";
import {
    GlobeIcon,
    LockIcon,
    PlusIcon,
    ShieldCheckIcon,
    SmartphoneIcon,
} from "lucide-react";
import {
    FormEventHandler,
    useEffect,
    useMemo,
    useRef,
    useState,
} from "react";

type Permission = {
    key: string;
    name: string;
    group: string;
    description: string;
    parent_key?: string | null;
    locked?: boolean;
};

type Level = {
    id: number;
    uuid: string;
    name: string;
    parent_id?: number | null;
    kind?: "category" | "subcategory";
    locked: boolean;
    client?: boolean;
    scope?: "system" | "internal" | "client";
    permissions: Record<string, boolean>;
    mobile_permissions: Record<string, boolean>;
};

type AccessControlProps = {
    permissions: Permission[];
    levels: Level[];
    clientDenied?: string[];
    selectedLevelId?: number | null;
};

type AccessControlForm = {
    levels: Record<string, Record<string, boolean>>;
    mobile_levels: Record<string, Record<string, boolean>>;
};

const sectionId = (group: string) =>
    `permission-section-${group.toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "")}`;

function ScopeMark({
    scope,
}: {
    scope: "website" | "mobile";
}) {
    const Icon = scope === "website" ? GlobeIcon : SmartphoneIcon;

    return (
        <span className="flex w-11 flex-col items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">
            <Icon className="size-3.5" />
            {scope === "website" ? "Web" : "Mobile"}
        </span>
    );
}

function Switch({
    checked,
    disabled,
    label,
    onChange,
}: {
    checked: boolean;
    disabled?: boolean;
    label: string;
    onChange: (checked: boolean) => void;
}) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={label}
            disabled={disabled}
            onClick={() => onChange(!checked)}
            className={cn(
                "relative inline-flex h-6 w-11 shrink-0 items-center rounded-full border-2 shadow-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50",
                checked
                    ? "border-emerald-700 bg-emerald-600 dark:border-emerald-400"
                    : "border-muted-foreground/45 bg-muted",
            )}
        >
            <span
                className={cn(
                    "inline-block size-4 rounded-full border border-black/10 bg-white shadow transition-transform",
                    checked ? "translate-x-5" : "translate-x-0.5",
                )}
            />
        </button>
    );
}

export default function Edit({
    permissions,
    levels,
    clientDenied = [],
    selectedLevelId,
}: AccessControlProps) {
    const { data, setData, patch, processing } = useForm<AccessControlForm>({
        levels: Object.fromEntries(
            levels.map((level) => [level.id, level.permissions]),
        ),
        mobile_levels: Object.fromEntries(
            levels.map((level) => [level.id, level.mobile_permissions]),
        ),
    });
    const [activeId, setActiveId] = useState(
        selectedLevelId ?? levels[0]?.id ?? null,
    );
    const [createOpen, setCreateOpen] = useState(false);
    const createForm = useForm({ name: "", parent_uuid: "" });
    const parents = levels.filter((level) => level.parent_id == null && !level.locked);
    const active = levels.find((level) => level.id === activeId) ?? null;
    const levelKey = levels.map((level) => level.id).join(",");
    const levelIdentity = levels.map((level) => `${level.uuid}:${level.parent_id ?? ""}`).join("|");
    const levelDrag = useLevelDrag(levels, levelIdentity);
    const levelsReady = useRef(false);

    useEffect(() => {
        if (selectedLevelId) {
            setActiveId(selectedLevelId);
        }
    }, [selectedLevelId]);

    useEffect(() => {
        if (!levelsReady.current) {
            levelsReady.current = true;

            return;
        }

        setData({
            levels: Object.fromEntries(
                levels.map((level) => [level.id, level.permissions]),
            ),
            mobile_levels: Object.fromEntries(
                levels.map((level) => [level.id, level.mobile_permissions]),
            ),
        });
    }, [levelKey]);

    const groups = useMemo(
        () =>
            permissions.reduce<Record<string, Permission[]>>(
                (acc, permission) => ({
                    ...acc,
                    [permission.group]: [
                        ...(acc[permission.group] ?? []),
                        permission,
                    ],
                }),
                {},
            ),
        [permissions],
    );
    const groupNames = useMemo(() => Object.keys(groups), [groups]);
    const [activeSection, setActiveSection] = useState(groupNames[0] ?? "");
    const [flashSection, setFlashSection] = useState<string | null>(null);
    const sectionNavRef = useRef<HTMLElement>(null);
    const chipRefs = useRef<Record<string, HTMLButtonElement | null>>({});

    useEffect(() => {
        setActiveSection(groupNames[0] ?? "");
    }, [groupNames]);

    useEffect(() => {
        const nodes = groupNames
            .map((group) => document.getElementById(sectionId(group)))
            .filter((node): node is HTMLElement => node !== null);

        if (nodes.length === 0) {
            return;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                const visible = entries
                    .filter((entry) => entry.isIntersecting)
                    .sort((left, right) => right.intersectionRatio - left.intersectionRatio)[0];

                if (!visible) {
                    return;
                }

                const group = groupNames.find(
                    (name) => sectionId(name) === visible.target.id,
                );

                if (group) {
                    setActiveSection(group);
                }
            },
            {
                rootMargin: "-30% 0px -55% 0px",
                threshold: [0.15, 0.4, 0.75],
            },
        );

        nodes.forEach((node) => observer.observe(node));

        return () => observer.disconnect();
    }, [groupNames]);

    useEffect(() => {
        const nav = sectionNavRef.current;
        const chip = chipRefs.current[activeSection];

        if (!nav || !chip) {
            return;
        }

        const left = chip.offsetLeft;
        const right = left + chip.offsetWidth;

        if (left < nav.scrollLeft || right > nav.scrollLeft + nav.clientWidth) {
            nav.scrollTo({
                left: Math.max(left - 12, 0),
                behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches
                    ? "auto"
                    : "smooth",
            });
        }
    }, [activeSection]);

    const scrollToSection = (group: string) => {
        const node = document.getElementById(sectionId(group));

        if (!node) {
            return;
        }

        const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

        setActiveSection(group);
        setFlashSection(group);
        node.scrollIntoView({
            behavior: reduceMotion ? "auto" : "smooth",
            block: "start",
        });
        window.setTimeout(() => {
            setFlashSection((current) => (current === group ? null : current));
        }, 1400);
    };

    const deniedFor = (level: Level, key: string) =>
        Boolean(level.client && clientDenied.includes(key));
    const website = (level: Level, key: string) => {
        const permission = permissions.find((item) => item.key === key);

        if ((permission?.locked || deniedFor(level, key)) && !level.locked) {
            return false;
        }

        return level.locked ? true : Boolean(data.levels[level.id]?.[key]);
    };
    const mobile = (level: Level, key: string) => {
        const permission = permissions.find((item) => item.key === key);

        if ((permission?.locked || deniedFor(level, key)) && !level.locked) {
            return false;
        }

        return level.locked
            ? true
            : Boolean(
                  data.levels[level.id]?.[key] &&
                  data.mobile_levels[level.id]?.[key],
              );
    };

    const countFor = (level: Level, scope: "web" | "mobile") =>
        permissions.filter((permission) =>
            scope === "web"
                ? website(level, permission.key)
                : mobile(level, permission.key),
        ).length;

    const setWebsite = (level: Level, keys: string[], checked: boolean) => {
        const allowed = keys.filter((key) => !deniedFor(level, key));

        setData({
            levels: {
                ...data.levels,
                [level.id]: {
                    ...data.levels[level.id],
                    ...Object.fromEntries(allowed.map((key) => [key, checked])),
                },
            },
            mobile_levels: checked
                ? data.mobile_levels
                : {
                      ...data.mobile_levels,
                      [level.id]: {
                          ...data.mobile_levels[level.id],
                          ...Object.fromEntries(
                              allowed.map((key) => [key, false]),
                          ),
                      },
                  },
        });
    };

    const setMobile = (level: Level, keys: string[], checked: boolean) => {
        const allowed = keys.filter((key) => data.levels[level.id]?.[key]);

        setData("mobile_levels", {
            ...data.mobile_levels,
            [level.id]: {
                ...data.mobile_levels[level.id],
                ...Object.fromEntries(allowed.map((key) => [key, checked])),
            },
        });
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        patch(route("admin.access-control.update"));
    };

    const openCreate = (parentUuid = "") => {
        createForm.setData({ name: "", parent_uuid: parentUuid });
        createForm.clearErrors();
        setCreateOpen(true);
    };

    const submitCreate: FormEventHandler = (event) => {
        event.preventDefault();
        createForm.post(route("admin.access-control.levels.store"), {
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-1">
                    <nav
                        aria-label="Breadcrumb"
                        className="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                    >
                        <span>Administration</span>
                        <span>/</span>
                        <Link
                            href={route("admin.access-control.index")}
                            className="transition hover:text-foreground"
                        >
                            Access Control
                        </Link>
                        <span>/</span>
                        <span className="text-foreground">Permissions</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        Grant permissions
                    </h2>
                </div>
            }
        >
            <Head title="Grant permissions" />

            <form
                onSubmit={submit}
                className="px-4 py-6 pb-28 sm:px-6 sm:py-8 lg:px-8 lg:pb-8"
            >
                <FormActionFab
                    cancelHref={route("admin.access-control.index")}
                    saveLabel="Save permissions"
                    disabled={processing}
                />
                <div className="mb-6 rounded-xl border border-border bg-card p-4 shadow-sm">
                    <p className="text-sm font-medium text-foreground">Super Admin bypasses all permission checks.</p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        The locked Super Admin column stays fully granted. Client Portal levels can receive project progress, photos, videos, and portal settings only.
                    </p>
                </div>
                <div className="grid gap-6 lg:grid-cols-[320px_1fr]">
                    <aside className="flex max-h-[70vh] flex-col gap-2 lg:sticky lg:top-24 lg:max-h-[calc(100vh-8rem)] lg:self-start">
                        <p className="px-1 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                            User levels
                        </p>
                        <Button type="button" variant="outline" size="sm" onClick={() => openCreate()}>
                            <PlusIcon data-icon="inline-start" />
                            Add level
                        </Button>
                        <div className="flex min-h-0 gap-2 overflow-x-auto lg:flex-1 lg:flex-col lg:overflow-y-auto lg:pr-1">
                            {levelDrag.rows.map((level, index) => {
                                const nested = level.kind === "subcategory";
                                const previous = levelDrag.rows[index - 1];
                                const next = levelDrag.rows[index + 1];
                                const first = nested && previous?.kind !== "subcategory";
                                const last = nested && next?.parent_id !== level.parent_id;
                                const scope = level.scope ?? (level.client ? "client" : "internal");
                                const previousScope = previous
                                    ? (previous.scope ?? (previous.client ? "client" : "internal"))
                                    : null;
                                const scopeLabel = scope === "system"
                                    ? "System / Parent Company"
                                    : scope === "client"
                                        ? "Client Portal"
                                        : "Company / Field Team";
                                const nesting = levelDrag.over?.uuid === level.uuid && levelDrag.over.mode === "nest";
                                const before = levelDrag.over?.uuid === level.uuid && levelDrag.over.mode === "before";

                                return (
                                <div key={`${level.id}-scope`} className="contents">
                                {previousScope !== scope && (
                                    <p className="px-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
                                        {scopeLabel}
                                    </p>
                                )}
                                <div key={level.id} className="group relative shrink-0 lg:shrink" {...levelDrag.rowProps(level.uuid)}>
                                    {before && (
                                        <span className="absolute inset-x-2 top-0 z-10 h-0.5 rounded-full bg-emerald-600" />
                                    )}
                                    {nested && (
                                        <>
                                            <span
                                                className={cn(
                                                    "absolute left-2 hidden w-px bg-emerald-600/80 lg:block",
                                                    first ? "top-[-1.75rem]" : "top-[-0.5rem]",
                                                    last ? "bottom-1/2" : "bottom-[-0.5rem]",
                                                )}
                                            />
                                            <span className="absolute left-2 top-1/2 hidden h-px w-3 bg-emerald-600/80 lg:block" />
                                        </>
                                    )}
                                    <div className={cn("flex items-stretch gap-1", nested && "lg:ml-5")}>
                                    <LevelDragHandle label={level.name} {...levelDrag.handleProps(level.uuid)} />
                                    <button
                                        type="button"
                                        onClick={() => setActiveId(level.id)}
                                        className={cn(
                                            "flex min-w-0 flex-1 shrink-0 items-center justify-between gap-3 rounded-lg border px-3 py-2.5 text-left text-sm transition",
                                            nesting && "border-emerald-600 bg-emerald-50 ring-2 ring-emerald-600 dark:bg-emerald-950/50",
                                            !nesting && level.id === activeId
                                                ? "border-emerald-600 bg-emerald-50 text-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-100"
                                                : !nesting && "border-border bg-card hover:bg-muted/50",
                                        )}
                                    >
                                        <span className="flex min-w-0 items-center gap-2 font-medium">
                                            <span className="truncate">{level.name}</span>
                                            {level.locked && (
                                                <LockIcon className="size-3.5 shrink-0 text-muted-foreground" />
                                            )}
                                        </span>
                                        <span className="shrink-0 text-xs text-muted-foreground">
                                            {countFor(level, "web")}/
                                            {permissions.length}
                                        </span>
                                    </button>
                                    {!nested && !level.locked && (
                                        <button
                                            type="button"
                                            aria-label={`Add a level under ${level.name}`}
                                            title={`Add under ${level.name}`}
                                            onClick={() => openCreate(level.uuid)}
                                            className="inline-flex size-10 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-emerald-700 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950/40"
                                        >
                                            <PlusIcon className="size-4" />
                                        </button>
                                    )}
                                    </div>
                                </div>
                                </div>
                                );
                            })}
                            <div
                                {...levelDrag.endProps}
                                className={cn(
                                    "h-2 shrink-0 rounded-full",
                                    levelDrag.dragging && "h-3 border border-dashed border-emerald-600/60",
                                    levelDrag.over?.mode === "end" && "bg-emerald-600",
                                )}
                            />
                        </div>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route("admin.access-control.index")}>
                                Manage levels
                            </Link>
                        </Button>
                    </aside>

                    {active ? (
                        <section className="flex min-w-0 flex-col gap-5">
                            <div
                                className="sticky z-20 rounded-lg border border-border bg-background/95 px-4 py-3 shadow-sm backdrop-blur"
                                style={{ top: "var(--app-sticky-top, 4rem)" }}
                            >
                                <div className="flex items-center justify-between gap-4 max-md:flex-col max-md:items-stretch">
                                    <nav
                                        ref={sectionNavRef}
                                        aria-label="Permission sections"
                                        className="flex min-w-0 flex-1 gap-2 overflow-x-auto pb-1"
                                    >
                                        {groupNames.map((group) => (
                                            <button
                                                key={group}
                                                ref={(node) => {
                                                    chipRefs.current[group] = node;
                                                }}
                                                type="button"
                                                onClick={() => scrollToSection(group)}
                                                className={cn(
                                                    "shrink-0 rounded-full border px-3 py-1.5 text-xs font-medium transition",
                                                    activeSection === group
                                                        ? "border-emerald-600 bg-emerald-600 text-white"
                                                        : "border-border bg-card text-foreground hover:bg-muted",
                                                )}
                                            >
                                                {group}
                                            </button>
                                        ))}
                                    </nav>
                                    <div className="grid shrink-0 grid-cols-2 gap-5">
                                        <ScopeMark scope="website" />
                                        <ScopeMark scope="mobile" />
                                    </div>
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card p-4 shadow-sm">
                                <div className="flex items-center gap-3">
                                    <span className="flex size-10 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                                        <ShieldCheckIcon className="size-5" />
                                    </span>
                                    <div>
                                        <h3 className="text-lg font-semibold text-foreground">
                                            {active.name}
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            {active.locked
                                                ? "Super Admin always has full access and cannot be changed."
                                                : "Choose what this level can do on the website and mobile app."}
                                        </p>
                                    </div>
                                </div>
                                <div className="flex gap-2">
                                    <Badge variant="secondary">
                                        <GlobeIcon className="size-3" />
                                        {countFor(active, "web")}/
                                        {permissions.length} website
                                    </Badge>
                                    <Badge variant="secondary">
                                        <SmartphoneIcon className="size-3" />
                                        {countFor(active, "mobile")}/
                                        {permissions.length} mobile
                                    </Badge>
                                </div>
                            </div>

                            {Object.entries(groups).map(([group, items]) => {
                                const keys = items.map((item) => item.key);
                                const itemKeys = new Set(keys);
                                const roots = items.filter(
                                    (item) =>
                                        !item.parent_key ||
                                        !itemKeys.has(item.parent_key),
                                );
                                const childrenOf = (key: string) =>
                                    items.filter(
                                        (item) => item.parent_key === key,
                                    );
                                const flatten = (
                                    item: Permission,
                                ): Permission[] => [
                                    item,
                                    ...childrenOf(item.key).flatMap(flatten),
                                ];
                                const orderedItems = roots.flatMap(flatten);
                                const allowedKeys = keys.filter(
                                    (key) => !deniedFor(active, key),
                                );
                                const allWeb =
                                    allowedKeys.length > 0 &&
                                    allowedKeys.every((key) =>
                                        website(active, key),
                                    );
                                const allMobile =
                                    allowedKeys.length > 0 &&
                                    allowedKeys.every((key) =>
                                        mobile(active, key),
                                    );

                                return (
                                    <div
                                        key={group}
                                        id={sectionId(group)}
                                        className={cn(
                                            "scroll-mt-[calc(var(--app-sticky-top,4rem)+5.5rem)] overflow-hidden rounded-lg border border-border bg-card shadow-sm transition duration-700",
                                            flashSection === group &&
                                                "ring-2 ring-emerald-500 ring-offset-2 ring-offset-background",
                                        )}
                                    >
                                        <div className="overflow-x-auto overscroll-x-contain">
                                        <div className="min-w-[36rem] sm:min-w-[42rem] md:min-w-[48rem] lg:min-w-full">
                                        <div className="flex items-center justify-between gap-4 border-b border-border bg-muted/40 px-4 py-3">
                                            <h4 className="font-semibold text-foreground">
                                                {group}
                                            </h4>
                                            <div className="grid shrink-0 grid-cols-2 gap-5">
                                                <div className="flex w-11 flex-col items-center gap-1">
                                                    <span className="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">
                                                        All
                                                    </span>
                                                    <Switch
                                                        label={`Toggle all ${group} on the website`}
                                                        checked={allWeb}
                                                        disabled={
                                                            active.locked ||
                                                            allowedKeys.length ===
                                                                0
                                                        }
                                                        onChange={(checked) =>
                                                            setWebsite(
                                                                active,
                                                                keys,
                                                                checked,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <div className="flex w-11 flex-col items-center gap-1">
                                                    <span className="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">
                                                        All
                                                    </span>
                                                    <Switch
                                                        label={`Toggle all ${group} on mobile`}
                                                        checked={allMobile}
                                                        disabled={
                                                            active.locked ||
                                                            allowedKeys.length ===
                                                                0
                                                        }
                                                        onChange={(checked) =>
                                                            setMobile(
                                                                active,
                                                                keys,
                                                                checked,
                                                            )
                                                        }
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                        <ul className="divide-y divide-border">
                                            {orderedItems.map((permission) => {
                                                const isChild = Boolean(
                                                    permission.parent_key &&
                                                        itemKeys.has(
                                                            permission.parent_key,
                                                        ),
                                                );
                                                const children = items.filter(
                                                    (item) =>
                                                        item.parent_key ===
                                                        permission.key,
                                                );
                                                const childSiblings = isChild
                                                    ? items.filter(
                                                          (item) =>
                                                              item.parent_key ===
                                                              permission.parent_key,
                                                      )
                                                    : [];
                                                const isLastChild =
                                                    isChild &&
                                                    childSiblings.at(-1)
                                                        ?.key ===
                                                        permission.key;

                                                return (
                                                    <li
                                                        key={permission.key}
                                                        className={cn(
                                                            "relative flex items-center justify-between gap-4 px-4 py-3",
                                                            children.length >
                                                                0 && "pl-10",
                                                            isChild &&
                                                                "bg-muted/15 pl-12 sm:pl-14",
                                                        )}
                                                    >
                                                        {children.length >
                                                            0 && (
                                                            <>
                                                                <span
                                                                    aria-hidden="true"
                                                                    className="absolute left-5 top-1/2 size-2 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-emerald-600 bg-card"
                                                                />
                                                                <span
                                                                    aria-hidden="true"
                                                                    className="absolute bottom-0 left-5 top-1/2 border-l-2 border-emerald-600/55"
                                                                />
                                                            </>
                                                        )}
                                                        {isChild && (
                                                            <>
                                                                <span
                                                                    aria-hidden="true"
                                                                    className={cn(
                                                                        "absolute left-5 top-0 border-l-2 border-emerald-600/55",
                                                                        isLastChild
                                                                            ? "h-1/2"
                                                                            : "h-full",
                                                                    )}
                                                                />
                                                                <span
                                                                    aria-hidden="true"
                                                                    className="absolute left-5 top-1/2 w-5 border-t-2 border-emerald-600/55 sm:w-7"
                                                                />
                                                                <span
                                                                    aria-hidden="true"
                                                                    className="absolute left-10 top-1/2 size-1.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-emerald-600/70 sm:left-12"
                                                                />
                                                            </>
                                                        )}
                                                        <div className="min-w-0">
                                                        <p className="font-medium text-foreground">
                                                            {permission.name}
                                                        </p>
                                                        <p className="text-sm text-muted-foreground">
                                                            {deniedFor(
                                                                active,
                                                                permission.key,
                                                            )
                                                                ? "Internal staff only. Client levels use See my project, Project pictures, and Job progression."
                                                                : permission.description}
                                                        </p>
                                                        </div>
                                                        <div className="grid shrink-0 grid-cols-2 gap-5">
                                                        <div className="flex w-11 justify-center">
                                                        <Switch
                                                            label={`${permission.name} on the website`}
                                                            checked={website(
                                                                active,
                                                                permission.key,
                                                            )}
                                                            disabled={
                                                                active.locked ||
                                                                permission.locked ||
                                                                deniedFor(
                                                                    active,
                                                                    permission.key,
                                                                )
                                                            }
                                                            onChange={(
                                                                checked,
                                                            ) =>
                                                                setWebsite(
                                                                    active,
                                                                    [
                                                                        permission.key,
                                                                    ],
                                                                    checked,
                                                                )
                                                            }
                                                        />
                                                        </div>
                                                        <div className="flex w-11 justify-center">
                                                        <Switch
                                                            label={`${permission.name} on mobile`}
                                                            checked={mobile(
                                                                active,
                                                                permission.key,
                                                            )}
                                                            disabled={
                                                                active.locked ||
                                                                deniedFor(
                                                                    active,
                                                                    permission.key,
                                                                ) ||
                                                                !website(
                                                                    active,
                                                                    permission.key,
                                                                )
                                                            }
                                                            onChange={(
                                                                checked,
                                                            ) =>
                                                                setMobile(
                                                                    active,
                                                                    [
                                                                        permission.key,
                                                                    ],
                                                                    checked,
                                                                )
                                                            }
                                                        />
                                                        </div>
                                                        </div>
                                                    </li>
                                                );
                                            })}
                                        </ul>
                                        </div>
                                        </div>
                                    </div>
                                );
                            })}
                        </section>
                    ) : (
                        <p className="text-muted-foreground">
                            No user levels yet.
                        </p>
                    )}
                </div>
            </form>
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent>
                    <form onSubmit={submitCreate} className="flex flex-col gap-4">
                        <DialogHeader>
                            <DialogTitle>Add user level</DialogTitle>
                            <DialogDescription>
                                New levels start with no website or mobile permissions. Choose a parent to list this level under that category.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="flex flex-col gap-2">
                            <label className="text-sm font-medium text-foreground" htmlFor="level-name">
                                Name
                            </label>
                            <input
                                id="level-name"
                                autoFocus
                                value={createForm.data.name}
                                onChange={(event) => createForm.setData("name", event.target.value)}
                                placeholder="e.g. Estimator"
                                className="h-10 w-full rounded-md border border-border bg-background px-3 text-sm focus:border-ring focus:ring-ring"
                            />
                            <InputError message={createForm.errors.name} />
                        </div>
                        <div className="flex flex-col gap-2">
                            <label className="text-sm font-medium text-foreground" htmlFor="level-parent">
                                Parent category / level
                            </label>
                            <select
                                id="level-parent"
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
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={createForm.processing || createForm.data.name.trim().length < 2}
                            >
                                Create level
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
