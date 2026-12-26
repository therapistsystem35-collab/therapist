import { describe, expect, it } from 'vitest';
import { formatCount, formatMoney, formatPrevious, formatRevenueCard, people } from './analyticsFormat';

describe('analyticsFormat', () => {
  it('formats money with the currency symbol, cents only under 1,000, and a real minus', () => {
    expect(formatMoney(12.5, 'USD')).toBe('$12.50');
    expect(formatMoney(12, 'USD')).toBe('$12');
    expect(formatMoney(1234.56, 'EUR')).toBe('€1,235');
    expect(formatMoney(-40, 'GBP')).toBe('−£40');
    expect(formatMoney(40, 'USD', true)).toBe('+$40');
    expect(formatMoney(0, 'USD', true)).toBe('$0');
    expect(formatMoney(500, 'LBP')).toBe('500 LBP');
    expect(formatMoney(null, 'USD')).toBe('—');
  });

  it('formats a revenue card by its kind', () => {
    expect(formatRevenueCard({ format: 'money', value: 2500, signed: true }, 'USD')).toBe('+$2,500');
    expect(formatRevenueCard({ format: 'percent', value: 12.345 }, 'USD')).toBe('12.3%');
    expect(formatRevenueCard({ format: 'percent', value: null }, 'USD')).toBe('—');
    expect(formatRevenueCard({ value: 1200 }, 'USD')).toBe('1,200');
    expect(formatRevenueCard({ value: null }, 'USD')).toBe('0');
  });

  it('formats the previous period for comparison, or nothing without one', () => {
    expect(formatPrevious({ format: 'money', previous: 900 }, 'USD')).toBe('vs $900');
    expect(formatPrevious({ format: 'percent', previous: 8 }, 'USD')).toBe('vs 8.0%');
    expect(formatPrevious({ previous: 15 }, 'USD')).toBe('vs 15');
    expect(formatPrevious({ previous: null }, 'USD')).toBeNull();
  });

  it('counts people with the right noun', () => {
    expect(people(1, 'therapist', 'therapists')).toBe('1 therapist');
    expect(people(1200, 'therapist', 'therapists')).toBe('1,200 therapists');
    expect(formatCount(3.456, 2)).toBe('3.46');
  });
});
