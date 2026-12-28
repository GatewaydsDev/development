import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import type { CreatableOption } from '@/Components/CreatableSelect';
import OshaSectionForm, { type OshaSectionFormValues } from './Partials/OshaSectionForm';

type Section = OshaSectionFormValues & {
    uuid: string;
    title: string;
};

export default function Edit({
    section,
    categories,
    installationTypes,
}: {
    section: Section;
    categories: CreatableOption[];
    installationTypes: string[];
}) {
    return (
        <AuthenticatedLayout
            header={
                <div>
                    <nav aria-label="Breadcrumb" className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                        <span>Field operations</span>
                        <span>/</span>
                        <Link href={route('admin.osha-sections.index')} className="transition hover:text-foreground">
                            OSHA meetings
                        </Link>
                        <span>/</span>
                        <span className="text-foreground">Edit</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        {section.title}
                    </h2>
                </div>
            }
        >
            <Head title={`Edit ${section.title}`} />
            <div className="py-6 sm:py-8">
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <OshaSectionForm
                        action={route('admin.osha-sections.update', section.uuid)}
                        method="patch"
                        categories={categories}
                        installationTypes={installationTypes}
                        section={section}
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
