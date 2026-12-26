/** Money, count and percent formatting for the Admin Analytics revenue cards. */

import { t } from '@/lib/i18n/t';

const SYMBOLS: Record<string, string> = { USD: '$', EUR: '€', GBP: '£' };

export function formatCount(value: number, digits = 0): string {
  return value.toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
}

export function formatMoney(value: number | null, currency: string, signed = false): string {
  if (value === null) return '—';
  const abs = Math.abs(value);
  const whole = abs >= 1000 || Math.floor(abs) === abs;
  const text = formatCount(abs, whole ? 0 : 2);
  const body = SYMBOLS[currency] ? `${SYMBOLS[currency]}${text}` : `${text} ${currency}`;
  const sign = value < 0 ? '−' : signed && value > 0 ? '+' : '';
  return sign + body;
}

export function formatRevenueCard(card: { format?: string; value: number | null; signed?: boolean }, currency: string): string {
  if (card.format === 'money') return formatMoney(card.value, currency, Boolean(card.signed));
  if (card.format === 'percent') return card.value === null ? '—' : `${formatCount(card.value, 1)}%`;
  return formatCount(card.value ?? 0);
}

export function formatPrevious(card: { format?: string; previous: number | null; signed?: boolean }, currency: string): string | null {
  if (card.previous === null) return null;
  if (card.format === 'money') return t('admin.analytics.vs_value', { value: formatMoney(card.previous, currency, Boolean(card.signed)) });
  if (card.format === 'percent') return t('admin.analytics.vs_value', { value: `${formatCount(card.previous, 1)}%` });
  return t('admin.analytics.vs_value', { value: formatCount(card.previous) });
}

export function people(count: number, singular: string, plural: string): string {
  return `${formatCount(count)} ${count === 1 ? singular : plural}`;
}

/** A change label as the card shows it: no trailing ".0" on a percent, and an arrow only when the label has no sign of its own ("-100%", not "↓ -100.0%"). */
export function tidyChange(label: string, direction?: string): string {
  const text = label.replace(/\.0+(?=%)/, '');
  if (/^[+\-−]/.test(text)) return text;
  const arrow = direction === 'up' ? '↑ ' : direction === 'down' ? '↓ ' : '';
  return `${arrow}${text}`;
}
