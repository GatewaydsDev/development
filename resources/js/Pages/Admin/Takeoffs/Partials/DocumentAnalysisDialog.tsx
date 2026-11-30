import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import TextInput from '@/Components/TextInput';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

type AnalysisItem = {
    id: number;
    page: number;
    schedule_row: number | null;
    drawing_number: string | null;
    door_number: string | null;
    asset_id: string | null;
    door_type: string | null;
    frame_type: string | null;
    frame_material: string | null;
    frame_profile: string | null;
    door_material: string | null;
    opening_width: string | null;
    active_leaf_width: string | null;
    inactive_leaf_width: string | null;
    height: string | null;
    thickness: string | null;
    fire_rating: string | null;
    head_detail: string | null;
    jamb_detail: string | null;
    hardware_set: string | null;
    threshold: string | null;
    specification_section: string | null;
    manufacturer: string | null;
    comments: string | null;
    assembly: string | null;
    leaf_count: number | null;
    width_discrepancy: boolean;
    missing_fields: string[];
    specialty: string[];
    source_text: string | null;
    verification_status: string;
    counted: boolean;
};

type Summary = {
    openings: number;
    leaves: number;
    leaves_undetermined: number;
    single: number;
    double: number;
    coiling: number;
    unknown_assembly: number;
    stainless_steel: number;
    hollow_metal: number;
    aluminum: number;
    blast: number;
    watertight: number;
    fire_rated: number;
    other_specialty: number;
    incomplete: number;
    discrepancy: boolean;
    discrepancy_notes: string[];
    material_groups: Array<{ material: string; type: string; openings: number; leaves: number }>;
    manufacturer_groups: Array<{ manufacturer: string; openings: number }>;
};

type AnalysisPayload = {
    run: {
        id: number;
        status: string;
        mode: string | null;
        pages_total: number;
        pages_done: number;
        error: string | null;
        verified_at: string | null;
    } | null;
    summary: Summary | null;
    pages: Array<{ page: number; review_note: string | null }>;
    items: AnalysisItem[];
};

const totals: Array<[keyof Summary, string]> = [
    ['openings', 'Openings'],
    ['leaves', 'Physical leaves'],
    ['single', 'Single-leaf'],
    ['double', 'Double-leaf'],
    ['stainless_steel', 'Stainless steel'],
    ['hollow_metal', 'Hollow metal'],
    ['aluminum', 'Aluminum'],
    ['blast', 'Blast'],
    ['watertight', 'Watertight'],
    ['fire_rated', 'Fire-rated'],
    ['coiling', 'Coiling'],
    ['other_specialty', 'Other specialty'],
];

const csrf = () => decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');

const draftFrom = (item: AnalysisItem) => ({
    door_number: item.door_number ?? '',
    asset_id: item.asset_id ?? '',
    assembly: item.assembly ?? 'unknown',
    door_type: item.door_type ?? '',
    door_material: item.door_material ?? '',
    frame_type: item.frame_type ?? '',
    frame_material: item.frame_material ?? '',
    frame_profile: item.frame_profile ?? '',
    opening_width: item.opening_width ?? '',
    active_leaf_width: item.active_leaf_width ?? '',
    inactive_leaf_width: item.inactive_leaf_width ?? '',
    height: item.height ?? '',
    thickness: item.thickness ?? '',
    fire_rating: item.fire_rating ?? '',
    head_detail: item.head_detail ?? '',
    jamb_detail: item.jamb_detail ?? '',
    hardware_set: item.hardware_set ?? '',
    threshold: item.threshold ?? '',
    specification_section: item.specification_section ?? '',
    manufacturer: item.manufacturer ?? '',
    comments: item.comments ?? '',
});

