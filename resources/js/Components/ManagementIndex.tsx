import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { cn } from '@/lib/utils';
import { ChevronDownIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';

const summaryOpenKey = 'gateway-management-summary-open';

function readSummaryOpen(): boolean {
    if (typeof window === 'undefined') {
        return true;
    }

    return window.localStorage.getItem(summaryOpenKey) !== '0';
}

const avatarTones = [
    'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
    'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300',
    'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
    'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-300',
    'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300',
];

export const managementHeadCell =
    'whitespace-nowrap px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted-foreground';

export const managementCell = 'border-b border-border px-3 py-4 align-middle';

export function ManagementPage({ children }: { children: ReactNode }) {
    return (
        <div className="py-6 sm:py-8">
            <div className="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">{children}</div>
        </div>
    );
}

export function ManagementHeader({
    section,
    title,
    action,
}: {
    section: string;
    title: string;
    action?: ReactNode;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div className="min-w-0">
                <nav aria-label="Breadcrumb" className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-sm font-medium text-muted-foreground">
                    <span>{section}</span>
                    <span>/</span>
                    <span className="text-foreground">{title}</span>
                </nav>
                <h2 className="break-words text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{title}</h2>
            </div>
            {action ? <div className="flex w-full min-w-0 flex-wrap items-center gap-2 sm:w-auto sm:justify-end">{action}</div> : null}
        </div>
    );
}

export type SummaryItem = {
    label: string;
    value: number | string;
    note?: string | null;
};

export type SummaryGroup = {
    title: string;
    hint: string;
    items: SummaryItem[];
};

export function ManagementStats({ groups, footer }: { groups: SummaryGroup[]; footer?: string }) {
    const [open, setOpen] = useState(readSummaryOpen);

    if (groups.length === 0) {
        return null;
    }

    const columns = groups.length >= 3 ? 'lg:grid-cols-3' : groups.length === 2 ? 'lg:grid-cols-2' : '';

    const toggle = () => {
        setOpen((current) => {
            const next = !current;
            window.localStorage.setItem(summaryOpenKey, next ? '1' : '0');

            return next;
        });
    };

    return (
        <section className="overflow-hidden rounded-xl bg-card ring-1 ring-foreground/10">
            <div className="flex items-center justify-between gap-3 px-4 py-2.5">
                <h2 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Summary</h2>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-expanded={open}
                    aria-controls="management-summary-panel"
                    onClick={toggle}
                >
                    <ChevronDownIcon
                        className={cn(
                            'size-3.5 motion-safe:transition-transform motion-safe:duration-300 motion-safe:ease-out',
                            open ? 'rotate-0' : '-rotate-90',
                        )}
                    />
                    {open ? 'Hide summary' : 'Show summary'}
                </Button>
            </div>
            <div
                id="management-summary-panel"
                inert={!open}
                aria-hidden={!open}
                className={cn(
                    'grid motion-safe:transition-[grid-template-rows,opacity] motion-safe:duration-300 motion-safe:ease-out',
                    open ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0',
                )}
            >
                <div className="overflow-hidden">
                    <div
                        className={cn(
                            'border-t border-border motion-safe:transition-transform motion-safe:duration-300 motion-safe:ease-out',
                            open ? 'translate-y-0' : '-translate-y-1',
                        )}
                    >
                        <div className={cn('grid grid-cols-1 divide-y lg:divide-x lg:divide-y-0', columns)}>
                            {groups.map((group) => (
                                <div key={group.title} className="min-w-0 px-4 py-3">
                                    <div className="flex items-baseline justify-between gap-3">
                                        <h3 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{group.title}</h3>
                                        <p className="text-xs text-muted-foreground">{group.hint}</p>
                                    </div>
                                    <dl className="mt-2 grid grid-cols-2 gap-x-3 gap-y-2 lg:grid-cols-3">
                                        {group.items.map((item) => (
                                            <div key={item.label} className="min-w-0">
                                                <dt className="truncate text-[11px] text-muted-foreground">{item.label}</dt>
                                                <dd className="text-lg font-semibold tabular-nums text-foreground">
                                                    {typeof item.value === 'number' ? item.value.toLocaleString() : item.value}
                                                </dd>
                                                {item.note ? <p className="truncate text-xs text-muted-foreground">{item.note}</p> : null}
                                            </div>
                                        ))}
                                    </dl>
                                </div>
                            ))}
                        </div>
                        {footer ? <p className="border-t border-border px-4 py-2 text-xs text-muted-foreground">{footer}</p> : null}
                    </div>
                </div>
            </div>
        </section>
    );
}

export function ManagementCard({
    title,
    description,
    toolbar,
    children,
    stackToolbar = false,
}: {
    title: string;
    description: string;
    toolbar?: ReactNode;
    children: ReactNode;
    stackToolbar?: boolean;
}) {
    return (
        <Card className="shadow-sm">
            <CardHeader className={stackToolbar ? 'grid-cols-1 gap-4' : 'gap-4 lg:grid-cols-[minmax(16rem,0.8fr)_minmax(0,1.2fr)] lg:items-start'}>
                <div className="min-w-0 max-w-3xl">
                    <CardTitle>{title}</CardTitle>
                    <CardDescription className="text-pretty leading-6">{description}</CardDescription>
                </div>
                {toolbar ? <div className="min-w-0 w-full">{toolbar}</div> : null}
            </CardHeader>
            <CardContent>{children}</CardContent>
        </Card>
    );
}

export function EntityMark({ name, subtitle, seed = 0, wrap = false }: { name: string; subtitle?: string | null; seed?: number; wrap?: boolean }) {
    const label = name.trim() || '—';
    const initials = label
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('') || '·';

    return (
        <div className={cn('flex min-w-0 gap-3', wrap ? 'items-start' : 'items-center')}>
            <span
                className={cn(
                    'flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                    avatarTones[Math.abs(seed) % avatarTones.length],
                )}
                aria-hidden="true"
            >
                {initials}
            </span>
            <div className="min-w-0">
                <p className={cn('font-semibold text-foreground', wrap ? 'whitespace-normal break-words leading-5' : 'truncate')}>{label}</p>
                {subtitle ? (
                    <p className={cn('text-xs leading-4 text-muted-foreground', wrap ? 'mt-0.5 whitespace-normal break-words' : 'truncate')} title={wrap ? undefined : subtitle}>
                        {subtitle}
                    </p>
                ) : null}
            </div>
        </div>
    );
}
