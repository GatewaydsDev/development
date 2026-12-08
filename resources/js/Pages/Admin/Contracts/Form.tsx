import FormSection from '@/Components/ContactDirectory/FormSection';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import SimpleSelect from '@/Components/ContactDirectory/SimpleSelect';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FileSignatureIcon, PlusIcon, Trash2Icon } from 'lucide-react';
import { FormEvent, KeyboardEvent } from 'react';

type Term = {
    uuid?: string;
    label: string;
    amount: string;
    due_on: string;
    automatic: boolean;
    status?: string;
};

type Contract = {
    uuid: string;
    project_id: string;
    title: string;
    status: string;
    signed_on: string;
    notes: string;
    terms: Term[];
};

type Props = {
    contract: Contract | null;
    projects: { value: string; label: string }[];
};

function formatMoney(value: string): string {
    const raw = value.replace(/\D/g, '').slice(0, 8);

    if (raw === '') {
        return '';
    }

    const padded = raw.padStart(3, '0');
    const dollars = padded.slice(0, -2).replace(/^0+(?=\d)/, '');
    const cents = padded.slice(-2);

    return `${dollars.replace(/\B(?=(\d{3})+(?!\d))/g, ',')}.${cents}`;
}

function allowDigits(event: KeyboardEvent<HTMLInputElement>) {
    if (event.ctrlKey || event.metaKey || event.altKey) {
        return;
    }

    if (['Backspace', 'Delete', 'Tab', 'ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
        return;
    }

    if (!/^\d$/.test(event.key)) {
        event.preventDefault();
    }
}

function blankTerm(): Term {
    return { label: '', amount: '', due_on: '', automatic: false, status: 'scheduled' };
}

export default function Form({ contract, projects }: Props) {
    const form = useForm({
        project_id: contract?.project_id ?? '',
        title: contract?.title ?? '',
        status: contract?.status ?? 'draft',
        signed_on: contract?.signed_on ?? '',
        notes: contract?.notes ?? '',
        terms: contract?.terms?.length ? contract.terms : [blankTerm()],
    });

    const setTerm = (index: number, patch: Partial<Term>) => {
        form.setData('terms', form.data.terms.map((term, item) => (item === index ? { ...term, ...patch } : term)));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            terms: data.terms.map((term) => ({
                ...term,
                amount: term.amount.replace(/,/g, ''),
            })),
        }));
        const visit = { preserveScroll: true };

        if (contract) {
            form.patch(route('admin.contracts.update', contract.uuid), visit);
        } else {
            form.post(route('admin.contracts.store'), visit);
        }
    };

    return (
        <AuthenticatedLayout
            stickyTitle={contract ? 'Edit contract' : 'New contract'}
            header={(
                <div>
                    <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:text-sm">
                        <Link href={route('admin.contracts.index')} className="hover:text-foreground">Contracts</Link>
                        <span>/</span>
                        <span className="text-foreground">{contract ? contract.title : 'New'}</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{contract ? 'Edit contract' : 'New contract'}</h2>
                </div>
            )}
        >
            <Head title={contract ? 'Edit contract' : 'New contract'} />
            <div className="py-3 sm:py-6">
                <form onSubmit={submit} className="mx-auto max-w-7xl space-y-3 px-3 sm:px-6 lg:px-8">
                    <FormSection title="Contract" icon={FileSignatureIcon} tone="emerald" description="The project needs a client company so its terms can be paid.">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <SimpleSelect
                                id="project"
                                label="Project"
                                value={form.data.project_id}
                                onChange={(value) => form.setData('project_id', value)}
                                options={projects}
                                placeholder="Select a project"
                                error={form.errors.project_id}
                            />
                            <div>
                                <InputLabel htmlFor="title" value="Title" />
                                <TextInput id="title" className="mt-1 block h-12 w-full text-base" value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                                <InputError message={form.errors.title} className="mt-2" />
                            </div>
                            <SimpleSelect
                                id="status"
                                label="Status"
                                value={form.data.status}
                                onChange={(value) => form.setData('status', value)}
                                options={[{ value: 'draft', label: 'Draft' }, { value: 'signed', label: 'Signed' }]}
                                error={form.errors.status}
                            />
                            <div>
                                <InputLabel htmlFor="signed-on" value="Signed on" />
                                <TextInput id="signed-on" type="date" className="mt-1 block h-12 w-full text-base" value={form.data.signed_on} onChange={(event) => form.setData('signed_on', event.target.value)} />
                                <InputError message={form.errors.signed_on} className="mt-2" />
                            </div>
                        </div>
                        <div className="mt-3">
                            <InputLabel htmlFor="notes" value="Notes" />
                            <textarea id="notes" className="mt-1 block min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-base" value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                            <InputError message={form.errors.notes} className="mt-2" />
                        </div>
                    </FormSection>
                    <FormSection title="Payment terms" icon={FileSignatureIcon} tone="violet" description="Each row is one payment. Automatic charges the saved card on the due date after the contract is signed.">
                        <div className="space-y-3">
                            {form.data.terms.map((term, index) => {
                                const locked = term.status === 'paid' || term.status === 'processing';

                                return (
                                    <div key={term.uuid ?? index} className="grid gap-3 rounded-md border bg-background p-3 sm:grid-cols-2 lg:grid-cols-[1fr_10rem_11rem_auto_auto] lg:items-end">
                                        <div>
                                            <InputLabel htmlFor={`term-label-${index}`} value="Name" />
                                            <TextInput id={`term-label-${index}`} className="mt-1 block h-12 w-full text-base" value={term.label} disabled={locked} onChange={(event) => setTerm(index, { label: event.target.value })} />
                                            <InputError message={form.errors[`terms.${index}.label`]} className="mt-2" />
                                        </div>
                                        <div>
                                            <InputLabel htmlFor={`term-amount-${index}`} value="Amount" />
                                            <div className="relative mt-1">
                                                <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground">$</span>
                                                <TextInput id={`term-amount-${index}`} inputMode="numeric" className="block h-12 w-full pl-7 text-base tabular-nums" value={term.amount} disabled={locked} onKeyDown={allowDigits} onChange={(event) => setTerm(index, { amount: formatMoney(event.target.value) })} />
                                            </div>
                                            <InputError message={form.errors[`terms.${index}.amount`]} className="mt-2" />
                                        </div>
                                        <div>
                                            <InputLabel htmlFor={`term-due-${index}`} value="Due" />
                                            <TextInput id={`term-due-${index}`} type="date" className="mt-1 block h-12 w-full text-base" value={term.due_on} disabled={locked} onChange={(event) => setTerm(index, { due_on: event.target.value })} />
                                            <InputError message={form.errors[`terms.${index}.due_on`]} className="mt-2" />
                                        </div>
                                        <label className="flex h-12 items-center gap-2 text-sm">
                                            <input type="checkbox" checked={term.automatic} disabled={locked} onChange={(event) => setTerm(index, { automatic: event.target.checked })} />
                                            Automatic
                                        </label>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="h-12"
                                            disabled={locked || form.data.terms.length === 1}
                                            onClick={() => form.setData('terms', form.data.terms.filter((_, item) => item !== index))}
                                        >
                                            <Trash2Icon className="size-4" />
                                            Remove
                                        </Button>
                                    </div>
                                );
                            })}
                            <InputError message={form.errors.terms} className="mt-2" />
                            <Button type="button" variant="outline" onClick={() => form.setData('terms', [...form.data.terms, blankTerm()])}>
                                <PlusIcon className="size-4" />
                                Add a term
                            </Button>
                        </div>
                    </FormSection>
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <Button type="submit" className="w-full sm:w-auto" disabled={form.processing}>
                            {form.processing ? 'Saving…' : 'Save contract'}
                        </Button>
                        <Button type="button" variant="outline" className="w-full sm:w-auto" asChild>
                            <Link href={route('admin.contracts.index')}>Cancel</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AuthenticatedLayout>
    );
}
