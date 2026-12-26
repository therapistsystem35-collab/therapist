// @vitest-environment jsdom
import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { bodyOf, reply, stubApi, type ApiStub } from '@/test/api';

let api: ApiStub;
let auth: typeof import('./postAuth');

// postAuth's client is its own axios instance: it takes the stubbed adapter when the module loads.
beforeAll(async () => {
  api = stubApi();
  auth = await import('./postAuth');
});

afterAll(() => api.restore());

afterEach(() => vi.unstubAllGlobals());

describe('postAuth', () => {
  it('returns the JSON answer of a success as it is', async () => {
    api.on('POST /forgot-password', { status: 'We have emailed your password reset link.' });

    expect(await auth.postAuth('/forgot-password', { email: 'rana@example.com' })).toEqual({ status: 'We have emailed your password reset link.' });
    expect(bodyOf(api.last('POST /forgot-password'))).toEqual({ email: 'rana@example.com' });
  });

  it('reads a success without a JSON body as OK', async () => {
    api.on('POST /logout', '');

    expect(await auth.postAuth('/logout', {})).toEqual({ status: 'OK' });
  });

  it('keeps the field errors of a 4xx, and turns a bare message into a form error', async () => {
    api.on('POST /reset-password', reply(422, { message: 'Invalid.', errors: { password: ['Too short.'] } }));
    expect(await auth.postAuth('/reset-password', {})).toEqual({ message: 'Invalid.', errors: { password: ['Too short.'] } });

    api.on('POST /reset-password', reply(429, { message: 'Too many attempts.' }));
    expect(await auth.postAuth('/reset-password', {})).toEqual({ message: 'Too many attempts.', errors: { form: ['Too many attempts.'] } });

    api.on('POST /reset-password', reply(403, 'Forbidden'));
    expect(await auth.postAuth('/reset-password', {})).toEqual({ errors: { form: ['Something went wrong. Please try again.'] } });
  });

  it('throws on a server error', async () => {
    api.on('POST /reset-password', reply(500, { message: 'Server Error' }));

    await expect(auth.postAuth('/reset-password', {})).rejects.toThrow();
  });
});

describe('followAuth', () => {
  it('loads the redirect, and stays without one', () => {
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign });

    auth.followAuth({ status: 'OK' });
    expect(assign).not.toHaveBeenCalled();

    auth.followAuth({ redirect: '/physio-dashboard' });
    expect(assign).toHaveBeenCalledWith('/physio-dashboard');
  });
});
