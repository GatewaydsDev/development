import type { ScanDetection } from './useDrawingScan';

type Props = {
    active: boolean;
    step: string;
    categories: string[];
    boxes?: ScanDetection[];
    highlight?: boolean;
    onCancel?: () => void;
};

export default function DrawingScanOverlay({ active, step, categories, boxes = [], highlight = false, onCancel }: Props) {
    if (!active && boxes.length === 0) {
        return null;
    }

    return (
        <div className="pointer-events-none absolute inset-0 z-30 overflow-hidden" aria-hidden={!active}>
            {active ? (
                <>
                    <div className="drawing-scan-beam absolute inset-x-0 h-[18%] bg-gradient-to-b from-transparent via-emerald-400/35 to-transparent" />
                    <div className="absolute left-2 top-2 flex max-w-[calc(100%-5.5rem)] flex-col gap-1">
                        <p className="w-fit rounded-md bg-[#101418]/85 px-2 py-1 text-xs font-medium text-white shadow" role="status">
                            {step || 'Scanning the page'}
                        </p>
                        {categories.length > 0 ? (
                            <p className="w-fit rounded-md bg-[#101418]/75 px-2 py-1 text-[11px] text-emerald-100">
                                {categories.join(', ')}
                            </p>
                        ) : null}
                    </div>
                    {onCancel ? (
                        <button
                            type="button"
                            className="pointer-events-auto absolute right-2 top-2 rounded-md bg-white px-2 py-1 text-xs font-semibold text-[#101418] shadow"
                            onClick={onCancel}
                        >
                            Stop
                        </button>
                    ) : null}
                </>
            ) : null}
            {boxes.map((box, index) => (
                <div
                    key={`${box.label}-${index}`}
                    className={`absolute border-2 border-emerald-500 bg-emerald-400/25 ${highlight ? 'drawing-scan-found' : ''}`}
                    style={{
                        left: `${box.x * 100}%`,
                        top: `${box.y * 100}%`,
                        width: `${Math.max(0.4, (box.x2 - box.x) * 100)}%`,
                        height: `${Math.max(0.4, (box.y2 - box.y) * 100)}%`,
                        animationDelay: highlight ? `${index * 60}ms` : undefined,
                    }}
                >
                    <span className="absolute -top-5 left-0 rounded bg-emerald-700 px-1 text-[11px] font-semibold text-white">{box.label}</span>
                </div>
            ))}
        </div>
    );
}
