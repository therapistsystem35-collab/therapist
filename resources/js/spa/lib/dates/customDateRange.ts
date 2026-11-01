export const customDateRangeCopy = {
  incompleteTitle: 'Incomplete date range',
  incomplete: 'Set both From and To dates, then click Apply — or use a period pill.',
  invertedTitle: 'Invalid date range',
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
