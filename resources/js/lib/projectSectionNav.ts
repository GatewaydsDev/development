export const projectSectionScrollClass =
    'scroll-mt-[calc(var(--app-sticky-top,4.75rem)+5.5rem)]';

export function readProjectSectionFromUrl(): string {
    if (typeof window === 'undefined') {
        return '';
    }

    return (
        new URLSearchParams(window.location.search).get('section')
        || window.location.hash.replace('#', '')
    );
}

export function prefersReducedMotion(): boolean {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

export function scrollToProjectSection(id: string): boolean {
    const node = document.getElementById(id);

    if (!node) {
        return false;
    }

    node.scrollIntoView({
        behavior: prefersReducedMotion() ? 'auto' : 'smooth',
        block: 'start',
    });

    node.classList.add('project-section-flash');
    window.setTimeout(() => {
        node.classList.remove('project-section-flash');
    }, 1400);

    return true;
}

export function rememberProjectSection(id: string): void {
    const url = new URL(window.location.href);
    url.searchParams.set('section', id);
    url.hash = '';
    window.history.replaceState(window.history.state, '', url);
}
