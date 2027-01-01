import { publicHref } from '@/lib/publicLocale';
import { Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';

export default function LegalFooterLinks({
    className = '',
}: {
    className?: string;
}) {
    const { t } = useTranslation('legal');

    return (
        <nav aria-label="Legal" className={className}>
            <Link
                href={publicHref('/privacy-policy')}
                className="underline-offset-4 hover:underline"
            >
                {t('privacyPolicy')}
            </Link>
            <Link
                href={publicHref('/terms-and-conditions')}
                className="underline-offset-4 hover:underline"
            >
                {t('termsAndConditions')}
            </Link>
        </nav>
    );
}
