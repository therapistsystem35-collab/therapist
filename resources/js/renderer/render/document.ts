import type { RenderContextValue } from './context';

const DOCTYPE = /^\s*<!DOCTYPE[^>]*>/i;
const HTML_TAG = /<html[\s>]/i;

/**
 * A template that renders its own `<html>` (MailLayout, PrintLayout) is returned as is;
 * a fragment is wrapped in a document that carries `lang` and `dir`.
 */
export function ensureDocument(html: string, ctx: RenderContextValue): string {
    if (HTML_TAG.test(html)) {
        return html;
    }

    const body = html.replace(DOCTYPE, '');

    return `<!DOCTYPE html><html lang="${ctx.locale}" dir="${ctx.dir}"><head><meta charset="utf-8"></head><body>${body}</body></html>`;
}

/** Inserts markup at the end of `<head>` (or creates one). */
export function injectHead(document: string, markup: string): string {
    if (markup === '') {
        return document;
    }

    if (/<\/head>/i.test(document)) {
        return document.replace(/<\/head>/i, `${markup}</head>`);
    }

    return document.replace(/<html([^>]*)>/i, `<html$1><head>${markup}</head>`);
}
