import { describe, expect, it } from 'vitest';
import { customDateRangeIssue } from './customDateRange';

describe('customDateRangeIssue', () => {
  it('treats two empty sides as no custom range', () => {
    expect(customDateRangeIssue('', '')).toBeNull();
    expect(customDateRangeIssue('  ', ' ')).toBeNull();
  });

  it('flags a range with only one side set', () => {
    expect(customDateRangeIssue('2026-11-01', '')).toBe('incomplete');
    expect(customDateRangeIssue('', '2026-11-30')).toBe('incomplete');
  });

  it('flags From after To, and accepts a one-day range', () => {
    expect(customDateRangeIssue('2026-11-30', '2026-11-01')).toBe('inverted');
    expect(customDateRangeIssue('2026-11-01', '2026-11-01')).toBeNull();
    expect(customDateRangeIssue(' 2026-11-01 ', '2026-11-30')).toBeNull();
  });
});
