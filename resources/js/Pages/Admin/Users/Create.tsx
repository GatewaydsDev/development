import type { CreatableOption } from '@/Components/CreatableSelect';
import { FormPageHeader } from '@/Components/FormPage';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import UserForm, {
    type UserDefaultsData,
} from '@/Pages/Admin/Users/Partials/UserForm';
import { Head } from '@inertiajs/react';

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
    companies?: { id: number; name: string }[];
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
    companies = [],
    employees = [],
    timezones = [],
}: CreateProps) {
    return (
        <AuthenticatedLayout
            header={
                <FormPageHeader
                    section="Administration"
                    resource="Users"
                    resourceHref={route('admin.users.index')}
                    current="Add new"
                    title="Add new user"
                />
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
                        companies={companies}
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
