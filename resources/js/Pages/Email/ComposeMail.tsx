import ComposeAiHelper from '@/Components/ComposeAiHelper';
import ComposeSavedRecipients from '@/Components/Email/ComposeSavedRecipients';
import ComposeTemplatePanel from '@/Components/Email/ComposeTemplatePanel';
import ComposeTemplatePreview, { type ComposeTemplatePreviewHandle } from '@/Components/Email/ComposeTemplatePreview';
import ComposeVariablesBar from '@/Components/Email/ComposeVariablesBar';
import InputError from '@/Components/InputError';
import EmailStationery from '@/Pages/Email/EmailStationery';
import {
    extractTemplateTokens,
    fillTemplateTokens,
    highlightUnfilledTokens,
    knownNamesInBody,
    removeTemplateToken,
    replaceTemplateValues,
    restoreTemplateTokens,
    unfilledTemplateTokens,
} from '@/lib/composeTemplateTokens';
import {
    applyLayout,
    buildLayout,
    emptyStationery,
    hasTemplateLayout,
    layoutForTemplate,
    placeReplySignature,
    signatureHtml,
    withoutStationery,
    type MailLayoutId,
    type MailStationeryData,
} from '@/Pages/Email/mailLayouts';
import { Button } from '@/Components/ui/button';
import { INSERT_COMPOSE_EVENT, draftHtml, publishComposeSnapshot, type ComposeInsert } from '@/lib/composeBridge';
import { requestValidationScroll } from '@/lib/scrollToValidationError';
import { router, useForm } from '@inertiajs/react';
import { Extension } from '@tiptap/core';
import Color from '@tiptap/extension-color';
import Highlight from '@tiptap/extension-highlight';
import LinkExtension from '@tiptap/extension-link';
import Placeholder from '@tiptap/extension-placeholder';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import TextAlign from '@tiptap/extension-text-align';
import TextStyle from '@tiptap/extension-text-style';
import Underline from '@tiptap/extension-underline';
import { Editor, EditorContent, useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import {
    AlignCenterIcon,
    AlignJustifyIcon,
    AlignLeftIcon,
    AlignRightIcon,
    BoldIcon,
    CalendarDaysIcon,
    ClockIcon,
    HighlighterIcon,
    ImageIcon,
    ListIndentDecreaseIcon,
    ListIndentIncreaseIcon,
    ItalicIcon,
    LinkIcon,
    ListIcon,
    ListOrderedIcon,
    MinusIcon,
    PaperclipIcon,
    QuoteIcon,
    Redo2Icon,
    SaveIcon,
    BookmarkPlusIcon,
    RemoveFormattingIcon,
    SendIcon,
    SparklesIcon,
    Settings2Icon,
    StrikethroughIcon,
    SubscriptIcon,
    SuperscriptIcon,
    TypeIcon,
    UnderlineIcon,
    Undo2Icon,
    XIcon,
} from 'lucide-react';
import { DragEvent as ReactDragEvent, FormEvent, KeyboardEvent, ReactNode, useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

export type SavedRecipient = {
    id: number;
    name: string | null;
    email: string;
};

export type ComposeDraft = {
    id?: string;
    saved?: boolean;
    templateUuid?: string;
    to: string;
    cc: string;
    bcc: string;
    subject: string;
    body: string;
};

export type MailTemplateOption = {
    uuid: string;
    name: string;
    category: string;
    subject: string;
    body: string;
    unresolved: string[];
    source_subject?: string;
    source_body?: string;
};

type ComposeMailProps = {
    emailTemplates?: MailTemplateOption[];
    mailbox: string;
    recipients: SavedRecipient[];
    draft?: ComposeDraft;
    stationery?: MailStationeryData;
    templateValues?: Record<string, string>;
    onDiscard: () => void;
};

const templateSource = (template: MailTemplateOption) => {
    const source = {
        subject: template.source_subject?.trim() ? template.source_subject : template.subject,
        body: template.source_body?.trim() ? template.source_body : template.body,
    };

    if (hasTemplateLayout(source.body) || !hasTemplateLayout(template.body)) {
        return source;
    }

    return {
        subject: source.subject,
        body: template.body,
    };
};

type AddressFieldName = 'to' | 'cc' | 'bcc';

const splitAddresses = (value: string) =>
    value
        .split(/[;,]+/)
        .map((part) => part.trim())
        .filter((part) => part !== '');

const joinAddresses = (addresses: string[]) => addresses.join(', ');

const attachmentKey = (file: File) => file.name.trim().toLowerCase();

const uniqueAttachments = (files: File[]) => {
    const seen = new Set<string>();
    const next: File[] = [];

    for (const file of files) {
        const key = attachmentKey(file);

        if (key === '' || seen.has(key)) {
            continue;
        }

        seen.add(key);
        next.push(file);

        if (next.length === 5) {
            break;
        }
    }

    return next;
};

const isImageFile = (file: File) =>
    file.type.startsWith('image/') || /\.(avif|bmp|gif|heic|heif|jpe?g|png|svg|webp)$/i.test(file.name);

const isVectorImage = (file: File) => file.type === 'image/svg+xml' || /\.svg$/i.test(file.name);

const EMAIL_IMAGE_TARGET_BYTES = 220_000;

const canvasJpeg = (canvas: HTMLCanvasElement, quality: number) =>
    new Promise<Blob | null>((resolve) => {
        canvas.toBlob((blob) => resolve(blob), 'image/jpeg', quality);
    });

const shrinkEmailImage = async (file: File): Promise<File> => {
    if (!isImageFile(file) || isVectorImage(file)) {
        return file;
    }

    let bitmap: ImageBitmap;

    try {
        bitmap = await createImageBitmap(file);
    } catch {
        return file;
    }

    const paint = (longestEdge: number) => {
        const scale = Math.min(1, longestEdge / Math.max(bitmap.width, bitmap.height, 1));
        const width = Math.max(1, Math.round(bitmap.width * scale));
        const height = Math.max(1, Math.round(bitmap.height * scale));
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const context = canvas.getContext('2d');

        if (!context) {
            return null;
        }

        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, width, height);
        context.drawImage(bitmap, 0, 0, width, height);

        return canvas;
    };

    let smallest: Blob | null = null;

    for (const edge of [1280, 960, 720, 480]) {
        const canvas = paint(edge);

        if (!canvas) {
            break;
        }

        for (let quality = 0.72; quality >= 0.42; quality = Math.round((quality - 0.1) * 100) / 100) {
            const blob = await canvasJpeg(canvas, quality);

            if (!blob) {
                continue;
            }

            if (!smallest || blob.size < smallest.size) {
                smallest = blob;
            }

            if (blob.size <= EMAIL_IMAGE_TARGET_BYTES) {
                break;
            }
        }

        if (smallest && smallest.size <= EMAIL_IMAGE_TARGET_BYTES) {
            break;
        }
    }

    bitmap.close();

    if (!smallest || smallest.size >= file.size) {
        return file;
    }

    const base = file.name.replace(/\.[^.]+$/, '') || 'picture';

    return new File([smallest], `${base}.jpg`, {
        type: 'image/jpeg',
        lastModified: file.lastModified,
    });
};

const droppedFiles = (transfer: DataTransfer | null) => Array.from(transfer?.files ?? []);

const carriesFiles = (transfer: DataTransfer | null) =>
    droppedFiles(transfer).length > 0 || Array.from(transfer?.types ?? []).includes('Files');

const formatFileSize = (bytes: number) => {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
};

const isEmail = (value: string) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);

const MAIL_DOMAINS = [
    'gmail.com',
    'hotmail.com',
    'outlook.com',
    'yahoo.com',
    'icloud.com',
    'live.com',
    'aol.com',
    'msn.com',
    'gateway-ds.com',
];

function domainCompletions(entry: string, taken: string[]): string[] {
    const raw = entry.trim().replace(/[,\s]+$/, '');

    if (raw === '' || /[\s,]/.test(raw)) {
        return [];
    }

    const at = raw.indexOf('@');
    const local = at === -1 ? raw : raw.slice(0, at);
    const domainPrefix = at === -1 ? '' : raw.slice(at + 1).toLowerCase();

    if (local === '' || !/^[A-Za-z0-9._%+-]+$/.test(local)) {
        return [];
    }

    const takenSet = new Set(taken.map((address) => address.toLowerCase()));

    return MAIL_DOMAINS.filter((domain) => domain.startsWith(domainPrefix))
        .map((domain) => `${local.toLowerCase()}@${domain}`)
        .filter((email) => email !== raw.toLowerCase() && !takenSet.has(email));
}

