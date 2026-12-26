/// <reference types="node" />
// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { enableDom, waitFor } from '@/test/dom';
import { mountBookingScreen, press, recorded, renderBookingPage, renderBookingScreen, textOf, typeInto, unmountAll } from './testing';

afterEach(() => {
  unmountAll();
  vi.useRealTimers();
  document.body.innerHTML = '';
});

describe('booking summary bar', () => {
  it('shows the chosen slot on the details and code steps, with Change back to the time step', () => {
    const expected: Record<string, [string, string, string]> = {
      'details-new': ['Wed 4 Nov, 10:00 AM', '60 min, Hamra Clinic', '2026-11-04'],
      'details-returning': ['Thu 5 Nov, 11:00 AM', '45 min, Hamra Clinic', '2026-11-05'],
      'details-nomatch': ['Thu 5 Nov, 11:00 AM', '45 min, Hamra Clinic', '2026-11-05'],
      'details-otp': ['Sat 7 Nov, 10:00 AM', '60 min, Hamra Clinic', '2026-11-07'],
      code: ['Sat 7 Nov, 10:00 AM', '60 min, Hamra Clinic', '2026-11-07'],
    };

    for (const [name, [when, where, date]] of Object.entries(expected)) {
      const html = renderBookingScreen(recorded(name));
      const text = textOf(html);

      expect(text, name).toContain(when);
      expect(text, name).toContain(where);
      expect(html, name).toContain(`href="/book/{slug}/time?date=${date}"`);
      expect(html, name).toContain('data-summary-change');
    }
  });

  it('says it in Arabic too, right to left, and is not on review (which has its full list)', () => {
    const ar = renderBookingScreen(recorded('details-new', 'ar'));

    expect(ar).toContain('dir="rtl"');
    expect(textOf(ar)).toContain('الأربعاء 4 تشرين الثاني، 10:00 صباحاً');
    expect(ar).toContain('data-slot-summary');
    expect(renderBookingScreen(recorded('review'))).not.toContain('data-slot-summary');
  });

  it('is not drawn when the payload has no slot', () => {
    const payload = recorded('details-new');
    payload.props.slot = null;

    expect(renderBookingScreen(payload)).not.toContain('data-slot-summary');
  });
});

describe('step heading', () => {
  it('names the step in a 6px bar heading, in both languages', () => {
    expect(textOf(renderBookingScreen(recorded('time')))).toContain('Step 2 of 4: Day and time');
    expect(textOf(renderBookingScreen(recorded('details-new')))).toContain('Step 3 of 4: Your details');
    expect(textOf(renderBookingScreen(recorded('time', 'ar')))).toContain('الخطوة 2 من 4: اليوم والوقت');
  });
});

describe('time step bar', () => {
  it('before a pick: the button is disabled for real and for assistive tech, and the hint says what to do', async () => {
    const { root, unmount } = await mountBookingScreen(recorded('time'));
    const button = root.querySelector<HTMLButtonElement>('[data-continue]');

    expect(button?.disabled).toBe(true);
    expect(button?.getAttribute('aria-disabled')).toBe('true');
    expect(root.querySelector('[data-continue-note]')?.textContent).toBe('Pick a time to continue');
    unmount();
  });

  it('after a pick: the chosen slot shows over an enabled Continue, with a check on the chip', async () => {
    const { root, unmount } = await mountBookingScreen(recorded('time'));

    await press(root.querySelector('input[data-slot][value="10:00"]'));

    const button = root.querySelector<HTMLButtonElement>('[data-continue]');
    expect(button?.disabled).toBe(false);
    expect(button?.hasAttribute('aria-disabled')).toBe(false);
    expect(root.querySelector('[data-continue-note]')?.textContent).toBe('Wed 4 Nov, 10:00 AM, 60 min');
    expect(root.querySelectorAll('.tlb-chip svg').length).toBe(1);
    expect(root.querySelector('input[data-slot][value="10:00"]')?.closest('label')?.querySelector('svg')).not.toBeNull();
    unmount();
  });

  it('no longer hides the bar until a time is checked', async () => {
    const { readFileSync } = await import('node:fs');
    const css = readFileSync('resources/js/spa/styles/booking-public.css', 'utf8');

    expect(css).not.toContain(".tlb-times:has(input[name='time']:checked) .tlb-continue");
    expect(css).toMatch(/scroll-padding-block-end: calc\(8rem \+ env\(safe-area-inset-bottom\)\)/);
  });

  it('says how far ahead the clinic books, under the last bookable month', async () => {
    const payload = recorded('time');
    const calendar = payload.props.calendar as { next: string | null };
    calendar.next = null;
    payload.props.horizonDays = 30;
    const { root, unmount } = await mountBookingScreen(payload);

    expect(root.querySelector('[data-cal-horizon]')?.textContent).toBe('You can book up to 30 days ahead');
    unmount();
  });

  it('marks days that cannot be picked as disabled, and keeps open days as links', async () => {
    const payload = recorded('time');
    const calendar = payload.props.calendar as { weeks: Array<Array<{ date: string; open: boolean; inMonth: boolean }>> };
    const closed = calendar.weeks.flat().find((day) => day.inMonth && day.open && day.date !== '2026-11-04');
    if (closed) {
      closed.open = false;
    }
    const html = renderBookingScreen(payload);

    expect(html).toMatch(/<span class="tlb-day tlb-day--off[^"]*" aria-disabled="true"/);
    expect(html).toMatch(/<a class="tlb-day tlb-day--open/);
  });
});

describe('code step', () => {
  it('says where the code went, with a way back to change the number', () => {
    const html = renderBookingScreen(recorded('code'));

    expect(textOf(html).replace(/[\u2066\u2069]/g, '')).toContain('Code sent to +961 71 ••• 888');
    expect(html).toMatch(/href="\/book\/\{slug\}\/details"[^>]*data-change-number|data-change-number[^>]*href="\/book\/\{slug\}\/details"/);
    expect(html).toContain('text-[1.75rem]');
  });

  it('submits once when the sixth digit arrives, not before, and not again on a re-render', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(recorded('code'), { submit });
    const field = root.querySelector('#code');

    await typeInto(field, '12345');
    expect(submit).not.toHaveBeenCalled();

    await typeInto(field, '123456');
    expect(submit).toHaveBeenCalledTimes(1);
    expect(submit).toHaveBeenCalledWith('/book/{slug}/code', { code: '123456' });

    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 5));
    });
    expect(submit).toHaveBeenCalledTimes(1);

    // A pasted code with spaces counts the same.
    await typeInto(field, '12345');
    await typeInto(field, '654 321');
    expect(submit).toHaveBeenCalledTimes(2);
    expect(submit).toHaveBeenLastCalledWith('/book/{slug}/code', { code: '654321' });
    unmount();
  });
});

