import type { CreatableOption } from '@/Components/CreatableSelect';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import UserForm, {
    type UserDefaultsData,
} from '@/Pages/Admin/Users/Partials/UserForm';
import { Head, Link } from '@inertiajs/react';

type Level = {
    id: number;
    uuid: string;
    name: string;
};

type Language = {
    id: number;
    name: string;
    abbreviation: string;
};

type AccessPermission = {
    key: string;
    name: string;
    group: string;
    description: string;
};

type CreateProps = {
    levels: Level[];
    languages: Language[];
    accessPermissions?: AccessPermission[];
    canCreateUserLevel?: boolean;
    canAssignMailbox?: boolean;
    superAdminLevelNames?: string[];
    positions?: CreatableOption[];
    userDefaults?: UserDefaultsData | null;
    clientCompanies?: { uuid: string; name: string }[];
    employees?: {
        uuid: string;
        name: string;
        email?: string | null;
        job_title?: string | null;
        status_label: string;
    }[];
    timezones?: { id: string; country: string; city: string; label: string }[];
};

export default function Create({
    levels,
    languages,
    accessPermissions = [],
    canCreateUserLevel = false,
    canAssignMailbox = false,
    superAdminLevelNames,
    positions = [],
    userDefaults = null,
    clientCompanies = [],
    employees = [],
    timezones = [],
}: CreateProps) {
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
                            href={route('admin.users.index')}
                            className="transition hover:text-foreground"
                        >
                            Users
                        </Link>
                        <span>/</span>
                        <span className="text-foreground">Add new</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        Add new user
                    </h2>
                </div>
            }
        >
            <Head title="Add user" />

            <div className="py-6 sm:py-8">
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <UserForm
                        levels={levels}
                        languages={languages}
                        accessPermissions={accessPermissions}
                        canCreateUserLevel={canCreateUserLevel}
                        canAssignMailbox={canAssignMailbox}
                        superAdminLevelNames={superAdminLevelNames}
                        positions={positions}
                        timezones={timezones}
                        userDefaults={userDefaults}
                        clientCompanies={clientCompanies}
                        employees={employees}
                        title="Create a team member"
                        description="Invite an internal user and choose the correct access level for Gateway Door Systems."
                        action={route('admin.users.store')}
                        submitLabel="Create user"
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
