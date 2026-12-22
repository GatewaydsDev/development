import { Button } from '@/Components/ui/button';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import {
    ChevronLeftIcon,
    ChevronRightIcon,
    ChevronsLeftIcon,
    ChevronsRightIcon,
    type LucideIcon,
} from 'lucide-react';

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginator = {
    current_page: number;
    last_page: number;
    from?: number | null;
    to?: number | null;
    total: number;
    per_page?: number;
    first_page_url?: string | null;
    last_page_url?: string | null;
    next_page_url?: string | null;
    prev_page_url?: string | null;
    links?: PaginationLink[];
};

function decodeLabel(label: string): string {
    return label
        .replace('&laquo; Previous', 'Previous')
        .replace('Previous &laquo;', 'Previous')
        .replace('Next &raquo;', 'Next')
        .replace('&raquo; Next', 'Next')
        .replaceAll('&laquo;', '')
        .replaceAll('&raquo;', '')
        .replace(/&hellip;|&#8230;/g, '…')
        .trim();
}

function isPreviousLabel(label: string): boolean {
    return /previous/i.test(decodeLabel(label));
}

function isNextLabel(label: string): boolean {
    return /^next$/i.test(decodeLabel(label));
}

const pageParamNames = ['inquiries_page', 'activities_page', 'follow_ups_page', 'contacts_page', 'auth_page', 'page'];

function pagePath(url: string | null | undefined): string | null {
    if (!url) {
        return null;
    }

    try {
        const parsed = new URL(
            url,
            typeof window !== 'undefined'
                ? window.location.origin
                : 'http://localhost',
        );

        return `${parsed.pathname}${parsed.search}${parsed.hash}`;
    } catch {
        return url;
    }
}

function withPage(url: string | null | undefined, page: number, pageName = 'page'): string | null {
    const path = pagePath(url);

    if (!path) {
        return null;
    }

    try {
        const parsed = new URL(
            path,
            typeof window !== 'undefined'
                ? window.location.origin
                : 'http://localhost',
        );
        parsed.searchParams.set(pageName, String(page));

        return `${parsed.pathname}${parsed.search}${parsed.hash}`;
    } catch {
        return path;
    }
}

function pageNameFrom(url: string | null | undefined): string {
    const path = pagePath(url);

    if (!path) {
        return 'page';
    }

    try {
        const parsed = new URL(
            path,
            typeof window !== 'undefined'
                ? window.location.origin
                : 'http://localhost',
        );

        return pageParamNames.find((name) => parsed.searchParams.has(name)) ?? 'page';
    } catch {
        return 'page';
    }
}

function NavButton({
    href,
    label,
    icon: Icon,
    disabled = false,
}: {
    href?: string | null;
    label: string;
    icon: LucideIcon;
    disabled?: boolean;
}) {
    const content = (
        <>
            {label === 'Next' || label === 'Last' ? null : (
                <Icon className="size-4" />
            )}
            {label}
            {label === 'Next' || label === 'Last' ? (
                <Icon className="size-4" />
            ) : null}
        </>
    );

    if (!href || disabled) {
        return (
            <Button variant="outline" size="sm" disabled>
                {content}
            </Button>
        );
    }

    return (
        <Button variant="outline" size="sm" asChild>
            <Link href={href} preserveScroll>
                {content}
            </Link>
        </Button>
    );
}

export default function PaginationNav({
    paginator,
    itemLabel,
    pageSize,
    prominent = false,
    pageName: pageNameProp,
}: {
    paginator: Paginator;
    itemLabel: string;
    pageSize?: {
        value: number;
        options: number[];
        onChange: (value: number) => void;
    };
    prominent?: boolean;
    pageName?: string;
}) {
    const pageLinks = (paginator.links ?? []).filter(
        (link) => !isPreviousLabel(link.label) && !isNextLabel(link.label),
    );
    const previousUrl =
        paginator.prev_page_url ??
        (paginator.links ?? []).find((link) => isPreviousLabel(link.label))?.url ??
        null;
    const nextUrl =
        paginator.next_page_url ??
        (paginator.links ?? []).find((link) => isNextLabel(link.label))?.url ??
        null;
    const anyUrl =
        paginator.first_page_url ??
        paginator.last_page_url ??
        paginator.next_page_url ??
        paginator.prev_page_url ??
        pageLinks.find((link) => link.url)?.url ??
        previousUrl ??
        nextUrl;
    const pageName = pageNameProp ?? pageNameFrom(anyUrl);
    const currentPage = Number(paginator.current_page);
    const firstUrl =
        currentPage > 1
            ? pagePath(paginator.first_page_url ?? withPage(anyUrl, 1, pageName))
            : null;
    const lastUrl =
        currentPage < paginator.last_page
            ? pagePath(paginator.last_page_url ?? withPage(anyUrl, paginator.last_page, pageName))
            : null;

    const summary = (
        <p
            className={cn(
                'min-w-0 text-sm leading-6 text-muted-foreground',
                prominent &&
                    'w-full text-lg font-medium leading-8 text-foreground',
            )}
        >
            Showing {paginator.from ?? 0} to {paginator.to ?? 0} of{' '}
            {paginator.total} {itemLabel}
        </p>
    );

    return (
        <div
            className={cn(
                'mt-5 flex min-w-0 max-w-full flex-col gap-3 border-t border-border pt-5',
                !prominent && 'sm:flex-row sm:flex-wrap sm:items-center sm:justify-between',
            )}
        >
            {prominent ? summary : null}
            <div
                className={cn(
                    'flex flex-wrap items-center gap-3',
                    prominent && 'sm:justify-between',
                )}
            >
                {prominent ? null : summary}
                {pageSize ? (
                    <select
                        aria-label={`${itemLabel} per page`}
                        value={pageSize.value}
                        onChange={(event) =>
                            pageSize.onChange(Number(event.target.value))
                        }
                        className={cn(
                            'shrink-0 rounded-md border border-border bg-background text-foreground',
                            prominent
                                ? 'h-12 w-56 px-3 pr-10 text-lg font-medium leading-7'
                                : 'h-10 w-48 px-3 text-sm leading-6',
                        )}
                    >
                        {pageSize.options.map((option) => (
                            <option key={option} value={option}>
                                {option} per page
                            </option>
                        ))}
                    </select>
                ) : null}
            </div>
            <nav
                aria-label="Pagination"
                className="flex flex-wrap items-center gap-2"
            >
                <NavButton
                    href={firstUrl}
                    label="First"
                    icon={ChevronsLeftIcon}
                    disabled={!firstUrl}
                />
                <NavButton
                    href={pagePath(previousUrl)}
                    label="Previous"
                    icon={ChevronLeftIcon}
                    disabled={!previousUrl}
                />
                {pageLinks.map((link, index) => {
                    const label = decodeLabel(link.label);
                    const pageNumber = Number(label);
                    const active = Number.isInteger(pageNumber)
                        ? pageNumber === currentPage
                        : link.active;
                    const href = Number.isInteger(pageNumber)
                        ? withPage(link.url ?? anyUrl, pageNumber, pageName)
                        : pagePath(link.url);

                    if (!href) {
                        return (
                            <Button
                                key={`${label}-${index}`}
                                variant="outline"
                                size="sm"
                                disabled
                            >
                                {label}
                            </Button>
                        );
                    }

                    return (
                        <Button
                            key={`${label}-${index}`}
                            variant={active ? 'default' : 'outline'}
                            size="sm"
                            aria-current={active ? 'page' : undefined}
                            asChild
                        >
                            <Link href={href} preserveScroll>
                                {label}
                            </Link>
                        </Button>
                    );
                })}
                <NavButton
                    href={pagePath(nextUrl)}
                    label="Next"
                    icon={ChevronRightIcon}
                    disabled={!nextUrl}
                />
                <NavButton
                    href={lastUrl}
                    label="Last"
                    icon={ChevronsRightIcon}
                    disabled={!lastUrl}
                />
            </nav>
        </div>
    );
}
