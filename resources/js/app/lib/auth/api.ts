import { apiGet, apiPost } from '../api/client';
import type {
    AuthSessionResponse,
    LoginPayload,
    LoginResponse,
    LoginSuccessResponse,
    TwoFactorChallengePayload,
} from './types';

export async function fetchSession(): Promise<AuthSessionResponse> {
    return apiGet<AuthSessionResponse>('/api/auth/session');
}

/** Fortify login (JSON). */
export async function loginRequest(payload: LoginPayload): Promise<LoginResponse> {
    return apiPost<LoginResponse>('/login', payload);
}

/** Fortify two-factor challenge (JSON). */
export async function twoFactorChallengeRequest(
    payload: TwoFactorChallengePayload,
): Promise<LoginSuccessResponse> {
    return apiPost<LoginSuccessResponse>('/two-factor-challenge', payload);
}

/** Fortify logout (JSON via LogoutResponse). */
export async function logoutRequest(): Promise<{ ok: boolean; redirect: string }> {
    return apiPost<{ ok: boolean; redirect: string }>('/logout');
}
