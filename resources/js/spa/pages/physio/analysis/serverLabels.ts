import { formatServerLabel, intlLocale } from '@/lib/dates/format';
import type { Locale } from '@/lib/i18n/translator';

/*
 * The analytics API prints fixed-shape English labels (weekdays "Mon".."Sun", hours "7am"/"12pm", days "Nov 01",
 * months "Nov 2026"). This reprints them in the app locale: formatting, not translation. English comes back as sent.
 */

const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
const HOUR = /^(\d{1,2})\s*(am|pm)$/i;
const MONTH_YEAR = /^([A-Za-z]{3})\s+(\d{4})$/;

/** "Mon" as the locale's short weekday; 2024-01-01 is a Monday, so the index is the day offset. */
export function weekdayLabel(label: string, locale: Locale): string {
  const index = WEEKDAYS.indexOf(label.trim().toLowerCase());
  if (locale === 'en' || index < 0) {
    return label;
  }

  return new Intl.DateTimeFormat(intlLocale(locale), { weekday: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, 0, 1 + index)));
}

/** "7am" / "12pm" as the locale's hour ("7 ص"). */
export function hourLabel(label: string, locale: Locale): string {
  const match = HOUR.exec(label.trim());
  if (locale === 'en' || match === null) {
    return label;
  }
  const hour = (Number(match[1]) % 12) + (match[2].toLowerCase() === 'pm' ? 12 : 0);

  return new Intl.DateTimeFormat(intlLocale(locale), { hour: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(2000, 0, 1, hour)));
}

/** Any chart axis label of the analytics API: hour, weekday, "Nov 2026", or a day label. Unknown shapes come back unchanged. */
export function axisLabel(label: string, locale: Locale): string {
  if (locale === 'en') {
    return label;
  }
  const text = label.trim();
  if (HOUR.test(text)) {
    return hourLabel(text, locale);
  }
  if (WEEKDAYS.includes(text.toLowerCase())) {
    return weekdayLabel(text, locale);
  }
  const monthYear = MONTH_YEAR.exec(text);
  const month = monthYear === null ? -1 : MONTHS.indexOf(monthYear[1].toLowerCase());
  if (monthYear !== null && month >= 0) {
    return new Intl.DateTimeFormat(intlLocale(locale), { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(Number(monthYear[2]), month, 1)));
  }

  return formatServerLabel(label, locale);
}

/** A series with its `labels` reprinted for the locale (the same object in English). */
export function withAxisLabels<Series extends { labels?: string[] }>(series: Series, locale: Locale): Series {
  if (locale === 'en' || series.labels === undefined) {
    return series;
  }

  return { ...series, labels: series.labels.map((label) => axisLabel(label, locale)) };
}
