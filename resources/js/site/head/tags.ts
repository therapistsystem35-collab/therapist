import type { HeadTag } from '@renderer/render/head';

/** Shorthand constructors the head builders share. */
export const meta = (attrs: Record<string, string>): HeadTag => ({ type: 'meta', attrs });

export const link = (attrs: Record<string, string | true>): HeadTag => ({ type: 'link', attrs });

export const ASSETS: HeadTag = { type: 'assets' };

type Icon = { rel: string; href: string; type?: string; sizes?: string };

/**
 * The favicon links, in production's attribute order. Pages pass the server's absolute URLs (MarketingSeo::icons);
 * a bare asset version string gives the older relative form (`?v=` busts the cache when the files change).
 */
export function favicons(icons: readonly Icon[] | string): HeadTag[] {
    if (typeof icons === 'string') {
        const version = icons ? `?v=${encodeURIComponent(icons)}` : '';

        return favicons([
            { rel: 'icon', type: 'image/x-icon', href: `/favicon.ico${version}`, sizes: 'any' },
            { rel: 'icon', type: 'image/png', href: `/favicon-32x32.png${version}`, sizes: '32x32' },
            { rel: 'icon', type: 'image/png', href: `/favicon-192x192.png${version}`, sizes: '192x192' },
            { rel: 'apple-touch-icon', href: `/apple-touch-icon.png${version}` },
        ]);
    }

    return icons.map(({ rel, type, href, sizes }) => link({ rel, ...(type ? { type } : {}), href, ...(sizes ? { sizes } : {}) }));
}

/** `<link rel="preload" as="font">` for each font file. */
export function fontPreloads(fonts: readonly string[]): HeadTag[] {
    return fonts.map((href) => link({ rel: 'preload', href, as: 'font', type: 'font/woff2', crossorigin: true }));
}

/** Verification tags, only for the services that have a code. */
export function verification(codes: { google: string | null; bing: string | null }): HeadTag[] {
    return [
        ...(codes.google ? [meta({ name: 'google-site-verification', content: codes.google })] : []),
        ...(codes.bing ? [meta({ name: 'msvalidate.01', content: codes.bing })] : []),
    ];
}

export function alternates(urls: Record<string, string>): HeadTag[] {
    return Object.entries(urls).map(([hreflang, href]) => link({ rel: 'alternate', hreflang, href }));
}
