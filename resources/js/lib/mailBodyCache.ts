export type CachedMailBody = {
    id: string;
    subject: string;
    from: string;
    to: string[];
    cc?: string[];
    bcc?: string[];
    received_at: string | null;
    sent_at: string | null;
    body: string;
    html?: string;
    images?: Array<{ name: string; src: string }>;
    attachments?: Array<{
        id: string;
        name: string;
        content_type: string;
        size: number;
        image: boolean;
    }>;
    has_attachments?: boolean;
    blocked_images?: boolean;
    cached?: boolean;
};

const DB_NAME = 'gateway-mail-bodies';
const STORE = 'bodies';
const MAX_MEMORY = 40;
const memory = new Map<string, CachedMailBody>();

function cacheKey(id: string, images: boolean): string {
    return `${id}:${images ? 'img' : 'safe'}`;
}

function remember(key: string, value: CachedMailBody): void {
    if (memory.has(key)) {
        memory.delete(key);
    }

    memory.set(key, value);

    while (memory.size > MAX_MEMORY) {
        const oldest = memory.keys().next().value;

        if (typeof oldest !== 'string') {
            break;
        }

        memory.delete(oldest);
    }
}

function openDb(): Promise<IDBDatabase | null> {
    if (typeof indexedDB === 'undefined') {
        return Promise.resolve(null);
    }

    return new Promise((resolve) => {
        const request = indexedDB.open(DB_NAME, 1);

        request.onupgradeneeded = () => {
            const db = request.result;

            if (!db.objectStoreNames.contains(STORE)) {
                db.createObjectStore(STORE);
            }
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => resolve(null);
    });
}

export async function readMailBodyCache(id: string, images = false): Promise<CachedMailBody | null> {
    const key = cacheKey(id, images);
    const local = memory.get(key);

    if (local) {
        remember(key, local);

        return local;
    }

    const db = await openDb();

    if (!db) {
        return null;
    }

    return new Promise((resolve) => {
        const tx = db.transaction(STORE, 'readonly');
        const request = tx.objectStore(STORE).get(key);

        request.onsuccess = () => {
            const value = request.result as CachedMailBody | undefined;

            if (value?.id) {
                remember(key, value);
                resolve(value);
                return;
            }

            resolve(null);
        };
        request.onerror = () => resolve(null);
    });
}

export async function writeMailBodyCache(body: CachedMailBody, images = false): Promise<void> {
    const key = cacheKey(body.id, images);
    remember(key, body);

    const db = await openDb();

    if (!db) {
        return;
    }

    await new Promise<void>((resolve) => {
        const tx = db.transaction(STORE, 'readwrite');
        tx.objectStore(STORE).put(body, key);
        tx.oncomplete = () => resolve();
        tx.onerror = () => resolve();
    });
}

export async function fetchMailBody(
    id: string,
    folder: string,
    images = false,
    prefetch: string[] = [],
): Promise<CachedMailBody> {
    const cached = await readMailBodyCache(id, images);

    if (cached) {
        return cached;
    }

    const params = new URLSearchParams({ folder });

    if (images) {
        params.set('images', '1');
    }

    if (prefetch.length > 0) {
        params.set('prefetch', prefetch.join(','));
    }

    const response = await fetch(`${route('mailbox.message', { message: id })}?${params.toString()}`, {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        const payload = (await response.json().catch(() => ({}))) as { error?: string };
        throw new Error(payload.error || 'That message could not be opened.');
    }

    const body = (await response.json()) as CachedMailBody;
    await writeMailBodyCache(body, images);

    return body;
}

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export async function syncMailbox(folder: string, full = false): Promise<void> {
    const response = await fetch(route('mailbox.sync'), {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': csrfToken(),
        },
        credentials: 'same-origin',
        body: JSON.stringify({ folder, full }),
    });

    if (!response.ok) {
        const payload = (await response.json().catch(() => ({}))) as { error?: string };
        throw new Error(payload.error || 'Microsoft 365 is limiting requests. Try again in a moment.');
    }
}
