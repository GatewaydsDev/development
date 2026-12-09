import InputLabel from '@/Components/InputLabel';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { EditIcon, HardHatIcon } from 'lucide-react';
import { FormEvent } from 'react';

type Presentation = {
    uuid: string;
    presented_on_label: string | null;
    note: string | null;
    presented_by: string | null;
};

type Section = {
    uuid: string;
    title: string;
    osha_code: string | null;
    category: string | null;
    installation_types: string[];
    content: string;
    key_takeaways: string | null;
    is_active: boolean;
    created_by: string | null;
    updated_by: string | null;
    presented_today: boolean;
    presentations: Presentation[];
};

function takeaways(value: string | null): string[] {
    return (value ?? '')
        .split(/\r?\n/)
        .map((line) => line.replace(/^[-*•]\s*/, '').trim())
        .filter((line) => line !== '');
}

export default function Show({ section, canManage }: { section: Section; canManage: boolean }) {
    const points = takeaways(section.key_takeaways);
    const form = useForm({ note: '' });

    const markPresented = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('admin.osha-sections.presentations.store', section.uuid), {
            preserveScroll: true,
        });
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <nav aria-label="Breadcrumb" className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <span>Field operations</span>
                            <span>/</span>
                            <Link href={route('admin.osha-sections.index')} className="transition hover:text-foreground">
                                OSHA meetings
                            </Link>
                            <span>/</span>
                            <span className="text-foreground">Present</span>
                        </nav>
                        <h2 className="text-xl font-semibold leading-tight text-emerald-700 dark:text-emerald-300">
                            {section.title}
                        </h2>
                    </div>
                    {canManage && (
                        <Button asChild variant="outline">
                            <Link href={route('admin.osha-sections.edit', section.uuid)}>
                                <EditIcon className="size-4" />
                                Edit
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <Head title={section.title} />
            <div className="py-6 sm:py-8">
                <div className="grid w-full gap-6 px-4 sm:px-6 lg:grid-cols-[minmax(0,1fr)_20rem] lg:px-8">
                    <Card className="shadow-sm">
                        <CardHeader>
                            <CardTitle className="flex flex-wrap items-center gap-2 text-2xl">
                                <HardHatIcon className="size-6 text-emerald-600 dark:text-emerald-300" />
                                {section.title}
                            </CardTitle>
                            <CardDescription className="flex flex-wrap gap-2">
                                {section.osha_code && (
                                    <Badge variant="outline">OSHA {section.osha_code}</Badge>
                                )}
                                {section.category && (
                                    <Badge variant="outline">{section.category}</Badge>
                                )}
                                {section.installation_types.map((type) => (
                                    <Badge key={type} variant="outline">{type}</Badge>
                                ))}
                                <Badge variant="outline" className={section.is_active ? 'border-emerald-200 bg-emerald-100 text-emerald-800' : ''}>
                                    {section.is_active ? 'Visible' : 'Hidden'}
                                </Badge>
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-6">
                            <div
                                className="rich-text-content text-base leading-7 text-foreground"
                                dangerouslySetInnerHTML={{ __html: section.content }}
                            />
                            {points.length > 0 && (
                                <div>
                                    <h3 className="text-sm font-semibold uppercase tracking-wide text-muted-foreground">
                                        Key takeaways
                                    </h3>
                                    <ul className="mt-2 list-disc space-y-1 pl-5 text-base text-foreground">
                                        {points.map((point) => (
                                            <li key={point}>{point}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <div className="flex flex-col gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>Meeting log</CardTitle>
                                <CardDescription>
                                    {section.presented_today
                                        ? 'You already marked this topic for today. Saving again updates the note.'
                                        : 'Mark this topic after you present it to the crew.'}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={markPresented} className="flex flex-col gap-3">
                                    <div>
                                        <InputLabel htmlFor="presentation-note" value="Note" />
                                        <textarea
                                            id="presentation-note"
                                            value={form.data.note}
                                            rows={3}
                                            className="mt-1 block w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                                            onChange={(event) => form.setData('note', event.target.value)}
                                        />
                                    </div>
                                    <Button type="submit" disabled={form.processing}>
                                        {section.presented_today ? 'Update today’s note' : 'Mark presented today'}
                                    </Button>
                                </form>
                                {section.presentations.length > 0 && (
                                    <ul className="mt-4 flex flex-col gap-2 text-sm">
                                        {section.presentations.map((presentation) => (
                                            <li key={presentation.uuid} className="rounded-md border border-border px-3 py-2">
                                                <p className="font-medium text-foreground">
                                                    {presentation.presented_on_label}
                                                    {presentation.presented_by ? ` · ${presentation.presented_by}` : ''}
                                                </p>
                                                {presentation.note && (
                                                    <p className="mt-1 text-muted-foreground">{presentation.note}</p>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
