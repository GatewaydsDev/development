import { useCallback, useEffect, useRef, useState } from 'react';

export type ScanDetection = {
    label: string;
    category: string;
    opening_type: string;
    size: string | null;
    width: number | null;
    height: number | null;
    x: number;
    y: number;
    x2: number;
    y2: number;
};

function csrf(): string {
    return decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
}

export function useDrawingScan() {
    const abortRef = useRef<AbortController | null>(null);
    const [active, setActive] = useState(false);
    const [categories, setCategories] = useState<string[]>([]);
    const [stepIndex, setStepIndex] = useState(0);
    const [detections, setDetections] = useState<ScanDetection[]>([]);
    const [highlight, setHighlight] = useState(false);
    const [message, setMessage] = useState<string | null>(null);
    const [configured, setConfigured] = useState(true);
    const steps = ['Opening the page', 'Reading the sheet', ...categories.map((name) => `Looking for ${name}`)];
    const reduceMotion = typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const step = !active
        ? ''
        : reduceMotion
            ? `Scanning ${categories.join(', ') || 'the page'}`
            : (steps[stepIndex % steps.length] ?? 'Scanning the page');

    useEffect(() => {
        if (!active || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        const timer = window.setInterval(() => {
            setStepIndex((current) => current + 1);
        }, 850);

        return () => window.clearInterval(timer);
    }, [active, categories.join('|')]);

    const stop = useCallback((clearMarks: boolean) => {
        abortRef.current?.abort();
        abortRef.current = null;
        setActive(false);
        setHighlight(false);

        if (clearMarks) {
            setDetections([]);
        }
    }, []);

    const cancel = useCallback(() => {
        stop(false);
        setMessage('Scan stopped.');
    }, [stop]);

    const reset = useCallback(() => {
        stop(true);
        setMessage(null);
    }, [stop]);

    const start = useCallback(async (input: { takeoffUuid: string; documentId: number; page: number; categories: string[] }) => {
        abortRef.current?.abort();
        const controller = new AbortController();
        abortRef.current = controller;
        setCategories(input.categories);
        setStepIndex(0);
        setActive(true);
        setHighlight(false);
        setDetections([]);
        setMessage(null);

        try {
            const response = await fetch(route('admin.takeoffs.documents.detections', [input.takeoffUuid, input.documentId]), {
                method: 'POST',
                credentials: 'same-origin',
                signal: controller.signal,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({ page: input.page, categories: input.categories }),
            });
            const payload = await response.json() as {
                configured?: boolean;
                message?: string | null;
                detections?: ScanDetection[];
            };

            if (controller.signal.aborted) {
                return;
            }

            const found = payload.detections ?? [];
            setConfigured(payload.configured !== false);
            setDetections(found);
            setHighlight(found.length > 0);
            setMessage(payload.message ?? (found.length > 0 ? null : 'No matching marks were found on this page.'));

            if (found.length > 0) {
                window.setTimeout(() => {
                    if (!controller.signal.aborted) {
                        setHighlight(false);
                    }
                }, 900);
            }
        } catch (error) {
            if (controller.signal.aborted || (error instanceof DOMException && error.name === 'AbortError')) {
                return;
            }

            setConfigured(true);
            setDetections([]);
            setMessage('The drawing could not be checked. Enter a mark by hand.');
        } finally {
            if (abortRef.current === controller) {
                abortRef.current = null;
                setActive(false);
            }
        }
    }, []);

    useEffect(() => () => abortRef.current?.abort(), []);

    return {
        active,
        step,
        categories,
        detections,
        highlight,
        message,
        configured,
        start,
        cancel,
        reset,
    };
}
