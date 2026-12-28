import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';

export type NdaUserOption = {
    id: number;
    name: string;
};

export type NdaDraft = {
    is_nda: boolean;
    nda_signed_at: string;
    nda_expires_at: string;
    nda_notes: string;
    nda_user_ids: number[];
};

export const emptyNda = (): NdaDraft => ({
    is_nda: false,
    nda_signed_at: '',
    nda_expires_at: '',
    nda_notes: '',
    nda_user_ids: [],
});

export function ndaDate(value?: string | null): string {
    if (!value) {
        return '';
    }

    return value.slice(0, 10);
}

export function NdaBadge() {
    return (
        <span className="inline-flex items-center rounded-full border border-red-800 bg-amber-300 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-red-950">
            NDA Protected
        </span>
    );
}

export function NdaBanner() {
    return (
        <div role="status" className="rounded-md border border-amber-700 bg-amber-200 px-3 py-2 text-sm font-semibold text-red-950">
            Confidential Project under NDA — Access & downloads are logged.
        </div>
    );
}

export default function NdaFields({
    value,
    users,
    currentUserId = null,
    onChange,
    errors = {},
}: {
    value: NdaDraft;
    users: NdaUserOption[];
    currentUserId?: number | null;
    onChange: (next: NdaDraft) => void;
    errors?: Partial<Record<keyof NdaDraft, string | undefined>>;
}) {
    const turnOn = (checked: boolean) => {
        if (!checked) {
            onChange({ ...value, is_nda: false });
            return;
        }

        const ids = value.nda_user_ids.length > 0 || currentUserId == null
            ? value.nda_user_ids
            : [currentUserId];

        onChange({ ...value, is_nda: true, nda_user_ids: ids });
    };

    return (
        <div className="flex flex-col gap-4 rounded-lg border border-amber-300 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/40">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="text-sm font-semibold text-red-950 dark:text-amber-100">NDA / Confidential</p>
                    <p className="text-xs text-red-900/80 dark:text-amber-100/80">Only a super admin and the people listed here can open this record. Views and downloads are logged. New projects, takeoffs, and quotations under it start protected too.</p>
                </div>
                <button
                    type="button"
                    role="switch"
                    aria-checked={value.is_nda}
                    onClick={() => turnOn(!value.is_nda)}
                    className={`relative h-7 w-12 shrink-0 rounded-full transition ${value.is_nda ? 'bg-red-700' : 'bg-muted'}`}
                >
                    <span className={`absolute top-0.5 size-6 rounded-full bg-white shadow transition ${value.is_nda ? 'left-5' : 'left-0.5'}`} />
                    <span className="sr-only">NDA / Confidential</span>
                </button>
            </div>
            <InputError message={errors.is_nda} />
            {value.is_nda ? (
                <div className="grid gap-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="flex flex-col gap-2">
                            <InputLabel htmlFor="nda-signed-at" value="Signed (optional)" className="text-red-950 dark:text-amber-100" />
                            <TextInput id="nda-signed-at" type="date" value={value.nda_signed_at} className="h-11 border-amber-400 bg-background" onChange={(event) => onChange({ ...value, nda_signed_at: event.target.value })} />
                            <InputError message={errors.nda_signed_at} />
                        </div>
                        <div className="flex flex-col gap-2">
                            <InputLabel htmlFor="nda-expires-at" value="Expiration (optional)" className="text-red-950 dark:text-amber-100" />
                            <TextInput id="nda-expires-at" type="date" value={value.nda_expires_at} className="h-11 border-amber-400 bg-background" onChange={(event) => onChange({ ...value, nda_expires_at: event.target.value })} />
                            <InputError message={errors.nda_expires_at} />
                        </div>
                    </div>
                    <div className="flex flex-col gap-2">
                        <InputLabel htmlFor="nda-notes" value="NDA notes (optional)" className="text-red-950 dark:text-amber-100" />
                        <textarea id="nda-notes" rows={3} maxLength={5000} value={value.nda_notes} className="w-full rounded-md border border-amber-400 bg-background px-3 py-2 text-sm text-foreground" onChange={(event) => onChange({ ...value, nda_notes: event.target.value })} />
                        <InputError message={errors.nda_notes} />
                    </div>
                    <div className="flex flex-col gap-2">
                        <InputLabel htmlFor="nda-users" value="People who can open this record" className="text-red-950 dark:text-amber-100" />
                        <select
                            id="nda-users"
                            multiple
                            value={value.nda_user_ids.map(String)}
                            className="min-h-32 w-full rounded-md border border-amber-400 bg-background px-3 py-2 text-sm text-foreground"
                            onChange={(event) => onChange({
                                ...value,
                                nda_user_ids: Array.from(event.target.selectedOptions).map((option) => Number(option.value)),
                            })}
                        >
                            {users.map((user) => (
                                <option key={user.id} value={user.id}>{user.name}</option>
                            ))}
                        </select>
                        <p className="text-xs text-red-900/80 dark:text-amber-100/80">Hold the command key to choose more than one person. A super admin can always open it.</p>
                        <InputError message={errors.nda_user_ids} />
                    </div>
                </div>
            ) : null}
        </div>
    );
}
