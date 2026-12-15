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
import {
    ArrowDownIcon,
    ArrowUpIcon,
    CornerDownLeftIcon,
    FileTextIcon,
    FolderKanbanIcon,
    GavelIcon,
    HistoryIcon,
    PackageIcon,
    PlusIcon,
    ReceiptIcon,
    RulerIcon,
    SearchIcon,
    SparklesIcon,
    TruckIcon,
    UsersIcon,
} from 'lucide-react';
import { KeyboardEvent as ReactKeyboardEvent, useEffect, useMemo, useRef, useState } from 'react';

type SearchResult = {
    title: string;
    detail: string;
    href: string;
};

type SearchGroup = {
    id: string;
    label: string;
    results: SearchResult[];
};

type PaletteItem = SearchResult & {
    group: string;
    keywords?: string;
};

type Guide = {
    available: boolean;
    answer: string | null;
    links: SearchResult[];
    message: string | null;
};

function wantsGuide(query: string): boolean {
    const term = query.trim();

    return term.length >= 3 && (/[?]/.test(term) || /\b(where|how|what|which|who|show|find|list|new|add|create|log|start|make|open)\b/i.test(term));
}

function commandScore(query: string, item: PaletteItem): number {
    const term = query.toLowerCase().trim();

    if (term.length < 2) {
        return 0;
    }

    const haystack = `${item.title} ${item.detail} ${item.keywords ?? ''}`.toLowerCase();

    if (haystack.includes(term)) {
        return item.title.toLowerCase().includes(term) ? 120 : 100;
    }

    const words = term.split(/\s+/).filter((word) => word.length > 1);

    if (words.length === 0 || !words.every((word) => haystack.includes(word))) {
        return 0;
    }

    return 70 + words.length;
}

const openQuickSearchEvent = 'gateway:open-quick-search';
const recentKey = 'gateway-quick-search-recent';

const groupIcons: Record<string, typeof SearchIcon> = {
    suppliers: TruckIcon,
    contacts: UsersIcon,
    expenses: ReceiptIcon,
    projects: FolderKanbanIcon,
    takeoffs: RulerIcon,
    quotations: FileTextIcon,
    supplier_quotations: FileTextIcon,
    products: PackageIcon,
    bids: GavelIcon,
    recent: HistoryIcon,
    shortcuts: CornerDownLeftIcon,
};

export function openQuickSearch() {
    window.dispatchEvent(new Event(openQuickSearchEvent));
}

