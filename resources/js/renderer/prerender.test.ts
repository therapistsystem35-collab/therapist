import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { createElement as h, Fragment } from 'react';
import { describe, expect, it } from 'vitest';
import { z } from 'zod';
import { CLIENT_ENTRY, NONCE_PLACEHOLDER, prerenderAll, SITE_STYLES, type ViteManifest } from './prerender';
import { defineEntry, type Registry } from './registry/types';

const template = readFileSync(fileURLToPath(new URL('../documents/site.html', import.meta.url)), 'utf8').replace(
    '<!--app-boot-->',
    'window.__boot = 1;',
);

const manifest: ViteManifest = {
    [SITE_STYLES]: { file: 'assets/site-AAAA.css', isEntry: true },
    [CLIENT_ENTRY]: { file: 'assets/entry-client-BBBB.js', isEntry: true, imports: ['_vendor-CCCC.js'], css: ['assets/entry-client-DDDD.css'] },
    '_vendor-CCCC.js': { file: 'assets/vendor-CCCC.js' },
};

function About({ heading }: { heading: string }) {
    return h(Fragment, null, h('title', null, `${heading} | TheraLink`), h('main', null, h('h1', null, heading)));
}

function ServerError({ code }: { code: number }) {
    return h('main', null, h('title', null, `Error ${code}`), h('h1', null, `Error ${code}`), h('script', { type: 'application/ld+json', dangerouslySetInnerHTML: { __html: '{}' } }));
}

const registry: Registry = {
    'marketing.about': defineEntry({
        component: About,
        schema: z.object({ heading: z.string() }),
        fixture: { heading: 'Fixture only' },
        static: true,
        staticProps: () => ({ heading: 'About <us>' }),
    }),
    'marketing.home': defineEntry({ component: About, schema: z.object({ heading: z.string() }), fixture: { heading: 'Home' } }),
    'errors.500': defineEntry({
        component: ServerError,
        schema: z.object({ code: z.number() }),
        fixture: { code: 500 },
        static: true,
        locales: ['en'],
        output: () => 'errors/500',
        hydrate: false,
    }),
};

const readCss = async (file: string): Promise<string> => `/* ${file} */ body{color:red}`;

describe('prerenderAll', () => {
    it('renders each static entry in each of its locales to its output path', async () => {
        const pages = await prerenderAll(registry, { template, manifest, readCss });

        expect(pages.map((page) => [page.template, page.locale, page.path])).toEqual([
            ['marketing.about', 'en', 'site/en/marketing.about.html'],
            ['marketing.about', 'ar', 'site/ar/marketing.about.html'],
            ['errors.500', 'en', 'errors/500.html'],
        ]);
    });

    it('writes a hydratable site document with the manifest assets and nonce placeholders', async () => {
        const [en, ar] = await prerenderAll(registry, { template, manifest, readCss });

        expect(en.html).toContain('<html lang="en" dir="ltr" data-portal="site">');
        expect(ar.html).toContain('<html lang="ar" dir="rtl" data-portal="site">');
        expect(en.html).toMatch(/<head>[\s\S]*<title>About &lt;us&gt; \| TheraLink<\/title>[\s\S]*<\/head>/);
        expect(en.html).toContain('<div id="root"><main><h1>About &lt;us&gt;</h1></main></div>');
        expect(en.html).toContain('<link rel="stylesheet" href="/build/assets/site-AAAA.css">');
        expect(en.html).toContain('<link rel="stylesheet" href="/build/assets/entry-client-DDDD.css">');
        expect(en.html).toContain('<link rel="modulepreload" href="/build/assets/vendor-CCCC.js">');
        expect(en.html).toContain(`<script nonce="${NONCE_PLACEHOLDER}" type="module" src="/build/assets/entry-client-BBBB.js"></script>`);

        for (const tag of en.html.match(/<script\b[^>]*>/g) ?? []) {
            expect(tag).toContain(`nonce="${NONCE_PLACEHOLDER}"`);
        }

        const json = /<script[^>]*id="app-bootstrap"[^>]*>([\s\S]*?)<\/script>/.exec(en.html)?.[1] ?? '';
        expect(json).not.toContain('<');
        expect(JSON.parse(json)).toEqual({
            spa: { panel: null, basename: '', locale: 'en', dir: 'ltr' },
            document: { portal: 'site', theme: null, site: { page: 'marketing.about', props: { heading: 'About <us>' }, locale: 'en', dir: 'ltr', ssr: true } },
        });
    });

    it('writes hydrate: false pages with no script and inlined css', async () => {
        const error = (await prerenderAll(registry, { template, manifest, readCss })).find((page) => page.template === 'errors.500');

        expect(error?.html).not.toMatch(/<script(?![^>]*application\/ld\+json)/);
        expect(error?.html).not.toContain('<link rel="stylesheet"');
        expect(error?.html).toContain('<style>/* assets/site-AAAA.css */ body{color:red}');
        expect(error?.html).toContain('<h1>Error 500</h1>');
        expect(error?.html).toContain('<script type="application/ld+json">{}</script>');
    });

    it('rejects two entries writing the same file', async () => {
        const clash: Registry = {
            'errors.500': registry['errors.500'],
            'errors.502': { ...registry['errors.500'] },
        };

        await expect(prerenderAll(clash, { template, manifest, readCss })).rejects.toThrow('Two prerendered pages write errors/500.html.');
    });
});
