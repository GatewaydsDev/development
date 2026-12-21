import { Button } from '@/Components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { PageProps } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { ChevronsUpDownIcon } from 'lucide-react';

export default function AccessContextSwitcher({ compact = false }: { compact?: boolean }) {
    const { auth } = usePage<PageProps>().props;
    const context = auth.accessContext;

    if (!context?.canSwitch || !context.choices?.length) {
        return null;
    }

    const current = `${context.levelName ?? 'Level'}${context.companyName ? ` · ${context.companyName}` : ''}`;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size={compact ? 'sm' : 'default'}
                    className="max-w-[16rem] justify-between gap-2"
                    aria-label="Switch company or user level"
                >
                    <span className="truncate text-left text-xs sm:text-sm">{current}</span>
                    <ChevronsUpDownIcon className="size-4 shrink-0" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-72">
                <DropdownMenuLabel>Active company and level</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {context.choices.map((choice) => {
                    const active =
                        choice.user_level_id === context.levelId &&
                        (choice.company_id ?? null) === (context.companyKind === 'internal' ? context.companyId ?? null : null) &&
                        (choice.client_company_id ?? null) === (context.companyKind === 'client' ? context.companyId ?? null : null);
                    const label = `${choice.level_name ?? 'Level'}${choice.company_name ? ` · ${choice.company_name}` : ''}`;

                    return (
                        <DropdownMenuItem
                            key={`${choice.user_level_id}-${choice.company_id ?? 'none'}-${choice.client_company_id ?? 'none'}`}
                            disabled={active}
                            onSelect={() => {
                                router.post(
                                    route('access-context.update'),
                                    {
                                        user_level_id: choice.user_level_id,
                                        company_id: choice.company_id,
                                        client_company_id: choice.client_company_id,
                                    },
                                    { preserveScroll: true },
                                );
                            }}
                        >
                            <span className="flex min-w-0 flex-col">
                                <span className="truncate font-medium">{label}</span>
                                <span className="text-xs text-muted-foreground">
                                    {choice.scope ?? 'internal'}
                                    {choice.level_name === 'Super Admin' ? ' · switch back' : ''}
                                </span>
                            </span>
                        </DropdownMenuItem>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
