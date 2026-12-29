import {
    fetchAppVersion,
    nextPollDelay,
    readMetaAppVersion,
    shouldReloadAfterUpdate,
    shouldShowUpdatingNotice,
} from '@/lib/appVersionWatch';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

export default function SystemUpdatingNotice() {
    const { t } = useTranslation('common');
    const [updating, setUpdating] = useState(false);
    const [complete, setComplete] = useState(false);

    useEffect(() => {
        let cancelled = false;
        let timer: number | null = null;
        let initialVersion = readMetaAppVersion();
        let sawUpdating = false;
        let consecutiveFailures = 0;
        let reloading = false;

        const clearTimer = () => {
            if (timer !== null) {
                window.clearTimeout(timer);
                timer = null;
            }
        };

        const schedule = (delay: number) => {
            clearTimer();

            if (cancelled || reloading || document.hidden) {
                return;
            }

            timer = window.setTimeout(() => {
                void tick();
            }, delay);
        };

        const tick = async () => {
            if (cancelled || reloading || document.hidden) {
                return;
            }

            try {
                const payload = await fetchAppVersion();

                if (cancelled) {
                    return;
                }

                consecutiveFailures = 0;

                if (initialVersion === '' && payload.version !== '') {
                    initialVersion = payload.version;
                }

                if (payload.updating) {
                    sawUpdating = true;
                    setComplete(false);
                    setUpdating(true);
                    schedule(nextPollDelay(true, false));

                    return;
                }

                if (shouldReloadAfterUpdate(payload.updating, payload.version, initialVersion, sawUpdating)) {
                    reloading = true;
                    setUpdating(false);
                    setComplete(true);
                    window.setTimeout(() => {
                        window.location.reload();
                    }, 1000);

                    return;
                }

                setUpdating(false);
                schedule(nextPollDelay(false, false));
            } catch {
                consecutiveFailures += 1;

                if (shouldShowUpdatingNotice(false, consecutiveFailures)) {
                    sawUpdating = true;
                    setComplete(false);
                    setUpdating(true);
                }

                schedule(nextPollDelay(false, true));
            }
        };

        const onVisibility = () => {
            if (document.hidden) {
                clearTimer();

                return;
            }

            void tick();
        };

        document.addEventListener('visibilitychange', onVisibility);
        void tick();

        return () => {
            cancelled = true;
            clearTimer();
            document.removeEventListener('visibilitychange', onVisibility);
        };
    }, []);

    if (!updating && !complete) {
        return null;
    }

    return (
        <div
            className="fixed inset-x-0 top-0 z-[200] flex justify-center px-3 pt-3"
            role="alertdialog"
            aria-modal="true"
            aria-live="assertive"
            aria-labelledby="system-updating-title"
        >
            <div className="w-full max-w-xl rounded-md border border-amber-500/40 bg-amber-50 px-4 py-3 text-sm text-amber-950 shadow-lg dark:border-amber-400/40 dark:bg-amber-950 dark:text-amber-50">
                <p id="system-updating-title" className="font-medium">
                    {complete ? t('systemUpdateComplete') : t('systemUpdating')}
                </p>
            </div>
        </div>
    );
}
