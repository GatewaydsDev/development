import ActionHint from '@/Components/ActionHint';
import FormActionFab from '@/Components/FormActionFab';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import SignaturePad from '@/Components/SignaturePad';
import TextInput from '@/Components/TextInput';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { useForm } from '@inertiajs/react';
import { Trash2Icon, UserPlusIcon } from 'lucide-react';
import { FormEvent, useEffect, useRef, useState } from 'react';

type Option = { id: number; name: string };
type ProjectOption = { id: number; project_number: string | null; name: string };
type TopicOption = { id: number; title: string; osha_code: string | null; installation_types: string[] };

type AttendeeForm = {
    id: number | null;
    clientKey: string;
    employee_id: string;
    employee_name: string;
    signature_data: string;
    from_schedule?: boolean;
};

type ScheduledCrew = {
    employee_id: number;
    employee_name: string;
};

export type MeetingFormValues = {
    uuid?: string;
    meeting_date: string | null;
    meeting_time: string | null;
    project_id: number | null;
    foreman_id: number | null;
    osha_section_id: number | null;
    installation_type: string | null;
    notes: string | null;
    attendees?: AttendeeForm[];
};

type MeetingFormProps = {
    action: string;
    method?: 'post' | 'patch';
    projects: ProjectOption[];
    foremen: Option[];
    topics: TopicOption[];
    employees: Option[];
    installationTypes: string[];
    lockForeman: boolean;
    currentUserId: number;
    meeting?: MeetingFormValues;
};

const fieldClass = 'mt-1 block h-11 w-full rounded-md border border-border bg-background px-3 text-sm text-foreground shadow-sm focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring';

function scrollParent(element: HTMLElement): HTMLElement | null {
    let parent = element.parentElement;

    while (parent) {
        const style = window.getComputedStyle(parent);
        const canScroll = /(auto|scroll|overlay)/.test(style.overflowY);
        if (canScroll && parent.scrollHeight > parent.clientHeight + 4) {
            return parent;
        }
        parent = parent.parentElement;
    }

    return null;
}

function animateToField(element: HTMLElement) {
    const scroller = scrollParent(element);
    const scrollingWindow = scroller === null;
    const start = scrollingWindow ? window.scrollY : scroller.scrollTop;
    const viewportTop = scrollingWindow ? 0 : scroller.getBoundingClientRect().top;
    const viewportHeight = scrollingWindow ? window.innerHeight : scroller.clientHeight;
    const rect = element.getBoundingClientRect();
    const delta = rect.top - viewportTop - (viewportHeight / 2) + (rect.height / 2);

    if (Math.abs(delta) < 12) {
        return;
    }

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        if (scrollingWindow) {
            window.scrollTo(0, start + delta);
        } else {
            scroller.scrollTop = start + delta;
        }

        return;
    }

    const duration = 650;
    const started = performance.now();

    const frame = (now: number) => {
        const progress = Math.min(1, (now - started) / duration);
        const eased = 1 - (1 - progress) ** 3;
        const next = start + delta * eased;

        if (scrollingWindow) {
            window.scrollTo(0, next);
        } else {
            scroller.scrollTop = next;
        }

        if (progress < 1) {
            requestAnimationFrame(frame);
        }
    };

    requestAnimationFrame(frame);
}

