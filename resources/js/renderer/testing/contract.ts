import { describe, expect, it } from 'vitest';
import type { Locale, Registry, RenderKind } from '../registry/types';
import type { RenderContextValue } from '../render/context';
import { splitHoisted } from '../render/document';
import { PAGE_FILES } from '../registry/pages';
import { renderMail, renderPage, renderPageParts, renderPrintDocument } from '../render/templates';
import { directionOf, LOCALES } from '@/lib/i18n/translator';

const VOID_TAGS = new Set(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr']);

/** Attributes whose value is structure, not copy. */
const KEPT_VALUES = new Set(['dir', 'lang', 'role', 'type', 'data-template']);

/**
 * The tag and attribute tree of an HTML string, one element per line, without
 * text, comments or (most) attribute values. A copy change keeps it; a markup
 * change does not.
 */
export function structure(html: string): string {
    const lines: string[] = [];
    let depth = 0;
    const source = html.replace(/<!--[\s\S]*?-->/g, '').replace(/<!DOCTYPE[^>]*>/gi, '');

    for (const match of source.matchAll(/<(\/?)([a-zA-Z][\w:-]*)((?:[^>"']|"[^"]*"|'[^']*')*?)(\/?)>/g)) {
        const [, closing, rawName, rawAttrs, selfClosing] = match;
        const name = rawName.toLowerCase();

        if (closing === '/') {
            depth = Math.max(0, depth - 1);
            continue;
        }

        const attrs = [...rawAttrs.matchAll(/([^\s=/]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g)]
            .map(([, attr, a, b, c]) => {
                const value = a ?? b ?? c;
                return KEPT_VALUES.has(attr) && value !== undefined ? `${attr}=${value}` : attr;
            })
            .sort();

        lines.push(`${'  '.repeat(depth)}${name}${attrs.length > 0 ? `[${attrs.join(' ')}]` : ''}`);

        if (selfClosing !== '/' && !VOID_TAGS.has(name)) {
            depth++;
        }
    }

    return lines.join('\n');
}

function contextFor(locale: Locale): RenderContextValue {
    return { locale, dir: directionOf(locale) };
}

/**
 * The contract every registry file keeps: each fixture passes its schema, and
 * each template renders it in both locales without throwing, matching its
 * stored structure snapshot.
 */
export function describeRegistry(file: string, registry: Registry, kind: RenderKind): void {
    describe(`registry/${file}.ts (${kind})`, () => {
        it('every fixture passes its schema', () => {
            for (const [name, entry] of Object.entries(registry)) {
                expect(entry.schema.safeParse(entry.fixture).success, name).toBe(true);
            }
        });

        if (kind === 'page' && (PAGE_FILES as readonly string[]).includes(file)) {
            it('every page entry has a head and assets', () => {
                for (const [name, entry] of Object.entries(registry)) {
                    expect(entry.head, name).toBeTypeOf('function');
                    expect(entry.assets?.css, name).toMatch(/^resources\/js\/spa\/styles\/site\/[\w-]+\.css$/);
                }
            });
        }

        for (const [name, entry] of Object.entries(registry)) {
            for (const locale of LOCALES) {
                it(`${name} renders its fixture (${locale})`, async () => {
                    const ctx = contextFor(locale);
                    const props = entry.schema.parse(entry.fixture);

                    if (kind === 'page') {
                        const html = renderPage(entry, props, ctx);

                        // React may hoist image preloads only; the page's head comes from `entry.head`, and the body carries no head tag.
                        expect(splitHoisted(html).head.match(/<[a-z]+\b[^>]*>/gi) ?? [], name).toSatisfy((tags: string[]) => tags.every((tag) => /^<link rel="preload" as="image"/.test(tag)));
                        expect(structure(renderPageParts(entry, props, ctx).body)).toMatchSnapshot();

                        return;
                    }

                    if (kind === 'mail') {
                        const mail = await renderMail(entry, props, ctx);
                        expect(mail.subject.trim()).not.toBe('');
                        expect(mail.text.trim()).not.toBe('');
                        expect(mail.html).toContain(`dir="${ctx.dir}"`);
                        expect(structure(mail.html)).toMatchSnapshot();

                        return;
                    }

                    const document = renderPrintDocument(entry, props, ctx, '');
                    expect(document).toContain(`dir="${ctx.dir}"`);
                    expect(structure(document)).toMatchSnapshot();
                });
            }
        }
    });
}
