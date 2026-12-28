import type { LeadEmailTemplate } from '@/Pages/Admin/Leads/MailPicker';
import { SquarePenIcon } from 'lucide-react';

type Props = {
    templates: LeadEmailTemplate[];
    mailTo?: string | null;
    mailCc?: string | null;
    onOpen: (template: LeadEmailTemplate) => void;
};

export default function LeadMailList({ templates, mailTo, mailCc, onOpen }: Props) {
    return (
        <div className="space-y-3">
            <p className="text-sm text-muted-foreground">
                To {mailTo || 'no contact email yet'}
                {mailCc ? ` · Cc ${mailCc}` : ''}
            </p>
            {templates.length === 0 ? (
                <p className="text-sm text-muted-foreground">No email template yet. Add one under Email templates, then choose it here.</p>
            ) : (
                <ul className="divide-y overflow-hidden rounded-md border bg-background">
                    {templates.map((template) => (
                        <li key={template.uuid}>
                            <button type="button" className="flex w-full items-center justify-between gap-3 px-3 py-2 text-left hover:bg-muted" onClick={() => onOpen(template)}>
                                <span className="min-w-0">
                                    <span className="block truncate text-sm font-medium">{template.name}</span>
                                    <span className="block truncate text-xs text-muted-foreground">
                                        {[template.category, template.subject].filter(Boolean).join(' · ') || 'No subject yet'}
                                    </span>
                                </span>
                                <span className="inline-flex shrink-0 items-center gap-1 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                    <SquarePenIcon className="size-3.5" />
                                    Compose
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
