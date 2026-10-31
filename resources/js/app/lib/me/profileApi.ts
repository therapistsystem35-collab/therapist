import { apiGet, apiPatch } from '../api/client';

export type MeProfile = {
    id: number;
    first_name: string;
    middle_name: string | null;
    last_name: string;
    email: string;
    phone: string;
    gender: string | null;
    role: string;
    name: string;
    practice?: {
        timezone: string;
        currency: string;
        lbp_rate: number;
    } | null;
};

export type UpdateMeProfilePayload = {
    first_name?: string;
    middle_name?: string | null;
    last_name?: string;
    email: string;
    phone: string;
    gender?: string;
};

export async function fetchMeProfile(): Promise<MeProfile> {
    const response = await apiGet<{ data: MeProfile }>('/api/me/profile');

    return response.data;
}

export async function updateMeProfile(payload: UpdateMeProfilePayload): Promise<MeProfile> {
    const response = await apiPatch<{ data: MeProfile }>('/api/me/profile', payload);

    return response.data;
}
