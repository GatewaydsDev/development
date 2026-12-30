import {
    fetchAppVersion,
    nextPollDelay,
    readMetaAppVersion,
} from '@/lib/appVersionWatch';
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

export default function SystemUpdatingNotice() {
    const { t } = useTranslation('common');

    useEffect(() => {
        if (window.sessionStorage.getItem(UPDATED_FLAG) === '1') {
            window.sessionStorage.removeItem(UPDATED_FLAG);
            window.setTimeout(() => {
                void fetchLatestUpdates()
                    .then((payload) => {
                        if (payload === null) {
                            toast.success(t('systemUpdatedAutomatically'), {
                                duration: 7000,
                            });

                            return;
                        }

                        toast.success(t('systemUpdatedAutomatically'), {
                            duration: 12000,
                            description: updateSummary(
                                payload.updates,
                                t('systemUpdatedSummaryFallback'),
                            ),
                            action: {
                                label: t('systemUpdatedMoreInfo'),
                                onClick: () => {
                                    window.location.assign(payload.href);
                                },
                            },
                        });
                    })
                    .catch(() => {
                        toast.success(t('systemUpdatedAutomatically'), {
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
