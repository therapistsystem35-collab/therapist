// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mountBookingScreen, press, recorded, unmountAll } from '@/lib/booking/testing';

// S06: the code is slow to arrive. The patient sees how long to wait, can send a new one after
// the cooldown, and always has the clinic number to call.

beforeEach(() => {
  vi.useFakeTimers();
});

afterEach(() => {
  unmountAll();
  vi.useRealTimers();
});

/** The countdown re-arms its timer after every render, so time moves one second at a time. */
async function seconds(count: number): Promise<void> {
  for (let i = 0; i < count; i++) {
    await act(async () => {
      await vi.advanceTimersByTimeAsync(1000);
    });
  }
}

const resend = (root: HTMLElement) => root.querySelector<HTMLAnchorElement>('a[data-resend]');

describe('CodeScreen resend (S06)', () => {
  it('shows a waiting state with the countdown and ignores a tap on it', async () => {
    const go = vi.fn();
    const { root } = await mountBookingScreen(recorded('code'), { go });

    expect(resend(root)?.getAttribute('aria-disabled')).toBe('true');
    expect(resend(root)?.textContent).toBe('New code in 1:00');

    await press(resend(root));

    expect(go).not.toHaveBeenCalled();
  });

  it('counts down, then lets the patient ask for a new code through the details step', async () => {
    const go = vi.fn();
    const { root } = await mountBookingScreen(recorded('code'), { go });

    await seconds(30);
    expect(resend(root)?.textContent).toBe('New code in 0:30');

    await seconds(30);
    expect(resend(root)?.getAttribute('aria-disabled')).toBeNull();
    expect(resend(root)?.textContent).toBe('Send a new code');

    await press(resend(root));

    expect(go).toHaveBeenCalledTimes(1);
    expect(go).toHaveBeenCalledWith('/book/{slug}/details');
  });

  it('offers the resend at once when no cooldown is left, and always shows the clinic number to call', async () => {
    const payload = recorded('code');
    (payload.props as { cooldown: number }).cooldown = 0;
    const { root } = await mountBookingScreen(payload);

    expect(resend(root)?.textContent).toBe('Send a new code');
    expect(root.textContent).toContain('Still nothing? Call the clinic:');
    expect(root.querySelector('a[href^="tel:"]')?.textContent).toBe('+961 1 345 678');
  });
});