const FONT_FAMILIES = [
    { label: 'Calibri', value: 'Calibri, Candara, sans-serif' },
    { label: 'Arial', value: 'Arial, Helvetica, sans-serif' },
    { label: 'Century Gothic', value: '"Century Gothic", CenturyGothic, AppleGothic, sans-serif' },
    { label: 'Garamond', value: 'Garamond, "Times New Roman", serif' },
    { label: 'Times New Roman', value: '"Times New Roman", Times, serif' },
    { label: 'Georgia', value: 'Georgia, serif' },
    { label: 'Trebuchet MS', value: '"Trebuchet MS", Helvetica, sans-serif' },
    { label: 'Verdana', value: 'Verdana, Geneva, sans-serif' },
    { label: 'Tahoma', value: 'Tahoma, Geneva, sans-serif' },
    { label: 'Courier New', value: '"Courier New", Courier, monospace' },
];

const FONT_SIZES = [8, 9, 10, 11, 12, 14, 16, 18, 20, 22, 24, 28, 32, 36, 40, 48, 56, 64, 72];

const TEXT_COLORS = ['#111827', '#dc2626', '#c2410c', '#a16207', '#047857', '#1d4ed8', '#6d28d9', '#6b7280'];

const HIGHLIGHT_COLORS = ['#fef08a', '#bbf7d0', '#bae6fd', '#fecdd3', '#fed7aa'];

const MailTextStyle = Extension.create({
    name: 'mailTextStyle',

    addGlobalAttributes() {
        return [
            {
                types: ['textStyle'],
                attributes: {
                    fontSize: {
                        default: null,
                        parseHTML: (element) => element.style.fontSize || null,
                        renderHTML: (attributes) =>
                            attributes.fontSize ? { style: `font-size: ${attributes.fontSize}` } : {},
                    },
                    fontFamily: {
                        default: null,
                        parseHTML: (element) => element.style.fontFamily || null,
                        renderHTML: (attributes) =>
                            attributes.fontFamily ? { style: `font-family: ${attributes.fontFamily}` } : {},
                    },
                },
            },
            {
                types: ['paragraph'],
                attributes: {
                    indent: {
                        default: 0,
                        parseHTML: (element) => Number(element.getAttribute('data-indent') || 0),
                        renderHTML: (attributes) => {
                            const indent = Number(attributes.indent || 0);

                            if (!indent) {
                                return {};
                            }

                            return {
                                'data-indent': indent,
                                style: `margin-left: ${indent * 24}px`,
                            };
                        },
                    },
                },
            },
        ];
    },
});

function useEditorTick(editor: Editor | null) {
    const [, setTick] = useState(0);

    useEffect(() => {
        if (!editor) {
            return;
        }

        const update = () => setTick((value) => value + 1);
        editor.on('transaction', update);

        return () => {
            editor.off('transaction', update);
        };
    }, [editor]);
}

function AddressField({
    id,
    label,
    value,
    error,
    suggestions,
    onChange,
    onFocusField,
}: {
    id: string;
    label: string;
    value: string;
    error?: string;
    suggestions: SavedRecipient[];
    onChange: (value: string) => void;
    onFocusField: () => void;
}) {
    const { t } = useTranslation('mail');
    const [entry, setEntry] = useState('');
    const [open, setOpen] = useState(false);
    const [highlight, setHighlight] = useState(0);
    const addresses = splitAddresses(value);
    const query = entry.trim().toLowerCase();
    const savedMatches = suggestions.filter((recipient) => {
        if (query === '') {
            return false;
        }

        return (
            recipient.email.toLowerCase().includes(query) ||
            (recipient.name ?? '').toLowerCase().includes(query)
        );
    });
    const completions = domainCompletions(entry, [
        ...addresses,
        ...savedMatches.map((recipient) => recipient.email),
    ]);
    const optionCount = savedMatches.length + completions.length;

    const commit = (nextEntry = entry) => {
        const email = nextEntry.trim().replace(/,$/, '');

        if (email === '') {
            return;
        }

        if (!addresses.some((address) => address.toLowerCase() === email.toLowerCase())) {
            onChange(joinAddresses([...addresses, email]));
        }

        setEntry('');
        setOpen(false);
    };

    const remove = (email: string) => {
        onChange(joinAddresses(addresses.filter((address) => address !== email)));
    };

    const acceptHighlighted = () => {
        const saved = savedMatches[highlight];

        if (saved) {
            commit(saved.email);

            return;
        }

        const completion = completions[highlight - savedMatches.length];

        if (completion) {
            commit(completion);
        }
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (open && optionCount > 0 && event.key === 'ArrowDown') {
            event.preventDefault();
            setHighlight((index) => (index + 1) % optionCount);

            return;
        }

        if (open && optionCount > 0 && event.key === 'ArrowUp') {
            event.preventDefault();
            setHighlight((index) => (index - 1 + optionCount) % optionCount);

            return;
        }

        if (event.key === 'Escape') {
            setOpen(false);

            return;
        }

        if (event.key === 'Enter' || event.key === ',' || event.key === 'Tab') {
            if (entry.trim() === '') {
                return;
            }

            event.preventDefault();

            if (open && optionCount > 0) {
                acceptHighlighted();

                return;
            }

            commit();
        }

        if (event.key === 'Backspace' && entry === '' && addresses.length > 0) {
            remove(addresses[addresses.length - 1]);
        }
    };

    return (
        <label className="grid grid-cols-[4.5rem_minmax(0,1fr)] items-start gap-2 border-b border-border py-2 text-sm">
            <span className="pt-1.5 text-muted-foreground">{label}</span>
            <span className={`relative grid gap-1 ${error ? 'validation-invalid rounded-md px-2' : ''}`}>
                <span className="flex min-h-9 flex-wrap items-center gap-1">
                    {addresses.map((address) => (
                        <span
                            key={address}
                            className="inline-flex max-w-full items-center gap-1 break-all rounded-full border border-border bg-muted px-2 py-0.5 text-xs text-foreground"
                        >
                            {address}
                            <button
                                type="button"
                                className="inline-flex size-8 items-center justify-center text-muted-foreground touch-manipulation hover:text-foreground"
                                aria-label={`${t('removeRecipient')} ${address}`}
                                onClick={() => remove(address)}
                            >
                                <XIcon className="size-3" />
                            </button>
                        </span>
                    ))}
                    <input
                        id={id}
                        aria-invalid={Boolean(error)}
                        value={entry}
                        onChange={(event) => {
                            setEntry(event.target.value);
                            setHighlight(0);
                            setOpen(true);
                        }}
                        onFocus={() => {
                            onFocusField();
                            setOpen(true);
                        }}
                        onBlur={() => {
                            window.setTimeout(() => {
                                commit();
                                setOpen(false);
                            }, 150);
                        }}
                        onKeyDown={onKeyDown}
                        inputMode="email"
                        autoCapitalize="none"
                        autoCorrect="off"
                        enterKeyHint="done"
                        className="h-11 min-w-0 flex-1 bg-transparent text-base text-foreground outline-none sm:min-w-40 md:text-sm"
                    />
                </span>
                {open && optionCount > 0 ? (
                    <span
                        role="listbox"
                        aria-label={t('addressSuggestions')}
                        className="absolute top-full z-20 mt-1 grid max-h-[min(32rem,70dvh)] w-full overflow-y-auto rounded-md border border-border bg-background shadow-sm"
                    >
                        {savedMatches.map((recipient, index) => (
                            <button
                                key={recipient.id}
                                type="button"
                                role="option"
                                aria-selected={highlight === index}
                                className={`min-h-11 px-3 py-2 text-left text-sm touch-manipulation hover:bg-muted ${highlight === index ? 'bg-muted' : ''}`}
                                onMouseEnter={() => setHighlight(index)}
                                onPointerDown={(event) => {
                                    event.preventDefault();
                                    commit(recipient.email);
                                }}
                            >
                                <span className="block text-foreground">
                                    {recipient.name || recipient.email}
                                </span>
                                {recipient.name ? (
                                    <span className="block text-xs text-muted-foreground">
                                        {recipient.email}
                                    </span>
                                ) : null}
                            </button>
                        ))}
                        {completions.map((email, index) => {
                            const optionIndex = savedMatches.length + index;

                            return (
                                <button
                                    key={email}
                                    type="button"
                                    role="option"
                                    aria-selected={highlight === optionIndex}
                                    className={`min-h-11 px-3 py-2 text-left text-sm touch-manipulation hover:bg-muted ${highlight === optionIndex ? 'bg-muted' : ''}`}
                                    onMouseEnter={() => setHighlight(optionIndex)}
                                    onPointerDown={(event) => {
                                        event.preventDefault();
                                        commit(email);
                                    }}
                                >
                                    {email}
                                </button>
                            );
                        })}
                    </span>
                ) : null}
                <InputError fieldId={id} message={error} />
            </span>
        </label>
    );
}

function ToolButton({
    label,
    pressed,
    onClick,
    children,
}: {
    label: string;
    pressed?: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            aria-label={label}
            aria-pressed={pressed}
            title={label}
            onMouseDown={(event) => event.preventDefault()}
            onClick={onClick}
            className={`inline-flex size-11 shrink-0 touch-manipulation items-center justify-center rounded-md text-foreground hover:bg-muted lg:size-8 ${pressed ? 'bg-muted' : ''}`}
        >
            {children}
        </button>
    );
}

