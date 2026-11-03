// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { mountBookingScreen, press, recorded, renderBookingScreen, textOf } from './testing';
import type { BookingPayload } from './types';

/** The recorded payload with real location ids, so rows and directions line up. */
function locations(): BookingPayload {
  const payload = recorded('location');
  const rows = payload.props.rows as Array<{ location: { id: number | string } }>;
  rows[0].location.id = 11;
  rows[1].location.id = 12;
  const directions = payload.props.directions as Record<string, string>;
  payload.props.directions = { 11: directions['{location:0}'], 12: directions['{location:1}'] };

  return payload;
}

describe('location screen', () => {
  it('lists each location with its address, next time and directions, under the step progress', () => {
    const html = renderBookingScreen(locations());
    const text = textOf(html);

    expect(text).toContain('Step 1 of 4');
    expect(text).toContain('Hamra Clinic');
    expect(text).toContain('Hamra Street 5, Beirut');
    expect(text).toContain('Achrafieh Clinic');
    expect(text).toContain('Next available: Today, 1:00 PM');
    expect(html).toContain('aria-label="Get directions to Hamra Clinic"');
    expect(html).toContain('https://www.google.com/maps/search/?api=1&amp;query=Sassine%20Square%2C%20Achrafieh');
  });

  it('marks the soonest and the one picked before', () => {
    const payload = locations();
    payload.props.soonestId = 12;
    payload.props.selected = 11;
    const html = renderBookingScreen(payload);

    expect(html).toContain('data-soonest');
    expect(html).toMatch(/aria-pressed="true"[\s\S]*?Hamra Clinic/);
    expect(textOf(html)).toContain('your current choice');
  });

  it('shows a location without online times as not pickable', () => {
    const payload = locations();
    const rows = payload.props.rows as Array<{ nextDate: string | null }>;
    rows[1].nextDate = null;
    const html = renderBookingScreen(payload);

    expect(html.match(/data-location-closed/g)).toHaveLength(1);
    expect(textOf(html)).toContain('No online times available');
  });

  it('posts location_id, the fields the server reads', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(locations(), { submit });

    await press([...root.querySelectorAll('button')].find((button) => button.textContent?.includes('Achrafieh')) ?? null);

    expect(submit).toHaveBeenCalledWith('/book/{slug}/location', { location_id: 12 });
    unmount();
  });
});
