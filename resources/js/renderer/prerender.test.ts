import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { createElement as h } from 'react';
import { describe, expect, it } from 'vitest';
import { z } from 'zod';
import { prerenderAll, type ViteManifest } from './prerender';
import { defineEntry, type Registry } from './registry/types';

const template = readFileSync(fileURLToPath(new URL('../documents/site.html', import.meta.url)), 'utf8');

const STYLES = 'resources/js/spa/styles/site/errors.css';

const manifest: ViteManifest = {
    [STYLES]: { file: 'assets/errors-AAAA.css', isEntry: true },
};

function ServerError({ code }: { code: number }) {
    return h('main', null, h('title', null, `Error ${code}`), h('h1', null, `Error ${code}`), h('script', { type: 'application/ld+json', dangerouslySetInnerHTML: { __html: '{}' } }));
}

const schema = z.object({ code: z.number() });

const head = (props: { code: number }) => [
    { type: 'meta' as const, attrs: { charset: 'utf-8' } },
    { type: 'assets' as const },
    { type: 'title' as const, text: `Error ${props.code}` },
];

const assets = { css: STYLES, js: ['resources/js/site/enhance/nav.ts'] };

const registry: Registry = {
    'errors.500': defineEntry({ component: ServerError, schema, fixture: { code: 1 }, static: true, staticProps: () => ({ code: 500 }), head, assets }),
    'errors.503': defineEntry({ component: ServerError, schema, fixture: { code: 503 }, static: true, head, assets }),
    'errors.404': defineEntry({ component: ServerError, schema, fixture: { code: 404 }, head, assets }),
};

const readCss = async (file: string): Promise<string> => `/* ${file} */ body{color:red}`;

describe('prerenderAll', () => {
    it('renders only the static entries, each to its name as a path', async () => {
        const pages = await prerenderAll(registry, { template, manifest, readCss });

        expect(pages.map((page) => [page.template, page.path])).toEqual([
            ['errors.500', 'errors/500.html'],
            ['errors.503', 'errors/503.html'],
        ]);
    });

    it('writes plain English html with no script, the page stylesheet inlined at the assets tag and staticProps over the fixture', async () => {
        const [error] = await prerenderAll(registry, { template, manifest, readCss });
        const html = error?.html ?? '';

        expect(html).toContain('<html lang="en" dir="ltr" data-portal="site">');
        expect(html).not.toMatch(/<script(?![^>]*application\/ld\+json)/);
        expect(html).not.toContain('nonce');
        expect(html).not.toContain('<!--site-');
        expect(html).not.toContain('<link rel="stylesheet"');
        expect(html).toContain('<meta charset="utf-8">\n<style>/* assets/errors-AAAA.css */ body{color:red}</style>\n<title>Error 500</title>');
        expect(html).toContain('<h1>Error 500</h1>');
        expect(html).toContain('<script type="application/ld+json">{}</script>');
    });

    it('leaves `dir` off and adds the body class when the entry asks for it (the 404)', async () => {
        const standalone: Registry = {
            'errors.404': defineEntry({ component: ServerError, schema, fixture: { code: 404 }, static: true, head, assets, document: { htmlDir: false, bodyClass: 'nf-body' } }),
        };
        const [page] = await prerenderAll(standalone, { template, manifest, readCss });

        expect(page?.html).toContain('<html lang="en" data-portal="site">');
        expect(page?.html).toContain('<body class="nf-body">');
    });
});
