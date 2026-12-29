import { Button } from '@/Components/ui/button';
import { PageProps } from '@/types';
import { router, usePage } from '@inertiajs/react';
import {
    CheckIcon,
    FilesIcon,
    KeyRoundIcon,
    MailIcon,
    ReceiptIcon,
    ShieldCheckIcon,
    XIcon,
    type LucideIcon,
} from 'lucide-react';
import { FormEvent, useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useTranslation } from 'react-i18next';

const topicIcons: Record<string, LucideIcon> = {
    email: MailIcon,
    quote: ReceiptIcon,
    drawing: FilesIcon,
    access: KeyRoundIcon,
};

type Choice = {
    id: number;
    code: string;
    label: string;
};

type QuestionCard = {
    id: number;
    code: string;
    topic: string;
    prompt: string;
    answered: boolean;
    choices: Choice[];
};

type Mastery = {
    status: string;
    qualified: boolean;
    completedQuizzes: number;
    requiredQuizzes: number;
    accuracy: number;
    target: number;
    topicsCovered: number;
    topicsRequired: number;
    topics?: Array<{
        code: string;
        covered: boolean;
    }>;
};

type AnswerResult = {
    released?: boolean;
    message?: string;
    correct?: boolean;
    code?: string;
    explanation?: string;
    selectedChoiceId?: number;
    correctChoiceId?: number;
    finished?: boolean;
    today?: {
        correct: number;
        total: number;
        percent: number;
    };
    mastery?: Mastery;
};

function csrfToken(): string {
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length) ?? '',
    );
}

