export const COMPOSE_SNAPSHOT_EVENT = 'gateway:compose-snapshot';
export const INSERT_COMPOSE_EVENT = 'gateway:insert-compose';
export const OPEN_COMPOSE_DRAFT_EVENT = 'gateway:open-compose-draft';

export type ComposeSnapshot = {
    open: boolean;
    to: string;
    subject: string;
    body: string;
    templateUuid: string;
    templateName: string;
    templateSubject: string;
    templateBody: string;
};

export type ComposeInsert = {
    subject: string;
    body: string;
};

let snapshot: ComposeSnapshot | null = null;

export function publishComposeSnapshot(next: ComposeSnapshot | null): void {
    snapshot = next;

    if (typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent(COMPOSE_SNAPSHOT_EVENT));
    }
}

export function readComposeSnapshot(): ComposeSnapshot | null {
    return snapshot;
}

export function insertIntoCompose(subject: string, body: string): 'inserted' | 'opened' {
    const detail: ComposeInsert = {
        subject: subject.slice(0, 255),
        body: body.slice(0, 20000),
    };

    if (snapshot?.open) {
        window.dispatchEvent(new CustomEvent(INSERT_COMPOSE_EVENT, { detail }));

        return 'inserted';
    }

    try {
        window.sessionStorage.setItem('gateway-mail-draft', JSON.stringify(detail));
    } catch {
        // The mailbox can still open a blank compose if storage is blocked.
    }

    if (/\/email\/?$/i.test(window.location.pathname)) {
        window.dispatchEvent(new CustomEvent(OPEN_COMPOSE_DRAFT_EVENT));

        return 'opened';
    }

    return 'opened';
}

export function draftHtml(body: string): string {
    const trimmed = body.trim();

    if (trimmed === '') {
        return '<p></p>';
    }

    if (/<[a-z][\s\S]*>/i.test(trimmed)) {
        return trimmed;
    }

    return trimmed
        .split(/\n{2,}/)
        .map((paragraph) => `<p>${escapeHtml(paragraph).replace(/\n/g, '<br>')}</p>`)
        .join('');
}

function escapeHtml(value: string): string {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}
