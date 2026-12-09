import type { LeadEmailTemplate } from '@/Pages/Admin/Leads/MailPicker';
import { Link } from '@inertiajs/react';
import { SquarePenIcon } from 'lucide-react';

type Props = {
    leadUuid: string;
    templates: LeadEmailTemplate[];
    mailTo?: string | null;
    mailCc?: string | null;
    canCompose: boolean;
};

export function leadComposeHref(leadUuid: string, template: LeadEmailTemplate, mailTo?: string | null, mailCc?: string | null): string {
    return route('mailbox.index', {
        compose: 1,
        template: template.uuid,
        lead: leadUuid,
        to: mailTo || undefined,
        cc: mailCc || undefined,
    });
}

export default function LeadMailList({ leadUuid, templates, mailTo, mailCc, canCompose }: Props) {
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
                    {templates.map((template) => {
                        const href = leadComposeHref(leadUuid, template, mailTo, mailCc);
                        const line = (
                            <>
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
                            </>
                        );

                        return (
                            <li key={template.uuid}>
                                {canCompose ? (
                                    <Link href={href} className="flex items-center justify-between gap-3 px-3 py-2 hover:bg-muted">
                                        {line}
                                    </Link>
                                ) : (
                                    <div className="flex items-center justify-between gap-3 px-3 py-2 opacity-70">{line}</div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
            {!canCompose ? (
                <p className="text-sm text-muted-foreground">Mailbox access is required before a template can open a message.</p>
            ) : null}
        </div>
    );
}
