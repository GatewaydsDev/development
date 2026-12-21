import { FormPageHeader } from '@/Components/FormPage';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import ProjectForm from './Partials/ProjectForm';
import type { ProjectOptions } from './types';

type CreateProps = {
    options: ProjectOptions;
};

export default function Create({ options }: CreateProps) {
    return (
        <AuthenticatedLayout
            fullWidth
            collapseSidebar
            header={
                <FormPageHeader
                    section="Administration"
                    resource="Projects"
                    resourceHref={route('admin.projects.index')}
                    current="Add new"
                    title="Add new project"
                />
            }
        >
            <Head title="Add Project" />

            <div className="py-6 sm:py-8">
                <div className="flex w-full flex-col gap-4 px-4 sm:px-6 lg:px-8">
                    <ProjectForm
                        action={route('admin.projects.store')}
                        submitLabel="Create project"
                        title="Project information"
                        description="Save the project after the lead is recorded and the introduction email has asked for the drawings and addendums. Open a step card beside each section to see that part of the process."
                        options={options}
                        showCreateSteps
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}

