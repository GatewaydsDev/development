import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { EditIcon, PenLineIcon } from 'lucide-react';
import { useState } from 'react';

type Attendee = {
    id: number;
    uuid: string;
    employee_name: string;
    signature_data: string | null;
    signed_at: string | null;
};

type Meeting = {
    uuid: string;
    meeting_date: string | null;
    meeting_time: string | null;
    project_name: string | null;
    project_number: string | null;
    foreman_name: string | null;
    topic_title: string | null;
    osha_code: string | null;
    osha_section_uuid: string | null;
    installation_type: string | null;
    notes: string | null;
    attendees: Attendee[];
};

function signatureSource(value: string | null): string | null {
    if (!value) {
        return null;
    }

    if (value.startsWith('data:image') || value.startsWith('http') || value.startsWith('/')) {
        return value;
    }

    return null;
}

export default function Show({ meeting, canManage }: { meeting: Meeting; canManage: boolean }) {
    const [confirmingDelete, setConfirmingDelete] = useState(false);

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <nav aria-label="Breadcrumb" className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <span>Field operations</span>
                            <span>/</span>
                            <Link href={route('admin.osha-meetings.index')} className="transition hover:text-foreground">
                                Daily OSHA meetings
                            </Link>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            {meeting.topic_title || 'Daily meeting'}
                        </h2>
                    </div>
                    <div className="flex gap-2">
                        <Button asChild variant="outline">
                            <Link href={route('admin.osha-meetings.edit', meeting.uuid)}>
                                <EditIcon className="size-4" />
                                Edit
                            </Link>
                        </Button>
                        {canManage && (
                            <Button type="button" variant="outline" className="text-destructive" onClick={() => setConfirmingDelete(true)}>
                                Delete
                            </Button>
                        )}
                    </div>
                </div>
            }
        >
            <Head title={meeting.topic_title || 'Daily OSHA meeting'} />
            <div className="py-6 sm:py-8">
                <div className="grid w-full gap-6 px-4 sm:px-6 lg:px-8">
                    <Card className="shadow-sm">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <PenLineIcon className="size-5 text-emerald-600 dark:text-emerald-300" />
                                {meeting.meeting_date}
                                {meeting.meeting_time ? ` at ${meeting.meeting_time}` : ''}
                            </CardTitle>
                            <CardDescription className="flex flex-wrap gap-2">
                                {meeting.project_name && (
                                    <Badge variant="outline">
                                        {meeting.project_number ? `${meeting.project_number} · ` : ''}
                                        {meeting.project_name}
                                    </Badge>
                                )}
                                {meeting.foreman_name && <Badge variant="outline">{meeting.foreman_name}</Badge>}
                                {meeting.osha_code && <Badge variant="outline">OSHA {meeting.osha_code}</Badge>}
                                {meeting.installation_type && <Badge variant="outline">{meeting.installation_type}</Badge>}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4 text-sm text-foreground">
                            {meeting.osha_section_uuid && (
                                <Link href={route('admin.osha-sections.show', meeting.osha_section_uuid)} className="font-medium text-emerald-700 hover:underline dark:text-emerald-300">
                                    Open the safety topic
                                </Link>
                            )}
                            {meeting.notes && <p className="whitespace-pre-wrap">{meeting.notes}</p>}
                        </CardContent>
                    </Card>
                    <div className="grid gap-4 md:grid-cols-2">
                        {meeting.attendees.map((attendee) => {
                            const source = attendee.uuid
                                ? route('admin.osha-meetings.signatures.show', [meeting.uuid, attendee.uuid])
                                : signatureSource(attendee.signature_data);

                            return (
                                <Card key={attendee.id} className="shadow-sm">
                                    <CardHeader>
                                        <CardTitle className="text-base">{attendee.employee_name}</CardTitle>
                                        <CardDescription>
                                            {attendee.signed_at ? `Signed ${new Date(attendee.signed_at).toLocaleString()}` : 'Signature recorded'}
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent>
                                        {source ? (
                                            <img src={source} alt={`Signature of ${attendee.employee_name}`} className="h-32 w-full rounded-md border border-border bg-white object-contain" />
                                        ) : (
                                            <p className="text-sm text-muted-foreground">Signature on file.</p>
                                        )}
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                </div>
            </div>
            <AlertDialog open={confirmingDelete} onOpenChange={setConfirmingDelete}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete this daily meeting?</AlertDialogTitle>
                        <AlertDialogDescription>
                            The meeting and every signature collected for it will be removed.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => router.delete(route('admin.osha-meetings.destroy', meeting.uuid))}
                        >
                            Delete
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AuthenticatedLayout>
    );
}
