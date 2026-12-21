import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button } from '@/Components/ui/button';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Manual = {
    id: number;
    title: string;
    version: string;
    summary: string | null;
    role_scope: string;
    is_published: boolean;
    acknowledged: boolean;
};

type Report = {
    id: number;
    category: string;
    urgency: string;
    description: string;
    status: string;
    reporter: string | null;
    project_name: string | null;
    admin_notes: string | null;
};

type Props = {
    manuals: Manual[];
    reports: Report[];
    scope: string;
    scopes: string[];
    categories: string[];
    urgencies: string[];
    statuses: string[];
    canManage: boolean;
    summary: { published: number; pending_acknowledgments: number; open_reports: number };
};

const label = (value: string) => value.replaceAll('_', ' ');

export default function Index({ manuals, reports, scope, scopes, categories, urgencies, statuses, canManage, summary }: Props) {
    const form = useForm({ category: 'phishing_scam', urgency: 'medium', description: '', related_project_id: '' });

    function submitReport(event: FormEvent) {
        event.preventDefault();
        form.post(route('admin.security-manuals.reports.store'), { preserveScroll: true, onSuccess: () => form.reset('description') });
    }

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">Security manual</h2>
                        <p className="text-sm text-muted-foreground">Published rules for office, estimating, shop, and field staff.</p>
                    </div>
                    {canManage ? (
                        <Button asChild className="bg-emerald-700 text-white hover:bg-emerald-800">
                            <Link href={route('admin.security-manuals.create')}>Add version</Link>
                        </Button>
                    ) : null}
                </div>
            }
        >
            <Head title="Security manual" />
            <div className="flex w-full min-w-0 flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8">
                <section className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    {[
                        ['Published versions', summary.published],
                        ['Waiting for your acknowledgment', summary.pending_acknowledgments],
                        ['Open reports', summary.open_reports],
                    ].map(([title, value]) => (
                        <article key={String(title)} className="rounded-xl bg-card px-4 py-3 ring-1 ring-foreground/10">
                            <h3 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{title}</h3>
                            <p className="mt-2 text-lg font-semibold tabular-nums">{value}</p>
                        </article>
                    ))}
                </section>

                <form className="flex flex-wrap items-end gap-2" onSubmit={(event) => { event.preventDefault(); router.get(route('admin.security-manuals.index'), { scope }, { preserveState: true }); }}>
                    <label className="text-sm">
                        <span className="mb-1 block text-muted-foreground">Role</span>
                        <select
                            value={scope}
                            onChange={(event) => router.get(route('admin.security-manuals.index'), { scope: event.target.value }, { preserveState: true })}
                            className="h-11 min-w-[12rem] shrink-0 rounded-md border border-input bg-background px-3"
                        >
                            <option value="">All roles</option>
                            {scopes.map((item) => (
                                <option key={item} value={item}>{label(item)}</option>
                            ))}
                        </select>
                    </label>
                </form>

                <div className="overflow-x-auto rounded-xl border border-border">
                    <table className="w-full min-w-[40rem] text-left text-sm">
                        <thead className="bg-muted/50 text-xs uppercase tracking-wide text-muted-foreground">
                            <tr>
                                <th className="px-3 py-3">Manual</th>
                                <th className="px-3 py-3">Role</th>
                                <th className="px-3 py-3">Version</th>
                                <th className="px-3 py-3">Status</th>
                                <th className="px-3 py-3">Acknowledgment</th>
                            </tr>
                        </thead>
                        <tbody>
                            {manuals.map((manual) => (
                                <tr key={manual.id} className="border-t border-border">
                                    <td className="px-3 py-3">
                                        <Link href={route('admin.security-manuals.show', manual.id)} className="font-medium text-emerald-700 hover:underline dark:text-emerald-300">
                                            {manual.title}
                                        </Link>
                                        {manual.summary ? <p className="text-xs text-muted-foreground">{manual.summary}</p> : null}
                                    </td>
                                    <td className="px-3 py-3 capitalize">{label(manual.role_scope)}</td>
                                    <td className="px-3 py-3">{manual.version}</td>
                                    <td className="px-3 py-3">{manual.is_published ? 'Published' : 'Draft'}</td>
                                    <td className="px-3 py-3">{manual.is_published ? (manual.acknowledged ? 'Acknowledged' : 'Needed') : '—'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <section className="grid gap-6 lg:grid-cols-[minmax(16rem,0.8fr)_minmax(0,1.2fr)]">
                    <form onSubmit={submitReport} className="space-y-3 rounded-xl border border-border bg-card p-4">
                        <h3 className="font-semibold">Report a scam or a snag</h3>
                        <label className="block text-sm">
                            <span className="mb-1 block text-muted-foreground">Category</span>
                            <select value={form.data.category} onChange={(event) => form.setData('category', event.target.value)} className="h-11 w-full rounded-md border border-input bg-background px-3">
                                {categories.map((item) => <option key={item} value={item}>{label(item)}</option>)}
                            </select>
                        </label>
                        <label className="block text-sm">
                            <span className="mb-1 block text-muted-foreground">Urgency</span>
                            <select value={form.data.urgency} onChange={(event) => form.setData('urgency', event.target.value)} className="h-11 w-full rounded-md border border-input bg-background px-3">
                                {urgencies.map((item) => <option key={item} value={item}>{label(item)}</option>)}
                            </select>
                        </label>
                        <label className="block text-sm">
                            <span className="mb-1 block text-muted-foreground">What happened</span>
                            <textarea value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} rows={5} className="w-full rounded-md border border-input bg-background px-3 py-2" />
                        </label>
                        {form.errors.description ? <p className="text-sm text-destructive">{form.errors.description}</p> : null}
                        <Button type="submit" disabled={form.processing} className="bg-emerald-700 text-white hover:bg-emerald-800">Submit report</Button>
                    </form>
                    <div className="overflow-x-auto rounded-xl border border-border">
                        <table className="w-full min-w-[36rem] text-left text-sm">
                            <thead className="bg-muted/50 text-xs uppercase tracking-wide text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-3">Report</th>
                                    <th className="px-3 py-3">Urgency</th>
                                    <th className="px-3 py-3">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {reports.map((report) => (
                                    <tr key={report.id} className="border-t border-border align-top">
                                        <td className="px-3 py-3">
                                            <p className="font-medium capitalize">{label(report.category)}</p>
                                            <p className="text-xs text-muted-foreground">{report.reporter}{report.project_name ? ` · ${report.project_name}` : ''}</p>
                                            <p className="mt-1 whitespace-pre-wrap">{report.description}</p>
                                        </td>
                                        <td className="px-3 py-3 capitalize">{report.urgency}</td>
                                        <td className="px-3 py-3">
                                            {canManage ? (
                                                <select
                                                    value={report.status}
                                                    onChange={(event) => router.patch(route('admin.security-incidents.update', report.id), { status: event.target.value }, { preserveScroll: true })}
                                                    className="h-11 rounded-md border border-input bg-background px-2"
                                                >
                                                    {statuses.map((item) => <option key={item} value={item}>{label(item)}</option>)}
                                                </select>
                                            ) : (
                                                <span className="capitalize">{label(report.status)}</span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </AuthenticatedLayout>
    );
}
