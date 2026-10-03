import {
    defineConfig
} from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from "@tailwindcss/vite";

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/filament-panel.css',
                'resources/js/filament/appointments-calendar.js',
                'resources/js/filament/physio/template-survey-preview.js',
                'resources/js/filament/notification-inbox.js',
                'resources/js/filament/presence-online.js',
            ],

            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        cors: true,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
