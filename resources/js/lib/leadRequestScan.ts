export type RequestKeyword = {
    term: string;
    group: string;
    aliases: string[];
};

export type RequestFinding = {
    term: string;
    group: string;
    excerpt: string;
    status: 'pending' | 'approved' | 'dismissed';
};

type Span = { start: number; end: number };

export function plainRequest(html: string | null | undefined): string {
    const text = (html ?? '')
        .replace(/<br\s*\/?>/gi, '\n')
        .replace(/<\/p>/gi, '\n')
        .replace(/<[^>]+>/g, ' ')
        .replace(/&nbsp;/gi, ' ')
        .replace(/&amp;/gi, '&')
        .replace(/&lt;/gi, '<')
        .replace(/&gt;/gi, '>')
        .replace(/&quot;/gi, '"')
        .replace(/&#039;/gi, "'")
        .replace(/[\u2018\u2019\u2032]/g, "'")
        .replace(/[\u201C\u201D\u2033]/g, '"')
        .replace(/\u00D7/g, 'x')
        .replace(/[ \t]+/g, ' ');

    return text.trim();
}

function spans(haystack: string, alias: string): Span[] {
    const term = alias.trim().toLowerCase();

    if (term.length < 3) {
        return [];
    }

    const pattern = new RegExp(`(?<![a-z0-9])${term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}s?(?![a-z0-9])`, 'giu');
    const found: Span[] = [];
    let match = pattern.exec(haystack);

    while (match) {
        found.push({ start: match.index, end: match.index + match[0].length });
        match = pattern.exec(haystack);
    }

    return found;
}

function covered(span: Span, others: Span[]): boolean {
    const length = span.end - span.start;

    return others.some((other) => span.start >= other.start && span.end <= other.end && length <= other.end - other.start);
}

function excerpt(text: string, start: number, end: number): string {
    let from = start;

    while (from > 0 && start - from < 90) {
        const previous = text[from - 1];

        if (previous === '\n' || previous === '.' || previous === '!' || previous === '?') {
            break;
        }

        from -= 1;
    }

    let to = end;

    while (to < text.length && to - end < 90) {
        const current = text[to];

        if (current === '\n' || current === '.' || current === '!' || current === '?') {
            break;
        }

        to += 1;
    }

    let snippet = text.slice(from, to).replace(/\s+/g, ' ').trim().replace(/^[-–—\s]+|[-–—\s]+$/g, '');

    if (snippet.length > 180) {
        snippet = `${snippet.slice(0, 177).trimEnd()}…`;
    }

    return snippet;
}

const doorSize = String.raw`(?:\d+\s*'\s*-\s*\d+\s*"|\d+(?:\.\d+)?\s*")\s*x\s*(?:\d+\s*'\s*-\s*\d+\s*"|\d+(?:\.\d+)?\s*")`;

function sliceTerm(source: string, start: number, end: number): string {
    let term = source.slice(start, end).replace(/\s+/g, ' ').trim().replace(/^[.;\s]+|[.;\s]+$/g, '');

    if (term.length > 240) {
        term = `${term.slice(0, 237).trimEnd()}…`;
    }

    return term;
}

function addPattern(hits: Array<{ term: string; group: string; start: number; end: number }>, source: string, pattern: RegExp, group: string, term?: string) {
    let match = pattern.exec(source);

    while (match) {
        const start = match.index;
        const end = start + match[0].length;
        const label = term ?? sliceTerm(source, start, end).toLowerCase();

        if (label !== '') {
            hits.push({ term: label, group, start, end });
        }

        if (match[0].length === 0) {
            pattern.lastIndex += 1;
        }

        match = pattern.exec(source);
    }
}

/** Counts, sizes, ratings, and hardware written the way a customer asks for a door. */
function specificationHits(source: string): Array<{ term: string; group: string; start: number; end: number }> {
    const hits: Array<{ term: string; group: string; start: number; end: number }> = [];

    addPattern(hits, source, new RegExp(String.raw`\d+\s+(?:complete\s+)?(?:hollow\s+metal|metal|hm)\s+door\s+assembl(?:y|ies)(?:\s*:\s*(?:\d+\s+at\s+${doorSize}(?:\s*(?:,|and)\s*)?)+)?`, 'giu'), 'Assemblies');
    addPattern(hits, source, /\bnot\s+fire\s+rated\b|\bnon[-\s]?fire\s+rated\b|\b\d+\s*(?:minute|min)\.?\s+fire\s+rated\b|\bfire\s+rated\b/giu, 'Rating');
    addPattern(hits, source, /\bwelded\s+frames?(?:\s+with\s+drywall\s+returns?)?/giu, 'Frames');
    addPattern(hits, source, /\bdrywall\s+returns?\b/giu, 'Frames');
    addPattern(hits, source, /\bseamless\s+(?:door\s+)?edges?\b/giu, 'Door edges');
    addPattern(hits, source, /\bperimeter\s+sound\s+seals?\b/giu, 'Hardware');
    addPattern(hits, source, /\bsound\s+seals?\b/giu, 'Hardware');
    addPattern(hits, source, /\bautomatic\s+door\s+bottoms?\b/giu, 'Hardware');
    addPattern(hits, source, /\bdoor\s+bottoms?\b/giu, 'Hardware');
    addPattern(hits, source, /\bcam[-\s]lift\s+hinges?\b/giu, 'Hardware', 'cam-lift hinges');
    addPattern(hits, source, /\bsurface[-\s]mounted\s+closers?\b/giu, 'Hardware', 'surface-mounted closers');
    addPattern(hits, source, /\bpassage[-\s]function\s+locksets?\b|\bpassage\s+locksets?\b/giu, 'Hardware', 'passage-function locksets');

    const vision = /\bvision\s+lites?\b(?!\s+included)/giu;
    let visionMatch = vision.exec(source);

    while (visionMatch) {
        const start = visionMatch.index;
        let region = source.slice(start, start + 220);
        const blank = region.indexOf('\n\n');

        if (blank >= 0) {
            region = region.slice(0, blank);
        }

        let end = start + visionMatch[0].length;
        let sizeLabel = '';
        const sizeMatch = region.match(/\d+(?:\.\d+)?\s*"\s*x\s*\d+(?:\.\d+)?\s*"/iu);

        if (sizeMatch && sizeMatch.index !== undefined) {
            end = Math.max(end, start + sizeMatch.index + sizeMatch[0].length);
            sizeLabel = ` ${sizeMatch[0].replace(/\s+/g, ' ').trim()}`;
        }

        let shape = '';
        const shapePattern = /\b(?:rectangular|porthole)\b/giu;
        let shapeMatch = shapePattern.exec(region);
        let lastShape: RegExpExecArray | null = null;

        while (shapeMatch) {
            lastShape = shapeMatch;
            shapeMatch = shapePattern.exec(region);
        }

        if (lastShape) {
            end = Math.max(end, start + lastShape.index + lastShape[0].length);
            const lower = region.toLowerCase();
            const hasRectangular = lower.includes('rectangular');
            const hasPorthole = lower.includes('porthole');
            shape = hasRectangular && hasPorthole ? ', rectangular or porthole' : hasPorthole ? ', porthole' : ', rectangular';
        }

        hits.push({ term: `vision lite${sizeLabel}${shape}`, group: 'Vision', start, end });

        if (visionMatch[0].length === 0) {
            vision.lastIndex += 1;
        }

        visionMatch = vision.exec(source);
    }

    const stc = /\bSTC\s*\d{2}(?:\s*-\s*\d{2})?/giu;
    let stcMatch = stc.exec(source);

    while (stcMatch) {
        const start = stcMatch.index;
        let end = start + stcMatch[0].length;
        let rating = stcMatch[0].replace(/\s+/g, ' ').trim().toUpperCase().replace(/\s*-\s*/g, '-');
        const ahead = source.slice(end, end + 140);
        const astm = ahead.match(/\bASTM\s+[A-Z]\d+(?:\s*\/\s*[A-Z]\d+)*/iu);
        let term = rating;

        if (astm && astm.index !== undefined) {
            end = end + astm.index + astm[0].length;
            term = `${rating}, tested per ${astm[0].replace(/\s+/g, ' ').trim().toUpperCase()}`;
        }

        hits.push({ term, group: 'Acoustic', start, end });
        stcMatch = stc.exec(source);
    }

    return hits;
}

/** Read a request and keep the specific keyword when a shorter word sits inside it. */
export function scanRequest(html: string | null | undefined, catalog: RequestKeyword[], decisions: Record<string, RequestFinding['status']> = {}): RequestFinding[] {
    const plain = plainRequest(html);

    if (plain === '') {
        return [];
    }

    const haystack = plain.toLowerCase();
    const byTerm = new Map<string, { group: string; spans: Span[]; longest: number; canonical: boolean }>();

    catalog.forEach((entry) => {
        entry.aliases.forEach((alias) => {
            const canonical = alias.trim().toLowerCase() === entry.term.toLowerCase();

            spans(haystack, alias).forEach((span) => {
                const current = byTerm.get(entry.term) ?? { group: entry.group, spans: [], longest: 0, canonical: false };
                current.spans.push(span);
                current.longest = Math.max(current.longest, span.end - span.start);
                current.canonical = current.canonical || canonical;
                byTerm.set(entry.term, current);
            });
        });
    });

    specificationHits(plain).forEach((hit) => {
        const current = byTerm.get(hit.term) ?? { group: hit.group, spans: [], longest: 0, canonical: false };
        current.group = hit.group;
        current.spans.push({ start: hit.start, end: hit.end });
        current.longest = Math.max(current.longest, hit.end - hit.start);
        current.canonical = true;
        byTerm.set(hit.term, current);
    });

    const ordered = [...byTerm.entries()].sort((left, right) => {
        if (left[1].longest !== right[1].longest) {
            return right[1].longest - left[1].longest;
        }

        return Number(right[1].canonical) - Number(left[1].canonical);
    });

    const coveredSpans: Span[] = [];
    const pieces = passages(plain);
    const grouped = new Map<number, RequestFinding>();

    ordered.forEach(([, info]) => {
        const free = info.spans.filter((span) => !covered(span, coveredSpans));

        if (free.length === 0) {
            return;
        }

        coveredSpans.push(...info.spans);
        const piece = pieces.find((passage) => free[0].start >= passage.start && free[0].start < passage.end);
        const text = piece?.text ?? excerpt(plain, free[0].start, free[0].end);
        const key = piece?.start ?? free[0].start;

        if (text === '' || grouped.has(key)) {
            return;
        }

        const status = decisions[text] ?? 'pending';
        grouped.set(key, {
            term: text,
            group: info.group,
            excerpt: text,
            status: status === 'approved' || status === 'dismissed' ? status : 'pending',
        });
    });

    return [...grouped.entries()].sort((left, right) => left[0] - right[0]).map(([, item]) => item);
}

export function mergeSelectedRequests(message: string | null | undefined, scanned: RequestFinding[], saved: RequestFinding[]): RequestFinding[] {
    const known = new Set(scanned.map((item) => item.term.replace(/\s+/g, ' ').trim()));
    const plain = plainRequest(message).replace(/\s+/g, ' ').trim();
    const extra: RequestFinding[] = [];

    saved.forEach((item) => {
        const term = item.term.replace(/\s+/g, ' ').trim();

        if (item.group !== 'Selected' || term.length < 3 || known.has(term) || !plain.includes(term)) {
            return;
        }

        known.add(term);
        extra.push({
            term,
            group: 'Selected',
            excerpt: term,
            status: item.status,
        });
    });

    return [...scanned, ...extra];
}

function passages(source: string): Array<{ start: number; end: number; text: string }> {
    const lines = source.split('\n');
    const result: Array<{ start: number; end: number; text: string }> = [];
    let offset = 0;
    let current: { start: number; end: number; text: string } | null = null;

    lines.forEach((line, index) => {
        const trimmed = line.trim();

        if (trimmed === '') {
            if (current) {
                result.push(current);
                current = null;
            }
        } else {
            const continuation = current !== null && (/^[([]/u.test(trimmed) || /^[a-z]/u.test(trimmed));
            const leading = line.length - line.trimStart().length;

            if (!current || !continuation) {
                if (current) {
                    result.push(current);
                }

                current = { start: offset + leading, end: offset + line.length, text: trimmed };
            } else {
                current = { ...current, end: offset + line.length, text: `${current.text}\n${trimmed}` };
            }
        }

        offset += line.length + (index === lines.length - 1 ? 0 : 1);
    });

    if (current) {
        result.push(current);
    }

    return result;
}
