import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { buttonVariants } from '@/Components/ui/button';
import {
    getStoredPublicTheme,
    publicThemes,
    setPublicTheme,
    type PublicTheme,
} from '@/lib/publicTheme';
import { cn } from '@/lib/utils';
import { PaletteIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

const darkHeaderTriggerClass =
    'border-white/30 bg-white/10 text-white hover:bg-white/20 hover:text-white aria-expanded:bg-white/20 aria-expanded:text-white dark:border-white/30 dark:bg-white/10 dark:text-white dark:hover:bg-white/20 dark:hover:text-white';

const darkHeaderMenuClass =
    'border border-[#111827]/10 bg-white text-[#111827] dark:bg-white dark:text-[#111827]';

const darkHeaderItemClass =
    'text-[#111827] focus:bg-[#F3F4F6] focus:text-[#111827] focus:**:text-[#111827] data-[highlighted]:bg-[#F3F4F6] data-[highlighted]:text-[#111827]';

export default function PublicThemeToggle({
    onDarkHeader = false,
}: {
    onDarkHeader?: boolean;
}) {
    const { t } = useTranslation('common');
    const [theme, setTheme] = useState<PublicTheme>(getStoredPublicTheme);

    useEffect(() => {
        const syncTheme = () => setTheme(getStoredPublicTheme());

        window.addEventListener('gateway-public-theme', syncTheme);
        window.addEventListener('storage', syncTheme);

        return () => {
            window.removeEventListener('gateway-public-theme', syncTheme);
            window.removeEventListener('storage', syncTheme);
        };
    }, []);

    const activeTheme =
        publicThemes.find((option) => option.key === theme) ?? publicThemes[0];

    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger
                aria-label={t('publicTheme.change')}
                className={cn(
                    buttonVariants({ variant: 'outline', size: 'sm' }),
                    'gap-1.5 px-2 lg:size-9 lg:px-0',
                    onDarkHeader && darkHeaderTriggerClass,
                )}
            >
                <PaletteIcon className="size-4" />
                <span
                    aria-hidden="true"
                    className="size-2.5 rounded-full ring-1 ring-black/10"
                    style={{ backgroundColor: activeTheme.swatches[1] }}
                />
                <span className="sr-only">{t(activeTheme.labelKey)}</span>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                sideOffset={8}
                collisionPadding={12}
                className={cn(
                    'w-44 max-h-[50dvh]',
                    onDarkHeader && darkHeaderMenuClass,
                )}
            >
                <DropdownMenuLabel
                    className={onDarkHeader ? 'text-[#111827]/60' : undefined}
                >
                    {t('publicTheme.label')}
                </DropdownMenuLabel>
                <DropdownMenuRadioGroup
                    value={theme}
                    onValueChange={(value) => {
                        const nextTheme = value as PublicTheme;
                        setPublicTheme(nextTheme);
                        setTheme(nextTheme);
                    }}
                >
                    {publicThemes.map((option) => (
                        <DropdownMenuRadioItem
                            key={option.key}
                            value={option.key}
                            className={cn(
                                'gap-2',
                                onDarkHeader && darkHeaderItemClass,
                            )}
                        >
                            <span className="flex items-center gap-1">
                                {option.swatches.map((color) => (
                                    <span
                                        key={color}
                                        className="size-2.5 rounded-full ring-1 ring-black/10"
                                        style={{ backgroundColor: color }}
                                    />
                                ))}
                            </span>
                            <span className="flex-1">{t(option.labelKey)}</span>
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
