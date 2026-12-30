import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import MaskedDecimalInput from '@/Components/MaskedDecimalInput';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogMedia,
    AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { dropdownMaxHeight, dropdownOpensUp } from '@/lib/dropdownMenuFrame';
import { cn } from '@/lib/utils';
import type { ReactNode } from 'react';
import {
    normalizeStateInitials,
    requiredStateInitialsSchema,
    stateInitialsInputClassName,
} from '@/lib/stateInitials';
import { router } from '@inertiajs/react';
import { CheckIcon, ChevronDownIcon, CircleFadingPlusIcon, PlusIcon } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState, type CSSProperties } from 'react';
import { createPortal } from 'react-dom';
import { z } from 'zod';

export type CreatableOption = {
    id: number | string;
    name: string;
    slug?: string | null;
    abbreviation?: string | null;
    description?: string | null;
    project_number?: string | null;
    kind?: string | null;
    allows_parts?: boolean | null;
    rate?: number | string | null;
    body?: string | null;
};

type CreatableSelectProps = {
    id: string;
    label: string;
    labelAction?: ReactNode;
    value: string;
    options: CreatableOption[];
    onChange: (id: string, option?: CreatableOption) => void;
    error?: string;
    disabledIds?: string[];
    allowCreate?: boolean;
    createRoute?: string;
    onCreateName?: (name: string) => void;
    optionsProp?: string;
    catalogKey?: string;
    entityLabel?: string;
    placeholder?: string;
    hint?: string;
    withDescription?: boolean;
    withRate?: boolean;
    compact?: boolean;
    clearOnSelect?: boolean;
    createExtras?: Record<string, string>;
    wrapOptions?: boolean;
    menuMinWidth?: number;
    stateInitials?: boolean;
    showCreateFooter?: boolean;
    onUseWithoutSaving?: (name: string) => void;
    autoFocus?: boolean;
    onOpen?: () => void;
    disabled?: boolean;
    inputClassName?: string;
    ariaLabel?: string;
    keepTypedValue?: boolean;
    popup?: boolean;
    confirmOnLeave?: boolean;
    savedUnder?: string;
};

const nameSchema = z
    .string()
    .trim()
    .min(1, 'Enter a name.')
    .max(255, 'Name must be 255 characters or less.');

const optionMatchesQuery = (option: CreatableOption, query: string) => {
    const queryValue = query.trim().toLowerCase();

    if (queryValue === '') {
        return false;
    }

    const abbreviation = (option.abbreviation ?? '').trim().toLowerCase();

    return (
        option.name.toLowerCase() === queryValue ||
        (abbreviation !== '' && abbreviation === queryValue)
    );
};

