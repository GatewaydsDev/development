import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import type { CreatableOption } from '@/Components/CreatableSelect';
import OshaSectionForm from './Partials/OshaSectionForm';

export default function Create({
    categories,
    installationTypes,
}: {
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
                        <span className="text-foreground">Add new</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        Add new safety topic
                    </h2>
                </div>
            }
        >
            <Head title="Add OSHA topic" />
            <div className="py-6 sm:py-8">
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <OshaSectionForm
                        action={route('admin.osha-sections.store')}
                        categories={categories}
                        installationTypes={installationTypes}
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
