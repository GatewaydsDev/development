import { Button } from '@/Components/ui/button';
import { cn } from '@/lib/utils';
import { useForm } from '@inertiajs/react';
import {
    GlobeIcon,
    ShieldCheckIcon,
    SmartphoneIcon,
    Undo2Icon,
} from 'lucide-react';
import { FormEventHandler, useEffect, useMemo, useRef, useState } from 'react';

const sectionId = (group: string) =>
    `user-permission-section-${group.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')}`;

export type UserAccessPermission = {
    key: string;
    name: string;
    group: string;
    description: string;
    parent_key?: string | null;
};

type OverrideValue = boolean | null;

type Props = {
    userUuid: string;
    userName: string;
    levelName: string;
    permissions: UserAccessPermission[];
    permissionOverrides: Record<string, boolean>;
    mobilePermissionOverrides: Record<string, boolean>;
    levelPermissions: Record<string, boolean>;
    levelMobilePermissions: Record<string, boolean>;
};

const initialOverrides = (
    permissions: UserAccessPermission[],
    overrides: Record<string, boolean>,
) =>
    Object.fromEntries(
        permissions.map((permission) => [
            permission.key,
            Object.prototype.hasOwnProperty.call(overrides, permission.key)
                ? overrides[permission.key]
                : null,
        ]),
    ) as Record<string, OverrideValue>;

export function OverrideSwitch({
    value,
    inherited,
    label,
    onChange,
}: {
    value: OverrideValue;
    inherited: boolean;
    label: string;
    onChange: (value: OverrideValue) => void;
}) {
    const effective = value ?? inherited;

    return (
        <div className="flex min-w-28 flex-col items-end gap-1">
            <div className="flex items-center gap-2">
                <button
                    type="button"
                    onClick={() => onChange(null)}
                    disabled={value === null}
                    className={cn(
                        'rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide transition',
                        value === null
                            ? 'bg-muted text-muted-foreground'
                            : 'text-emerald-700 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950/50',
                    )}
                >
                    {value === null ? 'Level' : 'Reset'}
                </button>
                <button
                    type="button"
                    role="switch"
                    aria-checked={effective}
                    aria-label={label}
                    onClick={() => onChange(!effective)}
                    className={cn(
                        'relative inline-flex h-6 w-11 shrink-0 items-center rounded-full border-2 shadow-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2',
                        effective
                            ? 'border-emerald-700 bg-emerald-600 dark:border-emerald-400'
                            : 'border-muted-foreground/45 bg-muted',
                    )}
                >
                    <span
                        className={cn(
                            'inline-block size-4 rounded-full border border-black/10 bg-white shadow transition-transform',
                            effective
                                ? 'translate-x-5'
                                : 'translate-x-0.5',
                        )}
                    />
                </button>
            </div>
            <span
                className={cn(
                    'text-[10px] font-medium',
                    value === null
                        ? 'text-muted-foreground'
                        : effective
                          ? 'text-emerald-700 dark:text-emerald-300'
                          : 'text-rose-600 dark:text-rose-300',
                )}
            >
                {value === null
                    ? `Inherited: ${inherited ? 'allowed' : 'denied'}`
                    : effective
                      ? 'Allowed for user'
                      : 'Denied for user'}
            </span>
        </div>
    );
}

