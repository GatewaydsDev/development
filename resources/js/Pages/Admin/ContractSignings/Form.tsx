import EmailTemplates, { type ContractEmailTemplate } from '@/Pages/Admin/ContractSignings/EmailTemplates';
import FormSection from '@/Components/ContactDirectory/FormSection';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import SimpleSelect from '@/Components/ContactDirectory/SimpleSelect';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { PlusIcon, SendIcon, Trash2Icon } from 'lucide-react';
import { FormEvent, KeyboardEvent, useRef } from 'react';

type Term = {
    label: string;
    amount: string;
    due_on: string;
    automatic: boolean;
};

type Job = {
    value: string;
    label: string;
    name: string;
    customer: string;
    payable: boolean;
    deposit: string | null;
    balance: string | null;
};

type Signing = {
    uuid: string;
    project_control_id: string;
    title: string;
    recipient_name: string;
    recipient_email: string;
    conditions: string;
    payment_terms: Term[];
    email_template_id?: string;
    email_subject?: string;
    email_body?: string;
};

type Props = {
    signing: Signing | null;
    jobs: Job[];
    defaultConditions: string;
    emailTemplates: ContractEmailTemplate[];
    emailCategories: { id: string; name: string }[];
};

const DEFAULT_EMAIL_SUBJECT = 'Contract to sign: {{contract_title}}';
const DEFAULT_EMAIL_BODY = '<p>Hi {{recipient_name}},</p><p>{{company_name}} has a contract ready for you to review and sign: {{contract_title}}.</p><p>The page includes the payment terms and the terms and conditions.</p><p><a href="{{contract_link}}">Open the contract</a></p>';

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

function isoDays(days: number): string {
    const date = new Date();
    date.setDate(date.getDate() + days);
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
}

function blankTerm(): Term {
    return { label: '', amount: '', due_on: '', automatic: false };
}

