import type { BadgeTone } from '@/components/common/Badge';
import {
  AlarmClockOffIcon,
  BanIcon,
  CalendarOffIcon,
  CircleAlertIcon,
  CircleCheckIcon,
  CircleDotIcon,
  CircleIcon,
  CircleMinusIcon,
  CircleXIcon,
  ClockIcon,
  EyeIcon,
  GlobeIcon,
  PinIcon,
  PhoneOutgoingIcon,
  RefreshCwIcon,
  SendIcon,
  ShieldAlertIcon,
  SparklesIcon,
  SquarePenIcon,
  TriangleAlertIcon,
  type IconComponent,
} from '@/components/common/icons';

const TONES: Record<string, BadgeTone> = {
  success: 'success',
  warning: 'warning',
  danger: 'danger',
  info: 'info',
  primary: 'primary',
  gray: 'neutral',
  neutral: 'neutral',
};

/** Maps the server's badge variant string to a Badge tone. Anything unknown gets `fallback` (default `neutral`). */
export function statusTone(variant: string | null | undefined, fallback: BadgeTone = 'neutral'): BadgeTone {
  return (variant !== null && variant !== undefined && Object.hasOwn(TONES, variant) ? TONES[variant] : undefined) ?? fallback;
}

export interface AdminStatus {
  tone: BadgeTone;
  icon: IconComponent;
  /** The translation key of the label, in lang/en/admin.php. */
  labelKey: string;
}

const status = (tone: BadgeTone, icon: IconComponent, key: string): AdminStatus => ({ tone, icon, labelKey: `admin.ui.status.${key}` });

/**
 * The one status map of the admin. A status has one colour, one icon and one label on every page, so it never
 * reads as success on one screen and neutral on another. How the recon's flags were settled:
 * - account state: `suspended` (blocked by an admin) is danger; `inactive` and `disabled` (switched off) are neutral, everywhere.
 * - `overdue` is danger on Billing and Leads; `refunded` is neutral; `expired` and `cancelled` are danger; `expiring` and `in_grace` are warning.
 * - `open` (a case still running) is info, not warning; `closed` is neutral.
 * - `pending_activation` is warning; `awaiting_first_login` is info, so the two portal states differ by colour.
 * - plans: `current` (the plan a therapist is on) and `highlighted` (the plan the data marks) are primary; `active` stays success, so each word means one thing.
 * - WhatsApp delivery: queued is neutral, sent is info, delivered and read are success, not_sent is danger (`failed` is danger too).
 * - storage `normal` / `near_limit` / `at_limit` are the same words in a row, a summary and a meter.
 */
