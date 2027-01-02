import {
    fetchAppVersion,
    nextPollDelay,
    readMetaAppVersion,
} from '@/lib/appVersionWatch';
import { CheckCircle2Icon, XIcon } from 'lucide-react';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';

const UPDATED_FLAG = 'gateway-system-updated';

type LatestUpdate = {
    title: string;
    summary: string | null;
    released_label: string | null;
};

type LatestPayload = {
    updates: LatestUpdate[];
    href: string;
};

function latestUpdatesUrl(): string {
    return typeof route === 'function'
        ? route('admin.system-updates.latest')
        : '/administration/system-updates/latest';
}

function updatesPageUrl(): string {
    return typeof route === 'function'
        ? route('admin.system-updates.index')
        : '/administration/system-updates';
}

async function fetchLatestUpdates(): Promise<LatestPayload | null> {
    const response = await fetch(latestUpdatesUrl(), {
        method: 'GET',
        cache: 'no-store',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    if (!response.ok) {
        return null;
    }

    const payload = (await response.json()) as Partial<LatestPayload>;

    return {
        updates: Array.isArray(payload.updates) ? payload.updates : [],
        href: typeof payload.href === 'string' && payload.href !== ''
            ? payload.href
            : updatesPageUrl(),
    };
}

function updateSummary(updates: LatestUpdate[], fallback: string): string {
    const lines = updates
        .map((update) => {
            const title = update.title.trim();
            const summary = (update.summary ?? '').trim();

            if (title === '') {
                return summary;
            }

            return summary !== '' ? `${title}: ${summary}` : title;
        })
        .filter((line) => line !== '');

    return lines.slice(0, 2).join(' ') || fallback;
}

function showSystemUpdatedToast({
    title,
    description,
    moreInfoLabel,
    closeLabel,
    href,
    duration,
}: {
    title: string;
    description?: string;
    moreInfoLabel?: string;
    closeLabel: string;
    href?: string;
    duration: number;
}) {
    toast.custom((toastId) => (
        <div className="flex w-[min(22.5rem,calc(100vw-1.5rem))] items-start gap-3 rounded-xl border border-emerald-500/35 bg-emerald-50 p-3 text-emerald-950 shadow-lg dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-50">
            <CheckCircle2Icon className="mt-0.5 size-4 shrink-0 text-emerald-700 dark:text-emerald-300" />
            <div className="min-w-0 flex-1">
                <p className="text-sm font-medium leading-5">{title}</p>
                {description ? (
                    <p className="mt-1 break-words text-sm leading-5 text-emerald-900/85 dark:text-emerald-100/85">
                        {description}
                    </p>
                ) : null}
                {href && moreInfoLabel ? (
                    <div className="mt-2 flex items-center">
                        <button
                            type="button"
                            className="inline-flex h-8 items-center rounded-md bg-emerald-700 px-2.5 text-xs font-medium text-white hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500"
                            onClick={() => {
                                toast.dismiss(toastId);
                                window.location.assign(href);
                            }}
                        >
                            {moreInfoLabel}
                        </button>
                    </div>
                ) : null}
            </div>
            <button
                type="button"
                className="inline-flex size-7 shrink-0 items-center justify-center rounded-md text-emerald-800 hover:bg-emerald-100 dark:text-emerald-100 dark:hover:bg-emerald-900"
                aria-label={closeLabel}
                onClick={() => toast.dismiss(toastId)}
            >
                <XIcon className="size-4" />
            </button>
        </div>
    ), {
        duration,
        unstyled: true,
    });
}

export default function SystemUpdatingNotice() {
    const { t } = useTranslation('common');

    useEffect(() => {
        if (window.sessionStorage.getItem(UPDATED_FLAG) === '1') {
            window.sessionStorage.removeItem(UPDATED_FLAG);
            window.setTimeout(() => {
                void fetchLatestUpdates()
                    .then((payload) => {
                        if (payload === null) {
                            showSystemUpdatedToast({
                                title: t('systemUpdatedAutomatically'),
                                closeLabel: t('systemUpdatedClose'),
                                duration: 7000,
                            });

                            return;
                        }

                        showSystemUpdatedToast({
                            title: t('systemUpdatedAutomatically'),
                            description: updateSummary(
                                payload.updates,
                                t('systemUpdatedSummaryFallback'),
                            ),
                            moreInfoLabel: t('systemUpdatedMoreInfo'),
                            closeLabel: t('systemUpdatedClose'),
                            href: payload.href,
                            duration: 12000,
                        });
                    })
                    .catch(() => {
                        showSystemUpdatedToast({
                            title: t('systemUpdatedAutomatically'),
                            closeLabel: t('systemUpdatedClose'),
                            duration: 7000,
                        });
                    });
            }, 250);
        }

        let cancelled = false;
        let timer: number | null = null;
        let initialVersion = readMetaAppVersion();
        let reloading = false;

        const clearTimer = () => {
            if (timer !== null) {
                window.clearTimeout(timer);
                timer = null;
            }
        };

        const schedule = (delay: number) => {
            clearTimer();

            if (cancelled || reloading) {
                return;
            }

            timer = window.setTimeout(() => {
                void tick();
            }, delay);
        };

        const refreshAfterUpdate = () => {
            reloading = true;
            window.sessionStorage.setItem(UPDATED_FLAG, '1');
            window.location.reload();
        };

        const tick = async () => {
            if (cancelled || reloading) {
                return;
            }

            try {
                const payload = await fetchAppVersion();

                if (cancelled) {
                    return;
                }

                if (initialVersion === '' && payload.version !== '') {
                    initialVersion = payload.version;
                }

                if (payload.version !== '' && initialVersion !== '' && payload.version !== initialVersion) {
                    refreshAfterUpdate();

                    return;
                }

                if (payload.updating) {
                    schedule(nextPollDelay(true, false));

                    return;
                }

                schedule(nextPollDelay(false, false));
            } catch {
                schedule(nextPollDelay(false, true));
            }
        };

        const onVisibility = () => {
            if (!document.hidden) {
                void tick();
            }
        };

        document.addEventListener('visibilitychange', onVisibility);
        void tick();

        return () => {
            cancelled = true;
            clearTimer();
            document.removeEventListener('visibilitychange', onVisibility);
        };
    }, [t]);

    return null;
}
