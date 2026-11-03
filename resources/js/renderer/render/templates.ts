import { render as renderEmail } from '@react-email/render';
import { createElement, type ReactElement } from 'react';
import { renderToStaticMarkup, renderToString } from 'react-dom/server';
import { I18nProvider } from '@/lib/i18n/I18nProvider';
import { fullCatalog } from '@/lib/i18n/server';
import type { AnyRegistryEntry } from '../registry/types';
import { RenderContext, type RenderContextValue } from './context';
import { ensureDocument, injectHead, splitHoisted } from './document';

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

/** Page body markup for the host document; the client hydrates it with the same props. */
export function renderPage(entry: AnyRegistryEntry, props: object, ctx: RenderContextValue): string {
    return renderToString(element(entry, props, ctx));
}

export interface RenderedPage {
    /** head + body, as renderToString returned it. */
    html: string;
    /** The hoisted `<title>`, `<meta>` and `<link>` tags, for the document `<head>`. */
    head: string;
    /** The `#root` markup the browser hydrates. */
    body: string;
}

export function renderPageParts(entry: AnyRegistryEntry, props: object, ctx: RenderContextValue): RenderedPage {
    const html = renderPage(entry, props, ctx);

    return { html, ...splitHoisted(html) };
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
