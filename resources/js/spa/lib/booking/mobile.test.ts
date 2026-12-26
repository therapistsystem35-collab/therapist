/// <reference types="node" />
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { recorded, renderBookingPage, renderBookingScreen } from './testing';

const css = readFileSync('resources/js/spa/styles/booking-public.css', 'utf8');

/** Phones, in-app browsers and tablets: what the markup carries. */
describe('booking on a phone', () => {
  it('keeps the main action of every step in the sticky action bar', () => {
    const steps: Record<string, string> = {
      time: 'data-continue',
      'details-new': 'data-turnstile-submit',
      code: 'type="submit"',
      review: 'data-turnstile-submit',
      'manage-confirm': 'data-confirm-cancel',
    };

    for (const [name, button] of Object.entries(steps)) {
      const html = renderBookingScreen(recorded(name));
      const bar = html.split('data-booking-actionbar')[1]?.split('</div>')[0] ?? '';

      expect({ [name]: bar.includes(button) }).toEqual({ [name]: true });
    }
  });

  it('sticks the bar to the bottom above the home indicator on phones and lets it sit in the page from tablet', () => {
    const html = renderBookingScreen(recorded('review'));

    expect(html).toMatch(/class="tlb-actionbar[^"]*" data-booking-actionbar/);
    // The sticky / safe-area / tablet rules are the bar's utilities (lib/booking/classes.ts).
    const bar = html.match(/class="(tlb-actionbar[^"]*)" data-booking-actionbar/)?.[1].split(' ') ?? [];
    expect(bar).toContain('sticky');
    expect(bar).toContain('bottom-0');
    expect(bar).toContain('pb-[calc(0.75rem+env(safe-area-inset-bottom))]');
    expect(bar).toContain('sm:static');
  });

  it('gives the details fields the keyboard, autofill and enter key a phone needs', () => {
    const input = (html: string, id: string): string => html.match(new RegExp(`<input[^>]*id="${id}"[^>]*>`))?.[0] ?? '';
    const fresh = renderBookingScreen(recorded('details-new'));
    const returning = renderBookingScreen(recorded('details-returning'));

    for (const attribute of ['type="text"', 'autoComplete="name"', 'autoCapitalize="words"', 'enterKeyHint="next"']) {
      expect(input(fresh, 'full_name')).toContain(attribute);
    }
    for (const attribute of ['type="tel"', 'inputMode="tel"', 'autoComplete="tel-national"']) {
      expect(input(fresh, 'phone-local')).toContain(attribute);
    }
    for (const attribute of ['type="text"', 'autoComplete="off"', 'autoCapitalize="characters"', 'autoCorrect="off"', 'spellCheck="false"', 'enterKeyHint="done"']) {
      expect(input(returning, 'booking_code')).toContain(attribute);
    }
  });

  it('uses a 640px column and footer links at least 44px tall', () => {
    const html = renderBookingPage(recorded('landing'));

    expect(html).toContain('max-w-[640px] flex-1');
    expect(html).toContain('data-booking-footer');
    expect(html.match(/tlb-tap/g)?.length ?? 0).toBeGreaterThanOrEqual(2);
    expect(html.match(/class="tlb-tap [^"]*"|class="[^"]* tlb-tap [^"]*"/g)?.every((tap) => tap.includes(' min-h-11 '))).toBe(true);
  });

  it('keeps every calendar day 44px wide on a 320px screen by reaching into the gutters', () => {
    const html = renderBookingScreen(recorded('time'));

    // 320px less the page and card padding leaves 256px; 3.5rem more gives 312px, 44.5px a day.
    expect(html).toMatch(/<table[^>]*class="tlb-cal-grid[^"]*below-360:w-\[calc\(100%\+1\.5rem\)\][^"]*"/);
    expect(html.match(/class="tlb-day[ "]/g)?.length ?? 0).toBeGreaterThanOrEqual(28);
  });

  it('shows a visible ring on the logo and the language switch', () => {
    const html = renderBookingPage(recorded('landing'));

    expect(html).toMatch(/<a[^>]*class="tl-nav__logo"/);
    // The logo's ring is CSS (the server's first paint draws the logo too); the switch's is its utilities.
    expect(css.split('.tl-nav__logo:focus-visible {')[1]?.split('}')[0] ?? '').toContain('outline: 3px solid');
    expect(html).toMatch(/<button[^>]*class="tl-nav__locale-trigger [^"]*focus-visible:outline-3 [^"]*focus-visible:outline-tl-primary [^"]*"/);
  });

  it('opens Add to Google Calendar in a new tab and offers no .ics file', () => {
    const html = renderBookingScreen(recorded('manage-confirmed'));

    expect(html).toMatch(/href="[^"]*\/calendar\/google"[^>]*target="_blank" rel="noopener noreferrer"|target="_blank" rel="noopener noreferrer"[^>]*href="[^"]*\/calendar\/google"/);
    expect(html).not.toContain('/calendar/ics');
  });
});
