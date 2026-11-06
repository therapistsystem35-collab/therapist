import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { createElement as h } from 'react';
import { describe, expect, it } from 'vitest';
import { z } from 'zod';
import { CLIENT_ENTRY, prerenderAll, SITE_STYLES, type ViteManifest } from './prerender';
import { defineEntry, type Registry } from './registry/types';

const template = readFileSync(fileURLToPath(new URL('../documents/document.html', import.meta.url)), 'utf8').replace(
    '<!--app-boot-->',
    'window.__boot = 1;',
);

const manifest: ViteManifest = {
    [SITE_STYLES]: { file: 'assets/site-AAAA.css', isEntry: true },
    [CLIENT_ENTRY]: { file: 'assets/entry-client-BBBB.js', isEntry: true, imports: ['_vendor-CCCC.js'], css: ['assets/entry-client-DDDD.css'] },
    '_vendor-CCCC.js': { file: 'assets/vendor-CCCC.js' },
};

function ServerError({ code }: { code: number }) {
    return h('main', null, h('title', null, `Error ${code}`), h('h1', null, `Error ${code}`), h('script', { type: 'application/ld+json', dangerouslySetInnerHTML: { __html: '{}' } }));
}

const schema = z.object({ code: z.number() });

const registry: Registry = {
    'errors.500': defineEntry({ component: ServerError, schema, fixture: { code: 1 }, static: true, staticProps: () => ({ code: 500 }) }),
    'errors.503': defineEntry({ component: ServerError, schema, fixture: { code: 503 }, static: true }),
    'errors.404': defineEntry({ component: ServerError, schema, fixture: { code: 404 } }),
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

    it('writes plain English html with no script, the css inlined and staticProps over the fixture', async () => {
        const [error] = await prerenderAll(registry, { template, manifest, readCss });
        const html = error?.html ?? '';

        expect(html).toContain('<html lang="en" dir="ltr" data-portal="site">');
        expect(html).not.toMatch(/<script(?![^>]*application\/ld\+json)/);
        expect(html).not.toContain('app-bootstrap');
        expect(html).not.toContain('nonce');
        expect(html).not.toContain('<link rel="stylesheet"');
        expect(html).toContain('<style>/* assets/site-AAAA.css */ body{color:red}\n/* assets/entry-client-DDDD.css */ body{color:red}</style>');
        expect(html).toContain('<h1>Error 500</h1>');
        expect(html).toContain('<script type="application/ld+json">{}</script>');
    });
});
