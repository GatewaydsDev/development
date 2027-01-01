import { PageProps } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';

type PublicSeo = {
    titles: { en: string; es: string };
    descriptions: { en: string; es: string };
    canonical: string;
    image: string;
    imageAlt: string;
    imageWidth: number;
    imageHeight: number;
    locale: 'en' | 'es';
    heading: string;
    summary: string;
    alternates: { en: string; es: string; xDefault: string };
    jsonLd: string;
};

const configuredAppName = import.meta.env.VITE_APP_NAME?.trim();
const appName =
    configuredAppName && configuredAppName !== 'Laravel'
        ? configuredAppName
        : 'Gateway Door Systems';

export default function PublicSeoHead() {
    const { publicSeo } = usePage<PageProps<{ publicSeo?: PublicSeo | null }>>()
        .props;
    const { i18n } = useTranslation();

    if (!publicSeo) {
        return null;
    }

    const language = i18n.resolvedLanguage?.startsWith('es') ||
        i18n.language.startsWith('es')
        ? 'es'
        : 'en';
    const title = publicSeo.titles[language];
    const description = publicSeo.descriptions[language];
    const socialTitle = `${title} - ${appName}`;
    const locale = language === 'es' ? 'es_ES' : 'en_US';

    return (
        <Head title={title}>
            <meta head-key="description" name="description" content={description} />
            <meta head-key="robots" name="robots" content="index, follow" />
            <link head-key="canonical" rel="canonical" href={publicSeo.canonical} />
            <link
                head-key="hreflang-en"
                rel="alternate"
                hrefLang="en"
                href={publicSeo.alternates.en}
            />
            <link
                head-key="hreflang-es"
                rel="alternate"
                hrefLang="es"
                href={publicSeo.alternates.es}
            />
            <link
                head-key="hreflang-default"
                rel="alternate"
                hrefLang="x-default"
                href={publicSeo.alternates.xDefault}
            />
            <meta head-key="og:locale" property="og:locale" content={locale} />
            <meta
                head-key="og:locale:alternate"
                property="og:locale:alternate"
                content={language === 'es' ? 'en_US' : 'es_ES'}
            />
            <meta head-key="og:type" property="og:type" content="website" />
            <meta
                head-key="og:site_name"
                property="og:site_name"
                content="Gateway Door Systems"
            />
            <meta head-key="og:title" property="og:title" content={socialTitle} />
            <meta
                head-key="og:description"
                property="og:description"
                content={description}
            />
            <meta head-key="og:url" property="og:url" content={publicSeo.canonical} />
            <meta head-key="og:image" property="og:image" content={publicSeo.image} />
            <meta
                head-key="og:image:alt"
                property="og:image:alt"
                content={publicSeo.imageAlt}
            />
            <meta
                head-key="og:image:width"
                property="og:image:width"
                content={String(publicSeo.imageWidth)}
            />
            <meta
                head-key="og:image:height"
                property="og:image:height"
                content={String(publicSeo.imageHeight)}
            />
            <meta head-key="twitter:card" name="twitter:card" content="summary_large_image" />
            <meta head-key="twitter:title" name="twitter:title" content={socialTitle} />
            <meta
                head-key="twitter:description"
                name="twitter:description"
                content={description}
            />
            <meta head-key="twitter:image" name="twitter:image" content={publicSeo.image} />
            <script
                head-key="ldjson"
                type="application/ld+json"
                dangerouslySetInnerHTML={{ __html: publicSeo.jsonLd }}
            />
        </Head>
    );
}
