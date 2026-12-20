import { describe, expect, it } from 'vitest';
import { ASSETS_MARKER, serializeHead, type HeadTag } from './head';

describe('serializeHead', () => {
    it('writes each tag on its own line, in the given order', () => {
        const tags: HeadTag[] = [
            { type: 'meta', attrs: { charset: 'utf-8' } },
            { type: 'title', text: 'A & B <TheraLink>' },
            { type: 'link', attrs: { rel: 'canonical', href: 'https://theralink.test/en/home' } },
            { type: 'assets' },
            { type: 'meta', attrs: { name: 'twitter:card', content: 'summary' } },
        ];

        expect(serializeHead(tags)).toBe(
            [
                '<meta charset="utf-8">',
                '<title>A &amp; B &lt;TheraLink&gt;</title>',
                '<link rel="canonical" href="https://theralink.test/en/home">',
                ASSETS_MARKER,
                '<meta name="twitter:card" content="summary">',
            ].join('\n'),
        );
        expect(ASSETS_MARKER).toBe('<!--site-assets-->');
    });

    it('escapes attribute values and writes a true attribute bare', () => {
        expect(serializeHead([{ type: 'meta', attrs: { name: 'description', content: 'A "quoted" <b>&</b> line' } }])).toBe(
            '<meta name="description" content="A &quot;quoted&quot; &lt;b&gt;&amp;&lt;/b&gt; line">',
        );
        expect(serializeHead([{ type: 'link', attrs: { rel: 'preload', href: '/a b.woff2', as: 'font', crossorigin: true } }])).toBe(
            '<link rel="preload" href="/a b.woff2" as="font" crossorigin>',
        );
    });

    it('writes JSON-LD with the safe escapes and drops null values', () => {
        const html = serializeHead([{ type: 'jsonld', node: { '@type': 'Organization', name: 'A </script> & B', sameAs: null } }]);

        expect(html).toBe('<script type="application/ld+json">{"@context":"https://schema.org","@type":"Organization","name":"A \\u003c/script\\u003e \\u0026 B"}</script>');
    });

    it('writes an inline script that cannot be ended early', () => {
        expect(serializeHead([{ type: 'inlineScript', code: 'a = "</script>";' }])).toBe('<script>a = "<\\/script>";</script>');
    });
});
