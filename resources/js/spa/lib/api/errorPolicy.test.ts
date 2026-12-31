import { AxiosError, AxiosHeaders, type AxiosResponse } from 'axios';
import { describe, expect, it } from 'vitest';
import { httpStatus, isSessionError, isTimeout, sessionRecovery, shouldRetryQuery, shouldToastMutationError, shouldToastQueryError } from './errorPolicy';

function httpError(status: number): AxiosError {
  const response = { status, statusText: '', headers: {}, config: { headers: new AxiosHeaders() }, data: {} } as AxiosResponse;

  return new AxiosError(`HTTP ${status}`, 'ERR_BAD_RESPONSE', undefined, undefined, response);
}

const networkError = new AxiosError('Network Error', 'ERR_NETWORK');
const timeoutError = new AxiosError('timeout of 30000ms exceeded', 'ECONNABORTED');

describe('errorPolicy', () => {
  it('reads the status of an Axios error and nothing else', () => {
    expect(httpStatus(httpError(503))).toBe(503);
    expect(httpStatus(networkError)).toBeNull();
    expect(httpStatus(new Error('boom'))).toBeNull();
  });

  it('treats 401 and 419 as session errors', () => {
    expect(isSessionError(httpError(401))).toBe(true);
    expect(isSessionError(httpError(419))).toBe(true);
    expect(isSessionError(httpError(403))).toBe(false);
    expect(isSessionError(networkError)).toBe(false);
  });

  it('refreshes the CSRF cookie once on 419, then sends the user to login', () => {
    expect(sessionRecovery(419, false)).toBe('refresh-csrf');
    expect(sessionRecovery(419, true)).toBe('login');
    expect(sessionRecovery(401, false)).toBe('login');
    expect(sessionRecovery(422, false)).toBe('none');
    expect(sessionRecovery(null, false)).toBe('none');
  });

  it('retries network and server failures twice, never a 4xx', () => {
    expect(shouldRetryQuery(0, networkError)).toBe(true);
    expect(shouldRetryQuery(1, httpError(500))).toBe(true);
    expect(shouldRetryQuery(2, httpError(500))).toBe(false);
    expect(shouldRetryQuery(0, httpError(403))).toBe(false);
    expect(shouldRetryQuery(0, httpError(404))).toBe(false);
  });

  it('toasts a query failure only when nothing is on screen and the session is fine', () => {
    expect(shouldToastQueryError(httpError(500), false)).toBe(true);
    expect(shouldToastQueryError(httpError(500), true)).toBe(false);
    expect(shouldToastQueryError(httpError(401), false)).toBe(false);
  });

  it('toasts a mutation failure only when the mutation has no onError of its own', () => {
    expect(shouldToastMutationError(httpError(500), false)).toBe(true);
    expect(shouldToastMutationError(httpError(500), true)).toBe(false);
    expect(shouldToastMutationError(httpError(419), false)).toBe(false);
  });

  it('knows a request that got no answer within its timeout', () => {
    expect(isTimeout(timeoutError)).toBe(true);
    expect(isTimeout(new AxiosError('timeout', 'ETIMEDOUT'))).toBe(true);
    expect(isTimeout(networkError)).toBe(false);
    expect(isTimeout(httpError(504))).toBe(false);
    expect(isTimeout(new Error('timeout'))).toBe(false);
  });

  it('retries a timed-out query once, other network failures twice', () => {
    expect(shouldRetryQuery(0, timeoutError)).toBe(true);
    expect(shouldRetryQuery(1, timeoutError)).toBe(false);
    expect(shouldRetryQuery(1, networkError)).toBe(true);
    expect(shouldRetryQuery(2, networkError)).toBe(false);
  });
});
