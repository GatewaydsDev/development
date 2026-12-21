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
    canManageClientUsers?: boolean;
    canManageIndividualPermissions?: boolean;
    canAssignMailbox?: boolean;
    microsoftUsernames?: string[];
    superAdminLevelNames?: string[];
    positions?: CreatableOption[];
    userDefaults?: UserDefaultsData | null;
    clientCompanies?: { uuid: string; name: string; projects?: { uuid: string; name: string }[] }[];
    companies?: { id: number; name: string; company_type?: string | null; is_client?: boolean; client_portal_enabled?: boolean }[];
    parentCompany?: { id: number; name: string; company_type: string; contact_company_id?: number | null } | null;
    employees?: {
        uuid: string;
        name: string;
        email?: string | null;
        job_title?: string | null;
        department?: string | null;
        status?: string | null;
        status_label: string;
        contact_company_id?: number | null;
        user_id?: number | null;
    }[];
    additionalLevelIds?: number[];
    timezones?: { id: string; country: string; city: string; label: string }[];
};

export default function Create({
    levels,
    languages,
    accessPermissions = [],
    canCreateUserLevel = false,
    canManageClientUsers = false,
    canManageIndividualPermissions = false,
    canAssignMailbox = false,
    microsoftUsernames = [],
    superAdminLevelNames,
    positions = [],
    userDefaults = null,
    clientCompanies = [],
    companies = [],
    parentCompany = null,
    employees = [],
    additionalLevelIds = [],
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
                        canManageClientUsers={canManageClientUsers}
                        canManageIndividualPermissions={canManageIndividualPermissions}
                        canAssignMailbox={canAssignMailbox}
                        microsoftUsernames={microsoftUsernames}
                        superAdminLevelNames={superAdminLevelNames}
                        positions={positions}
                        timezones={timezones}
                        userDefaults={userDefaults}
                        clientCompanies={clientCompanies}
                        companies={companies}
                        parentCompany={parentCompany}
                        employees={employees}
                        additionalLevelIds={additionalLevelIds}
                        title="Create a team member"
                        description="Add profile details, then set user scope, company, user level, and password."
                        action={route('admin.users.store')}
                        submitLabel="Create user"
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
