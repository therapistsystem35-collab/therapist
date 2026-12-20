import { AxiosError, type AxiosResponse } from 'axios';
import { describe, expect, it } from 'vitest';
import { isNotFound } from './errors';

function failure(status: number): AxiosError {
  return new AxiosError('failed', undefined, undefined, undefined, { status } as AxiosResponse);
}

describe('isNotFound', () => {
  it('is true for a record that is gone or not this user\'s', () => {
    expect(isNotFound(failure(404))).toBe(true);
    expect(isNotFound(failure(403))).toBe(true);
  });

  it('is false for a failure worth retrying', () => {
    expect(isNotFound(failure(500))).toBe(false);
    expect(isNotFound(new AxiosError('Network Error'))).toBe(false);
    expect(isNotFound(new Error('boom'))).toBe(false);
  });
});
