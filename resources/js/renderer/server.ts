import { timingSafeEqual } from 'node:crypto';
import { createServer, type IncomingMessage, type Server, type ServerResponse } from 'node:http';
import { pathToFileURL } from 'node:url';
import { z } from 'zod';
import { readConfig, type RendererConfig } from './config';
import { consoleLogger, type Logger } from './log';
import { runPrerender } from './prerender';
import { registries as defaultRegistries } from './registry';
import type { Registry, RenderKind } from './registry/types';
import { loadFontCss } from './render/fonts';
import { TimeoutError, withTimeout } from './render/limit';
import { BrowserUnavailableError, PdfEngine } from './render/pdf';
import { renderMail, renderPageParts, renderPrintDocument } from './render/templates';

const KINDS: readonly RenderKind[] = ['page', 'mail', 'pdf'];

const envelope = z.object({
    template: z.string().min(1),
    props: z.record(z.string(), z.unknown()).default({}),
    locale: z.enum(['en', 'ar']),
    dir: z.enum(['ltr', 'rtl']),
});

class HttpError extends Error {
    constructor(
        readonly status: number,
        message: string,
        readonly extra: Record<string, unknown> = {},
    ) {
        super(message);
    }
}

export interface RendererDeps {
    registries: Record<RenderKind, Registry>;
    pdf: PdfEngine;
    fontCss: string;
    log: Logger;
}

function sendJson(res: ServerResponse, status: number, body: unknown, headers: Record<string, string> = {}): void {
    const payload = JSON.stringify(body);
    res.writeHead(status, { 'content-type': 'application/json; charset=utf-8', 'content-length': Buffer.byteLength(payload), ...headers });
    res.end(payload);
}

function tokenMatches(expected: string, given: string | string[] | undefined): boolean {
    if (expected === '' || typeof given !== 'string') {
        return false;
    }

    const a = Buffer.from(expected);
    const b = Buffer.from(given);

    return a.length === b.length && timingSafeEqual(a, b);
}

async function readJson(req: IncomingMessage, limit: number): Promise<unknown> {
    const declared = Number(req.headers['content-length'] ?? 0);
    if (declared > limit) {
        throw new HttpError(413, `Body is larger than ${limit} bytes.`);
    }

    const chunks: Buffer[] = [];
    let size = 0;

    for await (const chunk of req) {
        size += (chunk as Buffer).length;
        if (size > limit) {
            throw new HttpError(413, `Body is larger than ${limit} bytes.`);
        }
        chunks.push(chunk as Buffer);
    }

    try {
        return JSON.parse(Buffer.concat(chunks).toString('utf8'));
    } catch {
        throw new HttpError(400, 'Body is not valid JSON.');
    }
}

function issuesOf(error: z.ZodError): Array<{ path: string; message: string }> {
    return error.issues.map((issue) => ({ path: issue.path.map(String).join('.'), message: issue.message }));
}

async function handleRender(kind: RenderKind, req: IncomingMessage, res: ServerResponse, config: RendererConfig, deps: RendererDeps): Promise<void> {
    if (!tokenMatches(config.token, req.headers['x-renderer-token'])) {
        throw new HttpError(401, 'Missing or wrong X-Renderer-Token.');
    }

    const request = envelope.safeParse(await readJson(req, config.maxBodyBytes));
    if (!request.success) {
        throw new HttpError(422, 'The request envelope is invalid.', { issues: issuesOf(request.error) });
    }

    const { template, locale, dir } = request.data;
    const entry = Object.hasOwn(deps.registries[kind], template) ? deps.registries[kind][template] : undefined;
    if (entry === undefined) {
        throw new HttpError(404, `No ${kind} template named "${template}".`);
    }

    const props = entry.schema.safeParse(request.data.props);
    if (!props.success) {
        throw new HttpError(422, `Props for "${template}" are invalid.`, { issues: issuesOf(props.error) });
    }

    const ctx = { locale, dir };
    const started = Date.now();

    try {
        if (kind === 'page') {
            sendJson(res, 200, await withTimeout(Promise.resolve().then(() => renderPageParts(entry, props.data, ctx)), config.timeoutsMs.page));
        } else if (kind === 'mail') {
            sendJson(res, 200, await withTimeout(renderMail(entry, props.data, ctx), config.timeoutsMs.mail));
        } else {
            const html = renderPrintDocument(entry, props.data, ctx, `<style>${deps.fontCss}</style>`);
            const pdf = await withTimeout(deps.pdf.print(html, entry.pdf?.(props.data)), config.timeoutsMs.pdf);
            res.writeHead(200, { 'content-type': 'application/pdf', 'content-length': pdf.byteLength });
            res.end(Buffer.from(pdf));
        }
    } catch (error) {
        if (error instanceof TimeoutError) {
            throw new HttpError(504, `Rendering "${template}" timed out.`);
        }
        if (error instanceof BrowserUnavailableError) {
            throw new HttpError(503, 'The PDF browser is not available.');
        }

        deps.log.error('template_failed', { kind, template, error: error instanceof Error ? (error.stack ?? error.message) : String(error) });
        throw new HttpError(500, `Rendering "${template}" failed.`);
    }

    deps.log.info('rendered', { kind, template, locale, ms: Date.now() - started });
}