export default function UserPermissionOverrides({
    userUuid,
    userName,
    levelName,
    permissions,
    permissionOverrides,
    mobilePermissionOverrides,
    levelPermissions,
    levelMobilePermissions,
}: Props) {
    const {
        data,
        setData,
        patch,
        processing,
        recentlySuccessful,
        errors,
        hasErrors,
        transform,
    } = useForm({
        permission_overrides: initialOverrides(
            permissions,
            permissionOverrides,
        ),
        mobile_permission_overrides: initialOverrides(
            permissions,
            mobilePermissionOverrides,
        ),
    });
    const latestOverrides = useRef(data);
    const saveQueued = useRef(false);
    const saveRunning = useRef(false);
    const groups = useMemo(
        () =>
            permissions.reduce<Record<string, UserAccessPermission[]>>(
                (result, permission) => ({
                    ...result,
                    [permission.group]: [
                        ...(result[permission.group] ?? []),
                        permission,
                    ],
                }),
                {},
            ),
        [permissions],
    );
    const groupNames = useMemo(() => Object.keys(groups), [groups]);
    const [activeSection, setActiveSection] = useState(groupNames[0] ?? '');
    const [flashSection, setFlashSection] = useState<string | null>(null);
    const formRef = useRef<HTMLFormElement>(null);
    const barRef = useRef<HTMLDivElement>(null);
    const sectionNavRef = useRef<HTMLElement>(null);
    const chipRefs = useRef<Record<string, HTMLButtonElement | null>>({});
    const [pin, setPin] = useState({
        pinned: false,
        top: 76,
        left: 0,
        width: 0,
        height: 0,
    });

    useEffect(() => {
        setActiveSection(groupNames[0] ?? '');
    }, [groupNames]);

    useEffect(() => {
        const frame = formRef.current;

        if (!frame) {
            return;
        }

        const update = () => {
            const stickyTop = Number.parseFloat(
                getComputedStyle(document.documentElement).getPropertyValue('--app-sticky-top'),
            );
            const top = Number.isFinite(stickyTop) ? stickyTop : 76;
            const rect = frame.getBoundingClientRect();
            const height = barRef.current?.offsetHeight ?? 0;
            const pinned = rect.top < top && rect.bottom > top + height;

            frame.style.setProperty('--override-bar-height', `${height}px`);
            setPin((current) => {
                const next = {
                    pinned,
                    top,
                    left: rect.left + frame.clientLeft,
                    width: frame.clientWidth,
                    height,
                };

                if (
                    current.pinned === next.pinned
                    && Math.abs(current.top - next.top) < 0.5
                    && Math.abs(current.left - next.left) < 0.5
                    && Math.abs(current.width - next.width) < 0.5
                    && Math.abs(current.height - next.height) < 0.5
                ) {
                    return current;
                }

                return next;
            });
        };

        update();
        window.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        const observer = new ResizeObserver(update);
        observer.observe(frame);
        if (barRef.current) {
            observer.observe(barRef.current);
        }

        return () => {
            window.removeEventListener('scroll', update);
            window.removeEventListener('resize', update);
            observer.disconnect();
        };
    }, [groupNames.length]);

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
                rootMargin: '-30% 0px -55% 0px',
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
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
                    ? 'auto'
                    : 'smooth',
            });
        }
    }, [activeSection]);

    const scrollToSection = (group: string) => {
        const node = document.getElementById(sectionId(group));

        if (!node) {
            return;
        }

        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        setActiveSection(group);
        setFlashSection(group);
        node.scrollIntoView({
            behavior: reduceMotion ? 'auto' : 'smooth',
            block: 'start',
        });
        window.setTimeout(() => {
            setFlashSection((current) => (current === group ? null : current));
        }, 1400);
    };

    const compactOverrides = (overrides: Record<string, OverrideValue>) =>
        Object.fromEntries(
            Object.entries(overrides).filter(([, value]) => value !== null),
        );

    const flushOverrides = () => {
        saveRunning.current = true;
        saveQueued.current = false;
        transform(() => ({
            permission_overrides: compactOverrides(
                latestOverrides.current.permission_overrides,
            ),
            mobile_permission_overrides: compactOverrides(
                latestOverrides.current.mobile_permission_overrides,
            ),
        }));
        patch(route('admin.users.permissions.update', userUuid), {
            preserveScroll: true,
            onFinish: () => {
                saveRunning.current = false;

                if (saveQueued.current) {
                    flushOverrides();
                }
            },
        });
    };

    const persist = (
        permissionOverrides: Record<string, OverrideValue>,
        mobileOverrides: Record<string, OverrideValue>,
    ) => {
        const next = {
            permission_overrides: permissionOverrides,
            mobile_permission_overrides: mobileOverrides,
        };

        latestOverrides.current = next;
        setData(next);

        if (saveRunning.current) {
            saveQueued.current = true;

            return;
        }

        flushOverrides();
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        persist(
            data.permission_overrides,
            data.mobile_permission_overrides,
        );
    };

    const resetToLevel = () => {
        persist(
            initialOverrides(permissions, {}),
            initialOverrides(permissions, {}),
        );
    };

    return (
        <form
            id="user-permission-overrides"
            ref={formRef}
            onSubmit={submit}
            className="mt-6 rounded-xl border border-border bg-card shadow-sm"
        >
            {pin.pinned ? (
                <div aria-hidden="true" style={{ height: pin.height }} />
            ) : null}
            <div
                ref={barRef}
                className={cn(
                    'border-b border-border bg-muted/30 p-4 sm:p-5',
                    pin.pinned && 'fixed z-30 rounded-none border border-border bg-card shadow-md',
                )}
                style={
                    pin.pinned
                        ? { top: pin.top, left: pin.left, width: pin.width }
                        : undefined
                }
            >
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex min-w-0 items-start gap-3">
                        <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                            <ShieldCheckIcon className="size-4.5" />
                        </span>
                        <div className="min-w-0">
                            <h3 className="font-semibold text-foreground">
                                Individual permission overrides
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {userName} inherits permissions from {levelName}.
                                Override only the exceptions for this user.
                            </p>
                        </div>
                    </div>
                    <div className="flex shrink-0 items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={resetToLevel}
                        >
                            <Undo2Icon className="size-4" />
                            Reset to level
                        </Button>
                        <Button
                            type="submit"
                            form="user-permission-overrides"
                            size="sm"
                            disabled={processing}
                        >
                            {processing
                                ? 'Saving…'
                                : recentlySuccessful
                                  ? 'Saved'
                                  : 'Save overrides'}
                        </Button>
                    </div>
                </div>
                <div className="mt-3 flex items-center gap-3 max-md:flex-col max-md:items-stretch">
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
                                    'shrink-0 rounded-full border px-3 py-1.5 text-xs font-medium transition',
                                    activeSection === group
                                        ? 'border-emerald-600 bg-emerald-600 text-white'
                                        : 'border-border bg-card text-foreground hover:bg-muted',
                                )}
                            >
                                {group}
                            </button>
                        ))}
                    </nav>
                    <div className="flex shrink-0 items-center gap-4 text-xs font-medium text-muted-foreground max-md:justify-end sm:gap-6">
                        <span className="flex items-center gap-1.5">
                            <GlobeIcon className="size-3.5" />
                            Website
                        </span>
                        <span className="flex items-center gap-1.5">
                            <SmartphoneIcon className="size-3.5" />
                            Mobile
                        </span>
                    </div>
                </div>
            </div>
            {hasErrors && (
                <div
                    role="alert"
                    className="border-b border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300 sm:px-5"
                >
                    {Object.values(errors)[0] ??
                        'The individual permission overrides could not be saved.'}
                </div>
            )}

            <div className="space-y-5 bg-background/40 p-4 sm:p-5">
                {Object.entries(groups).map(([group, items]) => {
                const itemKeys = new Set(items.map((item) => item.key));
                const roots = items.filter(
                    (item) =>
                        !item.parent_key || !itemKeys.has(item.parent_key),
                );
                const ordered = roots.flatMap((root) => [
                    root,
                    ...items.filter((item) => item.parent_key === root.key),
                ]);

                return (
                    <section
                        key={group}
                        id={sectionId(group)}
                        className={cn(
                            'scroll-mt-[calc(var(--app-sticky-top,4rem)+var(--override-bar-height,8rem))] overflow-hidden rounded-lg border border-border bg-card shadow-sm transition duration-700',
                            flashSection === group &&
                                'ring-2 ring-emerald-500 ring-offset-2 ring-offset-background',
                        )}
                    >
                        <div className="overflow-x-auto overscroll-x-contain">
                        <div className="min-w-[36rem] sm:min-w-[42rem] md:min-w-[48rem] lg:min-w-full">
                        <div className="flex items-center justify-between gap-4 border-b border-border bg-muted/40 px-4 py-3">
                            <h4 className="font-semibold text-foreground">
                                {group}
                            </h4>
                            <div className="flex items-center gap-8 text-xs font-medium text-muted-foreground sm:gap-12">
                                <span className="flex items-center gap-1.5">
                                    <GlobeIcon className="size-3.5" />
                                    Website
                                </span>
                                <span className="flex items-center gap-1.5">
                                    <SmartphoneIcon className="size-3.5" />
                                    Mobile
                                </span>
                            </div>
                        </div>
                        <ul className="divide-y divide-border">
                            {ordered.map((permission) => {
                                const isChild = Boolean(
                                    permission.parent_key &&
                                        itemKeys.has(permission.parent_key),
                                );
                                const children = items.filter(
                                    (item) =>
                                        item.parent_key === permission.key,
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
                                    childSiblings.at(-1)?.key ===
                                        permission.key;
                                const websiteEffective =
                                    data.permission_overrides[permission.key] ??
                                    levelPermissions[permission.key] ??
                                    false;

                                return (
                                    <li
                                        key={permission.key}
                                        className={cn(
                                            'relative grid grid-cols-[minmax(12rem,1fr)_9rem_9rem] items-center gap-3 px-4 py-3',
                                            children.length > 0 && 'pl-10',
                                            isChild &&
                                                'bg-muted/15 pl-12 sm:pl-14',
                                        )}
                                    >
                                        {children.length > 0 && (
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
                                                        'absolute left-5 top-0 border-l-2 border-emerald-600/55',
                                                        isLastChild
                                                            ? 'h-1/2'
                                                            : 'h-full',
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
                                            <p className="text-sm font-medium text-foreground">
                                                {permission.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {permission.description}
                                            </p>
                                        </div>
                                        <OverrideSwitch
                                            label={`${permission.name} website permission`}
                                            value={
                                                data.permission_overrides[
                                                    permission.key
                                                ]
                                            }
                                            inherited={
                                                levelPermissions[
                                                    permission.key
                                                ] ?? false
                                            }
                                            onChange={(value) =>
                                                persist(
                                                    {
                                                        ...latestOverrides.current
                                                            .permission_overrides,
                                                        [permission.key]: value,
                                                    },
                                                    latestOverrides.current
                                                        .mobile_permission_overrides,
                                                )
                                            }
                                        />
                                        <OverrideSwitch
                                            label={`${permission.name} mobile permission`}
                                            value={
                                                data.mobile_permission_overrides[
                                                    permission.key
                                                ]
                                            }
                                            inherited={
                                                levelMobilePermissions[
                                                    permission.key
                                                ] ?? false
                                            }
                                            onChange={(value) => {
                                                const nextWebsite =
                                                    value === true &&
                                                    !websiteEffective
                                                        ? {
                                                              ...latestOverrides
                                                                  .current
                                                                  .permission_overrides,
                                                              [permission.key]:
                                                                  true,
                                                          }
                                                        : latestOverrides.current
                                                              .permission_overrides;
                                                const nextMobile = {
                                                    ...latestOverrides.current
                                                        .mobile_permission_overrides,
                                                    [permission.key]: value,
                                                };

                                                persist(
                                                    nextWebsite,
                                                    nextMobile,
                                                );
                                            }}
                                        />
                                    </li>
                                );
                            })}
                        </ul>
                        </div>
                        </div>
                    </section>
                );
                })}
            </div>
        </form>
    );
}