export default function CreatableSelect({
    id,
    label,
    labelAction,
    value,
    options,
    onChange,
    error,
    disabledIds = [],
    allowCreate = true,
    createRoute,
    onCreateName,
    optionsProp = 'options',
    catalogKey,
    entityLabel = 'item',
    placeholder = 'Type to search or add',
    hint,
    withDescription = false,
    withRate = false,
    compact = false,
    clearOnSelect = false,
    createExtras = {},
    wrapOptions = false,
    menuMinWidth,
    stateInitials = false,
    showCreateFooter = false,
    onUseWithoutSaving,
    autoFocus = false,
    onOpen,
    disabled = false,
    inputClassName,
    ariaLabel,
    keepTypedValue = false,
    popup = false,
    confirmOnLeave = false,
    savedUnder,
}: CreatableSelectProps) {
    const listboxId = useId();
    const selectedLabelRef = useRef('');
    const containerRef = useRef<HTMLDivElement>(null);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLDivElement>(null);
    const commitQueryRef = useRef<() => void>(() => {});
    const createNameSchema = stateInitials
        ? requiredStateInitialsSchema
        : nameSchema;
    const selected = options.find((option) => String(option.id) === value);
    const selectedLabel = stateInitials
        ? (selected?.abbreviation || selected?.name || '')
        : (selected?.name ?? '');
    const [query, setQuery] = useState(selectedLabel);
    const [description, setDescription] = useState('');
    const [isOpen, setIsOpen] = useState(false);
    const [hasTyped, setHasTyped] = useState(false);
    const [highlightedIndex, setHighlightedIndex] = useState(0);
    const [isDialogOpen, setIsDialogOpen] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const [pendingName, setPendingName] = useState('');
    const [pendingRate, setPendingRate] = useState('');
    const [isCreatePrompt, setIsCreatePrompt] = useState(false);
    const [menuStyle, setMenuStyle] = useState<CSSProperties>({
        position: 'fixed',
        visibility: 'hidden',
        zIndex: 80,
    });
    const openDirectionRef = useRef<'up' | 'down' | null>(null);

    const normalizedQuery = query.trim();
    const selectedName = selectedLabel;
    selectedLabelRef.current = selectedLabel;
    const exactMatch = options.find((option) =>
        optionMatchesQuery(option, normalizedQuery),
    );
    const exactMatchAlreadyAdded =
        normalizedQuery !== '' &&
        exactMatch !== undefined &&
        disabledIds.includes(String(exactMatch.id)) &&
        String(exactMatch.id) !== value;
    const canCreate =
        allowCreate &&
        (Boolean(createRoute) || Boolean(onCreateName)) &&
        createNameSchema.safeParse(query).success &&
        exactMatch === undefined &&
        normalizedQuery !== '';

    const filtered = useMemo(() => {
        const isFiltering = hasTyped && normalizedQuery !== '';

        return [...options]
            .filter((option) => {
                const optionId = String(option.id);

                if (disabledIds.includes(optionId) && optionId !== value) {
                    return false;
                }

                if (!isFiltering) {
                    return true;
                }

                const haystack =
                    `${option.name} ${option.abbreviation ?? ''} ${option.description ?? ''} ${option.project_number ?? ''}`.toLowerCase();

                return haystack.includes(normalizedQuery.toLowerCase());
            })
            .sort((left, right) => left.name.localeCompare(right.name));
    }, [disabledIds, hasTyped, normalizedQuery, options, value]);

    const createOptionIndex = canCreate ? filtered.length : -1;
    const optionCount = filtered.length + (canCreate ? 1 : 0);

    useEffect(() => {
        setQuery(selectedLabel);
        setHasTyped(false);
    }, [selectedLabel, value]);

    useEffect(() => {
        setHighlightedIndex(0);
    }, [query, isOpen]);

    useEffect(() => {
        if (!isOpen) {
            openDirectionRef.current = null;
            setIsCreatePrompt(false);
            return;
        }

        const updateMenuPosition = () => {
            const anchor = popup ? triggerRef.current : inputRef.current;

            if (!anchor) {
                return;
            }

            const rect = anchor.getBoundingClientRect();

            if (openDirectionRef.current === null) {
                openDirectionRef.current = dropdownOpensUp(rect) ? 'up' : 'down';
            }

            const openUp = openDirectionRef.current === 'up';
            const maxHeight = dropdownMaxHeight(rect, openUp, wrapOptions ? 560 : 512);
            const minWidth = stateInitials
                ? 288
                : wrapOptions
                  ? (menuMinWidth ?? 480)
                  : rect.width;
            const maxMenuWidth = Math.max(window.innerWidth - 24, 160);
            const width = Math.min(
                maxMenuWidth,
                Math.max(rect.width, Math.min(minWidth, maxMenuWidth)),
            );
            const left = Math.min(
                Math.max(12, rect.left),
                Math.max(12, window.innerWidth - width - 12),
            );
            const nextStyle: CSSProperties = {
                position: 'fixed',
                left,
                width,
                maxHeight,
                top: openUp ? undefined : rect.bottom + 4,
                bottom: openUp ? window.innerHeight - rect.top + 4 : undefined,
                zIndex: 80,
                visibility: 'visible',
            };

            setMenuStyle((current) => {
                if (
                    current.left === nextStyle.left &&
                    current.width === nextStyle.width &&
                    current.top === nextStyle.top &&
                    current.bottom === nextStyle.bottom &&
                    current.maxHeight === nextStyle.maxHeight &&
                    current.visibility === nextStyle.visibility
                ) {
                    return current;
                }

                return nextStyle;
            });
        };

        updateMenuPosition();
        window.addEventListener('resize', updateMenuPosition);
        window.addEventListener('scroll', updateMenuPosition, true);

        return () => {
            window.removeEventListener('resize', updateMenuPosition);
            window.removeEventListener('scroll', updateMenuPosition, true);
        };
    }, [isOpen, filtered.length, menuMinWidth, popup, stateInitials, wrapOptions]);

    useEffect(() => {
        if (!popup || !isOpen || menuStyle.visibility === 'hidden') {
            return;
        }

        inputRef.current?.focus();
    }, [isOpen, menuStyle.visibility, popup]);

    const optionLabel = (option: CreatableOption) => {
        const details = [
            option.abbreviation ? option.abbreviation : null,
            option.kind ? option.kind : null,
            option.project_number ? option.project_number : null,
            option.rate !== undefined &&
            option.rate !== null &&
            option.rate !== ''
                ? `${option.rate}%`
                : null,
        ].filter(Boolean);

        return details.length > 0
            ? `${option.name} (${details.join(', ')})`
            : option.name;
    };

    const choose = (option: CreatableOption) => {
        if (
            disabledIds.includes(String(option.id)) &&
            String(option.id) !== value
        ) {
            return;
        }

        onChange(String(option.id), option);
        setQuery(
            clearOnSelect
                ? ''
                : stateInitials
                  ? option.abbreviation || option.name
                  : option.name,
        );
        setHasTyped(false);
        setIsOpen(false);
    };

    const askToCreate = (name: string) => {
        const parsed = createNameSchema.safeParse(name);

        if (!parsed.success || (!createRoute && !onCreateName)) {
            return;
        }

        const existing = options.find((option) =>
            optionMatchesQuery(option, parsed.data),
        );

        if (existing) {
            choose(existing);
            return;
        }

        setPendingName(parsed.data);
        setIsDialogOpen(true);
        setIsOpen(false);
    };

    const commitQuery = (allowCreateOnCommit = false) => {
        if (normalizedQuery === '') {
            if (value !== '') {
                onChange('', undefined);
            }

            setQuery('');
            return;
        }

        if (exactMatch && !exactMatchAlreadyAdded) {
            if (String(exactMatch.id) !== value) {
                choose(exactMatch);
            } else {
                setHasTyped(false);
                setIsOpen(false);
            }

            return;
        }

        if (keepTypedValue && normalizedQuery !== '') {
            if (normalizedQuery !== value && normalizedQuery !== selectedName) {
                onChange(normalizedQuery, { id: normalizedQuery, name: normalizedQuery });
            }

            setHasTyped(false);
            setIsOpen(false);

            return;
        }

        if (canCreate && filtered.length === 0) {
            if (allowCreateOnCommit) {
                askToCreate(normalizedQuery);
            }

            return;
        }

        if (allowCreateOnCommit && canCreate) {
            askToCreate(normalizedQuery);
            return;
        }

        setQuery(selectedName);
    };

    commitQueryRef.current = () => commitQuery();

    const leavePopup = () => {
        if (exactMatch && !exactMatchAlreadyAdded) {
            if (String(exactMatch.id) !== value) {
                choose(exactMatch);
            } else {
                setHasTyped(false);
                setIsOpen(false);
            }

            return;
        }

        if (confirmOnLeave && canCreate) {
            askToCreate(normalizedQuery);
            return;
        }

        setHasTyped(false);
        setQuery(selectedLabelRef.current);
        setIsOpen(false);
    };

    const leavePopupRef = useRef(leavePopup);
    leavePopupRef.current = leavePopup;
    const popupOpenRef = useRef(isOpen);
    popupOpenRef.current = isOpen;

    useEffect(() => {
        const handlePointerDown = (event: PointerEvent) => {
            const target = event.target as Node | null;

            if (
                target &&
                (containerRef.current?.contains(target) ||
                    listRef.current?.contains(target))
            ) {
                return;
            }

            if (!popupOpenRef.current) {
                return;
            }

            if (popup) {
                leavePopupRef.current();
                return;
            }

            commitQueryRef.current();
            setIsOpen(false);
        };

        document.addEventListener('pointerdown', handlePointerDown, true);

        return () => {
            document.removeEventListener('pointerdown', handlePointerDown, true);
        };
    }, [popup]);

    const confirmCreate = () => {
        if (pendingName === '') {
            return;
        }

        if (onCreateName) {
            onCreateName(pendingName);
            setQuery(pendingName);
            setHasTyped(false);
            setIsDialogOpen(false);
            setPendingName('');

            return;
        }

        if (!createRoute) {
            return;
        }

        setIsSaving(true);
        router.post(
            createRoute,
            {
                name: pendingName,
                description: withDescription ? description.trim() : undefined,
                rate: withRate && pendingRate !== '' ? pendingRate : undefined,
                ...createExtras,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setIsDialogOpen(false);
                    router.reload({
                        only: [optionsProp],
                        onSuccess: (page) => {
                            const catalog = page.props[optionsProp] as
                                | Record<string, CreatableOption[]>
                                | CreatableOption[]
                                | undefined;
                            const list = Array.isArray(catalog)
                                ? catalog
                                : catalogKey && catalog
                                  ? (catalog[catalogKey] ?? [])
                                  : [
                                        ...(catalog?.stageTypes ?? []),
                                        ...(catalog?.scopeTitles ?? []),
                                        ...(catalog?.scopeTextTemplates ?? []),
                                        ...(catalog?.shippingTextTemplates ?? []),
                                        ...(catalog?.pricingStatuses ?? []),
                                        ...(catalog?.products ?? []),
                                        ...(catalog?.parts ?? []),
                                    ];
                            const parentId = createExtras.product_category_id;
                            const created = list.find((option) => {
                                if (!optionMatchesQuery(option, pendingName)) {
                                    return false;
                                }

                                if (
                                    !parentId ||
                                    !('product_category_id' in option)
                                ) {
                                    return true;
                                }

                                return (
                                    String(
                                        (
                                            option as CreatableOption & {
                                                product_category_id?:
                                                    | number
                                                    | string;
                                            }
                                        ).product_category_id,
                                    ) === String(parentId)
                                );
                            });

                            if (created) {
                                onChange(String(created.id), created);
                                setQuery(
                                    clearOnSelect
                                        ? ''
                                        : stateInitials
                                          ? created.abbreviation || created.name
                                          : created.name,
                                );
                            }

                            setPendingName('');
                            setPendingRate('');
                            setDescription('');
                        },
                    });
                },
                onFinish: () => setIsSaving(false),
            },
        );
    };

    const highlightOption = (index: number) => {
        if (optionCount === 0) {
            return;
        }

        const nextIndex = (index + optionCount) % optionCount;
        setHighlightedIndex(nextIndex);
        document
            .getElementById(`${listboxId}-option-${nextIndex}`)
            ?.scrollIntoView({ block: 'nearest' });
    };

    const applyHighlighted = () => {
        if (highlightedIndex === createOptionIndex) {
            askToCreate(normalizedQuery);
            return;
        }

        const option = filtered[highlightedIndex];

        if (option) {
            choose(option);
        }
    };

    return (
        <div
            ref={containerRef}
            className={cn('flex flex-col gap-2 min-w-0 w-full', stateInitials && 'w-fit')}
        >
            {label ? (
                <div className="flex items-center justify-between gap-2">
                    <InputLabel
                        htmlFor={id}
                        value={label}
                        className="text-emerald-700 dark:text-emerald-300"
                    />
                    {labelAction}
                </div>
            ) : null}
            <div className={cn('relative min-w-0 w-full', stateInitials && 'w-fit')}>
                {popup ? (
                    <button
                        ref={triggerRef}
                        id={id}
                        type="button"
                        role="combobox"
                        aria-label={ariaLabel || undefined}
                        aria-expanded={isOpen}
                        aria-controls={listboxId}
                        aria-haspopup="listbox"
                        aria-invalid={Boolean(error)}
                        disabled={disabled}
                        className={cn(
                            'flex h-11 w-full min-w-0 items-center rounded-md border border-border bg-background px-3 pr-10 text-left text-base text-foreground focus:border-ring focus:outline-none focus:ring-1 focus:ring-ring sm:text-sm',
                            !selectedLabel && 'text-muted-foreground',
                            error && 'border-destructive validation-invalid',
                            inputClassName,
                        )}
                        onClick={() => {
                            if (disabled) {
                                return;
                            }

                            if (isOpen) {
                                leavePopup();
                                return;
                            }

                            onOpen?.();
                            setQuery('');
                            setHasTyped(false);
                            setIsOpen(true);
                            window.requestAnimationFrame(() => {
                                inputRef.current?.focus();
                            });
                        }}
                    >
                        <span className="min-w-0 truncate">
                            {selectedLabel || placeholder}
                        </span>
                        <ChevronDownIcon
                            className={cn(
                                'pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground transition',
                                isOpen && 'rotate-180',
                            )}
                            aria-hidden
                        />
                    </button>
                ) : (
                    <>
                <TextInput
                    ref={inputRef}
                    id={id}
                    role="combobox"
                    aria-label={ariaLabel || undefined}
                    aria-autocomplete="list"
                    aria-expanded={isOpen}
                    aria-controls={listboxId}
                    aria-invalid={Boolean(error)}
                    disabled={disabled}
                    value={query}
                    autoFocus={autoFocus}
                    autoComplete="off"
                    autoCapitalize={stateInitials ? 'characters' : undefined}
                    maxLength={stateInitials ? 2 : undefined}
                    size={stateInitials ? 2 : undefined}
                    placeholder={
                        isCreatePrompt
                            ? `Type a new ${entityLabel}`
                            : placeholder
                    }
                    className={cn(
                        'h-11 w-full min-w-0 border-border bg-background pr-10 text-base text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring sm:text-sm',
                        stateInitials && stateInitialsInputClassName,
                        error && 'border-destructive validation-invalid',
                        inputClassName,
                    )}
                    onFocus={() => {
                        if (disabled) {
                            return;
                        }

                        onOpen?.();
                        setHasTyped(false);
                        setIsOpen(true);
                        window.requestAnimationFrame(() => {
                            inputRef.current?.select();
                        });
                    }}
                    onChange={(event) => {
                        const nextValue = stateInitials
                            ? normalizeStateInitials(event.target.value)
                            : event.target.value;

                        setQuery(nextValue);
                        setHasTyped(true);
                        setIsOpen(true);

                        if (nextValue.trim() === '') {
                            onChange('', undefined);
                        }
                    }}
                    onKeyDown={(event) => {
                        if (event.key === 'ArrowDown') {
                            event.preventDefault();
                            setIsOpen(true);
                            highlightOption(isOpen ? highlightedIndex + 1 : 0);
                            return;
                        }

                        if (event.key === 'ArrowUp') {
                            event.preventDefault();
                            setIsOpen(true);
                            highlightOption(highlightedIndex - 1);
                            return;
                        }

                        if (event.key === 'Enter') {
                            event.preventDefault();

                            if (isOpen && optionCount > 0) {
                                applyHighlighted();
                                return;
                            }

                            commitQuery(true);
                            return;
                        }

                        if (event.key === 'Escape') {
                            event.preventDefault();
                            setIsOpen(false);
                            setQuery(selectedName);
                            return;
                        }

                        if (event.key === 'Tab') {
                            setIsOpen(false);
                            commitQuery();
                        }
                    }}
                />
                {stateInitials ? null : (
                    <ChevronDownIcon
                        className="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden
                    />
                )}
                    </>
                )}
            </div>
            {isOpen &&
                createPortal(
                    <>
                    {popup ? (
                        <div
                            className="fixed inset-0 z-[70] cursor-default"
                            onPointerDown={(event) => {
                                event.preventDefault();
                            }}
                        />
                    ) : null}
                    <div
                        ref={listRef}
                        id={listboxId}
                        role="listbox"
                        style={menuStyle}
                        className={cn(
                            'overflow-auto rounded-md border border-border bg-background py-1 shadow-lg',
                            popup && 'z-[80] py-0',
                        )}
                    >
                        {popup ? (
                            <div className="sticky top-0 z-10 border-b border-border bg-background p-2">
                                <TextInput
                                    ref={inputRef}
                                    id={`${id}-search`}
                                    role="searchbox"
                                    aria-label={`Search ${entityLabel}`}
                                    aria-autocomplete="list"
                                    aria-expanded={isOpen}
                                    aria-controls={listboxId}
                                    value={query}
                                    autoFocus
                                    isFocused
                                    autoComplete="off"
                                    placeholder={allowCreate ? `Search or add a ${entityLabel}` : `Search ${entityLabel}`}
                                    className="h-10 w-full border-border bg-background text-sm"
                                    onChange={(event) => {
                                        setQuery(event.target.value);
                                        setHasTyped(true);
                                    }}
                                    onKeyDown={(event) => {
                                        if (event.key === 'ArrowDown') {
                                            event.preventDefault();
                                            highlightOption(
                                                highlightedIndex + 1,
                                            );
                                            return;
                                        }

                                        if (event.key === 'ArrowUp') {
                                            event.preventDefault();
                                            highlightOption(highlightedIndex - 1);
                                            return;
                                        }

                                        if (event.key === 'Enter') {
                                            event.preventDefault();

                                            if (optionCount > 0) {
                                                applyHighlighted();
                                                return;
                                            }

                                            if (canCreate) {
                                                askToCreate(normalizedQuery);
                                            }

                                            return;
                                        }

                                        if (event.key === 'Escape') {
                                            event.preventDefault();
                                            leavePopup();
                                        }
                                    }}
                                />
                            </div>
                        ) : null}
                        {filtered.map((option, index) => {
                            const optionId = String(option.id);
                            const isSelected = optionId === value;
                            const isDisabled =
                                disabledIds.includes(optionId) && !isSelected;

                            return (
                                <button
                                    key={option.id}
                                    id={`${listboxId}-option-${index}`}
                                    type="button"
                                    role="option"
                                    aria-selected={isSelected}
                                    disabled={isDisabled}
                                    className={cn(
                                        'flex w-full flex-col items-start gap-1 px-3 py-2 text-left text-sm',
                                        wrapOptions && 'py-2.5',
                                        isDisabled
                                            ? 'cursor-not-allowed text-muted-foreground'
                                            : 'text-foreground',
                                        highlightedIndex === index &&
                                            !isDisabled &&
                                            'bg-emerald-50 dark:bg-emerald-950/40',
                                    )}
                                    onMouseEnter={() =>
                                        setHighlightedIndex(index)
                                    }
                                    onMouseDown={(event) =>
                                        event.preventDefault()
                                    }
                                    onClick={() => choose(option)}
                                >
                                    <span className="flex w-full items-start justify-between gap-3">
                                        <span
                                            className={cn(
                                                'min-w-0',
                                                wrapOptions
                                                    ? 'whitespace-normal break-words leading-snug'
                                                    : 'truncate',
                                            )}
                                        >
                                            {wrapOptions ? (
                                                <span className="flex flex-col gap-0.5">
                                                    <span className="font-medium">
                                                        {option.name}
                                                        {isDisabled
                                                            ? ' (already added)'
                                                            : ''}
                                                    </span>
                                                    {option.abbreviation ||
                                                    option.kind ? (
                                                        <span className="text-xs text-muted-foreground">
                                                            {[
                                                                option.abbreviation,
                                                                option.kind,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' · ')}
                                                        </span>
                                                    ) : null}
                                                </span>
                                            ) : (
                                                <>
                                                    {optionLabel(option)}
                                                    {isDisabled
                                                        ? ' (already added)'
                                                        : ''}
                                                </>
                                            )}
                                        </span>
                                        {isSelected ? (
                                            <CheckIcon className="size-4 shrink-0 text-emerald-700 dark:text-emerald-300" />
                                        ) : null}
                                    </span>
                                    {option.description ? (
                                        <span
                                            className={cn(
                                                'text-xs text-muted-foreground',
                                                wrapOptions
                                                    ? 'whitespace-normal break-words'
                                                    : 'line-clamp-2',
                                            )}
                                        >
                                            {option.description}
                                        </span>
                                    ) : null}
                                </button>
                            );
                        })}
                        {canCreate && !showCreateFooter ? (
                            <button
                                id={`${listboxId}-option-${createOptionIndex}`}
                                type="button"
                                role="option"
                                aria-selected={false}
                                className={cn(
                                    'flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-red-700 dark:text-red-300',
                                    highlightedIndex === createOptionIndex &&
                                        'bg-red-50 dark:bg-red-950/40',
                                )}
                                onMouseEnter={() =>
                                    setHighlightedIndex(createOptionIndex)
                                }
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => askToCreate(normalizedQuery)}
                            >
                                <PlusIcon className="size-4 shrink-0" />
                                Create “{normalizedQuery}”
                            </button>
                        ) : null}
                        {filtered.length === 0 && !canCreate ? (
                            <p className="px-3 py-2 text-sm text-muted-foreground">
                                {hasTyped && exactMatchAlreadyAdded
                                    ? 'This item is already added.'
                                    : 'No matches found.'}
                            </p>
                        ) : null}
                        {showCreateFooter && allowCreate && (createRoute || onCreateName) ? (
                            <div className="sticky bottom-0 -mb-1 border-t border-border bg-background p-1">
                                <button
                                    id={
                                        canCreate
                                            ? `${listboxId}-option-${createOptionIndex}`
                                            : undefined
                                    }
                                    type="button"
                                    role={canCreate ? 'option' : undefined}
                                    aria-selected={
                                        canCreate ? false : undefined
                                    }
                                    className={cn(
                                        'flex w-full items-center gap-2 rounded-sm px-2 py-2 text-left text-sm font-medium text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950/40',
                                        canCreate &&
                                            highlightedIndex ===
                                                createOptionIndex &&
                                            'bg-red-50 dark:bg-red-950/40',
                                    )}
                                    onMouseEnter={() => {
                                        if (canCreate) {
                                            setHighlightedIndex(
                                                createOptionIndex,
                                            );
                                        }
                                    }}
                                    onMouseDown={(event) =>
                                        event.preventDefault()
                                    }
                                    onClick={() => {
                                        if (canCreate) {
                                            askToCreate(normalizedQuery);
                                            return;
                                        }

                                        setIsCreatePrompt(true);
                                        setQuery('');
                                        setHasTyped(true);
                                        inputRef.current?.focus();
                                    }}
                                >
                                    <PlusIcon className="size-4 shrink-0" />
                                    <span className="min-w-0 truncate">
                                        {canCreate
                                            ? `Add “${normalizedQuery}”`
                                            : isCreatePrompt
                                              ? `Type the new ${entityLabel} above`
                                              : `Add new ${entityLabel}`}
                                    </span>
                                </button>
                            </div>
                        ) : null}
                    </div>
                    </>,
                    document.body,
                )}
            {hint ? (
                <p className="text-sm text-muted-foreground">{hint}</p>
            ) : null}
            <InputError
                fieldId={id}
                message={
                    error ||
                    (hasTyped && exactMatchAlreadyAdded
                        ? 'This item is already added.'
                        : undefined)
                }
            />
            {canCreate &&
            !popup &&
            !showCreateFooter &&
            !compact &&
            !isDialogOpen &&
            filtered.length === 0 ? (
                <button
                    type="button"
                    className="inline-flex w-fit items-center gap-2 text-sm font-medium text-emerald-700 dark:text-emerald-300"
                    onClick={() => askToCreate(normalizedQuery)}
                >
                    <PlusIcon className="size-4" />
                    Create “{normalizedQuery}”?
                </button>
            ) : null}

            <AlertDialog
                open={isDialogOpen}
                onOpenChange={(open) => {
                    if (isSaving) {
                        return;
                    }

                    setIsDialogOpen(open);

                    if (!open) {
                        setPendingName('');
                        setPendingRate('');
                        setDescription('');
                        setQuery(selectedName);
                    }
                }}
            >
                <AlertDialogContent className="max-w-xs bg-popover p-4 text-popover-foreground sm:max-w-sm sm:p-4">
                    <AlertDialogHeader>
                        <AlertDialogMedia>
                            <CircleFadingPlusIcon />
                        </AlertDialogMedia>
                        <AlertDialogTitle>
                            {savedUnder
                                ? `Add this ${entityLabel}?`
                                : `Create this ${entityLabel}?`}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {savedUnder
                                ? `“${pendingName}” will be added under ${savedUnder}.`
                                : `“${pendingName}” is not in the list yet. Create it so it can be reused later?`}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    {withDescription ? (
                        <div className="flex flex-col gap-2">
                            <InputLabel
                                htmlFor={`${id}-description`}
                                value="Description"
                            />
                            <textarea
                                id={`${id}-description`}
                                value={description}
                                rows={3}
                                placeholder="Doors, parts, and work to include"
                                className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm text-foreground"
                                onChange={(event) =>
                                    setDescription(event.target.value)
                                }
                            />
                        </div>
                    ) : null}
                    {withRate ? (
                        <div className="flex flex-col gap-2">
                            <InputLabel
                                htmlFor={`${id}-rate`}
                                value="Tax percent"
                            />
                            <MaskedDecimalInput
                                id={`${id}-rate`}
                                suffix="%"
                                withThousands={false}
                                maxDecimals={3}
                                value={pendingRate}
                                className="h-11 w-full border-border bg-background text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                                placeholder="6.625"
                                onChange={setPendingRate}
                            />
                        </div>
                    ) : null}
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={isSaving}>
                            No, go back
                        </AlertDialogCancel>
                        {onUseWithoutSaving ? (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={isSaving || pendingName === ''}
                                onClick={() => {
                                    onUseWithoutSaving(pendingName);
                                    setQuery(pendingName);
                                    setHasTyped(false);
                                    setIsDialogOpen(false);
                                    setPendingName('');
                                }}
                            >
                                Use without saving
                            </Button>
                        ) : null}
                        <AlertDialogAction
                            disabled={
                                isSaving ||
                                pendingName === '' ||
                                (withRate && pendingRate === '')
                            }
                            onClick={(event) => {
                                event.preventDefault();
                                confirmCreate();
                            }}
                        >
                            {isSaving
                                ? 'Saving...'
                                : savedUnder
                                  ? `Yes, add ${entityLabel}`
                                  : `Yes, create ${entityLabel}`}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
