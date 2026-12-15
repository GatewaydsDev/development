import { findSecret } from '@/lib/aiSecretScan';
import { renderAssistantMarkdown } from '@/lib/aiAssistantMarkdown';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { ChevronLeftIcon, LoaderCircleIcon, SendIcon, ShieldCheckIcon, SparklesIcon, XIcon } from 'lucide-react';
import { FormEvent, KeyboardEvent, useEffect, useId, useRef, useState } from 'react';

type ChatMessage = {
    id: number;
    role: 'user' | 'assistant';
    content: string;
};

const MESSAGE_LIMIT = 4000;

function csrfToken(): string {
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length) ?? '',
    );
}

export default function AiAssistant() {
    const titleId = useId();
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState('');
    const [messages, setMessages] = useState<ChatMessage[]>([]);
    const [sending, setSending] = useState(false);
    const [error, setError] = useState('');
    const nextId = useRef(1);
    const scroller = useRef<HTMLDivElement>(null);
    const field = useRef<HTMLTextAreaElement>(null);
    const panel = useRef<HTMLElement>(null);

    useEffect(() => {
        return router.on('start', (event) => {
            const url = String(event.detail.visit.url);

            if (url.includes('/logout')) {
                setMessages([]);
                setDraft('');
                setOpen(false);
            }
        });
    }, []);

    useEffect(() => {
        if (!open) {
            return;
        }

        const onKey = (event: globalThis.KeyboardEvent) => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        window.addEventListener('keydown', onKey);
        field.current?.focus();

        return () => window.removeEventListener('keydown', onKey);
    }, [open]);

    useEffect(() => {
        scroller.current?.scrollTo({ top: scroller.current.scrollHeight });
    }, [messages, sending, open]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const viewport = window.visualViewport;
        const element = panel.current;

        if (!viewport || !element) {
            return;
        }

        const sync = () => {
            const keyboard = Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop);
            element.style.setProperty('--ai-keyboard-inset', `${Math.round(keyboard)}px`);
        };

        sync();
        viewport.addEventListener('resize', sync);
        viewport.addEventListener('scroll', sync);

        return () => {
            viewport.removeEventListener('resize', sync);
            viewport.removeEventListener('scroll', sync);
            element.style.removeProperty('--ai-keyboard-inset');
        };
    }, [open]);

    function resizeField() {
        const element = field.current;

        if (!element) {
            return;
        }

        const cap = window.matchMedia('(max-width: 767px)').matches ? 96 : 160;
        element.style.height = '0px';
        element.style.height = `${Math.min(element.scrollHeight, cap)}px`;
    }

    async function send() {
        const content = draft.trim();

        if (content === '' || sending) {
            return;
        }

        if (content.length > MESSAGE_LIMIT) {
            setError('Keep each message under 4,000 characters.');

            return;
        }

        if (findSecret(content)) {
            setError('Remove passwords, keys, or government identifiers before sending.');

            return;
        }

        const history = [...messages, { id: nextId.current, role: 'user' as const, content }].slice(-8);
        nextId.current += 1;
        setMessages((current) => [...current, { id: nextId.current - 1, role: 'user', content }].slice(-8));
        setDraft('');
        setError('');
        setSending(true);

        if (field.current) {
            field.current.style.height = '0px';
        }

        try {
            const response = await fetch(route('ai-assistant.chat'), {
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
                }),
            });
            const payload = (await response.json().catch(() => null)) as {
                reply?: string;
                message?: string;
                open?: { href?: string } | null;
            } | null;

            if (response.status === 422) {
                setMessages((current) => current.filter((message) => message.content !== content));
                setDraft(content);
                setError(payload?.message || 'Remove passwords, keys, or government identifiers before sending.');

                return;
            }

            if (!response.ok || !payload?.reply) {
                setError(payload?.message || 'The assistant could not answer just now.');

                return;
            }

            nextId.current += 1;
            setMessages((current) => [
                ...current,
                { id: nextId.current, role: 'assistant', content: payload.reply ?? '' },
            ]);

            const href = payload.open?.href ?? '';

            if (href.startsWith('/') && !href.startsWith('//')) {
                setOpen(false);
                router.visit(href);
            }
        } catch {
            setError('The assistant could not be reached.');
        } finally {
            setSending(false);
        }
    }

    function onKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            void send();
        }
    }

    function onSubmit(event: FormEvent) {
        event.preventDefault();
        void send();
    }

    if (!open) {
        return (
            <button
                type="button"
                className="ai-assistant-tab"
                aria-expanded={false}
                aria-label="Open AI Assistant"
                onClick={() => setOpen(true)}
            >
                <ChevronLeftIcon className="size-4 shrink-0" aria-hidden="true" />
                <SparklesIcon className="size-4 shrink-0" aria-hidden="true" />
                <span className="whitespace-nowrap text-sm font-medium">AI Assistant</span>
            </button>
        );
    }

    return (
        <section
            ref={panel}
            role="dialog"
            aria-labelledby={titleId}
            aria-expanded={true}
            tabIndex={-1}
            className="ai-assistant-panel fixed z-50 flex min-h-0 max-w-full flex-col overflow-hidden rounded-2xl border border-border bg-popover/95 shadow-[0_24px_70px_-28px_rgba(0,0,0,0.55)] backdrop-blur-md outline-none"
        >
            <header className="flex shrink-0 items-start gap-2 border-b border-border px-3 py-2.5 sm:gap-3 sm:px-4 sm:py-3">
                <div className="min-w-0 flex-1">
                    <h2 id={titleId} className="text-sm font-semibold text-foreground">
                        AI Assistant
                    </h2>
                    <p className="mt-1 inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                        <ShieldCheckIcon className="size-3" aria-hidden="true" />
                        Encrypted • Internal Only
                    </p>
                </div>
                <button
                    type="button"
                    className="shrink-0 whitespace-nowrap rounded-md px-2 py-2 text-xs text-muted-foreground hover:bg-muted hover:text-foreground"
                    onClick={() => {
                        setMessages([]);
                        setDraft('');
                        setError('');
                    }}
                >
                    Clear Chat
                </button>
                <button
                    type="button"
                    className="inline-flex size-10 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                    aria-label="Close assistant"
                    onClick={() => setOpen(false)}
                >
                    <XIcon className="size-4" />
                </button>
            </header>

            <div ref={scroller} className="min-h-0 flex-1 space-y-3 overflow-y-auto overflow-x-hidden px-3 py-3 sm:px-4" aria-live="polite">
                {messages.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Ask how to use the workspace, or ask it to draft an email from a saved template. The mailbox opens for review, and nothing is sent until you send it.
                    </p>
                ) : null}
                {messages.map((message) => (
                    <div
                        key={message.id}
                        className={cn(
                            'max-w-[90%] break-words rounded-2xl px-3 py-2 text-sm leading-6',
                            message.role === 'user'
                                ? 'ml-auto bg-emerald-700 text-white'
                                : 'mr-auto border border-border bg-muted/60 text-foreground',
                        )}
                    >
                        {message.role === 'assistant' ? renderAssistantMarkdown(message.content) : message.content}
                    </div>
                ))}
                {sending ? (
                    <div className="mr-auto inline-flex items-center gap-2 rounded-2xl border border-border bg-muted/60 px-3 py-2 text-xs text-muted-foreground">
                        <LoaderCircleIcon className="size-3 animate-spin" />
                        Assistant is writing
                    </div>
                ) : null}
            </div>

            <form onSubmit={onSubmit} className="shrink-0 border-t border-border px-3 py-2.5 sm:px-4 sm:py-3">
                {error ? <p className="mb-2 text-xs text-destructive">{error}</p> : null}
                <div className="flex items-end gap-2">
                    <textarea
                        ref={field}
                        value={draft}
                        rows={1}
                        maxLength={MESSAGE_LIMIT}
                        placeholder="Ask the assistant"
                        className="max-h-24 min-h-10 w-0 min-w-0 flex-1 resize-none rounded-xl border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring sm:max-h-40 sm:min-h-11"
                        onChange={(event) => {
                            setDraft(event.target.value);
                            resizeField();
                        }}
                        onKeyDown={onKeyDown}
                    />
                    <button
                        type="submit"
                        className="inline-flex size-11 items-center justify-center rounded-xl bg-emerald-700 text-white disabled:opacity-40"
                        disabled={sending || draft.trim() === ''}
                        aria-label="Send message"
                    >
                        <SendIcon className="size-4" />
                    </button>
                </div>
                <div className="mt-1 flex items-center justify-between gap-3 text-[11px] text-muted-foreground">
                    <span>
                        {draft.length}/{MESSAGE_LIMIT}
                    </span>
                    <span className="hidden sm:inline">Enter to send, Shift+Enter for a new line</span>
                </div>
                <p className="mt-2 text-[11px] leading-4 text-muted-foreground">
                    Internal workspace assistant. Do not paste passwords, API keys, or unredacted CUI.
                </p>
            </form>
        </section>
    );
}
