import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { registries } from './registry';
import type { Direction, Locale, Registry } from './registry/types';
import { renderPageParts } from './render/templates';

/**
 * Build-time render of every page entry with `static: true` (8-react-only-frontend-plan.md S4.2).
 *
 * `npm run build` runs it last (`node bootstrap/ssr/renderer.mjs prerender`), after the client
 * build wrote public/build/manifest.json and both passes wrote bootstrap/ssr/documents/site.html.
 * Tracks add a static page by registering it; they never edit this file.
 *
 * Output: public/build/{entry.output(locale) ?? `site/{locale}/{name}`}.html, the same `site`
 * document App\Core\Render\SitePage serves. Script nonces are the placeholder below: Laravel
 * (SitePage::static) swaps in the request's nonce. `hydrate: false` pages (the 5xx pages nginx
 * serves while PHP is down) carry no script at all and inline their CSS.
 */

export const NONCE_PLACEHOLDER = '__CSP_NONCE__';

export const CLIENT_ENTRY = 'resources/js/site/entry-client.tsx';

export const SITE_STYLES = 'resources/js/spa/styles/site.css';

const LOCALES: readonly Locale[] = ['en', 'ar'];

export interface ManifestChunk {
    file: string;
    css?: string[];
    imports?: string[];
    isEntry?: boolean;
}

export type ViteManifest = Record<string, ManifestChunk>;

export interface PrerenderOptions {
    /** The built `site` document (bootstrap/ssr/documents/site.html, boot.ts inlined). */
    template: string;
    manifest: ViteManifest;
    /** Public URL of the build directory. */
    base?: string;
    /** Reads a built CSS file (relative to the build directory) for `hydrate: false` pages. */
    readCss?: (file: string) => Promise<string>;
}

export interface PrerenderedPage {
    template: string;
    locale: Locale;
    /** Relative to the build directory, with `.html`. */
    path: string;
    html: string;
}

