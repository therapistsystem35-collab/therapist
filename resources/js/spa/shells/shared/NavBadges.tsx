import { useQuery } from '@tanstack/react-query';
import { Badge } from '../../components/ui/Badge';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import type { Panel } from '../../lib/spaConfig';

/**
 * Notification count (poll 120 s) and contact-submission count (poll 45 s).
 * Both start from the counts in the shell payload. Nothing is rendered when the count is 0.
 */
export function useUnreadCount(panel: Panel, initial: number | null) {
  return useQuery({
    queryKey: queryKeys.unreadCount(panel),
    queryFn: async (): Promise<number> =>
      (await api.get<{ data: { unread_count: number } }>(`/${panel}/notifications/unread-count`)).data.data.unread_count,
    initialData: initial ?? undefined,
    staleTime: 120_000,
    refetchInterval: 120_000,
    refetchIntervalInBackground: false,
    retry: false,
  });
}

export function NotificationBadge({ panel, initial }: { panel: Panel; initial: number | null }) {
  const { data } = useUnreadCount(panel, initial);
  const count = Math.max(0, data ?? 0);
  if (count <= 0) {
    return null;
  }
  return <Badge tone="danger">{count}</Badge>;
}

export function ContactSubmissionBadge({ initial }: { initial: number | null }) {
  const { data } = useQuery({
    queryKey: queryKeys.admin.contactSubmissionsUnviewed,
    queryFn: async (): Promise<number> =>
      (await api.get<{ data: { unviewed_count: number } }>('/admin/contact-submissions/unviewed-count')).data.data.unviewed_count,
    initialData: initial ?? undefined,
    staleTime: 45_000,
    refetchInterval: 45_000,
    refetchIntervalInBackground: false,
  });
  const count = Math.max(0, data ?? 0);
  if (count <= 0) {
    return null;
  }
  return <Badge tone="danger">{count}</Badge>;
}
