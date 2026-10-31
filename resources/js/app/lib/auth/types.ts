export type UserRole = 'admin' | 'therapist' | 'patient';

export type AuthUser = {
    id: number;
    first_name: string | null;
    last_name: string | null;
    name: string;
    email: string | null;
    phone: string | null;
    role: UserRole | null;
    is_active: boolean;
};

export type AuthSessionResponse = {
    user: AuthUser;
    home: string | null;
};

export type LoginPayload = {
    email: string;
    password: string;
    remember?: boolean;
    'cf-turnstile-response'?: string;
};

export type TwoFactorChallengePayload = {
    code?: string;
    recovery_code?: string;
};

export type LoginSuccessResponse = AuthSessionResponse;

export type LoginTwoFactorResponse = {
    two_factor: true;
};

export type LoginResponse = LoginSuccessResponse | LoginTwoFactorResponse;

export function isTwoFactorResponse(data: LoginResponse): data is LoginTwoFactorResponse {
    return 'two_factor' in data && data.two_factor === true;
}
