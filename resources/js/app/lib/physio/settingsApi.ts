import { apiDelete, apiGet, apiPatch, apiPost } from '../api/client';
import type { SelectOption } from '../../components/ui';

export type PracticeSettings = {
    timezone: string;
    currency: string;
    lbp_rate: number;
    reminder_mode: string;
    reminder_time: string | null;
};

export type PracticeSettingsResponse = {
    data: PracticeSettings;
    meta: {
        timezone_options: SelectOption[];
        currency_options: SelectOption[];
        reminder_mode_options: SelectOption[];
    };
};

export type PracticeLocation = {
    id: string;
    name: string;
    address: string | null;
    phone: string | null;
    is_default: boolean;
};

export async function fetchPracticeSettings(): Promise<PracticeSettingsResponse> {
    return apiGet<PracticeSettingsResponse>('/api/physio/settings/practice');
}

export async function updateTimezone(timezone: string): Promise<PracticeSettings> {
    const response = await apiPatch<{ data: PracticeSettings }>('/api/physio/settings/timezone', {
        timezone,
    });

    return response.data;
}

export async function updateCurrency(
    currency: string,
    lbpRate: number,
): Promise<PracticeSettings> {
    const response = await apiPatch<{ data: PracticeSettings }>('/api/physio/settings/currency', {
        currency,
        lbp_rate: lbpRate,
    });

    return response.data;
}

export async function updateReminders(
    reminderMode: string,
    reminderTime: string | null,
): Promise<PracticeSettings> {
    const response = await apiPatch<{ data: PracticeSettings }>('/api/physio/settings/reminders', {
        reminder_mode: reminderMode,
        reminder_time: reminderTime,
    });

    return response.data;
}

export async function fetchLocations(): Promise<PracticeLocation[]> {
    const response = await apiGet<{ data: PracticeLocation[] }>('/api/physio/settings/locations');

    return response.data;
}

export async function createLocation(payload: {
    name: string;
    address?: string;
    phone?: string;
    is_default?: boolean;
}): Promise<PracticeLocation> {
    const response = await apiPost<{ data: PracticeLocation }>(
        '/api/physio/settings/locations',
        payload,
    );

    return response.data;
}

export async function updateLocation(
    id: string,
    payload: { name: string; address?: string; phone?: string; is_default?: boolean },
): Promise<PracticeLocation> {
    const response = await apiPatch<{ data: PracticeLocation }>(
        `/api/physio/settings/locations/${id}`,
        payload,
    );

    return response.data;
}

export async function deleteLocation(id: string): Promise<void> {
    await apiDelete(`/api/physio/settings/locations/${id}`);
}

export async function setDefaultLocation(id: string): Promise<PracticeLocation> {
    const response = await apiPost<{ data: PracticeLocation }>(
        `/api/physio/settings/locations/${id}/default`,
    );

    return response.data;
}

export type DeviceSession = {
    id: number;
    browser_name: string | null;
    os_name: string | null;
    is_current: boolean;
    is_revocable: boolean;
};

export async function fetchDevices(): Promise<DeviceSession[]> {
    const response = await apiGet<{ data: DeviceSession[] }>('/api/me/devices');

    return response.data;
}

export async function revokeDevice(id: number): Promise<void> {
    await apiDelete(`/api/me/devices/${id}`);
}

export type SubscriptionStatus = {
    active: boolean;
    subscription_ends_at: string | null;
    days_remaining: number | null;
    manage_url: string;
};

export async function fetchSubscriptionStatus(): Promise<SubscriptionStatus> {
    const response = await apiGet<{ data: SubscriptionStatus }>('/api/physio/subscription');

    return response.data;
}

export async function fetchSubscriptionHistory(page = 1): Promise<{
    data: Record<string, unknown>[];
    meta: { current_page: number; last_page: number; total: number };
}> {
    return apiGet(`/api/physio/subscription/history?page=${page}`);
}
