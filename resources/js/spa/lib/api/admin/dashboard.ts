import { useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';

/**
 * Admin home: /api/admin/dashboard and /api/admin/dashboard/online-accounts (DashboardController;
 * AdminDashboardResource, app/Http/Resources/Admin/Dashboard). Read only; the figures are cached server side.
 */

export type DashboardTherapistStats = { total: number; active: number; expiring_soon: number };
export type DashboardPatientStats = { total: number; active: number; disabled: number };
export type DashboardSubscriptionStats = { active_count: number; expiring_seven_days: number };
export type DashboardRevenue = {
  current_label: string;
  prior_label: string;
  has_prior_data: boolean;
  change_label: string | null;
  change_positive: boolean;
};
export type DashboardAttention = {
  expired_subscriptions: number;
  payment_alerts: number;
  high_storage_users: number;
  pending_activations: number;
};
/** One audit event, already worded and timed by the server. */
export type DashboardActivity = { text: string; meta: string; time: string; badge_label: string; badge_variant: string };
export type DashboardWhatsapp = { activation: number; reminders: number; total: number };

export type AdminDashboard = {
  therapist_stats: DashboardTherapistStats;
  patient_stats: DashboardPatientStats;
  subscription_stats: DashboardSubscriptionStats;
  monthly_revenue: DashboardRevenue;
  attention_stats: DashboardAttention;
  whatsapp_stats: DashboardWhatsapp;
  storage_labels: { total: string; average: string };
  storage_therapist_count: number;
  recent_activity: DashboardActivity[];
};

/** An admin or therapist connected now; patients are never listed. */
export type OnlineAccount = { name: string; role: string; is_you: boolean };

export function useAdminDashboard() {
  return useQuery({
    queryKey: queryKeys.admin.dashboard,
    queryFn: async () => (await api.get<{ data: AdminDashboard }>('/admin/dashboard')).data.data,
  });
}

/** Names the presence members (user ids); a lookup, so it posts the ids but changes nothing. */
export function useOnlineAccounts(adminIds: number[], therapistIds: number[], enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.admin.onlineAccounts(adminIds, therapistIds),
    enabled,
    queryFn: async () => (await api.post<{ data: OnlineAccount[] }>('/admin/dashboard/online-accounts', {
      ids: [...adminIds, ...therapistIds],
    })).data.data,
  });
}
