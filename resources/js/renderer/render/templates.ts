import { render as renderEmail } from '@react-email/render';
import { createElement, type ReactElement } from 'react';
import { renderToStaticMarkup, renderToString } from 'react-dom/server';
import { I18nProvider } from '@/lib/i18n/I18nProvider';
import { fullCatalog } from '@/lib/i18n/server';
import type { AnyRegistryEntry } from '../registry/types';
import { RenderContext, type RenderContextValue } from './context';
import { ensureDocument, injectHead, splitHoisted } from './document';
import { serializeHead } from './head';

export interface RenderedMail {
    html: string;
    text: string;
    subject: string;
}

function element(entry: AnyRegistryEntry, props: object, ctx: RenderContextValue): ReactElement {
    return createElement(
        RenderContext.Provider,
        { value: ctx },
        createElement(I18nProvider, { locale: ctx.locale, dir: ctx.dir, catalog: fullCatalog(ctx.locale) }, createElement(entry.component, props)),
    );
}

/** Page markup, with the tags React hoisted still in front of it. */
export function renderPage(entry: AnyRegistryEntry, props: object, ctx: RenderContextValue): string {
    return renderToString(element(entry, props, ctx));
}

export interface RenderedPage {
    /** head + body, as renderToString returned it (React's hoisted tags included). */
    html: string;
    /** The entry's own head tags, serialized in their order (render/head.ts). Empty for a template with no `head`. */
    head: string;
    /** The page markup for the host document. Nothing in the browser takes it over. */
    body: string;
    /** Vite inputs of the page's stylesheet, then its scripts. */
    assets: string[];
    document: { htmlDir: boolean; bodyClass: string | null };
}

/**
 * The page for the host document. The head is the entry's own list of tags; everything React hoisted
 * out of the body (auto image preloads, a stray `<title>`) is discarded, so head order never depends on React.
 */
export function renderPageParts(entry: AnyRegistryEntry, props: object, ctx: RenderContextValue): RenderedPage {
    const html = renderPage(entry, props, ctx);

    return {
        html,
        head: entry.head === undefined ? '' : serializeHead(entry.head(props, ctx)),
        body: splitHoisted(html).body,
        assets: entry.assets === undefined ? [] : [entry.assets.css, ...entry.assets.js],
        document: { htmlDir: entry.document?.htmlDir !== false, bodyClass: entry.document?.bodyClass ?? null },
    };
}

export async function renderMail(entry: AnyRegistryEntry, props: object, ctx: RenderContextValue): Promise<RenderedMail> {
    if (entry.subject === undefined) {
        throw new Error('Mail template has no subject.');
    }

    const node = element(entry, props, ctx);

    return {
        html: ensureDocument(await renderEmail(node), ctx),
        text: (await renderEmail(node, { plainText: true })).trim(),
        subject: entry.subject(props, ctx.locale),
    };
}

/** The full HTML document Chromium prints; `headMarkup` carries the inlined fonts. */
export function renderPrintDocument(
    entry: AnyRegistryEntry,
    props: object,
    ctx: RenderContextValue,
    headMarkup: string,
): string {
    return injectHead(ensureDocument(renderToStaticMarkup(element(entry, props, ctx)), ctx), headMarkup);
}