function canSearch(can: PageProps['auth']['can'], id: string): boolean {
    if (id === 'expenses') {
        return Boolean(can.manageExpenses);
    }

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

function readRecent(): PaletteItem[] {
    try {
        const parsed = JSON.parse(window.localStorage.getItem(recentKey) || '[]') as PaletteItem[];

        return Array.isArray(parsed) ? parsed.filter((item) => item?.href && item?.title).slice(0, 6) : [];
    } catch {
        return [];
    }
}

function remember(item: PaletteItem) {
    const next = [item, ...readRecent().filter((saved) => saved.href !== item.href)].slice(0, 6);
    window.localStorage.setItem(recentKey, JSON.stringify(next));
}

export function QuickSearchButton({ compact = false }: { compact?: boolean }) {
    const { auth } = usePage<PageProps>().props;
    const modules = ['suppliers', 'contacts', 'expenses', 'projects', 'takeoffs', 'quotations', 'supplier_quotations', 'products', 'bids'];
    const available = modules.some((id) => canSearch(auth.can, id));

    if (!available) {
        return null;
    }

    if (compact) {
        return (
            <Button
                type="button"
                variant="outline"
                size="icon"
                className="size-11 lg:size-8"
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
            title="Search (⌘K)"
        >
            <SearchIcon data-icon="inline-start" />
            <span className="hidden xl:inline">Search</span>
            <kbd className="ml-1 hidden rounded border border-border bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground xl:inline">⌘K</kbd>
        </Button>
    );
}

export default function QuickSearch() {
    const { auth } = usePage<PageProps>().props;
    const available = useMemo(
        () => ['suppliers', 'contacts', 'expenses', 'projects', 'takeoffs', 'quotations', 'supplier_quotations', 'products', 'bids']
            .filter((id) => canSearch(auth.can, id)),
        [auth.can],
    );
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [groups, setGroups] = useState<SearchGroup[]>([]);
    const [status, setStatus] = useState<'idle' | 'loading' | 'ready'>('idle');
    const [active, setActive] = useState(0);
    const [recent, setRecent] = useState<PaletteItem[]>([]);
    const [guide, setGuide] = useState<Guide | null>(null);
    const [guideStatus, setGuideStatus] = useState<'idle' | 'loading' | 'ready'>('idle');
    const inputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLDivElement>(null);

    const commands = useMemo(() => {
        const items: PaletteItem[] = [];
        const add = (item: PaletteItem) => items.push(item);

        if (auth.can.createProducts) {
            add({ title: 'Create Product', detail: 'Add a product to the catalog', href: route('admin.products.create'), group: 'actions', keywords: 'create new add product products catalog' });
        }

        if (auth.can.viewProducts) {
            add({ title: 'Go to Products', detail: 'Open the product catalog', href: route('admin.products.index'), group: 'shortcuts', keywords: 'go open to products product catalog list' });
        }

        if (auth.can.createQuotations) {
            add({ title: 'Create Quote', detail: 'Start a new quotation', href: route('admin.quotations.create'), group: 'actions', keywords: 'create new add quote quotes quotation quotations' });
        }

        if (auth.can.viewQuotations) {
            add({ title: 'Go to Quotes', detail: 'Open quotations', href: route('admin.quotations.index'), group: 'shortcuts', keywords: 'go open to quote quotes quotation quotations list' });
        }

        if (auth.can.manageExpenses) {
            add({ title: 'Add Expense', detail: 'Record a purchase', href: route('admin.expenses.create'), group: 'actions', keywords: 'create new add expense expenses ledger purchase' });
            add({ title: 'Go to Expenses', detail: 'Open the expense ledger', href: route('admin.expenses.index'), group: 'shortcuts', keywords: 'go open to expense expenses ledger list' });
        }

        if (auth.can.createProjects) {
            add({ title: 'Create Project', detail: 'Start a new project', href: route('admin.projects.create'), group: 'actions', keywords: 'create new add project projects' });
        }

        if (auth.can.viewProjects) {
            add({ title: 'Go to Projects', detail: 'Open the project list', href: route('admin.projects.index'), group: 'shortcuts', keywords: 'go open to project projects list' });
        }

        if (auth.can.createTakeoffs) {
            add({ title: 'Create Takeoff', detail: 'Start a new takeoff', href: route('admin.takeoffs.create'), group: 'actions', keywords: 'create new add takeoff takeoffs' });
        }

        if (auth.can.viewTakeoffs) {
            add({ title: 'Go to Takeoffs', detail: 'Open takeoffs', href: route('admin.takeoffs.index'), group: 'shortcuts', keywords: 'go open to takeoff takeoffs list' });
        }

        if (auth.can.createBids) {
            add({ title: 'Create Bid', detail: 'Start a new bid', href: route('admin.bids.create'), group: 'actions', keywords: 'create new add bid bids' });
        }

        if (auth.can.viewBids) {
            add({ title: 'Go to Bids', detail: 'Open bids', href: route('admin.bids.index'), group: 'shortcuts', keywords: 'go open to bid bids list' });
        }

        if (auth.can.manageContactsDirectory) {
            add({ title: 'Create Contact', detail: 'Add a person to the directory', href: route('contact-directory.contacts.create'), group: 'actions', keywords: 'create new add contact contacts person directory' });
            add({ title: 'Add Supplier', detail: 'Create a supplier in the directory', href: route('contact-directory.contacts.create'), group: 'actions', keywords: 'create new add supplier suppliers vendor' });
        }

        if (auth.can.viewContactsDirectory) {
            add({ title: 'Go to Contacts', detail: 'Open contacts and suppliers', href: route('contact-directory.contacts.index'), group: 'shortcuts', keywords: 'go open to contact contacts supplier suppliers directory list' });
        }

        if (auth.can.createUsers) {
            add({ title: 'Add User', detail: 'Create an account in User Management', href: route('admin.users.create'), group: 'actions', keywords: 'new add create user users account management' });
        }

        if (auth.can.viewUsers) {
            add({ title: 'User Management', detail: 'Open users and accounts', href: route('admin.users.index'), group: 'shortcuts', keywords: 'go open to user users account management list' });
        }

        if (auth.can.viewOshaSections) {
            add({ title: 'Log Safety Meeting', detail: 'Start a daily OSHA meeting', href: route('admin.osha-meetings.create'), group: 'actions', keywords: 'new add create log safety meeting meetings osha daily' });
            add({ title: 'Daily OSHA Meetings', detail: 'Open safety meetings', href: route('admin.osha-meetings.index'), group: 'shortcuts', keywords: 'go open safety meeting meetings osha daily list' });
        }

        return items;
    }, [auth.can]);

    const shortcuts = useMemo(
        () => commands.filter((item) => item.group === 'shortcuts'),
        [commands],
    );
    const matchedCommands = useMemo(() => {
        const term = query.trim();
        const suggested = new Set((guide?.links ?? []).map((link) => `${link.href} ${link.title}`));

        return commands
            .map((item) => ({ item, score: commandScore(term, item) }))
            .filter((match) => match.score > 0)
            .filter((match) => guideStatus !== 'ready' || !suggested.has(`${match.item.href} ${match.item.title}`))
            .sort((left, right) => right.score - left.score || left.item.title.localeCompare(right.item.title))
            .map((match) => match.item);
    }, [commands, guide, guideStatus, query]);

    const searching = query.trim().length >= 2;
    const flat = useMemo(() => {
        if (!searching) {
            return [
                ...recent.map((item) => ({ ...item, group: 'recent' })),
                ...shortcuts,
            ];
        }

        const records = status === 'loading'
            ? []
            : groups.flatMap((group) => group.results.map((result) => ({ ...result, group: group.id })));
        const guideItems = (guide?.links ?? []).map((link) => ({ ...link, group: 'guide' }));

        return [...guideItems, ...matchedCommands, ...records];
    }, [groups, guide, matchedCommands, recent, searching, shortcuts, status]);

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            const key = event.key.toLowerCase();
            const command = (event.metaKey || event.ctrlKey) && key === 'k' && !event.shiftKey && !event.altKey;
            const shift = event.shiftKey && !event.metaKey && !event.ctrlKey && !event.altKey && key === 'k';

            if (!command && !shift) {
                return;
            }

            const target = event.target;
            const typing = target instanceof HTMLElement
                && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));

            if (shift && typing) {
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
            setQuery('');
            setGroups([]);
            setGuide(null);
            setGuideStatus('idle');
            setStatus('idle');
            setActive(0);

            return;
        }

        setRecent(readRecent());
        const frame = window.requestAnimationFrame(() => inputRef.current?.focus());

        return () => window.cancelAnimationFrame(frame);
    }, [open]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const term = query.trim();

        if (term.length < 2) {
            setGroups([]);
            setStatus('idle');
            setActive(0);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setStatus('loading');

            try {
                const response = await fetch(`${route('admin.quick-search')}?${new URLSearchParams({ q: term })}`, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: controller.signal,
                });

                if (!response.ok) {
                    setGroups([]);
                    setStatus('ready');

                    return;
                }

                const body = await response.json() as { groups?: SearchGroup[] };
                setGroups(body.groups ?? []);
                setActive(0);
                setStatus('ready');
            } catch (error) {
                if (error instanceof DOMException && error.name === 'AbortError') {
                    return;
                }

                setGroups([]);
                setStatus('ready');
            }
        }, 200);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [open, query]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const term = query.trim();
        const recordCount = groups.reduce((sum, group) => sum + group.results.length, 0);
        const ask = wantsGuide(term) || (status === 'ready' && recordCount === 0 && term.length >= 3);

        if (!ask) {
            setGuide(null);
            setGuideStatus('idle');

            return;
        }

        setGuide(null);
        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setGuideStatus('loading');

            try {
                const response = await fetch(`${route('admin.quick-search.guide')}?${new URLSearchParams({ q: term })}`, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: controller.signal,
                });

                if (!response.ok) {
                    setGuide(null);
                    setGuideStatus('ready');

                    return;
                }

                setGuide(await response.json() as Guide);
                setGuideStatus('ready');
            } catch (error) {
                if (error instanceof DOMException && error.name === 'AbortError') {
                    return;
                }

                setGuide(null);
                setGuideStatus('ready');
            }
        }, 200);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [open, query, status, groups]);

    useEffect(() => {
        const node = listRef.current?.querySelector<HTMLElement>('[data-active="true"]');
        node?.scrollIntoView({ block: 'nearest' });
    }, [active, flat.length, status]);

    if (available.length === 0) {
        return null;
    }

    const openItem = (item: PaletteItem) => {
        if (item.group !== 'shortcuts') {
            remember(item);
        }

        setOpen(false);
        router.visit(item.href);
    };

    const onKeyDown = (event: ReactKeyboardEvent) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive((current) => Math.min(current + 1, Math.max(flat.length - 1, 0)));
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((current) => Math.max(current - 1, 0));
        }

        if (event.key === 'Enter' && flat[active]) {
            event.preventDefault();
            openItem(flat[active]);
        }
    };

    let cursor = 0;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogContent
                showCloseButton={false}
                className="top-[14vh] max-w-2xl translate-y-0 gap-0 overflow-hidden rounded-2xl border border-border bg-popover p-0 text-popover-foreground shadow-[0_28px_80px_-20px_rgba(0,0,0,0.55)] sm:top-[16vh] sm:p-0"
                onKeyDown={onKeyDown}
            >
                <DialogHeader className="sr-only">
                    <DialogTitle>Search</DialogTitle>
                    <DialogDescription>Search suppliers, expenses, projects, contacts, and the rest of the workspace.</DialogDescription>
                </DialogHeader>
                <label className="flex items-center gap-3 border-b border-border/70 px-4">
                    <SearchIcon className="size-5 shrink-0 text-muted-foreground" />
                    <input
                        ref={inputRef}
                        value={query}
                        placeholder="Search a name, or type something like new user..."
                        className="h-14 w-full bg-transparent text-base text-foreground outline-none placeholder:text-muted-foreground"
                        onChange={(event) => setQuery(event.target.value)}
                        role="combobox"
                        aria-expanded={open}
                        aria-controls="quick-search-results"
                        aria-activedescendant={flat[active] ? `quick-search-option-${active}` : undefined}
                    />
                    <button
                        type="button"
                        className="rounded-md border border-border bg-muted px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-muted-foreground"
                        onClick={() => setOpen(false)}
                    >
                        ESC
                    </button>
                </label>
                <div
                    id="quick-search-results"
                    ref={listRef}
                    role="listbox"
                    aria-label="Search results"
                    className="max-h-[min(28rem,54vh)] overflow-y-auto p-2"
                >
                    {searching && (guideStatus === 'loading' || guide?.answer || (guide?.links.length ?? 0) > 0) ? (
                        <section className="mb-1 rounded-xl border border-border bg-muted/40 p-2">
                            <h3 className="flex items-center gap-1.5 px-2 pb-1 pt-1 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
                                <SparklesIcon className={`size-3.5 ${guideStatus === 'loading' ? 'animate-pulse' : ''}`} />
                                {guideStatus === 'loading' ? 'Thinking' : 'Suggested'}
                            </h3>
                            {guideStatus === 'loading' ? (
                                <div className="space-y-1.5 px-2 py-2" aria-hidden="true">
                                    <div className="h-3 w-4/5 animate-pulse rounded bg-muted" />
                                    <div className="h-3 w-2/3 animate-pulse rounded bg-muted" />
                                </div>
                            ) : (
                                <>
                                    {guide?.answer ? <p className="px-2 pb-1 text-sm leading-5 text-foreground">{guide.answer}</p> : null}
                                    {guide?.message ? <p className="px-2 pb-1 text-xs text-muted-foreground">{guide.message}</p> : null}
                                    {guide?.links.map((link) => {
                                        const index = cursor;
                                        cursor += 1;
                                        const selected = index === active;

                                        return (
                                            <button
                                                key={link.href + link.title}
                                                id={`quick-search-option-${index}`}
                                                type="button"
                                                role="option"
                                                aria-selected={selected}
                                                data-active={selected ? 'true' : 'false'}
                                                className={`flex w-full items-center gap-3 rounded-xl px-2 py-2 text-left ${selected ? 'bg-accent text-accent-foreground' : 'hover:bg-background'}`}
                                                onMouseEnter={() => setActive(index)}
                                                onClick={() => openItem({ ...link, group: 'guide' })}
                                            >
                                                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-background text-muted-foreground">
                                                    <SparklesIcon className="size-4" />
                                                </span>
                                                <span className="min-w-0">
                                                    <span className="block truncate text-sm font-medium">{link.title}</span>
                                                    {link.detail ? <span className="block truncate text-xs text-muted-foreground">{link.detail}</span> : null}
                                                </span>
                                            </button>
                                        );
                                    })}
                                </>
                            )}
                        </section>
                    ) : null}
                    {searching && matchedCommands.length > 0 ? (
                        <section className="mb-1">
                            <h3 className="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">Actions</h3>
                            {matchedCommands.map((item) => {
                                const index = cursor;
                                cursor += 1;
                                const selected = index === active;
                                const Icon = item.title.startsWith('Create') || item.title.startsWith('Add') ? PlusIcon : CornerDownLeftIcon;

                                return (
                                    <button
                                        key={item.href + item.title}
                                        id={`quick-search-option-${index}`}
                                        type="button"
                                        role="option"
                                        aria-selected={selected}
                                        data-active={selected ? 'true' : 'false'}
                                        className={`flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left ${selected ? 'bg-accent text-accent-foreground' : 'hover:bg-muted'}`}
                                        onMouseEnter={() => setActive(index)}
                                        onClick={() => openItem(item)}
                                    >
                                        <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                                            <Icon className="size-4" />
                                        </span>
                                        <span className="min-w-0">
                                            <span className="block truncate text-sm font-medium">{item.title}</span>
                                            <span className="block truncate text-xs text-muted-foreground">{item.detail}</span>
                                        </span>
                                    </button>
                                );
                            })}
                        </section>
                    ) : null}
                    {status === 'loading' ? (
                        <div className="space-y-2 px-2 py-2" aria-hidden="true">
                            {[0, 1, 2, 3].map((row) => (
                                <div key={row} className="flex items-center gap-3 rounded-xl px-2 py-2">
                                    <div className="size-8 animate-pulse rounded-lg bg-muted" />
                                    <div className="grid flex-1 gap-1.5">
                                        <div className="h-3 w-40 animate-pulse rounded bg-muted" />
                                        <div className="h-2.5 w-56 animate-pulse rounded bg-muted/80" />
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : null}
                    {status === 'ready' && guideStatus !== 'loading' && groups.length === 0 && matchedCommands.length === 0 && !(guide?.answer || (guide?.links.length ?? 0) > 0) ? (
                        <p className="px-3 py-8 text-center text-sm text-muted-foreground">
                            No matches for “{query.trim()}”.
                        </p>
                    ) : null}
                    {!searching && query.trim().length === 1 ? (
                        <p className="px-3 py-2 text-xs text-muted-foreground">Type one more letter to search every module.</p>
                    ) : null}
                    {status !== 'loading' && searching
                        ? groups.map((group) => {
                            const Icon = groupIcons[group.id] ?? SearchIcon;

                            return (
                                <section key={group.id} className="mb-1">
                                    <h3 className="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">{group.label}</h3>
                                    {group.results.map((result) => {
                                        const index = cursor;
                                        cursor += 1;
                                        const selected = index === active;

                                        return (
                                            <button
                                                key={`${result.href}-${index}`}
                                                id={`quick-search-option-${index}`}
                                                type="button"
                                                role="option"
                                                aria-selected={selected}
                                                data-active={selected ? 'true' : 'false'}
                                                className={`flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left ${selected ? 'bg-accent text-accent-foreground' : 'hover:bg-muted'}`}
                                                onMouseEnter={() => setActive(index)}
                                                onClick={() => openItem({ ...result, group: group.id })}
                                            >
                                                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                                                    <Icon className="size-4" />
                                                </span>
                                                <span className="min-w-0">
                                                    <span className="block truncate text-sm font-medium">{result.title}</span>
                                                    {result.detail ? <span className="block truncate text-xs text-muted-foreground">{result.detail}</span> : null}
                                                </span>
                                            </button>
                                        );
                                    })}
                                </section>
                            );
                        })
                        : null}
                    {status !== 'loading' && !searching && recent.length > 0 ? (
                        <section className="mb-1">
                            <h3 className="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">Recent</h3>
                            {recent.map((item, index) => {
                                const Icon = groupIcons[item.group] ?? HistoryIcon;
                                const selected = index === active;

                                return (
                                    <button
                                        key={item.href}
                                        id={`quick-search-option-${index}`}
                                        type="button"
                                        role="option"
                                        aria-selected={selected}
                                        data-active={selected ? 'true' : 'false'}
                                        className={`flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left ${selected ? 'bg-accent text-accent-foreground' : 'hover:bg-muted'}`}
                                        onMouseEnter={() => setActive(index)}
                                        onClick={() => openItem(item)}
                                    >
                                        <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                                            <Icon className="size-4" />
                                        </span>
                                        <span className="min-w-0">
                                            <span className="block truncate text-sm font-medium">{item.title}</span>
                                            {item.detail ? <span className="block truncate text-xs text-muted-foreground">{item.detail}</span> : null}
                                        </span>
                                    </button>
                                );
                            })}
                        </section>
                    ) : null}
                    {status !== 'loading' && !searching ? (
                        <section>
                            <h3 className="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">Shortcuts</h3>
                            {shortcuts.map((item, index) => {
                                const option = recent.length + index;
                                const selected = option === active;

                                return (
                                    <button
                                        key={item.href}
                                        id={`quick-search-option-${option}`}
                                        type="button"
                                        role="option"
                                        aria-selected={selected}
                                        data-active={selected ? 'true' : 'false'}
                                        className={`flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left ${selected ? 'bg-accent text-accent-foreground' : 'hover:bg-muted'}`}
                                        onMouseEnter={() => setActive(option)}
                                        onClick={() => openItem(item)}
                                    >
                                        <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                                            <CornerDownLeftIcon className="size-4" />
                                        </span>
                                        <span className="min-w-0">
                                            <span className="block truncate text-sm font-medium">{item.title}</span>
                                            <span className="block truncate text-xs text-muted-foreground">{item.detail}</span>
                                        </span>
                                    </button>
                                );
                            })}
                        </section>
                    ) : null}
                </div>
                <footer className="flex items-center gap-4 border-t border-border/70 px-4 py-2 text-[11px] text-muted-foreground">
                    <span className="inline-flex items-center gap-1"><ArrowUpIcon className="size-3" /><ArrowDownIcon className="size-3" /> navigate</span>
                    <span className="inline-flex items-center gap-1"><CornerDownLeftIcon className="size-3" /> open</span>
                    <span>esc close</span>
                    <span className="ml-auto hidden sm:inline">⌘K / Ctrl+K or Shift+K</span>
                </footer>
            </DialogContent>
        </Dialog>
    );
}
