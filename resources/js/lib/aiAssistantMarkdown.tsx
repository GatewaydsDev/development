import { router } from '@inertiajs/react';
import { CheckIcon, CopyIcon } from 'lucide-react';
import { Fragment, type MouseEvent, type ReactNode, useState } from 'react';

const KEYWORDS = new Set([
    'and',
    'class',
    'const',
    'else',
    'false',
    'from',
    'function',
    'if',
    'let',
    'null',
    'or',
    'private',
    'public',
    'return',
    'select',
    'true',
    'where',
]);

export function sanitizeAssistantMarkup(value: string): string {
    return value
        .replace(/\u0000/g, '')
        .replace(/<\s*script\b[^>]*>[\s\S]*?<\s*\/\s*script\s*>/gi, '')
        .replace(/<\s*\/?\s*script\b[^>]*>/gi, '')
        .replace(/\son[a-z]+\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, '')
        .replace(/javascript\s*:/gi, '')
        .replace(/data\s*:\s*text\/html/gi, '');
}

function safeHref(value: string): string | null {
    const href = value.trim();

    if (/^https?:\/\//i.test(href)) {
        return href;
    }

    if (href.startsWith('/') && !href.startsWith('//')) {
        return href;
    }

    return null;
}

function appPath(href: string): string | null {
    if (href.startsWith('/') && !href.startsWith('//')) {
        return href;
    }

    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const url = new URL(href, window.location.origin);

        if (url.origin !== window.location.origin) {
            return null;
        }

        return `${url.pathname}${url.search}${url.hash}`;
    } catch {
        return null;
    }
}

function openHere(event: MouseEvent<HTMLAnchorElement>, path: string) {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
        return;
    }

    event.preventDefault();
    router.visit(path);
}

function inline(text: string, key: string): ReactNode[] {
    const nodes: ReactNode[] = [];
    const pattern = /(\*\*[^*\n]+\*\*|`[^`\n]+`|\[[^\]\n]+\]\([^)\s]+\))/g;
    let last = 0;
    let match = pattern.exec(text);
    let index = 0;

    while (match) {
        if (match.index > last) {
            nodes.push(text.slice(last, match.index));
        }

        const token = match[0];
        const tokenKey = `${key}-${index}`;
        index += 1;

        if (token.startsWith('**')) {
            nodes.push(
                <strong key={tokenKey}>
                    {inline(token.slice(2, -2), `${tokenKey}-b`)}
                </strong>,
            );
        } else if (token.startsWith('`')) {
            nodes.push(
                <code key={tokenKey} className="rounded bg-muted px-1 py-0.5 font-mono text-[0.85em]">
                    {token.slice(1, -1)}
                </code>,
            );
        } else {
            const link = token.match(/^\[([^\]]+)\]\(([^)]+)\)$/);
            const href = link ? safeHref(link[2]) : null;
            const path = href ? appPath(href) : null;
            nodes.push(
                href ? (
                    <a
                        key={tokenKey}
                        href={path ?? href}
                        {...(path ? {} : { target: '_blank', rel: 'noreferrer' })}
                        className="underline underline-offset-2"
                        onClick={path ? (event) => openHere(event, path) : undefined}
                    >
                        {link?.[1]}
                    </a>
                ) : (
                    <Fragment key={tokenKey}>{token}</Fragment>
                ),
            );
        }

        last = match.index + token.length;
        match = pattern.exec(text);
    }

    if (last < text.length) {
        nodes.push(text.slice(last));
    }

    return nodes;
}

