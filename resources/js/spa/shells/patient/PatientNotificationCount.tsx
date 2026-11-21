import { useUnreadCount } from '../../lib/api/shared/notifications';
import { formatNumber } from '../../lib/format';

/** The unread count (production NotificationBadge: danger menu-badge, hidden at 0). It starts from the shell payload and polls every 120 s. */
export function PatientNotificationCount({ initial }: { initial: number | null }) {
  const { data } = useUnreadCount('patient', initial);
  const count = Math.max(0, data ?? 0);

  return count > 0 ? <div className="pshell-badge">{formatNumber(count)}</div> : null;
}
