import AiDraftButton from '@/Components/AiDraftButton';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import FormActionFab from '@/Components/FormActionFab';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import QuickProjectDialog from '@/Components/QuickProjectDialog';
import RichTextEditor from '@/Components/RichTextEditor';
import { beginSaving, endSaving, reportSaving } from '@/Components/SavingNotice';
import { notesToHtml } from '@/lib/notesHtml';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { PageProps } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FileTextIcon, PlusIcon, StickyNoteIcon } from 'lucide-react';
import { FormEvent, useState } from 'react';
import NdaFields, { emptyNda, type NdaUserOption } from '@/Components/NdaFields';

type ProjectOption = { id: number; name: string; project_number: string | null; nda?: boolean };

const selectClassName =
    'h-11 w-full rounded-md border border-border bg-background px-3 text-base text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring sm:text-sm dark:[color-scheme:dark]';
const labelClassName = 'text-emerald-700 dark:text-emerald-300';

function suggestedTitle(project?: ProjectOption): string {
    if (!project) {
        return '';
    }

    const identity = [project.project_number, project.name].filter(Boolean).join(' ');

    return `${identity} — Takeoff`;
}

function projectNameFromFile(file: File | null): string {
    if (!file) {
        return '';
    }

    const stem = file.name.replace(/\.[^.]+$/, '');
    const name = stem
        .replace(/[_+]+/g, ' ')
        .replace(/\s+/g, ' ')
        .replace(/^[\s.\-_]+|[\s.\-_]+$/g, '');

    return name.slice(0, 255);
}

