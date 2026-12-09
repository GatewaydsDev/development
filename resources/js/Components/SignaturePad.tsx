import { cn } from '@/lib/utils';
import { EraserIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

type SignaturePadProps = {
    value?: string | null;
    className?: string;
    guided?: boolean;
    onChange: (dataUrl: string | null) => void;
};

export default function SignaturePad({
    value,
    className,
    guided = false,
    onChange,
}: SignaturePadProps) {
    const canvasRef = useRef<HTMLCanvasElement | null>(null);
    const drawing = useRef(false);
    const guidedRef = useRef(guided);
    const lastPoint = useRef<{ x: number; y: number } | null>(null);
    const [inking, setInking] = useState(false);
    guidedRef.current = guided;
    const signed = Boolean(value);

    const resizeCanvas = () => {
        const canvas = canvasRef.current;

        if (!canvas) {
            return;
        }

        const ratio = window.devicePixelRatio || 1;
        const width = canvas.clientWidth;
        const height = canvas.clientHeight;
        const current = canvas.toDataURL('image/png');

        canvas.width = Math.max(1, Math.round(width * ratio));
        canvas.height = Math.max(1, Math.round(height * ratio));

        const context = canvas.getContext('2d');

        if (!context) {
            return;
        }

        context.scale(ratio, ratio);
        context.lineCap = 'round';
        context.lineJoin = 'round';
        context.lineWidth = guidedRef.current ? 2.4 : 2.25;
        context.strokeStyle = '#111827';

        if (!guidedRef.current) {
            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, width, height);
        }

        if (current && current !== 'data:,') {
            const image = new Image();
            image.onload = () => {
                context.drawImage(image, 0, 0, width, height);
            };
            image.src = current;
        }
    };

    useEffect(() => {
        resizeCanvas();
        window.addEventListener('resize', resizeCanvas);

        return () => window.removeEventListener('resize', resizeCanvas);
    }, []);

    useEffect(() => {
        const canvas = canvasRef.current;
        const context = canvas?.getContext('2d');

        if (!canvas || !context) {
            return;
        }

        if (!value) {
            if (guided) {
                context.clearRect(0, 0, canvas.clientWidth, canvas.clientHeight);
            }

            return;
        }

        const image = new Image();
        image.onload = () => {
            context.clearRect(0, 0, canvas.clientWidth, canvas.clientHeight);
            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, canvas.clientWidth, canvas.clientHeight);
            context.drawImage(image, 0, 0, canvas.clientWidth, canvas.clientHeight);
        };
        image.src = value;
    }, [value]);

    const pointFromEvent = (
        event: React.PointerEvent<HTMLCanvasElement>,
    ) => {
        const canvas = canvasRef.current;

        if (!canvas) {
            return null;
        }

        const bounds = canvas.getBoundingClientRect();

        return {
            x: event.clientX - bounds.left,
            y: event.clientY - bounds.top,
        };
    };

    const emitChange = () => {
        const canvas = canvasRef.current;

        if (!canvas) {
            return;
        }

        onChange(canvas.toDataURL('image/png'));
    };

    const clearPad = () => {
        const canvas = canvasRef.current;
        const context = canvas?.getContext('2d');

        if (!canvas || !context) {
            return;
        }

        context.clearRect(0, 0, canvas.clientWidth, canvas.clientHeight);

        if (!guided) {
            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, canvas.clientWidth, canvas.clientHeight);
        }

        setInking(false);
        onChange(null);
    };

    const canvas = (
        <canvas
            ref={canvasRef}
            className={cn(
                'touch-none',
                guided
                    ? 'absolute inset-0 h-full w-full bg-transparent'
                    : 'h-44 w-full rounded-md border border-border bg-white',
                !guided && className,
            )}
            onPointerDown={(event) => {
                const point = pointFromEvent(event);

                if (!point) {
                    return;
                }

                drawing.current = true;
                lastPoint.current = point;
                setInking(true);
                event.currentTarget.setPointerCapture(event.pointerId);
            }}
            onPointerMove={(event) => {
                if (!drawing.current) {
                    return;
                }

                const pad = canvasRef.current;
                const context = pad?.getContext('2d');
                const point = pointFromEvent(event);

                if (!pad || !context || !point || !lastPoint.current) {
                    return;
                }

                const previous = lastPoint.current;
                const midpoint = {
                    x: (previous.x + point.x) / 2,
                    y: (previous.y + point.y) / 2,
                };

                context.beginPath();
                context.moveTo(previous.x, previous.y);
                context.quadraticCurveTo(previous.x, previous.y, midpoint.x, midpoint.y);
                context.stroke();
                lastPoint.current = point;
            }}
            onPointerUp={(event) => {
                drawing.current = false;
                lastPoint.current = null;
                setInking(false);

                if (event.currentTarget.hasPointerCapture(event.pointerId)) {
                    event.currentTarget.releasePointerCapture(event.pointerId);
                }

                emitChange();
            }}
            onPointerCancel={() => {
                drawing.current = false;
                lastPoint.current = null;
                setInking(false);
                emitChange();
            }}
        />
    );

    if (!guided) {
        return canvas;
    }

    return (
        <div
            className={cn(
                'relative h-44 w-full overflow-hidden rounded-xl border border-dashed border-slate-300 bg-slate-50 shadow-inner dark:border-slate-600 dark:bg-slate-100',
                className,
            )}
        >
            {canvas}
            {!signed && !inking && (
                <div className="pointer-events-none absolute inset-0 z-10 flex flex-col items-center justify-end pb-9">
                    <span className="text-sm font-medium tracking-wide text-slate-400">Sign here</span>
                    <div className="mt-2 w-[78%] border-b border-dashed border-slate-300" />
                </div>
            )}
            {signed && (
                <span className="pointer-events-none absolute top-2 left-2 z-20 rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">
                    Signed
                </span>
            )}
            <button
                type="button"
                aria-label="Clear signature"
                onPointerDown={(event) => event.stopPropagation()}
                onClick={clearPad}
                className="absolute top-2 right-2 z-20 inline-flex h-7 items-center gap-1 rounded-md border border-slate-200 bg-white/95 px-2 text-xs font-medium text-slate-600 shadow-sm hover:bg-white"
            >
                <EraserIcon className="size-3.5" />
                Clear
            </button>
        </div>
    );
}
