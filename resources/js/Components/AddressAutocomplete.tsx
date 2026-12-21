import TextInput from '@/Components/TextInput';
import { houseNumberFirst } from '@/lib/addressFormatting';
import { cn } from '@/lib/utils';
import { KeyboardEvent, useEffect, useId, useRef, useState } from 'react';

export type AddressSuggestion = {
    label: string;
    address_line1: string;
    city: string;
    state: string;
    postcode: string;
    country: string;
    lat: number | null;
    lon: number | null;
};

type AutofillTargets = {
    street?: string;
    city?: string;
    state?: string;
    postcode?: string;
    country?: string;
    lat?: string;
    lon?: string;
};

type AddressAutocompleteProps = {
    id: string;
    value: string;
    onChange: (value: string) => void;
    onSelect?: (suggestion: AddressSuggestion) => void;
    className?: string;
    placeholder?: string;
    disabled?: boolean;
    autoComplete?: string;
    maxLength?: number;
    autofill?: AutofillTargets;
    valueMode?: 'street' | 'label';
    'aria-invalid'?: boolean;
};

function fillTarget(id: string | undefined, value: string) {
    if (!id || value === '') {
        return;
    }

    const field = document.getElementById(id);

    if (!(field instanceof HTMLInputElement) && !(field instanceof HTMLTextAreaElement)) {
        return;
    }

    const prototype = field instanceof HTMLTextAreaElement
        ? HTMLTextAreaElement.prototype
        : HTMLInputElement.prototype;
    const setter = Object.getOwnPropertyDescriptor(prototype, 'value')?.set;
    setter?.call(field, value);
    field.dispatchEvent(new Event('input', { bubbles: true }));
    field.dispatchEvent(new Event('change', { bubbles: true }));
}

export default function AddressAutocomplete({
    id,
    value,
    onChange,
    onSelect,
    className,
    placeholder,
    disabled,
    autoComplete = 'street-address',
    maxLength = 255,
    autofill,
    valueMode = 'street',
    'aria-invalid': ariaInvalid,
}: AddressAutocompleteProps) {
    const listId = useId();
    const rootRef = useRef<HTMLDivElement | null>(null);
    const cacheRef = useRef<Map<string, AddressSuggestion[]>>(new Map());
    const skipSearchRef = useRef(false);
    const [open, setOpen] = useState(false);
    const [activeIndex, setActiveIndex] = useState(-1);
    const [items, setItems] = useState<AddressSuggestion[]>([]);
    const [searching, setSearching] = useState(false);

    useEffect(() => {
        const query = value.trim();
        const cacheKey = query.toLowerCase();

        if (skipSearchRef.current) {
            skipSearchRef.current = false;
            setSearching(false);
            return;
        }

        if (query.length < 3 || disabled) {
            setItems([]);
            setOpen(false);
            setSearching(false);
            return;
        }

        const cached = cacheRef.current.get(cacheKey);

        if (cached) {
            setItems(cached);
            setOpen(cached.length > 0);
            setActiveIndex(cached.length > 0 ? 0 : -1);
            setSearching(false);
            return;
        }

        const prefixHit = [...cacheRef.current.entries()]
            .filter(([key]) => cacheKey.startsWith(key) || key.startsWith(cacheKey))
            .sort((left, right) => right[0].length - left[0].length)[0];

        if (prefixHit) {
            const filtered = prefixHit[1].filter((item) => item.label.toLowerCase().includes(cacheKey) || item.address_line1.toLowerCase().includes(cacheKey));
            if (filtered.length > 0) {
                setItems(filtered);
                setOpen(true);
                setActiveIndex(0);
            }
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setSearching(true);

            try {
                const response = await fetch(`/api/address/autocomplete?${new URLSearchParams({ q: query })}`, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });

                if (!response.ok) {
                    setSearching(false);
                    return;
                }

                const payload = await response.json() as { items?: AddressSuggestion[] };
                const next = Array.isArray(payload.items) ? payload.items : [];
                cacheRef.current.set(cacheKey, next);
                setItems(next);
                setOpen(next.length > 0);
                setActiveIndex(next.length > 0 ? 0 : -1);
            } catch (error) {
                if (error instanceof DOMException && error.name === 'AbortError') {
                    return;
                }
            } finally {
                if (!controller.signal.aborted) {
                    setSearching(false);
                }
            }
        }, 120);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [disabled, value]);

    useEffect(() => {
        const close = (event: MouseEvent) => {
            if (!rootRef.current?.contains(event.target as Node)) {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', close);

        return () => document.removeEventListener('mousedown', close);
    }, []);

    const choose = (suggestion: AddressSuggestion) => {
        const street = houseNumberFirst(suggestion.address_line1 || suggestion.label);
        const selected = valueMode === 'label' ? suggestion.label : street;
        skipSearchRef.current = true;
        onChange(selected);
        onSelect?.(suggestion);
        fillTarget(autofill?.street, selected);
        fillTarget(autofill?.city, suggestion.city);
        fillTarget(autofill?.state, suggestion.state);
        fillTarget(autofill?.postcode, suggestion.postcode);
        fillTarget(autofill?.country, suggestion.country);
        fillTarget(autofill?.lat, suggestion.lat === null ? '' : String(suggestion.lat));
        fillTarget(autofill?.lon, suggestion.lon === null ? '' : String(suggestion.lon));
        setOpen(false);
        setItems([]);
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (!open || items.length === 0) {
            if (event.key === 'Escape') {
                setOpen(false);
            }
            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActiveIndex((current) => (current + 1) % items.length);
            return;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActiveIndex((current) => (current <= 0 ? items.length - 1 : current - 1));
            return;
        }

        if (event.key === 'Enter' && activeIndex >= 0) {
            event.preventDefault();
            choose(items[activeIndex]);
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            setOpen(false);
        }
    };

    return (
        <div ref={rootRef} className="relative">
            <TextInput
                id={id}
                value={value}
                className={className}
                placeholder={placeholder}
                disabled={disabled}
                maxLength={maxLength}
                autoComplete={autoComplete}
                role="combobox"
                aria-expanded={open}
                aria-controls={listId}
                aria-autocomplete="list"
                aria-invalid={ariaInvalid}
                data-autofill-street={autofill?.street}
                data-autofill-city={autofill?.city}
                data-autofill-state={autofill?.state}
                data-autofill-postcode={autofill?.postcode}
                data-autofill-country={autofill?.country}
                data-autofill-lat={autofill?.lat}
                data-autofill-lon={autofill?.lon}
                onChange={(event) => onChange(event.target.value)}
                onKeyDown={onKeyDown}
                onFocus={() => {
                    if (items.length > 0) {
                        setOpen(true);
                    }
                }}
            />
            {open || searching ? (
                <ul
                    id={listId}
                    role="listbox"
                    className="absolute z-30 mt-1 max-h-60 w-full overflow-auto rounded-md border border-border bg-background py-1 shadow-lg"
                >
                    {searching && items.length === 0 ? (
                        <li className="px-3 py-2 text-sm text-muted-foreground">Searching…</li>
                    ) : null}
                    {items.map((item, index) => (
                        <li key={`${item.label}-${index}`} role="option" aria-selected={index === activeIndex}>
                            <button
                                type="button"
                                className={cn(
                                    'block w-full px-3 py-2 text-left text-sm text-foreground hover:bg-muted',
                                    index === activeIndex && 'bg-muted',
                                )}
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => choose(item)}
                            >
                                {item.label}
                            </button>
                        </li>
                    ))}
                </ul>
            ) : null}
        </div>
    );
}
