export type AppVersionPayload = {
    updating: boolean;
    version: string;
};

export const APP_VERSION_POLL_MS = 15_000;
export const APP_VERSION_FAST_POLL_MS = 3_000;
export const APP_VERSION_FAILURES_BEFORE_NOTICE = 2;

export function readMetaAppVersion(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    return document.querySelector('meta[name="app-version"]')?.getAttribute('content')?.trim() ?? '';
}

export function nextPollDelay(updating: boolean, failed: boolean): number {
    return updating || failed ? APP_VERSION_FAST_POLL_MS : APP_VERSION_POLL_MS;
}

export function shouldShowUpdatingNotice(
    updating: boolean,
    consecutiveFailures: number,
): boolean {
    return updating || consecutiveFailures >= APP_VERSION_FAILURES_BEFORE_NOTICE;
}

export function shouldReloadAfterUpdate(
    updating: boolean,
    version: string,
    initialVersion: string,
    sawUpdating: boolean,
): boolean {
    if (updating || version === '') {
        return false;
    }

    return sawUpdating || (initialVersion !== '' && version !== initialVersion);
}

export async function fetchAppVersion(): Promise<AppVersionPayload> {
    const response = await fetch('/api/app-version', {
        method: 'GET',
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
        },
    });

    if (response.status === 503) {
        throw Object.assign(new Error('updating'), { status: 503 });
    }

    if (!response.ok) {
        throw Object.assign(new Error('unavailable'), { status: response.status });
    }

    const payload = (await response.json()) as Partial<AppVersionPayload>;

    return {
        updating: payload.updating === true,
        version: typeof payload.version === 'string' ? payload.version : '',
    };
}
