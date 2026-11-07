import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { bodyOf, invalid, reply, stubApi, type ApiStub } from '@/test/api';

let api: ApiStub;
let submitLogin: typeof import('./login').submitLogin;

const body = {
  email: 'rana@example.com',
  password: 'secret',
  timezone: 'Asia/Beirut',
  screen_resolution: '1920x1080',
  'cf-turnstile-response': 'token',
};

// The login client is its own axios instance: it takes the stubbed adapter when the module loads.
beforeAll(async () => {
  api = stubApi();
  ({ submitLogin } = await import('./login'));
});

afterAll(() => api.restore());

describe('submitLogin', () => {
  it('posts the form to /login and follows the redirect', async () => {
    api.on('POST /login', { redirect: '/physio-dashboard' });

    expect(await submitLogin(body)).toEqual({ ok: true, redirect: '/physio-dashboard' });
    expect(bodyOf(api.last('POST /login'))).toEqual(body);
  });

  it('goes to the two-factor challenge, or home without a redirect', async () => {
    api.on('POST /login', { two_factor: true });
    expect(await submitLogin(body)).toEqual({ ok: true, redirect: '/two-factor-challenge' });

    api.on('POST /login', { redirect: '' });
    expect(await submitLogin(body)).toEqual({ ok: true, redirect: '/' });
  });

  it('reads the field errors and the lockout from a 422', async () => {
    api.on(
      'POST /login',
      reply(422, {
        message: 'Check your details.',
        errors: { email: ['These credentials do not match our records.'], password: ['Required.'] },
        lockout: { blocked: true, seconds_remaining: -5, message: 'Too many attempts.' },
      }),
    );

    expect(await submitLogin(body)).toEqual({
      ok: false,
      message: 'Check your details.',
      email: 'These credentials do not match our records.',
      password: 'Required.',
      lockout: { blocked: true, seconds_remaining: 0, message: 'Too many attempts.' },
    });
  });

  it('falls back to a generic message without one, or when the request never reached the server', async () => {
    api.on('POST /login', invalid({}, ''));
    expect(await submitLogin(body)).toMatchObject({ ok: false, message: 'Unable to sign in. Please try again.', lockout: undefined });

    api.on('POST /login', () => {
      throw new Error('offline');
    });
    const failure = await submitLogin(body);
    expect(failure.ok).toBe(false);
    expect(failure.ok === false && failure.message).toMatch(/sign in/i);
  });
});
