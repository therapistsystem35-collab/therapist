import { BlogArticlePage } from '@site/pages/blog/BlogArticlePage';
import { BlogIndexPage } from '@site/pages/blog/BlogIndexPage';
import { blogArticleSchema, blogIndexSchema, type BlogArticleProps, type BlogCardProps, type BlogIndexProps, type SiteChromeProps } from '@site/blog/schema';
import { SITE_ASSETS } from '@site/head/assets';
import { blogHead } from '@site/head/blog';
import { defineEntry, type Registry } from './types';

const BASE = 'https://theralink.test';

/** Props shaped like App\Http\Resources\Site\SiteChromeResource produces. */
function chromeFixture(path: string): SiteChromeProps {
    return {
        links: {
            home: `${BASE}/en/home`,
            about: `${BASE}/en/about`,
            blog: `${BASE}/en/blog`,
            policies: `${BASE}/en/policies`,
            contact: `${BASE}/en/contact`,
            signIn: `${BASE}/login`,
            locales: { en: `${BASE}/en/${path}`, ar: `${BASE}/ar/${path}` },
        },
        contact: { phoneE164: '+96170063104', phoneDisplay: '+961 70 063 104', email: 'info@theralink.cloud', instagramUrl: 'https://www.instagram.com/theralink.lb' },
        current: 'blog',
        assetVersion: '1',
        siteName: 'TheraLink',
        organization: { name: 'TheraLink', url: BASE, logo: `${BASE}/Images/Logo-dashboards.webp`, sameAs: ['https://www.instagram.com/theralink.lb'] },
    };
}

function headFixture(path: string, title: string, description: string, type: 'website' | 'article') {
    return {
        title,
        description,
        canonical: `${BASE}/en/${path}`,
        robots: 'index,follow',
        alternates: { en: `${BASE}/en/${path}`, ar: `${BASE}/ar/${path}`, 'x-default': `${BASE}/en/${path}` },
        type,
        image: type === 'article' ? { url: `${BASE}/media/blog/p1/i1/hero.webp`, width: 1600, height: 1067 } : null,
        themeColor: '#FAFBFD',
        verification: { google: null, bing: null },
        feed: { url: `${BASE}/en/blog/feed`, title: 'TheraLink Blog' },
        icons: [
            { rel: 'icon', type: 'image/x-icon', href: `${BASE}/favicon.ico?v=2`, sizes: 'any' },
            { rel: 'icon', type: 'image/png', href: `${BASE}/favicon-32x32.png?v=2`, sizes: '32x32' },
            { rel: 'icon', type: 'image/png', href: `${BASE}/favicon-192x192.png?v=2`, sizes: '192x192' },
            { rel: 'apple-touch-icon', href: `${BASE}/apple-touch-icon.png?v=2` },
        ],
        fonts: [`${BASE}/fonts/manrope/manrope-latin-wght-normal.woff2`],
    };
}

function cardFixture(n: number): BlogCardProps {
    return {
        url: `${BASE}/en/blog/article-${n}`,
        title: `Returning to running, part ${n}`,
        excerpt: 'A staged plan that helps runners rebuild load safely after a knee injury, with clear checkpoints.',
        category: 'Patient care',
        image: { hero: `${BASE}/media/blog/p${n}/i${n}/hero.webp`, card: `${BASE}/media/blog/p${n}/i${n}/card.webp`, width: 1600, height: 1067, alt: 'Physiotherapist guiding a runner' },
        published: { iso: '2026-10-14T09:00:00+00:00', label: 'Oct 14, 2026' },
        minutes: 4,
        author: 'Maya Haddad',
    };
}

/** App\Http\Resources\Blog\BlogIndexResource for page 1 of 2 of a category, with a featured post. */
export function blogIndexFixture(): BlogIndexProps {
    return {
        chrome: chromeFixture('blog/category/patient-care'),
        head: headFixture('blog/category/patient-care', 'Patient care | Physiotherapy insights | TheraLink Blog', 'Practical physiotherapy and patient-care insights from TheraLink.', 'website'),
        jsonLd: [{ '@type': 'CollectionPage', name: 'Patient care', url: `${BASE}/en/blog/category/patient-care`, inLanguage: 'en' }],
        heading: 'Patient care',
        description: 'Practical physiotherapy and patient-care insights from TheraLink.',
        search: { action: `${BASE}/en/blog/category/patient-care`, query: '' },
        categories: {
            all: { url: `${BASE}/en/blog`, current: false },
            items: [
                { slug: 'patient-care', name: 'Patient care', url: `${BASE}/en/blog/category/patient-care`, current: true },
                { slug: 'practice-management', name: 'Practice management', url: `${BASE}/en/blog/category/practice-management`, current: false },
            ],
        },
        featured: cardFixture(1),
        posts: [cardFixture(2), cardFixture(3)],
        pagination: { current: 1, last: 2, urls: { '1': `${BASE}/en/blog/category/patient-care?page=1`, '2': `${BASE}/en/blog/category/patient-care?page=2` } },
        links: { contact: `${BASE}/en/contact`, features: `${BASE}/en/home#features` },
    };
}

