import { AxiosError, AxiosHeaders, type AxiosResponse } from 'axios';
import { describe, expect, it } from 'vitest';
import { t } from '../i18n/t';
import { mutationFailure } from './mutation';

function httpError(status: number, data: Record<string, unknown> = {}): AxiosError {
  const response = { status, statusText: '', headers: {}, config: { headers: new AxiosHeaders() }, data } as AxiosResponse;

  return new AxiosError(`HTTP ${status}`, 'ERR_BAD_RESPONSE', undefined, undefined, response);
}

const invalid = () => httpError(422, { message: 'The name field is required.', errors: { name: ['The name field is required.'], price: ['The price must be a number.'] } });

describe('mutationFailure', () => {
  it('asks a form to fix its fields on a 422 and lists the messages', () => {
    expect(mutationFailure(invalid(), 'Could not save the plan', true)).toEqual({
      title: t('kit.request_failed.fields'),
      body: 'The name field is required.\nThe price must be a number.',
    });
  });

  it('gives a non-form 422 the failure title with the server message', () => {
    expect(mutationFailure(invalid(), 'Could not delete the plan', false)).toEqual({
      title: 'Could not delete the plan',
      body: 'The name field is required.',
    });
  });

  it('gives a server error the failure title with its message', () => {
    expect(mutationFailure(httpError(500, { message: 'Storage is full.' }), 'Could not save the plan', true)).toEqual({
      title: 'Could not save the plan',
      body: 'Storage is full.',
    });
  });

  it('gives a non-Axios error the failure title with no body', () => {
    expect(mutationFailure(new Error('boom'), 'Could not save the plan', true)).toEqual({ title: 'Could not save the plan', body: '' });
  });

  it('stays quiet on session failures', () => {
    expect(mutationFailure(httpError(401), 'Could not save the plan', true)).toBeNull();
    expect(mutationFailure(httpError(419), 'Could not save the plan', false)).toBeNull();
  });
});
