// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { calendarDefaults } from './calendarDefaults';

describe('calendarDefaults', () => {
  beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({ matches: false }));
  });

  afterEach(() => {
    vi.unstubAllGlobals();
    document.documentElement.lang = '';
  });

  it('is right-to-left with the Arabic locale in an Arabic page, still starting the week on Sunday', () => {
    document.documentElement.lang = 'ar';
    const options = calendarDefaults();
    expect(options.direction).toBe('rtl');
    expect((options.locale as { code: string }).code).toBe('ar');
    expect(options.firstDay).toBe(0);
  });

  it('is left-to-right in English', () => {
    document.documentElement.lang = 'en';
    const options = calendarDefaults();
    expect(options.direction).toBe('ltr');
    expect(options.locale).toBe('en');
  });
});
