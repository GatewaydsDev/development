import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import TextInput from '@/Components/TextInput';
import { useEffect, useState } from 'react';

type Source = {
    document: string | null;
    page: number | null;
    drawing_number: string | null;
    schedule_row: number | null;
    value: string | null;
    source_text: string | null;
    note: string | null;
};

type Discrepancy = {
    id: number;
    uuid: string;
    door_number: string | null;
    check_label: string;
    kind: string;
    drawing_reference: string | null;
    page_number: number | null;
    source_a: Source;
    source_b: Source;
    description: string;
    severity: string;
    recommended_action: string;
    verification_status: string;
    resolution_status: string;
    resolution_note: string | null;
};

type CrossPayload = {
    reference: {
        created_at: string | null;
        compared: Array<{ id: number; filename: string; roles: string[] }>;
        skipped: Array<{ id: number; filename: string; reason: string }>;
        checks: Array<{ label: string; ran: boolean; reason: string | null }>;
    } | null;
    counts?: { open: number; resolved: number; high: number };
    discrepancies: Discrepancy[];
};

const csrf = () => decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');

const sourceLine = (source: Source) => {
    const place = [source.drawing_number, source.page ? `p. ${source.page}` : null, source.schedule_row ? `row ${source.schedule_row}` : null].filter(Boolean).join(' · ');

    return [source.document, place, source.value || source.note || 'Not shown'].filter(Boolean).join(' — ');
};