/** Same escaping as App\Core\Spa\SpaDocument (JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT). */
function scriptJson(value: unknown): string {
    return JSON.stringify(value)
        .replace(/</g, '\\u003C')
        .replace(/>/g, '\\u003E')
        .replace(/&/g, '\\u0026')
        .replace(/'/g, '\\u0027');
}

function escapeAttr(value: string): string {
    return value.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function chunk(manifest: ViteManifest, name: string): ManifestChunk {
    const found = manifest[name];
    if (found === undefined) {
        throw new Error(`${name} is not in the Vite manifest. Run the client build first.`);
    }

    return found;
}

/** Stylesheets of the site sheet and the client entry (with its static imports), in order, once each. */
function cssFiles(manifest: ViteManifest): string[] {
    const files: string[] = [];
    const seen = new Set<string>();

    const visit = (name: string): void => {
        if (seen.has(name)) {
            return;
        }
        seen.add(name);

        const entry = chunk(manifest, name);
        for (const imported of entry.imports ?? []) {
            visit(imported);
        }
        if (entry.file.endsWith('.css')) {
            files.push(entry.file);
        }
        files.push(...(entry.css ?? []));
    };

    visit(SITE_STYLES);
    visit(CLIENT_ENTRY);

    return [...new Set(files)];
}

function assetTags(manifest: ViteManifest, base: string): string {
    const entry = chunk(manifest, CLIENT_ENTRY);
    const tags = cssFiles(manifest).map((file) => `<link rel="stylesheet" href="${escapeAttr(base + file)}">`);

    for (const imported of entry.imports ?? []) {
        tags.push(`<link rel="modulepreload" href="${escapeAttr(base + chunk(manifest, imported).file)}">`);
    }
    tags.push(`<script type="module" src="${escapeAttr(base + entry.file)}"></script>`);

    return tags.join('\n    ');
}

function withNoncePlaceholder(html: string): string {
    return html.replace(/<script\b(?![^>]*\bnonce=)/gi, `<script nonce="${NONCE_PLACEHOLDER}"`);
}

/** Every executable script removed; JSON-LD and other data blocks stay. */
function withoutScripts(html: string): string {
    return html.replace(/<script\b(?![^>]*\btype="application\/(?:ld\+)?json")[^>]*>[\s\S]*?<\/script>/gi, '');
}

export async function prerenderPage(name: string, registry: Registry, locale: Locale, options: PrerenderOptions): Promise<PrerenderedPage> {
    const entry = registry[name];
    if (entry === undefined) {
        throw new Error(`No page template named "${name}".`);
    }

    const dir: Direction = locale === 'ar' ? 'rtl' : 'ltr';
    const props = entry.schema.parse(entry.staticProps?.(locale) ?? entry.fixture);
    const { head, body } = renderPageParts(entry, props, { locale, dir });
    const base = options.base ?? '/build/';
    const hydrate = entry.hydrate !== false;

    let headTags = `<meta name="csp-nonce" content="${NONCE_PLACEHOLDER}" id="theralink-csp-nonce">\n    ${head}`;
    if (hydrate) {
        headTags += `\n    ${assetTags(options.manifest, base)}`;
    } else {
        const readCss = options.readCss ?? (() => Promise.reject(new Error('readCss is required for hydrate: false pages.')));
        const css = await Promise.all(cssFiles(options.manifest).map((file) => readCss(file)));
        headTags += `\n    <style>${css.join('\n').replace(/<\/style/gi, '<\\/style')}</style>`;
    }

    const bootstrap = {
        spa: { panel: null, basename: '', locale, dir },
        document: { portal: 'site', theme: null, site: { page: name, props, locale, dir, ssr: true } },
    };

    let html = options.template
        .replace('<!--app-html-attrs-->', () => `lang="${locale}" dir="${dir}" data-portal="site"`)
        .replace('<!--app-body-attrs-->', '')
        .replace('<!--app-head-->', () => headTags);

    html = hydrate ? withNoncePlaceholder(html) : withoutScripts(html);
    html = html
        .replace('<!--app-data-->', () => (hydrate ? scriptJson(bootstrap) : ''))
        .replace('<!--app-body-->', () => body);

    if (!hydrate) {
        html = html.replace(/\s*<script type="application\/json" id="app-bootstrap"><\/script>/i, '');
    }

    const path = `${entry.output?.(locale) ?? `site/${locale}/${name}`}.html`;

    return { template: name, locale, path, html };
}

/** Renders every `static: true` entry of `registry` in each of its locales. */
export async function prerenderAll(registry: Registry, options: PrerenderOptions): Promise<PrerenderedPage[]> {
    const pages: PrerenderedPage[] = [];

    for (const [name, entry] of Object.entries(registry)) {
        if (entry.static !== true) {
            continue;
        }

        for (const locale of entry.locales ?? LOCALES) {
            pages.push(await prerenderPage(name, registry, locale, options));
        }
    }

    const paths = new Set<string>();
    for (const page of pages) {
        if (paths.has(page.path)) {
            throw new Error(`Two prerendered pages write ${page.path}.`);
        }
        paths.add(page.path);
    }

    return pages;
}

/** `node bootstrap/ssr/renderer.mjs prerender` from the project root. */
export async function runPrerender(root: string = process.cwd(), log: (line: string) => void = console.log): Promise<PrerenderedPage[]> {
    const buildDir = resolve(root, 'public/build');
    const template = await readFile(resolve(root, 'bootstrap/ssr/documents/site.html'), 'utf8');
    const manifest = JSON.parse(await readFile(join(buildDir, 'manifest.json'), 'utf8')) as ViteManifest;

    const pages = await prerenderAll(registries.page, {
        template,
        manifest,
        readCss: (file) => readFile(join(buildDir, file), 'utf8'),
    });

    for (const page of pages) {
        const target = join(buildDir, page.path);
        await mkdir(dirname(target), { recursive: true });
        await writeFile(target, page.html);
        log(`prerendered ${page.template} (${page.locale}) → public/build/${page.path}`);
    }

    log(`prerendered ${pages.length} page(s)`);

    return pages;
}
