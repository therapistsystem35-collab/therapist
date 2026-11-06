import { isAxiosError } from 'axios';

/** First validation or response message on an Axios error. Empty when the error is not from Axios. */
export function axiosMessage(error: unknown): string {
  if (!isAxiosError(error)) return '';
  const bag = error.response?.data?.errors;
  if (bag && typeof bag === 'object') {
    const first = Object.values(bag as Record<string, unknown>)[0];
    const message = Array.isArray(first) ? first[0] : undefined;
    if (typeof message === 'string') return message;
  }
  return String(error.response?.data?.message ?? '');
}

/** axiosMessage, or `fallback` when the response carries no message. */
export function axiosMessageOr(error: unknown, fallback: string): string {
  return axiosMessage(error) || fallback;
}

/** Laravel 422 `errors` bag as field → first message. Empty when the response is not a validation error. */
export function axiosFieldErrors(error: unknown): Record<string, string> {
  if (!isAxiosError(error) || error.response?.status !== 422) return {};
  const bag = error.response.data?.errors;
  if (bag == null || typeof bag !== 'object') return {};
  const out: Record<string, string> = {};
  for (const [key, messages] of Object.entries(bag as Record<string, unknown>)) {
    const message = Array.isArray(messages) ? messages[0] : undefined;
    if (typeof message === 'string') out[key] = message;
  }
  return out;
}

/** The first validation message for one field. Empty when it has none. */
export function axiosFieldError(error: unknown, field: string): string {
  return axiosFieldErrors(error)[field] ?? '';
}

/** The record is gone or not this user's: say so instead of offering a retry. Any other failure can be retried. */
export function isNotFound(error: unknown): boolean {
  return isAxiosError(error) && (error.response?.status === 404 || error.response?.status === 403);
}
