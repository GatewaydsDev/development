import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import MicrosoftAccountForm, {
    type MicrosoftAccountPayload,
} from './Partials/MicrosoftAccountForm';

type EditProps = {
    account: MicrosoftAccountPayload;
};

export default function Edit({ account }: EditProps) {
    return (
        <AuthenticatedLayout
            header={
                <div>
                    <nav
                        aria-label="Breadcrumb"
                        className="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                    >
                        <span>Administration</span>
                        <span>/</span>
                        <Link
                            href={route('admin.microsoft-accounts.index')}
                            className="transition hover:text-foreground"
                        >
                            Microsoft 365 accounts
                        </Link>
                        <span>/</span>
                        <span className="text-foreground">Edit</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        Edit Microsoft 365 account
                    </h2>
                </div>
            }
        >
            <Head title={`Edit ${account.username}`} />

            <div className="py-6 sm:py-8">
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <MicrosoftAccountForm
                        action={route(
                            'admin.microsoft-accounts.update',
                            account.uuid,
                        )}
                        method="patch"
                        title={account.username}
                        description="Update the mailbox and application settings for this Microsoft 365 account."
                        account={account}
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