function ToolDivider() {
    return <span className="mx-1 h-6 w-px shrink-0 bg-border" aria-hidden="true" />;
}

function Swatches({
    label,
    colors,
    onPick,
    children,
}: {
    label: string;
    colors: string[];
    onPick: (color: string | null) => void;
    children: ReactNode;
}) {
    const [open, setOpen] = useState(false);

    return (
        <span className="relative">
            <ToolButton label={label} pressed={open} onClick={() => setOpen((value) => !value)}>
                {children}
            </ToolButton>
            {open ? (
                <span className="absolute start-0 top-full z-30 mt-1 grid w-40 grid-cols-4 gap-1 rounded-md border border-border bg-background p-2 shadow-md">
                    {colors.map((color) => (
                        <button
                            key={color}
                            type="button"
                            aria-label={color}
                            className="size-8 rounded-sm border border-border touch-manipulation"
                            style={{ backgroundColor: color }}
                            onClick={() => {
                                onPick(color);
                                setOpen(false);
                            }}
                        />
                    ))}
                    <button
                        type="button"
                        className="col-span-4 min-h-8 rounded-sm border border-border px-2 text-xs text-muted-foreground touch-manipulation hover:bg-muted"
                        onClick={() => {
                            onPick(null);
                            setOpen(false);
                        }}
                    >
                        <XIcon className="me-1 inline size-3" />
                        {label}
                    </button>
                </span>
            ) : null}
        </span>
    );
}

