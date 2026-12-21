import i18n from '@/i18n';
import { cn } from '@/lib/utils';
import { Link, router } from '@inertiajs/react';
import { toast } from 'sonner';

export type MailNoticeMessage = {
    id: string;
    subject: string;
    from: string;
    preview: string;
};

export function MailNoticePanel({
    title,
    count,
    messages,
    onNavigate,
    reminderSilenced = false,
    onRestoreReminder,
    className,
}: {
    title: string;
    count: number;
    messages: MailNoticeMessage[];
    onNavigate?: () => void;
    reminderSilenced?: boolean;
    onRestoreReminder?: () => void;
    className?: string;
}) {
    const shown = messages.slice(0, 5);
    const extra = Math.max(0, count - shown.length);
    const countLabel = count > 99 ? '99+' : String(count);

    return (
        <div className={cn('w-[min(22rem,calc(100vw-1rem))] overflow-hidden rounded-xl border border-border bg-popover text-popover-foreground shadow-lg', className)}>
            <div className="flex items-center justify-between gap-2 border-b border-border px-3 py-2">
                <p className="text-sm font-semibold">{title}</p>
                <span className="rounded-md bg-emerald-600 px-1.5 py-0.5 text-xs font-semibold tabular-nums text-white">{countLabel}</span>
            </div>
            {shown.length > 0 ? (
                <ul className="max-h-72 divide-y divide-border overflow-y-auto">
                    {shown.map((message) => {
                        const subject = message.subject.trim() || i18n.t('mail:noSubject');
                        const sender = message.from.trim() || i18n.t('mail:unknownSender');
                        const preview = message.preview.trim();

                        return (
                            <li key={message.id}>
                                <Link
                                    href={route('mailbox.index', { folder: 'inbox', message: message.id })}
                                    onClick={onNavigate}
                                    className="block px-3 py-2 transition hover:bg-muted/70"
                                >
                                    <p className="truncate text-sm font-medium">{sender}</p>
                                    <p className="truncate text-xs">{subject}</p>
                                    {preview ? <p className="mt-0.5 line-clamp-1 text-xs text-muted-foreground">{preview}</p> : null}
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            ) : (
                <p className="px-3 py-3 text-sm text-muted-foreground">{i18n.t('mail:newEmail')}</p>
            )}
            <div className="flex items-center justify-between gap-2 border-t border-border px-3 py-2">
                <Link
                    href={route('mailbox.index', { folder: 'inbox' })}
                    onClick={onNavigate}
                    className="text-sm font-medium text-emerald-700 hover:underline dark:text-emerald-300"
                >
                    {i18n.t('mail:viewAllUnread')}
                </Link>
                {extra > 0 ? <span className="text-xs text-muted-foreground">+{extra}</span> : null}
            </div>
            {reminderSilenced && onRestoreReminder ? (
                <div className="border-t border-border px-3 py-2">
                    <button
                        type="button"
                        onClick={onRestoreReminder}
                        className="text-sm font-medium text-foreground underline-offset-2 hover:underline"
                    >
                        {i18n.t('mail:showUnreadReminder')}
                    </button>
                </div>
            ) : null}
        </div>
    );
}

export function notifyNewMail(messages: MailNoticeMessage[]): void {
    if (messages.length === 0) {
        return;
    }

    const id = messages.length === 1
        ? `mail-${messages[0].id}`
        : `mail-${messages.slice(0, 4).map((message) => message.id).join('-')}`;

    toast.custom((toastId) => (
        <MailNoticePanel
            title={i18n.t('mail:newEmail')}
            count={messages.length}
            messages={messages}
            onNavigate={() => toast.dismiss(toastId)}
        />
    ), {
        id,
        duration: 20000,
        unstyled: true,
    });

    if (typeof Notification === 'undefined' || Notification.permission !== 'granted') {
        return;
    }

    const first = messages[0];
    const subject = first.subject.trim() || i18n.t('mail:noSubject');
    const sender = first.from.trim();
    const body = messages.length === 1
        ? (sender ? `${sender} — ${subject}` : subject)
        : `${messages.length} · ${sender || subject}`;

    try {
        const notification = new Notification(i18n.t('mail:newEmail'), {
            body,
            tag: id,
        });

        notification.onclick = () => {
            window.focus();
            router.visit(route('mailbox.index', {
                folder: 'inbox',
                ...(messages.length === 1 ? { message: first.id } : {}),
            }));
            notification.close();
        };
    } catch {
        // Some browsers only allow notifications from a service worker.
    }
}
