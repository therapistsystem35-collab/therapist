import type { BadgeTone } from '@/components/common/Badge';
import type { TimelineTone } from '@/components/common/Timeline';
import type { WhatsAppTone } from '@/lib/api/admin/whatsappMessages';

/** The server's colour name for a WhatsApp status or timeline step, as a kit badge tone. */
export const TONE: Record<WhatsAppTone, BadgeTone> = {
  amber: 'warning',
  blue: 'info',
  teal: 'primary',
  green: 'success',
  red: 'danger',
  muted: 'neutral',
};

/** The same names as a timeline dot tone. */
export const TIMELINE_TONE: Record<WhatsAppTone, TimelineTone> = {
  amber: 'warning',
  blue: 'primary',
  teal: 'primary',
  green: 'success',
  red: 'danger',
  muted: 'neutral',
};

const ROW_TYPES: readonly string[] = ['reminder_clinic', 'reminder_private', 'activation', 'login_ready', 'otp', 'account_locked', 'subscription_expiry', 'booking_confirmed', 'auto_reply'];
const ROW_STATUSES: readonly string[] = ['queued', 'sent', 'delivered', 'read', 'not_sent', 'failed'];

type Translate = (key: string) => string;

/** The message type in the page language; a type the page does not know keeps the server's label. */
export function typeLabel(t: Translate, key: string, fallback: string): string {
  return ROW_TYPES.includes(key) ? t(`admin.whatsapp_messages.row_types.${key}`) : fallback;
}

/** The delivery status in the page language; a status the page does not know keeps the server's label. */
export function statusLabel(t: Translate, key: string, fallback: string): string {
  return ROW_STATUSES.includes(key) ? t(`admin.whatsapp_messages.row_statuses.${key}`) : fallback;
}
