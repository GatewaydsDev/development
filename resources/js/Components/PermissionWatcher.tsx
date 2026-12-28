import { getEcho, isEchoConnected } from '@/lib/echo';
import { PageProps } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { toast } from 'sonner';

const fallbackPollInterval = 15_000;

let refreshing = false;

function refreshOpenApplication() {
    if (refreshing) {
        return;
    }

    refreshing = true;
    toast.message('Your access was updated.', {
        id: 'permissions-changed',
        description: 'This page is refreshing with your current permissions.',
    });

    const stopInvalid = router.on('invalid', (event) => {
        if (event.detail.response.status !== 403) {
            return;
        }

        stopInvalid();
        refreshing = false;

        if (!window.location.pathname.startsWith('/profile')) {
            router.visit(route('profile.edit'), { replace: true });
        }

        return false;
    });

    router.reload({
        preserveScroll: true,
        showProgress: false,
        onFinish: () => {
            refreshing = false;
            stopInvalid();
        },
    });
}

/**
 * Reloads every open tab when this account's permissions change.
 * Reverb pushes the change immediately. Without the socket, a light check
 * still notices the new revision.
 */
export default function PermissionWatcher({ userId }: { userId: number }) {
    const { auth, realtime } = usePage<PageProps>().props;
    const revision = useRef(auth.permissionsRevision ?? '');
    const realtimeKey = realtime?.key;

    useEffect(() => {
        revision.current = auth.permissionsRevision ?? '';
    }, [auth.permissionsRevision]);

    useEffect(() => {
        const echo = getEcho(realtime);

        if (!echo || !userId) {
            return;
        }

        const channelName = `App.Models.User.${userId}`;
        const channel = echo.private(channelName);

        channel.listen('.permissions.changed', (payload: { revision?: string }) => {
            if (!payload.revision || payload.revision === revision.current) {
                return;
            }

            revision.current = payload.revision;
            refreshOpenApplication();
        });

        return () => {
            channel.stopListening('.permissions.changed');
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [userId, realtimeKey]);

    useEffect(() => {
        const look = () => {
            if (document.visibilityState !== 'visible' || isEchoConnected()) {
                return;
            }

            fetch(route('permissions.revision'), {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            })
                .then((response) => (response.ok ? response.json() : null))
                .then((body: { revision?: string } | null) => {
                    if (!body?.revision || body.revision === revision.current) {
                        return;
                    }

                    revision.current = body.revision;
                    refreshOpenApplication();
                })
                .catch(() => undefined);
        };

        const interval = window.setInterval(look, fallbackPollInterval);
        document.addEventListener('visibilitychange', look);

        return () => {
            window.clearInterval(interval);
            document.removeEventListener('visibilitychange', look);
        };
    }, []);

    return null;
}
