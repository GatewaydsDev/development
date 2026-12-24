import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import Lenis from 'lenis';
import i18n from '@/i18n';
import { HeroDoorScene, type HeroPin } from '@/lib/heroDoorScene';

gsap.registerPlugin(ScrollTrigger);

type MountHeroOptions = {
    canvas: HTMLCanvasElement;
    pin: HTMLElement;
    copy: HTMLElement;
    lines: HTMLElement[];
    mobile: boolean;
    welcome: string;
    onPins: (pins: HeroPin[]) => void;
    onReady: () => void;
};

export type HeroExperience = {
    stop: () => void;
    setWelcome: (label: string) => void;
};

export function mountHeroExperience(options: MountHeroOptions): HeroExperience {
    const scene = new HeroDoorScene({
        canvas: options.canvas,
        mobile: options.mobile,
        welcome: options.welcome,
        onPins: options.onPins,
    });
    const lenis = options.mobile
        ? null
        : new Lenis({
            lerp: 0.09,
            anchors: true,
            allowNestedScroll: true,
            stopInertiaOnNavigate: true,
        });
    const syncContactScroll = () => {
        if (!lenis) {
            return;
        }

        if (document.documentElement.hasAttribute('data-contact-open')) {
            lenis.stop();
        } else {
            lenis.start();
        }
    };
    const contactObserver = new MutationObserver(syncContactScroll);

    if (lenis) {
        contactObserver.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['data-contact-open'],
        });
        syncContactScroll();
        lenis.on('scroll', () => ScrollTrigger.update());
    }

    const tick = (time: number) => {
        lenis?.raf(time * 1000);
        scene.render(time);
    };
    gsap.ticker.add(tick);
    gsap.ticker.lagSmoothing(0);

    const headerOffset = () => {
        const header = document.querySelector('header');

        return Math.round(header?.getBoundingClientRect().height ?? 0);
    };
    const trigger = ScrollTrigger.create({
        trigger: options.pin,
        start: () => `top top+=${headerOffset()}`,
        end: options.mobile ? '+=140%' : '+=210%',
        pin: true,
        pinSpacing: true,
        scrub: options.mobile ? 0.35 : 0.6,
        anticipatePin: 1,
        onUpdate: (self) => {
            scene.setProgress(self.progress);
            options.copy.style.opacity = String(1 - smooth(span(self.progress, 0.22, 0.5)));
        },
    });
    const spacer = options.pin.parentElement;

    if (spacer?.classList.contains('pin-spacer')) {
        spacer.style.backgroundColor = '#0F172A';
        spacer.style.maxWidth = '100%';
        spacer.style.overflow = 'hidden';
    }

    const intro = gsap.from(options.lines.flatMap((line) => line.firstElementChild ? [line.firstElementChild] : []), {
        y: 36,
        opacity: 0,
        duration: 0.9,
        stagger: 0.12,
        ease: 'power3.out',
        delay: 0.15,
    });

    const onPointer = (event: PointerEvent) => {
        const bounds = options.pin.getBoundingClientRect();
        scene.setPointer(
            ((event.clientX - bounds.left) / bounds.width) * 2 - 1,
            ((event.clientY - bounds.top) / bounds.height) * 2 - 1,
        );
    };
    const onLeave = () => scene.setPointer(0, 0);
    if (!options.mobile) {
        options.pin.addEventListener('pointermove', onPointer);
        options.pin.addEventListener('pointerleave', onLeave);
    }

    let lastWidth = 0;
    let lastHeight = 0;
    const onResize = () => {
        const width = options.pin.clientWidth;
        const height = options.pin.clientHeight;
        scene.resize();

        if (width === lastWidth && height === lastHeight) {
            return;
        }

        lastWidth = width;
        lastHeight = height;
        ScrollTrigger.refresh();
    };
    const resizeObserver = new ResizeObserver(onResize);
    resizeObserver.observe(options.pin);
    window.addEventListener('resize', onResize);
    window.visualViewport?.addEventListener('resize', onResize);
    window.addEventListener('orientationchange', onResize);
    scene.resize();
    options.onReady();

    const applyWelcome = () => {
        scene.setWelcome(i18n.t('publicSite.hero.welcome', { ns: 'home' }));
    };
    i18n.on('languageChanged', applyWelcome);
    applyWelcome();

    return {
        stop: () => {
            i18n.off('languageChanged', applyWelcome);
            options.pin.removeEventListener('pointermove', onPointer);
            options.pin.removeEventListener('pointerleave', onLeave);
            resizeObserver.disconnect();
            window.removeEventListener('resize', onResize);
            window.visualViewport?.removeEventListener('resize', onResize);
            window.removeEventListener('orientationchange', onResize);
            intro.kill();
            trigger.kill();
            contactObserver.disconnect();
            document.documentElement.removeAttribute('data-contact-open');
            lenis?.destroy();
            gsap.ticker.remove(tick);
            gsap.ticker.lagSmoothing(500, 33);
            scene.dispose();
        },
        setWelcome: (label: string) => {
            scene.setWelcome(label);
        },
    };
}

export function webglAvailable(): boolean {
    try {
        const canvas = document.createElement('canvas');

        return Boolean(canvas.getContext('webgl2') || canvas.getContext('webgl'));
    } catch {
        return false;
    }
}

function span(value: number, start: number, end: number) {
    return Math.min(1, Math.max(0, (value - start) / (end - start)));
}

function smooth(value: number) {
    return value * value * (3 - 2 * value);
}
