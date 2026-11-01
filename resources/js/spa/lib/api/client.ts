import axios from 'axios';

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
