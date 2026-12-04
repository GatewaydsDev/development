import { Button } from '@/Components/ui/button';
import { cn } from '@/lib/utils';
import { useFabTools } from '@/lib/fabStack';
import { Link, router } from '@inertiajs/react';
import { CheckIcon, CircleHelpIcon, MenuIcon, PrinterIcon, SparklesIcon, XIcon } from 'lucide-react';
import { useEffect, useId, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

type FormActionFabProps = {
    cancelHref: string;
    onCancel?: () => void;
    saveLabel?: string;
    cancelLabel?: string;
    disabled?: boolean;
    form?: string;
    printHref?: string;
    onPrint?: () => void;
    printLabel?: string;
    showPrint?: boolean;
    attention?: boolean;
};

export default function FormActionFab({
    cancelHref,
    onCancel,
    saveLabel = 'Save',
    cancelLabel = 'Cancel',
    disabled = false,
    form,
    printHref,
    onPrint,
    printLabel = 'Print',
    showPrint = false,
    attention = false,
}: FormActionFabProps) {
    const [isOpen, setIsOpen] = useState(false);
    const rootRef = useRef<HTMLDivElement>(null);
    const slotRef = useRef<HTMLSpanElement>(null);
    const ownerFormRef = useRef<HTMLFormElement | null>(null);
    const generatedFormId = useId();
    const [ownerFormId, setOwnerFormId] = useState(form ?? '');

    useLayoutEffect(() => {
        if (form) {
            const named = document.getElementById(form);
            ownerFormRef.current = named instanceof HTMLFormElement ? named : null;
            setOwnerFormId(form);
            return;
        }

        const owner = slotRef.current?.closest('form');
        if (!owner) {
            return;
        }

        if (!owner.id) {
            owner.id = generatedFormId;
        }

        ownerFormRef.current = owner;
        setOwnerFormId(owner.id);
    }, [form, generatedFormId]);

    const [dirty, setDirty] = useState(false);

    // Any edit inside the owner form marks it unsaved until it is submitted.
    useEffect(() => {
        const owner = ownerFormRef.current;
        if (!owner) {
            return;
        }

        const markDirty = (event: Event) => {
            if ((event.target as HTMLElement | null)?.closest('[data-fab-ignore]')) {
                return;
            }
            setDirty(true);
        };
        const markClean = () => {
            setDirty(false);
            setIsOpen(false);
        };
        const removeError = router.on('error', () => setDirty(true));

        owner.addEventListener('input', markDirty);
        owner.addEventListener('change', markDirty);
        owner.addEventListener('submit', markClean);

        return () => {
            owner.removeEventListener('input', markDirty);
            owner.removeEventListener('change', markDirty);
            owner.removeEventListener('submit', markClean);
            removeError();
        };
    }, [ownerFormId]);

    const unsaved = attention || dirty;
    const hasPrint = showPrint || Boolean(printHref) || Boolean(onPrint);
    const tools = useFabTools();

    useEffect(() => {
        const count = Number(document.body.dataset.formActionFab || 0) + 1;
        document.body.dataset.formActionFab = String(count);

        return () => {
            const next = Number(document.body.dataset.formActionFab || 1) - 1;

            if (next <= 0) {
                delete document.body.dataset.formActionFab;
            } else {
                document.body.dataset.formActionFab = String(next);
            }
        };
    }, []);

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        const closeIfOutside = (event: Event) => {
            if (!rootRef.current?.contains(event.target as Node)) {
                setIsOpen(false);
            }
        };

        document.addEventListener('pointerdown', closeIfOutside);

        return () => {
            document.removeEventListener('pointerdown', closeIfOutside);
        };
    }, [isOpen]);

    const fab = (
        <div
            ref={rootRef}
            className="fixed bottom-[max(1rem,env(safe-area-inset-bottom))] right-[max(0.75rem,env(safe-area-inset-right))] z-[45] flex w-max flex-col items-center gap-1.5 overflow-visible sm:bottom-8 sm:right-5 sm:gap-2 landscape:bottom-3 landscape:right-3 landscape:gap-1"
        >
            <div
                className={cn(
                    'absolute bottom-full flex flex-col items-center gap-1.5 pb-2 sm:gap-2 sm:pb-3 landscape:gap-1 landscape:pb-1.5 transition-all duration-300 ease-out',
                    isOpen
                        ? 'translate-y-0 opacity-100'
                        : 'pointer-events-none translate-y-2 opacity-0',
                )}
            >
                <Button
                    type="submit"
                    form={ownerFormId || undefined}
                    disabled={disabled}
                    onClick={(event) => {
                        const owner = ownerFormRef.current;
                        if (!owner) {
                            return;
                        }

                        event.preventDefault();
                        owner.requestSubmit();
                    }}
                    className={cn(
                        'size-11 sm:size-13 landscape:size-10 rounded-full bg-emerald-600 text-white shadow-lg shadow-emerald-950/20 transition-all duration-300 ease-out hover:bg-emerald-700',
                        isOpen
                            ? hasPrint
                                ? 'scale-100 opacity-100 delay-150'
                                : 'scale-100 opacity-100 delay-75'
                            : 'scale-90 opacity-0 delay-0',
                    )}
                    aria-label={saveLabel}
                    title={saveLabel}
                >
                    <CheckIcon className="size-5 sm:size-6 landscape:size-4.5" />
                </Button>
                {hasPrint &&
                    (printHref ? (
                        onPrint ? (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onPrint}
                                className={cn(
                                    'size-11 sm:size-13 landscape:size-10 rounded-full border-sky-200 bg-background text-sky-700 shadow-lg transition-all duration-300 ease-out hover:bg-sky-50 dark:border-sky-900/70 dark:text-sky-300 dark:hover:bg-sky-950/30',
                                    isOpen
                                        ? 'scale-100 opacity-100 delay-75'
                                        : 'scale-90 opacity-0 delay-75',
                                )}
                                aria-label={printLabel}
                                title={printLabel}
                            >
                                <PrinterIcon className="size-5 sm:size-6 landscape:size-4.5" />
                            </Button>
                        ) : (
                            <Button
                                type="button"
                                variant="outline"
                                asChild
                                className={cn(
                                    'size-11 sm:size-13 landscape:size-10 rounded-full border-sky-200 bg-background text-sky-700 shadow-lg transition-all duration-300 ease-out hover:bg-sky-50 dark:border-sky-900/70 dark:text-sky-300 dark:hover:bg-sky-950/30',
                                    isOpen
                                        ? 'scale-100 opacity-100 delay-75'
                                        : 'scale-90 opacity-0 delay-75',
                                )}
                            >
                                <a
                                    href={printHref}
                                    target="_blank"
                                    rel="noreferrer"
                                    aria-label={printLabel}
                                    title={printLabel}
                                >
                                    <PrinterIcon className="size-5 sm:size-6 landscape:size-4.5" />
                                </a>
                            </Button>
                        )
                    ) : (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                if (onPrint) {
                                    onPrint();
                                } else {
                                    window.print();
                                }
                            }}
                            className={cn(
                                'size-11 sm:size-13 landscape:size-10 rounded-full border-sky-200 bg-background text-sky-700 shadow-lg transition-all duration-300 ease-out hover:bg-sky-50 dark:border-sky-900/70 dark:text-sky-300 dark:hover:bg-sky-950/30',
                                isOpen
                                    ? 'scale-100 opacity-100 delay-75'
                                    : 'scale-90 opacity-0 delay-75',
                            )}
                            aria-label={printLabel}
                            title={printLabel}
                            >
                                <PrinterIcon className="size-5 sm:size-6 landscape:size-4.5" />
                            </Button>
                    ))}
                {onCancel ? (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={onCancel}
                        className={cn(
                            'size-11 sm:size-13 landscape:size-10 rounded-full border-rose-200 bg-background text-rose-700 shadow-lg transition-all duration-300 ease-out hover:bg-rose-50 dark:border-rose-900/70 dark:text-rose-300 dark:hover:bg-rose-950/30',
                            isOpen
                                ? 'scale-100 opacity-100 delay-0'
                                : hasPrint
                                  ? 'scale-90 opacity-0 delay-150'
                                  : 'scale-90 opacity-0 delay-75',
                        )}
                        aria-label={cancelLabel}
                        title={cancelLabel}
                    >
                        <XIcon className="size-5 sm:size-6 landscape:size-4.5" />
                    </Button>
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        asChild
                        className={cn(
                            'size-11 sm:size-13 landscape:size-10 rounded-full border-rose-200 bg-background text-rose-700 shadow-lg transition-all duration-300 ease-out hover:bg-rose-50 dark:border-rose-900/70 dark:text-rose-300 dark:hover:bg-rose-950/30',
                            isOpen
                                ? 'scale-100 opacity-100 delay-0'
                                : hasPrint
                                  ? 'scale-90 opacity-0 delay-150'
                                  : 'scale-90 opacity-0 delay-75',
                        )}
                    >
                        <Link
                            href={cancelHref}
                            aria-label={cancelLabel}
                            title={cancelLabel}
                        >
                            <XIcon className="size-5 sm:size-6 landscape:size-4.5" />
                        </Link>
                    </Button>
                )}
                {tools.map((tool) => {
                    const Icon = tool.icon === 'ai' ? SparklesIcon : CircleHelpIcon;

                    return (
                        <Button
                            key={tool.id}
                            type="button"
                            variant="outline"
                            aria-label={tool.label}
                            title={tool.label}
                            onClick={() => {
                                setIsOpen(false);
                                tool.onOpen();
                            }}
                            className={cn(
                                'size-11 rounded-full bg-background shadow-lg transition-all duration-300 ease-out sm:size-13 landscape:size-10',
                                tool.icon === 'ai'
                                    ? 'border-primary/40 text-primary hover:bg-primary/10'
                                    : 'border-border text-foreground hover:bg-muted',
                                isOpen ? 'scale-100 opacity-100' : 'pointer-events-none scale-90 opacity-0',
                            )}
                        >
                            <Icon className="size-5 sm:size-6 landscape:size-4.5" />
                        </Button>
                    );
                })}
            </div>

            <span className="relative">
                <Button
                    type="button"
                    className={cn(
                        'size-14 sm:size-16 landscape:size-12 rounded-full bg-primary text-primary-foreground shadow-xl shadow-primary/20 transition hover:scale-105 hover:bg-primary/90',
                        unsaved && 'ring-2 ring-red-600 ring-offset-2',
                    )}
                    aria-expanded={isOpen}
                    aria-label={unsaved ? 'Toggle form actions. Changes are not saved.' : 'Toggle form actions'}
                    onClick={() => setIsOpen((current) => !current)}
                >
                    <MenuIcon
                        className={cn(
                            'size-6 sm:size-7 landscape:size-5 transition duration-200',
                            isOpen && 'rotate-45',
                        )}
                    />
                </Button>
                {unsaved ? <span className="unsaved-dot-blink pointer-events-none absolute -top-1.5 -right-1.5 size-3.5 rounded-full bg-red-600 ring-2 ring-background" /> : null}
            </span>
            <span className={cn(
                'w-max whitespace-nowrap rounded-full bg-background/90 px-3.5 py-1 text-[11px] sm:px-4 sm:text-xs font-semibold uppercase tracking-wide shadow-sm ring-1 backdrop-blur',
                unsaved ? 'text-red-700 ring-red-300 dark:text-red-300 dark:ring-red-500/60' : 'text-muted-foreground ring-border',
            )}>
                {unsaved ? 'Not saved' : 'Actions'}
            </span>
        </div>
    );

    return (
        <>
            <span ref={slotRef} hidden />
            {typeof document === 'undefined'
                ? fab
                : createPortal(fab, document.body)}
        </>
    );
}
