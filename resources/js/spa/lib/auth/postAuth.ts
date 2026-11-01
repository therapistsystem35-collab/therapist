import axios from 'axios';

export type AuthResult = {
  redirect?: string;
  status?: string | null;
  error?: string | null;
  errors?: Record<string, string[]>;
  activate?: 'valid' | 'expired' | 'consumed';
  message?: string;
};

const client = axios.create({
  withCredentials: true,
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
});

export async function postAuth(url: string, body: Record<string, unknown>): Promise<AuthResult> {
  const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
  const response = await client.post(url, body, {
    headers: { 'X-CSRF-TOKEN': token },
    validateStatus: (status) => status < 500,
  });

  const data = response.data;

  if (typeof data !== 'object' || data === null || Array.isArray(data)) {
    return response.status < 400
      ? { status: 'OK' }
      : { errors: { form: ['Something went wrong. Please try again.'] } };
  }

  const result = data as AuthResult;

  if (response.status >= 400 && result.errors === undefined) {
    return { ...result, errors: { form: [result.message ?? 'Something went wrong. Please try again.'] } };
  }

  return result;
}

/** Full navigation so the next screen reads the session flash from the host bootstrap. */
export function followAuth(result: AuthResult): void {
  if (result.redirect) {
    window.location.assign(result.redirect);
  }
}
