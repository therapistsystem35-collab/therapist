// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { mountBookingScreen, press, recorded, renderBookingScreen, textOf } from './testing';

describe('time screen', () => {
  it('shows the month, the picked day, its session facts and its times by part of the day', () => {
    const html = renderBookingScreen(recorded('time'));
    const text = textOf(html);

    expect(text).toContain('Step 2 of 4');
    expect(text).toContain('November 2026');
    expect(html).toContain('data-cal-day="2026-11-04"');
    expect(html).toMatch(/aria-current="true"[^>]*data-cal-day="2026-11-04"/);
    expect(text).toContain('Session length: 60 min');
    expect(text).toContain('Beirut time');
    expect(text).toContain('Morning');
    expect(text).toContain('8:00 AM');
    expect(html).toContain('href="/book/{slug}/time?month=2026-12"');
  });

  it('says so in Arabic, right to left', () => {
    const html = renderBookingScreen(recorded('time', 'ar'));

    expect(html).toContain('dir="rtl"');
    expect(textOf(html)).toContain('تشرين الثاني');
  });

  it('moves between open days with the arrow keys, one tab stop for the month', async () => {
    const { root, unmount } = await mountBookingScreen(recorded('time'));
    await press(root.querySelector('[aria-controls="booking-month"]'));
    const days = [...root.querySelectorAll<HTMLElement>('[data-cal-day]')];
    const tabbable = days.filter((day) => day.tabIndex === 0);

    expect(tabbable.map((day) => day.dataset.calDay)).toEqual(['2026-11-04']);

    tabbable[0].focus();
    const { act } = await import('react');
    await act(async () => {
      tabbable[0].dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
    });

    expect((document.activeElement as HTMLElement).dataset.calDay).toBe(days[days.indexOf(tabbable[0]) + 1].dataset.calDay);
    unmount();
  });

  it('loads a picked day in place, and the next month as a page', async () => {
    const loadTimes = vi.fn(async () => undefined);
    const go = vi.fn();
    const { root, unmount } = await mountBookingScreen(recorded('time'), { loadTimes, go });

    const toggle = root.querySelector('[aria-controls="booking-month"]');
    expect(toggle?.getAttribute('aria-expanded')).toBe('false');
    await press(root.querySelector('[data-quick-date="2026-11-05"]'));
    expect(loadTimes).toHaveBeenCalledWith('2026-11-05', '2026-11');
    await press(toggle);
    await press(root.querySelector('[data-cal-day="2026-11-05"]'));
    expect(toggle?.getAttribute('aria-expanded')).toBe('false');
    await press(toggle);
    await press(root.querySelector('a[data-cal-nav="next"]'));

    expect(loadTimes).toHaveBeenCalledWith('2026-11-05', '2026-11');
    expect(go).toHaveBeenCalledWith('/book/{slug}/time?month=2026-12');
    unmount();
  });

  it('posts the picked date and time, the fields the server reads', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(recorded('time'), { submit });
    const continueButton = root.querySelector<HTMLButtonElement>('[data-continue]');

    expect(continueButton?.disabled).toBe(true);

    await press([...root.querySelectorAll('[data-part="morning"] label.tlb-chip')].find((chip) => chip.textContent === '8:30 AM')?.querySelector('input[data-slot]') ?? null);
    await press(continueButton);

    expect(submit).toHaveBeenCalledWith('/book/{slug}/time', { date: '2026-11-04', time: '08:30' });
    unmount();
  });

  it('with no times that day: says so and offers the next day with times', async () => {
    const payload = recorded('time');
    payload.props.grouped = { morning: [], afternoon: [], evening: [] };
    const loadTimes = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(payload, { loadTimes });

    expect(textOf(root.innerHTML)).toContain('Thursday 5 November');
    await press(root.querySelector('[data-next-day="2026-11-05"]'));

    expect(loadTimes).toHaveBeenCalledWith('2026-11-05', '2026-11');
    unmount();
  });

  it('with no open day at all: the no days page with the clinic phone', () => {
    const payload = recorded('time');
    payload.props.hasAny = false;

    expect(renderBookingScreen(payload)).toContain('data-status-page="clock"');
  });
});
