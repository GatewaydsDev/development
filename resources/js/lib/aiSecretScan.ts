const RULES: Array<[string, RegExp]> = [
    ['private_key', /-----BEGIN [A-Z ]*PRIVATE KEY-----/],
    ['aws_access_key', /\bAKIA[0-9A-Z]{16}\b/],
    ['github_token', /\bgh[pousr]_[A-Za-z0-9]{20,}\b/],
    ['slack_token', /\bxox[baprs]-[A-Za-z0-9-]{10,}\b/],
    ['provider_key', /\bsk-[A-Za-z0-9]{20,}\b/],
    ['bearer_token', /\bbearer\s+[A-Za-z0-9\-._~+/]{20,}/i],
    ['assigned_secret', /\b(?:password|passwd|secret|api[_-]?key|token)\b\s*[:=]\s*\S{6,}/i],
    ['ssn', /\b\d{3}-\d{2}-\d{4}\b/],
];

function entropy(value: string): number {
    const counts = new Map<string, number>();

    for (const character of value) {
        counts.set(character, (counts.get(character) ?? 0) + 1);
    }

    let score = 0;

    for (const count of counts.values()) {
        const probability = count / value.length;
        score -= probability * Math.log2(probability);
    }

    return score;
}

export function findSecret(text: string): string | null {
    for (const [name, pattern] of RULES) {
        if (pattern.test(text)) {
            return name;
        }
    }

    const tokens = text.match(/\b[A-Za-z0-9+/=_-]{28,}\b/g) ?? [];

    for (const token of tokens) {
        if (entropy(token) >= 4.2) {
            return 'high_entropy';
        }
    }

    return null;
}
