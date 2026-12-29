import {
    fetchAppVersion,
    nextPollDelay,
    readMetaAppVersion,
} from '@/lib/appVersionWatch';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';

const UPDATED_FLAG = 'gateway-system-updated';

export default function SystemUpdatingNotice() {
    const { t } = useTranslation('common');

    useEffect(() => {
        if (window.sessionStorage.getItem(UPDATED_FLAG) === '1') {
            window.sessionStorage.removeItem(UPDATED_FLAG);
            window.setTimeout(() => {
                toast.success(t('systemUpdatedAutomatically'), {
                    duration: 7000,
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
