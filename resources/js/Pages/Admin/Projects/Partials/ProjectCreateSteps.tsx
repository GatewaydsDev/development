import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { ChevronDownIcon } from 'lucide-react';
import { ReactNode, useState } from 'react';

export type ProjectCreateStepSection =
    | 'details'
    | 'bid-dates'
    | 'addendums'
    | 'companies'
    | 'contractors'
    | 'prices'
    | 'scope'
    | 'revisions'
    | 'notes';

export type ProjectCreateStep = {
    number: number;
    title: string;
    detail: string;
    section: ProjectCreateStepSection;
    links?: { label: string; href: string }[];
};

export const projectCreateSteps: ProjectCreateStep[] = [
    {
        number: 1,
        title: 'Lead',
        detail: 'A lead arrives. Record it before any project is created.',
        section: 'details',
        links: [{ label: 'Leads', href: route('admin.leads.index') }],
    },
    {
        number: 2,
        title: 'Introduction email',
        detail: 'Open the lead and send the introduction email. Ask for the drawings and the addendums.',
        section: 'details',
        links: [{ label: 'Leads', href: route('admin.leads.index') }],
    },
    {
        number: 3,
        title: 'Project',
        detail: 'Save the project on this page: name, customer, address, and who owns it.',
        section: 'details',
    },
    {
        number: 4,
        title: 'Drawings and addendums',
        detail: 'When the files arrive, scan the drawings and the addendums.',
        section: 'addendums',
        links: [
            { label: 'Drawing scanner', href: route('admin.drawing-scans.index') },
            { label: 'Addendum scanner', href: route('admin.addendum-readings.index') },
        ],
    },
    {
        number: 5,
        title: 'Takeoff',
        detail: 'Mark the openings on the drawings.',
        section: 'revisions',
        links: [{ label: 'Takeoffs', href: route('admin.takeoffs.index') }],
    },
    {
        number: 6,
        title: 'Supplier quotations',
        detail: 'Ask the suppliers to price those openings.',
        section: 'prices',
        links: [{ label: 'Supplier quotations', href: route('admin.supplier-quotations.index') }],
    },
    {
        number: 7,
        title: 'Quotation and bid',
        detail: 'Send the customer the price. Turn it into a bid when the job calls for one.',
        section: 'bid-dates',
        links: [
            { label: 'Quotations', href: route('admin.quotations.index') },
            { label: 'Bids', href: route('admin.bids.index') },
        ],
    },
    {
        number: 8,
        title: 'Award',
        detail: 'When the job is awarded, email the contract to be signed, then keep the signed terms.',
        section: 'notes',
        links: [
            { label: 'Contract signing', href: route('admin.contract-signings.index') },
            { label: 'Contracts', href: route('admin.contracts.index') },
        ],
    },
    {
        number: 9,
        title: 'Follow the job',
        detail: 'Project control tracks the awarded work.',
        section: 'notes',
        links: [{ label: 'Project control', href: route('admin.project-control.index') }],
    },
];

export function stepsForSection(section: ProjectCreateStepSection): ProjectCreateStep[] {
    return projectCreateSteps.filter((step) => step.section === section);
}

function ProjectCreateStepCard({ step }: { step: ProjectCreateStep }) {
    const [open, setOpen] = useState(false);

    return (
        <div className="rounded-lg border border-sky-200 bg-white/90 shadow-sm dark:border-sky-900 dark:bg-sky-950/50">
            <button
                type="button"
                className="flex w-full items-start justify-between gap-2 px-2.5 py-2 text-left"
                aria-expanded={open}
                onClick={() => setOpen((value) => !value)}
            >
                <span className="min-w-0">
                    <span className="block text-[11px] font-semibold uppercase tracking-wide text-sky-800 dark:text-sky-200">
                        Step {step.number}
                    </span>
                    <span className="block text-sm font-medium text-foreground">{step.title}</span>
                </span>
                <ChevronDownIcon
                    className={cn(
                        'mt-0.5 size-4 shrink-0 text-sky-800 transition-transform motion-safe:duration-300 dark:text-sky-200',
                        open && 'rotate-180',
                    )}
                />
            </button>
            <div
                className={cn(
                    'grid motion-safe:transition-[grid-template-rows,opacity] motion-safe:duration-300',
                    open ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0',
                )}
                inert={!open ? true : undefined}
                aria-hidden={!open}
            >
                <div className="overflow-hidden">
                    <div className="border-t border-sky-100 px-2.5 py-2 text-xs text-muted-foreground dark:border-sky-900/60">
                        <p>{step.detail}</p>
                        {step.links ? (
                            <p className="mt-1.5 flex flex-wrap gap-x-2 gap-y-0.5">
                                {step.links.map((link) => (
                                    <Link
                                        key={link.label}
                                        href={link.href}
                                        className="text-sky-800 underline dark:text-sky-200"
                                    >
                                        {link.label}
                                    </Link>
                                ))}
                            </p>
                        ) : null}
                    </div>
                </div>
            </div>
        </div>
    );
}

export function ProjectFormStepLayout({
    section,
    enabled,
    extraSteps = [],
    children,
}: {
    section: ProjectCreateStepSection;
    enabled: boolean;
    extraSteps?: ProjectCreateStep[];
    children: ReactNode;
}) {
    const steps = enabled ? [...stepsForSection(section), ...extraSteps] : [];

    if (steps.length === 0) {
        return children;
    }

    return (
        <div className="grid items-start gap-3 xl:grid-cols-[minmax(0,1fr)_15.5rem]">
            <aside className="flex flex-col gap-2 xl:sticky xl:top-24 xl:order-2">
                {steps.map((step) => (
                    <ProjectCreateStepCard key={step.title} step={step} />
                ))}
            </aside>
            <div className="min-w-0 xl:order-1">{children}</div>
        </div>
    );
}
