import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button } from '@/Components/ui/button';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Manual = {
    id: number;
    title: string;
    version: string;
    summary: string | null;
    content: string;
    role_scope: string;
    is_published: boolean;
} | null;

export default function Form({ manual, scopes }: { manual: Manual; scopes: string[] }) {
    const form = useForm({
        title: manual?.title ?? '',
        version: manual?.version ?? '',
        summary: manual?.summary ?? '',
        content: manual?.content ?? '',
        role_scope: manual?.role_scope ?? 'all',
        is_published: manual?.is_published ?? false,
    });

    function submit(event: FormEvent) {
        event.preventDefault();

        if (manual) {
            form.patch(route('admin.security-manuals.update', manual.id));

            return;
        }

        form.post(route('admin.security-manuals.store'));
    }

    return (
        <AuthenticatedLayout
            header={
                <div>
                    <p className="text-sm text-muted-foreground">
                        <Link href={route('admin.security-manuals.index')} className="hover:text-foreground">Security manual</Link>
                    </p>
                    <h2 className="text-xl font-semibold text-emerald-700 dark:text-emerald-300">{manual ? 'Update version' : 'Add version'}</h2>
                </div>
            }
        >
            <Head title={manual ? 'Update security manual' : 'Add security manual'} />
            <form onSubmit={submit} className="mx-auto flex w-full max-w-3xl flex-col gap-4 px-4 py-6 sm:px-6">
                <label className="text-sm">
                    <span className="mb-1 block text-muted-foreground">Title</span>
                    <input value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} className="h-11 w-full rounded-md border border-input bg-background px-3" />
                </label>
                {form.errors.title ? <p className="text-sm text-destructive">{form.errors.title}</p> : null}
                <div className="grid gap-4 sm:grid-cols-2">
                    <label className="text-sm">
                        <span className="mb-1 block text-muted-foreground">Version</span>
                        <input value={form.data.version} onChange={(event) => form.setData('version', event.target.value)} className="h-11 w-full rounded-md border border-input bg-background px-3" />
                    </label>
                    <label className="text-sm">
                        <span className="mb-1 block text-muted-foreground">Role</span>
                        <select value={form.data.role_scope} onChange={(event) => form.setData('role_scope', event.target.value)} className="h-11 w-full rounded-md border border-input bg-background px-3">
                            {scopes.map((scope) => <option key={scope} value={scope}>{scope.replaceAll('_', ' ')}</option>)}
                        </select>
                    </label>
                </div>
                <label className="text-sm">
                    <span className="mb-1 block text-muted-foreground">Summary</span>
                    <input value={form.data.summary} onChange={(event) => form.setData('summary', event.target.value)} className="h-11 w-full rounded-md border border-input bg-background px-3" />
                </label>
                <label className="text-sm">
                    <span className="mb-1 block text-muted-foreground">Manual</span>
                    <textarea value={form.data.content} onChange={(event) => form.setData('content', event.target.value)} rows={16} className="w-full rounded-md border border-input bg-background px-3 py-2" />
                </label>
                {form.errors.content ? <p className="text-sm text-destructive">{form.errors.content}</p> : null}
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={form.data.is_published} onChange={(event) => form.setData('is_published', event.target.checked)} />
                    Published
                </label>
                <Button type="submit" disabled={form.processing} className="bg-emerald-700 text-white hover:bg-emerald-800">Save</Button>
            </form>
        </AuthenticatedLayout>
    );
}
