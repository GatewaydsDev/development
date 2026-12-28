import { Extension } from '@tiptap/core';
import { Plugin, PluginKey } from '@tiptap/pm/state';
import { Decoration, DecorationSet } from '@tiptap/pm/view';
import type { Node as ProseMirrorNode } from '@tiptap/pm/model';

export type RequestMarkStatus = 'pending' | 'approved' | 'dismissed';

export type RequestMark = {
    term: string;
    status: RequestMarkStatus;
    manual?: boolean;
};

export const requestMarkPluginKey = new PluginKey('requestMarks');

type IndexedText = {
    text: string;
    positions: number[];
};

function documentText(doc: ProseMirrorNode): IndexedText {
    let text = '';
    const positions: number[] = [];

    doc.descendants((node, pos) => {
        if (!node.isText || !node.text) {
            return;
        }

        for (let index = 0; index < node.text.length; index += 1) {
            text += node.text[index];
            positions.push(pos + index);
        }
    });

    return { text, positions };
}

function normalizeWithMap(text: string): { text: string; map: number[] } {
    let normalized = '';
    const map: number[] = [];
    let spaceAt = -1;

    for (let index = 0; index < text.length; index += 1) {
        const character = text[index];

        if (character === ' ' || character === '\t' || character === '\n' || character === '\u00a0') {
            if (spaceAt < 0 && normalized.length > 0) {
                spaceAt = index;
            }

            continue;
        }

        if (spaceAt >= 0) {
            map.push(spaceAt);
            normalized += ' ';
            spaceAt = -1;
        }

        map.push(index);
        normalized += character;
    }

    return { text: normalized, map };
}

type MarkLine = {
    line: string;
    status: RequestMarkStatus;
    term: string;
    index: number;
    badge: boolean;
    manual: boolean;
};

export function collapseRequestText(value: string): string {
    return value.replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim();
}

export function requestSelectionText(value: string): string | null {
    const text = collapseRequestText(value);

    if (text.length < 3 || text.length > 5000) {
        return null;
    }

    return text;
}

/** Text the user highlighted inside the request, without the approve buttons. */
export function selectedRequestText(root: HTMLElement): string | null {
    const selection = window.getSelection();

    if (!selection || selection.rangeCount === 0 || selection.isCollapsed) {
        return null;
    }

    const range = selection.getRangeAt(0);

    if (!root.contains(range.commonAncestorContainer)) {
        return null;
    }

    const fragment = range.cloneContents();
    fragment.querySelectorAll('.request-find-badge').forEach((node) => node.remove());
    const holder = document.createElement('div');
    holder.append(fragment);
    holder.querySelectorAll('br').forEach((node) => node.replaceWith('\n'));
    holder.querySelectorAll('p, div, li').forEach((node) => node.append('\n'));

    return requestSelectionText(holder.textContent ?? '');
}

function linesOf(marks: RequestMark[]): MarkLine[] {
    return marks.flatMap((mark, index) => mark.term
        .split('\n')
        .map((line) => line.replace(/\s+/g, ' ').trim())
        .filter((line) => line !== '')
        .map((line, lineIndex) => ({
            line,
            status: mark.status,
            term: mark.term,
            index,
            badge: lineIndex === 0,
            manual: mark.manual === true,
        })));
}

function orderedLines(marks: RequestMark[]): MarkLine[] {
    return linesOf(marks).sort((left, right) => {
        if (left.manual !== right.manual) {
            return left.manual ? -1 : 1;
        }

        return right.line.length - left.line.length;
    });
}

function findBadge(status: RequestMarkStatus, onChoose: (status: RequestMarkStatus) => void): HTMLElement {
    const wrap = document.createElement('span');
    wrap.className = 'request-find-badge';
    wrap.contentEditable = 'false';

    (['approved', 'dismissed'] as const).forEach((choice) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = status === choice ? `is-${choice}` : '';
        button.textContent = choice === 'approved'
            ? (status === 'approved' ? 'Approved' : 'Approve')
            : (status === 'dismissed' ? 'Disapproved' : 'Disapprove');
        button.addEventListener('mousedown', (event) => {
            event.preventDefault();
            event.stopPropagation();
            onChoose(status === choice ? 'pending' : choice);
        });
        wrap.append(button);
    });

    return wrap;
}

function badgeHtml(index: number, status: RequestMarkStatus): string {
    const approveLabel = status === 'approved' ? 'Approved' : 'Approve';
    const disapproveLabel = status === 'dismissed' ? 'Disapproved' : 'Disapprove';

    return `<span class="request-find-badge" contenteditable="false"><button type="button" class="${status === 'approved' ? 'is-approved' : ''}" data-request-index="${index}" data-request-status="approved">${approveLabel}</button><button type="button" class="${status === 'dismissed' ? 'is-dismissed' : ''}" data-request-index="${index}" data-request-status="dismissed">${disapproveLabel}</button></span>`;
}

