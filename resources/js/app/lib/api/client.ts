import { ApiError, asApiError, toApiError } from './errors';

function readCookie(name: string): string | null {
    const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));

    return match ? decodeURIComponent(match[1]) : null;
}

function csrfToken(): string | null {
    return (
        readCookie('XSRF-TOKEN') ??
        document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ??
        null
    );
}

type RequestOptions = {
    method?: string;
    body?: unknown;
    headers?: Record<string, string>;
};

async function request<T>(url: string, options: RequestOptions = {}): Promise<T> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...options.headers,
    };

    const token = csrfToken();
    if (token) {
        headers['X-XSRF-TOKEN'] = token;
        headers['X-CSRF-TOKEN'] = token;
    }

    if (options.body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    let response: Response;

    try {
        response = await fetch(url, {
            method: options.method ?? 'GET',
            credentials: 'same-origin',
            headers,
            body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
        });
    } catch (error) {
        throw asApiError(error);
    }

    if (!response.ok) {
        const apiError = await toApiError(response);
        const onLoginPage = window.location.pathname.startsWith('/app/login');
        const isSessionProbe = url.includes('/api/auth/session');

        if (apiError.status === 401 && !isSessionProbe && !onLoginPage) {
            window.location.assign('/app/login');
        }

        throw apiError;
    }

    if (response.status === 204) {
        return undefined as T;
    }

    return (await response.json()) as T;
}

export async function apiGet<T>(url: string): Promise<T> {
    return request<T>(url);
}

export async function apiPost<T>(url: string, body?: unknown): Promise<T> {
    return request<T>(url, { method: 'POST', body: body ?? {} });
}

export async function apiPatch<T>(url: string, body?: unknown): Promise<T> {
    return request<T>(url, { method: 'PATCH', body: body ?? {} });
}

export async function apiPut<T>(url: string, body?: unknown): Promise<T> {
    return request<T>(url, { method: 'PUT', body: body ?? {} });
}

export async function apiDelete<T>(url: string, body?: unknown): Promise<T> {
    return request<T>(url, { method: 'DELETE', body });
}

export async function apiUpload<T>(url: string, formData: FormData): Promise<T> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    const token = csrfToken();
    if (token) {
        headers['X-XSRF-TOKEN'] = token;
        headers['X-CSRF-TOKEN'] = token;
    }

    let response: Response;

    try {
        response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers,
            body: formData,
        });
    } catch (error) {
        throw asApiError(error);
    }

    if (!response.ok) {
        throw await toApiError(response);
    }

    return (await response.json()) as T;
}

export { ApiError };
