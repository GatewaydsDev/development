import FormSection from '@/Components/ContactDirectory/FormSection';
import { Button } from '@/Components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import { FileSignatureIcon, PencilIcon } from 'lucide-react';

type Term = {
    uuid: string;
    label: string;
    amount: string;
    due_on_label: string;
    automatic: boolean;
    status: string;
    message?: string | null;
};

type Contract = {
    uuid: string;
    title: string;
    status_label: string;
    signed_on_label?: string | null;
    notes: string;
    project_name?: string | null;
    project_number?: string | null;
    company?: string | null;
    terms: Term[];
};

export default function Show({ contract }: { contract: Contract }) {
    const project = [contract.project_number, contract.project_name].filter(Boolean).join(' · ');

    return (
        <AuthenticatedLayout
            stickyTitle={contract.title}
            header={(
                <div>
                    <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:text-sm">
                        <Link href={route('admin.contracts.index')} className="hover:text-foreground">Contracts</Link>
                        <span>/</span>
                        <span className="text-foreground">{contract.title}</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{contract.title}</h2>
                </div>
            )}
        >
            <Head title={contract.title} />
            <div className="py-3 sm:py-6">
                <div className="mx-auto max-w-7xl space-y-3 px-3 sm:px-6 lg:px-8">
                    <FormSection
                        title="Contract"
                        icon={FileSignatureIcon}
                        tone="emerald"
                        description={[project, contract.company].filter(Boolean).join(' · ') || 'No project'}
                        action={(
                            <Button asChild className="w-full sm:w-auto">
                                <Link href={route('admin.contracts.edit', contract.uuid)}>
                                    <PencilIcon className="size-4" />
                                    Edit
                                </Link>
                            </Button>
                        )}
                    >
                        <p className="text-sm">
                            {contract.status_label}
                            {contract.signed_on_label ? ` · signed ${contract.signed_on_label}` : ''}
                        </p>
                        {contract.notes ? <p className="mt-3 whitespace-pre-wrap text-sm text-muted-foreground">{contract.notes}</p> : null}
                    </FormSection>
                    <FormSection title="Payment terms" icon={FileSignatureIcon} tone="violet" description="When this contract is signed, these terms show on the client payments page.">
                        <ul className="divide-y overflow-hidden rounded-md border bg-background">
                            {contract.terms.map((term) => (
                                <li key={term.uuid} className="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="min-w-0">
                                        <p className="break-words text-base font-medium">{term.label}</p>
                                        <p className="text-sm text-muted-foreground">
                                            Due {term.due_on_label} · {term.status}
                                            {term.automatic ? ' · automatic' : ''}
                                        </p>
                                        {term.message && term.status !== 'paid' ? <p className="text-sm text-rose-600">{term.message}</p> : null}
                                    </div>
                                    <p className="text-base tabular-nums">${term.amount}</p>
                                </li>
                            ))}
                        </ul>
                    </FormSection>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
