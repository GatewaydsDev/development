import CreatableSelect, { type CreatableOption } from '@/Components/CreatableSelect';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import TextInput from '@/Components/TextInput';
import { Head, Link, router } from '@inertiajs/react';
import { CheckIcon, FlagIcon, PencilIcon } from 'lucide-react';
import { FormEvent, Fragment, useEffect, useMemo, useState } from 'react';
import SourceSheet from './Partials/SourceSheet';

type Door = {
    id: number;
    uuid: string;
    document_id: number;
    document: string;
    page: number;
    drawing_number: string | null;
    schedule_row: number | null;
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
    specialty: string[];
    detail_references: string[];
    missing_fields: string[];
    source_text: string | null;
    confidence: number | null;
    verification_status: string;
};

type Report = {
    overview: {
        project_name: string;
        project_number: string | null;
        takeoff: string;
        customer: string;
        location: string;
        architect: string;
        issue_date: string;
        bid_due_date: string;
        documents: number;
        sheets: number;
        status: string;
    };
    documents: Array<{ id: number; filename: string; download_url: string }>;
    sheets: Array<{ document_id: number; document: string; page: number; drawing_number: string | null; sheet_title: string | null }>;
    doors: Door[];
    quantity: Record<string, number | string | boolean | unknown[]>;
    materials: Array<{ material: string; type: string; openings: number; leaves: number }>;
    fire: Array<{ label: string; openings: number }>;
    hardware: Array<{ label: string; openings: number }>;
    specialty: { stainless_steel: number; hollow_metal: number; aluminum: number; blast: number; watertight: number; fire_rated: number; coiling: number; other_specialty: number; rows: Door[] };
    specifications: Array<{ label: string; openings: number }>;
    details: Array<{ reference: string; openings: number; rows: Door[] }>;
    missing: Door[];
    discrepancies: Array<{ uuid: string; door_number: string | null; check: string; page: number | null; document_id: number | null; description: string; severity: string; recommended_action: string; resolution_status: string; source_a: { value?: string | null; source_text?: string | null; document?: string | null; page?: number | null }; source_b: { value?: string | null; source_text?: string | null; document?: string | null; page?: number | null } }>;
    manufacturers: Array<{ manufacturer: string; openings: number }>;
    rfq: Array<{ uuid: string; door_number: string | null; description: string; recommended_action: string }>;
    notes: string[];
    summary_text: string;
};

const sections = [
    ['summary', 'Summary'],
    ['schedule', 'Opening schedule'],
    ['materials', 'Materials'],
    ['fire', 'Fire ratings'],
    ['hardware', 'Hardware'],
    ['specialty', 'Specialty'],
    ['specifications', 'Specifications'],
    ['details', 'Details'],
    ['missing', 'Missing'],
    ['discrepancies', 'Discrepancies'],
    ['rfq', 'RFQ'],
    ['report', 'Report'],
] as const;

const facts: Array<[keyof Report['overview'], string]> = [
    ['project_name', 'Project'],
    ['customer', 'Customer'],
    ['location', 'Location'],
    ['architect', 'Architect'],
    ['issue_date', 'Drawing issue date'],
    ['bid_due_date', 'Bid due date'],
    ['documents', 'Documents'],
    ['sheets', 'Sheets'],
    ['status', 'Status'],
];

const quantities: Array<[string, string]> = [
    ['openings', 'Openings'],
    ['windows', 'Windows'],
    ['leaves', 'Physical leaves'],
    ['single', 'Single-leaf'],
    ['double', 'Double-leaf'],
    ['coiling', 'Coiling'],
    ['stainless_steel', 'Stainless steel'],
    ['hollow_metal', 'Hollow metal'],
    ['aluminum', 'Aluminum'],
    ['blast', 'Blast'],
    ['watertight', 'Watertight'],
    ['fire_rated', 'Fire-rated'],
    ['other_specialty', 'Other specialty'],
    ['incomplete', 'Missing information'],
];

const csrf = () => decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');

const confidence = (value: number | null) => value === null ? '—' : `${Math.round(value * 100)}%`;

