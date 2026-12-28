import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import MeetingForm, { type MeetingFormValues } from './Partials/MeetingForm';

type Option = { id: number; name: string };
type ProjectOption = { id: number; project_number: string | null; name: string };
type TopicOption = { id: number; title: string; osha_code: string | null; installation_types: string[] };

type EditProps = {
    meeting: MeetingFormValues & { uuid: string; topic_title?: string | null };
    projects: ProjectOption[];
    foremen: Option[];
    topics: TopicOption[];
    employees: Option[];
    installationTypes: string[];
    lockForeman: boolean;
    currentUserId: number;
};

export default function Edit({ meeting, ...props }: EditProps) {
    return (
        <AuthenticatedLayout
            header={
                <div>
                    <nav aria-label="Breadcrumb" className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                        <span>Field operations</span>
                        <span>/</span>
                        <Link href={route('admin.osha-meetings.index')} className="transition hover:text-foreground">
                            Daily OSHA meetings
                        </Link>
                        <span>/</span>
                        <span className="text-foreground">Edit</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        {meeting.topic_title || 'Daily meeting'}
                    </h2>
                </div>
            }
        >
            <Head title="Edit daily OSHA meeting" />
            <div className="py-6 sm:py-8">
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <MeetingForm
                        action={route('admin.osha-meetings.update', meeting.uuid)}
                        method="patch"
                        meeting={meeting}
                        {...props}
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
