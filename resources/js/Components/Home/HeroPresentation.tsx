import { Button } from '@/Components/ui/button';
import type { HeroPin } from '@/lib/heroDoorScene';
import { openContactForm } from '@/lib/contact';
import { type ImgHTMLAttributes, useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

/**
 * First paint uses this still. Replace the file, or point this path at a
 * photograph, when a custom hero render is ready.
 */
const HERO_POSTER = '/images/products/hero-door.svg';

const HOTSPOTS: HeroPin['id'][] = ['vision', 'lock', 'frame'];

function isCompactHeroViewport() {
    return window.matchMedia(
        '(max-width: 767px), (pointer: coarse), (orientation: landscape) and (max-height: 540px)',
    ).matches;
}

export default function HeroPresentation() {
    const { t, i18n } = useTranslation('home');
    const pinRef = useRef<HTMLElement>(null);
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const posterRef = useRef<HTMLImageElement>(null);
    const copyRef = useRef<HTMLDivElement>(null);
    const lineRefs = useRef<Array<HTMLDivElement | null>>([]);
    const pinNodes = useRef<Partial<Record<HeroPin['id'], HTMLButtonElement | null>>>({});
    const welcome = t('publicSite.hero.welcome');
    const welcomeRef = useRef(welcome);
    const experienceRef = useRef<{ stop: () => void; setWelcome: (label: string) => void } | null>(null);
    const [fallback, setFallback] = useState(false);
    const [compact, setCompact] = useState(() => (
        typeof window !== 'undefined' && isCompactHeroViewport()
    ));

    welcomeRef.current = welcome;

    useEffect(() => {
        const queries = [
            window.matchMedia('(max-width: 767px)'),
            window.matchMedia('(pointer: coarse)'),
            window.matchMedia('(orientation: landscape) and (max-height: 540px)'),
        ];
        const sync = () => setCompact(isCompactHeroViewport());

        sync();
        queries.forEach((media) => media.addEventListener('change', sync));
        window.addEventListener('orientationchange', sync);

        return () => {
            queries.forEach((media) => media.removeEventListener('change', sync));
            window.removeEventListener('orientationchange', sync);
        };
    }, []);

    useEffect(() => {
        experienceRef.current?.setWelcome(welcome);
    }, [welcome, i18n.language]);

    useEffect(() => {
        const pin = pinRef.current;
        const canvas = canvasRef.current;
        const poster = posterRef.current;
        const copy = copyRef.current;
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const mobile = compact;

        if (!pin || !canvas || !poster || !copy || (reduced && !mobile)) {
            setFallback(true);

            return;
        }

        setFallback(false);
        canvas.style.opacity = '0';
        poster.style.opacity = '1';

        let alive = true;
        let stop = () => {};

        void import('@/lib/heroDoorExperience').then((mod) => {
            if (!alive) {
                return;
            }

            if (!mod.webglAvailable()) {
                setFallback(true);

                return;
            }

            const experience = mod.mountHeroExperience({
                canvas,
                pin,
                copy,
                lines: lineRefs.current.filter((line): line is HTMLDivElement => line !== null),
                mobile,
                welcome: welcomeRef.current,
                onPins: (next) => {
                    next.forEach((pin) => {
                        const node = pinNodes.current[pin.id];

                        if (!node) {
                            return;
                        }

                        node.style.left = `${pin.x}px`;
                        node.style.top = `${pin.y}px`;
                        node.style.opacity = pin.visible ? '1' : '0';
                        node.style.pointerEvents = pin.visible ? 'auto' : 'none';
                        node.tabIndex = pin.visible ? 0 : -1;
                    });
                },
                onReady: () => {
                    poster.style.opacity = '0';
                    canvas.style.opacity = '1';
                },
            });
            experienceRef.current = experience;
            experience.setWelcome(welcomeRef.current);
            stop = experience.stop;
        }).catch(() => {
            if (alive) {
                setFallback(true);
            }
        });

        return () => {
            alive = false;
            experienceRef.current = null;
            stop();
        };
    }, [compact]);

    return (
        <section ref={pinRef} className="relative h-[calc(100dvh-var(--public-header-bottom,6.5625rem))] w-full max-w-full touch-pan-y overflow-hidden bg-[#0F172A] text-white">
            <img
                ref={posterRef}
                src={HERO_POSTER}
                alt={t('publicSite.hero.imageAlt')}
                width={1600}
                height={1000}
                className={`absolute inset-0 block h-full w-full object-cover object-center transition-opacity duration-700 ${fallback ? 'hero-poster-drift' : ''}`}
                {...({ fetchpriority: 'high' } as ImgHTMLAttributes<HTMLImageElement>)}
            />
            <canvas
                ref={canvasRef}
                className="absolute inset-0 block h-full w-full max-w-none opacity-0 transition-opacity duration-700"
                aria-hidden="true"
            />
            <div ref={copyRef} className="relative z-10 flex h-full items-end px-4 pt-16 pb-6 sm:items-center sm:px-6 sm:pt-16 sm:pb-0 lg:px-8 [@media(max-height:520px)]:items-center [@media(max-height:520px)]:pt-8 [@media(max-height:520px)]:pb-4">
                <div className="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#0F172A] via-[#0F172A]/80 to-transparent sm:bg-gradient-to-r sm:from-[#0F172A] sm:via-[#0F172A]/80 sm:to-[#0F172A]/15" />
                <div className="relative z-10 w-full min-w-0 max-w-3xl">
                    <div ref={(node) => { lineRefs.current[0] = node; }} className="overflow-hidden">
                        <p className="max-w-full text-balance text-xs leading-5 font-semibold tracking-[0.12em] text-[var(--public-accent)] uppercase sm:text-sm sm:leading-6 sm:tracking-[0.16em]">
                            {t('serviceArea.banner').replaceAll('-', '\u2011')}
                        </p>
                    </div>
                    <div ref={(node) => { lineRefs.current[1] = node; }} className="overflow-hidden">
                        <h1 className="mt-3 text-3xl leading-tight font-semibold tracking-tight text-white sm:mt-4 sm:text-5xl sm:leading-none lg:text-6xl [@media(max-height:520px)]:mt-2 [@media(max-height:520px)]:text-3xl [@media(max-height:520px)]:leading-tight">
                            {t('publicSite.hero.title')}
                        </h1>
                    </div>
                    <div ref={(node) => { lineRefs.current[2] = node; }} className="overflow-hidden">
                        <p className="mt-3 max-w-2xl text-base leading-6 text-white/90 sm:mt-5 sm:text-lg sm:leading-8 [@media(max-height:520px)]:mt-2 [@media(max-height:520px)]:text-sm [@media(max-height:520px)]:leading-5">
                            {t('publicSite.hero.support')}
                        </p>
                    </div>
                    <div ref={(node) => { lineRefs.current[3] = node; }} className="overflow-hidden">
                        <div className="pointer-events-auto mt-8 flex flex-col gap-3 sm:flex-row [@media(max-height:520px)]:mt-4">
                            <Button
                                type="button"
                                size="lg"
                                className="h-12 bg-[var(--public-accent)] text-[var(--public-on-accent)] hover:bg-[var(--public-accent-hover)]"
                                onClick={() => openContactForm()}
                            >
                                {t('publicSite.hero.quote')}
                            </Button>
                            <Button
                                asChild
                                size="lg"
                                variant="outline"
                                className="h-12 border-white/40 bg-white/10 text-white hover:bg-white/20 hover:text-white"
                            >
                                <a href="#doors">{t('publicSite.hero.explore')}</a>
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
            {HOTSPOTS.map((id) => (
                <button
                    key={id}
                    ref={(node) => { pinNodes.current[id] = node; }}
                    type="button"
                    tabIndex={-1}
                    className="group absolute z-20 hidden -translate-x-1/2 -translate-y-1/2 opacity-0 sm:block"
                    aria-label={t(`publicSite.hero.hotspots.${id}`)}
                >
                    <span className="block size-3 rounded-full border border-white bg-[#10B981] shadow-[0_0_0_6px_rgba(16,185,129,0.25)]" />
                    <span className="pointer-events-none absolute top-1/2 left-5 hidden -translate-y-1/2 whitespace-nowrap rounded-full bg-[#0F172A]/90 px-3 py-1 text-xs text-white group-hover:block group-focus:block">
                        {t(`publicSite.hero.hotspots.${id}`)}
                    </span>
                </button>
            ))}
        </section>
    );
}