const assemblyLabel = (door: Door) => door.assembly === 'window' ? 'Window' : `${door.assembly || '—'}${door.leaf_count ? ` · ${door.leaf_count}` : ''}`;

const assemblyChoices: CreatableOption[] = [
    { id: 'single', name: 'Single leaf' },
    { id: 'double', name: 'Double leaf' },
    { id: 'coiling', name: 'Coiling assembly' },
    { id: 'unknown', name: 'Not shown' },
];

const reusableFields: Array<[keyof Door, string]> = [
    ['door_type', 'Door type'],
    ['door_material', 'Material'],
    ['frame_type', 'Frame type'],
    ['frame_material', 'Frame material'],
    ['frame_profile', 'Frame profile'],
    ['fire_rating', 'Fire rating'],
    ['hardware_set', 'Hardware'],
    ['threshold', 'Threshold'],
    ['head_detail', 'Head detail'],
    ['jamb_detail', 'Jamb detail'],
    ['specification_section', 'Specification'],
    ['manufacturer', 'Manufacturer'],
];

const choiceOptions = (values: Array<string | null | undefined>): CreatableOption[] => {
    const seen = new Set<string>();
    const options: CreatableOption[] = [];

    values.forEach((value) => {
        const name = (value ?? '').trim();
        const key = name.toLowerCase();

        if (name === '' || seen.has(key)) {
            return;
        }

        seen.add(key);
        options.push({ id: name, name });
    });

    return options.sort((left, right) => left.name.localeCompare(right.name, undefined, { sensitivity: 'base' }));
};

