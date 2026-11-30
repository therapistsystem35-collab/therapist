import { emptyValue, formatDate, formatDateTime, toDate } from '@/lib/admin/format';
import { t } from '@/lib/i18n/t';
import type { FormModalState } from '@/lib/hooks/useFormModal';
import type { UpdateTherapistFields } from '../../../lib/api/admin/therapists';

export type FormParts<TFields> = Pick<FormModalState<TFields, unknown>, 'open' | 'fields' | 'set' | 'errors' | 'modal'>;

export function textOf(value: unknown): string {
  if (value && typeof value === 'object' && 'text' in value) return String((value as { text: string }).text);
  return String(value ?? '');
}

export function subTone(status: string): 'success' | 'neutral' | 'danger' {
  if (status === 'Active') return 'success';
  if (status === 'Trial' || status === 'None') return 'neutral';
  return 'danger';
}

/** The server's placeholders for a missing value. Compared in this one place. */
const SENTINELS = new Set(['', '—', 'N/A', 'None']);

/** True for an empty value or a server placeholder ("None", "N/A", "—"). */
export function isBlank(value: string | null | undefined): boolean {
  return value === null || value === undefined || SENTINELS.has(value.trim());
}

export type EndsState = 'expired' | 'expiring' | 'active' | 'none' | string;

/** Badge tone of the subscription end state. */
export function endsTone(state: EndsState): 'danger' | 'warning' | 'success' | 'neutral' {
  if (state === 'expired') return 'danger';
  if (state === 'expiring') return 'warning';
  if (state === 'active') return 'success';
  return 'neutral';
}

/** A raw `Y-m-d` day as "Nov 21, 2026". A value that is not a date shows as "—". */
export function dayOf(raw: string | null | undefined): string {
  return formatDate(isBlank(raw) ? null : raw);
}

/** A backend `Y-m-d H:i` (the gap may be a no-break space) as "Nov 21, 2026, 7:53 PM". Any other readable value is formatted, an unreadable one is shown as sent. */
export function dateTimeOf(raw: string | null | undefined): string {
  if (isBlank(raw)) return emptyValue();
  const value = String(raw);
  const match = /^(\d{4}-\d{2}-\d{2})[\s ]+(\d{2}:\d{2})/.exec(value);
  const date = toDate(match ? `${match[1]}T${match[2]}:00` : value);
  return date === null ? value : formatDateTime(date);
}

/** The text of a muted placeholder-or-value cell: the value, or "—". */
export function valueOrDash(value: string | null | undefined): string {
  return isBlank(value) ? emptyValue() : String(value);
}

/** "21 days left", "1 day left", "Ends today" or "Expired"; "" when there is no end date. */
export function endsBadgeLabel(state: EndsState, daysLeft: number | null): string {
  if (state === 'none') return '';
  if (state === 'expired') return t('admin.therapist_details.expired');
  if (daysLeft === 0) return t('admin.therapist_details.ends_today');
  if (daysLeft === 1) return t('admin.therapist_details.1_day_left');
  return daysLeft !== null ? t('admin.therapist_details.n_days_left', { count: daysLeft }) : '';
}

/** The parts of a phone row's meta line, without the empty ones and the server placeholders, joined with a middle dot. */
export function joinMeta(parts: string[]): string {
  return parts.filter((part) => !isBlank(part)).join(' · ');
}

/** The edit form before a therapist is loaded into it. */
export const blankEdit = (): UpdateTherapistFields => ({
  first_name: '',
  middle_name: '',
  last_name: '',
  email: '',
  phone: '',
  date_of_birth: '',
  type: '',
  license_nb: '',
  clinic_address: '',
  password: '',
  password_confirmation: '',
});