function highlight(code: string): ReactNode[] {
    const pattern = /(#.*$|\/\/.*$|"(?:[^"\\]|\\.)*"|'(?:[^'\\]|\\.)*'|\b[A-Za-z_][A-Za-z0-9_]*\b)/gm;
    const nodes: ReactNode[] = [];
    let last = 0;
    let match = pattern.exec(code);
    let index = 0;

    while (match) {
        if (match.index > last) {
            nodes.push(code.slice(last, match.index));
        }

        const token = match[0];
        const className = token.startsWith('#') || token.startsWith('//')
            ? 'text-muted-foreground'
            : token.startsWith('"') || token.startsWith("'")
              ? 'text-emerald-700 dark:text-emerald-300'
              : KEYWORDS.has(token)
                ? 'text-sky-700 dark:text-sky-300'
                : undefined;

        nodes.push(
            className ? (
                <span key={index} className={className}>
                    {token}
                </span>
            ) : (
                token
            ),
        );
        index += 1;
        last = match.index + token.length;
        match = pattern.exec(code);
    }

    if (last < code.length) {
        nodes.push(code.slice(last));
    }

    return nodes;
}

function CodeBlock({ code, language }: { code: string; language: string }) {
    const [copied, setCopied] = useState(false);

    async function copy() {
        try {
            await navigator.clipboard.writeText(code);
        } catch {
            const area = document.createElement('textarea');
            area.value = code;
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            area.remove();
        }

        setCopied(true);
        window.setTimeout(() => setCopied(false), 1500);
    }

    return (
        <div className="my-2 overflow-hidden rounded-lg border border-border bg-muted/70">
            <div className="flex items-center justify-between gap-2 border-b border-border px-2 py-1">
                <span className="text-[10px] font-medium uppercase tracking-wide text-muted-foreground">
                    {language || 'code'}
                </span>
                <button type="button" onClick={() => void copy()} className="inline-flex items-center gap-1 text-[11px] text-muted-foreground hover:text-foreground">
                    {copied ? <CheckIcon className="size-3" /> : <CopyIcon className="size-3" />}
                    {copied ? 'Copied' : 'Copy'}
                </button>
            </div>
            <pre className="overflow-x-auto p-3 font-mono text-xs leading-5">
                <code>{highlight(code)}</code>
            </pre>
        </div>
    );
}

function renderText(text: string): ReactNode[] {
    const lines = text.replace(/\r\n/g, '\n').split('\n');
    const blocks: ReactNode[] = [];
    let index = 0;

    while (index < lines.length) {
        const line = lines[index];

        if (line.trim() === '') {
            index += 1;
            continue;
        }

        if (line.trim().startsWith('|') && lines[index + 1]?.includes('|') && lines[index + 1]?.includes('-')) {
            const rows: string[][] = [];
            while (index < lines.length && lines[index].trim().startsWith('|')) {
                const cells = lines[index]
                    .trim()
                    .replace(/^\|/, '')
                    .replace(/\|$/, '')
                    .split('|')
                    .map((cell) => cell.trim());
                if (!cells.every((cell) => /^:?-+:?$/.test(cell))) {
                    rows.push(cells);
                }
                index += 1;
            }
            const [header, ...body] = rows;
            blocks.push(
                <div key={`table-${index}`} className="my-2 overflow-x-auto">
                    <table className="w-full border-collapse text-left text-xs">
                        {header ? (
                            <thead>
                                <tr>
                                    {header.map((cell, cellIndex) => (
                                        <th key={cellIndex} className="border border-border px-2 py-1 font-semibold">
                                            {inline(cell, `th-${index}-${cellIndex}`)}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                        ) : null}
                        <tbody>
                            {body.map((row, rowIndex) => (
                                <tr key={rowIndex}>
                                    {row.map((cell, cellIndex) => (
                                        <td key={cellIndex} className="border border-border px-2 py-1">
                                            {inline(cell, `td-${index}-${rowIndex}-${cellIndex}`)}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>,
            );
            continue;
        }

        if (/^\s*[-*]\s+/.test(line)) {
            const items: string[] = [];
            while (index < lines.length && /^\s*[-*]\s+/.test(lines[index])) {
                items.push(lines[index].replace(/^\s*[-*]\s+/, ''));
                index += 1;
            }
            blocks.push(
                <ul key={`list-${index}`} className="my-2 list-disc space-y-1 pl-5">
                    {items.map((item, itemIndex) => (
                        <li key={itemIndex}>{inline(item, `li-${index}-${itemIndex}`)}</li>
                    ))}
                </ul>,
            );
            continue;
        }

        const paragraph: string[] = [];
        while (index < lines.length && lines[index].trim() !== '' && !lines[index].trim().startsWith('|') && !/^\s*[-*]\s+/.test(lines[index])) {
            paragraph.push(lines[index]);
            index += 1;
        }
        blocks.push(
            <p key={`p-${index}`} className="my-2 whitespace-pre-wrap first:mt-0 last:mb-0">
                {inline(paragraph.join('\n'), `p-${index}`)}
            </p>,
        );
    }

    return blocks;
}

export function renderAssistantMarkdown(source: string): ReactNode {
    const clean = sanitizeAssistantMarkup(source);
    const parts = clean.split(/```/);

    return parts.map((part, index) => {
        if (index % 2 === 0) {
            return <Fragment key={index}>{renderText(part)}</Fragment>;
        }

        const breakAt = part.indexOf('\n');
        const language = (breakAt === -1 ? part : part.slice(0, breakAt)).trim();
        const code = breakAt === -1 ? '' : part.slice(breakAt + 1).replace(/\n$/, '');

        return <CodeBlock key={index} code={code} language={language} />;
    });
}
