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
                'resources/css/booking-public.css',
                'resources/js/booking-public.js',
                // React SPA (migration Phase 1.2). Keep the entries above until their pages are migrated.
                'resources/js/spa/main.tsx',
                // SPA panel CSS (Phase 1.3): base = Filament layers, then the panel list.
                // Linked separately by the host view so page CSS can sit between them.
                'resources/js/spa/styles/admin.css',
                'resources/js/spa/styles/physio.css',
                'resources/js/spa/styles/patient.css',
                'resources/js/spa/styles/auth.css',
                'resources/js/spa/styles/booking.css',
                'resources/js/spa/styles/public.css',
                // React-only frontend plan S3: the site (marketing, blog, site errors). print.css is not
                // a browser asset: PrintLayout inlines it (`?inline`) in the renderer bundle.
                'resources/js/spa/styles/site.css',
                // S4.1: hydrates the server-rendered site pages (App\Core\Render\SitePage).
                'resources/js/site/entry-client.tsx',
            ],
            // Node renderer service (8-react-only-frontend-plan.md S1): `vite build --ssr` → bootstrap/ssr/renderer.mjs.
            ssr: 'resources/js/renderer/server.ts',


            refresh: true,
        }),
        react(),
        tailwindcss(),
        // Host documents (8-react-only-frontend-plan.md S2) → bootstrap/ssr/documents/*.html.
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
        : {},
    server: {
        cors: true,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
}));
