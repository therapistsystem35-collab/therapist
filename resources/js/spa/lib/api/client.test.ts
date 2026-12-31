// @vitest-environment jsdom
import { isAxiosError, type AxiosAdapter } from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { invalid, reply, stubApi, type ApiStub } from '@/test/api';
import type { Panel } from '../spaConfig';
import { LONG_REQUEST_TIMEOUT_MS, REQUEST_TIMEOUT_MS, api, requestTimeout } from './client';

let stub: ApiStub;
let assign: ReturnType<typeof vi.fn>;

function inPanel(panel: Panel | null): void {
  window.__theralinkSpa = { panel, basename: '', echo: null, rum: { enabled: false, endpoint: '', script: '', sample_rate: 1 } };
}

async function settles(request: Promise<unknown>): Promise<boolean> {
  return Promise.race([
    request.then(
      () => true,
      () => true,
    ),
    new Promise<boolean>((resolve) => setTimeout(() => resolve(false), 30)),
  ]);
}

beforeEach(() => {
  stub = stubApi();
  assign = vi.fn();
  vi.stubGlobal('location', { ...window.location, assign });
  inPanel('physio');
  window.localStorage.clear();
});

afterEach(() => {
  stub.restore();
  vi.unstubAllGlobals();
  delete window.__theralinkSpa;
  window.localStorage.clear();
});

describe('api client', () => {
  it('sends JSON requests under /api with the session and XSRF cookies', () => {
    expect(api.defaults.baseURL).toBe('/api');
    expect(api.defaults.withCredentials).toBe(true);
    expect(api.defaults.withXSRFToken).toBe(true);
  });

  it('passes other failures to the page', async () => {
    stub.on('POST /physio/patients', invalid({ name: ['Required.'] }));

    const error = await api.post('/physio/patients', {}).catch((caught: unknown) => caught);
    expect(isAxiosError(error) && error.response?.status).toBe(422);
    expect(assign).not.toHaveBeenCalled();
  });

  it('on a 419, refreshes the XSRF cookie and retries the request once', async () => {
    let tries = 0;
    stub.on('GET /sanctum/csrf-cookie', {});
    stub.on('GET /physio/patients', () => (++tries === 1 ? reply(419, { message: 'CSRF token mismatch.' }) : { data: [] }));

    const response = await api.get('/physio/patients');

    expect(response.data).toEqual({ data: [] });
    expect(stub.requests.map((request) => `${request.method} ${request.url}`)).toEqual([
      'GET /physio/patients',
      'GET /sanctum/csrf-cookie',
      'GET /physio/patients',
    ]);
  });

  it('outside a panel, leaves a 401 to the page', async () => {
    inPanel(null);
    stub.on('GET /me', reply(401, { message: 'Unauthenticated.' }));

    const error = await api.get('/me').catch((caught: unknown) => caught);
    expect(isAxiosError(error) && error.response?.status).toBe(401);
    expect(assign).not.toHaveBeenCalled();
  });

  it('in a panel, goes to login once when the session is gone, and never settles the request', async () => {
    stub.on('GET /sanctum/csrf-cookie', {});
    stub.on('GET /physio/patients', reply(419, { message: 'CSRF token mismatch.' }));
    stub.on('GET /me', reply(401, { message: 'Unauthenticated.' }));
    window.localStorage.setItem('physio.session.income-statement.view', JSON.stringify({ value: 'analytics', expiresAt: Date.now() + 60_000 }));

    expect(await settles(api.get('/physio/patients'))).toBe(false);
    expect(await settles(api.get('/me'))).toBe(false);

    expect(stub.calls('GET /sanctum/csrf-cookie')).toHaveLength(1);
    expect(assign).toHaveBeenCalledTimes(1);
    expect(assign).toHaveBeenCalledWith('/login');
    expect(window.localStorage.getItem('physio.session.income-statement.view')).toBeNull();
  });
});

describe('requestTimeout', () => {
  it('gives every request the default timeout', () => {
    expect(api.defaults.timeout).toBe(REQUEST_TIMEOUT_MS);
    expect(requestTimeout('/physio/patients', undefined, REQUEST_TIMEOUT_MS)).toBe(30_000);
    expect(requestTimeout('/physio/patients', { name: 'Ali' }, REQUEST_TIMEOUT_MS)).toBe(30_000);
  });

  it('gives an upload the long timeout', () => {
    expect(requestTimeout('/physio/patients/x/documents', new FormData(), REQUEST_TIMEOUT_MS)).toBe(LONG_REQUEST_TIMEOUT_MS);
  });

  it('keeps a timeout the call set itself', () => {
    expect(requestTimeout('/admin/seeds', {}, LONG_REQUEST_TIMEOUT_MS)).toBe(300_000);
    expect(requestTimeout('/admin/seeds', {}, 5_000)).toBe(5_000);
  });

  it('leaves the frozen Leads and WhatsApp Messages pages without a timeout', () => {
    expect(requestTimeout('/admin/leads', undefined, REQUEST_TIMEOUT_MS)).toBe(0);
    expect(requestTimeout('/admin/leads/abc/follow-up', undefined, REQUEST_TIMEOUT_MS)).toBe(0);
    expect(requestTimeout('/admin/whatsapp-messages?page=2', undefined, REQUEST_TIMEOUT_MS)).toBe(0);
    expect(requestTimeout('/admin/leadsboard', undefined, REQUEST_TIMEOUT_MS)).toBe(30_000);
  });

  it('sends the timeout with the request', async () => {
    const seen: Array<number | undefined> = [];
    const adapter: AxiosAdapter = async (config) => {
      seen.push(config.timeout);
      return { data: {}, status: 200, statusText: 'OK', headers: {}, config };
    };

    await api.get('/physio/patients', { adapter });
    await api.post('/physio/upload', new FormData(), { adapter });

    expect(seen).toEqual([REQUEST_TIMEOUT_MS, LONG_REQUEST_TIMEOUT_MS]);
  });
});
