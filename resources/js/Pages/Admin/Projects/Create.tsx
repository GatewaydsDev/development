import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import ProjectForm from './Partials/ProjectForm';
import type { ProjectOptions } from './types';

type CreateProps = {
    options: ProjectOptions;
};

export default function Create({ options }: CreateProps) {
    const steps: { title: string; detail: string; links?: { label: string; href: string }[] }[] = [
        {
            title: 'Lead',
            detail: 'A lead arrives. Record it before any project is created.',
            links: [{ label: 'Leads', href: route('admin.leads.index') }],
        },
        {
            title: 'Introduction email',
            detail: 'Open the lead and send the introduction email. Ask for the drawings and the addendums.',
            links: [{ label: 'Leads', href: route('admin.leads.index') }],
        },
        {
            title: 'Project',
            detail: 'Save the project on this page: name, customer, address, and who owns it.',
        },
        {
            title: 'Drawings and addendums',
            detail: 'When the files arrive, scan the drawings and the addendums.',
            links: [
                { label: 'Drawing scanner', href: route('admin.drawing-scans.index') },
                { label: 'Addendum scanner', href: route('admin.addendum-readings.index') },
            ],
        },
        {
            title: 'Takeoff',
            detail: 'Mark the openings on the drawings.',
            links: [{ label: 'Takeoffs', href: route('admin.takeoffs.index') }],
        },
        {
            title: 'Supplier quotations',
            detail: 'Ask the suppliers to price those openings.',
            links: [{ label: 'Supplier quotations', href: route('admin.supplier-quotations.index') }],
        },
        {
            title: 'Quotation and bid',
            detail: 'Send the customer the price. Turn it into a bid when the job calls for one.',
            links: [
                { label: 'Quotations', href: route('admin.quotations.index') },
                { label: 'Bids', href: route('admin.bids.index') },
            ],
        },
        {
            title: 'Award',
            detail: 'When the job is awarded, email the contract to be signed, then keep the signed terms.',
            links: [
                { label: 'Contract signing', href: route('admin.contract-signings.index') },
                { label: 'Contracts', href: route('admin.contracts.index') },
            ],
        },
        {
            title: 'Follow the job',
            detail: 'Project control tracks the awarded work.',
            links: [{ label: 'Project control', href: route('admin.project-control.index') }],
        },
    ];

    return (
        <AuthenticatedLayout
            fullWidth
            header={
                <div>
                    <nav
                        aria-label="Breadcrumb"
                        className="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                    >
                        <span>Administration</span>
                        <span>/</span>
                        <Link
                            href={route('admin.projects.index')}
                            className="transition hover:text-foreground"
                        >
                            Projects
                        </Link>
                        <span>/</span>
                        <span className="text-foreground">Add</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        Add project
                    </h2>
                </div>
            }
        >
            <Head title="Add Project" />

            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-4 px-4 sm:px-6 lg:px-8">
                    <section aria-label="How a new project starts" className="rounded-lg border border-sky-200 bg-sky-50/80 p-3 dark:border-sky-900 dark:bg-sky-950/30">
                        <h3 className="text-sm font-semibold text-sky-900 dark:text-sky-100">How a new project starts</h3>
                        <ol className="mt-2 grid gap-1.5 sm:grid-cols-2 xl:grid-cols-3">
                            {steps.map((step, index) => (
                                <li key={step.title} className="rounded-md border border-sky-100 bg-white/70 px-2.5 py-1.5 text-xs dark:border-sky-900/60 dark:bg-sky-950/40">
                                    <p className="font-medium text-foreground">{index + 1}. {step.title}</p>
                                    <p className="mt-0.5 text-muted-foreground">{step.detail}</p>
                                    {step.links ? (
                                        <p className="mt-1 flex flex-wrap gap-x-2 gap-y-0.5">
                                            {step.links.map((link) => (
                                                <Link key={link.label} href={link.href} className="text-sky-800 underline dark:text-sky-200">{link.label}</Link>
                                            ))}
                                        </p>
                                    ) : null}
                                </li>
                            ))}
                        </ol>
                    </section>
                    <ProjectForm
                        action={route('admin.projects.store')}
                        submitLabel="Create project"
                        title="Project information"
                        description="Save the project after the lead is recorded and the introduction email has asked for the drawings and addendums."
                        options={options}
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}

