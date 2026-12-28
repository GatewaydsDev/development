import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import MicrosoftAccountForm from './Partials/MicrosoftAccountForm';

export default function Create() {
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
                        <span className="text-foreground">Add new</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        Add Microsoft 365 account
                    </h2>
                </div>
            }
        >
            <Head title="Add Microsoft 365 account" />

            <div className="py-6 sm:py-8">
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <MicrosoftAccountForm
                        action={route('admin.microsoft-accounts.store')}
                        title="Microsoft 365 account"
                        description="Save the user name, mailbox, and application settings so they can be selected when setting up a user."
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
