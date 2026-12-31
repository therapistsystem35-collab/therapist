import { AxiosError, type AxiosResponse } from 'axios';
import { describe, expect, it } from 'vitest';
import { axiosMessage, isNotFound } from './errors';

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

describe('axiosMessage', () => {
  it('says the request took too long when no answer came in time', () => {
    expect(axiosMessage(new AxiosError('timeout of 30000ms exceeded', 'ECONNABORTED'))).toBe('This is taking too long. Check your connection and try again.');
  });

  it('reads the first validation message, then the response message', () => {
    const invalid = new AxiosError('failed', undefined, undefined, undefined, {
      status: 422,
      data: { message: 'Invalid.', errors: { name: ['Name is required.'] } },
    } as AxiosResponse);
    const server = new AxiosError('failed', undefined, undefined, undefined, { status: 500, data: { message: 'Down.' } } as AxiosResponse);

    expect(axiosMessage(invalid)).toBe('Name is required.');
    expect(axiosMessage(server)).toBe('Down.');
    expect(axiosMessage(new Error('boom'))).toBe('');
  });
});
