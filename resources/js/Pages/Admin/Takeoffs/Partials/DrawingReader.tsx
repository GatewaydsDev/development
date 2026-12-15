import { Button } from '@/Components/ui/button';
import { getDocument, GlobalWorkerOptions, type PDFDocumentProxy } from 'pdfjs-dist';
import worker from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
import { router } from '@inertiajs/react';
import { Maximize2Icon, MinusIcon, PlusIcon, XIcon } from 'lucide-react';
import { useEffect, useRef, useState, type PointerEvent as ReactPointerEvent } from 'react';
import { createPortal } from 'react-dom';
import type { TakeoffDocument } from '../types';
import DrawingScanOverlay from './DrawingScanOverlay';
import { useDrawingScan, type ScanDetection } from './useDrawingScan';

GlobalWorkerOptions.workerSrc = worker;

const starterCategories = ['Doors', 'Windows', 'Acoustic Doors', 'Sliders'];

type Detection = ScanDetection;

type OpeningChoice = {
    id: number;
    tag: string | null;
    label: string;
};

type Box = { x: number; y: number; x2: number; y2: number };

type Props = {
    open: boolean;
    takeoffUuid: string;
    documents: TakeoffDocument[];
    openings: OpeningChoice[];
    documentId: number | null;
    canEdit: boolean;
    onClose: () => void;
};

function clamp(value: number): number {
    return Math.min(1, Math.max(0, value));
}

