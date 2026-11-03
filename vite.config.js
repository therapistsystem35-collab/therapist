import {
    defineConfig
} from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from "@tailwindcss/vite";
import react from '@vitejs/plugin-react';
import { visualizer } from 'rollup-plugin-visualizer';
import { fileURLToPath } from 'node:url';

// `ANALYZE=1 npm run build` writes a treemap of every chunk to storage/bundle-stats.html (not served).
const analyze = process.env.ANALYZE === '1';

export default defineConfig({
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
            ],


            refresh: true,
        }),
        react(),
        tailwindcss(),
        analyze && visualizer({ filename: 'storage/bundle-stats.html', gzipSize: true, brotliSize: true, template: 'treemap' }),
    ],
    resolve: {
        // `@/` is the SPA root (same as tsconfig `paths`). Overrides laravel-vite-plugin's default `@` → resources/js.
        alias: {
            '@': fileURLToPath(new URL('./resources/js/spa', import.meta.url)),
        },
    },
    server: {
        cors: true,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
