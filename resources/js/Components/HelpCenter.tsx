import { openContactForm } from '@/lib/contact';
import { findSecret } from '@/lib/aiSecretScan';
import { renderAssistantMarkdown } from '@/lib/aiAssistantMarkdown';
import { openHelpCenterEventName } from '@/lib/help';
import { router } from '@inertiajs/react';
import {
    ArrowUpIcon,
    HelpCircleIcon,
    SparklesIcon,
    XIcon,
} from 'lucide-react';
import {
    FormEvent,
    KeyboardEvent,
    MouseEvent,
    useEffect,
    useRef,
    useState,
} from 'react';
import { useTranslation } from 'react-i18next';

const helpTopics = [
    'contact',
    'services',
    'quote',
    'call',
    'secureOpenings',
    'process',
    'markets',
    'about',
    'certifications',
    'portal',
] as const;

type ChatMessage = {
    id: number;
    role: 'user' | 'assistant';
    content: string;
};

type HelpCenterProps = {
    showTrigger?: boolean;
};

const helpHashAliases: Record<string, string> = {
    '#doors': '/#doors',
    '#windows': '/#doors',
    '#window': '/#doors',
    '/#windows': '/#doors',
    '#projects': '/#projects',
    '#quote': '/#quote',
    '#contact': '/#quote',
    '#services': '/#services',
};

function normalizeHelpMarkdown(content: string): string {
    return content.replace(
        /\[([^\]\n]+)\]\(([^)\s]+)\)/g,
        (_full, label: string, href: string) => {
            const next =
                helpHashAliases[href] ??
                (href.startsWith('#') ? `/${href}` : href);

            return `[${label}](${next})`;
        },
    );
}

function homeSectionId(href: string): string | null {
    const match = href.match(/^\/#(doors|projects|services|quote)$/);

    return match?.[1] ?? null;
}

function scrollToHomeSection(section: string) {
    const go = () => {
        document.getElementById(section)?.scrollIntoView({
            behavior: 'smooth',
            block: 'start',
        });
    };

    if (window.location.pathname !== '/') {
        router.visit(`/#${section}`, {
            onFinish: () => requestAnimationFrame(go),
        });
        return;
    }

    window.history.replaceState(null, '', `/#${section}`);
    requestAnimationFrame(go);
}

function csrfToken(): string {
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length) ?? '',
    );
}

