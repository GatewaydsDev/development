import { cn } from '@/lib/utils';
import {
    readProjectSectionFromUrl,
    rememberProjectSection,
    scrollToProjectSection,
} from '@/lib/projectSectionNav';
import { useEffect, useRef, useState } from 'react';

export type ProjectSectionNavItem = {
    id: string;
    label: string;
};

export default function ProjectSectionNav({
    items,
    onNavigate,
}: {
    items: ProjectSectionNavItem[];
    onNavigate?: (id: string) => void;
}) {
    const [active, setActive] = useState(items[0]?.id ?? '');
    const itemKey = items.map((item) => item.id).join('|');
    const itemsRef = useRef(items);
    const scrolledFromUrl = useRef(false);
    itemsRef.current = items;

    useEffect(() => {
        const id = readProjectSectionFromUrl();

        if (!id || scrolledFromUrl.current || !itemsRef.current.some((item) => item.id === id)) {
            return;
        }

        scrolledFromUrl.current = true;
        setActive(id);
        onNavigate?.(id);

        const timer = window.setTimeout(() => {
            scrollToProjectSection(id);
        }, 180);

        return () => window.clearTimeout(timer);
    }, [itemKey, onNavigate]);

    useEffect(() => {
        const nodes = itemsRef.current
            .map((item) => document.getElementById(item.id))
            .filter((node): node is HTMLElement => node !== null);

        if (nodes.length === 0 || typeof IntersectionObserver === 'undefined') {
            return;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                const visible = entries
                    .filter((entry) => entry.isIntersecting)
                    .sort((left, right) => right.intersectionRatio - left.intersectionRatio)[0];

                if (visible?.target.id) {
                    setActive(visible.target.id);
                }
            },
            {
                rootMargin: '-28% 0px -58% 0px',
                threshold: [0.12, 0.3, 0.55],
            },
        );

        nodes.forEach((node) => observer.observe(node));

        return () => observer.disconnect();
    }, [itemKey]);

    const go = (id: string) => {
        setActive(id);
        onNavigate?.(id);
        rememberProjectSection(id);
        scrollToProjectSection(id);
    };

    if (items.length === 0) {
        return null;
    }

    return (
        <nav
            aria-label="Project sections"
            className="sticky top-[var(--app-sticky-top,4.75rem)] z-20 rounded-xl border border-border bg-background/95 p-2 shadow-sm backdrop-blur"
        >
            <p className="px-1 pb-1.5 text-xs font-medium text-muted-foreground">Jump to section</p>
            <div className="flex gap-1.5 overflow-x-auto pb-0.5">
                {items.map((item) => {
                    const selected = active === item.id;

                    return (
                        <button
                            key={item.id}
                            type="button"
                            aria-current={selected ? 'true' : undefined}
                            onClick={() => go(item.id)}
                            className={cn(
                                'shrink-0 rounded-full border px-3 py-1.5 text-sm font-medium transition-colors',
                                selected
                                    ? 'border-emerald-700 bg-emerald-700 text-white'
                                    : 'border-border bg-card text-foreground hover:border-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40',
                            )}
                        >
                            {item.label}
                        </button>
                    );
                })}
            </div>
        </nav>
    );
}