export default function CrossReferenceDialog({
    takeoffUuid,
    open,
    onOpenChange,
}: {
    takeoffUuid: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [payload, setPayload] = useState<CrossPayload | null>(null);
    const [running, setRunning] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [selected, setSelected] = useState<string | null>(null);
    const [note, setNote] = useState('');

    const load = async () => {
        const response = await fetch(route('admin.takeoffs.cross-reference.show', takeoffUuid), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!response.ok) {
            setError('The discrepancy report could not be loaded.');

            return;
        }

        setPayload(await response.json() as CrossPayload);
    };

    useEffect(() => {
        if (!open) {
            return;
        }

        void load();
    }, [open, takeoffUuid]);

    const send = async (url: string, method: string, body: Record<string, string | null>) => {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrf(),
            },
            body: JSON.stringify(body),
        });
        const payload = await response.json().catch(() => null) as CrossPayload & { message?: string; errors?: { resolution_note?: string[] } } | null;

        if (!response.ok) {
            setError(payload?.errors?.resolution_note?.[0] ?? payload?.message ?? 'The discrepancy report could not be saved.');

            return;
        }

        if (payload && 'reference' in payload) {
            setPayload(payload);
        }
    };

    const run = async () => {
        setRunning(true);
        setError(null);

        try {
            await send(route('admin.takeoffs.cross-reference.store', takeoffUuid), 'POST', {});
        } finally {
            setRunning(false);
        }
    };

    const update = (row: Discrepancy, body: Record<string, string | null>) => {
        setError(null);
        void send(route('admin.takeoffs.cross-discrepancies.update', [takeoffUuid, row.uuid]), 'PATCH', body);
    };

    const active = payload?.discrepancies.find((row) => row.uuid === selected) ?? null;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-5xl">
                <DialogHeader>
                    <DialogTitle>Drawing cross-check</DialogTitle>
                    <DialogDescription>
                        Compares analyzed drawings on this takeoff. A conflict stays open, with both source values, until someone verifies it and writes a resolution note.
                    </DialogDescription>
                </DialogHeader>
                {error ? <p className="text-sm text-destructive">{error}</p> : null}
                {payload?.reference ? (
                    <div className="grid gap-2 text-sm text-muted-foreground">
                        {payload.reference.compared.length === 0 ? (
                            <div className="grid gap-1">
                                <p className="text-foreground">Analyze each drawing before the cross-check can compare them.</p>
                                {payload.reference.skipped.map((file) => (
                                    <p key={file.id}>{file.filename}. Open that drawing and choose Analyze drawing. Run the cross-check again after the read finishes.</p>
                                ))}
                            </div>
                        ) : (
                            <p>
                                Compared {payload.reference.created_at}. {payload.counts?.open ?? 0} open, {payload.counts?.high ?? 0} high, {payload.counts?.resolved ?? 0} resolved.
                            </p>
                        )}
                        {payload.reference.compared.length > 0 && payload.reference.skipped.length > 0 ? (
                            <p>{payload.reference.skipped.map((file) => `${file.filename}: ${file.reason}`).join(' ')}</p>
                        ) : null}
                        {payload.reference.compared.length > 0 && payload.reference.checks.some((check) => !check.ran) ? (
                            <p>{payload.reference.checks.filter((check) => !check.ran).map((check) => check.reason).join(' ')}</p>
                        ) : null}
                    </div>
                ) : <p className="text-sm text-muted-foreground">Analyze each drawing first. This report compares those reads and does not change the schedule.</p>}
                {payload && payload.discrepancies.length > 0 ? (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    <th className="py-2 pr-3">Door</th>
                                    <th className="py-2 pr-3">Check</th>
                                    <th className="py-2 pr-3">Severity</th>
                                    <th className="py-2 pr-3">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {payload.discrepancies.map((row) => (
                                    <tr key={row.uuid} className="border-b align-top">
                                        <td className="py-2 pr-3 font-medium">{row.door_number || 'Blank'}</td>
                                        <td className="py-2 pr-3">
                                            <p>{row.check_label}</p>
                                            <p className="text-muted-foreground">{[row.drawing_reference, row.page_number ? `p. ${row.page_number}` : null].filter(Boolean).join(' · ')}</p>
                                        </td>
                                        <td className={`py-2 pr-3 ${row.severity === 'high' ? 'text-destructive' : ''}`}>{row.severity}</td>
                                        <td className="py-2">
                                            <button type="button" className="text-indigo-700" onClick={() => { setSelected(row.uuid); setNote(row.resolution_note ?? ''); setError(null); }}>
                                                {row.resolution_status === 'resolved' ? 'Resolved' : row.verification_status === 'verified' ? 'Verified' : 'Open'}
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : null}
                {active ? (
                    <div className="grid gap-2 rounded-md border p-3 text-sm">
                        <p>{active.description}</p>
                        <p><span className="text-muted-foreground">Document A: </span>{sourceLine(active.source_a)}</p>
                        {active.source_a.source_text ? <p className="text-muted-foreground">Source text: {active.source_a.source_text}</p> : null}
                        <p><span className="text-muted-foreground">Document B: </span>{sourceLine(active.source_b)}</p>
                        {active.source_b.source_text ? <p className="text-muted-foreground">Source text: {active.source_b.source_text}</p> : null}
                        <p>{active.recommended_action}</p>
                        <label className="text-sm">Resolution note
                            <TextInput className="mt-1 w-full" value={note} onChange={(event) => setNote(event.target.value)} />
                        </label>
                        <div className="flex flex-wrap justify-end gap-2">
                            <Button type="button" variant="outline" className="rounded-lg" onClick={() => update(active, { verification_status: active.verification_status === 'verified' ? 'unverified' : 'verified', resolution_status: 'open' })}>
                                {active.verification_status === 'verified' ? 'Mark unverified' : 'Verify'}
                            </Button>
                            {active.resolution_status === 'resolved' ? (
                                <Button type="button" variant="outline" className="rounded-lg" onClick={() => update(active, { resolution_status: 'open', resolution_note: note })}>Reopen</Button>
                            ) : (
                                <Button type="button" className="rounded-lg" disabled={note.trim() === ''} onClick={() => update(active, { resolution_status: 'resolved', resolution_note: note })}>Mark resolved</Button>
                            )}
                        </div>
                    </div>
                ) : null}
                <div className="flex justify-end">
                    <Button type="button" className="rounded-lg" disabled={running} onClick={run}>
                        {running ? 'Comparing drawings' : 'Run cross-check'}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
