import type { SavedRecipient } from '@/Pages/Email/ComposeMail';
import { Trash2Icon, UserPlusIcon } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';

type ComposeSavedRecipientsProps = {
    recipients: SavedRecipient[];
    recipientName: string;
    saveRecipients: boolean;
    onRecipientName: (value: string) => void;
    onSaveRecipients: (value: boolean) => void;
    onPick: (email: string) => void;
    onSaveCurrent: () => void;
    onRemove: (id: number) => void;
};

export default function ComposeSavedRecipients({
    recipients,
    recipientName,
    saveRecipients,
    onRecipientName,
    onSaveRecipients,
    onPick,
    onSaveCurrent,
    onRemove,
}: ComposeSavedRecipientsProps) {
    const { t } = useTranslation('mail');
    const [open, setOpen] = useState(false);

    return (
        <div className="relative">
            <button
                type="button"
                className="inline-flex min-h-11 items-center rounded-md border border-border px-3 text-sm text-muted-foreground touch-manipulation hover:bg-muted hover:text-foreground"
                aria-expanded={open}
                onClick={() => setOpen((value) => !value)}
            >
                {t('savedRecipients')}
            </button>
            {open ? (
                <div className="absolute end-0 z-30 mt-1 w-72 rounded-lg border border-border bg-background p-3 shadow-lg">
                    <label className="mb-2 flex items-center gap-2 text-sm text-foreground">
                        <input
                            type="checkbox"
                            checked={saveRecipients}
                            onChange={(event) => onSaveRecipients(event.target.checked)}
                            className="rounded border-border text-emerald-700 focus:ring-ring"
                        />
                        {t('saveRecipients')}
                    </label>
                    <div className="mb-2 flex items-center justify-between gap-2">
                        <p className="text-sm font-medium text-foreground">{t('savedRecipients')}</p>
                        <button
                            type="button"
                            className="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                            onClick={onSaveCurrent}
                        >
                            <UserPlusIcon className="size-3.5" />
                            {t('saveRecipient')}
                        </button>
                    </div>
                    <input
                        value={recipientName}
                        onChange={(event) => onRecipientName(event.target.value)}
                        placeholder={t('recipientName')}
                        className="mb-2 h-9 w-full rounded-md border border-border bg-background px-2 text-sm text-foreground"
                    />
                    {recipients.length === 0 ? (
                        <p className="text-xs text-muted-foreground">{t('noSavedRecipients')}</p>
                    ) : (
                        <ul className="grid max-h-48 gap-1 overflow-auto">
                            {recipients.map((recipient) => (
                                <li key={recipient.id} className="flex items-center gap-1">
                                    <button
                                        type="button"
                                        className="min-h-10 min-w-0 flex-1 truncate rounded-md px-2 py-1.5 text-left text-sm hover:bg-muted"
                                        onClick={() => {
                                            onPick(recipient.email);
                                            setOpen(false);
                                        }}
                                    >
                                        <span className="block truncate text-foreground">{recipient.name || recipient.email}</span>
                                        {recipient.name ? (
                                            <span className="block truncate text-xs text-muted-foreground">{recipient.email}</span>
                                        ) : null}
                                    </button>
                                    <button
                                        type="button"
                                        className="inline-flex size-9 shrink-0 items-center justify-center text-muted-foreground hover:text-foreground"
                                        aria-label={`${t('removeRecipient')} ${recipient.email}`}
                                        onClick={() => onRemove(recipient.id)}
                                    >
                                        <Trash2Icon className="size-3.5" />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            ) : null}
        </div>
    );
}