/** The fixture props of one template, for the Laravel /_dev/mail and /_dev/print previews (S4.5). */
function handleFixture(path: string, req: IncomingMessage, res: ServerResponse, config: RendererConfig, deps: RendererDeps): void {
    if (req.method !== 'GET') {
        throw new HttpError(405, 'Use GET.', { allow: 'GET' });
    }
    if (!tokenMatches(config.token, req.headers['x-renderer-token'])) {
        throw new HttpError(401, 'Missing or wrong X-Renderer-Token.');
    }

    const [, , kind, name] = path.split('/').map((part) => decodeURIComponent(part));
    const registry = KINDS.includes(kind as RenderKind) ? deps.registries[kind as RenderKind] : undefined;
    const entry = registry !== undefined && name !== undefined && Object.hasOwn(registry, name) ? registry[name] : undefined;

    if (entry === undefined) {
        throw new HttpError(404, `No ${kind} template named "${name}".`);
    }

    sendJson(res, 200, { props: entry.fixture });
}

export function createRendererServer(config: RendererConfig, deps: RendererDeps): Server {
    return createServer((req, res) => {
        const path = (req.url ?? '/').split('?')[0];

        const handle = async (): Promise<void> => {
            if (path === '/health') {
                if (req.method !== 'GET') {
                    throw new HttpError(405, 'Use GET.', { allow: 'GET' });
                }
                sendJson(res, 200, { ok: true, browser: deps.pdf.status(), build: config.build });

                return;
            }

            if (config.fixtures && path.startsWith('/fixture/')) {
                handleFixture(path, req, res, config, deps);

                return;
            }

            const kind = KINDS.find((k) => path === `/${k}`);
            if (kind === undefined) {
                throw new HttpError(404, 'Not found.');
            }
            if (req.method !== 'POST') {
                throw new HttpError(405, 'Use POST.', { allow: 'POST' });
            }

            await handleRender(kind, req, res, config, deps);
        };

        handle().catch((error: unknown) => {
            const status = error instanceof HttpError ? error.status : 500;
            const { allow, ...extra } = error instanceof HttpError ? error.extra : {};

            if (!(error instanceof HttpError)) {
                deps.log.error('request_failed', { path, error: String(error) });
            }

            if (res.headersSent) {
                res.destroy();

                return;
            }

            const message = error instanceof Error ? error.message : 'Internal error.';
            sendJson(res, status, { message, ...extra }, typeof allow === 'string' ? { allow } : {});
        });
    });
}

export function start(config: RendererConfig = readConfig(), log: Logger = consoleLogger): Server {
    if (config.token === '') {
        throw new Error('RENDERER_TOKEN is not set.');
    }

    const pdf = new PdfEngine(config.chromiumPath, config.pdfConcurrency, log);
    const server = createRendererServer(config, { registries: defaultRegistries, pdf, fontCss: loadFontCss(config.fontsDir, log), log });

    server.listen(config.port, config.host, () => log.info('listening', { host: config.host, port: config.port, build: config.build }));
    pdf.warm();

    const shutdown = (): void => {
        server.close();
        void pdf.close().finally(() => process.exit(0));
    };
    process.once('SIGTERM', shutdown);
    process.once('SIGINT', shutdown);

    return server;
}

if (process.argv[1] !== undefined && import.meta.url === pathToFileURL(process.argv[1]).href) {
    if (process.argv[2] === 'prerender') {
        runPrerender().catch((error: unknown) => {
            console.error(error);
            process.exit(1);
        });
    } else {
        start();
    }
}
