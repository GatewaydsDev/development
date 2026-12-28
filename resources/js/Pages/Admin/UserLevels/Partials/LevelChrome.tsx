import { Link } from '@inertiajs/react';
import { type ReactNode } from 'react';

export function LevelHeader({
    title,
    description,
    current,
    actions,
}: {
    title: string;
    description?: string;
    current?: string;
    actions?: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-4">
            <div className="flex min-w-0 flex-col gap-1">
                <nav className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                    <span>Administration</span>
                    <span>/</span>
                    {current ? (
                        <Link href={route('admin.user-levels.index')} className="hover:text-foreground">
                            User levels
                        </Link>
                    ) : (
                        <span className="text-foreground">User levels</span>
                    )}
                    {current && (
                        <>
                            <span>/</span>
                            <span className="truncate text-foreground">{current}</span>
                        </>
                    )}
                </nav>
                <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{title}</h2>
                {description && <p className="max-w-2xl text-sm text-muted-foreground">{description}</p>}
            </div>
            {actions}
        </div>
    );
}
