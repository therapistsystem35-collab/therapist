import { getActiveNumerals } from '@/lib/i18n/t';
import { toArabicDigits, type Locale } from '@/lib/i18n/translator';

/*
 * Display dates for a `Y-m-d` value from the API, in the app locale. English matches PHP's `M d, Y` / `M d`
 * ("Nov 01, 2026", "Nov 01"), as the Filament pages printed them; Arabic uses Arabic month names and digits
 * ("٠١ نوفمبر ٢٠٢٦"); French prints "01 nov. 2026" and a 24-hour clock. The value is a calendar day, so it is read and printed in UTC (no time-zone shift).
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

/**
 * The Intl tag of the app locale. Arabic prints Arabic-Indic digits ('ar-u-nu-arab') unless the panel asked for Latin
 * digits (I18nProvider `numerals="latn"`, the physio panel): then 'ar-u-nu-latn' ("21 نوفمبر 2026", "6:31 م").
 * French is 'fr-FR' ("21 nov. 2026", "18:31").
 */
export function intlLocale(locale: Locale): string {
  if (locale === 'fr') {
    return 'fr-FR';
  }
  if (locale !== 'ar') {
    return 'en-US';
  }

  return getActiveNumerals() === 'latn' ? 'ar-u-nu-latn' : 'ar-u-nu-arab';
}

/** How a day and a time join in one label: "21 نوفمبر 2026، 10:00 ص", "21 nov. 2026 à 10:00", "Nov 21, 2026 10:00 AM". */
export function dateTimeJoiner(locale: Locale): string {
  return locale === 'ar' ? '، ' : locale === 'fr' ? ' à ' : ' ';
}

/** How two parts of a list join: "، " in Arabic, ", " otherwise. */
export function listJoiner(locale: Locale): string {
  return locale === 'ar' ? '، ' : ', ';
}

function format(value: string | null | undefined, locale: Locale, options: Intl.DateTimeFormatOptions): string | null {
  const date = parse(value);
  if (date === null) {
    return null;
  }

  return new Intl.DateTimeFormat(intlLocale(locale), { ...options, timeZone: 'UTC' }).format(date);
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
  if (locale !== 'en') {
    return new Intl.DateTimeFormat(intlLocale(locale), options).format(date);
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
 * Arabic prints it with Arabic digits and day period ("٩:٠٥ ص"), French on a 24-hour clock ("09:05").
 * A label in any other shape comes back unchanged.
 */
export function formatClockLabel(label: string, locale: Locale): string {
  const match = CLOCK.exec(label.trim());
  if (match === null || locale === 'en') {
    return label;
  }
  const hour12 = Number(match[1]);
  const minute = Number(match[2]);
  if (hour12 < 1 || hour12 > 12 || minute > 59) {
    return label;
  }
  const hour = (hour12 % 12) + (match[3].toUpperCase() === 'PM' ? 12 : 0);

  return new Intl.DateTimeFormat(intlLocale(locale), { hour: locale === 'fr' ? '2-digit' : 'numeric', minute: '2-digit', hour12: locale !== 'fr', timeZone: 'UTC' })
    .format(new Date(Date.UTC(2000, 0, 1, hour, minute)));
}

const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
const SERVER_DAY = /^([A-Za-z]{3})\s+(\d{1,2}),\s*(\d{4})$/;

/**
 * A day label the API already printed in English with PHP `M j, Y` / `M d, Y` ("Nov 5, 2026"), in the app locale:
 * English keeps it as sent; Arabic and French reprint the day (from `iso` when the API sends the `Y-m-d` too, else parsed
 * from the label). A label in any other shape comes back unchanged.
 */
export function formatServerDay(label: string | null | undefined, locale: Locale, iso?: string | null): string {
  const text = label ?? '';
  if (locale === 'en') {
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

const SERVER_DATE_TIME = /^([A-Za-z]{3})\s+(\d{1,2}),\s*(\d{4})\s+(\d{1,2}:\d{2}\s*(?:AM|PM))$/i;
const SERVER_MONTH_DAY = /^([A-Za-z]{3})\s+(\d{1,2})$/;

const isoOf = (year: string, month: number, day: string): string => `${year}-${String(month + 1).padStart(2, '0')}-${day.padStart(2, '0')}`;

/**
 * A date and time the API printed in English with PHP `M d, Y g:i A` / `M j, Y g:i A` ("Nov 21, 2026 10:00 AM"), in the app
 * locale: English keeps it as sent; Arabic prints "21 نوفمبر 2026، 10:00 ص", French "21 nov. 2026 à 10:00". Any other shape
 * comes back unchanged.
 */
export function formatServerDateTime(label: string | null | undefined, locale: Locale): string {
  const text = label ?? '';
  const match = locale === 'en' ? null : SERVER_DATE_TIME.exec(text.trim());
  const month = match === null ? -1 : MONTHS.indexOf(match[1].toLowerCase());
  if (match === null || month < 0) {
    return text;
  }
  const day = formatDay(isoOf(match[3], month, match[2]), locale);
  const time = formatClockLabel(match[4], locale);

  return day === null || time === match[4] ? text : `${day}${dateTimeJoiner(locale)}${time}`;
}

/**
 * Any date or time label the API prints in English: `g:i A` ("6:31 PM"), `M j` / `M d` ("Nov 20"), `M j, Y` and
 * `M j, Y g:i A`, reprinted in the app locale. English and unknown shapes come back unchanged.
 */
export function formatServerLabel(label: string | null | undefined, locale: Locale): string {
  const text = label ?? '';
  if (locale === 'en') {
    return text;
  }
  const trimmed = text.trim();
  if (CLOCK.test(trimmed)) {
    return formatClockLabel(trimmed, locale);
  }
  if (SERVER_DATE_TIME.test(trimmed)) {
    return formatServerDateTime(trimmed, locale);
  }
  if (SERVER_DAY.test(trimmed)) {
    return formatServerDay(trimmed, locale);
  }
  const monthDay = SERVER_MONTH_DAY.exec(trimmed);
  const month = monthDay === null ? -1 : MONTHS.indexOf(monthDay[1].toLowerCase());
  if (monthDay === null || month < 0) {
    return text;
  }

  // 2000 is a leap year, so "Feb 29" parses; the year is not printed.
  return format(isoOf('2000', month, monthDay[2]), locale, { month: 'short', day: 'numeric' }) ?? text;
}

/** "42%" as the pages print a percentage (`${value}%`); Arabic follows the panel's digit style. */
export function formatPercent(value: number | string, locale: Locale): string {
  const text = `${value}%`;

  return locale === 'ar' && intlLocale(locale) === 'ar-u-nu-arab' ? toArabicDigits(text) : text;
}
