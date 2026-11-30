import { Button } from '@/Components/ui/button';
import TextInput from '@/Components/TextInput';
import { getDocument, GlobalWorkerOptions, type PDFDocumentProxy } from 'pdfjs-dist';
import worker from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
import { FormEvent, useEffect, useRef, useState } from 'react';

GlobalWorkerOptions.workerSrc = worker;

type Hit = { left: number; top: number; width: number; height: number };

export default function SourceSheet({
    url,
    page,
    drawingNumber,
    highlight,
    onPage,
}: {
    url: string | null;
    page: number;
    drawingNumber: string | null;
    highlight: string;
    onPage: (page: number) => void;
}) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const pdfRef = useRef<PDFDocumentProxy | null>(null);
    const [pdf, setPdf] = useState<PDFDocumentProxy | null>(null);
    const [zoom, setZoom] = useState(1);
    const [pageCount, setPageCount] = useState(1);
    const [hits, setHits] = useState<Hit[]>([]);
    const [query, setQuery] = useState(highlight);
    const [activeHighlight, setActiveHighlight] = useState(highlight);
    const [error, setError] = useState<string | null>(null);
    const [sheet, setSheet] = useState({ width: 1, height: 1 });

    useEffect(() => {
        setQuery(highlight);
        setActiveHighlight(highlight);
    }, [highlight]);

    useEffect(() => {
        if (!url) {
            return;
        }

        let cancelled = false;

        (async () => {
            try {
                setError(null);
                const response = await fetch(url, { credentials: 'same-origin' });

                if (!response.ok) {
                    if (!cancelled) {
                        setError('The drawing could not be opened.');
                    }

                    return;
                }

                const data = new Uint8Array(await response.arrayBuffer());
                const loaded = await getDocument({ data }).promise;

                if (cancelled) {
                    return;
                }

                pdfRef.current = loaded;
                setPdf(loaded);
                setPageCount(loaded.numPages);
            } catch {
                if (!cancelled) {
                    setError('The drawing could not be opened.');
                }
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [url]);

    useEffect(() => {
        const canvas = canvasRef.current;

        if (!canvas || !pdf) {
            return;
        }

        let cancelled = false;
        let task: { cancel: () => void } | null = null;

        (async () => {
            const pdfPage = await pdf.getPage(Math.min(Math.max(page, 1), pdf.numPages));
            const viewport = pdfPage.getViewport({ scale: zoom });
            canvas.width = viewport.width;
            canvas.height = viewport.height;
            setSheet({ width: viewport.width, height: viewport.height });
            task = pdfPage.render({ canvas, viewport });
            await task.promise;
            const text = await pdfPage.getTextContent();
            const needle = activeHighlight.trim().toLowerCase();
            const boxes: Hit[] = [];

            if (needle !== '') {
                for (const item of text.items) {
                    if (!('str' in item) || !item.str.toLowerCase().includes(needle)) {
                        continue;
                    }

                    const [x, y] = viewport.convertToViewportPoint(item.transform[4], item.transform[5]);
                    const height = Math.max(item.height * viewport.scale, 10);
                    boxes.push({
                        left: x,
                        top: y - height,
                        width: Math.max(item.width * viewport.scale, 8),
                        height,
                    });
                }
            }

            if (!cancelled) {
                setHits(boxes);
            }
        })().catch(() => {
            if (!cancelled) {
                setError('The drawing page could not be drawn.');
            }
        });

        return () => {
            cancelled = true;
            task?.cancel();
        };
    }, [pdf, page, zoom, activeHighlight]);

    const search = async (event: FormEvent) => {
        event.preventDefault();
        const pdf = pdfRef.current;
        const needle = query.trim().toLowerCase();

        if (!pdf || needle === '') {
            return;
        }

        for (let number = 1; number <= pdf.numPages; number += 1) {
            const content = await (await pdf.getPage(number)).getTextContent();
            const found = content.items.some((item) => 'str' in item && item.str.toLowerCase().includes(needle));

            if (found) {
                setActiveHighlight(query.trim());
                onPage(number);

                return;
            }
        }

        setError('That text was not found in this drawing.');
    };

    if (!url) {
        return <p className="text-sm text-muted-foreground">Choose an opening to open its drawing page.</p>;
    }

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                <p className="font-medium">{drawingNumber || 'Drawing'} · page {page} of {pageCount}</p>
                <div className="flex gap-1">
                    <Button type="button" size="sm" variant="outline" className="rounded-lg" onClick={() => onPage(Math.max(1, page - 1))}>Previous</Button>
                    <Button type="button" size="sm" variant="outline" className="rounded-lg" onClick={() => onPage(Math.min(pageCount, page + 1))}>Next</Button>
                    <Button type="button" size="sm" variant="outline" className="rounded-lg" onClick={() => setZoom((current) => Math.max(0.5, Number((current - 0.25).toFixed(2))))}>−</Button>
                    <Button type="button" size="sm" variant="outline" className="rounded-lg" onClick={() => setZoom((current) => Math.min(3, Number((current + 0.25).toFixed(2))))}>+</Button>
                </div>
            </div>
            <form className="flex gap-2" onSubmit={search}>
                <TextInput className="w-full" value={query} placeholder="Search this drawing" onChange={(event) => setQuery(event.target.value)} />
                <Button type="submit" size="sm" variant="outline" className="rounded-lg">Find</Button>
            </form>
            {error ? <p className="text-sm text-destructive">{error}</p> : null}
            <div className="max-h-[70vh] overflow-auto rounded-md border bg-white">
                <div className="relative" style={{ width: sheet.width, height: sheet.height }}>
                    <canvas ref={canvasRef} />
                    {hits.map((hit, index) => (
                        <span key={index} className="pointer-events-none absolute bg-amber-300/60" style={{ left: hit.left, top: hit.top, width: hit.width, height: hit.height }} />
                    ))}
                </div>
            </div>
        </div>
    );
}
