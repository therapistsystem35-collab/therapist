export type ApiFieldErrors = Record<string, string[]>;

export class ApiError extends Error {
    readonly status: number;

    readonly fieldErrors: ApiFieldErrors;

    constructor(message: string, status: number, fieldErrors: ApiFieldErrors = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.fieldErrors = fieldErrors;
    }

    firstError(field?: string): string | undefined {
        if (field && this.fieldErrors[field]?.[0]) {
            return this.fieldErrors[field][0];
        }

        const firstField = Object.keys(this.fieldErrors)[0];

        return firstField ? this.fieldErrors[firstField]?.[0] : this.message;
    }
}

export async function toApiError(response: Response): Promise<ApiError> {
    let message = response.statusText || 'Request failed';
    let fieldErrors: ApiFieldErrors = {};

    try {
        const data = (await response.json()) as {
            message?: string;
            errors?: ApiFieldErrors;
        };
        message = data.message ?? message;
        fieldErrors = data.errors ?? {};
    } catch {
        // Non-JSON body
    }

    return new ApiError(message, response.status, fieldErrors);
}

export function asApiError(error: unknown): ApiError {
    if (error instanceof ApiError) {
        return error;
    }

    if (error instanceof Error) {
        return new ApiError(error.message, 0);
    }

    return new ApiError('Request failed', 0);
}
