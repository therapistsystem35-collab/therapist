// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { mountBookingScreen, press, recorded, renderBookingScreen, textOf } from './testing';
import type { BookingPayload } from './types';

const TOKEN = 'k3Yq9_wR2mN8pL4xV7bT1cZ6';

/** A recorded done payload with a real-looking token (the recorded one is a placeholder). */
function done(name: 'done-pending' | 'done-confirmed'): BookingPayload {
  const payload = recorded(name);
  payload.props.manageUrl = `https://theralink.test/booking/${TOKEN}`;

  return payload;
}

describe('done screen', () => {
  it('pending: waits, sums up, and gives the private link with copy and the clinic buttons', () => {
    const html = renderBookingScreen(done('done-pending'));
    const text = textOf(html);

    expect(html).toContain('data-icon-pending');
    expect(text).toContain('The clinic will contact you to confirm the time.');
    expect(text).toContain('Save this link to check or cancel your booking.');
    expect(html).toContain(`href="/booking/${TOKEN}"`);
    expect(html).toContain(`value="https://theralink.test/booking/${TOKEN}"`);
    expect(html).toContain('data-clinic-buttons');
    expect(html).toContain('href="/book/{slug}"');
  });

  it('confirmed: says so and offers Google Calendar', () => {
    const html = renderBookingScreen(recorded('done-confirmed'));

    expect(html).toContain('data-icon-confirmed');
    expect(html).toContain('href="https://theralink.test/booking/{token}/calendar/google"');
  });

  it('opens the manage link in place', async () => {
    const go = vi.fn();
    const { root, unmount } = await mountBookingScreen(done('done-pending'), { go });

    await press(root.querySelector('[data-manage-link]'));

    expect(go).toHaveBeenCalledWith(`/booking/${TOKEN}`);
    unmount();
  });

  it('copies the full link where the clipboard is there', async () => {
    const writeText = vi.fn(async () => undefined);
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    const { root, unmount } = await mountBookingScreen(done('done-pending'));

    await press(root.querySelector('[data-copy]'));

    expect(writeText).toHaveBeenCalledWith(`https://theralink.test/booking/${TOKEN}`);
    expect(root.querySelector('[data-copy]')?.textContent).toContain('Link copied');
    unmount();
  });
});

describe('taken screen', () => {
  it('offers the nearest free times by day, with the session facts and another day', () => {
    const html = renderBookingScreen(recorded('taken'));
    const text = textOf(html);

    expect(text).toContain('This time was just taken');
    expect(text).toContain('Friday 6 November');
    expect(text).toContain('9:00 AM');
    expect(text).toContain('Session length: 60 min');
    expect(html).toContain('href="/book/{slug}/time"');
  });

  it('posts the picked slot as date|time, the fields the server reads', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(recorded('taken'), { submit });

    await press([...root.querySelectorAll('[data-taken-day] label.tlb-chip')].find((chip) => chip.textContent === '11:00 AM')?.querySelector('input[data-slot]') ?? null);
    await press(root.querySelector('[data-continue]'));

    expect(submit).toHaveBeenCalledWith('/book/{slug}/time', { slot: '2026-11-06|11:00' });
    unmount();
  });

  it('with no free time left: says so and gives the clinic buttons', () => {
    const payload = recorded('taken');
    payload.props.slots = [];
    const html = renderBookingScreen(payload);

    expect(html).toContain('data-clinic-buttons');
    expect(html).not.toContain('data-continue');
  });
});
