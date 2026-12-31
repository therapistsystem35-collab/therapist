import type { Locale } from '@/lib/i18n/translator';

/**
 * The Open Graph locale of a page language. Marketing pages say ar_SA and the blog ar_LB, as
 * production always has; French is fr_FR on both.
 */
export function ogLocaleOf(locale: string, page: 'marketing' | 'blog' = 'marketing'): string {
  const tags: Record<Locale, string> = { en: 'en_US', ar: page === 'blog' ? 'ar_LB' : 'ar_SA', fr: 'fr_FR' };

  return tags[locale as Locale] ?? tags.en;
}
