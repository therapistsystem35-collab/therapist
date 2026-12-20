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

  it('proposal: shows the new time, sends the version with Confirm and Decline', async () => {
    const submit = vi.fn(async () => undefined);
    const payload = recorded('manage-pending');
    payload.props.screen = { ...(payload.props.screen as object), answerProposal: true };
    payload.props.proposal = {
      previousDate: { date: '2026-11-04', day: 'Wednesday 4 November', day_with_year: 'Wednesday 4 November 2026' },
      previousTimeLabel: '10:00 AM',
      expiresDate: { date: '2026-11-03', day: 'Tuesday 3 November', day_with_year: 'Tuesday 3 November 2026' },
      expiresTimeLabel: '6:00 PM',
      slotGone: false,
      version: 7,
    };
    const { root, unmount } = await mountBookingScreen(payload, { submit });

    expect(textOf(root.querySelector('[data-proposal-new]')?.outerHTML ?? '')).toContain('New time:');
    await press(root.querySelector('[data-proposal-confirm]'));
    expect(submit).toHaveBeenCalledWith('/booking/{token}/proposal/confirm', { version: 7 });

    await press(root.querySelector('[data-proposal-decline]'));
    await press(root.querySelector('[data-confirm-decline]'));
    expect(submit).toHaveBeenCalledWith('/booking/{token}/proposal/decline', { version: 7 });
    unmount();
  });

  const proposalPayload = (highlight: 'accept' | 'reject' | null) => {
    const payload = recorded('manage-pending');
    payload.props.screen = { ...(payload.props.screen as object), answerProposal: true };
    payload.props.highlight = highlight;
    payload.props.proposal = {
      previousDate: { date: '2026-11-04', day: 'Wednesday 4 November', day_with_year: 'Wednesday 4 November 2026' },
      previousTimeLabel: '10:00 AM',
      expiresDate: { date: '2026-11-03', day: 'Tuesday 3 November', day_with_year: 'Tuesday 3 November 2026' },
      expiresTimeLabel: '6:00 PM',
      slotGone: false,
      version: 7,
    };

    return payload;
  };

  it('accept link: Confirm is the highlighted choice and nothing is sent until it is tapped', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(proposalPayload('accept'), { submit });

    expect(root.querySelector('[data-proposal-confirm]')?.getAttribute('data-highlight')).toBe('true');
    expect(document.activeElement).not.toBe(root.querySelector('[data-proposal-confirm]'));
    expect(root.querySelector('[data-proposal-decline]')?.hasAttribute('data-highlight')).toBe(false);
    expect(submit).not.toHaveBeenCalled();
    unmount();
  });

  it('reject link: Decline is the highlighted choice and still needs its own tap', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(proposalPayload('reject'), { submit });

    expect(root.querySelector('[data-proposal-decline]')?.getAttribute('data-highlight')).toBe('true');
    expect(document.activeElement).not.toBe(root.querySelector('[data-proposal-decline]'));
    expect(root.querySelector('[data-proposal-confirm]')?.hasAttribute('data-highlight')).toBe(false);
    expect(submit).not.toHaveBeenCalled();
    unmount();
  });

  it('the plain manage link highlights neither choice', async () => {
    const { root, unmount } = await mountBookingScreen(proposalPayload(null), { submit: vi.fn(async () => undefined) });

    expect(root.querySelector('[data-highlight]')).toBeNull();
    unmount();
  });

  it('withdrawn: the notice shows above the pending view and there is no Confirm or Decline', () => {
    const payload = recorded('manage-pending');
    payload.props.notice = 'proposal_withdrawn';
    const html = renderBookingScreen(payload);

    expect(html).toContain('data-manage-notice="proposal_withdrawn"');
    expect(html).toContain('data-state="pending"');
    expect(html).not.toContain('data-proposal-confirm');
    expect(html).not.toContain('data-proposal-decline');
  });
});
