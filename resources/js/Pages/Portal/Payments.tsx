import FormSection from '@/Components/ContactDirectory/FormSection';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { CreditCardIcon, ReceiptIcon, Trash2Icon } from 'lucide-react';
import { FormEvent, KeyboardEvent, useEffect, useState } from 'react';

type Method = {
    brand?: string | null;
    last4?: string | null;
    exp_month?: number | null;
    exp_year?: number | null;
};

type Term = {
    uuid: string;
    label: string;
    amount: string;
    due_on: string;
    automatic: boolean;
    status: string;
    message?: string | null;
    contract: string;
    project: string;
};

type Payment = {
    uuid: string;
    amount: string;
    description: string;
    status: string;
    transaction_id?: string | null;
    message?: string | null;
    author?: string | null;
    created_at?: string | null;
};

type AcceptConfig = {
    apiLoginId: string;
    clientKey: string;
    acceptJsUrl: string;
};

type Props = {
    company: string;
    configured: boolean;
    accept: AcceptConfig | null;
    method: Method | null;
    terms: Term[];
    payments: Payment[];
};

type AcceptResponse = {
    messages: { resultCode: string; message: { text: string }[] };
    opaqueData?: { dataDescriptor: string; dataValue: string };
};

declare global {
    interface Window {
        Accept?: {
            dispatchData: (secureData: unknown, handler: (response: AcceptResponse) => void) => void;
        };
    }
}

const months = Array.from({ length: 12 }, (_, index) => String(index + 1).padStart(2, '0'));

function digits(value: string, max: number): string {
    return value.replace(/\D/g, '').slice(0, max);
}

function formatCardNumber(value: string): string {
    return digits(value, 19).replace(/(\d{4})(?=\d)/g, '$1 ');
}

type CardBrand = 'visa' | 'mastercard' | 'amex' | 'discover' | 'diners' | 'jcb' | 'unionpay';

const cardBrandNames: Record<CardBrand, string> = {
    visa: 'Visa',
    mastercard: 'Mastercard',
    amex: 'American Express',
    discover: 'Discover',
    diners: 'Diners Club',
    jcb: 'JCB',
    unionpay: 'UnionPay',
};

function cardBrand(number: string): CardBrand | null {
    const value = number.replace(/\D/g, '');

    if (value.startsWith('4')) {
        return 'visa';
    }

    if (/^5[1-5]/.test(value)) {
        return 'mastercard';
    }

    if (value.length >= 4 && value.startsWith('2')) {
        const prefix = Number(value.slice(0, 4));

        if (prefix >= 2221 && prefix <= 2720) {
            return 'mastercard';
        }
    }

    if (/^3[47]/.test(value)) {
        return 'amex';
    }

    if (/^35(2[89]|[3-8])/.test(value)) {
        return 'jcb';
    }

    if (/^3(0[0-5]|[68])/.test(value)) {
        return 'diners';
    }

    if (/^(6011|65|64[4-9])/.test(value)) {
        return 'discover';
    }

    if (value.startsWith('62')) {
        return 'unionpay';
    }

    return null;
}

function brandFromName(name?: string | null): CardBrand | null {
    const value = (name ?? '').toLowerCase();

    if (value.includes('visa')) {
        return 'visa';
    }

    if (value.includes('master')) {
        return 'mastercard';
    }

    if (value.includes('american') || value.includes('amex')) {
        return 'amex';
    }

    if (value.includes('discover')) {
        return 'discover';
    }

    if (value.includes('diners')) {
        return 'diners';
    }

    if (value.includes('jcb')) {
        return 'jcb';
    }

    if (value.includes('union')) {
        return 'unionpay';
    }

    return null;
}

