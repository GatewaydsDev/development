import { cn } from '@/lib/utils';
import { CheckIcon, ChevronDownIcon } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

export type MenuSelectOption = {
    value: string;
    label: string;
};

type MenuSelectProps = {
    id?: string;
    value: string;
    onChange: (value: string) => void;
    options: MenuSelectOption[];
    placeholder?: string;
    className?: string;
};

export default function MenuSelect({ id, value, onChange, options, placeholder, className }: MenuSelectProps) {
    const generatedId = useId();
    const buttonId = id ?? generatedId;
    const listId = `${buttonId}-list`;
    const rootRef = useRef<HTMLDivElement>(null);
    const listRef = useRef<HTMLDivElement>(null);
    const [open, setOpen] = useState(false);
    const [menuStyle, setMenuStyle] = useState<{ top: number; left: number; width: number }>({ top: 0, left: 0, width: 0 });
    const selected = options.find((option) => option.value === value);
    const label = selected?.label || placeholder || 'Select';

    const placeMenu = () => {
        const rect = rootRef.current?.getBoundingClientRect();

        if (!rect) {
            return;
        }

        setMenuStyle({
            top: rect.bottom + 4,
            left: rect.left,
            width: rect.width,
        });
    };

    useEffect(() => {
        if (!open) {
            return;
        }

        placeMenu();

        const closeIfOutside = (event: PointerEvent) => {
            const target = event.target as Node | null;

            if (target && (rootRef.current?.contains(target) || listRef.current?.contains(target))) {
                return;
            }

            setOpen(false);
        };

        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('pointerdown', closeIfOutside, true);
        document.addEventListener('keydown', closeOnEscape);
        window.addEventListener('resize', placeMenu);
        window.addEventListener('scroll', placeMenu, true);

        return () => {
            document.removeEventListener('pointerdown', closeIfOutside, true);
            document.removeEventListener('keydown', closeOnEscape);
            window.removeEventListener('resize', placeMenu);
            window.removeEventListener('scroll', placeMenu, true);
        };
    }, [open]);

    return (
        <div ref={rootRef} className="relative min-w-0">
            <button
                id={buttonId}
                type="button"
                aria-haspopup="listbox"
                aria-expanded={open}
                aria-controls={listId}
                className={cn(
                    'flex h-11 w-full items-center justify-between gap-2 rounded-md border border-input bg-background px-3 text-left text-sm',
                    !selected && placeholder ? 'text-muted-foreground' : 'text-foreground',
                    className,
                )}
                onClick={() => setOpen((current) => !current)}
            >
                <span className="min-w-0 truncate">{label}</span>
                <ChevronDownIcon className={cn('size-4 shrink-0 text-muted-foreground', open && 'rotate-180')} aria-hidden />
            </button>
            {open && typeof document !== 'undefined'
                ? createPortal(
                    <div
                        ref={listRef}
                        id={listId}
                        role="listbox"
                        data-menu-select=""
                        style={{ top: menuStyle.top, left: menuStyle.left, width: menuStyle.width }}
                        className="fixed z-[80] max-h-60 overflow-auto rounded-md border border-border bg-background py-1 shadow-lg"
                    >
                        {placeholder !== undefined ? (
                            <button
                                type="button"
                                role="option"
                                aria-selected={value === ''}
                                className="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-muted"
                                onClick={() => {
                                    onChange('');
                                    setOpen(false);
                                }}
                            >
                                <span className="text-muted-foreground">{placeholder}</span>
                                {value === '' ? <CheckIcon className="size-4 text-emerald-600" /> : null}
                            </button>
                        ) : null}
                        {options.map((option) => {
                            const active = option.value === value;

                            return (
                                <button
                                    key={option.value}
                                    type="button"
                                    role="option"
                                    aria-selected={active}
                                    className={cn('flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-muted', active && 'bg-muted')}
                                    onClick={() => {
                                        onChange(option.value);
                                        setOpen(false);
                                    }}
                                >
                                    <span className="min-w-0 truncate">{option.label}</span>
                                    {active ? <CheckIcon className="size-4 shrink-0 text-emerald-600" /> : null}
                                </button>
                            );
                        })}
                    </div>,
                    document.body,
                )
                : null}
        </div>
    );
}
