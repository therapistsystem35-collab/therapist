import { createElement as h, Fragment } from 'react';
import { renderToString } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { splitHoisted } from './document';

describe('splitHoisted', () => {
    it('moves the tags React hoists into the head and keeps the rest as the body', () => {
        const html = renderToString(
            h(
                Fragment,
                null,
                h('link', { rel: 'icon', href: '/favicon.ico' }),
                h(
                    'div',
                    { id: 'page' },
                    h('title', null, 'About <TheraLink>'),
                    h('meta', { name: 'description', content: 'A "quoted" description' }),
                    h('link', { rel: 'canonical', href: 'https://theralink.test/en/about' }),
                    h('script', { type: 'application/ld+json', dangerouslySetInnerHTML: { __html: '{}' } }),
                    h('h1', null, 'About'),
                ),
            ),
        );

        const { head, body } = splitHoisted(html);

        expect(head).toBe(
            '<link rel="icon" href="/favicon.ico"/><title>About &lt;TheraLink&gt;</title>'
                + '<meta name="description" content="A &quot;quoted&quot; description"/>'
                + '<link rel="canonical" href="https://theralink.test/en/about"/>',
        );
        expect(body).toBe('<div id="page"><script type="application/ld+json">{}</script><h1>About</h1></div>');
        expect(head + body).toBe(html);
    });

    it('leaves a body without hoisted tags alone', () => {
        expect(splitHoisted('<main><title>not hoisted</title></main>')).toEqual({ head: '', body: '<main><title>not hoisted</title></main>' });
    });
});
