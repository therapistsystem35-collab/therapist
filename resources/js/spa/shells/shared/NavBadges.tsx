import { Badge } from '@/components/common/Badge';
import { SidebarMenuBadge } from '@/components/common/layout/Sidebar';
import { useUnreadCount } from '../../lib/api/shared/notifications';
import { useContactSubmissionUnviewedCount } from '../../lib/api/shared/shell';
import type { Panel } from '../../lib/spaConfig';

/**
 * Notification count (poll 120 s) and contact-submission count (poll 45 s).
 * Both start from the counts in the shell payload. Nothing is rendered when the count is 0.
 * Physio's notification count is a SidebarMenuBadge (red, end of the row); the other panels keep the soft Badge.
 */
export function NotificationBadge({ panel, initial }: { panel: Panel; initial: number | null }) {
  const { data } = useUnreadCount(panel, initial);
  const count = Math.max(0, data ?? 0);
  if (count <= 0) {
    return null;
  }
  if (panel === 'physio') {
    return <SidebarMenuBadge className="bg-physio-danger text-white">{count}</SidebarMenuBadge>;
  }
  return <Badge tone="danger">{count}</Badge>;
}

export function ContactSubmissionBadge({ initial }: { initial: number | null }) {
  const { data } = useContactSubmissionUnviewedCount(initial);
  const count = Math.max(0, data ?? 0);
  if (count <= 0) {
    return null;
  }
  return <Badge tone="danger">{count}</Badge>;
}
