import {
    defineConfig
} from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from "@tailwindcss/vite";
import path from 'node:path';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/filament-panel.css',
                'resources/css/public-exercise-share.css',
                'resources/js/app/main.tsx',
                'resources/js/public/main.tsx',
                'resources/js/filament/appointments-calendar.js',
                'resources/js/filament/physio/template-survey-preview.js',
                'resources/js/filament/filament-realtime.js',
            ],


            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': path.resolve('resources/js/app'),
        },
    },
    server: {
        // Docker binds 0.0.0.0; browsers must load HMR from localhost (see public/hot).
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        origin: 'http://localhost:5173',
        hmr: {
            host: 'localhost',
        },
        cors: true,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
