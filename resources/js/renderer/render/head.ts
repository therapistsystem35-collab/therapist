import { jsonLdString, type JsonLdNode } from '@site/head/jsonld';

/** Attribute values; `true` writes a bare attribute (`crossorigin`). */
export type HeadAttrs = Record<string, string | true>;

/**
 * One tag of a page's `<head>`, in the order the document writes it. React never decides the order:
 * the page's head builder (site/head) lists every tag, including where the stylesheet and scripts go.
 */
export type HeadTag =
    | { type: 'meta'; attrs: HeadAttrs }
    | { type: 'title'; text: string }
    | { type: 'link'; attrs: HeadAttrs }
    | { type: 'jsonld'; node: JsonLdNode }
    | { type: 'inlineScript'; code: string }
    /** Where App\Core\Render\SiteDocument writes the page's stylesheet, modulepreloads and module scripts. */
    | { type: 'assets' };

/** The marker the `assets` tag serializes to. */
export const ASSETS_MARKER = '<!--site-assets-->';

export function escapeAttribute(value: string): string {
    return value.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

export function escapeText(value: string): string {
    return value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function attributes(attrs: HeadAttrs): string {
    return Object.entries(attrs)
        .map(([name, value]) => (value === true ? ` ${name}` : ` ${name}="${escapeAttribute(value)}"`))
        .join('');
}

function serializeTag(tag: HeadTag): string {
    switch (tag.type) {
        case 'meta':
            return `<meta${attributes(tag.attrs)}>`;
        case 'link':
            return `<link${attributes(tag.attrs)}>`;
        case 'title':
            return `<title>${escapeText(tag.text)}</title>`;
        case 'jsonld':
            return `<script type="application/ld+json">${jsonLdString(tag.node)}</script>`;
        case 'inlineScript':
            return `<script>${tag.code.replace(/<\/script/gi, '<\\/script')}</script>`;
        case 'assets':
            return ASSETS_MARKER;
    }
}

/** The tags as head markup, one per line, in the given order. */
export function serializeHead(tags: readonly HeadTag[]): string {
    return tags.map(serializeTag).join('\n');
}
