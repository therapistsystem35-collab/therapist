import axios, { isAxiosError, type InternalAxiosRequestConfig } from 'axios';
import { spaConfig } from '../spaConfig';
import { clearSessionUiPrefs } from '../uiPrefs/sessionStore';
import { sessionRecovery } from './errorPolicy';

/**
 * A request with no answer after this long fails (axios `ECONNABORTED`) instead of leaving the page
 * on a spinner, or a save button locked, for as long as the connection hangs. Queries retry it once.
 */
export const REQUEST_TIMEOUT_MS = 30_000;

/**
 * File uploads, and server work the request waits for (backup download, catalog seeding, article
 * import): nginx's own limit (fastcgi_read_timeout 300).
 */
export const LONG_REQUEST_TIMEOUT_MS = 300_000;

/** Frozen pages (CLAUDE.md): Admin Leads and WhatsApp Messages keep their requests without a timeout. */
const WITHOUT_TIMEOUT = [/^\/?admin\/leads(\/|\?|$)/, /^\/?admin\/whatsapp-messages(\/|\?|$)/];

/**
 * The timeout a request goes out with. A call that sets its own timeout keeps it; an upload
 * (FormData body) gets the long one; everything else the default.
 */
export function requestTimeout(url: string | undefined, data: unknown, timeout: number | undefined): number {
  if (WITHOUT_TIMEOUT.some((rule) => rule.test(url ?? ''))) {
    return 0;
  }

  if (timeout !== REQUEST_TIMEOUT_MS) {
    return timeout ?? 0;
  }

  return typeof FormData !== 'undefined' && data instanceof FormData ? LONG_REQUEST_TIMEOUT_MS : REQUEST_TIMEOUT_MS;
}

/**
 * Axios client for the Laravel JSON API (Sanctum stateful SPA, same domain).
 * Sends the session cookie and the XSRF-TOKEN cookie as X-XSRF-TOKEN.
 */
export const api = axios.create({
  baseURL: '/api',
  withCredentials: true,
  withXSRFToken: true,
  timeout: REQUEST_TIMEOUT_MS,
  headers: {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
});

api.interceptors.request.use((config) => {
  config.timeout = requestTimeout(config.url, config.data, config.timeout);

  return config;
});

type RetriableConfig = InternalAxiosRequestConfig & { csrfRetried?: boolean };

let leavingForLogin = false;

/**
 * Session expiry inside a panel. A 419 refreshes the XSRF cookie and retries once (a remembered
 * user is still signed in); a 401, or a second 419, goes to login. The failed request never
 * settles, so pages keep their busy state instead of flashing an error while the page unloads.
 */
api.interceptors.response.use(undefined, async (error: unknown) => {
  if (!isAxiosError(error) || spaConfig().panel === null) {
    throw error;
  }

  const config = error.config as RetriableConfig | undefined;
  const action = sessionRecovery(error.response?.status ?? null, config?.csrfRetried === true);

  if (action === 'refresh-csrf' && config !== undefined) {
    config.csrfRetried = true;
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });

    return api.request(config);
  }

  if (action === 'login') {
    if (!leavingForLogin) {
      leavingForLogin = true;
      clearSessionUiPrefs();
      window.location.assign('/login');
    }

    return new Promise<never>(() => undefined);
  }

  throw error;
});
