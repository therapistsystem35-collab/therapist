import { apiGet } from '../api/client';

export type AdminHomeResponse = {
    therapists: { total: number; active: number; expiring_soon: number };
    patients: { total: number; active: number; disabled: number };
    subscriptions: { active_count: number; expiring_seven_days: number };
    attention: {
        expired_subscriptions: number;
        payment_alerts: number;
        high_storage_users: number;
        pending_activations: number;
    };
};

export async function fetchAdminHome(): Promise<AdminHomeResponse> {
    return apiGet<AdminHomeResponse>('/api/admin/home');
}
