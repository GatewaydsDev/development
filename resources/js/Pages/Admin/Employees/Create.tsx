import type { AccessPermission, UserLevelOption } from '@/Components/UserLevelSelect';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import EmployeeForm from './Partials/EmployeeForm';
import type {
    EmployeeRateTypeOptions,
    EmployeeStatusOptions,
    NamedOption,
} from './types';

type CreateProps = {
    languages: NamedOption[];
    jobTitles?: NamedOption[];
    certifications?: NamedOption[];
    skills: NamedOption[];
    skillsVersion?: string | null;
    rateTypeOptions: EmployeeRateTypeOptions;
    statusOptions: EmployeeStatusOptions;
    userLevels?: UserLevelOption[];
    clientLevels?: UserLevelOption[];
    accessPermissions?: AccessPermission[];
    canCreateUserLevel?: boolean;
    companies?: { id: number; name: string; company_type?: string | null; is_client?: boolean }[];
};

export default function Create({
    languages,
    jobTitles = [],
    certifications = [],
    skills,
    skillsVersion = null,
    rateTypeOptions,
    statusOptions,
    userLevels = [],
    clientLevels = [],
    accessPermissions = [],
    canCreateUserLevel = false,
    companies = [],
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
                            href={route('admin.employees.index')}
                            className="transition hover:text-foreground"
                        >
                            Employees
                        </Link>
                        <span>/</span>
                        <span className="text-foreground">Add new</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        Add new employee
                    </h2>
                </div>
            }
        >
            <Head title="Add Employee" />

            <div className="py-6 sm:py-8">
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <EmployeeForm
                        action={route('admin.employees.store')}
                        submitLabel="Create employee"
                        title="Employee information"
                        description="Contact details, employment, app login, and skill rates."
                        languages={languages}
                        jobTitles={jobTitles}
                        certifications={certifications}
                        skills={skills}
                        skillsVersion={skillsVersion}
                        rateTypeOptions={rateTypeOptions}
                        statusOptions={statusOptions}
                        userLevels={userLevels}
                        clientLevels={clientLevels}
                        accessPermissions={accessPermissions}
                        canCreateUserLevel={canCreateUserLevel}
                        companies={companies}
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
