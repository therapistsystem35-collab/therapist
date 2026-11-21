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
      const bar = html.split('data-booking-actionbar')[1]?.slice(0, 1200) ?? '';

      expect({ [name]: bar.includes(button) }).toEqual({ [name]: true });
    }
  });

  it('sticks the bar to the bottom above the home indicator on phones and lets it sit in the page from tablet', () => {
    const html = renderBookingScreen(recorded('review'));

    expect(html).toMatch(/class="tlb-actionbar[^"]*" data-booking-actionbar/);
    // The sticky / safe-area / tablet rules live in the .tlb-actionbar CSS.
    const rule = css.match(/\.tlb-actionbar \{[^}]*\}/)?.[0] ?? '';
    expect(rule).toContain('position: sticky');
    expect(rule).toContain('bottom: 0');
    expect(rule).toContain('env(safe-area-inset-bottom)');
    expect(css).toMatch(/@media \(min-width: 40rem\) \{\s*\.tlb-actionbar \{\s*position: static/);
  });

  it('gives the details fields the keyboard, autofill and enter key a phone needs', () => {
    const input = (html: string, id: string): string => html.match(new RegExp(`<input[^>]*id="${id}"[^>]*>`))?.[0] ?? '';
    const fresh = renderBookingScreen(recorded('details-new'));
    const returning = renderBookingScreen(recorded('details-returning'));

    for (const attribute of ['type="text"', 'autoComplete="name"', 'autoCapitalize="words"', 'enterKeyHint="next"']) {
      expect(input(fresh, 'full_name')).toContain(attribute);
    }
    for (const attribute of ['type="tel"', 'inputMode="numeric"', 'autoComplete="tel-national"']) {
      expect(input(fresh, 'phone-local')).toContain(attribute);
    }
    for (const attribute of ['type="text"', 'autoComplete="off"', 'autoCapitalize="characters"', 'autoCorrect="off"', 'spellCheck="false"', 'enterKeyHint="done"']) {
      expect(input(returning, 'file_number')).toContain(attribute);
    }
  });

  it('uses a 640px column and footer links at least 44px tall', () => {
    const html = renderBookingPage(recorded('landing'));

    expect(html).toContain('max-w-[640px] flex-1');
    expect(html).toContain('data-booking-footer');
    expect(html.match(/tlb-tap/g)?.length ?? 0).toBeGreaterThanOrEqual(2);
    expect(css).toMatch(/\.tlb-tap \{[^}]*min-height: 2\.75rem/);
  });

  it('keeps every calendar day 44px wide on a 320px screen by reaching into the gutters', () => {
    const html = renderBookingScreen(recorded('time'));

    // 320px less the page and card padding leaves 256px; 3.5rem more gives 312px, 44.5px a day.
    expect(html).toMatch(/<table[^>]*class="tlb-cal-grid[^"]*"/);
    expect(css).toMatch(/@media \(max-width: 359\.98px\) \{\s*\.tlb-cal-grid \{[^}]*width: calc\(100% \+ 1\.5rem\)/);
    expect(html.match(/class="tlb-day[ "]/g)?.length ?? 0).toBeGreaterThanOrEqual(28);
  });

  it('shows a visible ring on the logo and the language switch', () => {
    const html = renderBookingPage(recorded('landing'));

    expect(html).toMatch(/<a[^>]*class="tl-nav__logo"/);
    expect(html).toMatch(/<button[^>]*class="tl-nav__locale-trigger"/);
    for (const selector of ['.tl-nav__logo:focus-visible', '.tl-nav__locale-trigger:focus-visible']) {
      const rule = css.split(`${selector} {`)[1]?.split('}')[0] ?? '';
      expect(rule).toContain('outline: 3px solid');
    }
  });

  it('opens Add to Google Calendar in a new tab and offers no .ics file', () => {
    const html = renderBookingScreen(recorded('manage-confirmed'));

    expect(html).toMatch(/href="[^"]*\/calendar\/google"[^>]*target="_blank" rel="noopener noreferrer"|target="_blank" rel="noopener noreferrer"[^>]*href="[^"]*\/calendar\/google"/);
    expect(html).not.toContain('/calendar/ics');
  });
});
