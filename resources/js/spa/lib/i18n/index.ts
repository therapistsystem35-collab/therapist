/** en/ar strings + RTL switch for the public and booking pages (Phase 6). */
export type Locale = 'en' | 'ar';

export const isRtl = (locale: Locale): boolean => locale === 'ar';