export const ADMIN_STATUS = {
  active: status('success', CircleCheckIcon, 'active'),
  inactive: status('neutral', CircleMinusIcon, 'inactive'),
  suspended: status('danger', BanIcon, 'suspended'),
  disabled: status('neutral', CircleMinusIcon, 'disabled'),
  pending_activation: status('warning', ClockIcon, 'pending_activation'),
  awaiting_first_login: status('info', ClockIcon, 'awaiting_first_login'),
  not_activated: status('neutral', CircleIcon, 'not_activated'),
  open: status('info', CircleDotIcon, 'open'),
  closed: status('neutral', CircleCheckIcon, 'closed'),
  draft: status('neutral', SquarePenIcon, 'draft'),
  published: status('success', GlobeIcon, 'published'),
  paid: status('success', CircleCheckIcon, 'paid'),
  pending: status('warning', ClockIcon, 'pending'),
  failed: status('danger', CircleXIcon, 'failed'),
  succeeded: status('success', CircleCheckIcon, 'succeeded'),
  overdue: status('danger', AlarmClockOffIcon, 'overdue'),
  refunded: status('neutral', RefreshCwIcon, 'refunded'),
  free_trial: status('info', SparklesIcon, 'free_trial'),
  expiring: status('warning', TriangleAlertIcon, 'expiring'),
  expired: status('danger', CalendarOffIcon, 'expired'),
  in_grace: status('warning', AlarmClockOffIcon, 'in_grace'),
  cancelled: status('danger', CircleXIcon, 'cancelled'),
  not_contacted: status('neutral', CircleIcon, 'not_contacted'),
  contacted: status('info', PhoneOutgoingIcon, 'contacted'),
  interested: status('success', SparklesIcon, 'interested'),
  follow_up_later: status('warning', ClockIcon, 'follow_up_later'),
  not_interested: status('danger', CircleXIcon, 'not_interested'),
  subscribed: status('primary', CircleCheckIcon, 'subscribed'),
  storage_normal: status('success', CircleCheckIcon, 'storage_normal'),
  storage_near_limit: status('warning', TriangleAlertIcon, 'storage_near_limit'),
  storage_at_limit: status('danger', CircleAlertIcon, 'storage_at_limit'),
  csp_violation: status('warning', ShieldAlertIcon, 'csp_violation'),
  uncaught_exception: status('danger', CircleAlertIcon, 'uncaught_exception'),
  job_failed: status('danger', CircleXIcon, 'job_failed'),
  skipped: status('neutral', CircleMinusIcon, 'skipped'),
  other_error: status('neutral', CircleAlertIcon, 'other_error'),
  current: status('primary', CircleCheckIcon, 'current'),
  highlighted: status('primary', PinIcon, 'highlighted'),
  queued: status('neutral', ClockIcon, 'queued'),
  sent: status('info', SendIcon, 'sent'),
  delivered: status('success', CircleCheckIcon, 'delivered'),
  read: status('success', EyeIcon, 'read'),
  not_sent: status('danger', CircleXIcon, 'not_sent'),
} as const satisfies Record<string, AdminStatus>;

export type AdminStatusKey = keyof typeof ADMIN_STATUS;

/** Words the server or an older page uses for a status that has one key here. */
const ALIASES: Record<string, AdminStatusKey> = {
  trial: 'free_trial',
  grace: 'in_grace',
  activation_pending: 'pending_activation',
  normal: 'storage_normal',
  warning: 'storage_near_limit',
  near_limit: 'storage_near_limit',
  full: 'storage_at_limit',
  at_limit: 'storage_at_limit',
  success: 'succeeded',
  canceled: 'cancelled',
  'csp.violation': 'csp_violation',
  'exception.uncaught': 'uncaught_exception',
};

/** "Pending activation" and "pending-activation" and "pending_activation" are one key. */
export function normalizeStatus(value: string): string {
  return value.trim().toLowerCase().replace(/[\s-]+/g, '_');
}

function isStatusKey(value: string): value is AdminStatusKey {
  return Object.hasOwn(ADMIN_STATUS, value);
}

/** The status a server value stands for, or null when the map does not know it. */
export function resolveStatus(value: string | null | undefined): AdminStatusKey | null {
  if (value === null || value === undefined) {
    return null;
  }
  const key = normalizeStatus(value);
  if (Object.hasOwn(ALIASES, key)) {
    return ALIASES[key]!;
  }

  return isStatusKey(key) ? key : null;
}

/** A system error's `type` ("csp.violation", "exception.uncaught", "whatsapp.send_failed") as a status. */
export function errorTypeStatus(type: string): AdminStatusKey {
  const known = resolveStatus(type);
  if (known !== null) {
    return known;
  }
  if (type.toLowerCase().includes('failed') || type.toLowerCase().includes('failure')) {
    return 'job_failed';
  }

  return type.includes('skipped') ? 'skipped' : 'other_error';
}

/**
 * "No subscription" and "None" are an absence, not a state: they are drawn as muted text, never as a pill.
 * Use `isNoneValue` to choose between `StatusBadge` and `NoneText`.
 */
export function isNoneValue(value: string | null | undefined): boolean {
  if (value === null || value === undefined) {
    return true;
  }
  const key = normalizeStatus(value);

  return key === '' || key === 'none' || key === 'no_subscription' || key === 'n/a';
}
