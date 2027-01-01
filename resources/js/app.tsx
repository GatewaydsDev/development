import '../css/app.css';
import '../css/dashboard-theme-overrides.css';
import '../css/public-theme.css';
import '../css/object-inspector.css';
import './i18n';
import { applyPublicTheme, getStoredPublicTheme } from '@/lib/publicTheme';

applyPublicTheme(getStoredPublicTheme());

import PageSkeleton from '@/Components/PageSkeleton';
import SavingNotice from '@/Components/SavingNotice';
import SystemUpdatingNotice from '@/Components/SystemUpdatingNotice';
import { ThemeProvider } from '@/Components/ThemeProvider';
import { Toaster } from '@/Components/ui/sonner';
import { TooltipProvider } from '@/Components/ui/tooltip';
import { realtimeSocketId } from '@/lib/echo';
import { requestValidationScroll } from '@/lib/scrollToValidationError';
import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

const configuredAppName = import.meta.env.VITE_APP_NAME?.trim();
const appName = configuredAppName && configuredAppName !== 'Laravel'
    ? configuredAppName
    : 'Gateway Door Systems';

document.addEventListener(
    'submit',
    () => {
        requestValidationScroll();
    },
    true,
);

router.on('invalid', () => {
    requestValidationScroll();
});

router.on('before', (event) => {
    const socketId = realtimeSocketId();

    if (!socketId) {
        return;
    }

    event.detail.visit.headers = {
        ...event.detail.visit.headers,
        'X-Socket-ID': socketId,
    };
});

document.getElementById('public-seo-prerender')?.remove();

createInertiaApp({
    title: (title) => title.trim() ? `${title.trim()} - ${appName}` : appName,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.tsx`,
            import.meta.glob('./Pages/**/*.tsx'),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <ThemeProvider>
                <TooltipProvider>
                    <App {...props} />
                    <PageSkeleton />
                    <SavingNotice />
                    <SystemUpdatingNotice />
                    <Toaster />
                </TooltipProvider>
            </ThemeProvider>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});
