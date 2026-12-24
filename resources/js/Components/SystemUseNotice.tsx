import { useTranslation } from 'react-i18next';

export default function SystemUseNotice({ notice }: { notice?: string | null }) {
    const { t } = useTranslation('auth');

    if (!notice) {
        return null;
    }

    return (
        <p className="mt-6 rounded-lg border border-border bg-muted px-3 py-2 text-sm leading-6 text-foreground">
            {t('securityNotice')}
        </p>
    );
}
