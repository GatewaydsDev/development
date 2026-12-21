import { FormPageHeader } from '@/Components/FormPage';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import ProjectForm from './Partials/ProjectForm';
import type { ProjectOptions, ProjectPayload } from './types';

type EditProps = {
    project: ProjectPayload;
    options: ProjectOptions;
};

export default function Edit({ project, options }: EditProps) {
    return (
        <AuthenticatedLayout
            fullWidth
            collapseSidebar
            stickyTitle={`Edit project — ${project.name}`}
            header={
                <FormPageHeader
                    section="Administration"
                    resource="Projects"
                    resourceHref={route('admin.projects.index')}
                    current="Edit"
                    title="Edit project"
                />
            }
        >
            <Head title={`Edit ${project.name}`} />

            <div className="py-6 sm:py-8">
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <ProjectForm
                        action={route('admin.projects.update', project.uuid)}
                        method="patch"
                        submitLabel="Save changes"
                        title={project.name}
                        description="Update the project name, address, contractors, scopes, text, status, revisions, bid dates, and addendums."
                        options={options}
                        project={project}
                        showCreateSteps
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
