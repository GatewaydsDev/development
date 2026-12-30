import { Button } from '@/Components/ui/button';
import { XIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';

type ComposeVariablesBarProps = {
    tokens: string[];
    values: Record<string, string>;
    unfilled: string[];
    onChange: (key: string, value: string) => void;
    onRemove: (key: string) => void;
    onHighlightUnfilled: () => void;
};

export default function ComposeVariablesBar({
    tokens,
    values,
    unfilled,
    onChange,
    onRemove,
    onHighlightUnfilled,
}: ComposeVariablesBarProps) {
    const { t } = useTranslation('mail');

    if (tokens.length === 0) {
        return null;
    }

    return (
        <div className="border-b border-border bg-emerald-50/60 px-3 py-2 dark:bg-emerald-950/20">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                <p className="text-xs font-semibold uppercase tracking-wide text-emerald-800 dark:text-emerald-200">
                    {t('composeVariables')}
                </p>
                {unfilled.length > 0 ? (
                    <Button type="button" variant="outline" className="h-8 px-2 text-xs" onClick={onHighlightUnfilled}>
                        {t('composeHighlightUnfilled', { count: unfilled.length })}
                    </Button>
                ) : (
                    <p className="text-xs text-emerald-800 dark:text-emerald-200">{t('composeVariablesFilled')}</p>
                )}
            </div>
            <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                {tokens.map((token) => {
                    const empty = (values[token] ?? '').trim() === '';

                    return (
                        <div key={token} className="relative rounded-md border border-border bg-background px-2 pb-2 pt-2">
                            <button
                                type="button"
                                className="absolute right-1 top-1 inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                                aria-label={`${t('composeRemoveVariable')} {{${token}}}`}
                                onClick={() => onRemove(token)}
                            >
                                <XIcon className="size-3.5" />
                            </button>
                            <label className="grid gap-1 pr-7 text-xs text-muted-foreground">
                                <span className={empty ? 'font-medium text-amber-800 dark:text-amber-200' : ''}>
                                    {`{{${token}}}`}
                                </span>
                                <input
                                    value={values[token] ?? ''}
                                    onChange={(event) => onChange(token, event.target.value)}
                                    className={`h-9 rounded-md border bg-background px-2 text-sm text-foreground ${
                                        empty ? 'border-amber-400' : 'border-border'
                                    }`}
                                />
                            </label>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
