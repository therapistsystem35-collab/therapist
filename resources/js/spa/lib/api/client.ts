import axios, { isAxiosError, type InternalAxiosRequestConfig } from 'axios';
import { spaConfig } from '../spaConfig';
import { clearSessionUiPrefs } from '../uiPrefs/sessionStore';
import { sessionRecovery } from './errorPolicy';

/**
 * Axios client for the Laravel JSON API (Sanctum stateful SPA, same domain).
 * Sends the session cookie and the XSRF-TOKEN cookie as X-XSRF-TOKEN.
 */
export const api = axios.create({
  baseURL: '/api',
  withCredentials: true,
  withXSRFToken: true,
  headers: {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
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