export default function Analysis({ takeoffUuid, canEdit, report }: { takeoffUuid: string; canEdit: boolean; report: Report }) {
    const [section, setSection] = useState<(typeof sections)[number][0]>('summary');
    const [query, setQuery] = useState('');
    const [material, setMaterial] = useState('');
    const [verification, setVerification] = useState('');
    const [sort, setSort] = useState<{ key: keyof Door; dir: 'asc' | 'desc' }>({ key: 'door_number', dir: 'asc' });
    const [focus, setFocus] = useState<{ documentId: number; page: number; drawing: string | null; highlight: string; label: string } | null>(null);
    const [draft, setDraft] = useState<Door | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [adding, setAdding] = useState(false);
    const [replaceOpen, setReplaceOpen] = useState(false);
    const [added, setAdded] = useState<{ created: number; removed: number } | null>(null);
    const [addedChoices, setAddedChoices] = useState<Partial<Record<keyof Door, string[]>>>({});

    useEffect(() => {
        if (report.overview.status !== 'Reading') {
            return;
        }

        const timer = window.setTimeout(() => router.reload({ preserveScroll: true }), 2000);

        return () => window.clearTimeout(timer);
    }, [report.overview.status]);

    const materials = useMemo(() => Array.from(new Set(report.doors.map((door) => door.door_material).filter(Boolean))) as string[], [report.doors]);
    const doors = useMemo(() => {
        const needle = query.trim().toLowerCase();
        const filtered = report.doors.filter((door) => {
            const haystack = [door.door_number, door.asset_id, door.door_type, door.door_material, door.hardware_set, door.specification_section, door.comments].join(' ').toLowerCase();

            return (needle === '' || haystack.includes(needle))
                && (material === '' || door.door_material === material)
                && (verification === '' || door.verification_status === verification);
        });

        return filtered.sort((left, right) => {
            const a = String(left[sort.key] ?? '');
            const b = String(right[sort.key] ?? '');

            return sort.dir === 'asc' ? a.localeCompare(b, undefined, { numeric: true }) : b.localeCompare(a, undefined, { numeric: true });
        });
    }, [report.doors, query, material, verification, sort]);

    const sourceUrl = report.documents.find((document) => document.id === focus?.documentId)?.download_url ?? null;

    const openSource = (door: Door, highlight: string) => {
        setFocus({
            documentId: door.document_id,
            page: door.page,
            drawing: door.drawing_number,
            highlight,
            label: `${door.door_number || 'Opening'} · ${door.drawing_number || door.document} · page ${door.page}`,
        });
        setDraft(door);
    };

    const send = async (url: string, method: string, body: Record<string, unknown>) => {
        setError(null);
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
            setError('The opening could not be updated.');

            return false;
        }

        router.reload({ preserveScroll: true });

        return true;
    };

    const save = (event: FormEvent) => {
        event.preventDefault();

        if (!draft) {
            return;
        }

        void send(route('admin.takeoffs.extracted-items.update', [takeoffUuid, draft.uuid]), 'PUT', {
            door_number: draft.door_number,
            asset_id: draft.asset_id,
            assembly: draft.assembly,
            door_type: draft.door_type,
            door_material: draft.door_material,
            frame_type: draft.frame_type,
            frame_material: draft.frame_material,
            frame_profile: draft.frame_profile,
            opening_width: draft.opening_width,
            active_leaf_width: draft.active_leaf_width,
            inactive_leaf_width: draft.inactive_leaf_width,
            height: draft.height,
            thickness: draft.thickness,
            fire_rating: draft.fire_rating,
            hardware_set: draft.hardware_set,
            threshold: draft.threshold,
            head_detail: draft.head_detail,
            jamb_detail: draft.jamb_detail,
            specification_section: draft.specification_section,
            manufacturer: draft.manufacturer,
            comments: draft.comments,
        }).then((saved) => {
            if (saved) {
                setDraft(null);
            }
        });
    };

    const mark = (door: Door, verificationStatus: string) => {
        void send(route('admin.takeoffs.extracted-items.verify', [takeoffUuid, door.uuid]), 'PATCH', { verification_status: verificationStatus }).then((saved) => {
            if (saved && verificationStatus === 'verified' && draft?.uuid === door.uuid) {
                setDraft(null);
            }
        });
    };

    const approvedCount = report.doors.filter((door) => door.verification_status === 'verified').length;
    const allApproved = report.doors.length > 0 && approvedCount === report.doors.length;

    const approveAll = () => {
        const pending = report.doors.filter((door) => door.verification_status !== 'verified');

        if (pending.length === 0) {
            return;
        }

        void send(route('admin.takeoffs.extracted-items.verify-many', takeoffUuid), 'PATCH', {
            verification_status: 'verified',
            items: pending.map((door) => door.uuid),
        }).then((saved) => {
            if (saved) {
                setDraft(null);
            }
        });
    };

    const addApproved = async () => {
        setReplaceOpen(false);
        setAdding(true);
        setError(null);
        const response = await fetch(route('admin.takeoffs.analysis.openings.store', takeoffUuid), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrf(),
            },
            body: JSON.stringify({}),
        });
        setAdding(false);

        if (!response.ok) {
            setError('The approved openings could not be added.');

            return;
        }

        const body = await response.json() as { created?: number; removed?: number };
        setAdded({
            created: body.created ?? 0,
            removed: body.removed ?? 0,
        });
        setDraft(null);
    };

    const sortBy = (key: keyof Door) => {
        setSort((current) => ({ key, dir: current.key === key && current.dir === 'asc' ? 'desc' : 'asc' }));
    };

    return (
        <AuthenticatedLayout>
            <Head title={`${report.overview.project_name} analysis`} />
            {replaceOpen ? (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                    <div className="w-[min(24rem,calc(100vw-2rem))] rounded-xl border border-[#b7ebc9] bg-[#e7f8ee] p-4 text-neutral-950 shadow-xl" role="alertdialog" aria-modal="true" aria-labelledby="replace-openings-title" aria-describedby="replace-openings-description">
                        <p id="replace-openings-title" className="text-base font-semibold">Replace the openings on this takeoff with the approved schedule?</p>
                        <p id="replace-openings-description" className="mt-1 text-sm text-neutral-700">Openings already on the list will be removed.</p>
                        <div className="mt-4 flex justify-end gap-2">
                            <Button type="button" variant="outline" size="sm" className="rounded-full" onClick={() => setReplaceOpen(false)}>Keep openings</Button>
                            <Button type="button" size="sm" className="rounded-full bg-red-700 text-white hover:bg-red-800" disabled={adding} onClick={() => void addApproved()}>Replace openings</Button>
                        </div>
                    </div>
                </div>
            ) : null}
            <div className="grid gap-4 p-4 lg:grid-cols-[minmax(0,1fr)_24rem]">
                <div className="grid min-w-0 gap-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h1 className="text-xl font-semibold">{report.overview.project_name}</h1>
                            <p className="text-sm text-muted-foreground">{report.overview.project_number} · {report.overview.takeoff}</p>
                        </div>
                        <Button type="button" variant="outline" className="rounded-lg" asChild>
                            <Link href={route('admin.takeoffs.show', takeoffUuid)}>Back to takeoff</Link>
                        </Button>
                    </div>
                    <dl className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        {facts.map(([key, label]) => (
                            <div key={key} className="rounded-lg border p-3">
                                <dt className="text-xs text-muted-foreground">{label}</dt>
                                <dd className="text-sm font-medium">{String(report.overview[key] ?? 'Not shown')}</dd>
                            </div>
                        ))}
                    </dl>
                    <div className="flex gap-1 overflow-x-auto">
                        {sections.map(([id, label]) => (
                            <button key={id} type="button" className={`shrink-0 rounded-lg px-3 py-1.5 text-sm ${section === id ? 'bg-[#16324F] text-white' : 'bg-muted'}`} onClick={() => setSection(id)}>{label}</button>
                        ))}
                    </div>
                    {error ? <p className="text-sm text-destructive">{error}</p> : null}
                    {section === 'summary' ? (
                        <div className="grid gap-3">
                            <p className="text-sm">{report.summary_text}</p>
                            <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                {quantities.map(([key, label]) => (
                                    <div key={key} className="rounded-lg border p-3">
                                        <dt className="text-xs text-muted-foreground">{label}</dt>
                                        <dd className="text-lg font-semibold">{String(report.quantity[key] ?? 0)}</dd>
                                    </div>
                                ))}
                            </dl>
                            {report.notes.map((note) => <p key={note} className="text-sm text-muted-foreground">{note}</p>)}
                        </div>
                    ) : null}
                    {section === 'schedule' ? (
                        <div className="grid gap-3">
                            <div className="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-[#c5d0dc] bg-[#f4f7fb] px-4 py-3 dark:border-[#353a42] dark:bg-[#212429]">
                                <div className="min-w-48 flex-1">
                                    <div className="flex items-baseline justify-between gap-3">
                                        <p className="text-sm font-medium">Review openings</p>
                                        <p className="text-sm tabular-nums text-muted-foreground">{approvedCount} of {report.doors.length} approved</p>
                                    </div>
                                    <div className="mt-2 h-2 overflow-hidden rounded-full bg-white dark:bg-[#2b2f36]" role="progressbar" aria-valuenow={report.doors.length === 0 ? 0 : Math.round((approvedCount / report.doors.length) * 100)} aria-valuemin={0} aria-valuemax={100} aria-label="Approved openings">
                                        <div className="h-full rounded-full bg-emerald-600 transition-[width] duration-500" style={{ width: `${report.doors.length === 0 ? 0 : Math.round((approvedCount / report.doors.length) * 100)}%` }} />
                                    </div>
                                </div>
                                {canEdit ? (
                                    <div className="flex flex-wrap gap-2">
                                        <Button type="button" className="rounded-lg bg-[#16324F] text-white hover:bg-[#0f2438]" disabled={allApproved || report.doors.length === 0} onClick={approveAll}>
                                            <CheckIcon data-icon="inline-start" />
                                            Approve all
                                        </Button>
                                        <Button type="button" variant="outline" className="rounded-lg" disabled={adding || approvedCount === 0} onClick={() => setReplaceOpen(true)}>
                                            {adding ? 'Replacing…' : 'Add to openings'}
                                        </Button>
                                    </div>
                                ) : null}
                            </div>
                            {added ? (
                                <p className="text-sm text-muted-foreground">
                                    {added.removed > 0 ? `Removed ${added.removed} existing ${added.removed === 1 ? 'opening' : 'openings'}. ` : ''}
                                    {added.created > 0 ? `Added ${added.created} approved ${added.created === 1 ? 'opening' : 'openings'}.` : 'No approved openings were added.'}
                                    {' '}
                                    <Link className="font-medium text-[#16324F] underline-offset-2 hover:underline dark:text-[#d6e6f8]" href={route('admin.takeoffs.show', takeoffUuid)}>Open the takeoff</Link>
                                </p>
                            ) : null}
                            <div className="flex flex-wrap items-center gap-2">
                                <TextInput className="w-full sm:w-56" value={query} placeholder="Search openings" onChange={(event) => setQuery(event.target.value)} />
                                <select className="h-12 rounded-lg border-gray-300 text-sm" value={material} onChange={(event) => setMaterial(event.target.value)}>
                                    <option value="">All materials</option>
                                    {materials.map((item) => <option key={item} value={item}>{item}</option>)}
                                </select>
                                <select className="h-12 rounded-lg border-gray-300 text-sm" value={verification} onChange={(event) => setVerification(event.target.value)}>
                                    <option value="">All statuses</option>
                                    <option value="unverified">Unverified</option>
                                    <option value="needs_review">Flagged</option>
                                    <option value="verified">Approved</option>
                                </select>
                                <a className="inline-flex h-12 items-center rounded-lg border px-3 text-sm" href={route('admin.takeoffs.analysis.csv', takeoffUuid)}>CSV</a>
                                <a className="inline-flex h-12 items-center rounded-lg border px-3 text-sm" href={route('admin.takeoffs.analysis.excel', takeoffUuid)}>Excel</a>
                            </div>
                            <div className="overflow-x-auto rounded-xl border">
                                <table className="w-full text-left text-sm">
                                    <thead className="bg-muted/50 text-xs uppercase tracking-wide text-muted-foreground">
                                        <tr>
                                            {([['door_number', 'Opening'], ['page', 'Page'], ['assembly', 'Assembly'], ['opening_width', 'Width'], ['door_material', 'Material'], ['fire_rating', 'Fire'], ['hardware_set', 'Hardware'], ['confidence', 'Confidence']] as Array<[keyof Door, string]>).map(([key, label]) => (
                                                <th key={key} className="px-3 py-3 font-medium"><button type="button" onClick={() => sortBy(key)}>{label}</button></th>
                                            ))}
                                            <th className="px-3 py-3 font-medium">Status</th>
                                            <th className="px-3 py-3 text-right font-medium">Review</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {doors.map((door) => (
                                            <Fragment key={door.uuid}>
                                                <tr className={`border-b align-middle ${draft?.uuid === door.uuid ? 'bg-[#eef3f8] dark:bg-[#212429]' : 'hover:bg-muted/40'}`}>
                                                    <td className="px-3 py-2.5"><button type="button" className="font-medium text-[#16324F] underline-offset-2 hover:underline dark:text-[#d6e6f8]" onClick={() => openSource(door, door.source_text || door.door_number || '')}>{door.door_number || 'Blank'}</button></td>
                                                    <td className="py-2.5 pr-3 text-muted-foreground">{door.drawing_number ? `${door.drawing_number} · ` : ''}p. {door.page}{door.schedule_row ? ` row ${door.schedule_row}` : ''}</td>
                                                    <td className="py-2.5 pr-3">{assemblyLabel(door)}</td>
                                                    <td className="py-2.5 pr-3">{door.opening_width || '—'}</td>
                                                    <td className="py-2.5 pr-3">{door.door_material || '—'}</td>
                                                    <td className="py-2.5 pr-3">{door.fire_rating || '—'}</td>
                                                    <td className="py-2.5 pr-3">{door.hardware_set || '—'}</td>
                                                    <td className="py-2.5 pr-3">{confidence(door.confidence)}</td>
                                                    <td className="py-2.5 pr-3">
                                                        <Badge variant={door.verification_status === 'verified' ? 'success' : door.verification_status === 'needs_review' ? 'warning' : 'outline'}>
                                                            {door.verification_status === 'needs_review' ? 'Flagged' : door.verification_status === 'verified' ? 'Approved' : 'Unverified'}
                                                        </Badge>
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        {canEdit ? (
                                                            <div className="flex flex-wrap justify-end gap-1">
                                                                <Button type="button" size="sm" variant="outline" className="h-7 rounded-lg px-2" onClick={() => openSource(door, door.source_text || door.door_number || '')}>
                                                                    <PencilIcon />
                                                                    Correct
                                                                </Button>
                                                                <Button type="button" size="sm" variant="destructive" className="h-7 rounded-lg px-2" onClick={() => mark(door, 'needs_review')}>
                                                                    <FlagIcon />
                                                                    Flag
                                                                </Button>
                                                                <Button type="button" size="sm" className="h-7 rounded-lg bg-emerald-700 px-2 text-white hover:bg-emerald-800" disabled={door.verification_status === 'verified'} onClick={() => mark(door, 'verified')}>
                                                                    <CheckIcon />
                                                                    {door.verification_status === 'verified' ? 'Approved' : 'Approve'}
                                                                </Button>
                                                            </div>
                                                        ) : null}
                                                    </td>
                                                </tr>
                                                {draft?.uuid === door.uuid ? (
                                                    <tr className="border-b bg-[#f7fafc] dark:bg-[#1a1d21]">
                                                        <td className="p-3" colSpan={10}>
                                                            <form className="grid gap-3 rounded-xl border border-[#c5d0dc] bg-white p-4 shadow-sm dark:border-[#353a42] dark:bg-[#212429] sm:grid-cols-3" onSubmit={save}>
                                                                <div className="sm:col-span-3 flex flex-wrap items-start justify-between gap-2">
                                                                    <div>
                                                                        <p className="font-medium">Correct {draft.door_number || 'this opening'}</p>
                                                                        <p className="text-sm text-muted-foreground">Confidence {confidence(draft.confidence)}. {draft.missing_fields.length ? `Missing ${draft.missing_fields.join(', ')}.` : 'The required fields are filled in.'}</p>
                                                                    </div>
                                                                </div>
                                                                {([
                                                                    ['door_number', 'Opening'],
                                                                    ['asset_id', 'Asset ID'],
                                                                    ['opening_width', 'Opening width'],
                                                                    ['active_leaf_width', 'Active leaf'],
                                                                    ['inactive_leaf_width', 'Inactive leaf'],
                                                                    ['height', 'Height'],
                                                                    ['thickness', 'Thickness'],
                                                                ] as Array<[keyof Door, string]>).map(([key, label]) => (
                                                                    <label key={key} className="text-sm">{label}
                                                                        <TextInput className="mt-1 w-full" value={String(draft[key] ?? '')} onChange={(event) => setDraft({ ...draft, [key]: event.target.value })} />
                                                                    </label>
                                                                ))}
                                                                <CreatableSelect
                                                                    id={`correction-${door.uuid}-assembly`}
                                                                    label="Assembly"
                                                                    value={draft.assembly ?? ''}
                                                                    options={assemblyChoices}
                                                                    allowCreate={false}
                                                                    compact
                                                                    popup
                                                                    placeholder="Select"
                                                                    onChange={(id) => setDraft({ ...draft, assembly: id })}
                                                                />
                                                                {reusableFields.map(([key, label]) => (
                                                                    <CreatableSelect
                                                                        key={key}
                                                                        id={`correction-${door.uuid}-${key}`}
                                                                        label={label}
                                                                        value={String(draft[key] ?? '')}
                                                                        options={choiceOptions([
                                                                            ...report.doors.map((row) => row[key] == null ? '' : String(row[key])),
                                                                            ...(addedChoices[key] ?? []),
                                                                            draft[key] == null ? '' : String(draft[key]),
                                                                        ])}
                                                                        allowCreate
                                                                        compact
                                                                        popup
                                                                        placeholder="Select or add"
                                                                        entityLabel={label.toLowerCase()}
                                                                        onChange={(id, option) => setDraft({ ...draft, [key]: option?.name ?? id })}
                                                                        onCreateName={(name) => {
                                                                            setAddedChoices((current) => ({ ...current, [key]: [...(current[key] ?? []), name] }));
                                                                            setDraft((current) => current ? { ...current, [key]: name } : current);
                                                                        }}
                                                                    />
                                                                ))}
                                                                <label className="text-sm sm:col-span-3">Comments
                                                                    <TextInput className="mt-1 w-full" value={draft.comments ?? ''} onChange={(event) => setDraft({ ...draft, comments: event.target.value })} />
                                                                </label>
                                                                <div className="sm:col-span-3 flex flex-wrap justify-end gap-2 border-t pt-3">
                                                                    <Button type="button" variant="outline" className="rounded-lg" onClick={() => setDraft(null)}>Cancel</Button>
                                                                    <Button type="button" variant="destructive" className="rounded-lg" onClick={() => mark(draft, 'needs_review')}>
                                                                        <FlagIcon />
                                                                        Flag error
                                                                    </Button>
                                                                    <Button type="button" className="rounded-lg bg-emerald-700 text-white hover:bg-emerald-800" onClick={() => mark(draft, 'verified')}>
                                                                        <CheckIcon />
                                                                        Approve
                                                                    </Button>
                                                                    <Button type="submit" className="rounded-lg bg-[#16324F] text-white hover:bg-[#0f2438]">Save correction</Button>
                                                                </div>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                ) : null}
                                            </Fragment>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    ) : null}
                    {section === 'materials' ? <GroupTable rows={report.materials.map((group) => [`${group.material} · ${group.type}`, String(group.openings), String(group.leaves)])} headings={['Material', 'Openings', 'Leaves']} /> : null}
                    {section === 'fire' ? <GroupTable rows={report.fire.map((group) => [group.label, String(group.openings)])} headings={['Rating', 'Openings']} /> : null}
                    {section === 'hardware' ? <GroupTable rows={report.hardware.map((group) => [group.label, String(group.openings)])} headings={['Set', 'Openings']} /> : null}
                    {section === 'specialty' ? (
                        <div className="grid gap-2 text-sm">
                            <p>Stainless {report.specialty.stainless_steel} · Hollow metal {report.specialty.hollow_metal} · Aluminum {report.specialty.aluminum} · Blast {report.specialty.blast} · Watertight {report.specialty.watertight} · Fire-rated {report.specialty.fire_rated} · Coiling {report.specialty.coiling} · Other {report.specialty.other_specialty}</p>
                            {report.specialty.rows.map((door) => (
                                <button key={door.uuid} type="button" className="text-left text-indigo-700" onClick={() => openSource(door, door.door_number || '')}>{door.door_number} · {(door.specialty ?? []).join(', ') || assemblyLabel(door)}</button>
                            ))}
                        </div>
                    ) : null}
                    {section === 'specifications' ? <GroupTable rows={report.specifications.map((group) => [group.label, String(group.openings)])} headings={['Section', 'Openings']} /> : null}
                    {section === 'details' ? (
                        <div className="grid gap-2 text-sm">
                            {report.details.length === 0 ? <p className="text-muted-foreground">No detail references were read.</p> : report.details.map((group) => (
                                <div key={group.reference}>
                                    <p className="font-medium">{group.reference} · {group.openings}</p>
                                    {group.rows.map((door) => <button key={`${group.reference}-${door.uuid}`} type="button" className="block text-indigo-700" onClick={() => openSource(door, group.reference)}>{door.door_number} · page {door.page}</button>)}
                                </div>
                            ))}
                        </div>
                    ) : null}
                    {section === 'missing' ? (
                        <div className="grid gap-2 text-sm">
                            {report.missing.length === 0 ? <p className="text-muted-foreground">The schedule rows have the required fields.</p> : report.missing.map((door) => (
                                <button key={door.uuid} type="button" className="text-left" onClick={() => openSource(door, door.door_number || '')}>
                                    <span className="font-medium text-indigo-700">{door.door_number || 'Blank'}</span> · page {door.page} · {door.missing_fields.join(', ')}
                                </button>
                            ))}
                        </div>
                    ) : null}
                    {section === 'discrepancies' ? (
                        <div className="grid gap-3">
                            {report.discrepancies.length === 0 ? <p className="text-sm text-muted-foreground">Run the cross-check from the takeoff to compare the drawings.</p> : report.discrepancies.map((row) => (
                                <article key={row.uuid} className="rounded-lg border p-3 text-sm">
                                    <p className="font-medium">{row.door_number || 'Opening'} · {row.severity} · {row.resolution_status}</p>
                                    <p>{row.description}</p>
                                    <p className="text-muted-foreground">Document A: {row.source_a.document || 'Source'} {row.source_a.value || row.source_a.source_text || 'Not shown'}</p>
                                    <p className="text-muted-foreground">Document B: {row.source_b.document || 'Source'} {row.source_b.value || row.source_b.source_text || 'Not shown'}</p>
                                    <p>{row.recommended_action}</p>
                                    {row.document_id ? <button type="button" className="text-indigo-700" onClick={() => setFocus({ documentId: row.document_id as number, page: row.page || row.source_a.page || 1, drawing: null, highlight: row.source_a.value || row.door_number || '', label: row.check })}>Open source page</button> : null}
                                </article>
                            ))}
                        </div>
                    ) : null}
                    {section === 'rfq' ? (
                        <div className="grid gap-2 text-sm">
                            <Link className="inline-flex h-10 w-fit items-center rounded-lg bg-[#16324F] px-3 text-white" href={route('admin.takeoffs.rfq', takeoffUuid)}>Build manufacturer RFQ packages</Link>
                            {report.manufacturers.map((group) => <p key={group.manufacturer}>{group.manufacturer}: {group.openings} openings</p>)}
                            {report.rfq.map((row) => <p key={row.uuid}>{row.door_number}: {row.description} {row.recommended_action}</p>)}
                            {report.manufacturers.length === 0 && report.rfq.length === 0 ? <p className="text-muted-foreground">Approve the openings, then build a package for each manufacturer group.</p> : null}
                        </div>
                    ) : null}
                    {section === 'report' ? (
                        <div className="grid gap-3 text-sm">
                            <p>{report.summary_text}</p>
                            <a className="inline-flex h-10 w-fit items-center rounded-lg bg-[#16324F] px-3 text-white" href={route('admin.takeoffs.analysis.report', takeoffUuid)}>Download PDF report</a>
                            {report.notes.map((note) => <p key={note} className="text-muted-foreground">{note}</p>)}
                            <p>{report.sheets.length} drawing sheets are referenced.</p>
                        </div>
                    ) : null}
                </div>
                <aside className="lg:sticky lg:top-4 lg:self-start">
                    <div className="rounded-xl border p-3">
                        <h2 className="mb-2 text-sm font-semibold">Source drawing</h2>
                        {focus ? <p className="mb-2 text-xs text-muted-foreground">{focus.label}</p> : null}
                        <SourceSheet
                            url={sourceUrl}
                            page={focus?.page ?? 1}
                            drawingNumber={focus?.drawing ?? null}
                            highlight={focus?.highlight ?? ''}
                            onPage={(page) => setFocus((current) => current ? { ...current, page } : current)}
                        />
                    </div>
                </aside>
            </div>
        </AuthenticatedLayout>
    );
}

function GroupTable({ headings, rows }: { headings: string[]; rows: string[][] }) {
    if (rows.length === 0) {
        return <p className="text-sm text-muted-foreground">Nothing was read for this section.</p>;
    }

    return (
        <table className="w-full text-left text-sm">
            <thead>
                <tr className="border-b text-muted-foreground">{headings.map((heading) => <th key={heading} className="py-2 pr-3">{heading}</th>)}</tr>
            </thead>
            <tbody>
                {rows.map((row) => <tr key={row.join('|')} className="border-b">{row.map((cell) => <td key={cell} className="py-2 pr-3">{cell}</td>)}</tr>)}
            </tbody>
        </table>
    );
}
