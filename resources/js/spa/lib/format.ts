import { intlLocale } from '@/lib/dates/format';
import { normalizeLocale } from '@/lib/i18n/translator';

/**
 * PHP number_format($n) parity: thousands separator ",", no decimals. In an Arabic page (document lang, read at call time) the digits are Arabic.
 * For counts only; never for phone numbers or IDs.
 */
export function formatNumber(value: number): string {
  const lang = typeof document === 'undefined' ? null : document.documentElement.lang;
  return Math.round(value).toLocaleString(intlLocale(normalizeLocale(lang)));
}
