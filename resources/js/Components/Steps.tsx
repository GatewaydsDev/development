import { Button } from '@/Components/ui/button';
import { Progress } from '@/Components/ui/progress';
import { cn } from '@/lib/utils';
import { CheckIcon } from 'lucide-react';
import { KeyboardEvent, ReactNode, useCallback, useEffect, useRef, useState } from 'react';

export type StepsItem = {
    id: string;
    label: string;
    description?: string;
    content: ReactNode;
    disabled?: boolean;
    onBeforeNext?: () => boolean | Promise<boolean>;
};

export type StepsProps = {
    steps: StepsItem[];
    value?: string;
    defaultValue?: string;
    onValueChange?: (stepId: string) => void;
    onFinish?: () => void | Promise<void>;
    allowTabNavigation?: boolean;
    linear?: boolean;
    showProgress?: boolean;
    backLabel?: string;
    nextLabel?: string;
    finishLabel?: string;
    busyLabel?: string;
    className?: string;
};

export default function Steps({
    steps,
    value,
    defaultValue,
    onValueChange,
    onFinish,
    allowTabNavigation = true,
    linear = true,
    showProgress = true,
    backLabel = 'Back',
    nextLabel = 'Next',
    finishLabel = 'Finish',
    busyLabel = 'Working…',
    className,
}: StepsProps) {
    const initialId = value ?? defaultValue ?? steps[0]?.id ?? '';
    const [internalId, setInternalId] = useState(initialId);
    const [maxReachedIndex, setMaxReachedIndex] = useState(() => Math.max(0, steps.findIndex((step) => step.id === initialId)));
    const [completedIds, setCompletedIds] = useState<Set<string>>(() => new Set());
    const [busy, setBusy] = useState(false);
    const tabRefs = useRef<(HTMLButtonElement | null)[]>([]);

    const activeId = value ?? internalId;
    const activeIndex = Math.max(0, steps.findIndex((step) => step.id === activeId));
    const activeStep = steps[activeIndex];
    const isFirst = activeIndex === 0;
    const isLast = activeIndex === steps.length - 1;
    const progressValue = steps.length > 1 ? Math.round((activeIndex / (steps.length - 1)) * 100) : 100;

    useEffect(() => {
        if (activeIndex >= 0) {
            setMaxReachedIndex((current) => Math.max(current, activeIndex));
        }
    }, [activeIndex]);

    const isStepLocked = useCallback(
        (index: number) => {
            const step = steps[index];

            if (!step) {
                return true;
            }

            return Boolean(step.disabled || (linear && index > maxReachedIndex));
        },
        [linear, maxReachedIndex, steps],
    );

    const canSelectStep = useCallback(
        (index: number) => allowTabNavigation && !isStepLocked(index),
        [allowTabNavigation, isStepLocked],
    );

    const setActiveStep = useCallback(
        (nextId: string, nextIndex: number) => {
            if (value === undefined) {
                setInternalId(nextId);
            }

            setMaxReachedIndex((current) => Math.max(current, nextIndex));
            onValueChange?.(nextId);
        },
        [onValueChange, value],
    );

    const focusAndSelectTab = useCallback(
        (targetIndex: number) => {
            const target = steps[targetIndex];

            if (!target) {
                return;
            }

            setActiveStep(target.id, targetIndex);
            requestAnimationFrame(() => {
                tabRefs.current[targetIndex]?.focus();
            });
        },
        [setActiveStep, steps],
    );

    const passCurrentStep = async () => {
        if (!activeStep?.onBeforeNext) {
            return true;
        }

        return activeStep.onBeforeNext();
    };

    const goToStep = async (targetIndex: number) => {
        if (busy || targetIndex === activeIndex || !canSelectStep(targetIndex)) {
            return;
        }

        if (targetIndex > activeIndex) {
            setBusy(true);

            try {
                const ok = await passCurrentStep();

                if (!ok) {
                    return;
                }

                if (activeStep) {
                    setCompletedIds((current) => new Set(current).add(activeStep.id));
                }
            } finally {
                setBusy(false);
            }
        }

        focusAndSelectTab(targetIndex);
    };

    const handleTabKeyDown = (event: KeyboardEvent<HTMLButtonElement>, currentIndex: number) => {
        if (busy || !allowTabNavigation) {
            return;
        }

        const enabledIndices = steps.map((_, index) => index).filter((index) => canSelectStep(index));

        if (enabledIndices.length === 0) {
            return;
        }

        const position = enabledIndices.indexOf(currentIndex);
        let targetIndex: number | undefined;

        switch (event.key) {
            case 'ArrowRight': {
                event.preventDefault();
                const nextPosition = position === -1 ? 0 : (position + 1) % enabledIndices.length;
                targetIndex = enabledIndices[nextPosition];
                break;
            }
            case 'ArrowLeft': {
                event.preventDefault();
                const previousPosition = position === -1
                    ? enabledIndices.length - 1
                    : (position - 1 + enabledIndices.length) % enabledIndices.length;
                targetIndex = enabledIndices[previousPosition];
                break;
            }
            case 'Home':
                event.preventDefault();
                targetIndex = enabledIndices[0];
                break;
            case 'End':
                event.preventDefault();
                targetIndex = enabledIndices[enabledIndices.length - 1];
                break;
            default:
                return;
        }

        if (targetIndex === undefined || targetIndex === currentIndex) {
            return;
        }

        void goToStep(targetIndex);
    };

    const handleBack = () => {
        if (isFirst || busy) {
            return;
        }

        const previousIndex = activeIndex - 1;
        setActiveStep(steps[previousIndex].id, previousIndex);
    };

    const handleNext = async () => {
        if (!activeStep || busy) {
            return;
        }

        setBusy(true);

        try {
            const ok = await passCurrentStep();

            if (!ok) {
                return;
            }

            setCompletedIds((current) => new Set(current).add(activeStep.id));

            if (isLast) {
                await onFinish?.();
                return;
            }

            const nextIndex = activeIndex + 1;
            setActiveStep(steps[nextIndex].id, nextIndex);
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className={cn('flex w-full flex-col gap-4', className)}>
            {showProgress ? (
                <div className="flex flex-col gap-1.5">
                    <div className="flex items-center justify-between text-xs text-muted-foreground">
                        <span>
                            Step {activeIndex + 1} of {steps.length}
                        </span>
                        <span>{progressValue}%</span>
                    </div>
                    <Progress value={progressValue} />
                </div>
            ) : null}

            <div
                role="tablist"
                aria-label="Steps"
                className="flex w-full gap-1.5 overflow-x-auto rounded-lg border bg-muted/40 p-1"
            >
                {steps.map((step, index) => {
                    const isActive = index === activeIndex;
                    const isCompleted = completedIds.has(step.id) && !isActive;
                    const locked = isStepLocked(index);
                    const selectable = canSelectStep(index);

                    return (
                        <button
                            key={step.id}
                            ref={(element) => {
                                tabRefs.current[index] = element;
                            }}
                            type="button"
                            role="tab"
                            tabIndex={isActive ? 0 : -1}
                            aria-selected={isActive}
                            aria-current={isActive ? 'step' : undefined}
                            disabled={!selectable && !isActive}
                            onKeyDown={(event) => handleTabKeyDown(event, index)}
                            onClick={() => {
                                void goToStep(index);
                            }}
                            className={cn(
                                'flex min-w-0 flex-1 items-center gap-2 rounded-md px-3 py-2 text-left text-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:text-sm',
                                isActive
                                    ? 'bg-background font-medium text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                                locked && 'cursor-not-allowed opacity-50',
                            )}
                        >
                            <span
                                className={cn(
                                    'flex size-5 shrink-0 items-center justify-center rounded-full border text-[11px] font-medium',
                                    isActive
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : isCompleted
                                            ? 'border-primary/40 bg-primary/10 text-primary'
                                            : 'border-muted-foreground/30',
                                )}
                            >
                                {isCompleted ? <CheckIcon data-icon="inline-start" /> : index + 1}
                            </span>
                            <span className="truncate">{step.label}</span>
                        </button>
                    );
                })}
            </div>

            {activeStep ? (
                <section role="tabpanel" aria-label={activeStep.label} className="rounded-lg border p-4">
                    {activeStep.description ? (
                        <p className="mb-3 text-sm text-muted-foreground">{activeStep.description}</p>
                    ) : null}
                    {activeStep.content}
                </section>
            ) : null}

            <div className="flex items-center justify-between">
                <Button type="button" variant="outline" onClick={handleBack} disabled={isFirst || busy}>
                    {backLabel}
                </Button>
                <Button type="button" onClick={() => void handleNext()} disabled={busy}>
                    {busy ? busyLabel : isLast ? finishLabel : nextLabel}
                </Button>
            </div>
        </div>
    );
}