export default function HelpCenter({ showTrigger = true }: HelpCenterProps) {
    const { t, i18n } = useTranslation('common');
    const [isOpen, setIsOpen] = useState(false);
    const [question, setQuestion] = useState('');
    const [messages, setMessages] = useState<ChatMessage[]>([]);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const nextId = useRef(1);
    const listRef = useRef<HTMLDivElement>(null);
    const fieldRef = useRef<HTMLTextAreaElement>(null);

    useEffect(() => {
        const openHelp = () => setIsOpen(true);

        window.addEventListener(openHelpCenterEventName, openHelp);

        return () => window.removeEventListener(openHelpCenterEventName, openHelp);
    }, []);

    useEffect(() => {
        if (!isOpen || (messages.length === 0 && !pending)) {
            return;
        }

        listRef.current?.scrollTo({ top: listRef.current.scrollHeight });
    }, [messages, pending, isOpen]);

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        if (messages.length === 0 && !pending) {
            listRef.current?.scrollTo({ top: 0 });
        }

        fieldRef.current?.focus({ preventScroll: true });
    }, [isOpen, messages.length, pending]);

    const resizeField = () => {
        const field = fieldRef.current;

        if (!field) {
            return;
        }

        field.style.height = 'auto';
        field.style.height = `${Math.min(field.scrollHeight, 112)}px`;
    };

    const ask = async (text: string) => {
        const content = text.trim();

        if (content === '' || pending) {
            return;
        }

        if (findSecret(content)) {
            setError(t('helpCenter.secret'));
            return;
        }

        const userMessage: ChatMessage = {
            id: nextId.current++,
            role: 'user',
            content,
        };
        const history = [...messages, userMessage].slice(-6);

        setMessages(history);
        setQuestion('');
        setError('');
        setPending(true);
        requestAnimationFrame(resizeField);

        try {
            const response = await fetch(route('public-help.chat'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    messages: history.map((message) => ({
                        role: message.role,
                        content: message.content,
                    })),
                    language: i18n.language.startsWith('es') ? 'es' : 'en',
                    page: `${window.location.pathname}${window.location.search}`,
                }),
            });
            const payload = (await response.json().catch(() => null)) as {
                reply?: string;
                message?: string;
            } | null;

            if (!response.ok || !payload?.reply) {
                setError(payload?.message || t('helpCenter.unavailable'));
                return;
            }

            setMessages((current) => [
                ...current,
                {
                    id: nextId.current++,
                    role: 'assistant',
                    content: payload.reply ?? '',
                },
            ]);
        } catch {
            setError(t('helpCenter.unavailable'));
        } finally {
            setPending(false);
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        void ask(question);
    };

    const onKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            void ask(question);
        }
    };

    const empty = messages.length === 0 && !pending;

    const onAnswerClick = (event: MouseEvent<HTMLDivElement>) => {
        const anchor = (event.target as HTMLElement).closest('a');

        if (!anchor) {
            return;
        }

        const href = anchor.getAttribute('href') ?? '';
        const section = homeSectionId(href);

        if (section === 'quote' || href === '/#quote' || href.endsWith('#quote')) {
            event.preventDefault();
            event.stopPropagation();
            setIsOpen(false);
            openContactForm();
            return;
        }

        if (section) {
            event.preventDefault();
            event.stopPropagation();
            setIsOpen(false);
            scrollToHomeSection(section);
            return;
        }

        setIsOpen(false);
    };

    return (
        <>
            {showTrigger && (
                <button
                    type="button"
                    onClick={() => setIsOpen(true)}
                    className="fixed bottom-6 left-4 z-40 inline-flex items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-600 px-4 py-3 text-sm font-semibold text-white shadow-2xl shadow-emerald-950/20 transition hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-400 focus:ring-offset-2 focus:ring-offset-background"
                    aria-label={t('helpCenter.open')}
                >
                    <HelpCircleIcon className="size-5" />
                    {t('helpCenter.button')}
                </button>
            )}

            <div
                className={
                    'fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-sm transition duration-200 ' +
                    (isOpen
                        ? 'pointer-events-auto opacity-100'
                        : 'pointer-events-none opacity-0')
                }
                onClick={() => setIsOpen(false)}
                aria-hidden="true"
            />

            <aside
                className={
                    'fixed bottom-0 left-0 z-50 flex h-[min(88vh,42rem)] w-full flex-col overflow-hidden rounded-t-3xl border border-border bg-background shadow-[0_24px_80px_-28px_rgba(0,0,0,0.55)] transition duration-300 sm:bottom-6 sm:left-6 sm:h-[min(78vh,40rem)] sm:max-w-[26rem] sm:rounded-3xl ' +
                    (isOpen
                        ? 'translate-y-0 opacity-100'
                        : 'pointer-events-none translate-y-8 opacity-0')
                }
                aria-labelledby="help-center-title"
                role="dialog"
            >
                <header className="flex shrink-0 items-center gap-2 px-3 py-2.5">
                    <span className="inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                        <SparklesIcon className="size-3.5" aria-hidden="true" />
                    </span>
                    <h2
                        id="help-center-title"
                        className="min-w-0 flex-1 truncate text-sm font-medium"
                    >
                        {t('helpCenter.title')}
                    </h2>
                    {messages.length > 0 ? (
                        <button
                            type="button"
                            className="shrink-0 rounded-full px-2.5 py-1.5 text-xs text-muted-foreground hover:bg-muted hover:text-foreground"
                            onClick={() => {
                                setMessages([]);
                                setQuestion('');
                                setError('');
                            }}
                        >
                            {t('helpCenter.clear')}
                        </button>
                    ) : null}
                    <button
                        type="button"
                        onClick={() => setIsOpen(false)}
                        className="inline-flex size-8 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:bg-muted hover:text-foreground"
                        aria-label={t('helpCenter.close')}
                    >
                        <XIcon className="size-4" />
                    </button>
                </header>

                <div
                    ref={listRef}
                    className="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto overflow-x-hidden px-3 py-2"
                    aria-live="polite"
                >
                    {empty ? (
                        <div className="flex flex-1 flex-col items-center justify-start px-3 pt-4 text-center">
                            <p className="text-xl font-medium tracking-tight">
                                {t('helpCenter.title')}
                            </p>
                            <p className="mt-2 max-w-[18rem] text-sm leading-5 text-muted-foreground">
                                {t('helpCenter.description')}
                            </p>
                            <div className="mt-5 grid w-full grid-cols-1 gap-2 sm:grid-cols-2">
                                {helpTopics.map((topic) => (
                                    <button
                                        key={topic}
                                        type="button"
                                        disabled={pending}
                                        onClick={() =>
                                            void ask(
                                                t(`helpCenter.topics.${topic}.title`),
                                            )
                                        }
                                        className="rounded-2xl border border-border px-3 py-2.5 text-left text-sm leading-5 text-foreground hover:bg-muted disabled:opacity-50"
                                    >
                                        {t(`helpCenter.topics.${topic}.title`)}
                                    </button>
                                ))}
                            </div>
                        </div>
                    ) : null}

                    {messages.map((message) =>
                        message.role === 'user' ? (
                            <div
                                key={message.id}
                                className="ml-auto max-w-[85%] whitespace-pre-wrap break-words rounded-3xl bg-muted px-4 py-2.5 text-sm leading-6"
                            >
                                {message.content}
                            </div>
                        ) : (
                            <div
                                key={message.id}
                                className="flex items-start gap-2.5"
                            >
                                <span className="mt-0.5 inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                                    <SparklesIcon
                                        className="size-3"
                                        aria-hidden="true"
                                    />
                                </span>
                                <div
                                    className="min-w-0 flex-1 break-words text-sm leading-6 [&_a]:font-medium [&_a]:text-emerald-700 dark:[&_a]:text-emerald-300"
                                    onClickCapture={onAnswerClick}
                                >
                                    {renderAssistantMarkdown(
                                        normalizeHelpMarkdown(message.content),
                                    )}
                                </div>
                            </div>
                        ),
                    )}

                    {pending ? (
                        <div
                            className="flex items-center gap-2.5 text-muted-foreground"
                            role="status"
                        >
                            <span className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                                <SparklesIcon
                                    className="size-3"
                                    aria-hidden="true"
                                />
                            </span>
                            <span className="ai-assistant-typing inline-flex items-center gap-1">
                                <span />
                                <span />
                                <span />
                            </span>
                            <span className="sr-only">{t('helpCenter.thinking')}</span>
                        </div>
                    ) : null}
                </div>

                <form onSubmit={submit} className="shrink-0 px-3 pb-3 pt-1">
                    {error ? (
                        <p className="mb-2 px-2 text-xs text-destructive">{error}</p>
                    ) : null}
                    <div className="relative">
                        <textarea
                            ref={fieldRef}
                            id="help-center-question"
                            value={question}
                            rows={1}
                            maxLength={800}
                            disabled={pending}
                            placeholder={t('helpCenter.questionPlaceholder')}
                            aria-label={t('helpCenter.questionLabel')}
                            className="ai-assistant-prompt max-h-28 min-h-14 w-full resize-none rounded-[1.6rem] border border-border bg-background py-3 pl-4 pr-14 pb-12 text-sm shadow-none outline-none ring-0 placeholder:text-muted-foreground focus:outline-none focus:ring-0"
                            onChange={(event) => {
                                setQuestion(event.target.value);
                                resizeField();
                            }}
                            onKeyDown={onKeyDown}
                        />
                        <button
                            type="submit"
                            disabled={pending || question.trim() === ''}
                            className="absolute bottom-3 right-4 inline-flex size-8 items-center justify-center rounded-full bg-foreground text-background disabled:opacity-30"
                            aria-label={t('helpCenter.send')}
                        >
                            <ArrowUpIcon className="size-4" />
                        </button>
                    </div>
                    <p className="mt-2 px-2 text-center text-[11px] leading-4 text-muted-foreground">
                        {t('helpCenter.disclaimer')}
                    </p>
                    <button
                        type="button"
                        onClick={() => {
                            setIsOpen(false);
                            openContactForm();
                        }}
                        className="mt-1 w-full rounded-full px-3 py-1.5 text-center text-xs font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                    >
                        {t('helpCenter.contactButton')}
                    </button>
                </form>
            </aside>
        </>
    );
}
