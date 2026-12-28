export function unreadInboxHref(messageId?: string): string {
    return route('mailbox.index', {
        folder: 'inbox',
        status: 'unread',
        ...(messageId ? { message: messageId } : {}),
    });
}
