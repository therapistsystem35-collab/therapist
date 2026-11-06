import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { registries } from './registry';
import type { Registry } from './registry/types';
import { renderPageParts } from './render/templates';

/**
 * Build-time render of every page entry with `static: true` into a plain English HTML file: no script,
 * the site CSS inlined, served as it is (by nginx while PHP is down, by Laravel's
 * ErrorPageResponder otherwise). Only the 500/502/503 error pages use it.
 *
 * `npm run build` runs it last (`node bootstrap/ssr/renderer.mjs prerender`), after the client
 * build wrote public/build/manifest.json and both passes wrote bootstrap/ssr/documents/document.html.
 *
 * Output: public/build/{name with `.` as `/`}.html, e.g. `errors.500` → errors/500.html.
 */

export const CLIENT_ENTRY = 'resources/js/site/entry-client.tsx';

export const SITE_STYLES = 'resources/js/spa/styles/site.css';

export interface ManifestChunk {
    file: string;
    css?: string[];
    imports?: string[];
    isEntry?: boolean;
}

export type ViteManifest = Record<string, ManifestChunk>;

export interface PrerenderOptions {
    /** The built host template (bootstrap/ssr/documents/document.html, boot.ts inlined). */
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
    const { head, body } = renderPageParts(entry, props, { locale, dir });
    const css = await Promise.all(cssFiles(options.manifest).map((file) => options.readCss(file)));
    const headTags = `${head}\n    <style>${css.join('\n').replace(/<\/style/gi, '<\\/style')}</style>`;

    const html = withoutScripts(
        options.template
            .replace('<!--app-html-attrs-->', () => `lang="${locale}" dir="${dir}" data-portal="site"`)
            .replace('<!--app-body-attrs-->', '')
            .replace('<!--app-head-->', () => headTags),
    )
        .replace(/\s*<script type="application\/json" id="app-bootstrap"><!--app-data--><\/script>/i, '')
        .replace('<!--app-body-->', () => body);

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
    const template = await readFile(resolve(root, 'bootstrap/ssr/documents/document.html'), 'utf8');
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
