// @vitest-environment jsdom
import { useState } from 'react';
import { renderPage } from '@/test/renderPage';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setActiveNumerals } from '@/lib/i18n/t';
import { Calendar, calendarDefaults } from './Calendar';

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

describe('calendarDefaults in Arabic with Latin digits (Physio)', () => {
  beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({ matches: false }));
    document.documentElement.lang = 'ar';
    setActiveNumerals('latn');
  });

  afterEach(() => {
    vi.unstubAllGlobals();
    document.documentElement.lang = '';
    setActiveNumerals('arab');
  });

  it('returns the same locale object on every call, so FullCalendar does not rebuild its date environment on each render', () => {
    const first = calendarDefaults().locale as { code: string };
    const second = calendarDefaults().locale as { code: string };
    expect(first.code).toBe('ar-u-nu-latn');
    expect(second).toBe(first);
  });

  it('renders without a render loop when the page sets state from datesSet', async () => {
    const datesSet = vi.fn();
    function Page() {
      const [, setPeriod] = useState<{ start: Date; end: Date } | null>(null);
      return (
        <Calendar
          events={() => []}
          datesSet={(arg) => {
            datesSet();
            setPeriod({ start: arg.view.currentStart, end: arg.view.currentEnd });
          }}
        />
      );
    }

    await expect(renderPage(<Page />, { locale: 'ar', numerals: 'latn' })).resolves.toBeDefined();
    expect(datesSet.mock.calls.length).toBeLessThan(5);
  });
});
