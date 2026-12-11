import { Button } from '@/Components/ui/button';
import { cn } from '@/lib/utils';
import { Link, router } from '@inertiajs/react';
import { CheckIcon, SquarePenIcon } from 'lucide-react';
import { useState } from 'react';

export type LeadEmailTemplate = {
    id: number;
    uuid: string;
    name: string;
    subject: string;
    category: string;
    body: string;
};

type Category = { id: string; name: string };

type Props = {
    leadUuid: string;
    kind: 'introduction' | 'follow_up';
    defaultCategory: string;
    templates: LeadEmailTemplate[];
    categories: Category[];
    selectedId?: number | null;
    recipient?: string | null;
    copies?: string | null;
    canCompose: boolean;
    onReview?: () => void;
};

function composeHref(leadUuid: string, template: LeadEmailTemplate, recipient?: string | null, copies?: string | null): string {
    return route('mailbox.index', {
        compose: 1,
        template: template.uuid,
        to: recipient || undefined,
        cc: copies || undefined,
        lead: leadUuid,
    });
}

export default function MailPicker({ leadUuid, kind, defaultCategory, templates, categories, selectedId, recipient, copies, canCompose, onReview }: Props) {
    const selected = templates.find((template) => template.id === selectedId);
    const [category, setCategory] = useState(selected?.category || defaultCategory);
    const visible = templates.filter((template) => (template.category || defaultCategory) === category);
    const href = selected ? composeHref(leadUuid, selected, recipient, copies) : null;

    const openMail = (template: LeadEmailTemplate) => {
        setCategory(template.category || defaultCategory);
        router.patch(route('admin.leads.email', leadUuid), {
            kind,
            email_template_id: template.id,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                if (onReview) {
                    onReview();
                    return;
                }

                if (canCompose) {
                    router.visit(composeHref(leadUuid, template, recipient, copies));
                }
            },
        });
    };

    return (
        <div className="space-y-3">
            <div className="flex gap-2 overflow-x-auto overscroll-x-contain px-0.5 py-1">
                {categories.map((option) => {
                    const active = option.id === category;

                    return (
                        <button key={option.id} type="button" aria-pressed={active} className="w-[7.5rem] shrink-0" onClick={() => {
                            setCategory(option.id);
                            const inCategory = templates.filter((template) => (template.category || defaultCategory) === option.id);
                            const chosen = inCategory.find((template) => template.id === selectedId) ?? inCategory[0];

                            if (chosen && option.id === defaultCategory) {
                                openMail(chosen);
                            }
                        }}>
                            <span className={cn(
                                'flex h-12 w-full items-center justify-center rounded-md border bg-card px-2 text-center text-xs font-medium leading-4',
                                active ? 'border-2 border-emerald-600' : 'border-emerald-600',
                            )}>
                                <span className="line-clamp-2">{option.name}</span>
                            </span>
                        </button>
                    );
                })}
                {visible.map((template) => {
                    const active = template.id === selectedId;

                    return (
                        <button key={template.id} type="button" aria-pressed={active} className="w-[7.5rem] shrink-0" onClick={() => openMail(template)}>
                            <span className={cn(
                                'relative flex h-12 w-full items-center justify-center rounded-md bg-card px-2 text-center text-xs font-medium leading-4',
                                active ? 'border-2 border-emerald-600' : 'border border-border',
                            )}>
                                {active ? <CheckIcon className="absolute top-1 right-1 size-3.5 text-emerald-600" /> : null}
                                <span className="line-clamp-2">{template.name}</span>
                            </span>
                        </button>
                    );
                })}
            </div>
            {visible.length === 0 ? (
                <p className="text-sm text-muted-foreground">No email is saved in {category} yet. Add one under Email templates, then pick it here.</p>
            ) : null}
            {selected ? (
                <div className="rounded-lg border border-border bg-muted/40 p-3 text-sm">
                    <p className="font-medium">{selected.name}</p>
                    <p className="mt-1 text-muted-foreground">{selected.subject || 'No subject yet.'}</p>
                </div>
            ) : null}
            {onReview ? (
                <Button type="button" onClick={onReview}>
                    <SquarePenIcon className="size-4" />
                    Review and send
                </Button>
            ) : canCompose && href ? (
                <Button asChild>
                    <Link href={href}>
                        <SquarePenIcon className="size-4" />
                        Send this email
                    </Link>
                </Button>
            ) : null}
        </div>
    );
}
