import { readDismissedAlerts, saveDismissedAlerts, silenceUnreadMailReminder, useMailReminderOff, type DismissedAlerts } from '@/lib/mailReminder';
import { useUnreadChat } from '@/lib/unreadChat';
import { useUnreadMail, useUnreadMailMessageIds } from '@/lib/unreadMail';
import { Link } from '@inertiajs/react';
import { FlagIcon, XIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

export default function IncomingAlert() {
    const { t } = useTranslation('mail');
    const unreadMail = useUnreadMail();
    const unreadMailIds = useUnreadMailMessageIds();
    const unreadChat = useUnreadChat();
    const mailOff = useMailReminderOff();
    const [dismissed, setDismissed] = useState<DismissedAlerts | null>(readDismissedAlerts);
    const hasMail = !mailOff
        && unreadMail > 0
        && (dismissed === null || unreadMail > dismissed.mailCount);
    const hasChat = unreadChat > 0 && (dismissed === null || unreadChat > dismissed.chatCount);

    useEffect(() => {
        const sync = () => setDismissed(readDismissedAlerts());

        window.addEventListener('gateway:mail-reminder', sync);

        return () => window.removeEventListener('gateway:mail-reminder', sync);
    }, []);

    const dismiss = () => {
        const next = {
            mailIds: unreadMailIds,
            mailCount: unreadMail,
            chatCount: unreadChat,
            mailOff: dismissed?.mailOff === true,
        };

        saveDismissedAlerts(next);
        setDismissed(next);
    };

    const discardMailReminder = () => {
        const next = {
            mailIds: unreadMailIds,
            mailCount: unreadMail,
            chatCount: dismissed?.chatCount ?? unreadChat,
            mailOff: true,
        };

        silenceUnreadMailReminder(next);
        setDismissed(next);
    };

    if (!hasMail && !hasChat) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center gap-2 border-b border-red-200 bg-red-50 px-4 py-2 sm:px-6 lg:px-8">
            {hasMail ? (
                <Link
                    href={route('mailbox.index', { folder: 'inbox', status: 'unread' })}
                    className="inline-flex h-9 items-center gap-2 rounded-full bg-red-600 px-3 text-sm font-semibold text-white hover:bg-red-700"
                >
                    <FlagIcon className="size-4" />
                    {unreadMail === 1 ? '1 new email' : `${unreadMail} new emails`}
                </Link>
            ) : null}
            {hasChat ? (
                <button
                    type="button"
                    className="inline-flex h-9 items-center gap-2 rounded-full bg-red-600 px-3 text-sm font-semibold text-white hover:bg-red-700"
                    onClick={() => window.dispatchEvent(new CustomEvent('gateway:open-chat'))}
                >
                    <FlagIcon className="size-4" />
                    {unreadChat === 1 ? '1 new message' : `${unreadChat} new messages`}
                </button>
            ) : null}
            {hasMail ? (
                <button
                    type="button"
                    onClick={discardMailReminder}
                    className="inline-flex h-9 items-center rounded-md px-2 text-sm font-medium text-red-800 underline-offset-2 hover:bg-red-100 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600"
                >
                    {t('discardUnreadReminder')}
                </button>
            ) : null}
            <button
                type="button"
                onClick={dismiss}
                aria-label={t('dismissIncomingAlerts')}
                title={t('dismissIncomingAlerts')}
                className="ms-auto inline-flex size-9 items-center justify-center rounded-md text-red-700 hover:bg-red-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600"
            >
                <XIcon className="size-4" />
            </button>
        </div>
    );
}
