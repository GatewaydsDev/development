import InputError from '@/Components/InputError';
import TextInput from '@/Components/TextInput';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { CalendarCheckIcon, CameraIcon, HardHatIcon, Trash2Icon, UserPlusIcon, UsersIcon } from 'lucide-react';
import { FormEvent, useState } from 'react';

type Member = {
    uuid: string;
    name: string;
    email: string;
    role: 'master' | 'manager' | 'viewer';
    all_projects: boolean;
    project_uuids: string[];
    is_you: boolean;
    can_manage: boolean;
    last_login_at: string | null;
};

type Project = { uuid: string; project_number: string | null; name: string };

type Person = { name: string; role: string };

type Schedule = {
    project: string | null;
    starts_on: string | null;
    ends_on: string | null;
    status_label: string;
    people: Person[];
};

type Attendance = {
    name: string;
    project: string | null;
    date: string;
    status: string;
};

type ProgressPhoto = {
    uuid: string;
    caption: string | null;
    task: string | null;
    work_date: string | null;
};

type Progress = {
    project: string;
    uuid: string;
    overall_progress: number | null;
    tasks_done: number;
    tasks_total: number;
    tasks: Array<{ title: string; status_label: string; progress: number }>;
    photos: ProgressPhoto[];
};

type FieldWork = {
    schedules: Schedule[];
    attendance: Attendance[];
    progress: Progress[];
};

type Props = {
    company: string;
    isMaster: boolean;
    members: Member[];
    projects: Project[];
    fieldWork?: FieldWork | null;
    clientLevels?: Array<{ id: number; name: string }>;
};

const selectClass =
    'h-10 rounded-md border border-border bg-background px-3 text-sm text-foreground';

function ProjectPicker({
    projects,
    allProjects,
    selected,
    onAll,
    onSelected,
}: {
    projects: Project[];
    allProjects: boolean;
    selected: string[];
    onAll: (value: boolean) => void;
    onSelected: (value: string[]) => void;
}) {
    return (
        <div className="flex flex-col gap-2 text-sm">
            <label className="flex items-center gap-2 text-foreground">
                <input type="checkbox" checked={allProjects} onChange={(event) => onAll(event.target.checked)} />
                Access to every company project
            </label>
            {!allProjects && (
                <div className="grid gap-1 sm:grid-cols-2">
                    {projects.map((project) => (
                        <label key={project.uuid} className="flex items-center gap-2 text-muted-foreground">
                            <input
                                type="checkbox"
                                checked={selected.includes(project.uuid)}
                                onChange={(event) =>
                                    onSelected(
                                        event.target.checked
                                            ? [...selected, project.uuid]
                                            : selected.filter((uuid) => uuid !== project.uuid),
                                    )
                                }
                            />
                            {project.name}
                        </label>
                    ))}
                </div>
            )}
        </div>
    );
}

