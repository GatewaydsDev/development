export function stopMailRowAction(event: { preventDefault: () => void; stopPropagation: () => void }): void {
    event.preventDefault();
    event.stopPropagation();
}

export function mailboxAddress(value: string): string {
    const match = String(value ?? '').match(/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i);

    return match ? match[0] : String(value ?? '').trim();
}

export function replyAllRecipients(
    message: { from?: string; to?: string[]; cc?: string[] },
    mailbox: string,
): { to: string; cc: string } {
    const own = mailboxAddress(mailbox).toLowerCase();
    const seen = new Set<string>();
    const keep = (value: string) => {
        const email = mailboxAddress(value).toLowerCase();

        if (email === '' || email === own || seen.has(email)) {
            return false;
        }

        seen.add(email);

        return true;
    };
    const addressed = Array.isArray(message?.to) ? message.to : [];
    const copiedOnMessage = Array.isArray(message?.cc) ? message.cc : [];
    const sender = mailboxAddress(message?.from ?? '');
    const fromUs = mailboxAddress(sender).toLowerCase() === own;
    const to = fromUs ? addressed.filter(keep) : [sender].filter(keep);
    const copied = fromUs ? copiedOnMessage : [...addressed, ...copiedOnMessage];

    return {
        to: to.map((value) => mailboxAddress(value)).join(', '),
        cc: copied.filter(keep).map((value) => mailboxAddress(value)).join(', '),
    };
}

export function replySubject(subject: string): string {
    const value = String(subject ?? '').trim();

    return /^\s*re\s*:/i.test(value) ? value : `RE: ${value || '(No subject)'}`;
}
