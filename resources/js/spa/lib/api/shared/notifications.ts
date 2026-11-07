import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect } from 'react';
import { t } from '../../i18n/t';
import type { Panel } from '../../spaConfig';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { mutationFailure, useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Deleted, NumberedPageMeta, Updated } from '../types';

/**
 * Notifications, every panel: the shared inbox /api/me/notifications/* (MeNotificationsController; Resources in
 * app/Http/Resources/Shared/Notifications), the sidebar unread badge /api/{panel}/notifications/unread-count and the
 * export auto-download URL. Every write refreshes the inbox and the unread badge.
 */

/** Window event the shell realtime fires on every inbox update (lib/realtime/useRealtime). */
export const INBOX_UPDATED_WINDOW_EVENT = 'notification-inbox-updated';

export type NotificationTab = 'all' | 'unread' | 'system' | 'activity';

export type NotificationRange = 'today' | 'this_week' | 'this_month' | 'all_time' | 'custom';

export type NotificationFilters = { tab: NotificationTab; range: NotificationRange; from: string; to: string; search: string; page: number };

/** NotificationRowResource. */
export type NotificationRow = {
  id: string;
  title: string;
  preview: string;
  from: string;
  type: string;
  unread: boolean;
  createdAt: string;
  dateLabel: string;
  fullDate: string;
  group: 'TODAY' | 'THIS WEEK' | 'EARLIER';
  exportReady: boolean;
  exportFailed: boolean;
};

/** NotificationInboxResource; `meta` is the page actually answered (a page past the end answers the last one). */
export type NotificationInbox = {
  rows: NotificationRow[];
  counts: { total: number; unread: number; system: number; activity: number };
  globalUnread: number;
  meta: NumberedPageMeta;
};

/** NotificationDetailResource; `downloadUrl` is set for an export that can still be downloaded. */
export type NotificationDetail = {
  notification: { id: string; title: string; body: string; subtitle: string; type: string };
  downloadUrl: string | null;
  actionUrl: string | null;
  actionExpired: boolean;
};

/** What a bulk read or delete acts on: the picked rows, or every notification matching the filters. */
export type NotificationSelection = { all: true; filters: NotificationFilters } | { all: false; ids: string[] };

const INBOX = '/me/notifications';
const refreshArea = [queryKeys.notificationsRoot] as const;

export function useNotificationInbox(filters: NotificationFilters) {
  return useQuery({
    queryKey: queryKeys.notifications(filters),
    queryFn: async (): Promise<NotificationInbox> => {
      const answer = (await api.get<{ data: Omit<NotificationInbox, 'meta'>; meta: NumberedPageMeta }>(INBOX, {
        params: {
          tab: filters.tab,
          range: filters.range,
          from: filters.from || undefined,
          to: filters.to || undefined,
          search: filters.search || undefined,
          page: filters.page,
        },
      })).data;
      return { ...answer.data, meta: answer.meta };
    },
  });
}

/** Refreshes the inbox and the badge when the shell realtime reports an inbox update. */
export function useRefreshOnInboxUpdate(): void {
  const queryClient = useQueryClient();
  useEffect(() => {
    const refresh = () => void queryClient.invalidateQueries({ queryKey: queryKeys.notificationsRoot });
    window.addEventListener(INBOX_UPDATED_WINDOW_EVENT, refresh);
    return () => window.removeEventListener(INBOX_UPDATED_WINDOW_EVENT, refresh);
  }, [queryClient]);
}

/** Opens a notification: answers its detail and marks it read. Not an edit the user made: no success toast. */
export function useOpenNotification() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: string) => (await api.get<{ data: NotificationDetail }>(apiUrl(INBOX, id))).data.data,
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: queryKeys.notificationsRoot }),
    onError: (error) => {
      const shown = mutationFailure(error, t('portal.notifications_page.toasts.open_failed'), false);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
  });
}

export function useMarkNotificationsRead() {
  return useApiMutation({
    mutationFn: async (selection: NotificationSelection) => (await api.post<Updated>(`${INBOX}/read`, selectionBody(selection))).data,
    invalidates: refreshArea,
    success: t('portal.notifications_page.toasts.marked_read'),
    failure: t('portal.notifications_page.toasts.mark_read_failed'),
  });
}

export function useMarkAllNotificationsRead() {
  return useApiMutation({
    mutationFn: async () => (await api.post<Updated>(`${INBOX}/read-all`)).data,
    invalidates: refreshArea,
    success: t('portal.notifications_page.toasts.all_marked_read'),
    failure: t('portal.notifications_page.toasts.mark_read_failed'),
  });
}

export function useDeleteNotifications() {
  return useApiMutation({
    mutationFn: async (selection: NotificationSelection) => (await api.delete<Deleted>(INBOX, { data: selectionBody(selection) })).data,
    invalidates: refreshArea,
    success: t('portal.notifications_page.toasts.deleted'),
    failure: t('portal.notifications_page.toasts.delete_failed'),
  });
}

/** The sidebar badge: starts from the shell payload count, polls every 120 s; realtime writes it directly. */
export function useUnreadCount(panel: Panel, initial: number | null) {
  return useQuery({
    queryKey: queryKeys.unreadCount(panel),
    queryFn: async () =>
      (await api.get<{ data: { unread_count: number } }>(`/${panel}/notifications/unread-count`)).data.data.unread_count,
    initialData: initial ?? undefined,
    staleTime: 120_000,
    refetchInterval: 120_000,
    refetchIntervalInBackground: false,
    retry: false,
  });
}

/** The download URL of an `export_ready` notification (raw id from the realtime payload); `null` when it can't be downloaded. */
export async function fetchExportDownloadUrl(panel: Panel, id: number): Promise<string | null> {
  return (await api.post<{ data: { url: string | null } }>(`/${panel}/notifications/${id}/export-download`)).data.data.url;
}

function selectionBody(selection: NotificationSelection) {
  if (!selection.all) {
    return { ids: selection.ids };
  }
  const { filters } = selection;
  return {
    allFiltered: { tab: filters.tab, range: filters.range, from: filters.from || null, to: filters.to || null, search: filters.search },
  };
}
