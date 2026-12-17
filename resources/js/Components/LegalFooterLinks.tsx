import { Link } from '@inertiajs/react';

export default function LegalFooterLinks({
    className = '',
}: {
    className?: string;
}) {
    return (
        <nav aria-label="Legal" className={className}>
            <Link
                href="/privacy-policy"
                className="underline-offset-4 hover:underline"
            >
                Privacy Policy
            </Link>
            <Link
                href="/terms-and-conditions"
                className="underline-offset-4 hover:underline"
            >
                Terms & Conditions
            </Link>
        </nav>
    );
}
