import { describe, expect, it } from 'vitest';
import { recorded, renderBookingPage, renderBookingScreen } from './testing';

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

    expect(html).toMatch(/class="[^"]*sticky bottom-0[^"]*env\(safe-area-inset-bottom\)[^"]*sm:static[^"]*" data-booking-actionbar/);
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

    expect(html).toContain('max-w-[640px] flex-1 flex-col');
    expect(html).toContain('data-booking-footer');
    expect(html.match(/min-h-11/g)?.length ?? 0).toBeGreaterThanOrEqual(2);
  });

  it('keeps every calendar day 44px wide on a 320px screen by reaching into the gutters', () => {
    const html = renderBookingScreen(recorded('time'));

    // 320px less the page and card padding leaves 256px; 3.5rem more gives 312px, 44.5px a day.
    expect(html).toMatch(/<table[^>]*class="[^"]*max-\[359px\]:-mx-7 max-\[359px\]:w-\[calc\(100%\+3\.5rem\)\]/);
    expect(html.match(/h-11 min-w-11/g)?.length ?? 0).toBeGreaterThanOrEqual(28);
  });

  it('shows a visible ring on the logo and the language switch', () => {
    const html = renderBookingPage(recorded('landing'));
    const nav = html.split('data-locale-switcher')[1]?.split('</nav>')[0] ?? '';

    expect(nav.match(/focus-visible:outline-3/g)?.length).toBe(2);
    expect(html.split('data-locale-switcher')[0]).toContain('focus-visible:outline-3');
  });

  it('opens Add to Google Calendar in a new tab and offers no .ics file', () => {
    const html = renderBookingScreen(recorded('manage-confirmed'));

    expect(html).toMatch(/href="[^"]*\/calendar\/google"[^>]*target="_blank" rel="noopener noreferrer"|target="_blank" rel="noopener noreferrer"[^>]*href="[^"]*\/calendar\/google"/);
    expect(html).not.toContain('/calendar/ics');
  });
});
