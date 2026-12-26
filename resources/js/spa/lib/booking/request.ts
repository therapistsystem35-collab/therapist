import axios from 'axios';
import type { BookingPayload } from './types';

/** What a booking URL answered. */
export type BookingAnswer =
  /** `url`: the address of the screen when a post moved on to another step (shown without a second request). */
  | { kind: 'screen'; payload: BookingPayload; url?: string }
  | { kind: 'redirect'; to: string; external: boolean }
  | { kind: 'invalid'; errors: Record<string, string[]> }
  | { kind: 'failed' }
  /** The server answered with its own error (5xx): the screen and what was typed stay, with a retry. */
  | { kind: 'server_error' }
  /** No answer at all: the phone is offline or the server cannot be reached. */
  | { kind: 'offline' };

const client = axios.create({
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  validateStatus: () => true,
});

/** Reads one answer: a screen (any status, with `url` when a post moved on), a redirect (BookingJsonRedirect), or 422 field errors. */
export function toAnswer(status: number, data: unknown): BookingAnswer {
  const body = (data ?? {}) as Record<string, unknown>;

  if (typeof body.redirect === 'string') {
    return { kind: 'redirect', to: body.redirect, external: body.external === true };
  }

  if (typeof body.screen === 'string' && typeof body.props === 'object' && body.props !== null) {
    const { url, ...payload } = body;

    return typeof url === 'string'
      ? { kind: 'screen', payload: payload as unknown as BookingPayload, url }
      : { kind: 'screen', payload: payload as unknown as BookingPayload };
  }

  if (status === 422 && typeof body.errors === 'object' && body.errors !== null) {
    return { kind: 'invalid', errors: body.errors as Record<string, string[]> };
  }

  return status >= 500 ? { kind: 'server_error' } : { kind: 'failed' };
}

export async function bookingRequest(method: 'get' | 'post', url: string, body?: Record<string, unknown>): Promise<BookingAnswer> {
  try {
    const response = await client.request({ method, url, data: body });

    return toAnswer(response.status, response.data);
  } catch {
    // validateStatus accepts every status, so a throw is a request that never got an answer.
    return { kind: 'offline' };
  }
}