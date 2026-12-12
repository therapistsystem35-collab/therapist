import { useUnreadCount } from '../../lib/api/shared/notifications';
import { cn } from '@/lib/cn';
import { formatNumber } from '../../lib/format';
import { unreadBadgeClass } from './classes';

/** The unread count (production NotificationBadge: danger menu-badge, hidden at 0). It starts from the shell payload and polls every 120 s. */
export function PatientNotificationCount({ initial, className }: { initial: number | null; className?: string }) {
  const { data } = useUnreadCount('patient', initial);
  const count = Math.max(0, data ?? 0);

  return count > 0 ? <div className={cn(unreadBadgeClass, className)}>{formatNumber(count)}</div> : null;
}
