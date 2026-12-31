import { useQuery } from '@tanstack/react-query';
import { t, tChoice } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import type { NamedOption } from '../types';
import type { BroadcastUserData } from '../generated/api';

/**
 * Admin notification broadcast: /api/admin/notifications/broadcast/* (AdminBroadcastController; Resources in
 * app/Http/Resources/Admin/Broadcast). A send refreshes the broadcast area and every notifications inbox.
 */

export type BroadcastAudience = 'all_users' | 'all_therapists' | 'therapists_by_plan' | 'all_patients' | 'specific_user';

export type BroadcastUser = BroadcastUserData;

export type SendBroadcastFields = { audience: BroadcastAudience; title: string; message: string; planId: string; userIds: string[] };

const BROADCAST = '/admin/notifications/broadcast';

export function useBroadcastPlans(enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.admin.broadcastPlans,
    enabled,
    queryFn: async ({ signal }) => (await api.get<{ data: { plans: NamedOption[] } }>(BROADCAST, { signal })).data.data.plans,
  });
}

/** How many users the audience reaches right now. */
export function useBroadcastPreview(audience: BroadcastAudience, planId: string, userIds: string[], enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.admin.broadcastPreview(audience, planId, userIds),
    enabled,
    queryFn: async ({ signal }) => (await api.post<{ data: { count: number } }>(`${BROADCAST}/preview`, {
      audience,
      plan_id: planId || null,
      user_ids: userIds,
    }, { signal })).data.data.count,
  });
}

/** Recipient suggestions for the specific-user audience; `exclude` are the users already picked. */
export function useBroadcastUsers(term: string, exclude: string[], enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.admin.broadcastUsers(term, exclude),
    enabled: enabled && term.trim() !== '',
    queryFn: async ({ signal }) => (await api.get<{ data: BroadcastUser[] }>(`${BROADCAST}/users`, { params: { q: term, exclude }, signal })).data.data,
  });
}

/** Queues the broadcast; answers how many recipients it goes to. */
export function useSendBroadcast() {
  return useApiMutation({
    mutationFn: async ({ audience, title, message, planId, userIds }: SendBroadcastFields) =>
      (await api.post<{ data: { recipient_count: number } }>(BROADCAST, {
        audience,
        title: title.trim(),
        message: message.trim(),
        plan_id: audience === 'therapists_by_plan' ? planId : null,
        user_ids: audience === 'specific_user' ? userIds : [],
      })).data.data.recipient_count,
    invalidates: [queryKeys.admin.broadcastRoot, queryKeys.notificationsRoot],
    success: (_fields, count) => ({ title: t('admin.broadcast_modal.broadcast_queued'), body: tChoice('admin.broadcast_modal.sending_to_recipients', count), status: 'success' }),
    failure: t('admin.broadcast_modal.broadcast_failed'),
    form: true,
  });
}
