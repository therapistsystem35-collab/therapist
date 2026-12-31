import { formatDay } from '@/lib/dates/format';
import type { Locale } from '@/lib/i18n/translator';

/**
 * Money on the income statement, as the Filament page prints it: USD is "$" with two decimals; LBP is the stored
 * USD amount times the rate, rounded, with thousands separators and a " L.L" suffix. The API already formats the
 * totals and the rows; the chart ticks, the tooltips and the donut legend format raw numbers here.
 */
export function formatStatementAmount(amount: number, currency: string, lbpRate: number): string {
  const value = Number(amount) || 0;
  if (currency === 'LBP') {
    const rate = Number(lbpRate) || 1;
    return `${Math.round(value * rate).toLocaleString('en-US', { maximumFractionDigits: 0 })} L.L`;
  }
  return `$${value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

/** What the amount field keeps while typing: no separators, at most two decimals. */
export function stripAmountInput(value: string): string {
  const digits = String(value || '').replace(/,/g, '');
  const match = /^\d*\.?\d{0,2}/.exec(digits);
  return match ? match[0] : '';
}

/** The amount field's display: `stripAmountInput` with thousands separators ("1,234.5"). */
export function formatAmountInput(value: string): string {
  const raw = stripAmountInput(value);
  if (raw === '') {
    return '';
  }
  const [whole, decimals] = raw.split('.');
  const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  return decimals === undefined ? grouped : `${grouped}.${decimals}`;
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'] as const;

/** A `yyyy-MM-dd` date as the transactions table prints it: "Nov 02, 2026" (PHP's `M d, Y`). Anything else comes back as given. Arabic: the Arabic month name (formatDay). */
export function formatStatementDate(iso: string, locale: Locale = 'en'): string {
  if (locale !== 'en') {
    return formatDay(iso.slice(0, 10), locale) ?? iso;
  }
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso);
  const month = match ? MONTHS[Number(match[2]) - 1] : undefined;
  return match && month ? `${month} ${match[3]}, ${match[1]}` : iso;
}
