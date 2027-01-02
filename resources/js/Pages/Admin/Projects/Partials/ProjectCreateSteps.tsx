import { cn } from '@/lib/utils';
import { scrollToProjectSection } from '@/lib/projectSectionNav';
import { Link } from '@inertiajs/react';
import { useState } from 'react';

export type ProjectCreateStepSection =
    | 'details'
    | 'bid-dates'
    | 'addendums'
    | 'companies'
    | 'contractors'
    | 'prices'
    | 'scope'
    | 'revisions'
    | 'notes'
    | 'installation-estimates';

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
        detail: 'Mark the openings on the drawings, then build the installation estimate packages.',
        section: 'installation-estimates',
        links: [
            { label: 'Takeoffs', href: route('admin.takeoffs.index') },
            { label: 'Projects', href: route('admin.projects.index') },
        ],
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
            { label: 'Projects', href: route('admin.projects.index') },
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

export function ProjectCreateStepsRail() {
    const [selected, setSelected] = useState(projectCreateSteps[0]?.number ?? 1);
    const current = projectCreateSteps.find((step) => step.number === selected) ?? projectCreateSteps[0];

    return (
        <aside
            aria-label="Project process steps"
            className="flex flex-col gap-1.5 lg:sticky lg:top-[calc(var(--app-sticky-top,4.75rem)+5.75rem)] lg:self-start"
        >
            <p className="px-0.5 text-xs font-medium text-muted-foreground">Process steps</p>
            <div className="grid grid-cols-3 gap-1.5 lg:grid-cols-1">
                {projectCreateSteps.map((step) => {
                    const active = step.number === selected;

                    return (
                        <button
                            key={step.number}
                            type="button"
                            aria-pressed={active}
                            onClick={() => {
                                setSelected(step.number);
                                scrollToProjectSection(step.section);
                            }}
                            className={cn(
                                'flex h-11 min-w-0 items-center gap-2 rounded-md border px-2 text-left',
                                active
                                    ? 'border-sky-700 bg-sky-700 text-white'
                                    : 'border-sky-200 bg-white/90 text-foreground dark:border-sky-900 dark:bg-sky-950/50',
                            )}
                        >
                            <span
                                className={cn(
                                    'flex size-6 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold',
                                    active ? 'bg-white/20 text-white' : 'bg-sky-100 text-sky-800 dark:bg-sky-900 dark:text-sky-100',
                                )}
                            >
                                {step.number}
                            </span>
                            <span className="truncate text-xs font-medium lg:text-sm">{step.title}</span>
                        </button>
                    );
                })}
            </div>
            {current ? (
                <div className="min-h-[5.25rem] rounded-md border border-sky-200 bg-white/90 px-2.5 py-2 text-xs text-muted-foreground dark:border-sky-900 dark:bg-sky-950/50">
                    <p className="font-medium text-foreground">
                        Step {current.number}: {current.title}
                    </p>
                    <p className="mt-1">{current.detail}</p>
                    {current.links ? (
                        <p className="mt-1.5 flex flex-wrap gap-x-2 gap-y-0.5">
                            {current.links.map((link) => (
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
            ) : null}
        </aside>
    );
}
