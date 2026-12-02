import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import { cn } from '@/lib/utils';
import { ChevronDownIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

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
    const rootRef = useRef<HTMLDivElement>(null);
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState('');
    const [added, setAdded] = useState<string[]>([]);
    const selected = normalize(value.trim());
    const choices = uniqueChoices(
        [...presets, ...saved, ...added, selected],
        normalize,
    );

    useEffect(() => {
        if (!open) {
            return;
        }

        const close = (event: PointerEvent) => {
            const target = event.target as Node | null;

            if (target && rootRef.current?.contains(target)) {
                return;
            }

            setOpen(false);
        };

        document.addEventListener('pointerdown', close);

        return () => {
            document.removeEventListener('pointerdown', close);
        };
    }, [open]);

    const choose = (choice: string) => {
        onChange(selected.toLowerCase() === choice.toLowerCase() ? '' : choice);
        setOpen(false);
    };

    const addChoice = () => {
        const next = normalize(draft.trim());

        if (next === '') {
            return;
        }

        setAdded((current) =>
            current.some((item) => item.toLowerCase() === next.toLowerCase())
                ? current
                : [...current, next],
        );
        onChange(next);
        setDraft('');
        setOpen(false);
    };

    return (
        <div ref={rootRef} className="relative flex flex-col gap-2">
            <InputLabel
                htmlFor={id}
                value={label}
                className="text-emerald-700 dark:text-emerald-300"
            />
            <button
                id={id}
                type="button"
                aria-haspopup="listbox"
                aria-expanded={open}
                onClick={() => setOpen((current) => !current)}
                className="flex h-11 items-center justify-between gap-2 rounded-md border border-border bg-background px-3 text-left text-sm text-foreground"
            >
                <span className={cn('truncate', selected === '' && 'text-muted-foreground')}>
                    {selected === '' ? placeholder : selected}
                </span>
                <ChevronDownIcon className="size-4 shrink-0 text-muted-foreground" />
            </button>
            {open ? (
                <div
                    role="listbox"
                    aria-label={label}
                    className="absolute top-full z-30 mt-1 w-full overflow-hidden rounded-md border border-border bg-background shadow-lg"
                >
                    <div className="max-h-52 overflow-auto py-1">
                        {choices.map((choice) => {
                            const isSelected =
                                selected.toLowerCase() === choice.toLowerCase();

                            return (
                                <button
                                    key={choice}
                                    type="button"
                                    role="option"
                                    aria-selected={isSelected}
                                    onClick={() => choose(choice)}
                                    className={cn(
                                        'flex w-full px-3 py-2 text-left text-sm',
                                        isSelected
                                            ? 'bg-emerald-600 text-white'
                                            : 'text-foreground hover:bg-emerald-50 dark:hover:bg-emerald-950/40',
                                    )}
                                >
                                    {choice}
                                </button>
                            );
                        })}
                    </div>
                    <div className="flex items-center gap-1.5 border-t border-border p-1.5">
                        <input
                            value={draft}
                            aria-label={`Add ${label}`}
                            placeholder="Add"
                            className="h-7 min-w-0 flex-1 rounded-md border border-border bg-background px-2 text-xs text-foreground placeholder:text-muted-foreground focus:border-ring focus:outline-none focus:ring-1 focus:ring-ring"
                            onChange={(event) =>
                                setDraft(normalize(event.target.value))
                            }
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    addChoice();
                                }

                                if (event.key === 'Escape') {
                                    event.preventDefault();
                                    setOpen(false);
                                }
                            }}
                        />
                        <button
                            type="button"
                            onClick={addChoice}
                            className="h-7 shrink-0 rounded-md border border-emerald-500 bg-background px-2 text-xs font-medium text-emerald-700 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950/40"
                        >
                            Add
                        </button>
                    </div>
                </div>
            ) : null}
            {hint ? (
                <p className="text-sm text-muted-foreground">{hint}</p>
            ) : null}
            <InputError message={error} />
        </div>
    );
}
