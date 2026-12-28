import { Link } from '@inertiajs/react';

export function FormPageHeader({
    section,
    resource,
    resourceHref,
    current,
    title,
}: {
    section: string;
    resource: string;
    resourceHref: string;
    current: string;
    title: string;
}) {
    return (
        <div>
            <nav
                aria-label="Breadcrumb"
                className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-sm font-medium text-muted-foreground"
            >
                <span>{section}</span>
                <span>/</span>
                <Link
                    href={resourceHref}
                    className="transition hover:text-foreground"
                >
                    {resource}
                </Link>
                <span>/</span>
                <span className="text-foreground">{current}</span>
            </nav>
            <h2 className="break-words text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                {title}
            </h2>
        </div>
    );
}