export default function DrawingReader({ open, takeoffUuid, documents, openings, documentId, canEdit, onClose }: Props) {
    const shellRef = useRef<HTMLDivElement>(null);
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const scrollerRef = useRef<HTMLDivElement>(null);
    const enteredFullscreen = useRef(false);
    const onCloseRef = useRef(onClose);
    onCloseRef.current = onClose;
    const drawingRef = useRef<TakeoffDocument | null>(null);
    const [page, setPage] = useState(1);
    const [pageCount, setPageCount] = useState(1);
    const [zoom, setZoom] = useState(1);
    const [selectedId, setSelectedId] = useState(documentId ?? documents[0]?.id ?? null);
    const [categories, setCategories] = useState<string[]>(['Doors', 'Windows']);
    const [customCategory, setCustomCategory] = useState('');
    const [picked, setPicked] = useState<number | null>(null);
    const scan = useDrawingScan();
    const detections = scan.detections;
    const loading = scan.active;
    const configured = scan.configured;
    const [notice, setNotice] = useState<string | null>(null);
    const message = notice ?? scan.message;
    const [matchId, setMatchId] = useState('');
    const [manual, setManual] = useState({ label: '', category: 'Doors' });
    const [manualBox, setManualBox] = useState<Box | null>(null);
    const [drawingBox, setDrawingBox] = useState(false);
    const [draftBox, setDraftBox] = useState<Box | null>(null);
    const drawing = documents.find((item) => item.id === selectedId) ?? documents[0] ?? null;
    drawingRef.current = drawing;

    useEffect(() => {
        if (!open) {
            enteredFullscreen.current = false;

            return;
        }

        const shell = shellRef.current;
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        shell?.requestFullscreen?.().then(() => {
            enteredFullscreen.current = true;
        }).catch(() => undefined);

        const onFullscreen = () => {
            if (enteredFullscreen.current && !document.fullscreenElement) {
                onCloseRef.current();
            }
        };
        const onKey = (event: KeyboardEvent) => {
            if (event.key !== 'Escape') {
                return;
            }

            event.preventDefault();

            if (document.fullscreenElement) {
                void document.exitFullscreen();

                return;
            }

            onCloseRef.current();
        };

        document.addEventListener('fullscreenchange', onFullscreen);
        window.addEventListener('keydown', onKey);

        return () => {
            document.body.style.overflow = previousOverflow;
            document.removeEventListener('fullscreenchange', onFullscreen);
            window.removeEventListener('keydown', onKey);

            if (document.fullscreenElement === shell) {
                void document.exitFullscreen();
            }
        };
    }, [open]);

    useEffect(() => {
        if (!open) {
            scan.reset();
        }
    }, [open, scan.reset]);

    useEffect(() => () => {
        scan.reset();
    }, [page, drawing?.id, scan.reset]);

    useEffect(() => {
        const canvas = canvasRef.current;
        const url = drawing?.download_url;

        if (!open || !canvas || !url) {
            return;
        }

        let cancelled = false;
        let pdf: PDFDocumentProxy | null = null;

        (async () => {
            try {
                const response = await fetch(url, { credentials: 'same-origin' });

                if (!response.ok) {
                    return;
                }

                pdf = await getDocument({ data: new Uint8Array(await response.arrayBuffer()) }).promise;

                if (cancelled) {
                    return;
                }

                setPageCount(pdf.numPages);
                const nextPage = Math.min(page, pdf.numPages);
                const pdfPage = await pdf.getPage(nextPage);
                const viewport = pdfPage.getViewport({ scale: zoom });
                canvas.width = viewport.width;
                canvas.height = viewport.height;
                await pdfPage.render({ canvas, viewport }).promise;
            } catch {
                if (!cancelled) {
                    setNotice('The drawing could not be opened.');
                }
            }
        })();

        return () => {
            cancelled = true;
            void pdf?.destroy();
        };
    }, [open, drawing?.download_url, page, zoom]);

    useEffect(() => {
        const scroller = scrollerRef.current;

        if (!open || !scroller) {
            return;
        }

        const onWheel = (event: WheelEvent) => {
            if (!event.ctrlKey && !event.metaKey) {
                return;
            }

            event.preventDefault();
            const factor = event.deltaY < 0 ? 1.1 : 1 / 1.1;
            setZoom((current) => Math.min(6, Math.max(0.4, current * factor)));
        };

        scroller.addEventListener('wheel', onWheel, { passive: false });

        return () => scroller.removeEventListener('wheel', onWheel);
    }, [open]);

    const exit = () => {
        if (document.fullscreenElement) {
            void document.exitFullscreen();
        }

        onClose();
    };

    const toggleCategory = (name: string) => {
        setCategories((current) => (
            current.includes(name) ? current.filter((item) => item !== name) : [...current, name]
        ));
    };

    const addCustomCategory = () => {
        const name = customCategory.trim();

        if (name === '' || categories.some((item) => item.toLowerCase() === name.toLowerCase())) {
            return;
        }

        setCategories((current) => [...current, name]);
        setCustomCategory('');
    };

    const detect = () => {
        if (!drawing || categories.length === 0) {
            return;
        }

        setNotice(null);
        setPicked(null);
        void scan.start({
            takeoffUuid,
            documentId: drawing.id,
            page,
            categories,
        });
    };

    const addOpening = (item: Detection) => {
        if (!drawing || !canEdit) {
            return;
        }

        router.post(route('admin.takeoffs.openings.store', takeoffUuid), {
            tag: item.label,
            is_bulk: false,
            opening_type: item.opening_type === 'window' ? 'window' : 'door',
            quantity: 1,
            product_category: item.category,
            width: item.width,
            height: item.height,
            dimension_unit: 'in',
            scope: 'both',
            disposition: 'active',
            verification_status: 'recorded',
            needs_review: true,
            assumptions: 'Read from the drawing. Confirm the mark before pricing.',
            requirement_document_id: drawing.id,
            requirement_page: page,
            requirement_section: 'Drawing',
            marker: {
                document_id: drawing.id,
                page,
                x: (item.x + item.x2) / 2,
                y: (item.y + item.y2) / 2,
                x2: item.x2,
                y2: item.y2,
            },
        }, { preserveScroll: true });
    };

    const matchOpening = (item: Detection) => {
        if (!drawing || !canEdit || matchId === '') {
            return;
        }

        router.post(route('admin.takeoffs.markers.store', [takeoffUuid, matchId]), {
            document_id: drawing.id,
            page,
            x: (item.x + item.x2) / 2,
            y: (item.y + item.y2) / 2,
            x2: item.x2,
            y2: item.y2,
        }, { preserveScroll: true });
    };

    const beginBox = (event: ReactPointerEvent<HTMLDivElement>) => {
        if (!drawingBox) {
            return;
        }

        const rect = event.currentTarget.getBoundingClientRect();
        const point = {
            x: clamp((event.clientX - rect.left) / rect.width),
            y: clamp((event.clientY - rect.top) / rect.height),
        };
        setDraftBox({ ...point, x2: point.x, y2: point.y });
        event.currentTarget.setPointerCapture(event.pointerId);
    };

    const moveBox = (event: ReactPointerEvent<HTMLDivElement>) => {
        if (!drawingBox || !draftBox) {
            return;
        }

        const rect = event.currentTarget.getBoundingClientRect();
        setDraftBox({
            ...draftBox,
            x2: clamp((event.clientX - rect.left) / rect.width),
            y2: clamp((event.clientY - rect.top) / rect.height),
        });
    };

    const finishBox = () => {
        if (!draftBox) {
            return;
        }

        const box = {
            x: Math.min(draftBox.x, draftBox.x2),
            y: Math.min(draftBox.y, draftBox.y2),
            x2: Math.max(draftBox.x, draftBox.x2),
            y2: Math.max(draftBox.y, draftBox.y2),
        };

        if (box.x2 - box.x > 0.005 && box.y2 - box.y > 0.005) {
            setManualBox(box);
        }

        setDraftBox(null);
        setDrawingBox(false);
    };

    if (!open) {
        return null;
    }

    const known = new Set(openings.map((opening) => (opening.tag ?? '').toUpperCase()).filter(Boolean));
    const shownBox = draftBox ?? manualBox;

    return createPortal(
        <div ref={shellRef} data-dense-ui="" className="fixed inset-0 z-[200] flex h-screen w-screen flex-col bg-[#101418] text-white">
            <div className="flex shrink-0 items-center gap-2 border-b border-white/10 px-3 py-2">
                <Maximize2Icon className="size-4 text-emerald-300" />
                <p className="min-w-0 truncate text-sm font-semibold">{drawing?.original_filename ?? 'Drawing'}</p>
                <select
                    value={drawing?.id ?? ''}
                    onChange={(event) => {
                        setSelectedId(Number(event.target.value));
                        setPage(1);
                        setNotice(null);
                    }}
                    className="h-9 max-w-56 rounded-md border border-white/15 bg-[#1b2128] px-2 text-sm"
                >
                    {documents.map((item) => (
                        <option key={item.id} value={item.id}>{item.original_filename}</option>
                    ))}
                </select>
                <div className="ml-auto flex items-center gap-1">
                    <Button type="button" variant="outline" className="h-9 border-white/20 bg-transparent text-white hover:bg-white/10" onClick={() => setPage((current) => Math.max(1, current - 1))} disabled={page <= 1}>Previous</Button>
                    <span className="px-2 text-sm tabular-nums">Page {page} of {pageCount}</span>
                    <Button type="button" variant="outline" className="h-9 border-white/20 bg-transparent text-white hover:bg-white/10" onClick={() => setPage((current) => Math.min(pageCount, current + 1))} disabled={page >= pageCount}>Next</Button>
                    <Button type="button" variant="outline" className="h-9 border-white/20 bg-transparent px-2 text-white hover:bg-white/10" aria-label="Zoom out" onClick={() => setZoom((current) => Math.max(0.4, current / 1.15))}><MinusIcon className="size-4" /></Button>
                    <span className="w-12 text-center text-xs tabular-nums">{Math.round(zoom * 100)}%</span>
                    <Button type="button" variant="outline" className="h-9 border-white/20 bg-transparent px-2 text-white hover:bg-white/10" aria-label="Zoom in" onClick={() => setZoom((current) => Math.min(6, current * 1.15))}><PlusIcon className="size-4" /></Button>
                    <Button type="button" className="h-9 bg-white text-[#101418] hover:bg-white/90" onClick={exit}>
                        <XIcon className="size-4" />
                        Exit Fullscreen
                    </Button>
                </div>
            </div>
            <div className="flex min-h-0 flex-1">
                <div ref={scrollerRef} className="min-w-0 flex-1 overflow-auto bg-[#1b2128] p-4">
                    <div className="relative inline-block">
                        <canvas ref={canvasRef} className="bg-white shadow" />
                        <div
                            className={`absolute inset-0 ${drawingBox ? 'cursor-crosshair' : 'pointer-events-none'}`}
                            onPointerDown={drawingBox ? beginBox : undefined}
                            onPointerMove={drawingBox ? moveBox : undefined}
                            onPointerUp={drawingBox ? finishBox : undefined}
                        >
                            {detections.map((item, index) => (
                                <button
                                    key={`${item.label}-${index}`}
                                    type="button"
                                    className={`pointer-events-auto absolute border-2 ${scan.highlight ? 'drawing-scan-found' : ''} ${picked === index ? 'border-amber-400 bg-amber-300/30' : 'border-emerald-500 bg-emerald-400/20'}`}
                                        style={{
                                        left: `${item.x * 100}%`,
                                        top: `${item.y * 100}%`,
                                        width: `${Math.max(0.4, (item.x2 - item.x) * 100)}%`,
                                        height: `${Math.max(0.4, (item.y2 - item.y) * 100)}%`,
                                        animationDelay: scan.highlight ? `${index * 60}ms` : undefined,
                                    }}
                                    onClick={(event) => {
                                        event.stopPropagation();
                                        setPicked(index);
                                    }}
                                >
                                    <span className="absolute -top-5 left-0 rounded bg-emerald-700 px-1 text-[11px] font-semibold text-white">{item.label}</span>
                                </button>
                            ))}
                            {shownBox ? (
                                <div
                                    className="pointer-events-none absolute border-2 border-sky-400 bg-sky-300/20"
                                    style={{
                                        left: `${Math.min(shownBox.x, shownBox.x2) * 100}%`,
                                        top: `${Math.min(shownBox.y, shownBox.y2) * 100}%`,
                                        width: `${Math.abs(shownBox.x2 - shownBox.x) * 100}%`,
                                        height: `${Math.abs(shownBox.y2 - shownBox.y) * 100}%`,
                                    }}
                                />
                            ) : null}
                        </div>
                        <DrawingScanOverlay
                            active={scan.active}
                            step={scan.step}
                            categories={scan.categories}
                            highlight={false}
                            onCancel={scan.cancel}
                        />
                    </div>
                </div>
                <aside className="flex w-80 shrink-0 flex-col border-l border-white/10 bg-[#151a20]">
                    <div className="border-b border-white/10 p-3">
                        <p className="text-sm font-semibold">Find on this page</p>
                        <div className="mt-2 flex flex-wrap gap-1.5">
                            {[...starterCategories, ...categories.filter((name) => !starterCategories.includes(name))].map((name) => {
                                const selected = categories.includes(name);

                                return (
                                    <button
                                        key={name}
                                        type="button"
                                        className={`rounded-full px-2.5 py-1 text-xs font-medium ${selected ? 'bg-emerald-600 text-white' : 'bg-white/10 text-white/80'}`}
                                        onClick={() => toggleCategory(name)}
                                    >
                                        {name}
                                    </button>
                                );
                            })}
                        </div>
                        <form className="mt-2 flex gap-2" onSubmit={(event) => { event.preventDefault(); addCustomCategory(); }}>
                            <input
                                value={customCategory}
                                onChange={(event) => setCustomCategory(event.target.value)}
                                placeholder="Custom tag"
                                className="h-9 min-w-0 flex-1 rounded-md border border-white/15 bg-transparent px-2 text-sm"
                            />
                            <Button type="submit" variant="outline" className="h-9 border-white/20 bg-transparent text-white hover:bg-white/10">Add</Button>
                        </form>
                        <Button type="button" className="mt-3 h-9 w-full bg-emerald-600 hover:bg-emerald-700" disabled={!loading && (categories.length === 0 || !drawing)} onClick={() => (loading ? scan.cancel() : detect())}>
                            {loading ? 'Stop scan' : 'Find marks'}
                        </Button>
                        {message ? <p className={`mt-2 text-sm ${configured ? 'text-white/70' : 'text-amber-200'}`}>{message}</p> : null}
                    </div>
                    <div className="min-h-0 flex-1 overflow-y-auto p-3">
                        {detections.length === 0 ? (
                            <p className="text-sm text-white/60">Marks found on this page appear here.</p>
                        ) : detections.map((item, index) => {
                            const onList = known.has(item.label.toUpperCase());

                            return (
                                <div key={`${item.label}-${index}`} className={`mb-2 rounded-lg border p-2 ${picked === index ? 'border-amber-400' : 'border-white/10'}`}>
                                    <button type="button" className="w-full text-left" onClick={() => setPicked(index)}>
                                        <span className="font-semibold">{item.label}</span>
                                        <span className="mt-0.5 block text-xs text-white/60">{[item.category, item.size].filter(Boolean).join(' · ')}</span>
                                    </button>
                                    {canEdit ? (
                                        <div className="mt-2 grid gap-2">
                                            <Button type="button" className="h-8 bg-emerald-600 hover:bg-emerald-700" disabled={onList} onClick={() => addOpening(item)}>
                                                {onList ? 'Already on the list' : 'Add to openings'}
                                            </Button>
                                            <div className="flex gap-1">
                                                <select value={matchId} onChange={(event) => setMatchId(event.target.value)} className="h-8 min-w-0 flex-1 rounded-md border border-white/15 bg-[#1b2128] px-1 text-xs">
                                                    <option value="">Match to…</option>
                                                    {openings.map((opening) => (
                                                        <option key={opening.id} value={opening.id}>{opening.tag || opening.label}</option>
                                                    ))}
                                                </select>
                                                <Button type="button" variant="outline" className="h-8 border-white/20 bg-transparent px-2 text-xs text-white hover:bg-white/10" disabled={matchId === ''} onClick={() => matchOpening(item)}>Match</Button>
                                            </div>
                                        </div>
                                    ) : null}
                                </div>
                            );
                        })}
                    </div>
                    <form
                        className="grid gap-2 border-t border-white/10 p-3"
                        onSubmit={(event) => {
                            event.preventDefault();

                            if (!manualBox || manual.label.trim() === '') {
                                setNotice('Enter a mark and draw a box on the page.');

                                return;
                            }

                            const category = manual.category.trim() || 'Doors';
                            addOpening({
                                label: manual.label.trim(),
                                category,
                                opening_type: category.toLowerCase().includes('window') ? 'window' : 'door',
                                size: null,
                                width: null,
                                height: null,
                                ...{
                                    x: Math.min(manualBox.x, manualBox.x2),
                                    y: Math.min(manualBox.y, manualBox.y2),
                                    x2: Math.max(manualBox.x, manualBox.x2),
                                    y2: Math.max(manualBox.y, manualBox.y2),
                                },
                            });
                        }}
                    >
                        <p className="text-sm font-semibold">Enter a mark</p>
                        <input value={manual.label} onChange={(event) => setManual((current) => ({ ...current, label: event.target.value }))} placeholder="Mark, such as D1" className="h-9 rounded-md border border-white/15 bg-transparent px-2 text-sm" />
                        <input value={manual.category} onChange={(event) => setManual((current) => ({ ...current, category: event.target.value }))} placeholder="Category" className="h-9 rounded-md border border-white/15 bg-transparent px-2 text-sm" />
                        <Button type="button" variant="outline" className="h-9 border-white/20 bg-transparent text-white hover:bg-white/10" onClick={() => setDrawingBox(true)}>
                            {manualBox ? 'Box drawn. Draw again' : 'Draw a box on the page'}
                        </Button>
                        {canEdit ? <Button type="submit" className="h-9 bg-sky-600 hover:bg-sky-700">Add this mark</Button> : null}
                    </form>
                </aside>
            </div>
        </div>,
        document.body,
    );
}
