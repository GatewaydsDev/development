export function stopMailRowAction(event) {
    event.stopPropagation();
}

export function mailboxAddress(value) {
    const match = String(value ?? '').match(/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i);

    return match ? match[0] : String(value ?? '').trim();
}

export function replyAllRecipients(message, mailbox) {
    const own = mailboxAddress(mailbox).toLowerCase();
    const seen = new Set();
    const keep = (value) => {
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

export function replySubject(subject) {
    const value = String(subject ?? '').trim();

    return /^\s*re\s*:/i.test(value) ? value : `RE: ${value || '(No subject)'}`;
}

import { readFileSync } from 'node:fs';

export function mailAiSourcesUseStopPropagation() {
    const index = readFileSync(new URL('../../resources/js/Pages/Email/Index.tsx', import.meta.url), 'utf8');
    const menu = readFileSync(new URL('../../resources/js/Components/MailAiAssistant.tsx', import.meta.url), 'utf8');

    const helper = readFileSync(new URL('../../resources/js/lib/mailAiAssistant.ts', import.meta.url), 'utf8');

    return index.includes('MailAiAssistant')
        && !index.includes('ReplyAssist')
        && menu.includes('stopMailRowAction')
        && menu.includes('onClick={stopMailRowAction}')
        && helper.includes('event.stopPropagation()')
        && !helper.includes('preventDefault');
}
