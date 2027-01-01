import i18n from 'i18next';
import LanguageDetector from 'i18next-browser-languagedetector';
import { initReactI18next } from 'react-i18next';

import aboutEn from './locales/en/about.json';
import authEn from './locales/en/auth.json';
import certificationsEn from './locales/en/certifications.json';
import commonEn from './locales/en/common.json';
import homeEn from './locales/en/home.json';
import legalEn from './locales/en/legal.json';
import mailEn from './locales/en/mail.json';
import securityQuizEn from './locales/en/securityQuiz.json';
import servicesEn from './locales/en/services.json';
import aboutEs from './locales/es/about.json';
import authEs from './locales/es/auth.json';
import certificationsEs from './locales/es/certifications.json';
import commonEs from './locales/es/common.json';
import homeEs from './locales/es/home.json';
import legalEs from './locales/es/legal.json';
import mailEs from './locales/es/mail.json';
import securityQuizEs from './locales/es/securityQuiz.json';
import servicesEs from './locales/es/services.json';

export const languages = [
    { code: 'en', labelKey: 'language.en', flag: '🇺🇸' },
    { code: 'es', labelKey: 'language.es', flag: '🇪🇸' },
] as const;

export type LanguageCode = (typeof languages)[number]['code'];

const pathLanguageDetector = {
    name: 'publicPath',
    lookup() {
        if (typeof window === 'undefined') {
            return undefined;
        }

        const path = window.location.pathname;

        if (path === '/es' || path.startsWith('/es/')) {
            return 'es';
        }

        if (
            path === '/' ||
            path === '/about' ||
            path === '/certifications' ||
            path === '/contact' ||
            path === '/register-request' ||
            path === '/privacy-policy' ||
            path === '/terms-and-conditions' ||
            path === '/sms-opt-in' ||
            path.startsWith('/services/')
        ) {
            return 'en';
        }

        return undefined;
    },
};

const languageDetector = new LanguageDetector();
languageDetector.addDetector(pathLanguageDetector);

i18n.use(languageDetector)
    .use(initReactI18next)
    .init({
        fallbackLng: 'en',
        supportedLngs: languages.map((language) => language.code),
        defaultNS: 'common',
        ns: ['common', 'home', 'about', 'services', 'certifications', 'mail', 'securityQuiz', 'auth', 'legal'],
        resources: {
            en: {
                common: commonEn,
                home: homeEn,
                about: aboutEn,
                services: servicesEn,
                certifications: certificationsEn,
                mail: mailEn,
                securityQuiz: securityQuizEn,
                auth: authEn,
                legal: legalEn,
            },
            es: {
                common: commonEs,
                home: homeEs,
                about: aboutEs,
                services: servicesEs,
                certifications: certificationsEs,
                mail: mailEs,
                securityQuiz: securityQuizEs,
                auth: authEs,
                legal: legalEs,
            },
        },
        detection: {
            order: ['publicPath', 'localStorage', 'navigator'],
            lookupFromPathIndex: 0,
            caches: ['localStorage'],
        },
        interpolation: {
            escapeValue: false,
        },
    });

function syncDocumentLanguage(language?: string) {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.lang = language?.startsWith('es') ? 'es' : 'en';
}

syncDocumentLanguage(i18n.resolvedLanguage || i18n.language);
i18n.on('languageChanged', syncDocumentLanguage);

const forcedPublicLanguage = pathLanguageDetector.lookup();
if (forcedPublicLanguage && i18n.language !== forcedPublicLanguage) {
    void i18n.changeLanguage(forcedPublicLanguage);
}

export default i18n;
