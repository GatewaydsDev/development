import { useUnreadMail, useUnreadMailFailing, useUnreadMailMessages } from '@/lib/unreadMail';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { MailIcon } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState, type CSSProperties, type ReactNode, type RefObject } from 'react';
import { createPortal } from 'react-dom';
import { useTranslation } from 'react-i18next';

export default function UnreadMailButton({
    onDark = false,
    className,
}: {
    onDark?: boolean;
    className?: string;
}) {
    const unread = useUnreadMail();
    const failing = useUnreadMailFailing();
    const hasUnread = unread > 0;
    const countLabel = unread > 99 ? '99+' : String(unread);

    return (
        <UnreadMailHover placement="below" className="inline-flex">
            <Link
                href={route('mailbox.index')}
                aria-label={
                    hasUnread
                        ? `${unread} unread ${unread === 1 ? 'email' : 'emails'}`
                        : 'Email'
                }
                title={failing ? 'Could not check for new email. Open Email to see the details.' : undefined}
                className={cn(
                    'relative inline-flex size-11 items-center justify-center rounded-md border transition touch-manipulation focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 lg:size-9',
                    hasUnread
                        ? 'border-red-500 bg-red-50 text-red-600 shadow-sm shadow-red-500/40 hover:bg-red-100 dark:border-red-400 dark:bg-red-950/60 dark:text-red-400 dark:hover:bg-red-950'
                        : onDark
                          ? 'border-white/30 bg-white/10 text-white hover:bg-white/20 focus:ring-offset-[#111827]'
                          : 'border-border bg-background text-muted-foreground hover:text-foreground focus:ring-offset-background',
                    className,
                )}
            >
                <MailIcon
                    className={cn('size-4', hasUnread && 'animate-mail-alert')}
                />
                {failing && !hasUnread ? (
                    <span className="absolute -right-0.5 -top-0.5 size-2.5 rounded-full bg-amber-500 ring-2 ring-background" />
                ) : null}
                {hasUnread ? (
                    <span className="absolute -right-1 -top-1 flex min-w-5 items-center justify-center rounded-full bg-red-600 px-1.5 text-[0.65rem] font-semibold leading-5 text-white ring-2 ring-background">
                        {countLabel}
                    </span>
                ) : null}
            </Link>
        </UnreadMailHover>
    );
}

export function UnreadMailHover({
    children,
    placement = 'below',
    className,
}: {
    children: ReactNode;
    placement?: 'below' | 'end';
    className?: string;
}) {
    const unread = useUnreadMail();
    const anchorRef = useRef<HTMLDivElement>(null);
    const panelRef = useRef<HTMLDivElement>(null);
    const closeTimer = useRef<number | null>(null);
    const [open, setOpen] = useState(false);

    const cancelClose = () => {
        if (closeTimer.current !== null) {
            window.clearTimeout(closeTimer.current);
            closeTimer.current = null;
        }
    };

    const scheduleClose = () => {
        cancelClose();
        closeTimer.current = window.setTimeout(() => setOpen(false), 250);
    };

    useEffect(() => cancelClose, []);

    const show = open && unread > 0;

    return (
        <div
            ref={anchorRef}
            className={className}
            onMouseEnter={() => {
                cancelClose();

                if (unread > 0) {
                    setOpen(true);
                }
            }}
            onMouseLeave={scheduleClose}
            onFocus={() => {
                if (unread > 0) {
                    setOpen(true);
                }
            }}
            onBlur={(event) => {
                const next = event.relatedTarget;

                if (
                    next instanceof Node
                    && (anchorRef.current?.contains(next) || panelRef.current?.contains(next))
                ) {
                    return;
                }

                cancelClose();
                setOpen(false);
            }}
        >
            {children}
            {show ? (
                <UnreadMailMenu
                    panelRef={panelRef}
                    anchorRef={anchorRef}
                    placement={placement}
                    onMouseEnter={cancelClose}
                    onMouseLeave={scheduleClose}
                />
            ) : null}
        </div>
    );
}

