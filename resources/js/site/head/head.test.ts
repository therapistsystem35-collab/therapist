import { describe, expect, it } from 'vitest';
import { blogIndexFixture } from '@renderer/registry/blog';
import { registry as errors } from '@renderer/registry/errors';
import { contactFixture, homeFixture, marketingFixture, registry as marketing } from '@renderer/registry/marketing';
import type { HeadTag } from '@renderer/render/head';
import { serializeHead } from '@renderer/render/head';
import { blogHead } from './blog';
import { notFoundHead } from './errors';
import { marketingHead } from './marketing';

/**
 * Each tag as `kind:key`, the way docs/najdi/audits/landing-pages-react-recon/prod-head lists production's
 * head (the assets tag stands where production linked its stylesheets and scripts).
 */
function sequence(tags: HeadTag[]): string[] {
    return tags.map((tag) => {
        switch (tag.type) {
            case 'meta':
                return `meta:${'charset' in tag.attrs ? 'charset' : (tag.attrs.name ?? tag.attrs.property)}`;
            case 'link': {
                const { rel } = tag.attrs;
                const suffix = rel === 'alternate' ? (tag.attrs.hreflang === undefined ? '' : `:${tag.attrs.hreflang}`) : rel === 'icon' ? `:${tag.attrs.sizes}` : rel === 'preload' ? `:${tag.attrs.as}` : '';

                return `link:${rel}${suffix}`;
            }
            case 'title':
                return 'title';
            case 'jsonld':
                return `jsonld:${tag.node['@type']}`;
            case 'inlineScript':
                return 'inline';
            case 'assets':
                return 'assets';
        }
    });
}

const OPEN_GRAPH = ['meta:og:type', 'meta:og:title', 'meta:og:description', 'meta:og:url', 'meta:og:locale', 'meta:og:locale:alternate', 'meta:og:site_name', 'meta:og:image', 'meta:og:image:width', 'meta:og:image:height'];
const TWITTER = ['meta:twitter:card', 'meta:twitter:title', 'meta:twitter:description', 'meta:twitter:image'];
const HREFLANG = ['link:alternate:en', 'link:alternate:ar', 'link:alternate:x-default'];
const ICONS = ['link:icon:any', 'link:icon:32x32', 'link:icon:192x192', 'link:apple-touch-icon'];
const FONTS = ['link:preload:font'];
const BASE = ['meta:charset', 'meta:viewport', 'meta:theme-color', 'title'];

