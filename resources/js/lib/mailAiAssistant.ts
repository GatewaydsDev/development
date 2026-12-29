export function stopMailRowAction(event: { stopPropagation: () => void }): void {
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

export function forwardSubject(subject: string): string {
    const value = String(subject ?? '').trim();

    return /^\s*fw\s*:/i.test(value) ? value : `FW: ${value || '(No subject)'}`;
}

export function splitAddresses(value: string): string[] {
    return String(value ?? '')
        .split(/[,;]+/)
        .map((item) => mailboxAddress(item))
        .filter((item) => item !== '');
}

export function joinAddresses(values: string[]): string {
    const seen = new Set<string>();
    const kept: string[] = [];

    for (const value of values) {
        const email = mailboxAddress(value);
        const key = email.toLowerCase();

        if (email === '' || seen.has(key)) {
            continue;
        }

        seen.add(key);
        kept.push(email);
    }

    return kept.join(', ');
}

export function toggleAddress(list: string, email: string): string {
    const next = mailboxAddress(email);
    const current = splitAddresses(list);
    const key = next.toLowerCase();

    if (next === '') {
        return joinAddresses(current);
    }

    if (current.some((item) => item.toLowerCase() === key)) {
        return joinAddresses(current.filter((item) => item.toLowerCase() !== key));
    }

    return joinAddresses([...current, next]);
}

export function threadCandidates(
    message: { from?: string; to?: string[]; cc?: string[] },
    mailbox: string,
    saved: Array<{ email?: string; name?: string | null }> = [],
): Array<{ email: string; label: string }> {
    const own = mailboxAddress(mailbox).toLowerCase();
    const seen = new Set<string>();
    const items: Array<{ email: string; label: string }> = [];
    const add = (value: string, label = '') => {
        const email = mailboxAddress(value);
        const key = email.toLowerCase();

        if (email === '' || key === own || seen.has(key)) {
            return;
        }

        seen.add(key);
        items.push({
            email,
            label: label.trim() !== '' ? label.trim() : email,
        });
    };

    add(message.from ?? '', String(message.from ?? '').replace(/<[^>]+>/, '').trim());

    for (const value of [...(message.to ?? []), ...(message.cc ?? [])]) {
        add(value, String(value).replace(/<[^>]+>/, '').trim());
    }

    for (const recipient of saved) {
        add(recipient.email ?? '', recipient.name ?? '');
    }

    return items;
}