export default function Form({ signing, jobs, defaultConditions, emailTemplates, emailCategories }: Props) {
    const send = useRef(false);
    const form = useForm({
        project_control_id: signing?.project_control_id ?? '',
        recipient_name: signing?.recipient_name ?? '',
        recipient_email: signing?.recipient_email ?? '',
        title: signing?.title ?? '',
        email_template_id: signing?.email_template_id ?? '',
        email_subject: signing?.email_subject ?? DEFAULT_EMAIL_SUBJECT,
        email_body: signing?.email_body ?? DEFAULT_EMAIL_BODY,
        conditions: signing?.conditions ?? defaultConditions,
        payment_terms: signing?.payment_terms?.length ? signing.payment_terms : [blankTerm()],
        send: false,
    });
    const selected = jobs.find((job) => job.value === form.data.project_control_id);

    const setTerm = (index: number, patch: Partial<Term>) => {
        form.setData('payment_terms', form.data.payment_terms.map((term, item) => (item === index ? { ...term, ...patch } : term)));
    };

    const chooseJob = (value: string) => {
        const job = jobs.find((item) => item.value === value);
        const empty = form.data.payment_terms.length === 1 && form.data.payment_terms[0].label === '';
        const terms = empty && job ? suggestedTerms(job) : form.data.payment_terms;

        form.setData({
            ...form.data,
            project_control_id: value,
            recipient_name: form.data.recipient_name || job?.customer || '',
            title: form.data.title || (job ? `${job.name} contract` : ''),
            payment_terms: terms,
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            send: send.current,
            email_template_id: data.email_template_id || null,
            payment_terms: data.payment_terms.map((term) => ({
                ...term,
                amount: term.amount.replace(/,/g, ''),
            })),
        }));
        const visit = { preserveScroll: true };

        if (signing) {
            form.patch(route('admin.contract-signings.update', signing.uuid), visit);
        } else {
            form.post(route('admin.contract-signings.store'), visit);
        }
    };

    return (
        <AuthenticatedLayout
            stickyTitle={signing ? 'Edit contract' : 'New contract'}
            header={(
                <div>
                    <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:text-sm">
                        <Link href={route('admin.contract-signings.index')} className="hover:text-foreground">Contract signing</Link>
                        <span>/</span>
                        <span className="text-foreground">{signing ? signing.title : 'New'}</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{signing ? 'Edit contract' : 'New contract'}</h2>
                </div>
            )}
        >
            <Head title={signing ? 'Edit contract' : 'New contract'} />
            <div className="py-3 sm:py-6">
                <form onSubmit={submit} className="mx-auto max-w-7xl space-y-3 px-3 sm:px-6 lg:px-8">
                    <FormSection title="Awarded job" icon={SendIcon} tone="emerald" description="Only jobs whose award status says awarded are listed.">
                        {jobs.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No awarded jobs yet. Set a job’s award status to Awarded in Project control.</p>
                        ) : (
                            <div className="grid gap-3 lg:grid-cols-2">
                                <SimpleSelect
                                    id="job"
                                    label="Job"
                                    value={form.data.project_control_id}
                                    onChange={chooseJob}
                                    options={jobs.map((job) => ({ value: job.value, label: job.label }))}
                                    placeholder="Select an awarded job"
                                    error={form.errors.project_control_id}
                                />
                                <div>
                                    <InputLabel htmlFor="title" value="Contract title" />
                                    <TextInput id="title" className="mt-1 block h-12 w-full text-base" value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                                    <InputError message={form.errors.title} className="mt-2" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="recipient-name" value="Recipient name" />
                                    <TextInput id="recipient-name" className="mt-1 block h-12 w-full text-base" value={form.data.recipient_name} onChange={(event) => form.setData('recipient_name', event.target.value)} />
                                    <InputError message={form.errors.recipient_name} className="mt-2" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="recipient-email" value="Recipient email" />
                                    <TextInput id="recipient-email" type="email" className="mt-1 block h-12 w-full text-base" value={form.data.recipient_email} onChange={(event) => form.setData('recipient_email', event.target.value)} />
                                    <InputError message={form.errors.recipient_email} className="mt-2" />
                                </div>
                            </div>
                        )}
                        {selected && !selected.payable ? (
                            <p className="mt-3 text-sm text-amber-800 dark:text-amber-200">This job is not linked to a client company, so the signed terms will not appear on Payments.</p>
                        ) : null}
                    </FormSection>
                    <FormSection title="Email" icon={SendIcon} tone="sky" description="Choose a saved email. The sign link is filled in when the message is sent.">
                        <EmailTemplates
                            templates={emailTemplates}
                            categories={emailCategories}
                            subject={form.data.email_subject}
                            body={form.data.email_body}
                            templateId={form.data.email_template_id}
                            values={{
                                recipient_name: form.data.recipient_name,
                                contract_title: form.data.title,
                                contract_link: 'Sign link',
                                job_name: selected?.name ?? '',
                                job_code: selected?.label.split(' · ')[0] ?? '',
                                job_customer: selected?.customer ?? '',
                                company_name: 'Company',
                            }}
                            onChange={(next) => form.setData({
                                ...form.data,
                                email_subject: next.subject,
                                email_body: next.body,
                                email_template_id: next.templateId,
                            })}
                        />
                    </FormSection>
                    <FormSection title="Payment terms" icon={SendIcon} tone="violet" description="These amounts are part of the contract the customer signs.">
                        <div className="space-y-3">
                            {form.data.payment_terms.map((term, index) => (
                                <div key={index} className="grid gap-3 rounded-md border bg-background p-3 lg:grid-cols-[1fr_10rem_11rem_auto_auto] lg:items-end">
                                    <div>
                                        <InputLabel htmlFor={`term-label-${index}`} value="Name" />
                                        <TextInput id={`term-label-${index}`} className="mt-1 block h-12 w-full text-base" value={term.label} onChange={(event) => setTerm(index, { label: event.target.value })} />
                                        <InputError message={form.errors[`payment_terms.${index}.label`]} className="mt-2" />
                                    </div>
                                    <div>
                                        <InputLabel htmlFor={`term-amount-${index}`} value="Amount" />
                                        <div className="relative mt-1">
                                            <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground">$</span>
                                            <TextInput id={`term-amount-${index}`} inputMode="numeric" className="block h-12 w-full pl-7 text-base tabular-nums" value={term.amount} onKeyDown={allowDigits} onChange={(event) => setTerm(index, { amount: formatMoney(event.target.value) })} />
                                        </div>
                                        <InputError message={form.errors[`payment_terms.${index}.amount`]} className="mt-2" />
                                    </div>
                                    <div>
                                        <InputLabel htmlFor={`term-due-${index}`} value="Due" />
                                        <TextInput id={`term-due-${index}`} type="date" className="mt-1 block h-12 w-full text-base" value={term.due_on} onChange={(event) => setTerm(index, { due_on: event.target.value })} />
                                        <InputError message={form.errors[`payment_terms.${index}.due_on`]} className="mt-2" />
                                    </div>
                                    <label className="flex h-12 items-center gap-2 text-sm">
                                        <input type="checkbox" checked={term.automatic} onChange={(event) => setTerm(index, { automatic: event.target.checked })} />
                                        Automatic
                                    </label>
                                    <Button type="button" variant="outline" className="h-12" disabled={form.data.payment_terms.length === 1} onClick={() => form.setData('payment_terms', form.data.payment_terms.filter((_, item) => item !== index))}>
                                        <Trash2Icon className="size-4" />
                                        Remove
                                    </Button>
                                </div>
                            ))}
                            <InputError message={form.errors.payment_terms} className="mt-2" />
                            <Button type="button" variant="outline" onClick={() => form.setData('payment_terms', [...form.data.payment_terms, blankTerm()])}>
                                <PlusIcon className="size-4" />
                                Add a term
                            </Button>
                        </div>
                    </FormSection>
                    <FormSection title="Terms and conditions" icon={SendIcon} tone="amber" description="The customer reads this before signing. Change any line that does not fit the job.">
                        <textarea className="block min-h-64 w-full rounded-md border border-input bg-background px-3 py-2 text-base leading-6" value={form.data.conditions} onChange={(event) => form.setData('conditions', event.target.value)} />
                        <InputError message={form.errors.conditions} className="mt-2" />
                    </FormSection>
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <Button type="submit" className="w-full sm:w-auto" disabled={form.processing || jobs.length === 0} onClick={() => { send.current = false; }}>
                            {form.processing && !send.current ? 'Saving…' : 'Save draft'}
                        </Button>
                        <Button type="submit" className="w-full sm:w-auto" disabled={form.processing || jobs.length === 0} onClick={() => { send.current = true; }}>
                            <SendIcon className="size-4" />
                            {form.processing && send.current ? 'Sending…' : 'Send for signature'}
                        </Button>
                        <Button type="button" variant="outline" className="w-full sm:w-auto" asChild>
                            <Link href={route('admin.contract-signings.index')}>Cancel</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AuthenticatedLayout>
    );
}

function suggestedTerms(job: Job): Term[] {
    const terms: Term[] = [];

    if (job.deposit) {
        terms.push({ label: 'Deposit', amount: job.deposit, due_on: isoDays(7), automatic: false });
    }

    if (job.balance) {
        terms.push({ label: 'Balance', amount: job.balance, due_on: isoDays(30), automatic: false });
    }

    return terms.length > 0 ? terms : [blankTerm()];
}
