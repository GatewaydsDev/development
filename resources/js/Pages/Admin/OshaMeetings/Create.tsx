import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import MeetingForm from './Partials/MeetingForm';

type Option = { id: number; name: string };
type ProjectOption = { id: number; project_number: string | null; name: string };
type TopicOption = { id: number; title: string; osha_code: string | null; installation_types: string[] };

type CreateProps = {
    projects: ProjectOption[];
    foremen: Option[];
    topics: TopicOption[];
    employees: Option[];
    installationTypes: string[];
    lockForeman: boolean;
    currentUserId: number;
};

export default function Create(props: CreateProps) {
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
                        <Link href={route('admin.osha-meetings.index')} className="transition hover:text-foreground">
                            Daily logs
                        </Link>
                        <span>/</span>
                        <span className="text-foreground">Add</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        Record a daily meeting
                    </h2>
                </div>
            }
        >
            <Head title="Record daily OSHA meeting" />
            <div className="py-6 sm:py-8">
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <MeetingForm action={route('admin.osha-meetings.store')} {...props} />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
