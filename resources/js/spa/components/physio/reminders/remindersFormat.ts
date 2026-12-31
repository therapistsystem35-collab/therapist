import { formatServerLabel, listJoiner } from '@/lib/dates/format';
import type { Locale } from '@/lib/i18n/translator';
import type { ReminderFilter, ReminderLabel, ReminderStep, ReminderTab } from '@/lib/api/physio/reminders';

/** The colour family of each label's chip (TherapistReminderLabel::tone() on main). */
export const CHIP_TONE: Record<ReminderLabel, 'neutral' | 'blue' | 'teal' | 'green' | 'red' | 'amber'> = {
  scheduled: 'neutral',
  sent: 'blue',
  delivered: 'teal',
  read: 'green',
  not_delivered: 'red',
  no_confirmation: 'amber',
};

/** Where the Past progress bar flags the step after the reached ones (red on Not delivered, amber on No confirmation). */
export function barSegments(progress: number, label: ReminderLabel): Array<'reached' | 'problem' | 'waiting' | 'idle'> {
  const flag = label === 'not_delivered' ? 'problem' : label === 'no_confirmation' ? 'waiting' : null;

  return [0, 1, 2, 3].map((segment) => (segment < progress ? 'reached' : flag !== null && segment === progress ? flag : 'idle'));
}

/** The label a tracker step prints: the Delivered step reads Not delivered / No confirmation yet when it is flagged. */
export function stepLabelKey(step: ReminderStep): ReminderLabel {
  if (step.key === 'delivered') {
    return step.problem ? 'not_delivered' : step.waiting ? 'no_confirmation' : 'delivered';
  }

  return step.key === 'scheduled' || step.key === 'sent' || step.key === 'read' ? step.key : 'scheduled';
}

const STAMP = /^([A-Za-z]{3}\s+\d{1,2}),\s*(\d{1,2}:\d{2}\s*(?:AM|PM))$/i;

/**
 * A server-printed time ("Nov 11, 2:18 PM", "6:31 PM", "Nov 20") in the app locale; English comes back as sent.
 * The API prints these in English (backend frozen), so Arabic and French reprint the month, digits and day period.
 */
export function localStamp(text: string | null | undefined, locale: Locale): string {
  const value = text ?? '';
  if (locale === 'en') {
    return value;
  }
  const match = STAMP.exec(value.trim());

  return match === null ? formatServerLabel(value, locale) : `${formatServerLabel(match[1], locale)}${listJoiner(locale)}${formatServerLabel(match[2], locale)}`;
}

const EVENT_LABELS: Record<string, ReminderLabel> = {
  Scheduled: 'scheduled',
  Sent: 'sent',
  Delivered: 'delivered',
  Read: 'read',
  'Not delivered': 'not_delivered',
  'No confirmation yet': 'no_confirmation',
};

/** "Delivered · Nov 11, 2:18 PM" (TherapistReminderTracker::latestEvent) with its label and time in the app locale. */
export function localEvent(text: string | null, locale: Locale, labelText: (label: ReminderLabel) => string): string | null {
  if (text === null || locale === 'en') {
    return text;
  }
  const [head, ...rest] = text.split(' · ');
  const label = EVENT_LABELS[head];
  if (label === undefined) {
    return text;
  }

  return [labelText(label), ...rest.map((part) => localStamp(part, locale))].join(' · ');
}

/** The hint under a problem chip, by label and tab (TherapistReminderLabel::hint() on main); null when there is none. */
export function hintKey(label: ReminderLabel, tab: ReminderTab): string | null {
  if (label === 'not_delivered' || label === 'no_confirmation') {
    return `hint_${label}_${tab}`;
  }

  return null;
}

/** The window of up to five page numbers around the current one (list.blade.php). */
export function pageWindow(current: number, last: number): number[] {
  if (last <= 1) {
    return [];
  }
  const start = Math.max(1, Math.min(current - 2, last - 4));
  const end = Math.min(last, start + 4);

  return Array.from({ length: end - start + 1 }, (_, index) => start + index);
}

/** Filters that main marks red (Not delivered with rows) or amber (No confirmation with rows). */
export const filterTone = (filter: ReminderFilter): 'alert' | 'warn' | null => (filter.tone === 'danger' ? 'alert' : filter.tone === 'warning' ? 'warn' : null);
