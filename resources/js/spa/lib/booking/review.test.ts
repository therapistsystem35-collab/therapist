// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { mountBookingScreen, press, recorded, renderBookingScreen, textOf } from './testing';

describe('review screen', () => {
  it('shows the summary with its Change links, the policy, the consent box and Send request', () => {
    const html = renderBookingScreen(recorded('review'));
    const text = textOf(html);

    expect(text).toContain('Check your booking');
    expect(text).toContain('Dr. Margarete Carter');
    expect(text).toContain('Wednesday 4 November 2026');
    expect(text).toContain('10:00 AM (Beirut time)');
    expect(text).toContain('60 min');
    expect(text).toContain('Hamra Clinic');
    expect(text).toContain('Rami Khoury');
    expect(html).toContain('href="/book/{slug}/time?date=2026-11-04"');
    expect(html).toContain('href="/book/{slug}/details"');
    expect(text).toContain('12 hours');
    expect(html).toContain('id="consent"');
    expect(text).toContain('Send request');
    expect(text).not.toContain('New patient');
  });

  it('has a Back link to the details step, not the code step (HUS-170)', () => {
    const payload = recorded('review');
    const html = renderBookingScreen(payload);

    expect(payload.props.progress).toMatchObject({ back: '/book/{slug}/details', key: 'review' });
    expect(html).toMatch(/<a[^>]*href="\/book\/\{slug\}\/details"[^>]*>(?:(?!<\/a>).)*Back/s);
    expect(html).not.toContain('href="/book/{slug}/code"');
  });

  it('says Confirm booking for a returning patient', () => {
    const payload = recorded('review');
    (payload.props.summary as { type: string }).type = 'returning';

    expect(textOf(renderBookingScreen(payload))).toContain('Confirm booking');
  });

  it('with an unticked box says why and sends nothing', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(recorded('review'), { submit });

    await press(root.querySelector('[data-turnstile-submit]'));

    expect(submit).not.toHaveBeenCalled();
    expect(root.querySelector('#consent-error')?.textContent).not.toBe('');
    expect(document.activeElement?.id).toBe('consent');
    unmount();
  });

  it('posts the consent and the idempotency key, the fields the server reads', async () => {
    const submit = vi.fn(async () => undefined);
    const payload = recorded('review');
    payload.props.idempotencyKey = 'key-1';
    const { root, unmount } = await mountBookingScreen(payload, { submit });

    await press(root.querySelector('#consent'));
    await press(root.querySelector('[data-turnstile-submit]'));

    expect(submit).toHaveBeenCalledWith('/book/{slug}/review', {
      idempotency_key: 'key-1',
      consent: '1',
      'cf-turnstile-response': '',
      website: '',
    });
    unmount();
  });
});
