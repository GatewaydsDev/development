import { router } from '@inertiajs/react';
import { LoaderCircleIcon } from 'lucide-react';
import { useEffect, useState } from 'react';

type NoticeKind = 'saving' | 'dashboard' | 'two-factor' | 'sending-mail' | 'reading' | 'loading-file';

const counts: Record<NoticeKind, number> = { saving: 0, dashboard: 0, 'two-factor': 0, 'sending-mail': 0, reading: 0, 'loading-file': 0 };
let pending = 0;
let noticeKind: NoticeKind = 'saving';
let progressPercent: number | null = null;
let progressLabel = '';
const listeners = new Set<() => void>();
const savingVisits = new WeakMap<object, NoticeKind>();

const notify = () => {
    listeners.forEach((listener) => listener());
};

const publish = (kind: NoticeKind, delta: number) => {
    counts[kind] = Math.max(0, counts[kind] + delta);
    pending = counts.saving + counts.dashboard + counts['two-factor'] + counts['sending-mail'] + counts.reading + counts['loading-file'];
    if (counts['sending-mail'] > 0) {
        noticeKind = 'sending-mail';
    } else if (counts['loading-file'] > 0) {
        noticeKind = 'loading-file';
    } else if (counts.saving > 0) {
        noticeKind = 'saving';
    } else if (counts.reading > 0) {
        noticeKind = 'reading';
    } else if (counts['two-factor'] > 0) {
        noticeKind = 'two-factor';
    } else if (counts.dashboard > 0) {
        noticeKind = 'dashboard';
    }
    notify();
};

export function beginSaving(kind: NoticeKind = 'saving') {
    if (pending === 0) {
        progressPercent = null;
        progressLabel = '';
    }

    publish(kind, 1);
}

export function reportSaving(percent: number, label: string) {
    const next = Math.max(progressPercent ?? 0, Math.min(100, Math.round(percent)));
    progressPercent = next;
    progressLabel = label;
    notify();
}

export function endSaving(kind: NoticeKind = 'saving') {
    publish(kind, -1);

    if (pending === 0) {
        progressPercent = null;
        progressLabel = '';
    }
}

const visitPath = (url: string | URL) => {
    if (typeof url !== 'string') {
        return url.pathname;
    }

    try {
        return new URL(url, window.location.origin).pathname;
    } catch {
        return url;
    }
};

const noticeForVisit = (visit: { method: string; url: string | URL; prefetch?: boolean }): NoticeKind | null => {
    if ('prefetch' in visit && visit.prefetch) {
        return null;
    }

    const method = visit.method.toLowerCase();
    const path = visitPath(visit.url).replace(/\/+$/, '') || '/';

    const matches = (name: string) => path === `/${name}` || path.endsWith(`/${name}`);

    if (method === 'get' && matches('two-factor')) {
        return 'two-factor';
    }

    if (method === 'post' && matches('login')) {
        return null;
    }

    if (method === 'post' && path === '/email') {
        return 'sending-mail';
    }

    if (method === 'post' && path === '/two-factor') {
        return 'dashboard';
    }

    if (method === 'post' && path === '/two-factor/send') {
        return 'two-factor';
    }

    if (method !== 'post' && method !== 'put' && method !== 'patch') {
        return null;
    }

    if (matches('logout') || matches('register') || matches('forgot-password') || matches('reset-password') || matches('confirm-password')) {
        return null;
    }

    return 'saving';
};

export default function SavingNotice() {
    const [pendingSaves, setPendingSaves] = useState(pending);
    const [kind, setKind] = useState<NoticeKind>(noticeKind);
    const [percent, setPercent] = useState<number | null>(progressPercent);
    const [label, setLabel] = useState(progressLabel);
    const [visible, setVisible] = useState(false);
    const saving = pendingSaves > 0;

    useEffect(() => {
        const sync = () => {
            setPendingSaves(pending);
            setKind(noticeKind);
            setPercent(progressPercent);
            setLabel(progressLabel);
        };
        listeners.add(sync);
        const stopStart = router.on('start', (event) => {
            const visit = event.detail.visit;
            const nextKind = noticeForVisit(visit);

            if (!nextKind || savingVisits.has(visit)) {
                return;
            }

            savingVisits.set(visit, nextKind);
            beginSaving(nextKind);
        });
        const stopFinish = router.on('finish', (event) => {
            const visit = event.detail.visit;
            const current = savingVisits.get(visit);

            if (!current) {
                return;
            }

            savingVisits.delete(visit);
            endSaving(current);
        });

        return () => {
            listeners.delete(sync);
            stopStart();
            stopFinish();
        };
    }, []);

    useEffect(() => {
        if (!saving) {
            setVisible(false);

            return;
        }

        if (kind === 'dashboard' || kind === 'two-factor') {
            setVisible(true);

            return;
        }

        const timer = window.setTimeout(() => setVisible(true), 200);

        return () => window.clearTimeout(timer);
    }, [saving, kind]);

    if (!visible) {
        return null;
    }

    return (
        <div
            className="fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/55 p-4"
            role="alertdialog"
            aria-modal="true"
            aria-live="assertive"
            aria-busy="true"
            aria-labelledby="saving-notice-title"
            aria-describedby="saving-notice-description"
        >
            <div className={`w-full rounded-xl border border-border bg-background px-6 py-6 text-center shadow-2xl ${percent === null ? 'max-w-sm' : 'max-w-lg'}`}>
                <LoaderCircleIcon className="mx-auto size-8 animate-spin text-emerald-700 dark:text-emerald-300" />
                <p id="saving-notice-title" className="mt-3 text-base font-semibold text-foreground">
                    {kind === 'dashboard'
                        ? 'Please wait loading dashboard'
                        : kind === 'two-factor'
                          ? 'Please wait loading the 2 factor'
                          : kind === 'sending-mail'
                            ? 'Sending your email'
                            : kind === 'loading-file'
                              ? 'Please wait loading the file'
                              : kind === 'reading'
                                ? 'Reading updates'
                                : 'Saving data'}
                </p>
                {percent === null ? (
                    <p id="saving-notice-description" className="mt-1 text-sm text-muted-foreground">
                        {kind === 'sending-mail'
                            ? 'Please wait. Your message, recipients, and attachments are being saved, and then the email is sent.'
                            : kind === 'reading'
                              ? 'Please wait. Expense changes from another signed-in device are loading.'
                              : 'Please wait.'}
                    </p>
                ) : (
                    <div id="saving-notice-description" className="mt-4">
                        <p className="text-5xl font-semibold tabular-nums text-foreground">{percent}%</p>
                        <div
                            className="mt-4 h-4 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            aria-valuenow={percent}
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-label={kind === 'loading-file' ? 'File read progress' : 'Saving progress'}
                        >
                            <div className="h-full rounded-full bg-emerald-600 transition-[width] duration-300 ease-out" style={{ width: `${percent}%` }} />
                        </div>
                        {kind === 'loading-file' ? (
                            label && label !== 'Please wait loading the file' ? <p className="mt-3 text-sm text-muted-foreground">{label}</p> : null
                        ) : (
                            <p className="mt-3 text-sm text-muted-foreground">{label || 'Saving the takeoff'}</p>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}
