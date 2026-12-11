import { type RequestMark, type RequestMarkStatus } from '@/lib/requestMarks';
import { createPortal } from 'react-dom';

type Props = {
    items: RequestMark[];
};

export default function ApprovedRequests({ items }: Props) {
    if (items.length === 0) {
        return <p className="text-sm text-muted-foreground">Nothing from this request has been approved.</p>;
    }

    return (
        <div className="space-y-2">
            {items.map((item) => (
                <p key={item.term} className="whitespace-pre-wrap rounded bg-emerald-100 px-2 py-1.5 text-sm text-emerald-950 dark:bg-emerald-950/50 dark:text-emerald-50">
                    {item.term}
                </p>
            ))}
        </div>
    );
}

export function RequestSelectionMenu({
    top,
    left,
    status,
    onChoose,
}: {
    top: number;
    left: number;
    status: RequestMarkStatus;
    onChoose: (status: RequestMarkStatus) => void;
}) {
    if (typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div
            className="request-selection-menu fixed z-[80]"
            style={{ top: Math.max(8, top), left: Math.max(8, left) }}
            onMouseDown={(event) => event.preventDefault()}
        >
            {(['approved', 'dismissed'] as const).map((choice) => (
                <button
                    key={choice}
                    type="button"
                    className={status === choice ? `is-${choice}` : ''}
                    onMouseDown={(event) => {
                        event.preventDefault();
                        event.stopPropagation();
                        onChoose(status === choice ? 'pending' : choice);
                    }}
                >
                    {choice === 'approved'
                        ? (status === 'approved' ? 'Approved' : 'Approve')
                        : (status === 'dismissed' ? 'Disapproved' : 'Disapprove')}
                </button>
            ))}
        </div>,
        document.body,
    );
}
