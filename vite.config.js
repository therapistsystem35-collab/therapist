import {
    defineConfig
} from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from "@tailwindcss/vite";
import react from '@vitejs/plugin-react';
import { visualizer } from 'rollup-plugin-visualizer';
import { fileURLToPath } from 'node:url';
import documents from './resources/js/documents/plugin.js';

// `ANALYZE=1 npm run build` writes a treemap of every chunk to storage/bundle-stats.html (not served).
const analyze = process.env.ANALYZE === '1';

export default defineConfig(({ isSsrBuild }) => ({
    define: {
        // React SPA page CSS links (/public files) use ?v= this id instead of filemtime.
        __TL_BUILD_ID__: JSON.stringify(Date.now().toString(36)),
    },
    plugins: [
        laravel({
            input: [
                // React SPA.
                'resources/js/spa/main.tsx',
                // SPA panel CSS: base layers, then the panel list.
                // Linked separately by the host view so page CSS can sit between them.
                'resources/js/spa/styles/admin.css',
                'resources/js/spa/styles/physio.css',
                'resources/js/spa/styles/patient.css',
                'resources/js/spa/styles/auth.css',
                'resources/js/spa/styles/booking.css',
                'resources/js/spa/styles/public.css',
                // The site (marketing, blog, site errors): one stylesheet per page (they share styles/site.css, which is
                // not an input) and the vanilla enhancement scripts, with no React in the browser (App\Core\Render\SitePage).
                // print.css is not a browser asset: PrintLayout inlines it (`?inline`) in the renderer bundle.
                'resources/js/spa/styles/site/home.css',
                'resources/js/spa/styles/site/about.css',
                'resources/js/spa/styles/site/policies.css',
                'resources/js/spa/styles/site/contact.css',
                'resources/js/spa/styles/site/blog.css',
                'resources/js/spa/styles/site/errors.css',
                'resources/js/spa/styles/site/not-found.css',
                'resources/js/site/enhance/nav.ts',
                'resources/js/site/enhance/home.ts',
                'resources/js/site/enhance/about.ts',
                'resources/js/site/enhance/contact.ts',
                'resources/js/site/enhance/blog.ts',
                'resources/js/site/enhance/not-found.ts',
            ],
            // Node renderer service: `vite build --ssr` → bootstrap/ssr/renderer.mjs.
            ssr: 'resources/js/renderer/server.ts',


            refresh: true,
        }),
        react(),
        tailwindcss(),
        // Host templates → bootstrap/ssr/documents/document.html and site.html.
        documents(),
        analyze && visualizer({ filename: 'storage/bundle-stats.html', gzipSize: true, brotliSize: true, template: 'treemap' }),
    ],
    resolve: {
        // `@/` is the SPA root (same as tsconfig `paths`). Overrides laravel-vite-plugin's default `@` → resources/js.
        alias: {
            '@': fileURLToPath(new URL('./resources/js/spa', import.meta.url)),
            '@site': fileURLToPath(new URL('./resources/js/site', import.meta.url)),
            '@mail': fileURLToPath(new URL('./resources/js/mail', import.meta.url)),
            '@print': fileURLToPath(new URL('./resources/js/print', import.meta.url)),
            '@renderer': fileURLToPath(new URL('./resources/js/renderer', import.meta.url)),
        },
    },
    // The renderer bundle is self-contained: the image ships it without node_modules,
    // except puppeteer-core (it resolves Chromium at runtime and does not bundle).
    ssr: {
        noExternal: true,
        external: ['puppeteer-core'],
    },
    build: isSsrBuild
        ? {
            target: 'node22',
            rollupOptions: {
                output: { format: 'es', entryFileNames: 'renderer.mjs', inlineDynamicImports: true },
            },
        }
        : {
            rollupOptions: {
                output: {
                    // The panel shells load on demand (shells/PanelShell.tsx), so the icons and the overlay primitives that the
                    // shells and the pages share would split into one tiny chunk per module (over 100 requests on a first
                    // visit). Two chunks keep it at a handful of parallel requests. The small Radix primitives the login and
                    // booking forms use (slot, label, separator and the helpers under them) stay out.
                    manualChunks(id) {
                        // React gets its own chunk: without it Rollup put react and the JSX runtime in `overlays` (the first
                        // manual chunk that uses them), so login and booking downloaded every Radix overlay just for React.
                        if (/\/node_modules\/(react|react-dom|scheduler)\//.test(id)) return 'react';
                        // The same capture pulled the small Radix primitives below into `overlays`, and `main` imports Slot,
                        // so every page downloaded the overlays chunk. They get a chunk of their own.
                        if (/\/node_modules\/@radix-ui\/react-(?:slot|label|separator|primitive|compose-refs|context|id|use-[\w-]+|direction|visually-hidden)\//.test(id)) return 'radix-base';
                        if (id.includes('/node_modules/lucide-react/')) return 'icons';
                        if (/\/node_modules\/(@radix-ui\/react-(?!(?:slot|label|separator|primitive|compose-refs|context|id|use-[\w-]+|direction|visually-hidden)\/)|@floating-ui\/|react-remove-scroll|react-style-singleton|use-callback-ref|use-sidecar|aria-hidden|get-nonce|cmdk\/)/.test(id)) return 'overlays';
                        return undefined;
                    },
                },
            },
        },
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        cors: true,
        // Browser loads the app from localhost:8080 (nginx); HMR must talk to the
        // published Vite port on the host, not the container bind address.
        hmr: {
            host: 'localhost',
            port: 5173,
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
}));