function CardBrandIcon({ brand }: { brand: CardBrand | null }) {
    if (!brand) {
        return null;
    }

    const name = cardBrandNames[brand];

    return (
        <span className="inline-flex h-6 w-10 shrink-0 items-center justify-center" title={name} aria-label={name}>
            {brand === 'visa' ? (
                <svg viewBox="0 0 40 24" className="h-6 w-10" aria-hidden="true">
                    <rect width="40" height="24" rx="3" fill="#1a1f71" />
                    <text x="20" y="16" textAnchor="middle" fill="#fff" fontSize="9" fontWeight="700" fontFamily="Arial, sans-serif">VISA</text>
                </svg>
            ) : null}
            {brand === 'mastercard' ? (
                <svg viewBox="0 0 40 24" className="h-6 w-10" aria-hidden="true">
                    <rect width="40" height="24" rx="3" fill="#fff" stroke="#e5e7eb" />
                    <circle cx="16" cy="12" r="6" fill="#eb001b" />
                    <circle cx="24" cy="12" r="6" fill="#f79e1b" />
                    <path d="M20 7.4a6 6 0 0 1 0 9.2 6 6 0 0 1 0-9.2z" fill="#ff5f00" />
                </svg>
            ) : null}
            {brand === 'amex' ? (
                <svg viewBox="0 0 40 24" className="h-6 w-10" aria-hidden="true">
                    <rect width="40" height="24" rx="3" fill="#2e77bc" />
                    <text x="20" y="15.5" textAnchor="middle" fill="#fff" fontSize="7" fontWeight="700" fontFamily="Arial, sans-serif">AMEX</text>
                </svg>
            ) : null}
            {brand === 'discover' ? (
                <svg viewBox="0 0 40 24" className="h-6 w-10" aria-hidden="true">
                    <rect width="40" height="24" rx="3" fill="#fff" stroke="#e5e7eb" />
                    <circle cx="26" cy="12" r="6" fill="#f76b1c" />
                    <text x="11" y="15" fill="#111" fontSize="6" fontWeight="700" fontFamily="Arial, sans-serif">DISC</text>
                </svg>
            ) : null}
            {brand === 'diners' ? (
                <svg viewBox="0 0 40 24" className="h-6 w-10" aria-hidden="true">
                    <rect width="40" height="24" rx="3" fill="#fff" stroke="#e5e7eb" />
                    <circle cx="20" cy="12" r="7" fill="none" stroke="#0b4ea2" strokeWidth="1.5" />
                    <path d="M20 5v14" stroke="#0b4ea2" strokeWidth="1.5" />
                </svg>
            ) : null}
            {brand === 'jcb' ? (
                <svg viewBox="0 0 40 24" className="h-6 w-10" aria-hidden="true">
                    <rect width="40" height="24" rx="3" fill="#fff" stroke="#e5e7eb" />
                    <rect x="6" y="5" width="8" height="14" rx="2" fill="#0e4c96" />
                    <rect x="16" y="5" width="8" height="14" rx="2" fill="#e21836" />
                    <rect x="26" y="5" width="8" height="14" rx="2" fill="#009b3a" />
                </svg>
            ) : null}
            {brand === 'unionpay' ? (
                <svg viewBox="0 0 40 24" className="h-6 w-10" aria-hidden="true">
                    <rect width="40" height="24" rx="3" fill="#fff" stroke="#e5e7eb" />
                    <path d="M8 5h10l-3 14H5z" fill="#e21836" />
                    <path d="M16 5h10l-3 14H13z" fill="#00447c" />
                    <path d="M24 5h10l-3 14H21z" fill="#007b84" />
                </svg>
            ) : null}
        </span>
    );
}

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

