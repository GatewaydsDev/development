import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { cn } from '@/lib/utils';
import { CheckIcon, ChevronDownIcon, PlusIcon } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';

export const stcRatingChoices = [
    'STC 30',
    'STC 35',
    'STC 40',
    'STC 45',
    'STC 50',
    'STC 55',
];

export const fireLabelChoices = [
    '20 min',
    '45 min',
    '60 min',
    '90 min',
    '180 min',
];

export const thicknessChoices = ['1 3/8"', '1 3/4"', '2"', '2 1/4"'];

type OneToOneSelectProps = {
    id: string;
    label: string;
    value: string;
    presets: string[];
    saved?: string[];
    placeholder: string;
    hint?: string;
    error?: string;
    normalize?: (value: string) => string;
    onChange: (value: string) => void;
};

function uniqueChoices(
    values: string[],
    normalize: (value: string) => string,
): string[] {
    const seen = new Set<string>();
    const choices: string[] = [];

    values.forEach((value) => {
        const name = normalize(value.trim());
        const key = name.toLowerCase();

        if (name === '' || seen.has(key)) {
            return;
        }

        seen.add(key);
        choices.push(name);
    });

    return choices;
}

export default function OneToOneSelect({
    id,
    label,
    value,
    presets,
    saved = [],
    placeholder,
    hint,
    error,
    normalize = (next) => next,
    onChange,
}: OneToOneSelectProps) {
    const listboxId = useId();
    const rootRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const selected = normalize(value.trim());
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState(selected);
    const [hasTyped, setHasTyped] = useState(false);
    const [added, setAdded] = useState<string[]>([]);
    const [highlighted, setHighlighted] = useState(0);
    const choices = uniqueChoices(
        [...presets, ...saved, ...added, selected],
        normalize,
    );
    const typed = normalize(query.trim());
    const filtering = hasTyped && typed !== '';
    const filtered = filtering
        ? choices.filter((choice) =>
              choice.toLowerCase().includes(typed.toLowerCase()),
          )
        : choices;
    const exactMatch = choices.find(
        (choice) => choice.toLowerCase() === typed.toLowerCase(),
    );
    const canAdd = filtering && exactMatch === undefined;
    const optionCount = filtered.length + (canAdd ? 1 : 0);

    useEffect(() => {
        setQuery(selected);
        setHasTyped(false);
    }, [selected]);

    useEffect(() => {
        setHighlighted(0);
    }, [typed, open]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const close = (event: PointerEvent) => {
            const target = event.target as Node | null;

            if (target && rootRef.current?.contains(target)) {
                return;
            }

            const match = choices.find(
                (choice) => choice.toLowerCase() === typed.toLowerCase(),
            );

            if (match) {
                onChange(match);
                setQuery(match);
            } else {
                setQuery(selected);
            }

            setHasTyped(false);
            setOpen(false);
        };

        document.addEventListener('pointerdown', close);

        return () => {
            document.removeEventListener('pointerdown', close);
        };
    }, [choices, onChange, open, selected, typed]);

    const choose = (choice: string) => {
        onChange(choice);
        setQuery(choice);
        setHasTyped(false);
        setOpen(false);
    };

    const addChoice = () => {
        if (!canAdd) {
            return;
        }

        setAdded((current) =>
            current.some((item) => item.toLowerCase() === typed.toLowerCase())
                ? current
                : [...current, typed],
        );
        onChange(typed);
        setQuery(typed);
        setHasTyped(false);
        setOpen(false);
    };

    const highlightOption = (index: number) => {
        if (optionCount === 0) {
            return;
        }

        const nextIndex = (index + optionCount) % optionCount;
        setHighlighted(nextIndex);
        document
            .getElementById(`${listboxId}-option-${nextIndex}`)
            ?.scrollIntoView({ block: 'nearest' });
    };

    const applyHighlighted = () => {
        if (canAdd && highlighted === filtered.length) {
            addChoice();
            return;
        }

        const choice = filtered[highlighted];

        if (choice) {
            choose(choice);
        }
    };

    return (
        <div ref={rootRef} className="relative flex flex-col gap-2">
            <InputLabel
                htmlFor={id}
                value={label}
                className="text-emerald-700 dark:text-emerald-300"
            />
            <div className="relative">
                <TextInput
                    ref={inputRef}
                    id={id}
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded={open}
                    aria-controls={listboxId}
                    value={query}
                    autoComplete="off"
                    placeholder={placeholder}
                    className="h-11 w-full border-border bg-background pr-10 text-sm text-foreground placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                    onFocus={() => {
                        setHasTyped(false);
                        setOpen(true);
                        window.requestAnimationFrame(() => {
                            inputRef.current?.select();
                        });
                    }}
                    onChange={(event) => {
                        const nextValue = normalize(event.target.value);

                        setQuery(nextValue);
                        setHasTyped(true);
                        setOpen(true);

                        if (nextValue.trim() === '') {
                            onChange('');
                        }
                    }}
                    onKeyDown={(event) => {
                        if (event.key === 'ArrowDown') {
                            event.preventDefault();
                            setOpen(true);
                            highlightOption(open ? highlighted + 1 : 0);
                            return;
                        }

                        if (event.key === 'ArrowUp') {
                            event.preventDefault();
                            setOpen(true);
                            highlightOption(highlighted - 1);
                            return;
                        }

                        if (event.key === 'Enter') {
                            event.preventDefault();

                            if (open && optionCount > 0) {
                                applyHighlighted();
                                return;
                            }

                            if (exactMatch) {
                                choose(exactMatch);
                                return;
                            }

                            addChoice();
                            return;
                        }

                        if (event.key === 'Escape') {
                            event.preventDefault();
                            setQuery(selected);
                            setHasTyped(false);
                            setOpen(false);
                        }
                    }}
                />
                <ChevronDownIcon
                    className={cn(
                        'pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground transition',
                        open && 'rotate-180',
                    )}
                    aria-hidden
                />
                {open ? (
                <div
                    id={listboxId}
                    role="listbox"
                    aria-label={label}
                    className="absolute top-full z-30 mt-1 max-h-60 w-full overflow-auto rounded-md border border-border bg-background py-1 shadow-lg"
                >
                    {filtered.map((choice, index) => {
                        const isSelected =
                            selected.toLowerCase() === choice.toLowerCase();

                        return (
                            <button
                                key={choice}
                                id={`${listboxId}-option-${index}`}
                                type="button"
                                role="option"
                                aria-selected={isSelected}
                                onMouseEnter={() => setHighlighted(index)}
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => choose(choice)}
                                className={cn(
                                    'flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm text-foreground',
                                    highlighted === index &&
                                        'bg-emerald-50 dark:bg-emerald-950/40',
                                )}
                            >
                                <span className="min-w-0 truncate">{choice}</span>
                                {isSelected ? (
                                    <CheckIcon className="size-4 shrink-0 text-emerald-700 dark:text-emerald-300" />
                                ) : null}
                            </button>
                        );
                    })}
                    {filtered.length === 0 && !canAdd ? (
                        <p className="px-3 py-2 text-sm text-muted-foreground">
                            No matches found.
                        </p>
                    ) : null}
                    {canAdd ? (
                        <button
                            id={`${listboxId}-option-${filtered.length}`}
                            type="button"
                            role="option"
                            aria-selected={false}
                            onMouseEnter={() => setHighlighted(filtered.length)}
                            onMouseDown={(event) => event.preventDefault()}
                            onClick={addChoice}
                            className={cn(
                                'flex w-full items-center gap-2 border-t border-border px-3 py-2 text-left text-sm text-red-700 dark:text-red-300',
                                highlighted === filtered.length &&
                                    'bg-red-50 dark:bg-red-950/40',
                            )}
                        >
                            <PlusIcon className="size-4 shrink-0" />
                            <span className="min-w-0 truncate">
                                Would you like to add: {typed}?
                            </span>
                        </button>
                    ) : null}
                </div>
                ) : null}
            </div>
            {hint ? (
                <p className="text-sm text-muted-foreground">{hint}</p>
            ) : null}
            <InputError message={error} />
        </div>
    );
}
