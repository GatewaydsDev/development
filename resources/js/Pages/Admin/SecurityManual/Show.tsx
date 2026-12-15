import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button } from '@/Components/ui/button';
import { renderAssistantMarkdown } from '@/lib/aiAssistantMarkdown';
import { Head, Link, router } from '@inertiajs/react';

type Manual = {
    id: number;
    title: string;
    version: string;
    summary: string | null;
    content: string;
    role_scope: string;
    is_published: boolean;
    acknowledged: boolean;
    acknowledged_at: string | null;
};

export default function Show({ manual, canManage }: { manual: Manual; canManage: boolean }) {
    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            <Link href={route('admin.security-manuals.index')} className="hover:text-foreground">Security manual</Link>
                            {' / '}{manual.version}
                        </p>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">{manual.title}</h2>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {canManage ? (
                            <Button variant="outline" asChild>
                                <Link href={route('admin.security-manuals.edit', manual.id)}>Edit</Link>
                            </Button>
                        ) : null}
                        {manual.is_published ? (
                            <Button
                                type="button"
                                disabled={manual.acknowledged}
                                className="bg-emerald-700 text-white hover:bg-emerald-800"
                                onClick={() => router.post(route('admin.security-manuals.acknowledge', manual.id))}
                            >
                                {manual.acknowledged ? 'Acknowledged' : 'I have read this version'}
                            </Button>
                        ) : null}
                    </div>
                </div>
            }
        >
            <Head title={manual.title} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-4 px-4 py-6 sm:px-6">
                <p className="text-sm text-muted-foreground">
                    Version {manual.version} · {manual.role_scope.replaceAll('_', ' ')} · {manual.is_published ? 'Published' : 'Draft'}
                    {manual.acknowledged_at ? ` · Acknowledged ${new Date(manual.acknowledged_at).toLocaleString()}` : ''}
                </p>
                {manual.summary ? <p className="text-sm">{manual.summary}</p> : null}
                <article className="rounded-xl border border-border bg-card px-4 py-3 text-sm leading-6">
                    {renderAssistantMarkdown(manual.content)}
                </article>
            </div>
        </AuthenticatedLayout>
    );
}
