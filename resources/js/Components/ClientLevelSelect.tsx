import { clientLevelOrder } from '@/lib/clientLevels';
import { cn } from '@/lib/utils';
import { CheckIcon, ChevronDownIcon } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState, type CSSProperties } from 'react';
import { createPortal } from 'react-dom';

const choices = clientLevelOrder.map((level) => ({ name: level.name, nested: level.nested }));

type ClientLevelSelectProps = {
    id: string;
    value: string;
    onChange: (level: string) => void;
};

export default function ClientLevelSelect({ id, value, onChange }: ClientLevelSelectProps) {
    const [open, setOpen] = useState(false);
    const buttonRef = useRef<HTMLButtonElement>(null);
    const menuRef = useRef<HTMLDivElement>(null);
    const [menuStyle, setMenuStyle] = useState<CSSProperties>({});
    const selected = choices.find((level) => level.name === value) ?? choices[2];

    useLayoutEffect(() => {
        if (!open) {
            return;
        }

        const update = () => {
            const rect = buttonRef.current?.getBoundingClientRect();

            if (!rect) {
                return;
            }

            const below = window.innerHeight - rect.bottom - 8;
            const above = rect.top - 8;
            const openUp = below < 220 && above > below;

            setMenuStyle({
                position: 'fixed',
                left: rect.left,
                width: Math.max(rect.width, 280),
                zIndex: 100,
                ...(openUp
                    ? { bottom: window.innerHeight - rect.top + 4 }
                    : { top: rect.bottom + 4 }),
            });
        };

        update();
        window.addEventListener('resize', update);
        window.addEventListener('scroll', update, true);

        return () => {
            window.removeEventListener('resize', update);
            window.removeEventListener('scroll', update, true);
        };
    }, [open]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const close = (event: MouseEvent) => {
            const target = event.target as Node;

            if (!buttonRef.current?.contains(target) && !menuRef.current?.contains(target)) {
                setOpen(false);
            }
        };

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', onKey);
        };
    }, [open]);

    return (
        <div className="flex flex-col gap-1">
            <span id={`${id}-label`} className="text-xs font-medium text-muted-foreground">
                Level
            </span>
            <button
                ref={buttonRef}
                id={id}
                type="button"
                role="combobox"
                aria-expanded={open}
                aria-labelledby={`${id}-label`}
                onClick={() => setOpen((current) => !current)}
                className="flex h-10 w-full items-center justify-between gap-3 rounded-md border border-border bg-background px-3 text-left text-sm text-foreground"
            >
                <span className="flex min-w-0 items-center gap-2">
                    {selected.nested && (
                        <span className="truncate text-xs text-muted-foreground">Client</span>
                    )}
                    <span className="truncate font-medium">{selected.name}</span>
                </span>
                <ChevronDownIcon className={cn('size-4 shrink-0 text-muted-foreground transition', open && 'rotate-180')} />
            </button>
            {open &&
                createPortal(
                    <div
                        ref={menuRef}
                        role="listbox"
                        aria-labelledby={`${id}-label`}
                        style={menuStyle}
                        className="overflow-hidden rounded-lg border border-border bg-popover p-1 shadow-lg"
                    >
                        {choices.map((level) => {
                            const active = level.name === selected.name;

                            return (
                                <button
                                    key={level.name}
                                    type="button"
                                    role="option"
                                    aria-selected={active}
                                    onClick={() => {
                                        onChange(level.name);
                                        setOpen(false);
                                    }}
                                    className={cn(
                                        'relative flex w-full items-center gap-2 rounded-md py-2 text-left text-sm hover:bg-muted',
                                        level.nested ? 'pl-8 pr-3' : 'px-3',
                                        active ? 'bg-emerald-50 font-medium text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200' : 'text-foreground',
                                    )}
                                >
                                    {level.nested && (
                                        <>
                                            <span className="absolute left-4 top-0 h-1/2 w-px bg-emerald-600/70" />
                                            <span className="absolute left-4 top-1/2 h-px w-3 bg-emerald-600/70" />
                                        </>
                                    )}
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate">{level.name}</span>
                                        <span className="block text-xs text-muted-foreground">
                                            {level.nested ? 'Subcategory of Client' : 'Category'}
                                        </span>
                                    </span>
                                    {active && <CheckIcon className="size-4 shrink-0" />}
                                </button>
                            );
                        })}
                    </div>,
                    document.body,
                )}
        </div>
    );
}
