// @vitest-environment jsdom
import { useState } from 'react';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setActiveNumerals } from '@/lib/i18n/t';
import { Calendar, calendarDefaults } from './Calendar';
import { localWallClockNow } from './calendarDefaults';

it('renders the overflow dialog with the calendar styling scopes and opens the selected appointment', async () => {
  const onSelect = vi.fn();
  const { root } = await renderPage(
    <Calendar
      initialView="dayGridMonth"
      initialDate="2026-12-14"
      dayMaxEvents={1}
      events={[
        { title: 'Sarah', start: '2026-12-14T09:30:00', className: 'appt-fc-event appt-fc-event--completed' },
        { title: 'Rami', start: '2026-12-14T10:30:00', className: 'appt-fc-event appt-fc-event--missed' },
      ]}
      eventClick={({ event }) => onSelect(event.title)}
    />,
  );

  await press(byRole(root, 'button', /\+1/));
  const dialog = byRole(root, 'dialog');
  expect(dialog?.textContent).toContain('December 14, 2026');
  // The dialog is portaled outside the grid. Both ancestors are required by the status CSS.
  const list = dialog?.querySelector('.appointments-page .appt-fc-root');
  expect(list?.querySelector('.appt-fc-event--completed')?.textContent).toContain('Sarah');
  await press(list?.querySelector('.appt-fc-event--missed'));
  expect(onSelect).toHaveBeenCalledWith('Rami');
});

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

describe('localWallClockNow', () => {
  it('encodes the browser-local clock as a UTC wall time for the calendar now marker', () => {
    const local = new Date(2026, 11, 16, 15, 16, 30, 125);
    const now = localWallClockNow(local);

    expect(now.toISOString()).toBe(new Date(Date.UTC(
      local.getFullYear(), local.getMonth(), local.getDate(),
      local.getHours(), local.getMinutes(), local.getSeconds(), local.getMilliseconds(),
    )).toISOString());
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
