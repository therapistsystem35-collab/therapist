/*
 * What the admin WhatsApp Messages page shows, in main's English (App\Filament\Admin\Pages\WhatsAppMessages and
 * WhatsAppMessageAdminService). This page is English only, so the strings live here, not in the lang files.
 */

export const PERIODS = [
  { value: 'today', label: 'Today' },
  { value: '7d', label: '7 days' },
  { value: '30d', label: '30 days' },
  { value: '90d', label: '90 days' },
  { value: 'all', label: 'All' },
] as const;

export const DEFAULT_PERIOD = '7d';

export const STATUS_OPTIONS = [
  { value: 'all', label: 'All' },
  { value: 'queued', label: 'Queued' },
  { value: 'sent', label: 'Sent' },
  { value: 'delivered', label: 'Delivered' },
  { value: 'read', label: 'Read' },
  { value: 'not_sent', label: 'Not sent' },
  { value: 'failed', label: 'Failed after sending' },
  { value: 'problems', label: 'Not sent or failed' },
] as const;

export const TYPE_OPTIONS = [
  { value: 'all', label: 'All types' },
  { value: 'reminder', label: 'Appointment reminder' },
  { value: 'activation', label: 'Activation link' },
  { value: 'login_ready', label: 'Login ready' },
  { value: 'otp', label: 'Verification code' },
  { value: 'account_locked', label: 'Account locked' },
  { value: 'subscription_expiry', label: 'Subscription expiry' },
  { value: 'booking_confirmed', label: 'Booking confirmed' },
  { value: 'auto_reply', label: 'Auto reply' },
  { value: 'other', label: 'Other' },
] as const;

export const SOURCE_OPTIONS = [
  { value: 'all', label: 'All' },
  { value: 'live', label: 'Live' },
  { value: 'backfill', label: 'Recorded from older records' },
] as const;

export const PER_PAGE_OPTIONS = [50, 100, 200];

/** number_format(): 1,234. */
export function formatCount(value: number): string {
  return value.toLocaleString('en-US');
}

/** rtrim(rtrim(number_format($rate, 1), '0'), '.') . '%': 2.5%, 10%. */
export function formatRate(value: number): string {
  return `${Number(value.toFixed(1))}%`;
}

/** "Nov 16, 2026" from a Y-m-d date. */
export function formatDay(day: string): string {
  const [year, month, date] = day.split('-').map(Number);

  return new Date(year ?? 1970, (month ?? 1) - 1, date ?? 1).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

/** Str::plural('message', $count). */
export function messageCount(count: number): string {
  return `${formatCount(count)} ${count === 1 ? 'message' : 'messages'}`;
}

/** The numbered pages around the current one: five at most (windowStart/windowEnd in the Blade). */
export function pageWindow(current: number, last: number): number[] {
  if (last <= 1) {
    return [];
  }
  const start = Math.max(1, Math.min(current - 2, last - 4));
  const end = Math.min(last, start + 4);

  return Array.from({ length: end - start + 1 }, (_, index) => start + index);
}

export function optionLabel(options: readonly { value: string; label: string }[], value: string): string {
  return options.find((option) => option.value === value)?.label ?? value;
}
