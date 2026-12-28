import { useEffect, useState } from 'react';

export type DismissedAlerts = {
    mailIds: string[];
    mailCount: number;
    chatCount: number;
    mailOff: boolean;
};

const storageKey = 'gateway-dismissed-incoming-alerts';
const reminderEvent = 'gateway:mail-reminder';

function emptyDismissal(): DismissedAlerts {
    return {
        mailIds: [],
        mailCount: 0,
        chatCount: 0,
        mailOff: false,
    };
}

export function readDismissedAlerts(): DismissedAlerts | null {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const value = JSON.parse(window.localStorage.getItem(storageKey) ?? 'null') as Partial<DismissedAlerts> | null;

        if (!value || !Array.isArray(value.mailIds)) {
            return null;
        }

        return {
            mailIds: value.mailIds.filter((id): id is string => typeof id === 'string'),
            mailCount: typeof value.mailCount === 'number' && Number.isFinite(value.mailCount) ? Math.max(0, value.mailCount) : 0,
            chatCount: typeof value.chatCount === 'number' && Number.isFinite(value.chatCount) ? Math.max(0, value.chatCount) : 0,
            mailOff: value.mailOff === true,
        };
    } catch {
        return null;
    }
}

function writeDismissedAlerts(value: DismissedAlerts): void {
    window.localStorage.setItem(storageKey, JSON.stringify(value));
    window.dispatchEvent(new CustomEvent(reminderEvent));
}

export function silenceUnreadMailReminder(current: DismissedAlerts | null = readDismissedAlerts()): void {
    const next = current ?? emptyDismissal();

    writeDismissedAlerts({
        ...next,
        mailOff: true,
    });
}

export function restoreUnreadMailReminder(): void {
    const current = readDismissedAlerts() ?? emptyDismissal();

    writeDismissedAlerts({
        ...current,
        mailIds: [],
        mailCount: 0,
        mailOff: false,
    });
}

export function saveDismissedAlerts(value: DismissedAlerts): void {
    writeDismissedAlerts(value);
}

export function useMailReminderOff(): boolean {
    const [off, setOff] = useState(() => readDismissedAlerts()?.mailOff === true);

    useEffect(() => {
        const sync = () => setOff(readDismissedAlerts()?.mailOff === true);

        window.addEventListener(reminderEvent, sync);
        window.addEventListener('storage', sync);

        return () => {
            window.removeEventListener(reminderEvent, sync);
            window.removeEventListener('storage', sync);
        };
    }, []);

    return off;
}
