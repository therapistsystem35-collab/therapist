import { describe, expect, it } from 'vitest';
import { formatClockLabel, intlLocale, formatDay, formatMonthDay, formatMonthYear, formatServerDay, formatWeekdayDay } from './format';

describe('formatDay', () => {
  it("prints PHP's M d, Y in English, day zero-padded", () => {
    expect(formatDay('2026-11-10', 'en')).toBe('Nov 10, 2026');
    expect(formatDay('2026-08-01', 'en')).toBe('Aug 01, 2026');
  });

  it('uses the Arabic month name in Arabic', () => {
    const label = formatDay('2026-11-10', 'ar') ?? '';
    expect(label).toContain('نوفمبر');
    expect(label).not.toContain('Nov');
    expect(label).toBe('١٠ نوفمبر ٢٠٢٦');
  });

  it('never shifts the day, whatever the time zone', () => {
    expect(formatDay('2026-01-01', 'en')).toBe('Jan 01, 2026');
    expect(formatDay('2026-12-31', 'en')).toBe('Dec 31, 2026');
  });

  it('returns null for an empty or malformed value', () => {
    expect(formatDay(null, 'en')).toBeNull();
    expect(formatDay('', 'en')).toBeNull();
    expect(formatDay('10/11/2026', 'en')).toBeNull();
    expect(formatDay('2026-11-10 09:00:00', 'en')).toBeNull();
  });
});

describe('formatMonthDay', () => {
  it("prints PHP's M d", () => {
    expect(formatMonthDay('2026-11-17', 'en')).toBe('Nov 17');
    expect(formatMonthDay('2026-11-17', 'ar')).toContain('نوفمبر');
    expect(formatMonthDay(undefined, 'en')).toBeNull();
  });
});

describe('formatWeekdayDay', () => {
  it("prints PHP's D, M j, Y in English, day not padded", () => {
    expect(formatWeekdayDay('2026-09-28', 'en')).toBe('Mon, Sep 28, 2026');
    expect(formatWeekdayDay('2026-11-01', 'en')).toBe('Sun, Nov 1, 2026');
  });

  it('uses the Arabic weekday, month and digits in Arabic', () => {
    const label = formatWeekdayDay('2026-09-28', 'ar') ?? '';
    expect(label).toContain('الاثنين');
    expect(label).toContain('سبتمبر');
    expect(label).toContain('٢٨');
    expect(label).not.toMatch(/[0-9]|Mon|Sep/);
  });

  it('returns null for an empty or malformed value', () => {
    expect(formatWeekdayDay(null, 'en')).toBeNull();
    expect(formatWeekdayDay('28/09/2026', 'ar')).toBeNull();
  });
});

describe('formatMonthYear', () => {
  it('names the month and year', () => {
    expect(formatMonthYear('2026-11-01', 'en')).toBe('November 2026');
    expect(formatMonthYear('2026-11-01', 'ar')).toBe('نوفمبر ٢٠٢٦');
    expect(formatMonthYear('', 'en')).toBeNull();
  });
});

describe('formatClockLabel', () => {
  it('keeps the English g:i A label as sent', () => {
    expect(formatClockLabel('9:05 AM', 'en')).toBe('9:05 AM');
  });

  it('prints Arabic digits and day period in Arabic', () => {
    expect(formatClockLabel('9:05 AM', 'ar')).toBe('٩:٠٥ ص');
    expect(formatClockLabel('12:30 PM', 'ar')).toBe('١٢:٣٠ م');
    expect(formatClockLabel('12:00 AM', 'ar')).toBe('١٢:٠٠ ص');
  });

  it('returns any other shape unchanged', () => {
    expect(formatClockLabel('09:05', 'ar')).toBe('09:05');
    expect(formatClockLabel('', 'ar')).toBe('');
  });
});

describe('formatServerDay', () => {
  it('keeps the English label as sent', () => {
    expect(formatServerDay('Nov 5, 2026', 'en', '2026-11-05')).toBe('Nov 5, 2026');
  });

  it('reprints the day in Arabic, from the ISO date or the label', () => {
    const expected = formatDay('2026-11-05', 'ar');
    expect(formatServerDay('Nov 5, 2026', 'ar', '2026-11-05')).toBe(expected);
    expect(formatServerDay('Nov 5, 2026', 'ar')).toBe(expected);
    expect(expected).toMatch(/نوفمبر/);
  });

  it('returns any other shape unchanged', () => {
    expect(formatServerDay('—', 'ar')).toBe('—');
    expect(formatServerDay(null, 'ar')).toBe('');
  });
});

describe('intlLocale', () => {
  it('maps the app locale to its Intl tag, Arabic with Arabic digits', () => {
    expect(intlLocale('en')).toBe('en-US');
    expect(intlLocale('ar')).toBe('ar-u-nu-arab');
  });
});
