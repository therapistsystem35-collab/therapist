import { t } from '@/lib/i18n/t';

/**
 * Admin formatters. One format per kind of value, fixed to en-US: the admin is read in English whatever the
 * document locale, so a date is "Nov 21, 2026" and money is "$360.00" on every page. Each takes the raw value
 * (an ISO string, a Date, cents, bytes) and returns the empty placeholder for a missing or unreadable one.
 */

const LOCALE = 'en-US';

/** The one placeholder for a missing value: "—", from the `admin.ui.empty_value` key. */
export function emptyValue(): string {
  return t('admin.ui.empty_value');
}

const DATE_ONLY = /^(\d{4})-(\d{2})-(\d{2})$/;

/** A Date, an ISO string or a timestamp as a Date. A bare "2026-11-21" is that calendar day, not midnight UTC. */
export function toDate(value: Date | string | number | null | undefined): Date | null {
  if (value === null || value === undefined || value === '') {
    return null;
  }
  if (typeof value === 'string') {
    const day = DATE_ONLY.exec(value);
    if (day !== null) {
      return new Date(Number(day[1]), Number(day[2]) - 1, Number(day[3]));
    }
  }
  const date = value instanceof Date ? value : new Date(value);

  return Number.isNaN(date.getTime()) ? null : date;
}

/** Newer ICU puts a narrow no-break space before AM and PM. */
const plain = (text: string) => text.replace(/ /g, ' ');

const DATE_FORMAT = new Intl.DateTimeFormat(LOCALE, { month: 'short', day: 'numeric', year: 'numeric' });
const DATE_TIME_FORMAT = new Intl.DateTimeFormat(LOCALE, { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });

/** "Nov 21, 2026" */
export function formatDate(value: Date | string | number | null | undefined): string {
  const date = toDate(value);

  return date === null ? emptyValue() : DATE_FORMAT.format(date);
}

/** "Nov 21, 2026, 7:53 PM" */
export function formatDateTime(value: Date | string | number | null | undefined): string {
  const date = toDate(value);

  return date === null ? emptyValue() : plain(DATE_TIME_FORMAT.format(date));
}

const RELATIVE = new Intl.RelativeTimeFormat(LOCALE, { numeric: 'auto' });
const MINUTE = 60_000;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;

/**
 * Relative ("5 minutes ago", "3 hours ago") only inside the last 24 hours; older and future values are the exact
 * date. `title` is always the exact date and time, for the cell's hover.
 */
export function formatRelativeOrDate(value: Date | string | number | null | undefined, now: Date = new Date()): { label: string; title: string } {
  const date = toDate(value);
  if (date === null) {
    return { label: emptyValue(), title: '' };
  }
  const title = formatDateTime(date);
  const age = now.getTime() - date.getTime();
  if (age < 0 || age >= DAY) {
    return { label: formatDate(date), title };
  }
  if (age < MINUTE) {
    return { label: RELATIVE.format(0, 'second'), title };
  }
  if (age < HOUR) {
    return { label: RELATIVE.format(-Math.floor(age / MINUTE), 'minute'), title };
  }

  return { label: RELATIVE.format(-Math.floor(age / HOUR), 'hour'), title };
}

/** "$360.00". `amount` is in major units (dollars); use `formatMoneyCents` for a cents value. */
export function formatMoney(amount: number | null | undefined, currency = 'USD'): string {
  if (amount === null || amount === undefined || Number.isNaN(amount)) {
    return emptyValue();
  }

  return new Intl.NumberFormat(LOCALE, { style: 'currency', currency }).format(amount);
}

/** "$360.00" from 36000 cents. */
export function formatMoneyCents(cents: number | null | undefined, currency = 'USD'): string {
  return cents === null || cents === undefined ? emptyValue() : formatMoney(cents / 100, currency);
}

const STORAGE_UNITS = ['B', 'KB', 'MB', 'GB', 'TB'] as const;

/** "512 B", "1.5 MB", "2 GB": 1024 steps, one decimal at most. */
export function formatStorage(bytes: number | null | undefined): string {
  if (bytes === null || bytes === undefined || Number.isNaN(bytes) || bytes < 0) {
    return emptyValue();
  }
  let size = bytes;
  let unit = 0;
  while (size >= 1024 && unit < STORAGE_UNITS.length - 1) {
    size /= 1024;
    unit += 1;
  }
  const text = unit === 0 ? String(Math.round(size)) : new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 1 }).format(size);

  return `${text} ${STORAGE_UNITS[unit]}`;
}

/** "45%" from 45 (a percent, not a ratio). `digits` is the fixed decimals, default 0. */
export function formatPercent(percent: number | null | undefined, digits = 0): string {
  if (percent === null || percent === undefined || Number.isNaN(percent)) {
    return emptyValue();
  }

  return `${new Intl.NumberFormat(LOCALE, { minimumFractionDigits: digits, maximumFractionDigits: digits }).format(percent)}%`;
}

/** "1,234" */
export function formatCount(count: number | null | undefined): string {
  return count === null || count === undefined || Number.isNaN(count) ? emptyValue() : new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 0 }).format(count);
}
