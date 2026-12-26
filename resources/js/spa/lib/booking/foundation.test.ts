import { describe, expect, it } from 'vitest';
import { countdown, nextOpenDay, shiftDate } from './calendar';
import { isBookingUrl } from './BookingActions';
import { toAnswer } from './request';
import { recorded, renderBookingScreen, textOf } from './testing';

describe('booking answers', () => {
  it('reads a screen, a redirect, field errors, or a failure', () => {
    const screen = recorded('landing');

    expect(toAnswer(200, screen)).toEqual({ kind: 'screen', payload: screen });
    expect(toAnswer(429, recorded('notice'))).toMatchObject({ kind: 'screen' });
    expect(toAnswer(200, { ...screen, url: '/book/x/time' })).toEqual({ kind: 'screen', payload: screen, url: '/book/x/time' });
    expect(toAnswer(200, { redirect: '/book/x/location' })).toEqual({ kind: 'redirect', to: '/book/x/location', external: false });
    expect(toAnswer(200, { redirect: 'https://maps.example', external: true })).toEqual({ kind: 'redirect', to: 'https://maps.example', external: true });
    expect(toAnswer(422, { message: 'x', errors: { consent: ['Tick the box.'] } })).toEqual({ kind: 'invalid', errors: { consent: ['Tick the box.'] } });
    expect(toAnswer(419, { message: 'CSRF token mismatch.' })).toEqual({ kind: 'failed' });
    expect(toAnswer(500, '<html>')).toEqual({ kind: 'server_error' });
  });

  it('keeps booking and manage URLs in place, nothing else', () => {
    expect(isBookingUrl('/book/dr-x/time?date=2026-11-04')).toBe(true);
    expect(isBookingUrl('/booking/abc/cancel/request')).toBe(true);
    expect(isBookingUrl('https://www.google.com/maps')).toBe(false);
    expect(isBookingUrl('tel:+9611345678')).toBe(false);
    expect(isBookingUrl('/en/policies')).toBe(false);
  });
});

describe('calendar keys', () => {
  const open = ['2026-11-02', '2026-11-03', '2026-11-05', '2026-11-10', '2026-11-12'];

  it('moves between open days, mirrored on an Arabic page', () => {
    expect(nextOpenDay(open, '2026-11-03', 'ArrowRight', false)).toBe('2026-11-05');
    expect(nextOpenDay(open, '2026-11-03', 'ArrowRight', true)).toBe('2026-11-02');
    expect(nextOpenDay(open, '2026-11-03', 'ArrowLeft', false)).toBe('2026-11-02');
  });

  it('goes a week down or up to the nearest open day past it', () => {
    expect(nextOpenDay(open, '2026-11-03', 'ArrowDown', false)).toBe('2026-11-10');
    expect(nextOpenDay(open, '2026-11-12', 'ArrowUp', false)).toBe('2026-11-05');
    expect(nextOpenDay(open, '2026-11-12', 'ArrowDown', false)).toBeUndefined();
  });

  it('jumps to the first and last open day, and ignores other keys', () => {
    expect(nextOpenDay(open, '2026-11-05', 'Home', false)).toBe('2026-11-02');
    expect(nextOpenDay(open, '2026-11-05', 'End', false)).toBe('2026-11-12');
    expect(nextOpenDay(open, '2026-11-05', 'Enter', false)).toBeNull();
    expect(shiftDate('2026-11-28', 7)).toBe('2026-12-05');
  });

  it('counts the resend wait down as m:ss', () => {
    expect(countdown(60)).toBe('1:00');
    expect(countdown(9)).toBe('0:09');
  });
});

describe('booking page chrome', () => {
  it('has the logo, both languages, the step card and the footer', () => {
    const html = renderBookingScreen(recorded('closed'));

    expect(html).toContain('tl-support-background');
    expect(html).toContain('data-booking-header');
    expect(html).toContain('hrefLang="en"');
    expect(html).toContain('lang=ar');
    expect(html).toContain('data-booking-step');
    expect(html).toContain('href="/en/policies#security-and-privacy"');
    expect(textOf(html)).toContain('Dr. Margarete Carter');
  });

  it('is right to left in Arabic', () => {
    const html = renderBookingScreen(recorded('closed', 'ar'));

    expect(html).toContain('dir="rtl"');
    expect(html).toContain('lang="ar"');
  });

  it('says how many locations, the chosen one with its Change link, or the name only', () => {
    expect(renderBookingScreen(recorded('landing'))).toContain('data-header-locations');

    const time = renderBookingScreen(recorded('time'));
    expect(time).toContain('data-header-chosen');
    expect(textOf(time)).toContain('Hamra Clinic');
    expect(time).toContain('href="/book/{slug}/location"');

    const done = renderBookingScreen(recorded('done-pending'));
    expect(done).not.toContain('data-header-chosen');
    expect(done).not.toContain('data-header-locations');
  });
});

describe('status screens', () => {
  it('closed: lock, the title and the clinic buttons', () => {
    const html = renderBookingScreen(recorded('closed'));

    expect(html).toContain('data-status-page="lock"');
    expect(html).toContain('data-clinic-buttons');
  });

  it('inactive: link icon, no therapist', () => {
    const html = renderBookingScreen(recorded('inactive'));

    expect(html).toContain('data-status-page="link"');
    expect(html).not.toContain('data-clinic-buttons');
  });

  it('notice: its own title, and a way back to the start', () => {
    const html = renderBookingScreen(recorded('notice'));

    expect(html).toContain('data-status-page="clock"');
    expect(html).toContain('href="/book/{slug}"');
    expect(textOf(html)).not.toContain('booking.notice');
  });
});
