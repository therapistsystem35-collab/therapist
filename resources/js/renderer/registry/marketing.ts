import { AboutPage } from '@site/pages/marketing/AboutPage';
import { ContactPage } from '@site/pages/marketing/ContactPage';
import { HomePage } from '@site/pages/marketing/HomePage';
import { PoliciesPage } from '@site/pages/marketing/PoliciesPage';
import { contactPageSchema, homePageSchema, marketingPageSchema, type ContactPageProps, type HomePageProps, type MarketingPageProps } from '@site/marketing/schema';
import { SITE_ASSETS } from '@site/head/assets';
import { marketingHead } from '@site/head/marketing';
import { defineEntry, type Registry } from './types';

type MarketingPage = MarketingPageProps['chrome']['current'];

const BASE = 'https://theralink.test';

/** Props shaped like App\Http\Resources\Site\SiteChromeResource and Site\Marketing\MarketingSeo produce. */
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
            icons: [
                { rel: 'icon', type: 'image/x-icon', href: `${BASE}/favicon.ico?v=2`, sizes: 'any' },
                { rel: 'icon', type: 'image/png', href: `${BASE}/favicon-32x32.png?v=2`, sizes: '32x32' },
                { rel: 'icon', type: 'image/png', href: `${BASE}/favicon-192x192.png?v=2`, sizes: '192x192' },
                { rel: 'apple-touch-icon', href: `${BASE}/apple-touch-icon.png?v=2` },
            ],
            preloadImages: page === 'home'
                ? [
                    { href: `${BASE}/Images/homepage.webp`, type: 'image/webp' },
                    { href: `${BASE}/Images/spin-images/patient records.webp`, type: 'image/webp' },
                ]
                : [],
            fonts: [`${BASE}/fonts/manrope/manrope-latin-wght-normal.woff2`],
        },
    };
}

/** App\Http\Resources\Site\Marketing\HomePageProps for two plans (one discounted yearly) and an open waiting list. */
export function homeFixture(): HomePageProps {
    return {
        ...marketingFixture('home'),
        plans: {
            periods: [1, 12],
            plans: [
                {
                    id: 1,
                    name: 'Starter',
                    recommended: false,
                    contactOnly: false,
                    tier: 'starter',
                    maxPatients: 50,
                    storage: '1 GB',
                    periods: {
                        '1': { available: true, price: '$19', originalPrice: null, supporting: null, discount: null },
                        '12': { available: false, price: '$17', originalPrice: null, supporting: null, discount: null },
                    },
                },
                {
                    id: 2,
                    name: 'Basic',
                    recommended: true,
                    contactOnly: false,
                    tier: 'basic',
                    maxPatients: 200,
                    storage: '5 GB',
                    periods: {
                        '1': { available: true, price: '$39', originalPrice: null, supporting: null, discount: null },
                        '12': { available: true, price: '$31', originalPrice: '$35', supporting: 'billed annually · $372', discount: { label: '10% off', expiry: 'Valid until Dec 31, 2026' } },
                    },
                },
            ],
        },
        waitingList: {
            action: `${BASE}/waiting-list`,
            phoneCountriesUrl: `${BASE}/waiting-list/phone-countries`,
            limits: { fullName: 120, phone: 30, email: 254 },
        },
    };
}

/** App\Http\Resources\Site\Marketing\ContactPageProps after a no-JS post that failed validation. */
export function contactFixture(): ContactPageProps {
    return {
        ...marketingFixture('contact'),
        form: {
            action: `${BASE}/en/contact`,
            csrfToken: 'fixture-csrf',
            token: 'fixture-token',
            enquiryTypes: ['request_access', 'plans_and_pricing', 'other'],
            contactEmail: 'info@theralink.cloud',
            privacyUrl: `${BASE}/en/policies#privacy`,
            phoneCountries: [
                { iso: 'LB', name: 'Lebanon', dial: '961', label: 'Lebanon +961', example: '+961 12 345 678', flag: 'https://flagcdn.com/w40/lb.png' },
                { iso: 'US', name: 'United States', dial: '1', label: 'United States +1', example: '+1 12 345 678', flag: 'https://flagcdn.com/w40/us.png' },
            ],
            phone: { iso: 'LB', local: '' },
            values: { name: 'Jane Therapist', email: 'jane@example.com', subject: 'Clinic onboarding' },
            errors: { message: 'Add a bit more detail.' },
            success: null,
            error: null,
        },
    };
}

/** Marketing pages. Server-rendered by SitePage::make. */
export const registry: Registry = {
    'marketing.contact': defineEntry({ component: ContactPage, schema: contactPageSchema, fixture: contactFixture(), head: marketingHead, assets: SITE_ASSETS.contact }),
    'marketing.home': defineEntry({ component: HomePage, schema: homePageSchema, fixture: homeFixture(), head: marketingHead, assets: SITE_ASSETS.home }),
    'marketing.about': defineEntry({ component: AboutPage, schema: marketingPageSchema, fixture: marketingFixture('about'), head: marketingHead, assets: SITE_ASSETS.about }),
    'marketing.policies': defineEntry({ component: PoliciesPage, schema: marketingPageSchema, fixture: marketingFixture('policies'), head: marketingHead, assets: SITE_ASSETS.policies }),
};