export default function Payments({ company, configured, accept, method, terms, payments }: Props) {
    const [replacing, setReplacing] = useState(method === null);
    const [cardNumber, setCardNumber] = useState('');
    const [month, setMonth] = useState('');
    const [year, setYear] = useState('');
    const [cardCode, setCardCode] = useState('');
    const [zip, setZip] = useState('');
    const [cardError, setCardError] = useState('');
    const [savingCard, setSavingCard] = useState(false);
    const [payingTerm, setPayingTerm] = useState<string | null>(null);
    const [termError, setTermError] = useState('');
    const pay = useForm({ amount: '', description: '' });

    useEffect(() => {
        if (!accept || document.querySelector('script[data-accept-js]')) {
            return;
        }

        const script = document.createElement('script');
        script.src = accept.acceptJsUrl;
        script.async = true;
        script.dataset.acceptJs = 'true';
        document.body.appendChild(script);
    }, [accept]);

    const saveCard = (event: FormEvent) => {
        event.preventDefault();
        setCardError('');

        if (!accept || !window.Accept) {
            setCardError(configured ? 'The card form is still loading. Try again.' : 'Authorize.net is not configured yet.');
            return;
        }

        setSavingCard(true);
        window.Accept.dispatchData({
            authData: {
                clientKey: accept.clientKey,
                apiLoginID: accept.apiLoginId,
            },
            cardData: {
                cardNumber: cardNumber.replace(/\s/g, ''),
                month,
                year,
                cardCode,
                zip,
            },
        }, (response) => {
            if (response.messages.resultCode === 'Error' || !response.opaqueData) {
                setSavingCard(false);
                setCardError(response.messages.message.map((item) => item.text).join(' '));
                return;
            }

            router.post(route('portal.payments.method.store'), {
                data_descriptor: response.opaqueData.dataDescriptor,
                data_value: response.opaqueData.dataValue,
            }, {
                preserveScroll: true,
                onFinish: () => {
                    setSavingCard(false);
                    setCardNumber('');
                    setCardCode('');
                },
                onSuccess: () => setReplacing(false),
                onError: (errors) => setCardError(errors.card ?? 'The card could not be saved.'),
            });
        });
    };

    const sendPayment = (event: FormEvent) => {
        event.preventDefault();
        pay.transform((data) => ({
            ...data,
            amount: data.amount.replace(/,/g, ''),
        }));
        pay.post(route('portal.payments.store'), {
            preserveScroll: true,
            onSuccess: () => pay.reset(),
        });
    };

    const expiration = method?.exp_month && method.exp_year
        ? `${String(method.exp_month).padStart(2, '0')}/${method.exp_year}`
        : null;

    return (
        <AuthenticatedLayout
            stickyTitle="Payments"
            header={(
                <div>
                    <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:mb-2 sm:text-sm">
                        <span>Account</span>
                        <span>/</span>
                        <span className="text-foreground">Payments</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">Payments</h2>
                </div>
            )}
        >
            <Head title="Payments" />
            <div className="py-3 sm:py-6">
                <div className="mx-auto max-w-7xl space-y-3 px-3 sm:space-y-4 sm:px-6 lg:px-8">
                    <FormSection title="Contract terms" icon={ReceiptIcon} tone="violet" description="Signed project contracts. A term marked automatic is charged to the card on its due date.">
                        {termError ? <p className="mb-3 text-sm text-rose-600">{termError}</p> : null}
                        {terms.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No signed contract terms yet.</p>
                        ) : (
                            <ul className="divide-y overflow-hidden rounded-md border bg-background">
                                {terms.map((term) => (
                                    <li key={term.uuid} className="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                        <div className="min-w-0">
                                            <p className="break-words text-base font-medium">{term.label}</p>
                                            <p className="text-sm text-muted-foreground">
                                                {term.project || term.contract}
                                                {term.project ? ` · ${term.contract}` : ''}
                                                {` · due ${term.due_on}`}
                                                {` · ${term.status}`}
                                                {term.automatic ? ' · automatic' : ''}
                                            </p>
                                            {term.message && term.status !== 'paid' ? <p className="text-sm text-rose-600">{term.message}</p> : null}
                                        </div>
                                        <div className="flex flex-col gap-2 sm:items-end">
                                            <p className="text-base tabular-nums">${term.amount}</p>
                                            {term.status !== 'paid' ? (
                                                <div className="flex flex-wrap gap-2">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        onClick={() => router.patch(route('portal.payments.terms.update', term.uuid), { automatic: !term.automatic }, { preserveScroll: true })}
                                                    >
                                                        {term.automatic ? 'Stop automatic' : 'Charge automatically'}
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        disabled={!configured || method === null || payingTerm === term.uuid}
                                                        onClick={() => {
                                                            setTermError('');
                                                            setPayingTerm(term.uuid);
                                                            router.post(route('portal.payments.terms.pay', term.uuid), {}, {
                                                                preserveScroll: true,
                                                                onError: (errors) => setTermError(errors.terms ?? 'The payment could not be sent.'),
                                                                onFinish: () => setPayingTerm(null),
                                                            });
                                                        }}
                                                    >
                                                        {payingTerm === term.uuid ? 'Sending…' : 'Pay this term'}
                                                    </Button>
                                                </div>
                                            ) : null}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </FormSection>
                    <div className="grid gap-3 lg:grid-cols-2 lg:gap-4">
                    <FormSection title="Card on file" icon={CreditCardIcon} tone="emerald" description={`Saved for ${company}. The card number goes to Authorize.net and is not stored here.`}>
                        {!configured ? (
                            <p className="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
                                Authorize.net is not configured yet. Add the sandbox keys to the server environment, then reload this page.
                            </p>
                        ) : null}
                        {method && !replacing ? (
                            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                <p className="flex items-center gap-2 text-base">
                                    <CardBrandIcon brand={brandFromName(method.brand)} />
                                    <span>
                                        <span className="font-medium">{method.brand || 'Card'}</span>
                                        <span className="text-muted-foreground"> ···· {method.last4 || '····'}</span>
                                    {expiration ? <span className="text-muted-foreground"> · expires {expiration}</span> : null}
                                    </span>
                                </p>
                                <div className="flex gap-2">
                                    <Button type="button" variant="outline" className="flex-1 sm:flex-none" onClick={() => setReplacing(true)}>Replace</Button>
                                    <Button type="button" variant="outline" className="flex-1 sm:flex-none" onClick={() => router.delete(route('portal.payments.method.destroy'), { preserveScroll: true })}>
                                        <Trash2Icon className="size-4" />
                                        Remove
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <form onSubmit={saveCard} className="space-y-3">
                                <div>
                                    <InputLabel htmlFor="card-number" value="Card number" />
                                    <div className="relative mt-1">
                                        <TextInput id="card-number" inputMode="numeric" autoComplete="cc-number" className="block h-12 w-full pr-14 text-base tracking-wider" value={cardNumber} onKeyDown={allowDigits} onChange={(event) => setCardNumber(formatCardNumber(event.target.value))} />
                                        <span className="pointer-events-none absolute top-1/2 right-2 -translate-y-1/2">
                                            <CardBrandIcon brand={cardBrand(cardNumber)} />
                                        </span>
                                    </div>
                                </div>
                                <div className="grid grid-cols-3 gap-2">
                                    <div>
                                        <InputLabel htmlFor="card-month" value="Month" />
                                        <select id="card-month" className="mt-1 h-12 w-full rounded-md border border-input bg-background px-3 text-base" value={month} onChange={(event) => setMonth(event.target.value)}>
                                            <option value="">MM</option>
                                            {months.map((item) => <option key={item} value={item}>{item}</option>)}
                                        </select>
                                    </div>
                                    <div>
                                        <InputLabel htmlFor="card-year" value="Year" />
                                        <TextInput id="card-year" inputMode="numeric" autoComplete="cc-exp-year" placeholder="YYYY" maxLength={4} className="mt-1 block h-12 w-full text-base" value={year} onKeyDown={allowDigits} onChange={(event) => setYear(digits(event.target.value, 4))} />
                                    </div>
                                    <div>
                                        <InputLabel htmlFor="card-code" value="Code" />
                                        <TextInput id="card-code" inputMode="numeric" autoComplete="cc-csc" className="mt-1 block h-12 w-full text-base" value={cardCode} onChange={(event) => setCardCode(event.target.value)} />
                                    </div>
                                </div>
                                <div>
                                    <InputLabel htmlFor="card-zip" value="Billing ZIP" />
                                    <TextInput id="card-zip" inputMode="numeric" autoComplete="postal-code" maxLength={5} className="mt-1 block h-12 w-28 text-base" value={zip} onKeyDown={allowDigits} onChange={(event) => setZip(digits(event.target.value, 5))} />
                                </div>
                                {cardError ? <p className="text-sm text-rose-600">{cardError}</p> : null}
                                <div className="flex flex-col gap-2 sm:flex-row">
                                    <Button type="submit" className="w-full sm:w-auto" disabled={!configured || savingCard}>
                                        {savingCard ? 'Saving…' : 'Save card'}
                                    </Button>
                                    {method ? (
                                        <Button type="button" variant="outline" className="w-full sm:w-auto" onClick={() => setReplacing(false)}>Cancel</Button>
                                    ) : null}
                                </div>
                            </form>
                        )}
                    </FormSection>
                    <FormSection title="Pay" icon={ReceiptIcon} tone="sky" description="Charge the card on file. The amount is sent to Authorize.net.">
                        <form onSubmit={sendPayment} className="space-y-3">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <InputLabel htmlFor="amount" value="Amount (USD)" />
                                    <div className="relative mt-1">
                                        <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-base text-muted-foreground">$</span>
                                        <TextInput id="amount" inputMode="numeric" autoComplete="off" placeholder="0.00" className="block h-12 w-full pl-7 text-base tabular-nums" value={pay.data.amount} onKeyDown={allowDigits} onChange={(event) => pay.setData('amount', formatMoney(event.target.value))} />
                                    </div>
                                    <InputError message={pay.errors.amount} className="mt-2" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="description" value="What this payment is for" />
                                    <TextInput id="description" className="mt-1 block h-12 w-full text-base" value={pay.data.description} onChange={(event) => pay.setData('description', event.target.value)} />
                                    <InputError message={pay.errors.description} className="mt-2" />
                                </div>
                            </div>
                            <Button type="submit" className="w-full sm:w-auto" disabled={!configured || method === null || pay.processing}>
                                {pay.processing ? 'Sending…' : 'Pay now'}
                            </Button>
                        </form>
                    </FormSection>
                    </div>
                    <FormSection title="Payment history" icon={ReceiptIcon} tone="amber" description="The latest payments for this company.">
                        {payments.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No payments yet.</p>
                        ) : (
                            <ul className="divide-y overflow-hidden rounded-md border bg-background">
                                {payments.map((payment) => (
                                    <li key={payment.uuid} className="space-y-1 px-4 py-3">
                                        <div className="flex items-start justify-between gap-4">
                                            <p className="min-w-0 break-words text-base font-medium">{payment.description}</p>
                                            <p className="shrink-0 text-base tabular-nums">${payment.amount}</p>
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            {payment.status}
                                            {payment.author ? ` · ${payment.author}` : ''}
                                            {payment.created_at ? ` · ${payment.created_at}` : ''}
                                            {payment.transaction_id ? ` · ${payment.transaction_id}` : ''}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </FormSection>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
