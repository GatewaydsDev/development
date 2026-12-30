import type { MailTemplateOption } from '@/Pages/Email/ComposeMail';
import { Button } from '@/Components/ui/button';
import { PanelRightCloseIcon, PanelRightOpenIcon } from 'lucide-react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';

type ComposeTemplatePanelProps = {
    open: boolean;
    templates: MailTemplateOption[];
    selectedUuid: string;
    onToggle: () => void;
    onSelect: (uuid: string) => void;
    onInsert: (template: MailTemplateOption) => void;
    onAppend: (template: MailTemplateOption) => void;
};

export default function ComposeTemplatePanel({
    open,
    templates,
    selectedUuid,
    onToggle,
    onSelect,
    onInsert,
    onAppend,
}: ComposeTemplatePanelProps) {
    const { t } = useTranslation('mail');
    const [query, setQuery] = useState('');
    const selected = templates.find((template) => template.uuid === selectedUuid) ?? null;
    const filtered = useMemo(() => {
        const needle = query.trim().toLowerCase();

        if (needle === '') {
            return templates;
        }

        return templates.filter((template) =>
            `${template.name} ${template.category} ${template.subject}`.toLowerCase().includes(needle),
        );
    }, [query, templates]);

    if (!open) {
        return (
            <button
                type="button"
                className="inline-flex min-h-11 items-center gap-2 rounded-md border border-border px-3 text-sm text-foreground hover:bg-muted lg:min-h-0 lg:h-full lg:w-12 lg:flex-col lg:justify-start lg:px-2 lg:py-3"
                onClick={onToggle}
            >
                <PanelRightOpenIcon className="size-4" />
                <span className="lg:hidden">{t('composeTemplatesPanel')}</span>
            </button>
        );
    }

    return (
        <aside className="flex min-h-0 flex-col rounded-lg border border-border bg-card">
            <div className="flex items-center justify-between gap-2 border-b border-border px-3 py-2">
                <div>
                    <p className="text-sm font-semibold text-foreground">{t('composeTemplatesPanel')}</p>
                    <p className="text-xs text-muted-foreground">{t('composeTemplatesHelp')}</p>
                </div>
                <button
                    type="button"
                    className="inline-flex size-9 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                    aria-label={t('composeHideTemplates')}
                    onClick={onToggle}
                >
                    <PanelRightCloseIcon className="size-4" />
                </button>
            </div>
            <div className="border-b border-border p-3">
                <label className="sr-only" htmlFor="compose-template-search">{t('composeSearchTemplates')}</label>
                <input
                    id="compose-template-search"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder={t('composeSearchTemplates')}
                    className="h-10 w-full rounded-md border border-border bg-background px-2 text-sm text-foreground"
                />
            </div>
            <ul className="min-h-0 flex-1 overflow-auto p-2">
                {filtered.map((template) => (
                    <li key={template.uuid}>
                        <button
                            type="button"
                            className={`mb-1 w-full rounded-md border px-3 py-2 text-left ${
                                selectedUuid === template.uuid
                                    ? 'border-emerald-600 bg-emerald-50 dark:bg-emerald-950/40'
                                    : 'border-transparent hover:bg-muted'
                            }`}
                            onClick={() => onSelect(template.uuid)}
                        >
                            <span className="flex items-center justify-between gap-2">
                                <span className="truncate text-sm font-medium text-foreground">{template.name}</span>
                                <span className="shrink-0 rounded-full bg-muted px-2 py-0.5 text-[10px] uppercase tracking-wide text-muted-foreground">
                                    {template.category === 'built_in' ? t('predefinedTemplates') : template.category}
                                </span>
                            </span>
                            <span className="mt-1 block truncate text-xs text-muted-foreground">{template.subject}</span>
                        </button>
                    </li>
                ))}
            </ul>
            {selected ? (
                <div className="grid gap-2 border-t border-border p-3">
                    <p className="text-xs text-muted-foreground">{selected.subject}</p>
                    <div className="grid grid-cols-2 gap-2">
                        <Button type="button" className="h-10 bg-emerald-700 text-white hover:bg-emerald-800" onClick={() => onInsert(selected)}>
                            {t('composeInsertReplace')}
                        </Button>
                        <Button type="button" variant="outline" className="h-10" onClick={() => onAppend(selected)}>
                            {t('composeAppendSection')}
                        </Button>
                    </div>
                </div>
            ) : null}
        </aside>
    );
}
