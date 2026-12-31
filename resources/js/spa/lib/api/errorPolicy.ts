import { isAxiosError } from 'axios';

/** HTTP status of an Axios error; null for network failures and non-Axios errors. */
export function httpStatus(error: unknown): number | null {
  return isAxiosError(error) ? (error.response?.status ?? null) : null;
}

/** 401 (signed out) or 419 (CSRF token tied to an expired session). The API client handles both. */
export function isSessionError(error: unknown): boolean {
  const status = httpStatus(error);

  return status === 401 || status === 419;
}

/** What the API client does after a panel request fails with `status`. */
export function sessionRecovery(status: number | null, csrfRetried: boolean): 'refresh-csrf' | 'login' | 'none' {
  if (status === 419 && !csrfRetried) {
    return 'refresh-csrf';
  }

  return status === 401 || status === 419 ? 'login' : 'none';
}

/** The request got no answer within its timeout (client.ts). */
export function isTimeout(error: unknown): boolean {
  return isAxiosError(error) && error.response === undefined && (error.code === 'ECONNABORTED' || error.code === 'ETIMEDOUT');
}

/**
 * Query retry: a 4xx answer will not change on retry; network and 5xx failures get two more tries.
 * A timeout gets one, so a hanging connection shows its error after two timeouts, not three.
 */
export function shouldRetryQuery(failureCount: number, error: unknown): boolean {
  const status = httpStatus(error);

  if (status !== null && status >= 400 && status < 500) {
    return false;
  }

  return failureCount < (isTimeout(error) ? 1 : 2);
}

/**
 * The global query toast covers a query that failed with nothing on screen. A background refetch
 * that fails keeps showing the last data (polled badges, progress), so it stays quiet.
 */
export function shouldToastQueryError(error: unknown, hasData: boolean): boolean {
  return !hasData && !isSessionError(error);
}

/** The global mutation toast covers mutations without their own onError. */
export function shouldToastMutationError(error: unknown, hasOwnHandler: boolean): boolean {
  return !hasOwnHandler && !isSessionError(error);
}
