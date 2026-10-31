import { apiGet, apiPatch } from '../api/client';
import type { SelectOption } from '../../components/ui';

export type PracticeSettings = {
    timezone: string;
    currency: string;
    lbp_rate: number;
};

export type PracticeSettingsResponse = {
    data: PracticeSettings;
    meta: {
        timezone_options: SelectOption[];
        currency_options: SelectOption[];
    };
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
