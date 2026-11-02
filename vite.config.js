import {
    defineConfig
} from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from "@tailwindcss/vite";
import react from '@vitejs/plugin-react';

export default defineConfig({
    define: {
        // React SPA page CSS links (/public files) use ?v= this id instead of filemtime.
        __TL_BUILD_ID__: JSON.stringify(Date.now().toString(36)),
    },
    plugins: [
        laravel({
            input: [
                'resources/css/filament-panel.css',
                'resources/css/public-exercise-share.css',
                'resources/css/booking-public.css',
                'resources/js/booking-public.js',
                'resources/js/filament/appointments-calendar.js',
                'resources/js/filament/physio/template-survey-preview.js',
                'resources/js/filament/filament-realtime.js',
                // React SPA (migration Phase 1.2). Keep the entries above until their pages are migrated.
                'resources/js/spa/main.tsx',
                // SPA panel CSS (Phase 1.3): base = Filament layers, then the panel list.
                // Linked separately by the host view so page CSS can sit between them.
                'resources/js/spa/styles/base/admin.css',
                'resources/js/spa/styles/base/physio.css',
                'resources/js/spa/styles/base/patient.css',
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
    ],
    server: {
        cors: true,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
