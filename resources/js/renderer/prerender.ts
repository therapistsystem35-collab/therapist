import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { registries } from './registry';
import type { Registry } from './registry/types';
import { ASSETS_MARKER } from './render/head';
import { renderPageParts } from './render/templates';

/**
 * Build-time render of every page entry with `static: true` into a plain English HTML file: no script,
 * the page's stylesheet inlined where its head has the assets tag, served as it is (by nginx while PHP is down,
 * by Laravel's ErrorPageResponder otherwise). The 500/502/503 error pages and the 404 use it (the 404 with guest props, no `dir` and its body class, as the live page).
 *
 * `npm run build` runs it last (`node bootstrap/ssr/renderer.mjs prerender`), after the client
 * build wrote public/build/manifest.json and both passes wrote bootstrap/ssr/documents/site.html.
 *
 * Output: public/build/{name with `.` as `/`}.html, e.g. `errors.500` → errors/500.html.
 */

export interface ManifestChunk {
    file: string;
    css?: string[];
    imports?: string[];
    isEntry?: boolean;
}

export type ViteManifest = Record<string, ManifestChunk>;

export interface PrerenderOptions {
    /** The built site template (bootstrap/ssr/documents/site.html). */
    template: string;
    manifest: ViteManifest;
    /** Reads a built CSS file (relative to the build directory). */
    readCss: (file: string) => Promise<string>;
}

export interface PrerenderedPage {
    template: string;
    /** Relative to the build directory, with `.html`. */
    path: string;
    html: string;
}

function chunk(manifest: ViteManifest, name: string): ManifestChunk {
    const found = manifest[name];
    if (found === undefined) {
        throw new Error(`${name} is not in the Vite manifest. Run the client build first.`);
    }

    return found;
}

/** The stylesheets of the page's CSS entry (the entry itself and what it pulls in), in order, once each. */
function cssFiles(manifest: ViteManifest, entry: string): string[] {
    const files: string[] = [];
    const seen = new Set<string>();

    const visit = (name: string): void => {
        if (seen.has(name)) {
            return;
        }
        seen.add(name);

        const found = chunk(manifest, name);
        for (const imported of found.imports ?? []) {
            visit(imported);
        }
        if (found.file.endsWith('.css')) {
            files.push(found.file);
        }
        files.push(...(found.css ?? []));
    };

    visit(entry);

    return [...new Set(files)];
}

/** Every executable script removed; JSON-LD and other data blocks stay. */
function withoutScripts(html: string): string {
    return html.replace(/<script\b(?![^>]*\btype="application\/(?:ld\+)?json")[^>]*>[\s\S]*?<\/script>/gi, '');
}

export async function prerenderPage(name: string, registry: Registry, options: PrerenderOptions): Promise<PrerenderedPage> {
    const entry = registry[name];
    if (entry === undefined) {
        throw new Error(`No page template named "${name}".`);
    }

    const locale = 'en';
    const dir = 'ltr';
    const props = entry.schema.parse(entry.staticProps?.() ?? entry.fixture);
    const { head, body, assets, document } = renderPageParts(entry, props, { locale, dir });
    const [styles] = assets;
    const css = styles === undefined ? [] : await Promise.all(cssFiles(options.manifest, styles).map((file) => options.readCss(file)));
    // The page's stylesheet goes where its head has the assets tag; its scripts are left out.
    const inlined = css.length === 0 ? '' : `<style>${css.join('\n').replace(/<\/style/gi, '<\\/style')}</style>`;

    const html = withoutScripts(
        options.template
            .replace('<!--site-html-attrs-->', () => `lang="${locale}"${document.htmlDir ? ` dir="${dir}"` : ''} data-portal="site"`)
            .replace('<!--site-body-attrs-->', () => (document.bodyClass === null ? '' : ` class="${document.bodyClass}"`))
            .replace('<!--site-head-->', () => head.replace(ASSETS_MARKER, () => inlined)),
    ).replace('<!--site-body-->', () => body);

    return { template: name, path: `${name.replaceAll('.', '/')}.html`, html };
}

/** Renders every `static: true` entry of `registry`. */
export async function prerenderAll(registry: Registry, options: PrerenderOptions): Promise<PrerenderedPage[]> {
    const names = Object.entries(registry).filter(([, entry]) => entry.static === true).map(([name]) => name);

    return Promise.all(names.map((name) => prerenderPage(name, registry, options)));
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
        log(`prerendered ${page.template} → public/build/${page.path}`);
    }

    log(`prerendered ${pages.length} page(s)`);

    return pages;
}
