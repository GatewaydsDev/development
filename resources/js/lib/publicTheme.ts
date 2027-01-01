export const publicThemeKeys = [
    'gateway',
    'ocean',
    'sunset',
    'violet',
    'slate',
] as const;

export type PublicTheme = (typeof publicThemeKeys)[number];

export const publicThemeStorageKey = 'gateway-public-theme';

export const publicThemes: Array<{
    key: PublicTheme;
    labelKey: string;
    swatches: [string, string, string];
}> = [
    {
        key: 'gateway',
        labelKey: 'publicTheme.gateway',
        swatches: ['#111827', '#3FCF8E', '#047857'],
    },
    {
        key: 'ocean',
        labelKey: 'publicTheme.ocean',
        swatches: ['#0b1f33', '#38bdf8', '#0369a1'],
    },
    {
        key: 'sunset',
        labelKey: 'publicTheme.sunset',
        swatches: ['#1c1410', '#fb923c', '#c2410c'],
    },
    {
        key: 'violet',
        labelKey: 'publicTheme.violet',
        swatches: ['#1a1428', '#a78bfa', '#6d28d9'],
    },
    {
        key: 'slate',
        labelKey: 'publicTheme.slate',
        swatches: ['#0f172a', '#cbd5e1', '#475569'],
    },
];

export function normalizePublicTheme(value: string | null | undefined): PublicTheme {
    return publicThemeKeys.includes(value as PublicTheme)
        ? (value as PublicTheme)
        : 'gateway';
}

export function getStoredPublicTheme(): PublicTheme {
    if (typeof window === 'undefined') {
        return 'gateway';
    }

    return normalizePublicTheme(
        window.localStorage.getItem(publicThemeStorageKey),
    );
}

export function applyPublicTheme(theme: PublicTheme) {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.dataset.publicTheme = theme;
}

export function setPublicTheme(theme: PublicTheme) {
    const nextTheme = normalizePublicTheme(theme);

    applyPublicTheme(nextTheme);

    if (typeof window !== 'undefined') {
        window.localStorage.setItem(publicThemeStorageKey, nextTheme);
        window.dispatchEvent(new Event('gateway-public-theme'));
    }
}

if (typeof window !== 'undefined') {
    applyPublicTheme(getStoredPublicTheme());
}
