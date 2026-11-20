import type { Locale } from '@/lib/i18n/translator';

/*
 * Display dates for a `Y-m-d` value from the API, in the app locale. English matches PHP's `M d, Y` / `M d`
 * ("Nov 01, 2026", "Nov 01"), as the Filament pages printed them; Arabic uses Arabic month names and digits
 * ("٠١ نوفمبر ٢٠٢٦"). The value is a calendar day, so it is read and printed in UTC (no time-zone shift).
 */

const YMD = /^(\d{4})-(\d{2})-(\d{2})$/;

function parse(value: string | null | undefined): Date | null {
  const match = YMD.exec(value ?? '');
  if (match === null) {
    return null;
  }
  const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])));

  return Number.isNaN(date.getTime()) ? null : date;
}

/** The Intl tag of the app locale, with Arabic digits as the formatters below use. */
export function intlLocale(locale: Locale): string {
  return locale === 'ar' ? 'ar-u-nu-arab' : 'en-US';
}

function format(value: string | null | undefined, locale: Locale, options: Intl.DateTimeFormatOptions): string | null {
  const date = parse(value);
  if (date === null) {
    return null;
  }

  return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-u-nu-arab' : 'en-US', { ...options, timeZone: 'UTC' }).format(date);
}

/** "Nov 10, 2026" (PHP `M d, Y`); null for an empty or malformed value. */
export function formatDay(value: string | null | undefined, locale: Locale): string | null {
  return format(value, locale, { month: 'short', day: '2-digit', year: 'numeric' });
}

/** "10 Nov 2026" (PHP `d M Y`, the health profile's since and surgery dates); null for an empty or malformed value. */
export function formatDayMonthYear(value: string | null | undefined, locale: Locale): string | null {
  const date = parse(value);
  if (date === null) {
    return null;
  }

  const options: Intl.DateTimeFormatOptions = { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' };
  if (locale === 'ar') {
    return new Intl.DateTimeFormat('ar-u-nu-arab', options).format(date);
  }
  // en-US month names ("Sep", not en-GB's "Sept"), in PHP's day-month-year order.
  const parts = new Intl.DateTimeFormat('en-US', options).formatToParts(date);
  const part = (type: Intl.DateTimeFormatPartTypes) => parts.find((item) => item.type === type)?.value ?? '';

  return `${part('day')} ${part('month')} ${part('year')}`;
}

/** "Nov 10" (PHP `M d`); null for an empty or malformed value. */
export function formatMonthDay(value: string | null | undefined, locale: Locale): string | null {
  return format(value, locale, { month: 'short', day: '2-digit' });
}

/** "Mon, Sep 28, 2026" (PHP `D, M j, Y`); Arabic uses the Arabic weekday, month and digits. Null for an empty or malformed value. */
export function formatWeekdayDay(value: string | null | undefined, locale: Locale): string | null {
  return format(value, locale, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
}

/** "November 2026" for the month of a `Y-m-d` value (a month picker's title); null for an empty or malformed value. */
export function formatMonthYear(value: string | null | undefined, locale: Locale): string | null {
  return format(value, locale, { month: 'long', year: 'numeric' });
}

const CLOCK = /^(\d{1,2}):(\d{2})\s*(AM|PM)$/i;

/**
 * A wall-clock label the API prints with PHP `g:i A` ("9:05 AM"), in the app locale: English keeps it as sent,
 * Arabic prints it with Arabic digits and day period ("٩:٠٥ ص"). A label in any other shape comes back unchanged.
 */
export function formatClockLabel(label: string, locale: Locale): string {
  const match = CLOCK.exec(label.trim());
  if (match === null || locale !== 'ar') {
    return label;
  }
  const hour12 = Number(match[1]);
  const minute = Number(match[2]);
  if (hour12 < 1 || hour12 > 12 || minute > 59) {
    return label;
  }
  const hour = (hour12 % 12) + (match[3].toUpperCase() === 'PM' ? 12 : 0);

  return new Intl.DateTimeFormat('ar-u-nu-arab', { hour: 'numeric', minute: '2-digit', hour12: true, timeZone: 'UTC' })
    .format(new Date(Date.UTC(2000, 0, 1, hour, minute)));
}

const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
const SERVER_DAY = /^([A-Za-z]{3})\s+(\d{1,2}),\s*(\d{4})$/;

/**
 * A day label the API already printed in English with PHP `M j, Y` / `M d, Y` ("Nov 5, 2026"), in the app locale:
 * English keeps it as sent; Arabic reprints the day (from `iso` when the API sends the `Y-m-d` too, else parsed from
 * the label). A label in any other shape comes back unchanged.
 */
export function formatServerDay(label: string | null | undefined, locale: Locale, iso?: string | null): string {
  const text = label ?? '';
  if (locale !== 'ar') {
    return text;
  }
  if (iso) {
    return formatDay(iso, locale) ?? text;
  }
  const match = SERVER_DAY.exec(text.trim());
  const month = match === null ? -1 : MONTHS.indexOf(match[1].toLowerCase());
  if (match === null || month < 0) {
    return text;
  }

  return formatDay(`${match[3]}-${String(month + 1).padStart(2, '0')}-${match[2].padStart(2, '0')}`, locale) ?? text;
}
