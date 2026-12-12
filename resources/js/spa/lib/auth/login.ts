import { t } from '@/lib/i18n/t';
import axios, { isAxiosError } from 'axios';

/**
 * POST /login — the existing Fortify route. JSON clients receive `{redirect}` or `{two_factor: true}`
 * on success, and 422 `{message}` / `{errors, lockout?}` on failure (LoginSpaResponse).
 */
export type LoginLockoutBody = {
  blocked: boolean;
  seconds_remaining: number;
  message: string;
};

export type LoginSuccess = {
  ok: true;
  redirect: string;
};

export type LoginFailure = {
  ok: false;
  message: string;
  email?: string;
  password?: string;
  lockout?: LoginLockoutBody;
};

const client = axios.create({
  withCredentials: true,
  withXSRFToken: true,
  headers: {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
});

export async function submitLogin(body: {
  email: string;
  password: string;
  timezone: string;
  screen_resolution: string;
  'cf-turnstile-response': string;
}): Promise<LoginSuccess | LoginFailure> {
  try {
    const response = await postLogin(body);

    if (response.data.two_factor === true) {
      return { ok: true, redirect: '/two-factor-challenge' };
    }

    const redirect = response.data.redirect;

    return { ok: true, redirect: typeof redirect === 'string' && redirect !== '' ? redirect : '/' };
  } catch (error) {
    return { ok: false, ...readFailure(error) };
  }
}

/** A 419 (stale CSRF token) refreshes the XSRF cookie and retries once, so the user never notices. */
async function postLogin(body: Record<string, unknown>) {
  try {
    return await client.post<Record<string, unknown>>('/login', body);
  } catch (error) {
    if (!isAxiosError(error) || error.response?.status !== 419) {
      throw error;
    }

    await client.get('/sanctum/csrf-cookie');

    return client.post<Record<string, unknown>>('/login', body);
  }
}

function readFailure(error: unknown): Omit<LoginFailure, 'ok'> {
  if (!isAxiosError(error)) {
    return { message: t('kit.lib_auth_login.unable_to_sign_in_please_try_again') };
  }

  if (error.response?.status === 419) {
    return { message: t('kit.lib_auth_login.session_expired_refresh') };
  }

  const data = error.response?.data;
  const body = data !== null && typeof data === 'object' ? (data as Record<string, unknown>) : {};
  const errors = body.errors !== null && typeof body.errors === 'object' ? (body.errors as Record<string, unknown>) : {};
  const email = firstMessage(errors.email);
  const password = firstMessage(errors.password);
  const message = typeof body.message === 'string' && body.message !== '' ? body.message : t('kit.lib_auth_login.unable_to_sign_in_please_try_again');
  const lockout = readLockout(body.lockout);

  return { message, email, password, lockout };
}

function firstMessage(value: unknown): string | undefined {
  if (typeof value === 'string' && value !== '') {
    return value;
  }

  if (Array.isArray(value) && typeof value[0] === 'string' && value[0] !== '') {
    return value[0];
  }

  return undefined;
}

function readLockout(value: unknown): LoginLockoutBody | undefined {
  if (value === null || typeof value !== 'object') {
    return undefined;
  }

  const lockout = value as Record<string, unknown>;

  return {
    blocked: lockout.blocked === true,
    seconds_remaining: typeof lockout.seconds_remaining === 'number' ? Math.max(0, lockout.seconds_remaining) : 0,
    message: typeof lockout.message === 'string' ? lockout.message : '',
  };
}