describe('marketing heads follow production tag order', () => {
    it('home', () => {
        for (const locale of ['en', 'ar'] as const) {
            expect(sequence(marketingHead(homeFixture(), { locale, dir: locale === 'ar' ? 'rtl' : 'ltr' }))).toEqual([
                ...BASE,
                'meta:description',
                'link:canonical',
                ...HREFLANG,
                ...OPEN_GRAPH,
                ...TWITTER,
                ...ICONS,
                ...FONTS,
                'link:preload:image',
                'link:preload:image',
                'assets',
                'jsonld:SoftwareApplication',
                'jsonld:Organization',
                'jsonld:WebSite',
                'inline',
            ]);
        }
    });

    it('about and contact', () => {
        const expected = [...BASE, ...ICONS, 'meta:description', ...OPEN_GRAPH, ...TWITTER, 'link:canonical', ...HREFLANG, 'jsonld:Organization', ...FONTS, 'assets'];

        expect(sequence(marketingHead(marketingFixture('about'), { locale: 'en', dir: 'ltr' }))).toEqual(expected);
        expect(sequence(marketingHead(contactFixture(), { locale: 'ar', dir: 'rtl' }))).toEqual(expected);
    });

    it('policies', () => {
        expect(sequence(marketingHead(marketingFixture('policies'), { locale: 'en', dir: 'ltr' }))).toEqual([
            ...BASE,
            'meta:description',
            ...OPEN_GRAPH,
            ...TWITTER,
            'link:canonical',
            ...HREFLANG,
            'jsonld:Organization',
            ...ICONS,
            ...FONTS,
            'assets',
        ]);
    });

    it('carries the page copy, canonical, favicon version and the production viewport', () => {
        const head = marketingHead(marketingFixture('about'), { locale: 'en', dir: 'ltr' });
        const html = serializeHead(head);

        expect(html).toContain('<meta charset="utf-8">\n<meta name="viewport" content="width=device-width, initial-scale=1">');
        expect(html).toContain('<link rel="canonical" href="https://theralink.test/en/about">');
        expect(html).toContain('<link rel="icon" type="image/x-icon" href="https://theralink.test/favicon.ico?v=2" sizes="any">');
        expect(html).toContain('<meta property="og:locale" content="en_US">\n<meta property="og:locale:alternate" content="ar_SA">');
        expect(html).toContain('<link rel="preload" href="https://theralink.test/fonts/manrope/manrope-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>');
        expect(html.match(/<title>/g)).toHaveLength(1);
    });

    it('writes the arabic locale tags on /ar', () => {
        const html = serializeHead(marketingHead(marketingFixture('about'), { locale: 'ar', dir: 'rtl' }));

        expect(html).toContain('<meta property="og:locale" content="ar_SA">\n<meta property="og:locale:alternate" content="en_US">');
    });

    it('every marketing entry has a head and the assets of its own page', () => {
        for (const page of ['home', 'about', 'policies', 'contact']) {
            const entry = marketing[`marketing.${page}`];

            expect(entry?.head, page).toBeTypeOf('function');
            expect(entry?.assets?.css, page).toBe(`resources/js/spa/styles/site/${page}.css`);
            expect(entry?.assets?.js[0], page).toBe('resources/js/site/enhance/nav.ts');
        }
        expect(marketing['marketing.policies']?.assets?.js).toEqual(['resources/js/site/enhance/nav.ts']);
    });
});

describe('blog head follows production tag order', () => {
    it('index', () => {
        const fixture = blogIndexFixture();
        const head = blogHead({ ...fixture, head: { ...fixture.head, alternates: {} } }, { locale: 'en', dir: 'ltr' });

        expect(sequence(head)).toEqual([
            'meta:charset',
            'meta:viewport',
            'meta:theme-color',
            'title',
            'meta:description',
            'meta:robots',
            'link:canonical',
            'meta:og:type',
            'meta:og:title',
            'meta:og:description',
            'meta:og:url',
            'meta:og:locale',
            'meta:og:site_name',
            'meta:twitter:card',
            'meta:twitter:title',
            'meta:twitter:description',
            'jsonld:Organization',
            'jsonld:CollectionPage',
            ...ICONS,
            'link:alternate',
            ...FONTS,
            'assets',
        ]);
    });
});

describe('error head follows production 404 tag order', () => {
    it('writes robots, favicons, assets, then the title', () => {
        const entry = errors['errors.404'];
        const head = notFoundHead(entry?.fixture, { locale: 'en', dir: 'ltr' });

        expect(sequence(head)).toEqual(['meta:charset', 'meta:viewport', 'meta:robots', ...ICONS, 'assets', 'title']);
        expect(serializeHead(head)).toContain('<title>404 - Page Not Found | TheraLink</title>');
        expect(serializeHead(head)).toContain('<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">');
        expect(entry?.assets).toEqual({ css: 'resources/js/spa/styles/site/not-found.css', js: ['resources/js/site/enhance/not-found.ts'] });
    });

    it('uses the absolute versioned favicons the server passes, relative ones without', () => {
        const fixture = errors['errors.404']?.fixture;
        const icons = [{ rel: 'icon', type: 'image/x-icon', href: 'https://theralink.test/favicon.ico?v=7', sizes: 'any' }];

        expect(serializeHead(notFoundHead({ ...fixture, icons }, { locale: 'en', dir: 'ltr' }))).toContain(
            '<link rel="icon" type="image/x-icon" href="https://theralink.test/favicon.ico?v=7" sizes="any">',
        );
        expect(serializeHead(notFoundHead(fixture, { locale: 'en', dir: 'ltr' }))).toContain('href="/favicon.ico"');
    });
});
