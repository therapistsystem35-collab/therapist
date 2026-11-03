// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { mountBookingScreen, press, recorded, renderBookingScreen, textOf } from './testing';

describe('manage screens', () => {
  it('pending: the status in plain words, the details, the clinic, the link, Cancel request', () => {
    const html = renderBookingScreen(recorded('manage-pending'));
    const text = textOf(html);

    expect(html).toContain('data-status="wait"');
    expect(html).toContain('data-state="pending"');
    expect(text).toContain('Wednesday 4 November 2026');
    expect(text).toContain('10:00 AM (Beirut time)');
    expect(html).toContain('data-clinic-buttons');
    expect(html).toContain('data-keep-link');
    expect(html).toContain('href="/booking/{token}/cancel/request"');
    expect(html).not.toContain('data-action="cancel-appointment"');
  });

  it('confirmed: says so, with Cancel appointment', () => {
    const html = renderBookingScreen(recorded('manage-confirmed'));

    expect(html).toContain('data-status="ok"');
    expect(html).toContain('data-action="cancel-appointment"');
  });

  it('inside the cutoff: no cancel button, the call-the-clinic line instead', () => {
    const payload = recorded('manage-confirmed');
    payload.props.screen = { ...(payload.props.screen as object), cancelAppointment: false, insideCutoff: true };

    const html = renderBookingScreen(payload);
    expect(html).toContain('data-action="inside-cutoff"');
    expect(html).not.toContain('data-action="cancel-appointment"');
  });

  it('says what just happened after a cancel', () => {
    const payload = recorded('manage-pending');
    payload.props.notice = 'request';

    expect(renderBookingScreen(payload)).toContain('data-manage-notice="request"');
  });

  it('confirm: asks, sums up, and posts the cancel', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(recorded('manage-confirm'), { submit });

    expect(textOf(root.innerHTML)).toContain('Wednesday 4 November 2026');
    await press(root.querySelector('[data-confirm-cancel]'));

    expect(submit).toHaveBeenCalledWith('/booking/{token}/cancel/request', {});
    unmount();
  });

  it('a dead link and too many tries are their own pages', () => {
    expect(renderBookingScreen(recorded('manage-gone'))).toContain('data-status-page="link"');
    expect(renderBookingScreen(recorded('manage-limited'))).toContain('data-status-page="clock"');
  });
});