export default function Create({ projects, projectId, ndaUsers = [] }: { projects: ProjectOption[]; projectId: number | null; ndaUsers?: NdaUserOption[] }) {
    const page = usePage<PageProps>();
    const canCreateProjects = Boolean(page.props.auth?.can?.createProjects);
    const takeoffExistsMessage = [page.props.flash?.success, page.props.flash?.error].find(
        (message): message is string =>
            typeof message === 'string' && /takeoff/i.test(message) && message.includes('already exists'),
    ) ?? null;
    const [projectOpen, setProjectOpen] = useState(false);
    const [creating, setCreating] = useState(false);
    const startingProject = projects.find((project) => project.id === projectId);
    const form = useForm<{ project_id: string; title: string; notes: string; file: File | null; is_nda: boolean; nda_signed_at: string; nda_expires_at: string; nda_notes: string; nda_user_ids: number[] }>({
        project_id: projectId ? String(projectId) : '',
        title: '',
        notes: '',
        file: null,
        ...emptyNda(),
        is_nda: Boolean(startingProject?.nda),
        nda_user_ids: startingProject?.nda && page.props.auth?.user?.id ? [page.props.auth.user.id] : [],
    });
    const selected = projects.find((project) => String(project.id) === form.data.project_id);
    const fileProjectName = projectNameFromFile(form.data.file);
    const existingProject = fileProjectName
        ? projects.find((project) => project.name.trim().toLowerCase() === fileProjectName.trim().toLowerCase())
        : undefined;
    const suggested = suggestedTitle(selected);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (creating) {
            return;
        }

        setCreating(true);
        form.clearErrors();
        beginSaving('saving');
        reportSaving(form.data.file ? 0 : 1, form.data.file ? 'Uploading the drawing' : 'Saving the takeoff');

        const body = new FormData();
        body.append('project_id', form.data.project_id);
        body.append('title', form.data.title);
        body.append('notes', form.data.notes);
        body.append('is_nda', form.data.is_nda ? '1' : '0');
        body.append('nda_signed_at', form.data.nda_signed_at);
        body.append('nda_expires_at', form.data.nda_expires_at);
        body.append('nda_notes', form.data.nda_notes);
        form.data.nda_user_ids.forEach((id) => body.append('nda_user_ids[]', String(id)));

        if (form.data.file) {
            body.append('file', form.data.file);
        }

        const xhr = new XMLHttpRequest();
        const token = decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
        let buffer = '';
        let cursor = 0;
        let finished = false;
        const fields = ['project_id', 'title', 'notes', 'file'] as const;

        const assignErrors = (errors: Record<string, string[] | string> | undefined, fallback: string) => {
            let assigned = false;

            fields.forEach((field) => {
                const value = errors?.[field];
                const message = Array.isArray(value) ? value[0] : value;

                if (message) {
                    form.setError(field, message);
                    assigned = true;
                }
            });

            if (!assigned) {
                form.setError('file', fallback);
            }
        };

        const applyEvent = (payload: { percent?: number; label?: string; done?: boolean; message?: string; redirect?: string | null; error?: boolean; errors?: Record<string, string[]> }) => {
            if (typeof payload.percent === 'number') {
                reportSaving(payload.percent, payload.label || 'Saving the takeoff');
            }

            if (!payload.done || finished) {
                return;
            }

            finished = true;

            if (payload.error || !payload.redirect) {
                assignErrors(payload.errors, payload.message || 'The takeoff could not be saved.');
                endSaving();
                setCreating(false);

                return;
            }

            const stop = router.on('finish', () => {
                stop();
                endSaving();
                setCreating(false);
            });
            router.visit(payload.redirect);
        };

        const readStream = () => {
            buffer += xhr.responseText.slice(cursor);
            cursor = xhr.responseText.length;
            const parts = buffer.split('\n\n');
            buffer = parts.pop() ?? '';
            parts.forEach((part) => {
                const line = part.split('\n').find((item) => item.startsWith('data: '));

                if (!line) {
                    return;
                }

                try {
                    applyEvent(JSON.parse(line.slice(6)) as { percent?: number; label?: string; done?: boolean; message?: string; redirect?: string | null; error?: boolean; errors?: Record<string, string[]> });
                } catch {
                    // A split chunk is completed by the next read.
                }
            });
        };

        xhr.open('POST', route('admin.takeoffs.store'));
        xhr.setRequestHeader('Accept', 'text/event-stream, application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('X-XSRF-TOKEN', token);
        xhr.upload.onprogress = (progress) => {
            if (!form.data.file || !progress.lengthComputable || progress.total <= 0) {
                return;
            }

            reportSaving(Math.min(4, Math.round((progress.loaded / progress.total) * 4)), 'Uploading the drawing');
        };
        xhr.onprogress = () => readStream();
        xhr.onload = () => {
            if (xhr.status === 422) {
                try {
                    const payload = JSON.parse(xhr.responseText) as { message?: string; errors?: Record<string, string[]> };
                    assignErrors(payload.errors, payload.message || 'The takeoff could not be saved.');
                } catch {
                    form.setError('file', 'The takeoff could not be saved.');
                }
                endSaving();
                setCreating(false);

                return;
            }

            readStream();

            if (!finished) {
                form.setError('file', 'The takeoff could not be saved.');
                endSaving();
                setCreating(false);
            }
        };
        xhr.onerror = () => {
            form.setError('file', 'The takeoff could not be saved.');
            endSaving();
            setCreating(false);
        };
        xhr.send(body);
    };

    return (
        <AuthenticatedLayout
            header={
                <div>
                    <nav
                        aria-label="Breadcrumb"
                        className="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                    >
                        <span>Administration</span>
                        <span>/</span>
                        <Link
                            href={route('admin.takeoffs.index')}
                            className="transition hover:text-foreground"
                        >
                            Takeoffs
                        </Link>
                        <span>/</span>
                        <span className="text-foreground">Add new</span>
                    </nav>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        Add new takeoff
                    </h2>
                </div>
            }
        >
            <Head title="New takeoff" />
            <div className="py-6 sm:py-8">
                <div className="w-full px-4 sm:px-6 lg:px-8">
                    <Card className="shadow-sm">
                        <CardHeader>
                            <CardTitle>Takeoff information</CardTitle>
                            <CardDescription>
                                Add the drawing, then choose the project the openings will be counted for.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {takeoffExistsMessage ? (
                                <div role="alert" className="mb-6 rounded-xl border border-red-300 bg-red-50 px-4 py-4 text-red-950 dark:border-red-900 dark:bg-red-950/40 dark:text-red-100">
                                    <p className="text-base font-semibold">{takeoffExistsMessage}</p>
                                    <p className="mt-1 text-sm">The existing takeoff was not changed.</p>
                                </div>
                            ) : null}
                            <form onSubmit={submit} className="flex w-full min-w-0 flex-col gap-6 pb-28">
                                <FormActionFab
                                    cancelHref={route('admin.takeoffs.index')}
                                    saveLabel={creating ? 'Creating…' : 'Create takeoff'}
                                    disabled={creating}
                                />
                                <AiDraftButton
                                    surface="takeoff"
                                    missing={form.data.project_id || form.data.file ? [] : ['Select a project, or upload a drawing.']}
                                    onBlocked={() => document.getElementById('project_id')?.scrollIntoView({ behavior: 'smooth', block: 'center' })}
                                    facts={{
                                        project: selected?.name || fileProjectName,
                                        project_number: selected?.project_number ?? '',
                                        title: form.data.title,
                                    }}
                                    currentText={form.data.notes}
                                    onDraft={(text) => {
                                        const incoming = notesToHtml(text.trim());

                                        if (incoming === '') {
                                            return;
                                        }

                                        const notes = form.data.notes.trim();
                                        form.setData('notes', notes === '' ? incoming : `${notes}${incoming}`);
                                    }}
                                />
                                <section className="flex flex-col gap-5 rounded-xl border border-amber-200 bg-amber-50 p-5 dark:border-amber-900/60 dark:bg-amber-950/30">
                                    <div className="flex items-start gap-3">
                                        <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                                            <FileTextIcon className="size-4" />
                                        </span>
                                        <div>
                                            <h3 className="text-base font-semibold text-foreground">Drawing or door schedule</h3>
                                            <p className="text-sm text-muted-foreground">
                                                Upload a PDF up to 64 MB. The drawing is read for every door and window. You confirm each one before it is added, and the measurements, location, and other specs that can be read come with it.
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <InputLabel htmlFor="drawing" value="PDF" className={labelClassName} />
                                        <input
                                            id="drawing"
                                            type="file"
                                            accept="application/pdf,.pdf"
                                            className="block w-full text-sm text-muted-foreground file:mr-4 file:h-11 file:rounded-md file:border-0 file:bg-emerald-600 file:px-3 file:text-sm file:font-medium file:text-white hover:file:bg-emerald-700"
                                            onChange={(event) => form.setData('file', event.target.files?.[0] ?? null)}
                                        />
                                        {form.data.file ? (
                                            <p className="text-sm text-foreground">{form.data.file.name}</p>
                                        ) : (
                                            <p className="text-sm text-muted-foreground">A drawing can also be added after the takeoff is created.</p>
                                        )}
                                        <InputError message={form.errors.file} />
                                    </div>
                                </section>
                                <section className="flex flex-col gap-5 rounded-xl border border-emerald-200 bg-emerald-50 p-5 dark:border-emerald-900/60 dark:bg-emerald-950/30">
                                    <div>
                                        <h3 className="text-base font-semibold text-foreground">Project</h3>
                                        <p className="text-sm text-muted-foreground">
                                            Leave the project blank and upload a drawing. The drawing is searched for the project name, address, and other details. The takeoff title uses that same name.
                                        </p>
                                    </div>
                                    <div className="grid items-start gap-5">
                                        <div className="flex flex-col gap-2">
                                            <div className="flex h-10 items-center justify-between gap-2">
                                                <InputLabel htmlFor="project_id" value="Project" className={labelClassName} />
                                                {canCreateProjects ? (
                                                    <Button type="button" variant="create" className="h-10 rounded-full px-5 has-data-[icon=inline-start]:pl-5" onClick={() => setProjectOpen(true)}>
                                                        <PlusIcon data-icon="inline-start" />
                                                        New project
                                                    </Button>
                                                ) : null}
                                            </div>
                                            <select
                                                id="project_id"
                                                className={selectClassName}
                                                value={form.data.project_id}
                                                onChange={(event) => {
                                                    const project = projects.find((item) => String(item.id) === event.target.value);
                                                    form.setData({
                                                        ...form.data,
                                                        project_id: event.target.value,
                                                        is_nda: project?.nda ? true : form.data.is_nda,
                                                        nda_user_ids: project?.nda && form.data.nda_user_ids.length === 0 && page.props.auth?.user?.id
                                                            ? [page.props.auth.user.id]
                                                            : form.data.nda_user_ids,
                                                    });
                                                }}
                                            >
                                                <option value="">
                                                    {existingProject
                                                        ? `“${existingProject.name}” already exists`
                                                        : fileProjectName
                                                          ? `Create “${fileProjectName}”`
                                                          : 'Select a project'}
                                                </option>
                                                {projects.map((project) => (
                                                    <option key={project.id} value={project.id}>
                                                        {project.project_number ? `${project.project_number} — ` : ''}
                                                        {project.name}
                                                    </option>
                                                ))}
                                            </select>
                                            {existingProject && !form.data.project_id ? (
                                                <p className="text-sm text-muted-foreground">
                                                    “{existingProject.name}” is already a project. Select it. If it already has a takeoff, that takeoff opens and a new one is not created.
                                                </p>
                                            ) : fileProjectName && !form.data.project_id ? (
                                                <p className="text-sm text-muted-foreground">
                                                    The project name will be “{fileProjectName}”.
                                                </p>
                                            ) : null}
                                            <InputError message={form.errors.project_id} />
                                            <NdaFields
                                                value={{
                                                    is_nda: form.data.is_nda,
                                                    nda_signed_at: form.data.nda_signed_at,
                                                    nda_expires_at: form.data.nda_expires_at,
                                                    nda_notes: form.data.nda_notes,
                                                    nda_user_ids: form.data.nda_user_ids,
                                                }}
                                                users={ndaUsers}
                                                currentUserId={page.props.auth?.user?.id ?? null}
                                                errors={form.errors}
                                                onChange={(next) => form.setData({ ...form.data, ...next })}
                                            />
                                        </div>
                                        <div className="flex flex-col gap-2">
                                            <div className="flex h-10 items-center">
                                                <InputLabel htmlFor="title" value="Title" className={labelClassName} />
                                            </div>
                                            <textarea
                                                id="title"
                                                rows={2}
                                                className="w-full resize-y rounded-md border border-border bg-background px-3 py-2 text-base leading-6 text-foreground shadow-sm placeholder:text-muted-foreground focus:border-ring focus:ring-ring"
                                                value={form.data.title}
                                                placeholder={suggested || 'Named from the project and drawing'}
                                                onChange={(event) => form.setData('title', event.target.value)}
                                            />
                                            <p className="text-sm text-muted-foreground">
                                                {suggested
                                                    ? `Leave this blank to use “${suggested}”, unless the drawing names the project.`
                                                    : 'Leave this blank. When the project comes from the drawing, the title uses that same project name.'}
                                            </p>
                                            <InputError message={form.errors.title} />
                                        </div>
                                    </div>
                                </section>
                                <section className="flex flex-col gap-5 rounded-xl border border-violet-200 bg-violet-50 p-5 dark:border-violet-900/60 dark:bg-violet-950/30">
                                    <div className="flex items-start gap-3">
                                        <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200">
                                            <StickyNoteIcon className="size-4" />
                                        </span>
                                        <div>
                                            <h3 className="text-base font-semibold text-foreground">Notes</h3>
                                            <p className="text-sm text-muted-foreground">
                                                Optional. Ask the AI from the action button and the answer is added here.
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <InputLabel htmlFor="notes" value="Notes" className={labelClassName} />
                                        <RichTextEditor
                                            id="notes"
                                            compact
                                            showPlaceholders={false}
                                            allowSideToolbar={false}
                                            value={notesToHtml(form.data.notes)}
                                            onChange={(html) => form.setData('notes', html)}
                                            placeholder="Notes for this takeoff"
                                            error={form.errors.notes}
                                        />
                                        <InputError message={form.errors.notes} />
                                    </div>
                                </section>
                                <QuickProjectDialog
                                    show={projectOpen}
                                    onClose={() => setProjectOpen(false)}
                                    onCreated={(project) => form.setData('project_id', String(project.id))}
                                />
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
