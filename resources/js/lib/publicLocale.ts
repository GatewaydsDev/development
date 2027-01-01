export type PublicLocaleCode = 'en' | 'es';

const PUBLIC_PATHS = [
    '/',
    '/about',
    '/certifications',
    '/contact',
    '/register-request',
    '/privacy-policy',
    '/terms-and-conditions',
    '/sms-opt-in',
];

export function publicLocaleFromPath(
    pathname = typeof window === 'undefined' ? '/' : window.location.pathname,
): PublicLocaleCode {
    return pathname === '/es' || pathname.startsWith('/es/') ? 'es' : 'en';
}

export function stripPublicLocale(pathname: string): string {
    if (pathname === '/es') {
        return '/';
    }

    if (pathname.startsWith('/es/')) {
        return pathname.slice(3) || '/';
    }

    return pathname || '/';
}

export function isPublicPath(pathname: string): boolean {
    const path = stripPublicLocale(pathname.split('#')[0] ?? pathname);

    return PUBLIC_PATHS.includes(path) || path.startsWith('/services/');
}

export function publicHref(path: string): string {
    if (
        path.startsWith('mailto:') ||
        path.startsWith('tel:') ||
        path.startsWith('#')
    ) {
        return path;
    }

    if (path.startsWith('http://') || path.startsWith('https://')) {
        try {
            const url = new URL(path);

            if (
                typeof window !== 'undefined' &&
                url.origin === window.location.origin
            ) {
                return publicHref(`${url.pathname}${url.search}${url.hash}`);
            }
        } catch {
            return path;
        }

        return path;
    }

    const hashIndex = path.indexOf('#');
    const hash = hashIndex >= 0 ? path.slice(hashIndex) : '';
    const withoutHash = hashIndex >= 0 ? path.slice(0, hashIndex) : path;
    const [rawPath, query = ''] = withoutHash.split('?');
    const normalized = rawPath.startsWith('/') ? rawPath : `/${rawPath}`;

    if (!isPublicPath(normalized) && normalized !== '/') {
        return path;
    }

    const locale = publicLocaleFromPath();
    const stripped = stripPublicLocale(normalized);
    const localized =
        locale === 'es' ? (stripped === '/' ? '/es' : `/es${stripped}`) : stripped;

    return `${localized}${query ? `?${query}` : ''}${hash}`;
}

export function localizedPublicUrl(locale: PublicLocaleCode): string {
    const stripped = stripPublicLocale(window.location.pathname);
    const nextPath =
        locale === 'es' ? (stripped === '/' ? '/es' : `/es${stripped}`) : stripped;

    return `${nextPath}${window.location.search}${window.location.hash}`;
}

export function isPublicRoute(name: string): boolean {
    return Boolean(route().current(name) || route().current(`es.${name}`));
}
