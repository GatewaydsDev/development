export default function PaymentChangeWarning() {
    return (
        <aside className="rounded-xl border border-amber-400 bg-amber-50 px-4 py-3 text-sm leading-6 text-amber-950 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100">
            <p className="font-semibold">Verify payment changes by phone</p>
            <p>
                Never trust or act on a bank routing, wire, or payment-instruction change from email alone—always verify by calling a known, trusted phone number on file first.
            </p>
        </aside>
    );
}