/** App\Http\Resources\Blog\BlogArticleResource for an article with a TL;DR, an author profile, contents, a table, FAQs and related posts. */
export function blogArticleFixture(): BlogArticleProps {
    return {
        chrome: chromeFixture('blog/article-1'),
        head: headFixture('blog/article-1', 'Returning to running after a knee injury', 'A staged plan that helps runners rebuild load safely.', 'article'),
        jsonLd: [{ '@type': 'BlogPosting', headline: 'Returning to running after a knee injury' }, { '@type': 'BreadcrumbList' }, { '@type': 'FAQPage' }],
        preview: false,
        breadcrumbs: [
            { name: 'Home', url: `${BASE}/en/home` },
            { name: 'Blog', url: `${BASE}/en/blog` },
            { name: 'Patient care', url: `${BASE}/en/blog/category/patient-care` },
        ],
        category: { slug: 'patient-care', name: 'Patient care', url: `${BASE}/en/blog/category/patient-care` },
        title: 'Returning to running after a knee injury',
        excerpt: 'A staged plan that helps runners rebuild load safely after a knee injury, with clear checkpoints.',
        byline: {
            author: 'Maya Haddad, PT, DPT',
            reviewer: 'Dr. Karim Saad, PT',
            reviewedOn: { iso: '2026-10-12T00:00:00+00:00', label: 'Oct 12, 2026' },
            published: { iso: '2026-10-14T09:00:00+00:00', label: 'Oct 14, 2026' },
            updated: { iso: '2026-10-20T09:00:00+00:00', label: 'Oct 20, 2026' },
            minutes: 4,
            draft: false,
        },
        author: {
            name: 'Maya Haddad, PT, DPT',
            jobTitle: 'Physiotherapist',
            bio: 'Maya treats runners and post-surgical knees and has led rehabilitation programmes for ten years.',
            photo: `${BASE}/media/blog/authors/a1/photo.webp`,
            linkedin: 'https://www.linkedin.com/in/maya-haddad',
        },
        cover: cardFixture(1).image,
        coverCaption: 'Walking intervals are the first stage of the return-to-run plan.',
        tldr: 'A staged plan that helps runners rebuild load safely after a knee injury, with clear checkpoints at each step.',
        toc: [
            { id: 'start-with-walking', title: 'Start with walking' },
            { id: 'add-short-intervals', title: 'Add short intervals' },
            { id: 'progress-by-symptoms', title: 'Progress by symptoms' },
        ],
        bodyHtml:
            '<h2 id="start-with-walking">Start with walking</h2><p>Build a steady walking base first.</p>'
            + '<h2 id="add-short-intervals">Add short intervals</h2><div data-blog-table><p data-blog-table-hint aria-hidden="true">Swipe</p><div data-blog-table-scroll role="region" tabindex="0" aria-label="Table"><table><tr><th>Week</th><th>Run</th></tr><tr><td>1</td><td>1 min</td></tr></table></div></div>'
            + '<h2 id="progress-by-symptoms">Progress by symptoms</h2><p>Increase only when the knee stays calm.</p>',
        faqs: [{ question: 'When can I run again?', answer: 'When walking is pain-free for a week.' }],
        contactUrl: `${BASE}/en/contact`,
        related: [cardFixture(2), cardFixture(3)],
    };
}

/** Blog pages. */
export const registry: Registry = {
    'blog.index': defineEntry({ component: BlogIndexPage, schema: blogIndexSchema, fixture: blogIndexFixture(), head: blogHead, assets: SITE_ASSETS.blog, document: { bodyClass: 'tl-blog-page' } }),
    'blog.article': defineEntry({ component: BlogArticlePage, schema: blogArticleSchema, fixture: blogArticleFixture(), head: blogHead, assets: SITE_ASSETS.blog, document: { bodyClass: 'tl-blog-page tl-blog-article-page' } }),
};
