export const COMPOSE_TOKEN_PATTERN = /\{\{\s*([a-z0-9_]+)\s*\}\}/gi;

export function extractTemplateTokens(...parts: string[]): string[] {
    const found = new Set<string>();

    for (const part of parts) {
        for (const match of part.matchAll(COMPOSE_TOKEN_PATTERN)) {
            found.add(match[1].toLowerCase());
        }
    }

    return [...found];
}

export function fillTemplateTokens(html: string, values: Record<string, string>): string {
    return html.replace(COMPOSE_TOKEN_PATTERN, (token, key: string) => {
        const value = values[key.toLowerCase()]?.trim() ?? '';

        return value !== '' ? escapeHtml(value) : token;
    });
}

export function replaceTemplateValues(html: string, previous: Record<string, string>, next: Record<string, string>): string {
    return fillTemplateTokens(restoreTemplateTokens(html, previous), next);
}

export function restoreTemplateTokens(html: string, values: Record<string, string>): string {
    let next = html;
    const entries = Object.entries(values)
        .map(([key, value]) => [key, value.trim()] as const)
        .filter(([, value]) => value.length >= 3)
        .sort((left, right) => right[1].length - left[1].length);

    for (const [key, value] of entries) {
        next = next.split(value).join(`{{${key}}}`);
        next = next.split(escapeHtml(value)).join(`{{${key}}}`);
    }

    return next;
}

export function unfilledTemplateTokens(html: string, subject = '', ignored: string[] = []): string[] {
    const skip = new Set(ignored.map((token) => token.toLowerCase()));

    return extractTemplateTokens(subject, html).filter((token) => !skip.has(token));
}

export function removeTemplateToken(html: string, key: string): string {
    const token = key.replace(/[^a-z0-9_]/gi, '');

    if (token === '') {
        return html;
    }

    return html.replace(new RegExp(`\\{\\{\\s*${token}\\s*\\}\\}`, 'gi'), '');
}

export function highlightUnfilledTokens(html: string): string {
    return html.replace(
        COMPOSE_TOKEN_PATTERN,
        (token) => `<mark data-unfilled-token="1" style="background:#fef3c7;color:#92400e;padding:0 2px;border-radius:3px;">${token}</mark>`,
    );
}

export function knownNamesInBody(html: string, names: string[]): string[] {
    const text = html.replace(/<[^>]+>/g, ' ');

    return names
        .map((name) => name.trim())
        .filter((name) => name.length >= 3 && text.toLowerCase().includes(name.toLowerCase()));
}

function escapeHtml(value: string): string {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}
