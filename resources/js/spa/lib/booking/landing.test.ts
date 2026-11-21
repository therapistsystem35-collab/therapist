// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { mountBookingScreen, press, recorded, renderBookingScreen, textOf } from './testing';

describe('landing screen', () => {
  it('asks new or returning, with each choice\'s next time and the soonest overall', () => {
    const text = textOf(renderBookingScreen(recorded('landing')));

    expect(text).toContain('Are you a new or returning patient?');
    expect(text).toContain('New patient');
    expect(text).toContain('Returning patient');
    expect(text).toContain('Next available: Today, 1:00 PM, Hamra Clinic');
    // Both types share the pill's time, so the cards do not repeat it.
    expect(text).not.toContain('Next free time');
  });

  it('is in Arabic for an Arabic payload', () => {
    expect(textOf(renderBookingScreen(recorded('landing', 'ar')))).toContain('هل أنت مريض جديد أم سابق؟');
  });

  it('marks the type picked before', () => {
    const payload = recorded('landing');
    payload.props.chosen = 'returning';

    expect(renderBookingScreen(payload)).toMatch(/aria-pressed="true"[^>]*>[\s\S]*?Returning patient/);
  });

  it('says when a type has no time, and shows a paused link as not pickable', () => {
    const payload = recorded('landing');
    payload.props.typeNext = { new: null, returning: 'Tomorrow, 9:00 AM' };
    payload.props.newPaused = true;
    const html = renderBookingScreen(payload);

    expect(html).toContain('data-new-paused');
    expect(html).toContain('data-link-paused');
    expect(html).toContain('data-clinic-buttons');
    expect(textOf(html)).toContain('Next free time: Tomorrow, 9:00 AM');
  });

  it('with no offered location: the closed-for-now page with the clinic phone', () => {
    const payload = recorded('landing');
    payload.props.locationCount = 0;
    const html = renderBookingScreen(payload);

    expect(html).toContain('data-status-page="clock"');
    expect(html).toContain('tel:+96171123456');
  });

  it('posts the choice as patient_type, the fields the server reads', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(recorded('landing'), { submit });
    const buttons = [...root.querySelectorAll('button')];

    await press(buttons.find((button) => button.textContent?.includes('Returning patient')) ?? null);

    expect(submit).toHaveBeenCalledWith('/book/{slug}/type', { patient_type: 'returning' });
    unmount();
  });
});
