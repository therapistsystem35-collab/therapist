import type { AddressInfo } from 'node:net';
import type { Server } from 'node:http';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { z } from 'zod';
import { readConfig } from './config';
import { silentLogger } from './log';
import { registries } from './registry';
import { defineEntry, type Registry } from './registry/types';
import { PdfEngine } from './render/pdf';
import { createRendererServer } from './server';

const TOKEN = 'test-token';
const chromium = process.env.PUPPETEER_EXECUTABLE_PATH;

function Broken(): never {
    throw new Error('template bug');
}

const testPages: Registry = {
    ...registries.page,
    _broken: defineEntry({ component: Broken, schema: z.object({}), fixture: {} }),
};

let server: Server;
let base: string;
const pdf = new PdfEngine(chromium, 1, silentLogger);

beforeAll(async () => {
    const config = { ...readConfig({ RENDERER_TOKEN: TOKEN }), maxBodyBytes: 2048 };
    server = createRendererServer(config, {
        registries: { ...registries, page: testPages },
        pdf,
        fontCss: '',
        log: silentLogger,
    });
    await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
    base = `http://127.0.0.1:${(server.address() as AddressInfo).port}`;
});

afterAll(async () => {
    await pdf.close();
    await new Promise((resolve) => server.close(resolve));
});

function post(path: string, body: unknown, token: string | null = TOKEN): Promise<Response> {
    const headers: Record<string, string> = { 'content-type': 'application/json' };
    if (token !== null) {
        headers['x-renderer-token'] = token;
    }

    return fetch(base + path, { method: 'POST', headers, body: typeof body === 'string' ? body : JSON.stringify(body) });
}

const health = (locale: 'en' | 'ar' = 'en') => ({
    template: '_health',
    props: { message: 'hello' },
    locale,
    dir: locale === 'ar' ? 'rtl' : 'ltr',
});

describe('renderer server', () => {
    it('answers /health without a token', async () => {
        const res = await fetch(`${base}/health`);

        expect(res.status).toBe(200);
        expect(await res.json()).toMatchObject({ ok: true, browser: expect.stringMatching(/^(up|down)$/), build: expect.any(String) });
    });

    it('rejects a missing or wrong token with 401', async () => {
        expect((await post('/page', health(), null)).status).toBe(401);
        expect((await post('/page', health(), 'wrong')).status).toBe(401);
    });

    it('renders a page', async () => {
        const res = await post('/page', health());

        expect(res.status).toBe(200);
        const page = '<main data-template="_health"><p>hello</p></main>';
        expect(await res.json()).toEqual({ html: page, head: '', body: page, assets: [], document: { htmlDir: true, bodyClass: null } });
    });

    it('renders a mail with html, text and subject, rtl for Arabic', async () => {
        const res = await post('/mail', health('ar'));
        const body = await res.json();

        expect(res.status).toBe(200);
        expect(body.subject).toBe('hello');
        expect(body.text).toBe('hello');
        expect(body.html).toContain('<html lang="ar" dir="rtl">');
    });

    it('returns 404 for an unknown template or one registered for another kind', async () => {
        expect((await post('/page', { ...health(), template: 'nope' })).status).toBe(404);
        expect((await post('/mail', { ...health(), template: '_broken' })).status).toBe(404);
    });

    it('returns 422 with the issues when props fail the schema', async () => {
        const res = await post('/page', { ...health(), props: {} });

        expect(res.status).toBe(422);
        expect((await res.json()).issues).toEqual([{ path: 'message', message: expect.any(String) }]);
    });

    it('returns 422 when locale or dir is missing', async () => {
        const res = await post('/page', { template: '_health', props: { message: 'x' } });

        expect(res.status).toBe(422);
        expect((await res.json()).issues.map((issue: { path: string }) => issue.path)).toEqual(['locale', 'dir']);
    });

    it('returns 400 for a body that is not JSON and 413 for one over the limit', async () => {
        expect((await post('/page', '{not json')).status).toBe(400);
        expect((await post('/page', { ...health(), props: { message: 'x'.repeat(4096) } })).status).toBe(413);
    });

    it('returns 500 when a template throws', async () => {
        const res = await post('/page', { ...health(), template: '_broken', props: {} });

        expect(res.status).toBe(500);
        expect((await res.json()).message).toBe('Rendering "_broken" failed.');
    });

    it('returns 405 for the wrong method and 404 for an unknown path', async () => {
        const wrongMethod = await fetch(`${base}/page`);

        expect(wrongMethod.status).toBe(405);
        expect(wrongMethod.headers.get('allow')).toBe('POST');
        expect((await fetch(`${base}/nope`)).status).toBe(404);
    });

    it('serves a template fixture for the /_dev previews, with the token', async () => {
        const get = (path: string, token: string | null = TOKEN) =>
            fetch(base + path, { headers: token === null ? {} : { 'x-renderer-token': token } });

        const res = await get('/fixture/mail/_health');
        expect(res.status).toBe(200);
        expect(await res.json()).toEqual({ props: { message: 'renderer ok' } });

        expect((await get('/fixture/mail/_health', null)).status).toBe(401);
        expect((await get('/fixture/mail/nope')).status).toBe(404);
        expect((await get('/fixture/mail/_broken')).status).toBe(404);
        expect((await get('/fixture/page/_broken')).status).toBe(200);
        expect((await get('/fixture/other/_health')).status).toBe(404);
    });

    it('has no fixture endpoint in production', () => {
        expect(readConfig({ NODE_ENV: 'production' }).fixtures).toBe(false);
        expect(readConfig({ NODE_ENV: 'production', RENDERER_FIXTURES: '1' }).fixtures).toBe(true);
        expect(readConfig({ NODE_ENV: 'development' }).fixtures).toBe(true);
        expect(readConfig({ NODE_ENV: 'development', RENDERER_FIXTURES: '0' }).fixtures).toBe(false);
    });

    it.runIf(chromium === undefined)('returns 503 for a PDF when Chromium is not available', async () => {
        expect((await post('/pdf', health())).status).toBe(503);
    });

    it.runIf(chromium !== undefined)('prints a PDF', async () => {
        const res = await post('/pdf', health('ar'));
        const bytes = Buffer.from(await res.arrayBuffer());

        expect(res.status).toBe(200);
        expect(res.headers.get('content-type')).toBe('application/pdf');
        expect(bytes.subarray(0, 5).toString('latin1')).toBe('%PDF-');
    }, 30_000);
});
