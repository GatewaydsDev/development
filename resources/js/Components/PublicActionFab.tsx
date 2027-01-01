import { openHelpCenter } from '@/lib/help';
import { cn } from '@/lib/utils';
import { PhoneCallIcon, SparklesIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';

type PublicActionFabProps = {
    callPhoneNumber?: string | null;
    className?: string;
    forceFab?: boolean;
};

export default function PublicActionFab({
    callPhoneNumber,
    className,
    forceFab = false,
}: PublicActionFabProps) {
    const { t } = useTranslation('common');
    const normalizedPhoneNumber = callPhoneNumber?.replace(/\D/g, '') ?? '';
    const canCall = normalizedPhoneNumber !== '';

    const tabletActionClass =
        'inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-full px-4 text-sm font-semibold text-white';

    return (
        <>
            <div
                className={cn(
                    'fixed inset-x-0 bottom-0 z-40 hidden items-stretch gap-2 border-t border-white/10 bg-[var(--public-header)]/95 px-4 py-2 shadow-[0_-8px_24px_rgba(0,0,0,0.18)] backdrop-blur [@media(min-width:768px)_and_(min-height:541px)]:flex',
                    forceFab && '!hidden',
                    className,
                )}
            >
                {canCall ? (
                    <a
                        href={`tel:${normalizedPhoneNumber}`}
                        className={cn(tabletActionClass, 'bg-emerald-600')}
                    >
                        <PhoneCallIcon className="size-4" />
                        {t('publicActions.callNow')}
                    </a>
                ) : null}
                <button
                    type="button"
                    onClick={() => openHelpCenter()}
                    className={cn(tabletActionClass, 'bg-violet-600')}
                >
                    <SparklesIcon className="size-4" />
                    {t('publicActions.askAi')}
                </button>
            </div>
            <div
                className={cn(
                    'fixed bottom-6 right-4 z-40 flex-col items-end gap-3 landscape:bottom-3 landscape:right-3',
                    forceFab
                        ? 'flex'
                        : 'flex [@media(min-width:768px)_and_(min-height:541px)]:hidden',
                    className,
                )}
            >
                <button
                    type="button"
                    onClick={() => openHelpCenter()}
                    className="flex size-16 items-center justify-center rounded-full border border-emerald-300/30 bg-gradient-to-br from-emerald-500 to-sky-600 text-white shadow-2xl shadow-emerald-950/25 transition hover:scale-105 focus:outline-none focus:ring-2 focus:ring-emerald-400 focus:ring-offset-2 focus:ring-offset-background"
                    aria-label={t('publicActions.toggle')}
                >
                    <SparklesIcon className="size-6" />
                </button>

                <span className="mr-1 rounded-full bg-background/90 px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground shadow-sm ring-1 ring-border backdrop-blur">
                    {t('publicActions.caption')}
                </span>
            </div>
        </>
    );
}
