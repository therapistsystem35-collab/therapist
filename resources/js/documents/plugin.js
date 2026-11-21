import { build, transform } from 'esbuild';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';

/** The one host template App\Core\Spa\SpaDocument fills for every host (App\Core\Spa\SpaHost). */
export const DOCUMENT = 'document';

const BOOT_PLACEHOLDER = '<!--app-boot-->';

/** The site pages' host template (App\Core\Render\SiteDocument): no bootstrap JSON, no script, no React root. */
export const SITE_DOCUMENT = 'site';

const SITE_PLACEHOLDERS = ['<!--site-html-attrs-->', '<!--site-head-->', '<!--site-body-attrs-->', '<!--site-body-->'];

/** `import css from './x.css?raw'` resolves to the file's text (CSS minified), like Vite's ?raw. */
const rawImports = {
    name: 'raw-imports',
    setup(esbuild) {
        esbuild.onResolve({ filter: /\?raw$/ }, (args) => ({
            path: path.resolve(args.resolveDir, args.path.replace(/\?raw$/, '')),
            namespace: 'raw',
        }));
        esbuild.onLoad({ filter: /.*/, namespace: 'raw' }, async (args) => {
            const source = await readFile(args.path, 'utf8');
            const contents = args.path.endsWith('.css')
                ? (await transform(source, { loader: 'css', minify: true })).code.trim()
                : source;

            return { contents, loader: 'text' };
        });
    },
};

export async function bundleBoot(sourceDir) {
    const result = await build({
        entryPoints: [path.join(sourceDir, 'boot.ts')],
        bundle: true,
        write: false,
        minify: true,
        format: 'iife',
        target: 'es2019',
        legalComments: 'none',
        plugins: [rawImports],
    });

    return result.outputFiles[0].text.trim().replace(/<\/script/gi, '<\\/script');
}

export async function writeDocuments(sourceDir, outDir) {
    const boot = await bundleBoot(sourceDir);

    await mkdir(outDir, { recursive: true });

    const template = await readFile(path.join(sourceDir, `${DOCUMENT}.html`), 'utf8');

    if (!template.includes(BOOT_PLACEHOLDER)) {
        throw new Error(`resources/js/documents/${DOCUMENT}.html has no ${BOOT_PLACEHOLDER} placeholder.`);
    }

    await writeFile(path.join(outDir, `${DOCUMENT}.html`), template.replace(BOOT_PLACEHOLDER, () => boot));

    const site = await readFile(path.join(sourceDir, `${SITE_DOCUMENT}.html`), 'utf8');

    for (const placeholder of SITE_PLACEHOLDERS) {
        if (!site.includes(placeholder)) {
            throw new Error(`resources/js/documents/${SITE_DOCUMENT}.html has no ${placeholder} placeholder.`);
        }
    }

    await writeFile(path.join(outDir, `${SITE_DOCUMENT}.html`), site);
}

/**
 * Inlines the compiled boot.ts into the host template and writes bootstrap/ssr/documents/document.html,
 * and copies the site template next to it (site.html).
 * Runs at the end of both `vite build` passes (the SSR pass empties bootstrap/ssr first)
 * and on start and on every change under resources/js/documents in `vite dev`.
 */
export default function documents() {
    let sourceDir = '';
    let outDir = '';
    let command = 'build';

    return {
        name: 'theralink-documents',
        configResolved(config) {
            sourceDir = path.resolve(config.root, 'resources/js/documents');
            outDir = path.resolve(config.root, 'bootstrap/ssr/documents');
            command = config.command;
        },
        async closeBundle() {
            if (command === 'build') {
                await writeDocuments(sourceDir, outDir);
            }
        },
        async configureServer(server) {
            await writeDocuments(sourceDir, outDir);

            server.watcher.add(sourceDir);
            server.watcher.on('change', (file) => {
                if (!file.startsWith(sourceDir) || file.endsWith('plugin.js')) {
                    return;
                }

                writeDocuments(sourceDir, outDir).catch((error) => server.config.logger.error(String(error)));
            });
        },
    };
}
