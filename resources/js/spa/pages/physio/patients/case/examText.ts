import { t } from '@/lib/i18n/t';

/** A string of the case detail page, by its key under physio.patients_case_detail_page. */
export const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);
