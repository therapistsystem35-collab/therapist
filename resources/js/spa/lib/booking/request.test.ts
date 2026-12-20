import { describe, expect, it, vi } from 'vitest';

const request = vi.fn();
vi.mock('axios', () => ({ default: { create: () => ({ request }) } }));

describe('bookingRequest', () => {
  it('says offline when no answer came at all, server error for a 5xx, and failed for an answer it cannot read', async () => {
    const { bookingRequest } = await import('./request');

    request.mockRejectedValueOnce(new Error('Network Error'));
    expect(await bookingRequest('get', '/book/demo')).toEqual({ kind: 'offline' });

    request.mockResolvedValueOnce({ status: 500, data: '<html>' });
    expect(await bookingRequest('get', '/book/demo')).toEqual({ kind: 'server_error' });

    request.mockResolvedValueOnce({ status: 419, data: {} });
    expect(await bookingRequest('get', '/book/demo')).toEqual({ kind: 'failed' });
  });
});