function personKey(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return `person-${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

const blankAttendee = (): AttendeeForm => ({
    id: null,
    clientKey: personKey(),
    employee_id: '',
    employee_name: '',
    signature_data: '',
});

function localToday(): string {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}

function mergeCrew(current: AttendeeForm[], crew: ScheduledCrew[]): AttendeeForm[] {
    const scheduledIds = new Set(crew.map((person) => String(person.employee_id)));
    const kept = current.filter((row) => {
        if (!row.from_schedule || row.signature_data) {
            return true;
        }

        return row.employee_id !== '' && scheduledIds.has(row.employee_id);
    });
    const presentIds = new Set(kept.map((row) => row.employee_id).filter((id) => id !== ''));
    const presentNames = new Set(
        kept.map((row) => row.employee_name.trim().toLowerCase()).filter((name) => name !== ''),
    );
    const additions = crew
        .filter((person) => {
            const id = String(person.employee_id);
            const name = person.employee_name.trim().toLowerCase();

            return !presentIds.has(id) && (name === '' || !presentNames.has(name));
        })
        .map((person): AttendeeForm => ({
            id: null,
            clientKey: personKey(),
            employee_id: String(person.employee_id),
            employee_name: person.employee_name,
            signature_data: '',
            from_schedule: true,
        }));
    const meaningful = kept.filter((row) => row.employee_id !== '' || row.employee_name.trim() !== '' || row.signature_data !== '');
    const next = [...meaningful, ...additions];

    return next.length > 0 ? next : [blankAttendee()];
}

export default function MeetingForm({
    action,
    method = 'post',
    projects,
    foremen,
    topics,
    employees,
    installationTypes,
    lockForeman,
    currentUserId,
    meeting,
}: MeetingFormProps) {
    const form = useForm({
        meeting_date: meeting?.meeting_date ?? localToday(),
        meeting_time: meeting?.meeting_time ?? '',
        project_id: meeting?.project_id ? String(meeting.project_id) : '',
        foreman_id: meeting?.foreman_id
            ? String(meeting.foreman_id)
            : lockForeman
              ? String(currentUserId)
              : '',
        osha_section_id: meeting?.osha_section_id ? String(meeting.osha_section_id) : '',
        installation_type: meeting?.installation_type ?? '',
        notes: meeting?.notes ?? '',
        attendees: (meeting?.attendees ?? [blankAttendee()]).map((attendee) => ({
            id: attendee.id,
            clientKey: attendee.id ? `saved-${attendee.id}` : personKey(),
            employee_id: attendee.employee_id ? String(attendee.employee_id) : '',
            employee_name: attendee.employee_name ?? '',
            signature_data: attendee.signature_data ?? '',
        })),
    });
    const errors = form.errors as Record<string, string>;
    const attendeesRef = useRef(form.data.attendees);
    const pendingFocusKey = useRef<string | null>(null);
    const [highlightedKey, setHighlightedKey] = useState<string | null>(null);
    attendeesRef.current = form.data.attendees;
    const [crewMessage, setCrewMessage] = useState<string | null>(null);
    const topic = topics.find((item) => String(item.id) === form.data.osha_section_id);
    const typeOptions = topic && topic.installation_types.length > 0 ? topic.installation_types : installationTypes;
    const foremanName = foremen.find((item) => String(item.id) === form.data.foreman_id)?.name;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            project_id: data.project_id === '' ? null : Number(data.project_id),
            foreman_id: data.foreman_id === '' ? null : Number(data.foreman_id),
            osha_section_id: data.osha_section_id === '' ? null : Number(data.osha_section_id),
            meeting_time: data.meeting_time === '' ? null : data.meeting_time,
            installation_type: data.installation_type === '' ? null : data.installation_type,
            notes: data.notes === '' ? null : data.notes,
            attendees: data.attendees.map((attendee) => ({
                id: attendee.id,
                employee_id: attendee.employee_id === '' ? null : Number(attendee.employee_id),
                employee_name: attendee.employee_name,
                signature_data: attendee.signature_data,
            })),
        }));
        form.submit(method, action);
    };

    useEffect(() => {
        if (form.data.project_id === '' || form.data.meeting_date === '') {
            setCrewMessage(null);

            return;
        }

        const controller = new AbortController();
        const crewUrl = `${String(route('admin.osha-meetings.index')).replace(/\/$/, '')}/crew?${new URLSearchParams({
            project_id: String(form.data.project_id),
            date: form.data.meeting_date,
        }).toString()}`;

        fetch(crewUrl, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            signal: controller.signal,
        })
            .then((response) => (response.ok ? response.json() : { data: [] }))
            .then((payload: { data?: ScheduledCrew[] }) => {
                const crew = Array.isArray(payload.data) ? payload.data : [];
                form.setData('attendees', mergeCrew(attendeesRef.current, crew));
                setCrewMessage(
                    crew.length > 0
                        ? 'These names are on the work schedule for this project and date. Add anyone else who is present.'
                        : 'No crew is scheduled for this project on that date. Add the people who are here.',
                );
            })
            .catch(() => undefined);

        return () => controller.abort();
    }, [form.data.project_id, form.data.meeting_date]);

    useEffect(() => {
        const key = pendingFocusKey.current;

        if (!key) {
            return;
        }

        let secondFrame = 0;
        const firstFrame = requestAnimationFrame(() => {
            secondFrame = requestAnimationFrame(() => {
                const field = document.getElementById(`attendee-employee-${key}`);

                if (!(field instanceof HTMLSelectElement)) {
                    return;
                }

                pendingFocusKey.current = null;
                animateToField(field);
                field.focus({ preventScroll: true });
            });
        });

        return () => {
            cancelAnimationFrame(firstFrame);
            cancelAnimationFrame(secondFrame);
        };
    }, [form.data.attendees]);

    useEffect(() => {
        if (!highlightedKey) {
            return;
        }

        const timer = window.setTimeout(() => setHighlightedKey(null), 1200);

        return () => window.clearTimeout(timer);
    }, [highlightedKey]);

    const addPerson = () => {
        const person = blankAttendee();
        pendingFocusKey.current = person.clientKey;
        setHighlightedKey(person.clientKey);
        form.setData('attendees', [...form.data.attendees, person]);
    };

    const updateAttendee = (index: number, patch: Partial<AttendeeForm>) => {
        form.setData(
            'attendees',
            form.data.attendees.map((row, rowIndex) => (rowIndex === index ? { ...row, ...patch } : row)),
        );
    };

    return (
        <form id="daily-osha-meeting-form" noValidate onSubmit={submit} className="flex flex-col gap-6">
            <FormActionFab
                form="daily-osha-meeting-form"
                cancelHref={route('admin.osha-meetings.index')}
                saveLabel={method === 'post' ? 'Save meeting' : 'Save changes'}
                disabled={form.processing}
            />
            {Object.keys(form.errors).length > 0 && (
                <div role="alert" className="rounded-lg border border-destructive/50 bg-destructive/5 p-4 text-sm text-destructive">
                    Please correct the highlighted fields before saving.
                </div>
            )}
            <Card className="shadow-sm">
                <CardHeader>
                    <CardTitle>Daily safety meeting</CardTitle>
                    <CardDescription>
                        Record the project, the foreman, the topic, and each person who signed.
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-5">
                    <div className="flex flex-wrap items-start gap-5">
                        <div className="w-48">
                            <InputLabel htmlFor="meeting-date" value="Date" />
                            <input
                                id="meeting-date"
                                type="date"
                                value={form.data.meeting_date}
                                className={fieldClass}
                                onChange={(event) => form.setData('meeting_date', event.target.value)}
                            />
                            <InputError message={errors.meeting_date} className="mt-2" />
                        </div>
                        <div className="w-40">
                            <InputLabel htmlFor="meeting-time" value="Time" />
                            <input
                                id="meeting-time"
                                type="time"
                                value={form.data.meeting_time}
                                className={fieldClass}
                                onChange={(event) => form.setData('meeting_time', event.target.value)}
                            />
                            <InputError message={errors.meeting_time} className="mt-2" />
                        </div>
                    </div>
                    <div className="grid gap-5 md:grid-cols-2">
                        <div>
                            <InputLabel htmlFor="meeting-project" value="Project" />
                            <select
                                id="meeting-project"
                                value={form.data.project_id}
                                className={fieldClass}
                                onChange={(event) => form.setData('project_id', event.target.value)}
                            >
                                <option value="">Select a project</option>
                                {projects.map((project) => (
                                    <option key={project.id} value={project.id}>
                                        {project.project_number ? `${project.project_number} · ` : ''}
                                        {project.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.project_id} className="mt-2" />
                        </div>
                        <div>
                            <InputLabel htmlFor="meeting-foreman" value="Foreman" />
                            {lockForeman ? (
                                <TextInput id="meeting-foreman" value={foremanName ?? 'You'} className="mt-1 block h-11 w-full" readOnly />
                            ) : (
                                <select
                                    id="meeting-foreman"
                                    value={form.data.foreman_id}
                                    className={fieldClass}
                                    onChange={(event) => form.setData('foreman_id', event.target.value)}
                                >
                                    <option value="">Select a foreman</option>
                                    {foremen.map((foreman) => (
                                        <option key={foreman.id} value={foreman.id}>{foreman.name}</option>
                                    ))}
                                </select>
                            )}
                            <InputError message={errors.foreman_id} className="mt-2" />
                        </div>
                    </div>
                    <div className="grid gap-5 md:grid-cols-2">
                        <div>
                            <InputLabel htmlFor="meeting-topic" value="Safety topic" />
                            <select
                                id="meeting-topic"
                                value={form.data.osha_section_id}
                                className={fieldClass}
                                onChange={(event) => {
                                    const next = topics.find((item) => String(item.id) === event.target.value);
                                    const types = next?.installation_types ?? [];
                                    form.setData({
                                        ...form.data,
                                        osha_section_id: event.target.value,
                                        installation_type: types.length === 1
                                            ? types[0]
                                            : types.includes(form.data.installation_type)
                                              ? form.data.installation_type
                                              : '',
                                    });
                                }}
                            >
                                <option value="">Select a topic</option>
                                {topics.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.osha_code ? `${item.osha_code} · ` : ''}
                                        {item.title}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.osha_section_id} className="mt-2" />
                        </div>
                        <div>
                            <InputLabel htmlFor="meeting-installation" value="Installation type" />
                            <select
                                id="meeting-installation"
                                value={form.data.installation_type}
                                className={fieldClass}
                                onChange={(event) => form.setData('installation_type', event.target.value)}
                            >
                                <option value="">Use the topic&apos;s type</option>
                                {typeOptions.map((type) => (
                                    <option key={type} value={type}>{type}</option>
                                ))}
                            </select>
                            <InputError message={errors.installation_type} className="mt-2" />
                        </div>
                    </div>
                    <div>
                        <InputLabel htmlFor="meeting-notes" value="Notes" />
                        <textarea
                            id="meeting-notes"
                            value={form.data.notes}
                            rows={3}
                            className="mt-1 block w-full rounded-md border border-border bg-background px-3 py-2 text-sm text-foreground shadow-sm focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring"
                            onChange={(event) => form.setData('notes', event.target.value)}
                        />
                        <InputError message={errors.notes} className="mt-2" />
                    </div>
                </CardContent>
            </Card>
            <Card className="shadow-sm">
                <CardHeader>
                    <CardTitle>Signatures</CardTitle>
                    <CardDescription>
                        The first person is the foreman. Everyone listed after them is an employee.
                        {crewMessage ? ` ${crewMessage}` : ''}
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-6">
                    <InputError message={errors.attendees} />
                    {form.data.attendees.map((attendee, index) => (
                        <div id={`attendee-card-${attendee.clientKey}`} key={attendee.clientKey} className="grid gap-4 rounded-lg border border-border p-4">
                            <div className="flex items-center justify-between gap-3">
                                <p className="text-sm font-semibold text-foreground">
                                    {index === 0 ? 'Foreman' : 'Employee'}
                                </p>
                                {form.data.attendees.length > 1 && (
                                    <ActionHint hint="Remove person">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon-sm"
                                            aria-label="Remove person"
                                            className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                            onClick={() => form.setData('attendees', form.data.attendees.filter((_, rowIndex) => rowIndex !== index))}
                                        >
                                            <Trash2Icon className="size-4" />
                                        </Button>
                                    </ActionHint>
                                )}
                            </div>
                            <div className="grid gap-4 md:grid-cols-2">
                                <div>
                                    <InputLabel htmlFor={`attendee-employee-${attendee.clientKey}`} value={index === 0 ? 'Foreman' : 'Employee'} />
                                    <select
                                        id={`attendee-employee-${attendee.clientKey}`}
                                        value={attendee.employee_id}
                                        className={`${fieldClass} ${highlightedKey === attendee.clientKey ? 'ring-2 ring-emerald-500 ring-offset-2 ring-offset-background' : ''}`}
                                        onChange={(event) => {
                                            const employee = employees.find((item) => String(item.id) === event.target.value);
                                            updateAttendee(index, {
                                                employee_id: event.target.value,
                                                employee_name: employee?.name ?? attendee.employee_name,
                                                from_schedule: false,
                                            });
                                        }}
                                    >
                                        <option value="">Name not on the crew list</option>
                                        {employees
                                            .filter((employee) => {
                                                const id = String(employee.id);
                                                const name = employee.name.trim().toLowerCase();

                                                return !form.data.attendees.some((row, rowIndex) => (
                                                    rowIndex !== index
                                                    && (
                                                        (row.employee_id !== '' && row.employee_id === id)
                                                        || (name !== '' && row.employee_name.trim().toLowerCase() === name)
                                                    )
                                                ));
                                            })
                                            .map((employee) => (
                                                <option key={employee.id} value={employee.id}>{employee.name}</option>
                                            ))}
                                    </select>
                                </div>
                                <div>
                                    <InputLabel htmlFor={`attendee-name-${index}`} value="Name" />
                                    <TextInput
                                        id={`attendee-name-${index}`}
                                        value={attendee.employee_name}
                                        className="mt-1 block h-11 w-full"
                                        onChange={(event) => updateAttendee(index, { employee_name: event.target.value, from_schedule: false })}
                                    />
                                    <InputError message={errors[`attendees.${index}.employee_name`]} className="mt-2" />
                                </div>
                            </div>
                            <div>
                                <InputLabel value="Signature" />
                                <SignaturePad
                                    guided
                                    value={attendee.signature_data}
                                    className="mt-1"
                                    onChange={(value) => updateAttendee(index, { signature_data: value ?? '' })}
                                />
                                <InputError message={errors[`attendees.${index}.signature_data`]} className="mt-2" />
                            </div>
                        </div>
                    ))}
                    <Button
                        type="button"
                        className="h-11 w-full bg-emerald-600 text-white hover:bg-emerald-700 sm:w-fit"
                        onClick={addPerson}
                    >
                        <UserPlusIcon className="size-4" />
                        Add person
                    </Button>
                </CardContent>
            </Card>
        </form>
    );
}