function decorationFor(from: number, to: number, status: RequestMarkStatus): Decoration {
    return Decoration.inline(from, to, { class: `request-mark request-mark-${status}` });
}

export function requestMarkDecorations(
    doc: ProseMirrorNode,
    marks: RequestMark[],
    onDecide?: (term: string, status: RequestMarkStatus) => void,
): DecorationSet {
    if (marks.length === 0) {
        return DecorationSet.empty;
    }

    const indexed = documentText(doc);
    const normalized = normalizeWithMap(indexed.text);
    const lines = orderedLines(marks);
    const taken: Array<{ start: number; end: number }> = [];
    const decorations: Decoration[] = [];
    const badged = new Set<number>();

    lines.forEach(({ line, status, term, index, badge }) => {
        let from = 0;

        while (from < normalized.text.length) {
            const at = normalized.text.indexOf(line, from);

            if (at < 0) {
                break;
            }

            const start = normalized.map[at];
            const end = normalized.map[at + line.length - 1];
            const overlaps = taken.some((range) => start <= range.end && end >= range.start);

            if (!overlaps && start !== undefined && end !== undefined) {
                taken.push({ start, end });
                let runStart = start;
                let previous = start;
                let placedBadge = false;

                for (let cursor = start + 1; cursor <= end + 1; cursor += 1) {
                    if (cursor > end || indexed.positions[cursor] !== indexed.positions[previous] + 1) {
                        const decorationFrom = indexed.positions[runStart];
                        const decorationTo = indexed.positions[previous] + 1;

                        if (decorationFrom >= 0 && decorationTo > decorationFrom) {
                            if (badge && onDecide && !placedBadge && !badged.has(index)) {
                                placedBadge = true;
                                badged.add(index);
                                decorations.push(Decoration.widget(decorationFrom, () => findBadge(status, (next) => onDecide(term, next)), {
                                    side: -1,
                                    ignoreSelection: true,
                                    key: `${index}:${status}`,
                                }));
                            }

                            decorations.push(decorationFor(decorationFrom, decorationTo, status));
                        }

                        runStart = cursor;
                    }

                    previous = cursor;
                }
            }

            from = at + line.length;
        }
    });

    return DecorationSet.create(doc, decorations);
}

export function requestMarkExtension(
    marks: () => RequestMark[],
    onDecide: (term: string, status: RequestMarkStatus) => void,
) {
    return Extension.create({
        name: 'requestMarks',

        addProseMirrorPlugins() {
            return [
                new Plugin({
                    key: requestMarkPluginKey,
                    props: {
                        decorations: (state) => requestMarkDecorations(state.doc, marks(), onDecide),
                    },
                }),
            ];
        },
    });
}

/** Highlight the matching lines inside saved request HTML without adding another block. */
export function markRequestHtml(html: string, marks: RequestMark[]): string {
    const lines = orderedLines(marks);

    if (lines.length === 0 || html === '') {
        return html;
    }

    return html.split(/(<[^>]+>)/g).map((part) => {
        if (part.startsWith('<')) {
            return part;
        }

        return markText(part, lines);
    }).join('');
}

function markText(text: string, lines: MarkLine[]): string {
    const normalized = normalizeWithMap(text);
    const ranges: Array<{ start: number; end: number; status: RequestMarkStatus; index: number; badge: boolean }> = [];
    const badged = new Set<number>();

    lines.forEach(({ line, status, index, badge }) => {
        let from = 0;

        while (from < normalized.text.length) {
            const at = normalized.text.indexOf(line, from);

            if (at < 0) {
                break;
            }

            const start = normalized.map[at];
            const end = normalized.map[at + line.length - 1] + 1;
            const overlaps = ranges.some((range) => start < range.end && end > range.start);

            if (!overlaps) {
                const showBadge = badge && !badged.has(index);

                if (showBadge) {
                    badged.add(index);
                }

                ranges.push({ start, end, status, index, badge: showBadge });
            }

            from = at + line.length;
        }
    });

    ranges.sort((left, right) => left.start - right.start);
    let cursor = 0;
    let output = '';

    ranges.forEach((range) => {
        output += text.slice(cursor, range.start);
        output += `${range.badge ? badgeHtml(range.index, range.status) : ''}<span class="request-mark request-mark-${range.status}">${text.slice(range.start, range.end)}</span>`;
        cursor = range.end;
    });

    return output + text.slice(cursor);
}
