import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

/**
 * Renderer contract suite plus the SPA tests (`npm run test:renderer`, `npm run test:spa`). Node by default;
 * a test that mounts components opts in with `// @vitest-environment jsdom`.
 */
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
        include: ['resources/js/renderer/**/*.test.ts', 'resources/js/site/**/*.test.ts', 'resources/js/spa/**/*.test.{ts,tsx}'],
        setupFiles: ['resources/js/spa/test/setup.ts'],
    },
});
