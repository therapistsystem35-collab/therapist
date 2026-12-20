import { resolve } from 'node:path';

export interface RendererConfig {
    host: string;
    port: number;
    /** Shared secret in `X-Renderer-Token`; `/health` does not need it. */
    token: string;
    fontsDir: string;
    chromiumPath: string | undefined;
    maxBodyBytes: number;
    timeoutsMs: { page: number; mail: number; pdf: number };
    pdfConcurrency: number;
    build: string;
    /**
     * `GET /fixture/{kind}/{name}` for the Laravel /_dev previews. Off when NODE_ENV=production
     * unless RENDERER_FIXTURES=1 (docker-compose.local.yml runs the production image).
     */
    fixtures: boolean;
}

function int(value: string | undefined, fallback: number): number {
    const parsed = Number.parseInt(value ?? '', 10);

    return Number.isFinite(parsed) && parsed > 0 ? parsed : fallback;
}

export function readConfig(env: NodeJS.ProcessEnv = process.env): RendererConfig {
    return {
        host: env.RENDERER_HOST ?? '0.0.0.0',
        port: int(env.RENDERER_PORT, 3100),
        token: env.RENDERER_TOKEN ?? '',
        fontsDir: env.RENDERER_FONTS_DIR ?? resolve(process.cwd(), 'public/fonts'),
        chromiumPath: env.PUPPETEER_EXECUTABLE_PATH,
        maxBodyBytes: int(env.RENDERER_MAX_BODY_BYTES, 5 * 1024 * 1024),
        timeoutsMs: {
            page: int(env.RENDERER_PAGE_TIMEOUT_MS, 5_000),
            mail: int(env.RENDERER_MAIL_TIMEOUT_MS, 5_000),
            pdf: int(env.RENDERER_PDF_TIMEOUT_MS, 30_000),
        },
        pdfConcurrency: int(env.RENDERER_PDF_CONCURRENCY, 2),
        build: typeof __TL_BUILD_ID__ === 'string' ? __TL_BUILD_ID__ : 'dev',
        fixtures: env.RENDERER_FIXTURES === '1' || (env.RENDERER_FIXTURES !== '0' && env.NODE_ENV !== 'production'),
    };
}
