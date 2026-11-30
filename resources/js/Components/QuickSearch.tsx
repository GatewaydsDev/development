import { Button } from '@/Components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { PageProps } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { SearchIcon } from 'lucide-react';
import { KeyboardEvent, useEffect, useMemo, useRef, useState } from 'react';

type SearchType = {
    id: string;
    label: string;
};

type SearchResult = {
    title: string;
    detail: string;
    href: string;
};

const openQuickSearchEvent = 'gateway:open-quick-search';

export function openQuickSearch() {
    window.dispatchEvent(new Event(openQuickSearchEvent));
}

const types: SearchType[] = [
    { id: 'suppliers', label: 'Suppliers' },
    { id: 'contacts', label: 'Contacts' },
    { id: 'projects', label: 'Projects' },
    { id: 'takeoffs', label: 'Takeoffs' },
    { id: 'quotations', label: 'Quotes' },
    { id: 'supplier_quotations', label: 'Supplier quotes' },
    { id: 'products', label: 'Products' },
    { id: 'bids', label: 'Bids' },
];

function canSearch(can: PageProps['auth']['can'], id: string): boolean {
    if (id === 'suppliers' || id === 'contacts') {
        return can.viewContactsDirectory;
    }

    if (id === 'projects') {
        return can.viewProjects;
    }

    if (id === 'takeoffs') {
        return can.viewTakeoffs;
    }

    if (id === 'quotations') {
        return can.viewQuotations;
    }

    if (id === 'supplier_quotations') {
        return Boolean(can.viewTakeoffPricing);
    }

    if (id === 'products') {
        return can.viewProducts;
    }

    return can.viewBids;
}

export function QuickSearchButton({ compact = false }: { compact?: boolean }) {
    const { auth } = usePage<PageProps>().props;
    const available = types.some((item) => canSearch(auth.can, item.id));

    if (!available) {
        return null;
    }

    if (compact) {
        return (
            <Button
                type="button"
                variant="outline"
                size="icon"
                onClick={openQuickSearch}
                aria-label="Search records"
                title="Search"
            >
                <SearchIcon />
            </Button>
        );
    }

    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={openQuickSearch}
            aria-label="Search records"
            title="Search (Shift+K)"
        >
            <SearchIcon data-icon="inline-start" />
            <span className="hidden xl:inline">Search</span>
        </Button>
    );
}

export default function QuickSearch() {
    const { auth } = usePage<PageProps>().props;
    const available = useMemo(
        () => types.filter((item) => canSearch(auth.can, item.id)),
        [auth.can],
    );
    const [open, setOpen] = useState(false);
    const [type, setType] = useState(available[0]?.id ?? 'suppliers');
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<SearchResult[]>([]);
    const [status, setStatus] = useState<'idle' | 'loading' | 'ready'>('idle');
    const [active, setActive] = useState(0);
    const inputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (!available.some((item) => item.id === type)) {
            setType(available[0]?.id ?? 'suppliers');
        }
    }, [available, type]);

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (!event.shiftKey || event.metaKey || event.ctrlKey || event.altKey || event.key.toLowerCase() !== 'k') {
                return;
            }

            const target = event.target;

            if (
                target instanceof HTMLElement
                && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))
            ) {
                return;
            }

            event.preventDefault();
            setOpen((current) => !current);
        };

        const onOpen = () => setOpen(true);

        window.addEventListener('keydown', onKeyDown);
        window.addEventListener(openQuickSearchEvent, onOpen);

        return () => {
            window.removeEventListener('keydown', onKeyDown);
            window.removeEventListener(openQuickSearchEvent, onOpen);
        };
    }, []);

    useEffect(() => {
        if (!open) {
            return;
        }

        const frame = window.requestAnimationFrame(() => inputRef.current?.focus());

        return () => window.cancelAnimationFrame(frame);
    }, [open, type]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const term = query.trim();

        if (term.length < 2) {
            setResults([]);
            setStatus('idle');
            setActive(0);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setStatus('loading');

            try {
                const response = await fetch(`${route('admin.quick-search')}?${new URLSearchParams({ type, q: term })}`, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: controller.signal,
                });

                if (!response.ok) {
                    setResults([]);
                    setStatus('ready');

                    return;
                }

                const body = await response.json() as { results?: SearchResult[] };
                setResults(body.results ?? []);
                setActive(0);
                setStatus('ready');
            } catch (error) {
                if (error instanceof DOMException && error.name === 'AbortError') {
                    return;
                }

                setResults([]);
                setStatus('ready');
            }
        }, 200);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [open, query, type]);

    if (available.length === 0) {
        return null;
    }

    const openResult = (result: SearchResult) => {
        setOpen(false);
        router.visit(result.href);
    };

    const onSearchKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (!('key' in event)) {
            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive((current) => Math.min(current + 1, Math.max(results.length - 1, 0)));
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((current) => Math.max(current - 1, 0));
        }

        if (event.key === 'Enter' && results[active]) {
            event.preventDefault();
            openResult(results[active]);
        }
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-w-xl gap-3 p-4 sm:p-5">
                    <DialogHeader className="pr-10">
                        <DialogTitle>Search</DialogTitle>
                        <DialogDescription>Choose a record type, then search. Shift+K opens this from any page.</DialogDescription>
                    </DialogHeader>
                    <label className="text-sm">
                        Looking for
                        <select
                            className="mt-1 h-11 w-full rounded-md border border-border bg-background px-3 text-sm"
                            value={type}
                            onChange={(event) => setType(event.target.value)}
                        >
                            {available.map((item) => (
                                <option key={item.id} value={item.id}>{item.label}</option>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm">
                        Search
                        <input
                            ref={inputRef}
                            className="mt-1 h-11 w-full rounded-md border border-border bg-background px-3 text-sm"
                            value={query}
                            placeholder={type === 'suppliers' ? 'Supplier name, phone, or email' : 'Name or number'}
                            onChange={(event) => setQuery(event.target.value)}
                            onKeyDown={onSearchKeyDown}
                        />
                    </label>
                    <div className="max-h-80 overflow-y-auto" role="listbox" aria-label="Search results">
                        {status === 'loading' ? <p className="px-1 py-3 text-sm text-muted-foreground">Searching…</p> : null}
                        {status === 'idle' ? <p className="px-1 py-3 text-sm text-muted-foreground">Type at least two letters.</p> : null}
                        {status === 'ready' && results.length === 0 ? <p className="px-1 py-3 text-sm text-muted-foreground">No matches.</p> : null}
                        {results.map((result, index) => (
                            <button
                                key={`${result.href}-${index}`}
                                type="button"
                                role="option"
                                aria-selected={index === active}
                                className={`flex w-full flex-col rounded-md px-3 py-2 text-left ${index === active ? 'bg-emerald-50 dark:bg-emerald-950/40' : 'hover:bg-muted'}`}
                                onMouseEnter={() => setActive(index)}
                                onClick={() => openResult(result)}
                            >
                                <span className="text-sm font-medium">{result.title}</span>
                                {result.detail ? <span className="text-xs text-muted-foreground">{result.detail}</span> : null}
                            </button>
                        ))}
                    </div>
                </DialogContent>
        </Dialog>
    );
}
