import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button } from '@/Components/ui/button';
import TextInput from '@/Components/TextInput';
import { Head, Link, router } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Line = {
    uuid: string;
    door_numbers: string[];
    asset_ids: string[];
    quantity: number;
    leaf_quantity: number | null;
    dimensions: string | null;
    material: string | null;
    thickness: string | null;
    fire_rating: string | null;
    hardware: string | null;
    frame: string | null;
    door_type: string | null;
    specialty: string | null;
    drawing_references: string | null;
    specification_references: string | null;
    questions: string[];
};

type Package = {
    uuid: string;
    title: string;
    notes: string | null;
    questions: string[];
    lines: Line[];
};

const csrf = () => decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');

export default function Rfq({
    takeoffUuid,
    projectName,
    canEdit,
    canQuote,
    verifiedCount,
    contractors,
    packages,
}: {
    takeoffUuid: string;
    projectName: string;
    canEdit: boolean;
    canQuote: boolean;
    verifiedCount: number;
    contractors: Array<{ id: number; name: string }>;
    packages: Package[];
}) {
    const [error, setError] = useState<string | null>(null);
    const [building, setBuilding] = useState(false);
    const [selected, setSelected] = useState<Line | null>(null);
    const [questions, setQuestions] = useState<Record<string, string>>({});
    const [notes, setNotes] = useState<Record<string, string>>({});
    const [contractorId, setContractorId] = useState(String(contractors[0]?.id ?? ''));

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
            setError('The RFQ could not be saved.');

            return;
        }

        router.reload({ preserveScroll: true });
    };

    const build = async () => {
        setBuilding(true);

        try {
            await send(route('admin.takeoffs.rfq.store', takeoffUuid), 'POST', {});
        } finally {
            setBuilding(false);
        }
    };

    const saveLine = (event: FormEvent) => {
        event.preventDefault();

        if (!selected) {
            return;
        }

        void send(route('admin.takeoffs.rfq-lines.update', [takeoffUuid, selected.uuid]), 'PATCH', {
            door_numbers: selected.door_numbers.join(', '),
            asset_ids: selected.asset_ids.join(', '),
            quantity: selected.quantity,
            leaf_quantity: selected.leaf_quantity,
            dimensions: selected.dimensions,
            material: selected.material,
            thickness: selected.thickness,
            fire_rating: selected.fire_rating,
            hardware: selected.hardware,
            frame: selected.frame,
            door_type: selected.door_type,
            specialty: selected.specialty,
            drawing_references: selected.drawing_references,
            specification_references: selected.specification_references,
            questions: selected.questions.join('\n'),
        });
    };

    return (
        <AuthenticatedLayout>
            <Head title={`${projectName} RFQ packages`} />
            <div className="grid gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-xl font-semibold">Manufacturer RFQ packages</h1>
                        <p className="text-sm text-muted-foreground">{projectName}. Packages use approved openings and keep the customer quotation separate until you open one.</p>
                    </div>
                    <Button type="button" variant="outline" className="rounded-lg" asChild>
                        <Link href={route('admin.takeoffs.analysis', takeoffUuid)}>Back to analysis</Link>
                    </Button>
                </div>
                {error ? <p className="text-sm text-destructive">{error}</p> : null}
                <p className="text-sm text-muted-foreground">{verifiedCount} approved openings are available. Openings that are still unverified stay out of the packages.</p>
                {canEdit ? (
                    <div>
                        <Button type="button" className="rounded-lg" disabled={building || verifiedCount === 0} onClick={() => void build()}>
                            {building ? 'Building packages' : packages.length > 0 ? 'Rebuild from approved openings' : 'Build packages'}
                        </Button>
                    </div>
                ) : null}
                {packages.length === 0 ? <p className="text-sm text-muted-foreground">No packages yet. Approve the schedule rows, then build the packages.</p> : null}
                {packages.map((rfq) => (
                    <section key={rfq.uuid} className="grid gap-3 rounded-xl border p-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-base font-semibold">{rfq.title}</h2>
                            <a className="text-sm text-indigo-700" href={route('admin.takeoffs.rfq.pdf', [takeoffUuid, rfq.uuid])}>Download PDF</a>
                        </div>
                        <p className="text-xs text-muted-foreground">Grouped by manufacturer, material, door type, frame, specialty, hardware, and specification section.</p>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b text-muted-foreground">
                                        <th className="py-2 pr-3">Openings</th>
                                        <th className="py-2 pr-3">Qty</th>
                                        <th className="py-2 pr-3">Size</th>
                                        <th className="py-2 pr-3">Material</th>
                                        <th className="py-2 pr-3">Hardware</th>
                                        <th className="py-2"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rfq.lines.map((line) => (
                                        <tr key={line.uuid} className="border-b">
                                            <td className="py-2 pr-3">{line.door_numbers.join(', ') || '—'}</td>
                                            <td className="py-2 pr-3">{line.quantity}{line.leaf_quantity ? ` / ${line.leaf_quantity} leaves` : ''}</td>
                                            <td className="py-2 pr-3">{line.dimensions || '—'}</td>
                                            <td className="py-2 pr-3">{line.material || '—'}</td>
                                            <td className="py-2 pr-3">{line.hardware || '—'}</td>
                                            <td className="py-2">{canEdit ? <button type="button" className="text-indigo-700" onClick={() => setSelected(line)}>Edit</button> : null}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <label className="text-sm">Package notes
                            <textarea className="mt-1 min-h-16 w-full rounded-md border-gray-300 text-sm" value={notes[rfq.uuid] ?? rfq.notes ?? ''} onChange={(event) => setNotes({ ...notes, [rfq.uuid]: event.target.value })} />
                        </label>
                        <label className="text-sm">Unresolved technical questions
                            <textarea className="mt-1 min-h-24 w-full rounded-md border-gray-300 text-sm" value={questions[rfq.uuid] ?? rfq.questions.join('\n')} onChange={(event) => setQuestions({ ...questions, [rfq.uuid]: event.target.value })} />
                        </label>
                        {canEdit ? (
                            <div className="flex flex-wrap items-center justify-end gap-2">
                                <Button type="button" variant="outline" className="rounded-lg" onClick={() => void send(route('admin.takeoffs.rfq-packages.update', [takeoffUuid, rfq.uuid]), 'PATCH', { notes: notes[rfq.uuid] ?? rfq.notes ?? '', questions: questions[rfq.uuid] ?? rfq.questions.join('\n') })}>Save package</Button>
                                {canQuote ? (
                                    <form className="flex flex-wrap items-center gap-2" onSubmit={(event) => { event.preventDefault(); router.post(route('admin.takeoffs.rfq.quotation', [takeoffUuid, rfq.uuid]), { contractor_id: contractorId }); }}>
                                        <select className="h-9 rounded-md border-gray-300 text-sm" value={contractorId} onChange={(event) => setContractorId(event.target.value)} aria-label="Contractor">
                                            <option value="">Choose a contractor</option>
                                            {contractors.map((contractor) => <option key={contractor.id} value={contractor.id}>{contractor.name}</option>)}
                                        </select>
                                        <Button type="submit" className="rounded-lg" disabled={contractorId === ''}>Open in quotation</Button>
                                    </form>
                                ) : null}
                            </div>
                        ) : null}
                    </section>
                ))}
                {selected && canEdit ? (
                    <form className="grid gap-2 rounded-xl border p-3 sm:grid-cols-3" onSubmit={saveLine}>
                        <p className="sm:col-span-3 text-sm font-medium">Edit {selected.door_numbers.join(', ') || 'this group'}</p>
                        {([
                            ['dimensions', 'Dimensions'],
                            ['material', 'Material'],
                            ['thickness', 'Thickness'],
                            ['fire_rating', 'Fire rating'],
                            ['hardware', 'Hardware'],
                            ['frame', 'Frame'],
                            ['door_type', 'Door type'],
                            ['specialty', 'Specialty'],
                            ['drawing_references', 'Drawings'],
                            ['specification_references', 'Specification'],
                        ] as Array<[keyof Line, string]>).map(([key, label]) => (
                            <label key={key} className="text-sm">{label}
                                <TextInput className="mt-1 w-full" value={String(selected[key] ?? '')} onChange={(event) => setSelected({ ...selected, [key]: event.target.value })} />
                            </label>
                        ))}
                        <label className="text-sm">Openings
                            <TextInput className="mt-1 w-full" value={selected.door_numbers.join(', ')} onChange={(event) => setSelected({ ...selected, door_numbers: event.target.value.split(',').map((part) => part.trim()).filter(Boolean) })} />
                        </label>
                        <label className="text-sm">Asset IDs
                            <TextInput className="mt-1 w-full" value={selected.asset_ids.join(', ')} onChange={(event) => setSelected({ ...selected, asset_ids: event.target.value.split(',').map((part) => part.trim()).filter(Boolean) })} />
                        </label>
                        <label className="text-sm">Quantity
                            <TextInput className="mt-1 w-full" value={String(selected.quantity)} onChange={(event) => setSelected({ ...selected, quantity: Number(event.target.value) || 0 })} />
                        </label>
                        <label className="text-sm sm:col-span-3">Questions
                            <textarea className="mt-1 min-h-20 w-full rounded-md border-gray-300 text-sm" value={selected.questions.join('\n')} onChange={(event) => setSelected({ ...selected, questions: event.target.value.split('\n').map((part) => part.trim()).filter(Boolean) })} />
                        </label>
                        <div className="sm:col-span-3 flex justify-end gap-2">
                            <Button type="button" variant="outline" className="rounded-lg" onClick={() => setSelected(null)}>Close</Button>
                            <Button type="submit" className="rounded-lg">Save line</Button>
                        </div>
                    </form>
                ) : null}
            </div>
        </AuthenticatedLayout>
    );
}