function UnreadMailMenu({
    panelRef,
    anchorRef,
    placement,
    onMouseEnter,
    onMouseLeave,
}: {
    panelRef: RefObject<HTMLDivElement | null>;
    anchorRef: RefObject<HTMLDivElement | null>;
    placement: 'below' | 'end';
    onMouseEnter: () => void;
    onMouseLeave: () => void;
}) {
    const { t } = useTranslation('mail');
    const unread = useUnreadMail();
    const messages = useUnreadMailMessages();
    const countLabel = unread > 99 ? '99+' : String(unread);
    const moreUnread = messages.length > 0 && messages.length < unread;
    const [style, setStyle] = useState<CSSProperties>({ position: 'fixed', zIndex: 80 });

    useLayoutEffect(() => {
        const place = () => {
            const rect = anchorRef.current?.getBoundingClientRect();

            if (!rect) {
                return;
            }

            if (placement === 'end') {
                setStyle({
                    position: 'fixed',
                    top: Math.max(8, rect.top),
                    left: rect.right + 8,
                    zIndex: 80,
                });

                return;
            }

            setStyle({
                position: 'fixed',
                top: rect.bottom + 8,
                right: Math.max(8, window.innerWidth - rect.right),
                zIndex: 80,
            });
        };

        place();
        window.addEventListener('resize', place);
        window.addEventListener('scroll', place, true);

        return () => {
            window.removeEventListener('resize', place);
            window.removeEventListener('scroll', place, true);
        };
    }, [anchorRef, placement]);

    if (typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div
            ref={panelRef}
            style={style}
            onMouseEnter={onMouseEnter}
            onMouseLeave={onMouseLeave}
            onBlur={(event) => {
                const next = event.relatedTarget;

                if (
                    next instanceof Node
                    && (panelRef.current?.contains(next) || anchorRef.current?.contains(next))
                ) {
                    return;
                }

                onMouseLeave();
            }}
        >
            <div className="w-[min(22rem,calc(100vw-1.5rem))] overflow-hidden rounded-lg border border-red-200 bg-popover text-popover-foreground shadow-lg dark:border-red-900/70">
                <div className="flex items-center justify-between gap-3 border-b border-border px-3 py-2">
                    <p className="text-sm font-semibold">{t('unreadMail')}</p>
                    <span className="rounded-full bg-red-600 px-2 text-xs font-semibold leading-5 text-white">
                        {countLabel}
                    </span>
                </div>
                {messages.length > 0 ? (
                    <ul className="max-h-80 overflow-y-auto">
                        {messages.map((message) => {
                            const title = message.subject.trim() || t('noSubject');
                            const sender = message.from.trim() || t('unknownSender');

                            return (
                                <li
                                    key={message.id}
                                    className="flex items-start gap-3 border-b border-border px-3 py-2 last:border-b-0"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-sm font-medium text-foreground">
                                            {title}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {sender}
                                        </p>
                                    </div>
                                    <Link
                                        href={route('mailbox.index', {
                                            folder: 'inbox',
                                            message: message.id,
                                        })}
                                        className="inline-flex h-7 shrink-0 items-center rounded-md bg-red-600 px-2.5 text-xs font-semibold text-white hover:bg-red-700"
                                    >
                                        {t('viewEmail')}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                ) : (
                    <p className="px-3 py-3 text-sm text-muted-foreground">
                        {t('newEmail')}
                    </p>
                )}
                {messages.length === 0 || moreUnread ? (
                    <div className="border-t border-border px-3 py-2">
                        <Link
                            href={route('mailbox.index', { folder: 'inbox' })}
                            className="text-sm font-medium text-red-700 hover:underline dark:text-red-300"
                        >
                            {t('viewAllUnread')}
                        </Link>
                    </div>
                ) : null}
            </div>
        </div>,
        document.body,
    );
}
