import { useQuery } from '@tanstack/react-query';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import type { Panel } from '../../lib/spaConfig';
import { SidebarMenuBadge } from '../../components/laralcn/Sidebar';

/**
 * App\Livewire\NotificationBadge (poll 120 s while visible; Echo pushes the count) and
 * App\Livewire\ContactSubmissionBadge (poll 45 s). Both start from the counts in the shell payload.
 * `hidden` when the count is 0, like `@class(['hidden' => $count <= 0])`.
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
    // A locked-out physio may not refresh (403): keep the count the page was rendered with.
    retry: false,
  });
}

export function NotificationBadge({ panel, initial, className }: { panel: Panel; initial: number | null; className?: string }) {
  const { data } = useUnreadCount(panel, initial);
  const count = Math.max(0, data ?? 0);
  return (
    <SidebarMenuBadge color="danger" className={count <= 0 ? `hidden ${className ?? ''}`.trim() : className}>
      {count}
    </SidebarMenuBadge>
  );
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
  return (
    <SidebarMenuBadge color="danger" className={count <= 0 ? 'hidden' : undefined}>
      {count}
    </SidebarMenuBadge>
  );
}
