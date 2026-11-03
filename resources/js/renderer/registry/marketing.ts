import { AboutPage } from '@site/pages/marketing/AboutPage';
import { PoliciesPage } from '@site/pages/marketing/PoliciesPage';
import { marketingPageSchema, type MarketingPageProps } from '@site/marketing/schema';
import { defineEntry, type Registry } from './types';

type MarketingPage = MarketingPageProps['chrome']['current'];

const BASE = 'https://theralink.test';

/** Props shaped like App\Http\Resources\Site\Marketing\{MarketingChrome,MarketingSeo} produce. */
export function marketingFixture(page: MarketingPage): MarketingPageProps {
    return {
        chrome: {
            links: {
                home: `${BASE}/en/home`,
                about: `${BASE}/en/about`,
                blog: `${BASE}/en/blog`,
                policies: `${BASE}/en/policies`,
                contact: `${BASE}/en/contact`,
                signIn: `${BASE}/login`,
                locales: { en: `${BASE}/en/${page}`, ar: `${BASE}/ar/${page}` },
            },
            contact: { phoneE164: '+96170063104', phoneDisplay: '+961 70 063 104', email: 'info@theralink.cloud', instagramUrl: 'https://www.instagram.com/theralink.lb' },
            current: page,
            assetVersion: '1',
        },
        seo: {
            themeColor: page === 'home' ? '#FAFBFD' : '#0A1F2E',
            canonical: `${BASE}/en/${page}`,
            alternates: { en: `${BASE}/en/${page}`, ar: `${BASE}/ar/${page}`, 'x-default': `${BASE}/en/${page}` },
            image: { url: `${BASE}/Images/homepage.webp`, width: 1672, height: 941 },
            siteName: 'TheraLink',
            siteUrl: BASE,
            logoUrl: `${BASE}/Images/Logo-dashboards.webp`,
            sameAs: ['https://www.instagram.com/theralink.lb'],
            verification: { google: null, bing: null },
            fonts: [`${BASE}/fonts/manrope/manrope-latin-wght-normal.woff2`],
        },
    };
}

/** Track B: marketing pages (8-react-only-frontend-plan.md). Server-rendered by SitePage::make. */
export const registry: Registry = {
    'marketing.about': defineEntry({ component: AboutPage, schema: marketingPageSchema, fixture: marketingFixture('about') }),
    'marketing.policies': defineEntry({ component: PoliciesPage, schema: marketingPageSchema, fixture: marketingFixture('policies') }),
};
