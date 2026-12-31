import { useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';
import type {
  AdminDashboardAttentionStatsData,
  AdminDashboardData,
  AdminDashboardMonthlyRevenueData,
  AdminDashboardPatientStatsData,
  AdminDashboardRecentActivityItemData,
  AdminDashboardSubscriptionStatsData,
  AdminDashboardTherapistStatsData,
  AdminDashboardWhatsappStatsData,
  OnlineAccountData,
} from '../generated/api';

/**
 * Admin home: /api/admin/dashboard and /api/admin/dashboard/online-accounts (DashboardController;
 * AdminDashboardResource, app/Http/Resources/Admin/Dashboard). Read only; the figures are cached server side.
 */

export type DashboardTherapistStats = AdminDashboardTherapistStatsData;
export type DashboardPatientStats = AdminDashboardPatientStatsData;
export type DashboardSubscriptionStats = AdminDashboardSubscriptionStatsData;
export type DashboardRevenue = AdminDashboardMonthlyRevenueData;
export type DashboardAttention = AdminDashboardAttentionStatsData;
export type DashboardActivity = AdminDashboardRecentActivityItemData;
export type DashboardWhatsapp = AdminDashboardWhatsappStatsData;

export type AdminDashboard = AdminDashboardData;

/** An admin or therapist connected now; patients are never listed. */
export type OnlineAccount = OnlineAccountData;

export function useAdminDashboard() {
  return useQuery({
    queryKey: queryKeys.admin.dashboard,
    queryFn: async ({ signal }) => (await api.get<{ data: AdminDashboard }>('/admin/dashboard', { signal })).data.data,
  });
}

/** Names the presence members (user ids); a lookup, so it posts the ids but changes nothing. */
export function useOnlineAccounts(adminIds: number[], therapistIds: number[], enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.admin.onlineAccounts(adminIds, therapistIds),
    enabled,
    queryFn: async ({ signal }) => (await api.post<{ data: OnlineAccount[] }>('/admin/dashboard/online-accounts', {
      ids: [...adminIds, ...therapistIds],
    }, { signal })).data.data,
  });
}