export default function ComposeMail({
    mailbox,
    recipients,
    draft,
    stationery = emptyStationery,
    emailTemplates = [],
    templateValues = {},
    onDiscard,
}: ComposeMailProps) {
    const { t } = useTranslation('mail');
    const fileRef = useRef<HTMLInputElement>(null);
    const previewRef = useRef<ComposeTemplatePreviewHandle>(null);
    const openedTemplate = emailTemplates.find((template) => template.uuid === draft?.templateUuid);
    const openedSource = openedTemplate ? templateSource(openedTemplate) : null;
    const openedFilledBody = openedSource ? fillTemplateTokens(openedSource.body, templateValues) : '';
    const openedLayout = openedTemplate ? layoutForTemplate({ ...openedTemplate, body: openedFilledBody || openedTemplate.body }) : null;
    const openedDocument = openedTemplate
        ? (hasTemplateLayout(openedFilledBody || openedTemplate.body)
            ? (openedFilledBody || openedTemplate.body)
            : buildLayout(openedLayout ?? 'letter', stationery, openedFilledBody || openedTemplate.body))
        : draft?.body && hasTemplateLayout(draft.body)
          ? draft.body
          : null;
    const initialBody = openedDocument
        ? openedDocument
        : openedTemplate && openedLayout
          ? buildLayout(openedLayout, stationery, openedFilledBody || openedTemplate.body)
          : draft?.saved
            ? (draft.body ?? '')
            : draft
              ? placeReplySignature(draft.body ?? '', signatureHtml(stationery, 'reply'))
              : buildLayout('letter', stationery);
    const layoutLock = useRef(openedDocument);
    const [templatePreview, setTemplatePreview] = useState<string | null>(openedDocument);
    const [showCc, setShowCc] = useState(Boolean(draft?.cc));
    const [selectedLayout, setSelectedLayout] = useState<MailLayoutId | null>(openedLayout ?? (draft ? null : 'letter'));
    const [composeStationery, setComposeStationery] = useState(stationery);
    const [includeHeader, setIncludeHeader] = useState(stationery.header.trim() !== '');
    const [selectedSignatureId, setSelectedSignatureId] = useState<string | null>(
        stationery.newSignatureId ?? stationery.signatures[0]?.id ?? null,
    );
    const [includeFooter, setIncludeFooter] = useState(stationery.footer.trim() !== '');
    const stationerySnapshot = useRef(stationery);
    const layoutSnapshot = useRef(initialBody);
    const sourceSubject = useRef(openedSource?.subject ?? draft?.subject ?? '');
    const sourceBody = useRef(openedSource?.body ?? '');
    const [stationeryOpen, setStationeryOpen] = useState(false);
    const [showBcc, setShowBcc] = useState(Boolean(draft?.bcc));
    const [activeField, setActiveField] = useState<AddressFieldName>('to');
    const [recipientName, setRecipientName] = useState('');
    const [linkOpen, setLinkOpen] = useState(false);
    const [linkUrl, setLinkUrl] = useState('');
    const [pickedTemplateUuid, setPickedTemplateUuid] = useState(draft?.templateUuid ?? '');
    const [templatesOpen, setTemplatesOpen] = useState(true);
    const [aiOpen, setAiOpen] = useState(false);
    const [variableValues, setVariableValues] = useState<Record<string, string>>(templateValues);
    const [dismissedTokens, setDismissedTokens] = useState<string[]>([]);
    const [saveTemplateOpen, setSaveTemplateOpen] = useState(false);
    const [templateName, setTemplateName] = useState('');
    const [templateCategory, setTemplateCategory] = useState('mailbox');
    const [savingTemplate, setSavingTemplate] = useState(false);
    const [attachedFiles, setAttachedFiles] = useState<File[]>([]);
    const [shrinkingImages, setShrinkingImages] = useState(false);
    const attachedFilesRef = useRef<File[]>([]);
    const attachmentQueue = useRef(Promise.resolve());
    const shrinkCount = useRef(0);
    const addDroppedFilesRef = useRef<(files: File[]) => void>(() => {});
    const form = useForm({
        to: draft?.to ?? '',
        cc: draft?.cc ?? '',
        bcc: draft?.bcc ?? '',
        subject: openedSource ? fillTemplateTokens(openedSource.subject, templateValues) : (draft?.subject ?? ''),
        body: initialBody,
        importance: 'normal' as 'low' | 'normal' | 'high',
        save_recipients: true,
        draft_id: draft?.saved ? (draft.id ?? '') : '',
        attachments: [] as File[],
    });

    const editor = useEditor({
        extensions: [
            StarterKit.configure({ heading: { levels: [1, 2, 3, 4] } }),
            TextStyle,
            MailTextStyle,
            Color,
            Highlight.configure({ multicolor: true }),
            TextAlign.configure({ types: ['paragraph'] }),
            Underline,
            Subscript,
            Superscript,
            LinkExtension.configure({ openOnClick: false }),
            Placeholder.configure({ placeholder: t('writeMessage') }),
        ],
        content: openedDocument ? '<p></p>' : initialBody,
        immediatelyRender: false,
        editorProps: {
            attributes: {
                class: 'min-h-52 px-3 py-3 font-[Calibri,Arial,sans-serif] text-base text-foreground outline-none md:min-h-72 md:text-sm [&_h1]:my-3 [&_h1]:text-2xl [&_h1]:font-bold [&_h2]:my-2 [&_h2]:text-xl [&_h2]:font-semibold [&_h3]:my-2 [&_h3]:text-lg [&_h3]:font-semibold [&_h4]:my-2 [&_h4]:text-base [&_h4]:font-semibold [&_blockquote]:mt-4 [&_blockquote]:border-l-4 [&_blockquote]:border-slate-400 [&_blockquote]:pl-3 [&_blockquote]:text-muted-foreground dark:[&_blockquote]:border-slate-300 [&_code]:rounded [&_code]:bg-muted [&_code]:px-1 [&_pre]:my-3 [&_pre]:overflow-x-auto [&_pre]:rounded-md [&_pre]:bg-slate-900 [&_pre]:p-3 [&_pre]:text-slate-100 [&_hr]:my-8 [&_hr]:h-1 [&_hr]:border-0 [&_hr]:bg-slate-700 dark:[&_hr]:bg-slate-200',
            },
            handleDOMEvents: {
                dragover: (_view, event) => {
                    if (!carriesFiles(event.dataTransfer)) {
                        return false;
                    }

                    event.preventDefault();

                    return true;
                },
                drop: (_view, event) => {
                    const files = droppedFiles(event.dataTransfer);

                    if (files.length === 0) {
                        return false;
                    }

                    event.preventDefault();
                    event.stopPropagation();
                    addDroppedFilesRef.current(files);

                    return true;
                },
            },
        },
        onUpdate: ({ editor: current }) => {
            if (layoutLock.current) {
                return;
            }

            form.setData('body', current.getHTML());
        },
    });
    useEditorTick(editor);

    const selectedStationery = (
        base = composeStationery,
        header = includeHeader,
        signatureId = selectedSignatureId,
        footer = includeFooter,
    ): MailStationeryData => ({
        ...base,
        header: header ? base.header : '',
        footer: footer ? base.footer : '',
        signatures: signatureId ? base.signatures : [],
        newSignatureId: signatureId,
    });

    const templateCanvas = (body: string, layout: MailLayoutId = selectedLayout ?? 'letter') =>
        hasTemplateLayout(body) ? body : buildLayout(layout, selectedStationery(), body);

    const showTemplatePreview = (html: string, subject?: string) => {
        layoutLock.current = html;
        setTemplatePreview(html);
        form.setData((data) => ({
            ...data,
            subject: subject ?? data.subject,
            body: html,
        }));
    };

    const applySections = ({
        base = composeStationery,
        header = includeHeader,
        signatureId = selectedSignatureId,
        footer = includeFooter,
        saveBase = false,
    }: {
        base?: MailStationeryData;
        header?: boolean;
        signatureId?: string | null;
        footer?: boolean;
        saveBase?: boolean;
    } = {}) => {
        if (saveBase) {
            setComposeStationery(base);
        }

        setIncludeHeader(header);
        setSelectedSignatureId(signatureId);
        setIncludeFooter(footer);

        if (templatePreview) {
            if (sourceBody.current.trim() !== '' && !hasTemplateLayout(sourceBody.current)) {
                const html = buildLayout(
                    selectedLayout ?? 'letter',
                    selectedStationery(base, header, signatureId, footer),
                    fillTemplateTokens(sourceBody.current, variableValues),
                );
                showTemplatePreview(html);
            }

            return;
        }

        if (draft || !selectedLayout) {
            return;
        }

        const current = editor?.getHTML() ?? '';
        const html = applyLayout(
            selectedLayout,
            selectedStationery(base, header, signatureId, footer),
            current,
            layoutSnapshot.current,
        );
        editor?.commands.setContent(html);
        const normalized = editor?.getHTML() ?? html;
        layoutSnapshot.current = normalized;
        form.setData('body', normalized);
    };

    useEffect(() => {
        if (stationerySnapshot.current === stationery) {
            return;
        }

        stationerySnapshot.current = stationery;
        const nextSignature = selectedSignatureId
            ? stationery.signatures.find((signature) => signature.id === selectedSignatureId)?.id
                ?? stationery.newSignatureId
                ?? stationery.signatures[0]?.id
                ?? null
            : composeStationery.signatures.length === 0
              ? stationery.newSignatureId ?? stationery.signatures[0]?.id ?? null
              : null;
        applySections({
            base: stationery,
            header: composeStationery.header.trim() === '' ? stationery.header.trim() !== '' : includeHeader,
            signatureId: nextSignature,
            footer: composeStationery.footer.trim() === '' ? stationery.footer.trim() !== '' : includeFooter,
            saveBase: true,
        });
        // Applying newly saved stationery must preserve the writing already in the editor.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [stationery]);

    const addSavedRecipient = (email: string) => {
        const current = splitAddresses(form.data[activeField]);

        if (current.some((address) => address.toLowerCase() === email.toLowerCase())) {
            return;
        }

        form.setData(activeField, joinAddresses([...current, email]));

        if (activeField === 'cc') {
            setShowCc(true);
        }

        if (activeField === 'bcc') {
            setShowBcc(true);
        }
    };

    const saveCurrentRecipient = () => {
        const addresses = splitAddresses(form.data[activeField]);
        const email = addresses[addresses.length - 1];

        if (!email || !isEmail(email)) {
            return;
        }

        router.post(
            route('mailbox.recipients.store'),
            { email, name: recipientName },
            { preserveScroll: true, preserveState: true },
        );
        setRecipientName('');
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        const body = templatePreview ?? editor?.getHTML() ?? '';

        if ((!editor && !templatePreview) || shrinkingImages) {
            return;
        }

        if ([...composedMessageText(body)].length < 8) {
            form.setError('body', t('messageRequired'));
            requestValidationScroll();

            return;
        }

        const leftover = unfilledTemplateTokens(body, form.data.subject, dismissedTokens);

        if (leftover.length > 0) {
            const highlighted = highlightUnfilledTokens(body);

            if (templatePreview) {
                showTemplatePreview(highlighted);
            } else {
                editor?.commands.setContent(highlighted);
            }

            form.setError('body', t('composeHighlightUnfilled', { count: leftover.length }));
            requestValidationScroll();

            return;
        }

        form.transform((data) => ({
            ...data,
            body,
            save_recipients: data.save_recipients ? 1 : 0,
            attachments: attachedFiles.length > 0 ? attachedFiles : undefined,
        }));
        form.post(route('mailbox.send'), {
            preserveScroll: true,
            forceFormData: true,
            onError: () => requestValidationScroll(),
            onSuccess: () => onDiscard(),
        });
    };

    const saveDraft = () => {
        const body = templatePreview ?? editor?.getHTML() ?? '';

        if ((!editor && !templatePreview) || form.processing || shrinkingImages) {
            return;
        }

        form.transform((data) => ({
            ...data,
            body,
            draft_id: data.draft_id || undefined,
            attachments: attachedFiles.length > 0 ? attachedFiles : undefined,
        }));
        form.post(route('mailbox.drafts.store'), {
            preserveScroll: true,
            forceFormData: true,
        });
    };

    const updateAttachments = (next: File[]) => {
        const files = uniqueAttachments(next);
        attachedFilesRef.current = files;
        setAttachedFiles(files);
        form.setData('attachments', files);
    };

    const addAttachmentFiles = (incoming: File[]) => {
        if (incoming.length === 0) {
            return;
        }

        shrinkCount.current += 1;
        setShrinkingImages(true);
        attachmentQueue.current = attachmentQueue.current
            .then(async () => {
                const prepared = await Promise.all(incoming.map((file) => shrinkEmailImage(file)));
                const taken = new Set(attachedFilesRef.current.map((file) => attachmentKey(file)));
                const named = prepared.map((file) => {
                    const key = attachmentKey(file);

                    if (key === '' || !taken.has(key)) {
                        if (key !== '') {
                            taken.add(key);
                        }

                        return file;
                    }

                    const base = file.name.replace(/\.[^.]+$/, '') || 'picture';
                    const extension = file.name.match(/\.[^.]+$/)?.[0] ?? '';
                    let count = 2;
                    let name = `${base}-${count}${extension}`;

                    while (taken.has(name.toLowerCase())) {
                        count += 1;
                        name = `${base}-${count}${extension}`;
                    }

                    taken.add(name.toLowerCase());

                    return new File([file], name, { type: file.type, lastModified: file.lastModified });
                });

                updateAttachments([...attachedFilesRef.current, ...named]);
            })
            .finally(() => {
                shrinkCount.current = Math.max(0, shrinkCount.current - 1);

                if (shrinkCount.current === 0) {
                    setShrinkingImages(false);
                }
            });
    };

    addDroppedFilesRef.current = addAttachmentFiles;

    const acceptDroppedFiles = (event: ReactDragEvent) => {
        if (!carriesFiles(event.dataTransfer)) {
            return;
        }

        event.preventDefault();
    };

    const attachDroppedFiles = (event: ReactDragEvent) => {
        const files = droppedFiles(event.dataTransfer);

        if (files.length === 0 || event.defaultPrevented) {
            return;
        }

        event.preventDefault();
        addDroppedFilesRef.current(files);
    };

    const runPreviewCommand = (command: string, value?: string) => {
        previewRef.current?.command(command, value);
    };

    const changeFontSize = (delta: number) => {
        if (templatePreview) {
            runPreviewCommand('fontSize', delta > 0 ? '4' : '2');
            return;
        }

        if (!editor) {
            return;
        }

        const style = editor.getAttributes('textStyle');
        const current = Number.parseFloat(String(style.fontSize || '16')) || 16;
        const next = Math.min(72, Math.max(8, current + delta));
        editor.chain().focus().setMark('textStyle', { ...style, fontSize: `${next}px` }).run();
    };

    const openLink = () => {
        const previous = editor?.getAttributes('link').href as string | undefined;
        setLinkUrl(previous ?? 'https://');
        setLinkOpen(true);
    };

    const applyFilledTemplate = (template: MailTemplateOption, mode: 'replace' | 'append') => {
        const source = templateSource(template);
        const filledSubject = fillTemplateTokens(source.subject, variableValues);
        const filledBody = fillTemplateTokens(source.body, variableValues);
        sourceSubject.current = source.subject;
        sourceBody.current = source.body;
        setDismissedTokens([]);
        setPickedTemplateUuid(template.uuid);
        setAiOpen(true);

        if (mode === 'append') {
            insertTemplate({ ...template, subject: filledSubject, body: filledBody });

            return;
        }

        chooseTemplate({ ...template, subject: filledSubject, body: filledBody });
    };

    const applyVariableValues = (nextValues: Record<string, string>) => {
        setVariableValues(nextValues);

        if (sourceBody.current.trim() === '') {
            return;
        }

        const filledSubject = fillTemplateTokens(sourceSubject.current, nextValues);
        const filledBody = fillTemplateTokens(sourceBody.current, nextValues);
        showTemplatePreview(templateCanvas(filledBody), filledSubject);
    };

    const chooseTemplate = (template: MailTemplateOption) => {
        const layout = layoutForTemplate(template);
        setSelectedLayout(layout);
        showTemplatePreview(templateCanvas(template.body, layout), template.subject);
        setPickedTemplateUuid(template.uuid);
    };

    const currentComposeBody = () => templatePreview ?? editor?.getHTML() ?? form.data.body;

    const insertTemplate = (template: MailTemplateOption) => {
        const current = currentComposeBody();
        const empty = current.replace(/<[^>]+>/g, '').trim() === '';
        const incoming = templateCanvas(template.body, layoutForTemplate(template));
        const next = empty ? incoming : `${current}<p></p>${incoming}`;

        showTemplatePreview(next, form.data.subject.trim() === '' ? template.subject : form.data.subject);
        setPickedTemplateUuid(template.uuid);
    };

    const applyGeneratedDraft = (subject: string, body: string, values?: Record<string, string>, replaceOnly = false) => {
        if (values) {
            const nextValues = { ...variableValues };

            Object.entries(values).forEach(([key, value]) => {
                if (value.trim() !== '') {
                    nextValues[key] = value;
                }
            });

            setVariableValues(nextValues);

            if (replaceOnly || sourceBody.current.trim() !== '' || templatePreview) {
                const currentBody = currentComposeBody();
                const nextBody = replaceTemplateValues(currentBody, variableValues, nextValues);
                const nextSubject = replaceTemplateValues(form.data.subject, variableValues, nextValues);

                if (templatePreview || hasTemplateLayout(nextBody) || sourceBody.current.trim() !== '') {
                    showTemplatePreview(nextBody, nextSubject);
                } else {
                    editor?.commands.setContent(nextBody);
                    form.setData((data) => ({
                        ...data,
                        subject: nextSubject,
                        body: editor?.getHTML() ?? nextBody,
                    }));
                }

                return;
            }
        }

        const writing = draftHtml(body);

        if (hasTemplateLayout(writing) || templatePreview) {
            showTemplatePreview(
                hasTemplateLayout(writing) ? writing : templateCanvas(writing),
                subject.trim() !== '' ? subject : undefined,
            );

            return;
        }

        const html = writing.includes('data-gateway-mail')
            ? writing
            : buildLayout(selectedLayout ?? 'letter', composeStationery, writing);
        layoutLock.current = null;
        setTemplatePreview(null);
        editor?.commands.setContent(html);
        form.setData((data) => ({
            ...data,
            subject: subject.trim() !== '' ? subject : data.subject,
            body: editor?.getHTML() ?? html,
        }));
    };

    const saveAsTemplate = () => {
        const name = templateName.trim();
        const subject = restoreTemplateTokens(form.data.subject.trim() || name, variableValues);
        const body = restoreTemplateTokens(currentComposeBody(), variableValues);

        if (name === '' || savingTemplate) {
            return;
        }

        setSavingTemplate(true);
        router.post(
            route('mailbox.templates.store'),
            { name, subject, body, category: templateCategory.trim() || 'mailbox' },
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => setSavingTemplate(false),
                onSuccess: () => {
                    setSaveTemplateOpen(false);
                    setTemplateName('');
                },
            },
        );
    };

    const builtInTemplates: MailTemplateOption[] = [
        {
            uuid: 'built-in-general',
            name: t('templateGeneral'),
            category: 'built_in',
            subject: t('templateGeneralSubject'),
            body: templateParagraphs(t('templateGeneralBody')),
            unresolved: [],
        },
        {
            uuid: 'built-in-follow-up',
            name: t('templateFollowUp'),
            category: 'built_in',
            subject: t('templateFollowUpSubject'),
            body: templateParagraphs(t('templateFollowUpBody')),
            unresolved: [],
        },
        {
            uuid: 'built-in-project-update',
            name: t('templateProjectUpdate'),
            category: 'built_in',
            subject: t('templateProjectUpdateSubject'),
            body: templateParagraphs(t('templateProjectUpdateBody')),
            unresolved: [],
        },
        {
            uuid: 'built-in-availability',
            name: t('templateAvailability'),
            category: 'built_in',
            subject: t('templateAvailabilitySubject'),
            body: templateParagraphs(t('templateAvailabilityBody')),
            unresolved: [],
        },
        {
            uuid: 'built-in-thank-you',
            name: t('templateThankYou'),
            category: 'built_in',
            subject: t('templateThankYouSubject'),
            body: templateParagraphs(t('templateThankYouBody')),
            unresolved: [],
        },
    ];
    const availableTemplates = [...builtInTemplates, ...emailTemplates];

    useEffect(() => {
        const selected = availableTemplates.find((template) => template.uuid === pickedTemplateUuid);
        publishComposeSnapshot({
            open: true,
            to: form.data.to,
            subject: form.data.subject,
            body: currentComposeBody().slice(0, 20000),
            templateUuid: selected?.uuid ?? '',
            templateName: selected?.name ?? '',
            templateSubject: selected?.subject ?? '',
            templateBody: selected?.body ?? '',
        });
    }, [editor, emailTemplates, form.data.body, form.data.subject, form.data.to, pickedTemplateUuid, templatePreview]);

    useEffect(() => () => publishComposeSnapshot(null), []);

    useEffect(() => {
        const onInsert = (event: Event) => {
            const detail = (event as CustomEvent<ComposeInsert>).detail;

            if (!detail || typeof detail.subject !== 'string' || typeof detail.body !== 'string') {
                return;
            }

            applyGeneratedDraft(detail.subject, detail.body);
        };

        window.addEventListener(INSERT_COMPOSE_EVENT, onInsert);

        return () => window.removeEventListener(INSERT_COMPOSE_EVENT, onInsert);
    }, [editor]);

    const liveBody = templatePreview ?? form.data.body;
    const variableTokens = extractTemplateTokens(sourceSubject.current, sourceBody.current, form.data.subject, liveBody)
        .filter((token) => !dismissedTokens.includes(token));
    const leftoverTokens = unfilledTemplateTokens(liveBody, form.data.subject, dismissedTokens);

    const removeVariable = (key: string) => {
        const token = key.toLowerCase();
        sourceSubject.current = removeTemplateToken(sourceSubject.current, token);
        sourceBody.current = removeTemplateToken(sourceBody.current, token);
        setDismissedTokens((current) => current.includes(token) ? current : [...current, token]);

        const nextSubject = removeTemplateToken(form.data.subject, token);
        const nextBody = removeTemplateToken(liveBody, token);

        if (templatePreview || hasTemplateLayout(nextBody)) {
            showTemplatePreview(nextBody, nextSubject);
        } else {
            editor?.commands.setContent(nextBody);
        }

        form.setData((data) => ({ ...data, subject: nextSubject, body: nextBody }));
        form.clearErrors('body');
    };
    const senderSignature = signatureHtml(composeStationery, draft ? 'reply' : 'new');
    const signaturePlain = senderSignature.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
    const signatureAlreadyInBody = signaturePlain !== '' && liveBody.replace(/<[^>]+>/g, ' ').includes(signaturePlain.slice(0, 24));
    const hardcodedNames = knownNamesInBody(liveBody, [
        variableValues.lead_company ?? '',
        variableValues.lead_contact_name ?? '',
        variableValues.company_name ?? '',
        templateValues.lead_company ?? '',
        templateValues.lead_contact_name ?? '',
        templateValues.company_name ?? '',
        templateValues.contact_name ?? '',
    ]);

    const applyLink = () => {
        const url = linkUrl.trim();

        if (templatePreview) {
            runPreviewCommand(url === '' ? 'unlink' : 'createLink', url === '' ? undefined : url);
            setLinkOpen(false);
            setLinkUrl('');

            return;
        }

        if (url === '') {
            editor?.chain().focus().unsetLink().run();
        } else {
            editor?.chain().focus().extendMarkRange('link').setLink({ href: url }).run();
        }

        setLinkOpen(false);
    };

    return (
        <form
            noValidate
            onSubmit={submit}
            onDragOver={acceptDroppedFiles}
            onDrop={attachDroppedFiles}
            className="min-w-0 max-sm:fixed max-sm:inset-x-0 max-sm:bottom-0 max-sm:top-[var(--app-sticky-top,4.75rem)] max-sm:z-30 max-sm:overflow-y-auto max-sm:bg-background max-sm:pb-[env(safe-area-inset-bottom)]"
        >
            <div className="sticky top-0 z-30 flex min-h-14 items-center justify-between gap-2 border-b border-border bg-background/95 px-2 backdrop-blur sm:hidden">
                <button
                    type="button"
                    className="inline-flex size-11 items-center justify-center rounded-full text-muted-foreground touch-manipulation hover:bg-muted hover:text-foreground"
                    aria-label={t('discard')}
                    onClick={onDiscard}
                >
                    <XIcon className="size-5" />
                </button>
                <p className="min-w-0 flex-1 truncate text-center text-base font-semibold text-foreground">
                    {t('newMessage')}
                </p>
                <Button
                    type="button"
                    variant="outline"
                    disabled={form.processing || shrinkingImages}
                    className="min-h-10 shrink-0 px-3"
                    onClick={saveDraft}
                >
                    <SaveIcon className="size-4" />
                    {shrinkingImages ? t('shrinkingImages') : form.processing ? t('savingDraft') : t('saveDraft')}
                </Button>
                <Button
                    type="submit"
                    disabled={form.processing || shrinkingImages}
                    className="min-h-10 shrink-0 bg-emerald-700 px-3 text-white hover:bg-emerald-800"
                >
                    <SendIcon className="size-4" />
                    {form.processing ? t('sending') : t('send')}
                </Button>
            </div>
            <div className="min-w-0 overflow-hidden rounded-lg border border-emerald-200 bg-background max-sm:rounded-none max-sm:border-0 dark:border-emerald-900">
            <input
                ref={fileRef}
                type="file"
                multiple
                className="hidden"
                onChange={(event) => {
                    addAttachmentFiles(Array.from(event.target.files ?? []));
                    event.target.value = '';
                }}
            />
            {attachedFiles.length > 0 || shrinkingImages ? (
                <div className="border-b border-border bg-muted/40 px-3 py-2">
                    <p className="mb-1.5 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                        {shrinkingImages ? t('shrinkingImages') : t('attachments')}
                    </p>
                    <ul className="flex flex-wrap gap-2" aria-label={t('attachments')}>
                        {attachedFiles.map((file, index) => {
                            const remove = () =>
                                updateAttachments(attachedFiles.filter((_, itemIndex) => itemIndex !== index));

                            if (isImageFile(file)) {
                                return (
                                    <li
                                        key={`${file.name}-${file.size}-${file.lastModified}-${index}`}
                                        className="relative w-16 shrink-0"
                                    >
                                        <div
                                            className="flex size-16 items-center justify-center rounded-md border border-border bg-background shadow-sm"
                                            title={`${file.name} · ${formatFileSize(file.size)}`}
                                        >
                                            <ImageIcon className="size-7 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
                                        </div>
                                        <span className="mt-1 block truncate text-center text-[10px] leading-tight text-foreground">
                                            {file.name}
                                        </span>
                                        <button
                                            type="button"
                                            className="absolute -right-1.5 -top-1.5 inline-flex size-6 items-center justify-center rounded-full border border-border bg-background text-muted-foreground shadow-sm touch-manipulation hover:bg-muted hover:text-foreground"
                                            aria-label={`${t('removeAttachment')} ${file.name}`}
                                            onClick={remove}
                                        >
                                            <XIcon className="size-3" />
                                        </button>
                                    </li>
                                );
                            }

                            return (
                            <li
                                key={`${file.name}-${file.size}-${file.lastModified}-${index}`}
                                className="flex w-60 max-w-full items-center gap-2 rounded-md border border-border bg-background px-2 py-1.5 shadow-sm"
                            >
                                <PaperclipIcon className="size-3.5 shrink-0 text-emerald-700 dark:text-emerald-300" />
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-xs font-medium text-foreground">
                                        {file.name}
                                    </span>
                                    <span className="block text-[11px] text-muted-foreground">
                                        {formatFileSize(file.size)}
                                    </span>
                                </span>
                                <button
                                    type="button"
                                    className="inline-flex size-9 shrink-0 items-center justify-center rounded-md text-muted-foreground touch-manipulation hover:bg-muted hover:text-foreground"
                                    aria-label={`${t('removeAttachment')} ${file.name}`}
                                    onClick={remove}
                                >
                                    <XIcon className="size-3.5" />
                                </button>
                            </li>
                            );
                        })}
                    </ul>
                </div>
            ) : null}
            <InputError message={form.errors.attachments} className="px-3" />

            <div className={`grid gap-3 p-3 ${templatesOpen ? 'lg:grid-cols-[minmax(0,7fr)_minmax(16rem,3fr)]' : 'lg:grid-cols-[minmax(0,1fr)_auto]'}`}>
            <div className="min-w-0 overflow-hidden rounded-lg border border-border bg-background">
            <div className="border-b border-border px-3 py-2">
                <div className="mb-2 flex items-center justify-between gap-2">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{t('to')}</p>
                    <ComposeSavedRecipients
                        recipients={recipients}
                        recipientName={recipientName}
                        saveRecipients={form.data.save_recipients}
                        onRecipientName={setRecipientName}
                        onSaveRecipients={(value) => form.setData('save_recipients', value)}
                        onPick={addSavedRecipient}
                        onSaveCurrent={saveCurrentRecipient}
                        onRemove={(id) => router.delete(route('mailbox.recipients.destroy', id), { preserveScroll: true, preserveState: true })}
                    />
                </div>
                <div className="grid grid-cols-[4.5rem_minmax(0,1fr)] items-center gap-2 border-b border-border py-2 text-sm">
                    <span className="text-muted-foreground">{t('from')}</span>
                    <span className="break-all text-foreground">{mailbox}</span>
                </div>
                <AddressField
                    id="mail-to"
                    label={t('to')}
                    value={form.data.to}
                    error={form.errors.to}
                    suggestions={recipients}
                    onChange={(to) => form.setData('to', to)}
                    onFocusField={() => setActiveField('to')}
                />
                {showCc ? (
                    <AddressField
                        id="mail-cc"
                        label={t('cc')}
                        value={form.data.cc}
                        error={form.errors.cc}
                        suggestions={recipients}
                        onChange={(cc) => form.setData('cc', cc)}
                        onFocusField={() => setActiveField('cc')}
                    />
                ) : null}
                {showBcc ? (
                    <AddressField
                        id="mail-bcc"
                        label={t('bcc')}
                        value={form.data.bcc}
                        error={form.errors.bcc}
                        suggestions={recipients}
                        onChange={(bcc) => form.setData('bcc', bcc)}
                        onFocusField={() => setActiveField('bcc')}
                    />
                ) : null}
                {!showCc || !showBcc ? (
                    <div className="flex gap-2 py-2">
                        {!showCc ? (
                            <button type="button" className="inline-flex min-h-11 items-center rounded-md border border-border px-3 text-sm text-muted-foreground touch-manipulation hover:bg-muted hover:text-foreground" onClick={() => setShowCc(true)}>
                                {t('cc')}
                            </button>
                        ) : null}
                        {!showBcc ? (
                            <button type="button" className="inline-flex min-h-11 items-center rounded-md border border-border px-3 text-sm text-muted-foreground touch-manipulation hover:bg-muted hover:text-foreground" onClick={() => setShowBcc(true)}>
                                {t('bcc')}
                            </button>
                        ) : null}
                    </div>
                ) : null}
                <label className="grid grid-cols-[4.5rem_minmax(0,1fr)_auto] items-center gap-2 py-2 text-sm">
                    <span className="text-muted-foreground">{t('subject')}</span>
                    <input
                        id="mail-subject"
                        value={form.data.subject}
                        onChange={(event) => form.setData('subject', event.target.value)}
                        maxLength={255}
                        enterKeyHint="next"
                        aria-invalid={Boolean(form.errors.subject)}
                        className={`h-11 min-w-0 bg-transparent text-base text-foreground outline-none md:text-sm ${form.errors.subject ? 'validation-invalid rounded-md px-2' : ''}`}
                    />
                    <Button
                        type="button"
                        variant={aiOpen ? 'default' : 'outline'}
                        className={`h-9 px-3 ${pickedTemplateUuid !== '' ? 'compose-ai-attention' : ''}`}
                        onClick={() => setAiOpen((open) => !open)}
                        aria-label={t('composeAiDraft')}
                    >
                        <SparklesIcon className="size-4" />
                    </Button>
                </label>
                <InputError fieldId="mail-subject" message={form.errors.subject} />
            </div>

            <ComposeAiHelper
                to={form.data.to}
                subject={form.data.subject}
                body={currentComposeBody()}
                templates={emailTemplates}
                selectedTemplateUuid={pickedTemplateUuid}
                selectedTemplateName={emailTemplates.find((template) => template.uuid === pickedTemplateUuid)?.name ?? ''}
                selectedTemplateCategory={emailTemplates.find((template) => template.uuid === pickedTemplateUuid)?.category ?? ''}
                knownValues={variableValues}
                open={aiOpen}
                onApply={(draft) => applyGeneratedDraft(draft.subject, draft.body, draft.values, Boolean(draft.replaceOnly))}
            />

            <div className="flex min-h-12 items-center gap-1 overflow-x-auto border-b border-border px-2 py-1.5">
                            <select
                                aria-label={t('paragraphStyle')}
                                value={
                                    editor?.isActive('heading', { level: 1 })
                                        ? 'heading1'
                                        : editor?.isActive('heading', { level: 2 })
                                          ? 'heading2'
                                          : editor?.isActive('heading', { level: 3 })
                                            ? 'heading3'
                                          : editor?.isActive('heading', { level: 4 })
                                            ? 'heading4'
                                            : editor?.isActive('blockquote')
                                              ? 'quote'
                                              : editor?.isActive('codeBlock')
                                                ? 'code'
                                                : 'paragraph'
                                }
                                onChange={(event) => {
                                    if (!editor) return;
                                    const value = event.target.value;

                                    if (editor.isActive('blockquote')) {
                                        editor.chain().focus().toggleBlockquote().run();
                                    }

                                    if (editor.isActive('codeBlock')) {
                                        editor.chain().focus().toggleCodeBlock().run();
                                    }

                                    if (value === 'quote') {
                                        editor.chain().focus().setBlockquote().run();
                                    } else if (value === 'code') {
                                        editor.chain().focus().setCodeBlock().run();
                                    } else if (value.startsWith('heading')) {
                                        editor.chain().focus().setHeading({ level: Number(value.slice(-1)) as 1 | 2 | 3 | 4 }).run();
                                    } else {
                                        editor.chain().focus().setParagraph().run();
                                    }
                                }}
                                className="h-9 w-52 shrink-0 rounded-md border border-border bg-background px-3 text-sm text-foreground"
                            >
                                <option value="paragraph">{t('normalText')}</option>
                                <option value="heading1">{t('heading1')}</option>
                                <option value="heading2">{t('heading2')}</option>
                                <option value="heading3">{t('heading3')}</option>
                                <option value="heading4">{t('heading4')}</option>
                                <option value="quote">{t('quote')}</option>
                                <option value="code">{t('codeBlock')}</option>
                            </select>
                            <select
                                aria-label={t('font')}
                                value={String(editor?.getAttributes('textStyle').fontFamily || FONT_FAMILIES[0].value)}
                                onChange={(event) => {
                                    const style = editor?.getAttributes('textStyle') ?? {};
                                    editor?.chain().focus().setMark('textStyle', { ...style, fontFamily: event.target.value }).run();
                                }}
                                className="h-9 max-w-40 shrink-0 rounded-md border border-border bg-background px-2 text-sm text-foreground"
                            >
                                {FONT_FAMILIES.map((font) => (
                                    <option key={font.label} value={font.value}>{font.label}</option>
                                ))}
                            </select>
                            <select
                                aria-label={t('fontSize')}
                                value={String(editor?.getAttributes('textStyle').fontSize || '16px')}
                                onChange={(event) => {
                                    const style = editor?.getAttributes('textStyle') ?? {};
                                    editor?.chain().focus().setMark('textStyle', { ...style, fontSize: event.target.value }).run();
                                }}
                                className="h-9 w-20 shrink-0 rounded-md border border-border bg-background px-2 text-sm text-foreground"
                            >
                                {FONT_SIZES.map((size) => (
                                    <option key={size} value={`${size}px`}>{size}</option>
                                ))}
                            </select>
                            <ToolButton label={t('decreaseFontSize')} onClick={() => changeFontSize(-2)}>
                                <span className="text-xs font-semibold">A−</span>
                            </ToolButton>
                            <ToolButton label={t('increaseFontSize')} onClick={() => changeFontSize(2)}>
                                <span className="text-sm font-semibold">A+</span>
                            </ToolButton>
                            <ToolDivider />
                            <ToolButton label={t('bold')} pressed={editor?.isActive('bold')} onClick={() => templatePreview ? runPreviewCommand('bold') : editor?.chain().focus().toggleBold().run()}><BoldIcon className="size-4" /></ToolButton>
                            <ToolButton label={t('italic')} pressed={editor?.isActive('italic')} onClick={() => templatePreview ? runPreviewCommand('italic') : editor?.chain().focus().toggleItalic().run()}><ItalicIcon className="size-4" /></ToolButton>
                            <ToolButton label={t('underline')} pressed={editor?.isActive('underline')} onClick={() => templatePreview ? runPreviewCommand('underline') : editor?.chain().focus().toggleUnderline().run()}><UnderlineIcon className="size-4" /></ToolButton>
                            <ToolButton label={t('strike')} pressed={editor?.isActive('strike')} onClick={() => templatePreview ? runPreviewCommand('strikeThrough') : editor?.chain().focus().toggleStrike().run()}><StrikethroughIcon className="size-4" /></ToolButton>
                            <ToolButton label={t('subscript')} pressed={editor?.isActive('subscript')} onClick={() => editor?.chain().focus().toggleSubscript().run()}><SubscriptIcon className="size-4" /></ToolButton>
                            <ToolButton label={t('superscript')} pressed={editor?.isActive('superscript')} onClick={() => editor?.chain().focus().toggleSuperscript().run()}><SuperscriptIcon className="size-4" /></ToolButton>
                            <Swatches
                                label={t('textColor')}
                                colors={TEXT_COLORS}
                                onPick={(color) => {
                                    if (templatePreview) {
                                        runPreviewCommand('foreColor', color || '#111827');
                                        return;
                                    }

                                    if (!editor) return;
                                    const style = editor.getAttributes('textStyle');
                                    color
                                        ? editor.chain().focus().setColor(color).run()
                                        : editor.chain().focus().setMark('textStyle', { ...style, color: null }).run();
                                }}
                            >
                                <TypeIcon className="size-4" style={{ color: String(editor?.getAttributes('textStyle').color || 'currentColor') }} />
                            </Swatches>
                            <Swatches
                                label={t('highlight')}
                                colors={HIGHLIGHT_COLORS}
                                onPick={(color) => {
                                    if (templatePreview) {
                                        runPreviewCommand('hiliteColor', color || 'transparent');
                                        return;
                                    }

                                    if (!editor) return;
                                    color
                                        ? editor.chain().focus().setHighlight({ color }).run()
                                        : editor.chain().focus().unsetHighlight().run();
                                }}
                            >
                                <HighlighterIcon className="size-4" />
                            </Swatches>
                            <ToolDivider />
                            <ToolButton label={t('bulletList')} pressed={editor?.isActive('bulletList')} onClick={() => templatePreview ? runPreviewCommand('insertUnorderedList') : editor?.chain().focus().toggleBulletList().run()}><ListIcon className="size-4" /></ToolButton>
                            <ToolButton label={t('numberedList')} pressed={editor?.isActive('orderedList')} onClick={() => templatePreview ? runPreviewCommand('insertOrderedList') : editor?.chain().focus().toggleOrderedList().run()}><ListOrderedIcon className="size-4" /></ToolButton>
                            <ToolButton label={t('quote')} pressed={editor?.isActive('blockquote')} onClick={() => templatePreview ? runPreviewCommand('formatBlock', 'blockquote') : editor?.chain().focus().toggleBlockquote().run()}><QuoteIcon className="size-4" /></ToolButton>
                            <ToolButton
                                label={t('outdent')}
                                onClick={() => {
                                    if (!editor) return;
                                    if (editor.isActive('listItem')) {
                                        editor.chain().focus().liftListItem('listItem').run();
                                        return;
                                    }
                                    const indent = Number(editor.getAttributes('paragraph').indent || 0);
                                    editor.chain().focus().updateAttributes('paragraph', { indent: Math.max(0, indent - 1) }).run();
                                }}
                            ><ListIndentDecreaseIcon className="size-4" /></ToolButton>
                            <ToolButton
                                label={t('indent')}
                                onClick={() => {
                                    if (!editor) return;
                                    if (editor.can().sinkListItem('listItem')) {
                                        editor.chain().focus().sinkListItem('listItem').run();
                                        return;
                                    }
                                    const indent = Number(editor.getAttributes('paragraph').indent || 0);
                                    editor.chain().focus().updateAttributes('paragraph', { indent: Math.min(8, indent + 1) }).run();
                                }}
                            ><ListIndentIncreaseIcon className="size-4" /></ToolButton>
                            <ToolButton label={t('alignLeft')} pressed={editor?.isActive({ textAlign: 'left' })} onClick={() => templatePreview ? runPreviewCommand('justifyLeft') : editor?.chain().focus().setTextAlign('left').run()}><AlignLeftIcon className="size-4" /></ToolButton>
                            <ToolButton label={t('alignCenter')} pressed={editor?.isActive({ textAlign: 'center' })} onClick={() => templatePreview ? runPreviewCommand('justifyCenter') : editor?.chain().focus().setTextAlign('center').run()}><AlignCenterIcon className="size-4" /></ToolButton>
                            <ToolButton label={t('alignRight')} pressed={editor?.isActive({ textAlign: 'right' })} onClick={() => templatePreview ? runPreviewCommand('justifyRight') : editor?.chain().focus().setTextAlign('right').run()}><AlignRightIcon className="size-4" /></ToolButton>
                            <ToolButton label={t('alignJustify')} pressed={editor?.isActive({ textAlign: 'justify' })} onClick={() => templatePreview ? runPreviewCommand('justifyFull') : editor?.chain().focus().setTextAlign('justify').run()}><AlignJustifyIcon className="size-4" /></ToolButton>
                            <ToolDivider />
                            <ToolButton label={t('clearFormatting')} onClick={() => templatePreview ? runPreviewCommand('removeFormat') : editor?.chain().focus().unsetAllMarks().setTextAlign('left').updateAttributes('paragraph', { indent: 0 }).run()}>
                                <RemoveFormattingIcon className="size-4" />
                            </ToolButton>

                            <ToolDivider />
                            <ToolButton label={t('link')} pressed={linkOpen} onClick={openLink}><LinkIcon className="size-4" /></ToolButton>
                            <ToolButton label={t('horizontalLine')} onClick={() => templatePreview ? runPreviewCommand('insertHorizontalRule') : editor?.chain().focus().setHorizontalRule().run()}><MinusIcon className="size-4" /></ToolButton>
                            <ToolButton
                                label={t('insertDate')}
                                onClick={() => {
                                    const value = new Intl.DateTimeFormat(undefined, { dateStyle: 'long' }).format(new Date());
                                    templatePreview ? runPreviewCommand('insertText', value) : editor?.chain().focus().insertContent(value).run();
                                }}
                            >
                                <CalendarDaysIcon className="size-4" />
                            </ToolButton>
                            <ToolButton
                                label={t('insertTime')}
                                onClick={() => {
                                    const value = new Intl.DateTimeFormat(undefined, { timeStyle: 'short' }).format(new Date());
                                    templatePreview ? runPreviewCommand('insertText', value) : editor?.chain().focus().insertContent(value).run();
                                }}
                            >
                                <ClockIcon className="size-4" />
                            </ToolButton>
                            <Button type="button" variant="outline" className="h-9 shrink-0" onClick={() => setStationeryOpen(true)}>
                                <Settings2Icon className="size-4" />
                                {t('editStationery')}
                            </Button>
            </div>
            {linkOpen ? (
                <div className="grid gap-2 border-b border-border px-3 py-2 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-center">
                    <input
                        value={linkUrl}
                        onChange={(event) => setLinkUrl(event.target.value)}
                        inputMode="url"
                        autoCapitalize="none"
                        autoCorrect="off"
                        enterKeyHint="done"
                        aria-label={t('link')}
                        className="h-11 min-w-0 rounded-md border border-border bg-background px-2 text-base text-foreground outline-none md:text-sm"
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                applyLink();
                            }
                        }}
                    />
                    <Button type="button" className="min-h-11 touch-manipulation" onClick={applyLink}>
                        {t('applyLink')}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 touch-manipulation"
                        onClick={() => {
                            editor?.chain().focus().unsetLink().run();
                            setLinkOpen(false);
                        }}
                    >
                        {t('removeLink')}
                    </Button>
                </div>
            ) : null}

            <ComposeVariablesBar
                tokens={variableTokens}
                values={variableValues}
                unfilled={leftoverTokens}
                onChange={(key, value) => applyVariableValues({ ...variableValues, [key]: value })}
                onRemove={removeVariable}
                onHighlightUnfilled={() => {
                    const highlighted = highlightUnfilledTokens(currentComposeBody());
                    if (templatePreview) {
                        showTemplatePreview(highlighted);
                    } else {
                        editor?.commands.setContent(highlighted);
                    }
                }}
            />
            {templatePreview ? (
                <ComposeTemplatePreview
                    ref={previewRef}
                    html={templatePreview}
                    invalid={Boolean(form.errors.body)}
                    label={t('composePreviewEdit')}
                    onChange={(html) => {
                        layoutLock.current = html;
                        setTemplatePreview(html);
                        form.setData('body', html);
                    }}
                />
            ) : draft || selectedLayout ? (
                <div id="mail-body" className={form.errors.body ? 'validation-invalid' : undefined}>
                    <EditorContent editor={editor} />
                </div>
            ) : (
                <div id="mail-body" />
            )}
            <InputError fieldId="mail-body" message={form.errors.body} className="px-3" />
            {senderSignature.trim() !== '' && !signatureAlreadyInBody ? (
                <div className="border-t border-border px-3 py-3 text-sm text-muted-foreground" dangerouslySetInnerHTML={{ __html: senderSignature }} />
            ) : null}
            <div className="flex flex-wrap items-center gap-2 border-t border-border px-3 py-3">
                <Button type="submit" disabled={form.processing || shrinkingImages} className="h-10 bg-emerald-700 px-4 text-white hover:bg-emerald-800">
                    <SendIcon className="size-4" />
                    {form.processing ? t('sending') : t('send')}
                </Button>
                <Button type="button" variant="outline" className="h-10" disabled={form.processing || shrinkingImages} onClick={saveDraft}>
                    <SaveIcon className="size-4" />
                    {shrinkingImages ? t('shrinkingImages') : form.processing ? t('savingDraft') : t('saveDraft')}
                </Button>
                <Button type="button" variant="outline" className="h-10" onClick={() => setSaveTemplateOpen(true)}>
                    <BookmarkPlusIcon className="size-4" />
                    {t('saveAsTemplate')}
                </Button>
                <Button type="button" variant="outline" className="h-10" onClick={() => fileRef.current?.click()}>
                    <PaperclipIcon className="size-4" />
                    {t('attach')}
                </Button>
                <Button type="button" variant="outline" className="h-10" onClick={onDiscard}>
                    <XIcon className="size-4" />
                    {t('discard')}
                </Button>
                <p className="text-xs text-muted-foreground">{t('composeNothingSent')}</p>
            </div>
            </div>
            <ComposeTemplatePanel
                open={templatesOpen}
                templates={availableTemplates}
                selectedUuid={pickedTemplateUuid}
                onToggle={() => setTemplatesOpen((open) => !open)}
                onSelect={setPickedTemplateUuid}
                onInsert={(template) => applyFilledTemplate(template, 'replace')}
                onAppend={(template) => applyFilledTemplate(template, 'append')}
            />
            </div>
            {saveTemplateOpen ? (
                <div className="fixed inset-0 z-40 flex items-end justify-center bg-black/40 p-3 sm:items-center">
                    <div className="w-full max-w-lg rounded-lg border border-border bg-background p-4 shadow-lg">
                        <p className="text-base font-semibold text-foreground">{t('saveAsTemplate')}</p>
                        <div className="mt-3 grid gap-3">
                            <label className="grid gap-1 text-sm">
                                <span>{t('templateName')}</span>
                                <input value={templateName} onChange={(event) => setTemplateName(event.target.value)} maxLength={255} className="h-11 rounded-md border border-border bg-background px-2" />
                            </label>
                            <label className="grid gap-1 text-sm">
                                <span>{t('composeTemplateCategory')}</span>
                                <input value={templateCategory} onChange={(event) => setTemplateCategory(event.target.value)} maxLength={255} className="h-11 rounded-md border border-border bg-background px-2" />
                            </label>
                            <p className="text-sm text-muted-foreground">{form.data.subject}</p>
                            <p className="max-h-28 overflow-auto rounded-md border border-border bg-muted/40 px-2 py-2 text-xs text-muted-foreground">
                                {currentComposeBody().replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim()}
                            </p>
                            {variableTokens.length > 0 ? (
                                <p className="text-xs text-muted-foreground">{t('composeDetectedVariables')}: {variableTokens.map((token) => `{{${token}}}`).join(', ')}</p>
                            ) : null}
                            {hardcodedNames.length > 0 ? (
                                <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-950">{t('composeHardcodedNameWarning')}</p>
                            ) : null}
                        </div>
                        <div className="mt-4 flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={() => setSaveTemplateOpen(false)}>{t('cancel')}</Button>
                            <Button type="button" disabled={savingTemplate || templateName.trim() === ''} onClick={saveAsTemplate}>
                                {savingTemplate ? t('savingTemplate') : t('saveTemplate')}
                            </Button>
                        </div>
                    </div>
                </div>
            ) : null}
            </div>

            <EmailStationery open={stationeryOpen} stationery={stationery} onClose={() => setStationeryOpen(false)} />
        </form>
    );
}

export function composedMessageText(html: string): string {
    const own = withoutStationery(html.split(/<hr\b/i)[0] ?? html);

    return own
        .replace(/<br\s*\/?>/gi, ' ')
        .replace(/<[^>]+>/g, ' ')
        .replace(/&nbsp;/gi, ' ')
        .replace(/&amp;/gi, '&')
        .replace(/\s+/g, ' ')
        .trim();
}

export function mailboxAddress(value: string): string {
    const match = value.match(/<([^<>\s]+@[^<>\s]+)>/);

    return (match?.[1] ?? value).trim();
}

function templateParagraphs(value: string): string {
    return value
        .split(/\n{2,}/)
        .map((paragraph) => `<p>${escapeHtml(paragraph).replace(/\n/g, '<br>')}</p>`)
        .join('');
}

function escapeHtml(value: string): string {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

export function quotePlainText(body: string, intro?: string): string {
    const escaped = escapeHtml(body).replace(/\n/g, '<br>');
    const heading = intro
        ? `<p>${escapeHtml(intro).replace(/\n/g, '<br>')}</p>`
        : '';

    const writingRoom = '<p><br></p>'.repeat(6);

    return `${writingRoom}<hr>${heading}<blockquote><p>${escaped}</p></blockquote>`;
}
