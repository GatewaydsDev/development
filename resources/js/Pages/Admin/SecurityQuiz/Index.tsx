import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router } from '@inertiajs/react';
import { FilesIcon, KeyRoundIcon, MailIcon, ReceiptIcon, type LucideIcon } from 'lucide-react';

const topicIcons: Record<string, LucideIcon> = {
    email: MailIcon,
    quote: ReceiptIcon,
    drawing: FilesIcon,
    access: KeyRoundIcon,
};

type TopicStat = {
    correct: number;
    total: number;
};

type Person = {
    id: string;
    name: string;
    email: string;
    status: string;
    accuracy: number;
    completedQuizzes: number;
    qualifiedAt: string | null;
    recent: Array<{
        date: string | null;
        percent: number | null;
        source: string;
    }>;
    topics: Record<string, TopicStat>;
};

type Page = {
    settings: {
        questionsPerDay: number;
        minimumQuizzes: number;
        masteryPercent: number;
    };
    counts: {
        inTraining: number;
        proficient: number;
    };
    people: Person[];
    canReset: boolean;
};

const topicOrder = ['email', 'quote', 'drawing', 'access'] as const;

export default function Index({ settings, counts, people, canReset }: Page) {
    return (
        <AuthenticatedLayout
            header={
                <div>
                    <h2 className="text-xl font-semibold text-foreground">Security quiz</h2>
                    <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
                        {settings.questionsPerDay} questions a day. A person qualifies at {settings.masteryPercent}%
                        across {settings.minimumQuizzes} daily quizzes, with email, quotes, drawings, and account access all included.
                    </p>
                </div>
            }
        >
            <Head title="Security quiz" />
            <div className="px-4 py-6 sm:px-6 lg:px-8">
                <div className="mb-4 flex flex-wrap gap-2">
                    <Badge variant="secondary">{counts.inTraining} in training</Badge>
                    <Badge variant="secondary">{counts.proficient} proficient</Badge>
                </div>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Person</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Accuracy</TableHead>
                            <TableHead>Daily quizzes</TableHead>
                            <TableHead>Topics</TableHead>
                            <TableHead>Recent</TableHead>
                            {canReset ? <TableHead>Training</TableHead> : null}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {people.length === 0 ? (
                            <TableRow>
                                <TableCell colSpan={canReset ? 7 : 6} className="text-muted-foreground">
                                    No one has started the daily quiz yet.
                                </TableCell>
                            </TableRow>
                        ) : (
                            people.map((person) => (
                                <TableRow key={person.id}>
                                    <TableCell>
                                        <div className="font-medium text-foreground">{person.name}</div>
                                        <div className="text-xs text-muted-foreground">{person.email}</div>
                                    </TableCell>
                                    <TableCell>
                                        {person.status === 'proficient' ? 'Proficient' : 'In training'}
                                    </TableCell>
                                    <TableCell>{person.accuracy}%</TableCell>
                                    <TableCell>{person.completedQuizzes}</TableCell>
                                    <TableCell>
                                        <div className="grid gap-1 text-xs">
                                            {topicOrder.map((topic) => {
                                                const stat = person.topics[topic] ?? { correct: 0, total: 0 };
                                                const Icon = topicIcons[topic];

                                                return (
                                                    <span key={topic} className="inline-flex items-center gap-1.5">
                                                        <Icon className="size-3.5 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
                                                        {topic}: {stat.correct}/{stat.total}
                                                    </span>
                                                );
                                            })}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <div className="grid gap-1 text-xs">
                                            {person.recent.map((attempt, index) => (
                                                <span key={`${attempt.date}-${index}`}>
                                                    {attempt.date} · {attempt.percent}% · {attempt.source}
                                                </span>
                                            ))}
                                        </div>
                                    </TableCell>
                                    {canReset ? (
                                        <TableCell>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() => {
                                                    if (window.confirm(`Return ${person.name} to security training? Past answers stay on record.`)) {
                                                        router.post(route('admin.security-quiz.reset', person.id), {}, { preserveScroll: true });
                                                    }
                                                }}
                                            >
                                                Reset
                                            </Button>
                                        </TableCell>
                                    ) : null}
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </div>
        </AuthenticatedLayout>
    );
}