function FieldWorkPanels({ work }: { work: FieldWork }) {
    return (
        <>
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <HardHatIcon className="size-5 text-muted-foreground" />
                        Work schedule and crew
                    </CardTitle>
                    <CardDescription>
                        People assigned to this company’s projects, including the project manager. Only names are shown.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {work.schedules.length === 0 ? (
                        <p className="text-sm text-muted-foreground">No work schedule yet.</p>
                    ) : (
                        <div className="flex flex-col gap-3">
                            {work.schedules.map((schedule) => (
                                <div key={`${schedule.project}-${schedule.starts_on}-${schedule.ends_on}`} className="rounded-lg border border-border p-3">
                                    <p className="font-medium text-foreground">
                                        {schedule.project || 'Project'}
                                        <span className="ml-2 text-sm font-normal text-muted-foreground">
                                            {schedule.status_label}
                                            {schedule.starts_on ? ` · ${schedule.starts_on}` : ''}
                                            {schedule.ends_on ? ` to ${schedule.ends_on}` : ''}
                                        </span>
                                    </p>
                                    {schedule.people.length === 0 ? (
                                        <p className="mt-2 text-sm text-muted-foreground">No one is assigned.</p>
                                    ) : (
                                        <ul className="mt-2 flex flex-wrap gap-2">
                                            {schedule.people.map((person) => (
                                                <li key={`${person.role}-${person.name}`} className="rounded-full border border-border px-2.5 py-1 text-sm">
                                                    {person.name}
                                                    <span className="text-muted-foreground"> · {person.role}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <CalendarCheckIcon className="size-5 text-muted-foreground" />
                        Job attendance
                    </CardTitle>
                    <CardDescription>Who checked in on the company’s jobs, and who was scheduled today but has not.</CardDescription>
                </CardHeader>
                <CardContent>
                    {work.attendance.length === 0 ? (
                        <p className="text-sm text-muted-foreground">No attendance recorded yet.</p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {work.attendance.map((row) => (
                                <li key={`${row.date}-${row.project}-${row.name}-${row.status}`} className="flex items-center justify-between gap-3 py-2 text-sm">
                                    <span className="min-w-0">
                                        <span className="font-medium">{row.name}</span>
                                        <span className="text-muted-foreground"> · {row.project || 'Project'} · {row.date}</span>
                                    </span>
                                    <span className={row.status === 'Present' ? 'text-emerald-700 dark:text-emerald-300' : 'text-muted-foreground'}>{row.status}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <CameraIcon className="size-5 text-muted-foreground" />
                        Work progress
                    </CardTitle>
                    <CardDescription>Progress on the company’s projects, with the photos taken on site.</CardDescription>
                </CardHeader>
                <CardContent className="flex flex-col gap-5">
                    {work.progress.length === 0 ? (
                        <p className="text-sm text-muted-foreground">No progress has been recorded yet.</p>
                    ) : work.progress.map((job) => (
                        <div key={job.uuid} className="flex flex-col gap-3">
                            <div>
                                <p className="font-medium">{job.project}</p>
                                <p className="text-sm text-muted-foreground">
                                    {job.overall_progress === null ? 'No tasks yet' : `${job.overall_progress}% complete`}
                                    {` · ${job.tasks_done} of ${job.tasks_total} done`}
                                </p>
                            </div>
                            {job.tasks.length > 0 ? (
                                <ul className="flex flex-col gap-1 text-sm">
                                    {job.tasks.map((task) => (
                                        <li key={`${job.uuid}-${task.title}`} className="flex items-center justify-between gap-3">
                                            <span className="min-w-0 truncate">{task.title}</span>
                                            <span className="shrink-0 text-muted-foreground">{task.status_label} · {task.progress}%</span>
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                            {job.photos.length > 0 ? (
                                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                                    {job.photos.map((photo) => (
                                        <a key={photo.uuid} href={route('portal.photos.show', photo.uuid)} target="_blank" rel="noreferrer" className="block overflow-hidden rounded-lg border border-border">
                                            <img src={route('portal.photos.show', photo.uuid)} alt={photo.caption ?? photo.task ?? 'Job photo'} className="aspect-square w-full object-cover" />
                                            <span className="block p-2 text-xs text-muted-foreground">{photo.task ?? 'Photo'}{photo.work_date ? ` · ${photo.work_date}` : ''}</span>
                                        </a>
                                    ))}
                                </div>
                            ) : null}
                        </div>
                    ))}
                </CardContent>
            </Card>
        </>
    );
}

function MemberRow({ member, projects, isMaster }: { member: Member; projects: Project[]; isMaster: boolean }) {
    const [editing, setEditing] = useState(false);
    const form = useForm({
        role: member.role === 'manager' ? 'manager' : 'viewer',
        all_projects: member.all_projects,
        project_uuids: member.project_uuids,
    });

    const save = (event: FormEvent) => {
        event.preventDefault();
        form.patch(route('portal.team.update', member.uuid), {
            preserveScroll: true,
            onSuccess: () => setEditing(false),
        });
    };

    const remove = () => {
        if (window.confirm(`Remove access for ${member.name}?`)) {
            router.delete(route('portal.team.destroy', member.uuid), { preserveScroll: true });
        }
    };

    return (
        <li className="rounded-lg border border-border bg-muted/20 p-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="min-w-0">
                    <p className="flex flex-wrap items-center gap-2 font-medium text-foreground">
                        {member.name}
                        {member.role === 'master' && <Badge>Master</Badge>}
                        {member.role === 'manager' && <Badge variant="secondary">Manager</Badge>}
                        {member.is_you && <Badge variant="outline">You</Badge>}
                    </p>
                    <p className="truncate text-sm text-muted-foreground">
                        {member.email}
                        {member.last_login_at ? ` · last visit ${member.last_login_at}` : ' · never signed in'}
                        {member.role === 'viewer' && !member.all_projects
                            ? ` · ${member.project_uuids.length} project(s)`
                            : ''}
                    </p>
                </div>
                {member.can_manage && (
                    <div className="flex gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={() => setEditing(!editing)}>
                            {editing ? 'Cancel' : 'Edit access'}
                        </Button>
                        <Button type="button" variant="outline" size="sm" onClick={remove}>
                            <Trash2Icon className="size-4" />
                            Remove
                        </Button>
                    </div>
                )}
            </div>
            {editing && (
                <form onSubmit={save} className="mt-3 flex flex-col gap-3 border-t border-border pt-3">
                    {isMaster && (
                        <select
                            value={form.data.role}
                            onChange={(event) => form.setData('role', event.target.value as 'viewer' | 'manager')}
                            className={`${selectClass} w-fit`}
                            aria-label="Role"
                        >
                            <option value="viewer">Viewer</option>
                            <option value="manager">Manager (can manage the team)</option>
                        </select>
                    )}
                    {form.data.role === 'viewer' && (
                        <ProjectPicker
                            projects={projects}
                            allProjects={form.data.all_projects}
                            selected={form.data.project_uuids}
                            onAll={(value) => form.setData('all_projects', value)}
                            onSelected={(value) => form.setData('project_uuids', value)}
                        />
                    )}
                    <InputError message={form.errors.project_uuids} />
                    <Button type="submit" size="sm" className="w-fit" disabled={form.processing}>
                        Save
                    </Button>
                </form>
            )}
        </li>
    );
}

export default function Team({ company, isMaster, members, projects, fieldWork = null, clientLevels = [] }: Props) {
    const form = useForm({
        name: '',
        email: '',
        role: 'viewer',
        level_id: clientLevels[0] ? String(clientLevels[0].id) : '',
        all_projects: true,
        project_uuids: [] as string[],
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('portal.team.store'), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <AuthenticatedLayout
            header={
                <div>
                    <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                        Company team
                    </h2>
                    <p className="text-sm text-muted-foreground">{company}</p>
                </div>
            }
        >
            <Head title="Company team" />
            <div className="grid w-full gap-5 px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <UsersIcon className="size-5 text-muted-foreground" />
                            People with access
                        </CardTitle>
                        <CardDescription>
                            Add or remove the people in {company} and choose which projects each one can follow.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-5">
                        <ul className="flex flex-col gap-2">
                            {members.map((member) => (
                                <MemberRow key={member.uuid} member={member} projects={projects} isMaster={isMaster} />
                            ))}
                        </ul>

                        <form onSubmit={submit} className="grid gap-3 rounded-lg border border-dashed border-border p-4">
                            <div className="grid gap-3 sm:grid-cols-[1fr_1fr_auto_auto]">
                                <div>
                                    <TextInput
                                        value={form.data.name}
                                        onChange={(event) => form.setData('name', event.target.value)}
                                        placeholder="Full name"
                                        aria-label="Full name"
                                        className="block h-10 w-full border-border bg-background px-3"
                                    />
                                    <InputError message={form.errors.name} className="mt-1" />
                                </div>
                                <div>
                                    <TextInput
                                        type="email"
                                        value={form.data.email}
                                        onChange={(event) => form.setData('email', event.target.value)}
                                        placeholder="Email address"
                                        aria-label="Email address"
                                        className="block h-10 w-full border-border bg-background px-3"
                                    />
                                    <InputError message={form.errors.email} className="mt-1" />
                                </div>
                                {isMaster && (
                                    <select
                                        value={form.data.role}
                                        onChange={(event) => form.setData('role', event.target.value)}
                                        className={selectClass}
                                        aria-label="Role"
                                    >
                                        <option value="viewer">Viewer</option>
                                        <option value="manager">Manager</option>
                                    </select>
                                )}
                                {clientLevels.length > 0 && (
                                    <select
                                        value={form.data.level_id}
                                        onChange={(event) => form.setData('level_id', event.target.value)}
                                        className={selectClass}
                                        aria-label="Client user level"
                                    >
                                        {clientLevels.map((level) => (
                                            <option key={level.id} value={level.id}>
                                                {level.name}
                                            </option>
                                        ))}
                                    </select>
                                )}
                                <Button type="submit" disabled={form.processing}>
                                    <UserPlusIcon className="size-4" />
                                    Add
                                </Button>
                            </div>
                            {form.data.role === 'viewer' && (
                                <ProjectPicker
                                    projects={projects}
                                    allProjects={form.data.all_projects}
                                    selected={form.data.project_uuids}
                                    onAll={(value) => form.setData('all_projects', value)}
                                    onSelected={(value) => form.setData('project_uuids', value)}
                                />
                            )}
                            <p className="text-xs text-muted-foreground">
                                New people receive an email to set their password. Managers can add and remove viewers;
                                only the master can create managers.
                            </p>
                        </form>
                    </CardContent>
                </Card>
                {fieldWork ? <FieldWorkPanels work={fieldWork} /> : null}
            </div>
        </AuthenticatedLayout>
    );
}