export default function DailySecurityQuiz() {
    const { t } = useTranslation('securityQuiz');
    const quiz = usePage<PageProps>().props.securityQuiz;
    const titleId = useId();
    const dialogRef = useRef<HTMLDivElement>(null);
    const feedbackRef = useRef<HTMLDivElement>(null);
    const [hiddenOffer, setHiddenOffer] = useState(false);
    const [closed, setClosed] = useState(false);
    const [selected, setSelected] = useState(0);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<AnswerResult | null>(null);
    const [showSummary, setShowSummary] = useState(false);
    const [localAnswered, setLocalAnswered] = useState<number[]>([]);
    const [burst, setBurst] = useState(0);
    const questions = (quiz?.questions ?? []).filter((question) => question.choices.length > 0);
    const pending = questions.filter((question) => !question.answered && !localAnswered.includes(question.id));
    const current = pending[0];
    const position = current ? questions.findIndex((question) => question.id === current.id) + 1 : questions.length;
    const required = Boolean(quiz?.required && current && !closed);

    useEffect(() => {
        if (!required) {
            return;
        }

        const previousBody = document.body.style.overflow;
        const previousHtml = document.documentElement.style.overflow;
        document.body.style.overflow = 'hidden';
        document.documentElement.style.overflow = 'hidden';
        dialogRef.current?.focus();

        return () => {
            document.body.style.overflow = previousBody;
            document.documentElement.style.overflow = previousHtml;
        };
    }, [required, current?.id]);

    useEffect(() => {
        setSelected(0);
        setResult(null);
        setError(null);
    }, [current?.id]);

    useEffect(() => {
        if (!result) {
            return;
        }

        feedbackRef.current?.scrollIntoView({
            block: 'nearest',
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
        });
    }, [result]);

    useEffect(() => {
        setLocalAnswered(questions.filter((question) => question.answered).map((question) => question.id));
        setClosed(false);
        setShowSummary(false);
        setResult(null);
    }, [quiz?.attemptId]);

    if (!quiz) {
        return null;
    }

    const submit = async (choice: Choice | undefined) => {
        if (!choice || !current || !quiz.attemptId || saving || result) {
            return;
        }

        setSaving(true);
        setError(null);

        try {
            const response = await fetch(route('security-quiz.answers'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    attempt_id: quiz.attemptId,
                    question_id: current.id,
                    choice_id: choice.id,
                }),
            });
            const body = (await response.json().catch(() => null)) as AnswerResult | null;

            if (!response.ok || !body) {
                setError(t('error'));

                return;
            }

            setResult(body);

            if (body.correct) {
                setBurst((count) => count + 1);
            }
        } catch {
            setError(t('error'));
        } finally {
            setSaving(false);
        }
    };

    const onKeyDown = (event: React.KeyboardEvent<HTMLDivElement>) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();

            return;
        }

        if (!current || result?.released) {
            if (event.key === 'Enter' && result?.released) {
                setClosed(true);
            }

            return;
        }

        if (result) {
            if (event.key === 'Enter') {
                event.preventDefault();
                advance();
            }

            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowRight') {
            event.preventDefault();
            setSelected((index) => (index + 1) % current.choices.length);
        }

        if (event.key === 'ArrowUp' || event.key === 'ArrowLeft') {
            event.preventDefault();
            setSelected((index) => (index - 1 + current.choices.length) % current.choices.length);
        }

        if (event.key === 'Enter') {
            event.preventDefault();
            void submit(current.choices[selected]);
        }

        const number = Number(event.key);

        if (number >= 1 && number <= current.choices.length) {
            event.preventDefault();
            setSelected(number - 1);
            void submit(current.choices[number - 1]);
        }
    };

    const advance = () => {
        if (result?.released) {
            setClosed(true);

            return;
        }

        if (result?.finished && !showSummary) {
            setShowSummary(true);

            return;
        }

        if (result?.finished) {
            setClosed(true);
            router.reload({ only: ['securityQuiz'] });

            return;
        }

        if (current) {
            setLocalAnswered((ids) => (ids.includes(current.id) ? ids : [...ids, current.id]));
        }

        setResult(null);
    };

    const runAgain = () => {
        router.post(route('security-quiz.refresher'));
    };

    const dismissOffer = async () => {
        setHiddenOffer(true);

        try {
            const response = await fetch(route('security-quiz.dismiss'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrfToken(),
                },
            });

            if (!response.ok) {
                setHiddenOffer(false);
            }
        } catch {
            setHiddenOffer(false);
        }
    };

    if (required && current) {
        const prompt = t(`questions.${current.code}.prompt`, { defaultValue: current.prompt });
        const explanation = t(`questions.${current.code}.explanation`, {
            defaultValue: result?.explanation ?? '',
        });

        const answering = !showSummary && !result?.released;

        return createPortal(
            <div className="fixed inset-0 z-[100] flex h-[100dvh] w-full items-stretch justify-center overflow-hidden bg-black/55 backdrop-blur-sm sm:items-center sm:p-6">
                <QuizFireworks burst={burst} />
                <div
                    ref={dialogRef}
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby={titleId}
                    tabIndex={-1}
                    onKeyDown={onKeyDown}
                    className="relative z-20 grid h-full max-h-[100dvh] w-full max-w-xl min-h-0 grid-rows-[auto_minmax(0,1fr)] overflow-hidden rounded-none border border-border bg-card text-card-foreground shadow-sm outline-none sm:h-[min(92dvh,44rem)] sm:max-h-[min(92dvh,44rem)] sm:rounded-2xl"
                >
                    <div className="shrink-0 border-b border-border bg-card px-4 pt-[max(1rem,env(safe-area-inset-top))] pb-4 sm:px-8 sm:pt-6">
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
                            <p className="font-medium text-emerald-700 dark:text-emerald-300">{t('eyebrow')}</p>
                            <span>{t('progress', { current: position, total: questions.length })}</span>
                            <TopicBadge topic={current.topic} label={t(`topics.${current.topic}`, { defaultValue: current.topic })} />
                        </div>
                        <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                            <div
                                className="h-full rounded-full bg-emerald-600"
                                style={{ width: `${(position / Math.max(questions.length, 1)) * 100}%` }}
                            />
                        </div>
                        {answering ? (
                            <h2 id={titleId} className="mt-4 rounded-xl bg-muted px-4 py-3 text-xl font-semibold leading-snug tracking-tight text-foreground sm:text-2xl">
                                {prompt}
                            </h2>
                        ) : (
                            <h2 id={titleId} className="mt-4 text-xl font-semibold tracking-tight text-foreground sm:text-2xl">
                                {t('title')}
                            </h2>
                        )}
                    </div>

                    <div className="min-h-0 overflow-y-auto overscroll-y-contain touch-pan-y px-4 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))] [-webkit-overflow-scrolling:touch] sm:px-8 sm:pb-8">
                    {result?.released ? (
                        <div className="mt-6">
                            <h3 className="text-lg font-semibold">{t('releasedTitle')}</h3>
                            <p className="mt-2 text-sm leading-6 text-muted-foreground">{result.message || t('released')}</p>
                            <Button type="button" className="mt-6 min-h-12 w-full sm:w-auto" onClick={() => setClosed(true)}>
                                {t('continue')}
                            </Button>
                        </div>
                    ) : showSummary && result?.mastery ? (
                        <ResultSummary result={result} onContinue={advance} onAgain={runAgain} canRunAgain={Boolean(quiz.allowReplay)} />
                    ) : (
                        <form
                            onSubmit={(event: FormEvent) => {
                                event.preventDefault();
                                void submit(current.choices[selected]);
                            }}
                        >
                            <fieldset disabled={saving || Boolean(result)}>
                                <legend className="sr-only">{t('choicesLabel')}</legend>
                                <div className="grid gap-2">
                                    {current.choices.map((choice, index) => {
                                        const label = t(`questions.${current.code}.choices.${choice.code}`, {
                                            defaultValue: choice.label,
                                        });
                                        const revealed = Boolean(result);
                                        const isSelected = result?.selectedChoiceId === choice.id;
                                        const isSafe = result?.correctChoiceId === choice.id;

                                        return (
                                            <button
                                                key={choice.id}
                                                type="button"
                                                aria-pressed={selected === index}
                                                onClick={() => {
                                                    setSelected(index);
                                                    void submit(choice);
                                                }}
                                                className={[
                                                    'flex min-h-12 w-full touch-manipulation items-start gap-3 rounded-xl border px-3 py-3 text-left text-[15px] leading-6 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:px-4 sm:text-sm',
                                                    selected === index && !revealed ? 'border-emerald-600 bg-emerald-600/10' : 'border-border bg-background',
                                                    revealed && isSafe ? 'border-emerald-600 bg-emerald-600/10' : '',
                                                    revealed && isSelected && !isSafe ? 'border-amber-600 bg-amber-600/10' : '',
                                                ].join(' ')}
                                            >
                                                <ChoiceMark
                                                    index={index}
                                                    revealed={revealed}
                                                    safe={isSafe}
                                                    selected={isSelected}
                                                />
                                                <span>{label}</span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </fieldset>

                            {result ? (
                                <div ref={feedbackRef} className="mt-4 flex gap-3 rounded-xl bg-muted px-4 py-3" role="status">
                                    <span className={[
                                        'mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full',
                                        result.correct ? 'bg-emerald-600 text-white' : 'bg-amber-600 text-white',
                                    ].join(' ')}>
                                        {result.correct ? <CheckIcon className="size-4" /> : <XIcon className="size-4" />}
                                    </span>
                                    <div>
                                    <p className="font-medium text-foreground">{result.correct ? t('safe') : t('risky')}</p>
                                    <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                        <span className="font-medium text-foreground">{t('why')} </span>
                                        {explanation}
                                    </p>
                                    <Button type="button" className="mt-4 min-h-12 w-full sm:w-auto" onClick={advance}>
                                        {pending.length > 1 ? t('next') : t('results')}
                                    </Button>
                                    </div>
                                </div>
                            ) : null}

                            {error ? (
                                <div className="mt-4" role="alert">
                                    <p className="text-sm text-muted-foreground">{error}</p>
                                    <Button type="button" variant="outline" className="mt-3 min-h-12 w-full sm:w-auto" onClick={() => void submit(current.choices[selected])}>
                                        {t('retry')}
                                    </Button>
                                </div>
                            ) : null}

                            {saving ? <p className="mt-3 text-sm text-muted-foreground">{t('saving')}</p> : null}
                            {!result && quiz.mastery ? (
                                <div className="mt-6">
                                    <GoalSection mastery={quiz.mastery} />
                                </div>
                            ) : null}
                        </form>
                    )}
                    </div>
                </div>
            </div>,
            document.body,
        );
    }

    if (!quiz.offerRefresher || hiddenOffer || required) {
        return null;
    }

    return (
        <div className="fixed inset-x-3 bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-[60] mx-auto flex w-auto max-w-lg flex-col gap-3 rounded-2xl border border-border bg-card p-4 text-card-foreground shadow-sm sm:right-6 sm:left-auto sm:flex-row sm:items-center">
            <div className="flex min-w-0 items-start gap-3">
                <span className="flex size-11 shrink-0 items-center justify-center rounded-full bg-emerald-600/15 text-emerald-700 dark:text-emerald-300">
                    <ShieldCheckIcon className="size-5" />
                </span>
                <div className="min-w-0">
                    <p className="font-medium">{t('offerTitle')}</p>
                    <p className="text-sm leading-5 text-muted-foreground">{t('offerBody')}</p>
                </div>
            </div>
            <div className="flex w-full gap-2 sm:w-auto sm:shrink-0">
                <Button type="button" className="min-h-12 flex-1 sm:flex-none" onClick={runAgain}>
                    {t('runAgain')}
                </Button>
                <Button type="button" variant="ghost" className="min-h-12 flex-1 sm:flex-none" onClick={() => void dismissOffer()}>
                    {t('offerDismiss')}
                </Button>
            </div>
        </div>
    );
}

function ResultSummary({
    result,
    onContinue,
    onAgain,
    canRunAgain,
}: {
    result: AnswerResult;
    onContinue: () => void;
    onAgain: () => void;
    canRunAgain: boolean;
}) {
    const { t } = useTranslation('securityQuiz');
    const mastery = result.mastery;

    if (!mastery) {
        return null;
    }

    return (
        <div className="mt-6" role="status">
            <p className="text-lg font-semibold text-foreground">
                {t('today', {
                    correct: result.today?.correct ?? 0,
                    total: result.today?.total ?? 0,
                })}
            </p>
            <p className="mt-2 text-base text-foreground">
                {mastery.qualified ? t('qualified') : t('training')}
            </p>
            <div className="mt-4">
                <GoalSection mastery={mastery} />
            </div>
            <div className="mt-6 flex flex-col gap-2 sm:flex-row">
                {canRunAgain ? (
                    <Button type="button" className="min-h-12 w-full sm:w-auto" onClick={onAgain}>
                        {t('runAgain')}
                    </Button>
                ) : null}
                <Button type="button" variant="outline" className="min-h-12 w-full sm:w-auto" onClick={onContinue}>
                    {t('continue')}
                </Button>
            </div>
        </div>
    );
}

function GoalSection({ mastery }: { mastery: Mastery }) {
    const { t } = useTranslation('securityQuiz');
    const quizzesLeft = Math.max(mastery.requiredQuizzes - mastery.completedQuizzes, 0);
    const quizzesMet = mastery.completedQuizzes >= mastery.requiredQuizzes;
    const accuracyMet = mastery.completedQuizzes > 0 && mastery.accuracy >= mastery.target;
    const topics = mastery.topics ?? [];
    const quizProgress = Math.min(100, Math.round((mastery.completedQuizzes / Math.max(mastery.requiredQuizzes, 1)) * 100));

    return (
        <section aria-label={t('goalTitle')} className="rounded-xl border border-border bg-muted/70 p-3">
            <p className="text-sm font-semibold text-foreground">{t('goalTitle')}</p>
            <p className="mt-1 text-sm leading-5 text-muted-foreground">
                {mastery.qualified
                    ? t('goalMet')
                    : t('goalBody', { required: mastery.requiredQuizzes, target: mastery.target })}
            </p>
            <div className="mt-3 grid gap-3">
                <div>
                    <div className="flex items-center justify-between gap-3 text-sm">
                        <span className="font-medium text-foreground">{t('goalQuizzes')}</span>
                        <span className="text-muted-foreground">
                            {quizzesMet
                                ? t('goalQuizzesDone')
                                : t('goalQuizzesLeft', { count: quizzesLeft })}
                        </span>
                    </div>
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        {t('goalQuizzesCount', {
                            completed: mastery.completedQuizzes,
                            required: mastery.requiredQuizzes,
                        })}
                    </p>
                    <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-background" aria-hidden="true">
                        <div className="h-full rounded-full bg-emerald-600" style={{ width: `${quizProgress}%` }} />
                    </div>
                </div>
                <div className="flex items-start justify-between gap-3 text-sm">
                    <span className="font-medium text-foreground">{t('goalAccuracy')}</span>
                    <span className="text-right text-muted-foreground">
                        {mastery.completedQuizzes === 0
                            ? t('goalAccuracyEmpty')
                            : accuracyMet
                                ? t('goalAccuracyDone')
                                : t('goalAccuracyCount', { accuracy: mastery.accuracy, target: mastery.target })}
                    </span>
                </div>
                <div>
                    <p className="text-sm font-medium text-foreground">{t('goalTopics')}</p>
                    <div className="mt-2 flex flex-wrap gap-1.5">
                        {topics.map((topic) => {
                            const Icon = topicIcons[topic.code] ?? ShieldCheckIcon;

                            return (
                                <span
                                    key={topic.code}
                                    className={[
                                        'inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium',
                                        topic.covered
                                            ? 'bg-emerald-600/15 text-emerald-800 dark:text-emerald-200'
                                            : 'bg-background text-muted-foreground',
                                    ].join(' ')}
                                >
                                    {topic.covered ? <CheckIcon className="size-3" aria-hidden="true" /> : <Icon className="size-3" aria-hidden="true" />}
                                    {t(`topics.${topic.code}`, { defaultValue: topic.code })}
                                </span>
                            );
                        })}
                    </div>
                </div>
            </div>
        </section>
    );
}

function TopicBadge({ topic, label }: { topic: string; label: string }) {
    const Icon = topicIcons[topic] ?? ShieldCheckIcon;

    return (
        <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-600/10 px-2.5 py-1 text-xs font-medium text-emerald-800 dark:text-emerald-200">
            <Icon className="size-3.5" aria-hidden="true" />
            {label}
        </span>
    );
}

function ChoiceMark({
    index,
    revealed,
    safe,
    selected,
}: {
    index: number;
    revealed: boolean;
    safe: boolean;
    selected: boolean;
}) {
    const icon = revealed && safe
        ? <CheckIcon className="size-3.5" />
        : revealed && selected
            ? <XIcon className="size-3.5" />
            : <span className="text-xs font-semibold">{index + 1}</span>;

    return (
        <span
            aria-hidden="true"
            className={[
                'mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full border',
                revealed && safe ? 'border-emerald-600 bg-emerald-600 text-white' : '',
                revealed && selected && !safe ? 'border-amber-600 bg-amber-600 text-white' : '',
                !revealed ? 'border-border bg-muted text-muted-foreground' : '',
            ].join(' ')}
        >
            {icon}
        </span>
    );
}

function QuizFireworks({ burst }: { burst: number }) {
    const canvasRef = useRef<HTMLCanvasElement>(null);

    useEffect(() => {
        if (burst === 0) {
            return;
        }

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        const canvas = canvasRef.current;

        if (!canvas) {
            return;
        }

        const context = canvas.getContext('2d');

        if (!context) {
            return;
        }

        const parent = canvas.parentElement;
        const width = parent?.clientWidth ?? window.innerWidth;
        const height = parent?.clientHeight ?? window.innerHeight;
        const ratio = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.floor(width * ratio);
        canvas.height = Math.floor(height * ratio);
        context.setTransform(ratio, 0, 0, ratio, 0, 0);

        const narrow = width < 640;
        const colors = ['#10B981', '#6EE7B7', '#FBBF24', '#FDE68A', '#FFFFFF', '#38BDF8'];
        const sparks: Array<{ x: number; y: number; vx: number; vy: number; life: number; color: string; size: number }> = [];

        const launch = (x: number, y: number) => {
            const count = narrow ? 28 : 46;

            for (let index = 0; index < count; index += 1) {
                const angle = (Math.PI * 2 * index) / count + Math.random() * 0.35;
                const speed = (narrow ? 1.4 : 2) + Math.random() * 2.8;
                sparks.push({
                    x,
                    y,
                    vx: Math.cos(angle) * speed,
                    vy: Math.sin(angle) * speed,
                    life: 1,
                    color: colors[index % colors.length],
                    size: 1.6 + Math.random() * 2,
                });
            }
        };

        const top = narrow ? 0.14 : 0.32;
        launch(width * 0.28, height * top);
        launch(width * 0.72, height * (narrow ? 0.1 : 0.26));
        launch(width * 0.5, height * (narrow ? 0.2 : 0.4));

        let frame = 0;
        let raf = 0;

        const tick = () => {
            frame += 1;
            context.clearRect(0, 0, width, height);

            if (frame === 16) {
                launch(width * 0.5, height * 0.2);
            }

            sparks.forEach((spark) => {
                spark.x += spark.vx;
                spark.y += spark.vy;
                spark.vy += 0.04;
                spark.vx *= 0.99;
                spark.life -= 0.014;
                context.globalAlpha = Math.max(spark.life, 0);
                context.fillStyle = spark.color;
                context.beginPath();
                context.arc(spark.x, spark.y, spark.size, 0, Math.PI * 2);
                context.fill();
            });
            context.globalAlpha = 1;

            if (sparks.some((spark) => spark.life > 0) && frame < 150) {
                raf = requestAnimationFrame(tick);
            } else {
                context.clearRect(0, 0, width, height);
            }
        };

        raf = requestAnimationFrame(tick);

        return () => cancelAnimationFrame(raf);
    }, [burst]);

    if (
        burst === 0
        || (typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches)
    ) {
        return null;
    }

    return (
        <canvas
            ref={canvasRef}
            aria-hidden="true"
            className="pointer-events-none absolute inset-0 z-30 h-full w-full"
        />
    );
}
