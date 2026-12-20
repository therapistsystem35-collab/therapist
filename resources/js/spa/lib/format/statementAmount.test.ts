import { describe, expect, it } from 'vitest';
import { formatAmountInput, formatStatementAmount, formatStatementDate, stripAmountInput } from './statementAmount';

describe('statement amounts', () => {
  it('prints USD with a dollar sign and two decimals', () => {
    expect(formatStatementAmount(1234.5, 'USD', 89500)).toBe('$1,234.50');
    expect(formatStatementAmount(0, 'USD', 89500)).toBe('$0.00');
  });

  it('prints LBP as the rounded product of the amount and the rate, with separators', () => {
    expect(formatStatementAmount(2, 'LBP', 89500)).toBe('179,000 L.L');
    expect(formatStatementAmount(0.333, 'LBP', 90000)).toBe('29,970 L.L');
  });

  it('falls back to a rate of 1 when none is sent', () => {
    expect(formatStatementAmount(12, 'LBP', 0)).toBe('12 L.L');
  });

  it('strips separators and keeps at most two decimals', () => {
    expect(stripAmountInput('1,234.567')).toBe('1234.56');
    expect(stripAmountInput('abc')).toBe('');
    expect(stripAmountInput('12.')).toBe('12.');
  });

  it('adds thousands separators while typing', () => {
    expect(formatAmountInput('1234567')).toBe('1,234,567');
    expect(formatAmountInput('1234.5')).toBe('1,234.5');
    expect(formatAmountInput('')).toBe('');
    expect(formatAmountInput('1,000.')).toBe('1,000.');
  });

  it('prints a transaction date as month, two-digit day and year', () => {
    expect(formatStatementDate('2026-11-02')).toBe('Nov 02, 2026');
    expect(formatStatementDate('2026-12-31')).toBe('Dec 31, 2026');
    expect(formatStatementDate('soon')).toBe('soon');
  });

  it('prints the statement date in Arabic month names', () => {
    expect(formatStatementDate('2026-11-02', 'en')).toBe('Nov 02, 2026');
    expect(formatStatementDate('2026-11-02', 'ar')).toContain('نوفمبر');
    expect(formatStatementDate('n/a', 'ar')).toBe('n/a');
  });
});