describe('country picker', () => {
  it('is a light button until opened: flag, dial code, and no list in the page', async () => {
    enableDom();
    const { root, unmount } = await mountBookingScreen(recorded('details-new'));
    const button = root.querySelector('[data-country-open]');

    expect(button?.textContent).toContain('+961');
    expect(button?.getAttribute('aria-haspopup')).toBe('listbox');
    expect(document.body.querySelector('[cmdk-input]')).toBeNull();
    expect(root.querySelector('#phone-local')?.getAttribute('inputmode')).toBe('tel');
    unmount();
  });

  it('opens a searchable list with Lebanon first, searches, and a pick updates the hidden E.164', async () => {
    enableDom();
    const { root, unmount } = await mountBookingScreen(recorded('details-new'));

    await typeInto(root.querySelector('#phone-local'), '71 765 432');
    expect(root.querySelector<HTMLInputElement>('#phone')?.value).toBe('+96171765432');

    await press(root.querySelector('[data-country-open]'));
    const search = await waitFor(() => document.body.querySelector<HTMLInputElement>('[cmdk-input]'), 'the search field');
    const first = document.body.querySelector('[cmdk-item]');
    expect(first?.textContent).toContain('Lebanon');

    await typeInto(search, 'emirates');
    const hit = await waitFor(() => [...document.body.querySelectorAll('[cmdk-item]')].find((item) => item.textContent?.includes('United Arab Emirates')), 'the match');
    expect(document.body.querySelectorAll('[cmdk-item]').length).toBeLessThan(5);

    await press(hit);
    expect(root.querySelector<HTMLInputElement>('#phone')?.value).toBe('+97171765432');
    expect(root.querySelector('[data-country-open]')?.textContent).toContain('+971');
    unmount();
    // Opening the list renders every country in jsdom and typing filters them again: about 3 s a step on a busy machine, so the
    // default 5 s cut it off mid-way and its leftovers broke the next test.
  }, 30_000);

  it('shows the country code in place of a flag that cannot load, so the button has no gap', async () => {
    enableDom();
    const { root, unmount } = await mountBookingScreen(recorded('details-new'));
    const flag = root.querySelector<HTMLImageElement>('[data-country-flag] img');

    await act(async () => {
      flag?.dispatchEvent(new Event('error'));
    });

    expect(root.querySelector('[data-country-flag]')?.textContent).toBe('LB');
    unmount();
  });
});

describe('states', () => {
  it('link not active: says what to do, and points to TheraLink when no clinic phone is known', () => {
    const html = renderBookingScreen(recorded('inactive'));
    const text = textOf(html);

    expect(text).toContain('Ask the clinic for a new link.');
    expect(html).toMatch(/href="\/en"[^>]*data-site-link|data-site-link[^>]*href="\/en"/);
    expect(text).toContain('Go to TheraLink');
  });

  it('link not active with a clinic phone: Call instead of the site link', () => {
    const payload = recorded('inactive');
    payload.props.clinicLinks = { call: 'tel:+9611345678', whatsApp: null };
    payload.props.clinicPhone = '+961 1 345 678';
    const html = renderBookingScreen(payload);

    expect(html).toContain('data-call-clinic');
    expect(html).not.toContain('data-site-link');
  });

  it.each([
    ['landing', 'en'],
    ['manage-confirmed', 'ar'],
  ] as const)('aligns the booking header and footer with the %s form in %s', (screen, locale) => {
    const page = new DOMParser().parseFromString(renderBookingPage(recorded(screen, locale)), 'text/html');
    const header = page.querySelector('[data-booking-header]')!;
    const footer = page.querySelector('[data-booking-footer]')!;
    const main = page.querySelector('main')!;

    for (const section of [header, main, footer]) {
      expect(section.classList.contains('tlb-gutter')).toBe(true);
      expect(section.classList.contains('max-w-[640px]')).toBe(true);
    }

    const logo = header.querySelector('.tlb-nav a img')!;
    expect(logo.getAttribute('src')).toBe('/Images/Logo-dashboards.svg');
    expect(logo.closest('a')?.getAttribute('href')).toBe(`/${locale}/home`);
    expect(header.querySelector('[data-locale-trigger]')?.textContent).toBe(locale.toUpperCase());
    expect(footer.querySelector('img')?.getAttribute('src')).toBe(logo.getAttribute('src'));
    expect(Number(footer.querySelector('img')?.getAttribute('width'))).toBeLessThan(Number(logo.getAttribute('width')));
    expect(Array.from(footer.querySelectorAll('nav a'), (a) => a.getAttribute('href'))).toEqual([
      `/${locale}/policies`,
      `/${locale}/policies#security-and-privacy`,
    ]);
  });
});
