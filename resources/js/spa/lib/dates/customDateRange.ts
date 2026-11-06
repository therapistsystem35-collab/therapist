import { t } from '@/lib/i18n/t';
export const customDateRangeCopy = {
  get incompleteTitle() { return t('kit.lib_dates_custom_date_range.incomplete_date_range'); },
  incomplete: 'Set both From and To dates, then click Apply — or use a period pill.',
  get invertedTitle() { return t('kit.lib_dates_custom_date_range.invalid_date_range'); },
  inverted: 'From date must be on or before To date.',
} as const;

export type CustomDateRangeIssue = 'incomplete' | 'inverted';

/** Both empty is no custom window. One side, or From after To, is an issue. */
export function customDateRangeIssue(from: string, to: string): CustomDateRangeIssue | null {
  const left = from.trim();
  const right = to.trim();
  if (left === '' && right === '') return null;
  if (left === '' || right === '') return 'incomplete';
  if (left > right) return 'inverted';
  return null;
}
