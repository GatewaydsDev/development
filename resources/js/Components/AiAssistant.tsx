import { findSecret } from '@/lib/aiSecretScan';
import { renderAssistantMarkdown } from '@/lib/aiAssistantMarkdown';
import {
    COMPOSE_SNAPSHOT_EVENT,
    insertIntoCompose,
    readComposeSnapshot,
    type ComposeSnapshot,
} from '@/lib/composeBridge';
import { router, usePage } from '@inertiajs/react';
import { ArrowUpIcon, ChevronLeftIcon, CopyIcon, Maximize2Icon, Minimize2Icon, SparklesIcon, XIcon } from 'lucide-react';
import { FormEvent, KeyboardEvent, useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

type ChatMessage = {
    id: number;
    role: 'user' | 'assistant';
    content: string;
};

const MESSAGE_LIMIT = 4000;
const ASSISTANT_STORAGE_KEY = 'gateway-ai-assistant';
const STARTER_PROMPTS = ['Check for leads', 'Check for Projects', 'Check for emails', 'Draft an introduction email', 'How do I add a user?'];
const EMAIL_PROMPTS = [
    { id: 'follow_up_quote', label: 'Follow up on quote / bid' },
    { id: 'supplier_pricing', label: 'Request supplier pricing' },
    { id: 'project_update', label: 'Send project update' },
    { id: 'polish_draft', label: 'Professional reply / polish draft' },
    { id: 'adapt_template', label: 'Adapt saved template to this situation' },
] as const;

type MailTemplateOption = {
    uuid: string;
    name: string;
    subject: string;
    body: string;
};

type GeneratedEmail = {
    subject: string;
    body: string;
};

type StoredAssistant = {
    open: boolean;
    draft: string;
    messages: ChatMessage[];
    nextId: number;
    assisting: boolean;
    wide: boolean;
};

function emptyAssistant(): StoredAssistant {
    return { open: false, draft: '', messages: [], nextId: 1, assisting: false, wide: false };
}

function readAssistant(): StoredAssistant {
    if (typeof window === 'undefined') {
        return emptyAssistant();
    }

    try {
        const raw = window.sessionStorage.getItem(ASSISTANT_STORAGE_KEY);

        if (!raw) {
            return emptyAssistant();
        }

        const parsed = JSON.parse(raw) as Partial<StoredAssistant>;
        const messages = Array.isArray(parsed.messages)
            ? parsed.messages.filter((message): message is ChatMessage => {
                return Boolean(
                    message
                    && typeof message === 'object'
                    && typeof message.id === 'number'
                    && (message.role === 'user' || message.role === 'assistant')
                    && typeof message.content === 'string',
                );
            }).slice(-8)
            : [];
        const highest = messages.reduce((max, message) => Math.max(max, message.id), 0);

        return {
            open: parsed.open === true,
            draft: typeof parsed.draft === 'string' ? parsed.draft.slice(0, MESSAGE_LIMIT) : '',
            messages,
            nextId: Math.max(highest + 1, typeof parsed.nextId === 'number' ? parsed.nextId : 1),
            assisting: parsed.assisting === true,
            wide: parsed.wide === true,
        };
    } catch {
        return emptyAssistant();
    }
}

let rememberedAssistant: StoredAssistant | null = null;
let assistantHandedOff = false;

function phoneAssistant(): boolean {
    return window.matchMedia('(max-width: 1023px)').matches;
}

function assistantState(): StoredAssistant {
    rememberedAssistant ??= readAssistant();

    return rememberedAssistant;
}

function rememberAssistant(next: StoredAssistant): void {
    rememberedAssistant = next;

    try {
        window.sessionStorage.setItem(ASSISTANT_STORAGE_KEY, JSON.stringify(next));
    } catch {
        // The open panel still survives this page visit.
    }
}

function forgetAssistant(): void {
    rememberedAssistant = emptyAssistant();

    try {
        window.sessionStorage.removeItem(ASSISTANT_STORAGE_KEY);
    } catch {
        // Signing out still closes the panel on this page.
    }
}

function onEmailPage(): boolean {
    return typeof window !== 'undefined' && /\/email\/?$/i.test(window.location.pathname);
}

function assistantPage(): string | null {
    const path = window.location.pathname;
    const uuid = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    if (new RegExp(`/(?:leads|projects)/${uuid}(?:/|$)`, 'i').test(path)) {
        return path;
    }

    if (/\/contact-directory\/email-templates\/?$/i.test(path)) {
        return path;
    }

    if (!/\/email\/?$/i.test(path)) {
        return null;
    }

    const params = new URLSearchParams(window.location.search);
    const kept = new URLSearchParams();
    const lead = params.get('lead') ?? '';
    const project = params.get('project') ?? '';
    const recipient = params.get('to') ?? '';

    if (new RegExp(`^${uuid}$`, 'i').test(lead)) {
        kept.set('lead', lead);
    }

    if (new RegExp(`^${uuid}$`, 'i').test(project)) {
        kept.set('project', project);
    }

    if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(recipient)) {
        kept.set('to', recipient);
    }

    const query = kept.toString();

    return query === '' ? null : `${path}?${query}`;
}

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
    const restored = useState(() => assistantState())[0];
    const [open, setOpen] = useState(restored.open);
    const [draft, setDraft] = useState(restored.draft);
    const [messages, setMessages] = useState<ChatMessage[]>(restored.messages);
    const [sending, setSending] = useState(false);
    const [assisting, setAssisting] = useState(restored.assisting);
    const [wide, setWide] = useState(restored.wide);
    const [error, setError] = useState('');
    const [searches, setSearches] = useState<string[]>([]);
    const [mobileNavSlot, setMobileNavSlot] = useState<HTMLElement | null>(null);
    const [composeSnapshot, setComposeSnapshot] = useState<ComposeSnapshot | null>(() => readComposeSnapshot());
    const [selectedTemplateUuid, setSelectedTemplateUuid] = useState('');
    const [generatedEmail, setGeneratedEmail] = useState<GeneratedEmail | null>(null);
    const [copied, setCopied] = useState(false);
    const page = usePage();
    const emailTemplates = Array.isArray(page.props.emailTemplates)
        ? (page.props.emailTemplates as MailTemplateOption[]).filter((template) => template && typeof template.uuid === 'string')
        : [];
    const nextId = useRef(restored.nextId);
    const scroller = useRef<HTMLDivElement>(null);
    const field = useRef<HTMLTextAreaElement>(null);
    const panel = useRef<HTMLElement>(null);

    useEffect(() => {
        setMobileNavSlot(document.getElementById('mobile-ai-nav-slot'));
    }, []);

    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();

        void fetch(route('ai-assistant.searches'), {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: controller.signal,
        })
            .then((response) => (response.ok ? response.json() : null))
            .then((body: { searches?: unknown } | null) => {
                if (Array.isArray(body?.searches)) {
                    setSearches(body.searches.filter((phrase): phrase is string => typeof phrase === 'string' && phrase.trim() !== ''));
                }
            })
            .catch(() => undefined);

        return () => controller.abort();
    }, [open]);

    useEffect(() => {
        const handedOff = assistantHandedOff && phoneAssistant();

        rememberAssistant({
            open: handedOff ? false : open,
            draft,
            messages,
            nextId: nextId.current,
            assisting: handedOff ? true : assisting,
            wide,
        });
    }, [open, draft, messages, assisting, wide]);

    useEffect(() => {
        return router.on('start', (event) => {
            const url = String(event.detail.visit.url);

            if (url.includes('/logout')) {
                assistantHandedOff = false;
                forgetAssistant();
                setMessages([]);
                setDraft('');
                setAssisting(false);
                setOpen(false);

                return;
            }

            if (!phoneAssistant()) {
                return;
            }

            const current = assistantState();

            if (!current.open) {
                return;
            }

            assistantHandedOff = true;
            rememberAssistant({ ...current, open: false, assisting: true });
            setAssisting(true);
            setOpen(false);
        });
    }, []);

    useEffect(() => {
        if (!open) {
            return;
        }

        const onKey = (event: globalThis.KeyboardEvent) => {
            if (event.key === 'Escape') {
                assistantHandedOff = false;
                setAssisting(false);
                setOpen(false);
            }
        };

        window.addEventListener('keydown', onKey);
        field.current?.focus();

        return () => window.removeEventListener('keydown', onKey);
    }, [open]);

    useEffect(() => {
        scroller.current?.scrollTo({ top: scroller.current.scrollHeight });
    }, [messages, sending, open, generatedEmail]);

    useEffect(() => {
        const sync = () => setComposeSnapshot(readComposeSnapshot());
        sync();
        window.addEventListener(COMPOSE_SNAPSHOT_EVENT, sync);

        return () => window.removeEventListener(COMPOSE_SNAPSHOT_EVENT, sync);
    }, []);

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

    async function send(preset?: string, intent?: string) {
        const content = (preset ?? draft).trim();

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
        setMessages((current) => [...current, { id: nextId.current - 1, role: 'user' as const, content }].slice(-8));
        setDraft('');
        setError('');
        setSending(true);

        if (field.current) {
            field.current.style.height = '0px';
        }

        try {
            const snapshot = readComposeSnapshot();
            const selected = emailTemplates.find((template) => template.uuid === selectedTemplateUuid)
                ?? (snapshot?.templateUuid
                    ? {
                        uuid: snapshot.templateUuid,
                        name: snapshot.templateName,
                        subject: snapshot.templateSubject,
                        body: snapshot.templateBody,
                    }
                    : null);
            const composeAssist = onEmailPage() && (intent || snapshot?.open);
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
                    context: {
                        ...(assistantPage() ? { page: assistantPage() } : {}),
                        ...(composeAssist
                            ? {
                                compose: {
                                    to: snapshot?.to ?? '',
                                    subject: snapshot?.subject ?? '',
                                    body: snapshot?.body ?? '',
                                    intent: intent ?? '',
                                },
                                template: selected
                                    ? {
                                        uuid: selected.uuid,
                                        name: selected.name,
                                        subject: selected.subject,
                                        body: selected.body,
                                    }
                                    : {},
                            }
                            : {}),
                    },
                }),
            });
            const payload = (await response.json().catch(() => null)) as {
                reply?: string;
                message?: string;
                searches?: unknown;
                open?: { href?: string } | null;
                email?: { subject?: string; body?: string } | null;
                saved?: boolean;
                template?: {
                    name?: string;
                    category?: string;
                    visibility?: string;
                    subject?: string;
                    body?: string;
                    fields?: Array<{ key?: string; label?: string }>;
                } | null;
            } | null;

            if (Array.isArray(payload?.searches)) {
                setSearches(payload.searches.filter((phrase): phrase is string => typeof phrase === 'string' && phrase.trim() !== ''));
            }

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
            const assistantId = nextId.current;
            const reply = payload.reply ?? '';
            const emailSubject = typeof payload.email?.subject === 'string' ? payload.email.subject : '';
            const emailBody = typeof payload.email?.body === 'string' ? payload.email.body : '';
            setGeneratedEmail(emailSubject !== '' && emailBody !== '' ? { subject: emailSubject, body: emailBody } : null);
            setCopied(false);
            const created = payload.template;
            if (created && typeof created.name === 'string' && typeof created.subject === 'string' && typeof created.body === 'string') {
                const detail = {
                    name: created.name,
                    category: typeof created.category === 'string' ? created.category : '',
                    visibility: typeof created.visibility === 'string' ? created.visibility : 'organization',
                    subject: created.subject,
                    body: created.body,
                    fields: Array.isArray(created.fields) ? created.fields : [],
                };

                try {
                    window.sessionStorage.setItem('gateway-email-template-draft', JSON.stringify(detail));
                } catch {
                    // The templates page can still receive the fill event on this visit.
                }

                window.dispatchEvent(new CustomEvent('gateway:fill-email-template', { detail }));

                if (payload.saved && /\/contact-directory\/email-templates\/?$/i.test(window.location.pathname)) {
                    router.reload({ only: ['templates', 'categories'] });
                }
            }

            const href = payload.open?.href ?? '';
            const reroute = href.startsWith('/') && !href.startsWith('//');
            const handoff = reroute && phoneAssistant();

            if (handoff) {
                assistantHandedOff = true;
            }

            setMessages((current) => {
                const next = [...current, { id: assistantId, role: 'assistant' as const, content: reply }].slice(-8);
                rememberAssistant({
                    open: !handoff,
                    draft: '',
                    messages: next,
                    nextId: nextId.current,
                    assisting: handoff,
                    wide,
                });

                return next;
            });

            if (handoff) {
                setAssisting(true);
                setOpen(false);
            }

            if (reroute) {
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

    function toggleAssistant() {
        assistantHandedOff = false;
        setAssisting(false);
        setOpen((value) => !value);
    }

    const assistance = assisting && !open;
    const mobileButton = mobileNavSlot
        ? createPortal(
            <button
                type="button"
                onClick={toggleAssistant}
                aria-label={open ? 'Close AI Assistant' : assistance ? 'AI assistance in progress' : 'Open AI Assistant'}
                aria-pressed={open}
                title={assistance ? 'AI assistance in progress' : 'AI'}
                className={`inline-flex h-11 items-center gap-1 rounded-md border px-2 transition focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background ${
                    open
                        ? 'border-emerald-700 bg-emerald-700 text-white'
                        : assistance
                            ? 'border-emerald-600 bg-background text-emerald-800 dark:text-emerald-200'
                            : 'border-border bg-background text-foreground hover:bg-muted'
                }`}
            >
                <SparklesIcon className="size-3.5" aria-hidden="true" />
                <span className="text-[11px] font-bold leading-none tracking-tight">AI</span>
                {assistance ? (
                    <span className="ai-assistant-live" aria-hidden="true" />
                ) : null}
                {assistance ? <span className="sr-only">AI assistance in progress</span> : null}
            </button>,
            mobileNavSlot,
        )
        : null;

    const desktopTab = open ? null : (
        <button
            type="button"
            className="ai-assistant-tab"
            aria-expanded={false}
            aria-label="Open AI Assistant"
            onClick={() => {
                assistantHandedOff = false;
                setAssisting(false);
                setOpen(true);
            }}
        >
            <ChevronLeftIcon className="size-4 shrink-0" aria-hidden="true" />
            <SparklesIcon className="size-4 shrink-0" aria-hidden="true" />
            <span className="whitespace-nowrap text-sm font-medium">AI Assistant</span>
        </button>
    );

    if (!open) {
        return (
            <>
                {mobileButton}
                {desktopTab}
            </>
        );
    }

    return (
        <>
        {mobileButton}
        <section
            ref={panel}
            role="dialog"
            aria-labelledby={titleId}
            aria-expanded={true}
            tabIndex={-1}
            className={`ai-assistant-panel fixed z-50 flex min-h-0 max-w-full flex-col overflow-hidden rounded-3xl border border-border bg-background text-foreground shadow-[0_24px_80px_-28px_rgba(0,0,0,0.55)] outline-none${wide ? ' is-wide' : ''}`}
        >
            <header className="flex shrink-0 items-center gap-2 px-3 py-2.5">
                <span className="inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                    <SparklesIcon className="size-3.5" aria-hidden="true" />
                </span>
                <h2 id={titleId} className="min-w-0 flex-1 truncate text-sm font-medium">
                    AI Assistant
                </h2>
                <button
                    type="button"
                    className="inline-flex size-8 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:bg-muted hover:text-foreground"
                    aria-label={wide ? 'Use standard assistant size' : 'Expand assistant'}
                    aria-pressed={wide}
                    onClick={() => setWide((value) => !value)}
                >
                    {wide ? <Minimize2Icon className="size-4" /> : <Maximize2Icon className="size-4" />}
                </button>
                <button
                    type="button"
                    className="shrink-0 rounded-full px-2.5 py-1.5 text-xs text-muted-foreground hover:bg-muted hover:text-foreground"
                    onClick={() => {
                        setMessages([]);
                        setDraft('');
                        setError('');
                        setGeneratedEmail(null);
                    }}
                >
                    Clear
                </button>
                <button
                    type="button"
                    className="inline-flex size-8 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:bg-muted hover:text-foreground"
                    aria-label="Close assistant"
                    onClick={() => {
                        assistantHandedOff = false;
                        setAssisting(false);
                        setOpen(false);
                    }}
                >
                    <XIcon className="size-4" />
                </button>
            </header>

            <div ref={scroller} className="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto overflow-x-hidden px-3 py-2" aria-live="polite">
                {messages.length === 0 ? (
                    <div className="flex flex-1 flex-col items-center justify-center px-3 text-center">
                        <p className="text-xl font-medium tracking-tight">How can I help?</p>
                        <p className="mt-2 max-w-[18rem] text-sm leading-5 text-muted-foreground">
                            Ask about the workspace, check the leads, projects, and unread mail that repeat, or start an email from a saved template. Nothing is sent until you send it.
                        </p>
                        <div className="mt-5 flex w-full flex-col gap-2">
                            {STARTER_PROMPTS.map((prompt) => (
                                <button
                                    key={prompt}
                                    type="button"
                                    className="rounded-full border border-border px-3 py-2 text-left text-sm text-foreground hover:bg-muted disabled:opacity-50"
                                    disabled={sending}
                                    onClick={() => void send(prompt)}
                                >
                                    {prompt}
                                </button>
                            ))}
                        </div>
                        {searches.some((phrase) => !STARTER_PROMPTS.some((prompt) => prompt.toLowerCase() === phrase.toLowerCase())) ? (
                            <div className="mt-4 flex w-full flex-col gap-2">
                                <p className="text-xs font-medium text-muted-foreground">Recent searches</p>
                                {searches
                                    .filter((phrase) => !STARTER_PROMPTS.some((prompt) => prompt.toLowerCase() === phrase.toLowerCase()))
                                    .map((phrase) => (
                                        <button
                                            key={phrase}
                                            type="button"
                                            className="rounded-full border border-border px-3 py-2 text-left text-sm text-foreground hover:bg-muted disabled:opacity-50"
                                            disabled={sending}
                                            onClick={() => void send(phrase)}
                                        >
                                            {phrase}
                                        </button>
                                    ))}
                            </div>
                        ) : null}
                    </div>
                ) : null}
                {messages.map((message) => (
                    message.role === 'user' ? (
                        <div key={message.id} className="ml-auto max-w-[85%] whitespace-pre-wrap break-words rounded-3xl bg-muted px-4 py-2.5 text-sm leading-6">
                            {message.content}
                        </div>
                    ) : (
                        <div key={message.id} className="flex items-start gap-2.5">
                            <span className="mt-0.5 inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                                <SparklesIcon className="size-3" aria-hidden="true" />
                            </span>
                            <div className="min-w-0 flex-1 break-words text-sm leading-6">
                                {renderAssistantMarkdown(message.content)}
                            </div>
                        </div>
                    )
                ))}
                {generatedEmail ? (
                    <div className="rounded-2xl border border-border bg-muted/40 px-3 py-3">
                        <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">Generated email</p>
                        <p className="mt-1 text-sm font-medium text-foreground">{generatedEmail.subject}</p>
                        <div className="mt-2 max-h-48 overflow-y-auto whitespace-pre-wrap text-sm leading-6 text-foreground">
                            {generatedEmail.body.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim()}
                        </div>
                        <div className="mt-3 flex flex-wrap gap-2">
                            <button
                                type="button"
                                className="rounded-full bg-emerald-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-800"
                                onClick={() => {
                                    const result = insertIntoCompose(generatedEmail.subject, generatedEmail.body);

                                    if (result === 'opened' && !onEmailPage()) {
                                        router.visit('/email?compose=1');
                                    }
                                }}
                            >
                                Insert into Compose
                            </button>
                            <button
                                type="button"
                                className="inline-flex items-center gap-1 rounded-full border border-border px-3 py-1.5 text-xs font-medium text-foreground hover:bg-muted"
                                onClick={() => {
                                    const text = `Subject: ${generatedEmail.subject}\n\n${generatedEmail.body.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim()}`;
                                    void navigator.clipboard.writeText(text).then(() => setCopied(true)).catch(() => setError('The draft could not be copied.'));
                                }}
                            >
                                <CopyIcon className="size-3.5" />
                                {copied ? 'Copied' : 'Copy'}
                            </button>
                        </div>
                    </div>
                ) : null}
                {sending ? (
                    <div className="flex items-center gap-2.5 text-muted-foreground" role="status">
                        <span className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-foreground text-background">
                            <SparklesIcon className="size-3" aria-hidden="true" />
                        </span>
                        <span className="ai-assistant-typing inline-flex items-center gap-1">
                            <span />
                            <span />
                            <span />
                        </span>
                    </div>
                ) : null}
            </div>

            <form onSubmit={onSubmit} className="shrink-0 px-3 pb-3 pt-1">
                {onEmailPage() ? (
                    <div className="mb-2 grid gap-2">
                        <label className="grid gap-1 text-xs text-muted-foreground">
                            Saved template
                            <select
                                value={selectedTemplateUuid || composeSnapshot?.templateUuid || ''}
                                onChange={(event) => setSelectedTemplateUuid(event.target.value)}
                                className="h-9 rounded-md border border-border bg-background px-2 text-sm text-foreground"
                            >
                                <option value="">Current draft only</option>
                                {emailTemplates.map((template) => (
                                    <option key={template.uuid} value={template.uuid}>
                                        {template.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="flex gap-2 overflow-x-auto pb-1">
                            {EMAIL_PROMPTS.map((prompt) => (
                                <button
                                    key={prompt.id}
                                    type="button"
                                    className="shrink-0 rounded-full border border-border px-3 py-1 text-left text-xs text-foreground hover:bg-muted disabled:opacity-50"
                                    disabled={sending}
                                    onClick={() => void send(prompt.label, prompt.id)}
                                >
                                    {prompt.label}
                                </button>
                            ))}
                        </div>
                    </div>
                ) : null}
                {searches.length > 0 && messages.length > 0 ? (
                    <div className="mb-2 flex gap-2 overflow-x-auto pb-1">
                        {searches.map((phrase) => (
                            <button
                                key={phrase}
                                type="button"
                                className="shrink-0 rounded-full border border-border px-3 py-1 text-left text-xs text-foreground hover:bg-muted disabled:opacity-50"
                                disabled={sending}
                                onClick={() => void send(phrase)}
                            >
                                {phrase}
                            </button>
                        ))}
                    </div>
                ) : null}
                {error ? <p className="mb-2 px-2 text-xs text-destructive">{error}</p> : null}
                <div className="relative">
                    <textarea
                        ref={field}
                        value={draft}
                        rows={1}
                        maxLength={MESSAGE_LIMIT}
                        placeholder="Ask anything"
                        className="ai-assistant-prompt max-h-24 min-h-14 w-full resize-none rounded-[1.6rem] border border-border bg-background py-3 pl-4 pr-14 pb-12 text-sm shadow-none outline-none ring-0 placeholder:text-muted-foreground focus:outline-none focus:ring-0 sm:max-h-36"
                        onChange={(event) => {
                            setDraft(event.target.value);
                            resizeField();
                        }}
                        onKeyDown={onKeyDown}
                    />
                    {draft.length > 0 ? (
                        <span className="absolute bottom-3 left-4 text-[10px] text-muted-foreground">
                            {draft.length}/{MESSAGE_LIMIT}
                        </span>
                    ) : null}
                    <button
                        type="submit"
                        className="absolute bottom-3 right-4 inline-flex size-8 items-center justify-center rounded-full bg-foreground text-background disabled:opacity-30"
                        disabled={sending || draft.trim() === ''}
                        aria-label="Send message"
                    >
                        <ArrowUpIcon className="size-4" />
                    </button>
                </div>
                <p className="mt-2 px-2 text-center text-[11px] leading-4 text-muted-foreground">
                    Enter to send. Shift+Enter for a new line. Do not paste passwords, API keys, or unredacted CUI.
                </p>
            </form>
        </section>
        </>
    );
}
