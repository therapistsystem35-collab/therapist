import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

/** Renderer contract suite (`npm run test:renderer`): Node only. From the SPA, only pure lib/ units (no DOM). */
export default defineConfig({
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js/spa', import.meta.url)),
            '@site': fileURLToPath(new URL('./resources/js/site', import.meta.url)),
            '@mail': fileURLToPath(new URL('./resources/js/mail', import.meta.url)),
            '@print': fileURLToPath(new URL('./resources/js/print', import.meta.url)),
            '@renderer': fileURLToPath(new URL('./resources/js/renderer', import.meta.url)),
        },
    },
    test: {
        environment: 'node',
        include: ['resources/js/renderer/**/*.test.ts', 'resources/js/spa/lib/**/*.test.ts'],
        setupFiles: ['resources/js/spa/test/setup.ts'],
    },
});