export default function DocumentAnalysisDialog({
    takeoffUuid,
    documentId,
    open,
    onOpenChange,
}: {
    takeoffUuid: string;
    documentId: number | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [payload, setPayload] = useState<AnalysisPayload | null>(null);
    const [starting, setStarting] = useState(false);
    const [watch, setWatch] = useState(0);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [editing, setEditing] = useState<number | null>(null);
    const [draft, setDraft] = useState<ReturnType<typeof draftFrom> | null>(null);
    const autoStarted = useRef(false);
    const continued = useRef(false);

    const load = async () => {
        if (!documentId) {
            return;
        }

        const response = await fetch(route('admin.takeoffs.documents.analysis.show', [takeoffUuid, documentId]), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!response.ok) {
            setError('The analysis could not be loaded.');

            return;
        }

        const body = await response.json() as AnalysisPayload;
        setPayload(body);

        return body;
    };

    useEffect(() => {
        if (!open) {
            return;
        }

        let timer = 0;
        let stopped = false;

        const tick = async () => {
            const body = await load();

            if (stopped) {
                return;
            }

            const status = body?.run?.status;

            if (status === 'queued' || status === 'running' || body?.run == null) {
                timer = window.setTimeout(() => void tick(), 500);
            }
        };

        void tick();

        return () => {
            stopped = true;
            window.clearTimeout(timer);
        };
    }, [open, documentId, takeoffUuid, watch]);

    const running = payload?.run?.status === 'queued' || payload?.run?.status === 'running';
    const summary = payload?.summary;
    const pagesTotal = payload?.run?.pages_total ?? 0;
    const pagesDone = payload?.run?.pages_done ?? 0;
    const waiting = starting || (running && pagesTotal === 0);
    const serverPercent = payload?.run?.status === 'completed'
        ? 100
        : pagesTotal > 0
            ? Math.min(99, Math.round((pagesDone / pagesTotal) * 100))
            : 0;
    const [shown, setShown] = useState(0);
    const startedAt = useRef<number | null>(null);
    const showProgress = starting || running || saving || pagesTotal > 0 || payload?.run?.status === 'completed';

    useEffect(() => {
        if (!open) {
            startedAt.current = null;
            setShown(0);

            return;
        }

        if (payload?.run?.status === 'completed') {
            setShown(100);

            return;
        }

        if (!running && !starting) {
            return;
        }

        startedAt.current ??= Date.now();
        const timer = window.setInterval(() => {
            const elapsed = Date.now() - (startedAt.current ?? Date.now());
            const moving = Math.min(90, 4 + Math.round(elapsed / 280));
            setShown((current) => Math.max(current, serverPercent, moving));
        }, 200);

        return () => window.clearInterval(timer);
    }, [open, running, starting, serverPercent, payload?.run?.status]);

    const send = async (url: string, method: string, body: Record<string, unknown>) => {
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

        if (!response.ok) {
            throw new Error('The request could not be saved.');
        }

        return response.json();
    };

    const start = async () => {
        if (!documentId) {
            return;
        }

        setStarting(true);
        setError(null);

        try {
            await send(route('admin.takeoffs.documents.analysis.store', [takeoffUuid, documentId]), 'POST', {});
            setWatch((value) => value + 1);
            await load();
        } catch {
            setError('The analysis could not be started.');
        } finally {
            setStarting(false);
        }
    };

    useEffect(() => {
        setPayload(null);
        autoStarted.current = false;
        continued.current = false;
    }, [documentId]);

    useEffect(() => {
        if (!open) {
            autoStarted.current = false;
            continued.current = false;

            return;
        }

        if (!documentId || !payload || autoStarted.current || starting || running) {
            return;
        }

        if (payload.run?.status === 'completed') {
            return;
        }

        autoStarted.current = true;
        void start();
    }, [open, documentId, payload, starting, running]);

    useEffect(() => {
        if (!open || !documentId || !payload || continued.current || starting || running || saving) {
            return;
        }

        if (payload.run?.status !== 'completed') {
            return;
        }

        continued.current = true;
        setSaving(true);
        setError(null);

        void send(route('admin.takeoffs.documents.inventory.save', [takeoffUuid, documentId]), 'POST', {})
            .then(() => {
                window.setTimeout(() => {
                    onOpenChange(false);
                    router.visit(route('admin.takeoffs.analysis', takeoffUuid));
                }, 700);
            })
            .catch(() => {
                continued.current = false;
                setSaving(false);
                setError('The door schedule could not be opened.');
            });
    }, [open, documentId, payload, starting, running, saving, takeoffUuid]);

    const saveRow = async () => {
        if (!draft || editing === null) {
            return;
        }

        setError(null);

        try {
            await send(route('admin.takeoffs.extracted-items.update', [takeoffUuid, editing]), 'PUT', {
                ...draft,
                assembly: draft.assembly || null,
            });
            setEditing(null);
            await load();
        } catch {
            setError('The correction could not be saved.');
        }
    };

    const saveInventory = async () => {
        if (!documentId) {
            return;
        }

        setSaving(true);
        setError(null);

        try {
            await send(route('admin.takeoffs.documents.inventory.save', [takeoffUuid, documentId]), 'POST', {});
            await load();
        } catch {
            setError('The verified takeoff could not be saved.');
        } finally {
            setSaving(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-5xl">
                <DialogHeader>
                    <DialogTitle>Door schedule inventory</DialogTitle>
                    <DialogDescription>
                        This reads the drawing already open in the workspace. When the read finishes, the door schedule opens.
                    </DialogDescription>
                </DialogHeader>
                {error ? <p className="text-sm text-destructive">{error}</p> : null}
                {payload?.run ? (
                    <div className="grid gap-2">
                        <div className="flex items-end justify-between gap-3">
                            <p className="text-3xl font-semibold tabular-nums text-foreground">{shown}%</p>
                            <p className="pb-1 text-sm text-muted-foreground">
                                {saving ? 'Saving the analysis' : waiting ? 'Opening the PDF' : payload.run.status === 'completed' ? 'Opening the door schedule' : payload.run.status === 'failed' ? 'Stopped' : 'Reading'}
                                {pagesTotal > 0 ? ` ${pagesDone} of ${pagesTotal} pages` : ''}
                                {payload.run.verified_at ? ` Verified ${payload.run.verified_at}.` : ''}
                            </p>
                        </div>
                        {showProgress ? (
                            <div className="relative h-3 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuenow={shown} aria-valuemin={0} aria-valuemax={100} aria-label="Drawing analysis progress">
                                <div className={`h-full rounded-full transition-[width] duration-300 ease-out ${payload.run.status === 'failed' ? 'bg-destructive' : 'bg-emerald-600'}`} style={{ width: `${shown}%` }} />
                            </div>
                        ) : null}
                        {payload.run.error ? <p className="text-sm text-destructive">{payload.run.error}</p> : null}
                    </div>
                ) : (
                    <div className="grid gap-2">
                        <p className="text-sm text-muted-foreground">{starting ? 'Waiting to start' : 'This drawing has not been analyzed yet.'}</p>
                        {starting ? (
                            <div className="grid gap-2">
                                <p className="text-3xl font-semibold tabular-nums text-foreground">0%</p>
                                <div className="relative h-3 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuenow={0} aria-valuemin={0} aria-valuemax={100} aria-label="Drawing analysis progress">
                                    <div className="h-full rounded-full bg-emerald-600" style={{ width: '0%' }} />
                                </div>
                            </div>
                        ) : null}
                    </div>
                )}
                {summary && summary.openings > 0 ? (
                    <div className="grid gap-3">
                        {summary.discrepancy ? (
                            <div className="rounded-md border border-destructive/40 p-3 text-sm text-destructive">
                                {summary.discrepancy_notes.map((note) => <p key={note}>{note}</p>)}
                            </div>
                        ) : <p className="text-sm text-muted-foreground">The opening total matches the schedule rows.</p>}
                        <dl className="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                            {totals.map(([key, label]) => (
                                <div key={key}>
                                    <dt className="text-muted-foreground">{label}</dt>
                                    <dd className="font-medium">{typeof summary[key] === 'number' ? summary[key] : 0}</dd>
                                </div>
                            ))}
                        </dl>
                        {summary.incomplete > 0 ? <p className="text-sm text-muted-foreground">{summary.incomplete} openings are missing information.</p> : null}
                        {summary.material_groups.length > 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {summary.material_groups.map((group) => `${group.material} ${group.type}: ${group.openings}`).join(' · ')}
                            </p>
                        ) : null}
                        {summary.manufacturer_groups.length > 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {summary.manufacturer_groups.map((group) => `${group.manufacturer}: ${group.openings}`).join(' · ')}
                            </p>
                        ) : null}
                    </div>
                ) : null}
                {payload && payload.items.length > 0 ? (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    <th className="py-2 pr-3">Opening</th>
                                    <th className="py-2 pr-3">Page</th>
                                    <th className="py-2 pr-3">Assembly</th>
                                    <th className="py-2 pr-3">Leaves</th>
                                    <th className="py-2 pr-3">Width</th>
                                    <th className="py-2 pr-3"></th>
                                </tr>
                            </thead>
                            <tbody>
                                {payload.items.map((item) => (
                                    <tr key={item.id} className="border-b align-top">
                                        <td className="py-2 pr-3">
                                            <p className="font-medium">{item.door_number || 'Blank'}</p>
                                            <p className="text-muted-foreground">{[item.door_type, item.door_material].filter(Boolean).join(' · ')}</p>
                                            {item.missing_fields?.length ? <p className="text-destructive">Missing {item.missing_fields.join(', ')}</p> : null}
                                        </td>
                                        <td className="py-2 pr-3">{item.drawing_number ? `${item.drawing_number} · ` : ''}p. {item.page}{item.schedule_row ? ` row ${item.schedule_row}` : ''}</td>
                                        <td className="py-2 pr-3">{item.assembly || '—'}</td>
                                        <td className="py-2 pr-3">{item.counted ? (item.leaf_count ?? '—') : 'Not counted'}</td>
                                        <td className="py-2 pr-3">{item.opening_width || '—'}{item.width_discrepancy ? ' Check widths' : ''}</td>
                                        <td className="py-2">
                                            <button type="button" className="text-indigo-700" onClick={() => { setEditing(item.id); setDraft(draftFrom(item)); }}>Correct</button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : null}
                {draft && editing !== null ? (
                    <form className="grid gap-2 sm:grid-cols-3" onSubmit={(event) => { event.preventDefault(); saveRow(); }}>
                        <label className="text-sm">Opening<TextInput className="mt-1 w-full" value={draft.door_number} onChange={(event) => setDraft({ ...draft, door_number: event.target.value })} /></label>
                        <label className="text-sm">Asset ID<TextInput className="mt-1 w-full" value={draft.asset_id} onChange={(event) => setDraft({ ...draft, asset_id: event.target.value })} /></label>
                        <label className="text-sm">Assembly
                            <select className="mt-1 h-12 w-full rounded-md border-gray-300 text-sm" value={draft.assembly} onChange={(event) => setDraft({ ...draft, assembly: event.target.value })}>
                                <option value="single">Single leaf</option>
                                <option value="double">Double leaf</option>
                                <option value="coiling">Coiling assembly</option>
                                <option value="unknown">Not shown</option>
                            </select>
                        </label>
                        <label className="text-sm">Opening width<TextInput className="mt-1 w-full" value={draft.opening_width} onChange={(event) => setDraft({ ...draft, opening_width: event.target.value })} /></label>
                        <label className="text-sm">Active leaf<TextInput className="mt-1 w-full" value={draft.active_leaf_width} onChange={(event) => setDraft({ ...draft, active_leaf_width: event.target.value })} /></label>
                        <label className="text-sm">Inactive leaf<TextInput className="mt-1 w-full" value={draft.inactive_leaf_width} onChange={(event) => setDraft({ ...draft, inactive_leaf_width: event.target.value })} /></label>
                        <label className="text-sm">Height<TextInput className="mt-1 w-full" value={draft.height} onChange={(event) => setDraft({ ...draft, height: event.target.value })} /></label>
                        <label className="text-sm">Thickness<TextInput className="mt-1 w-full" value={draft.thickness} onChange={(event) => setDraft({ ...draft, thickness: event.target.value })} /></label>
                        <label className="text-sm">Door type<TextInput className="mt-1 w-full" value={draft.door_type} onChange={(event) => setDraft({ ...draft, door_type: event.target.value })} /></label>
                        <label className="text-sm">Door material<TextInput className="mt-1 w-full" value={draft.door_material} onChange={(event) => setDraft({ ...draft, door_material: event.target.value })} /></label>
                        <label className="text-sm">Frame type<TextInput className="mt-1 w-full" value={draft.frame_type} onChange={(event) => setDraft({ ...draft, frame_type: event.target.value })} /></label>
                        <label className="text-sm">Frame material<TextInput className="mt-1 w-full" value={draft.frame_material} onChange={(event) => setDraft({ ...draft, frame_material: event.target.value })} /></label>
                        <label className="text-sm">Frame profile<TextInput className="mt-1 w-full" value={draft.frame_profile} onChange={(event) => setDraft({ ...draft, frame_profile: event.target.value })} /></label>
                        <label className="text-sm">Fire rating<TextInput className="mt-1 w-full" value={draft.fire_rating} onChange={(event) => setDraft({ ...draft, fire_rating: event.target.value })} /></label>
                        <label className="text-sm">Hardware set<TextInput className="mt-1 w-full" value={draft.hardware_set} onChange={(event) => setDraft({ ...draft, hardware_set: event.target.value })} /></label>
                        <label className="text-sm">Threshold<TextInput className="mt-1 w-full" value={draft.threshold} onChange={(event) => setDraft({ ...draft, threshold: event.target.value })} /></label>
                        <label className="text-sm">Head detail<TextInput className="mt-1 w-full" value={draft.head_detail} onChange={(event) => setDraft({ ...draft, head_detail: event.target.value })} /></label>
                        <label className="text-sm">Jamb detail<TextInput className="mt-1 w-full" value={draft.jamb_detail} onChange={(event) => setDraft({ ...draft, jamb_detail: event.target.value })} /></label>
                        <label className="text-sm">Manufacturer<TextInput className="mt-1 w-full" value={draft.manufacturer} onChange={(event) => setDraft({ ...draft, manufacturer: event.target.value })} /></label>
                        <label className="text-sm sm:col-span-2">Specification<TextInput className="mt-1 w-full" value={draft.specification_section} onChange={(event) => setDraft({ ...draft, specification_section: event.target.value })} /></label>
                        <label className="text-sm sm:col-span-3">Comments<TextInput className="mt-1 w-full" value={draft.comments} onChange={(event) => setDraft({ ...draft, comments: event.target.value })} /></label>
                        <div className="sm:col-span-3 flex justify-end gap-2">
                            <Button type="button" variant="outline" className="rounded-lg" onClick={() => setEditing(null)}>Cancel</Button>
                            <Button type="submit" className="rounded-lg">Save correction</Button>
                        </div>
                    </form>
                ) : null}
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" className="rounded-lg" disabled={saving || running || !summary || summary.openings === 0} onClick={saveInventory}>
                        {payload?.run?.verified_at ? 'Save verified takeoff again' : 'Save verified takeoff'}
                    </Button>
                    <Button type="button" className="rounded-lg" disabled={starting || running || documentId === null} onClick={start}>
                        {running ? 'Reading the drawing' : 'Start analysis'}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
