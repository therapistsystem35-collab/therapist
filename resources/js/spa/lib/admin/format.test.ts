import { describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/i18n/t', () => ({ t: (key: string) => (key === 'admin.ui.empty_value' ? '—' : key) }));

const { emptyValue, formatCount, formatDate, formatDateTime, formatMoney, formatMoneyCents, formatPercent, formatRelativeOrDate, formatStorage } = await import('./format');

describe('admin formatters', () => {
  it('formats a date as "Nov 21, 2026", for an ISO day, a timestamp and a Date', () => {
    expect(formatDate('2026-11-21')).toBe('Nov 21, 2026');
    expect(formatDate(new Date(2026, 10, 21, 19, 53))).toBe('Nov 21, 2026');
    expect(formatDate(new Date(2026, 0, 5).toISOString())).toBe('Jan 5, 2026');
  });

  it('formats a date and time as "Nov 21, 2026, 7:53 PM"', () => {
    expect(formatDateTime(new Date(2026, 10, 21, 19, 53))).toBe('Nov 21, 2026, 7:53 PM');
    expect(formatDateTime(new Date(2026, 10, 21, 0, 5))).toBe('Nov 21, 2026, 12:05 AM');
  });

  it('gives the placeholder for a missing or unreadable date', () => {
    expect(formatDate(null)).toBe('—');
    expect(formatDate('')).toBe('—');
    expect(formatDateTime('not a date')).toBe('—');
    expect(emptyValue()).toBe('—');
  });

  it('is relative only within the last 24 hours, with the exact time as the title', () => {
    const now = new Date(2026, 10, 21, 12, 0, 0);

    expect(formatRelativeOrDate(new Date(2026, 10, 21, 11, 55), now)).toEqual({ label: '5 minutes ago', title: 'Nov 21, 2026, 11:55 AM' });
    expect(formatRelativeOrDate(new Date(2026, 10, 21, 9, 0), now).label).toBe('3 hours ago');
    expect(formatRelativeOrDate(new Date(2026, 10, 21, 11, 59, 59), now).label).toBe('now');
    expect(formatRelativeOrDate(new Date(2026, 10, 20, 11, 0), now).label).toBe('Nov 20, 2026');
    expect(formatRelativeOrDate(new Date(2026, 10, 22, 12, 0), now).label).toBe('Nov 22, 2026');
    expect(formatRelativeOrDate(null, now)).toEqual({ label: '—', title: '' });
  });

  it('formats money as "$360.00", from dollars or cents', () => {
    expect(formatMoney(360)).toBe('$360.00');
    expect(formatMoney(1234.5)).toBe('$1,234.50');
    expect(formatMoney(-12)).toBe('-$12.00');
    expect(formatMoneyCents(36000)).toBe('$360.00');
    expect(formatMoney(null)).toBe('—');
  });

  it('formats storage in 1024 steps with one decimal at most', () => {
    expect(formatStorage(0)).toBe('0 B');
    expect(formatStorage(512)).toBe('512 B');
    expect(formatStorage(1536)).toBe('1.5 KB');
    expect(formatStorage(5 * 1024 * 1024)).toBe('5 MB');
    expect(formatStorage(1.25 * 1024 ** 3)).toBe('1.3 GB');
    expect(formatStorage(null)).toBe('—');
  });

  it('formats a percent and a count', () => {
    expect(formatPercent(45)).toBe('45%');
    expect(formatPercent(45.256, 1)).toBe('45.3%');
    expect(formatPercent(undefined)).toBe('—');
    expect(formatCount(1234567)).toBe('1,234,567');
    expect(formatCount(0)).toBe('0');
    expect(formatCount(null)).toBe('—');
  });
});
