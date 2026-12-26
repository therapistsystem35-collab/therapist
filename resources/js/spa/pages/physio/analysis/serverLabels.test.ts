import { describe, expect, it } from 'vitest';
import { setActiveNumerals } from '@/lib/i18n/t';
import { axisLabel, hourLabel, weekdayLabel, withAxisLabels } from './serverLabels';

describe('analytics server labels', () => {
  it('keeps English as sent', () => {
    expect(weekdayLabel('Mon', 'en')).toBe('Mon');
    expect(hourLabel('7am', 'en')).toBe('7am');
    expect(axisLabel('Nov 2026', 'en')).toBe('Nov 2026');
    const series = { labels: ['Mon'] };
    expect(withAxisLabels(series, 'en')).toBe(series);
  });

  it('reprints fixed shapes in Arabic with Latin digits', () => {
    setActiveNumerals('latn');
    expect(hourLabel('7am', 'ar')).toMatch(/^7\s?ص$/);
    expect(hourLabel('12pm', 'ar')).toMatch(/^12\s?م$/);
    expect(weekdayLabel('Mon', 'ar')).toContain('الاثنين');
    expect(axisLabel('Nov 2026', 'ar')).toContain('نوفمبر');
    expect(axisLabel('Nov 01', 'ar')).toContain('نوفمبر');
    expect(axisLabel('Same day', 'ar')).toBe('Same day');
  });
});
