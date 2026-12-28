import ClientCompanyUsers, { type ClientCompanyTeamData } from '@/Components/ClientCompanyUsers';
import type { CreatableOption } from '@/Components/CreatableSelect';
import { FormPageHeader } from '@/Components/FormPage';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import UserForm, {
    type UserDefaultsData,
} from '@/Pages/Admin/Users/Partials/UserForm';
import UserPermissionOverrides, {
    type UserAccessPermission,
} from '@/Pages/Admin/Users/Partials/UserPermissionOverrides';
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

type ManagedUser = {
    id: number;
    uuid: string;
    name: string;
    company_id?: number | null;
    company_name?: string | null;
    job_title?: string | null;
    email: string;
    microsoft_mailbox?: string | null;
    microsoft_tenant_id?: string | null;
    microsoft_client_id?: string | null;
    microsoft_client_secret_id?: string | null;
    microsoft_client_secret_saved?: boolean;
    avatar_url: string | null;
    initials: string;
    date_of_birth: string | null;
    timezone?: string | null;
    employee_uuid?: string | null;
    language_id: number | null;
    preferred_language: Language | null;
    level_id: number | null;
    user_scope?: 'system' | 'internal' | 'client';
    client_all_projects?: boolean;
    client_project_uuids?: string[];
    status?: string;
    can_change_status?: boolean;
    level: Level | null;
    emails?: Array<{ email: string; is_primary: boolean; is_two_factor?: boolean }>;
    phones?: Array<{
        phone: string;
        country?: string;
        is_primary: boolean;
    }>;
    permission_overrides?: Record<string, boolean>;
    mobile_permission_overrides?: Record<string, boolean>;
    level_permissions?: Record<string, boolean>;
    level_mobile_permissions?: Record<string, boolean>;
};

type EditProps = {
    levels: Level[];
    languages: Language[];
    accessPermissions?: UserAccessPermission[];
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
        status_label: string;
    }[];
    additionalLevelIds?: number[];
    clientCompany?: ClientCompanyTeamData | null;
    managedUser: ManagedUser;
    timezones?: { id: string; country: string; city: string; label: string }[];
};

export default function Edit({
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
    clientCompany = null,
    managedUser,
    timezones = [],
}: EditProps) {
    return (
        <AuthenticatedLayout
            header={
                <FormPageHeader
                    section="Administration"
                    resource="Users"
                    resourceHref={route('admin.users.index')}
                    current="Edit"
                    title="Edit user"
                />
            }
        >
            <Head title={`Edit ${managedUser.name}`} />

            <div className="py-6 sm:py-8">
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <UserForm
                        userId={managedUser.id}
                        levels={levels}
                        languages={languages}
                        accessPermissions={accessPermissions}
                        canCreateUserLevel={canCreateUserLevel}
                        canManageClientUsers={canManageClientUsers}
                        canManageIndividualPermissions={canManageIndividualPermissions}
                        canAssignMailbox={canAssignMailbox}
                        microsoftUsernames={microsoftUsernames}
                        superAdminLevelNames={superAdminLevelNames}
                        canChangeStatus={managedUser.can_change_status ?? false}
                        positions={positions}
                        timezones={timezones}
                        userDefaults={userDefaults}
                        clientCompanies={clientCompanies}
                        companies={companies}
                        parentCompany={parentCompany}
                        employees={employees}
                        additionalLevelIds={additionalLevelIds}
                        microsoftSecretSaved={
                            managedUser.microsoft_client_secret_saved ?? false
                        }
                        title={`Update ${managedUser.name}`}
                        description="Review profile details, then update user scope, company, user level, contact emails, phone numbers, and password settings for this user."
                        action={route('admin.users.update', managedUser.uuid)}
                        method="patch"
                        submitLabel="Save changes"
                        passwordOptional
                        currentAvatarUrl={managedUser.avatar_url}
                        initialValues={{
                            name: managedUser.name,
                            job_title: managedUser.job_title ?? '',
                            email: managedUser.email,
                            microsoft_mailbox:
                                managedUser.microsoft_mailbox ?? '',
                            microsoft_tenant_id:
                                managedUser.microsoft_tenant_id ?? '',
                            microsoft_client_id:
                                managedUser.microsoft_client_id ?? '',
                            microsoft_client_secret_id:
                                managedUser.microsoft_client_secret_id ?? '',
                            date_of_birth: managedUser.date_of_birth ?? '',
                            timezone: managedUser.timezone ?? '',
                            employee_uuid: managedUser.employee_uuid ?? '',
                            language_id: managedUser.language_id
                                ? String(managedUser.language_id)
                                : '',
                            status: managedUser.status ?? 'active',
                            level_id: managedUser.level_id
                                ? String(managedUser.level_id)
                                : '',
                            user_scope: managedUser.user_scope,
                            client_company_uuid: clientCompany?.uuid ?? '',
                            client_company_master: clientCompany?.is_master ?? false,
                            client_all_projects: managedUser.client_all_projects ?? true,
                            client_project_uuids: managedUser.client_project_uuids ?? [],
                            permission_overrides: managedUser.permission_overrides ?? {},
                            mobile_permission_overrides: managedUser.mobile_permission_overrides ?? {},
                            company_id: managedUser.company_id
                                ? String(managedUser.company_id)
                                : '',
                            company_name: managedUser.company_name ?? '',
                            emails: managedUser.emails ?? [],
                            phones: managedUser.phones ?? [],
                        }}
                    />
                    {canManageIndividualPermissions && managedUser.level && managedUser.user_scope !== 'client' && (
                        <UserPermissionOverrides
                            userUuid={managedUser.uuid}
                            userName={managedUser.name}
                            levelName={managedUser.level.name}
                            permissions={accessPermissions}
                            permissionOverrides={
                                managedUser.permission_overrides ?? {}
                            }
                            mobilePermissionOverrides={
                                managedUser.mobile_permission_overrides ?? {}
                            }
                            levelPermissions={
                                managedUser.level_permissions ?? {}
                            }
                            levelMobilePermissions={
                                managedUser.level_mobile_permissions ?? {}
                            }
                        />
                    )}
                    {clientCompany && <ClientCompanyUsers company={clientCompany} />}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
