// @vitest-environment jsdom
import { createElement } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { turnstileRenderOptions } from '@/lib/auth/turnstileOptions';
import { bookingTurnstileLook, TurnstileSubmit } from '@/components/booking/screens/parts';
import { mountBookingScreen, press, recorded } from './testing';

afterEach(() => {
  delete (window as { __theralinkSpa?: unknown }).__theralinkSpa;
  delete window.turnstile;
});

describe('booking bot check', () => {
  it('renders invisible unless Cloudflare needs a click', () => {
    expect(turnstileRenderOptions('key', { onToken: () => undefined }, bookingTurnstileLook())).toMatchObject({ sitekey: 'key', appearance: 'interaction-only' });
    expect(turnstileRenderOptions('key', { onToken: () => undefined })).not.toHaveProperty('appearance');
  });

  it('is compact below 360px', () => {
    Object.defineProperty(window, 'innerWidth', { value: 320, configurable: true });
    expect(turnstileRenderOptions('key', { onToken: () => undefined }, bookingTurnstileLook())).toMatchObject({ size: 'compact' });
    Object.defineProperty(window, 'innerWidth', { value: 1024, configurable: true });
    expect(turnstileRenderOptions('key', { onToken: () => undefined }, bookingTurnstileLook())).not.toHaveProperty('size');
  });

  it('holds a press before the token and sends it once the token arrives', async () => {
    (window as { __theralinkSpa?: unknown }).__theralinkSpa = { panel: null, basename: '', echo: null, turnstileEnabled: true, turnstileSiteKey: 'key' };
    const { act } = await import('react');
    const { createRoot } = await import('react-dom/client');
    (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
    const onSubmit = vi.fn();
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    const draw = (token: string) => act(async () => root.render(createElement(TurnstileSubmit, { label: 'Send request', token, onSubmit })));

    await draw('');
    const button = container.querySelector('[data-turnstile-submit]');
    expect(button?.getAttribute('aria-disabled')).toBeNull();
    expect(button?.textContent).toBe('Send request');

    await press(button);
    expect(onSubmit).not.toHaveBeenCalled();
    expect(container.querySelector('[data-turnstile-submit]')?.textContent).toBe('turnstile.checking');

    await draw('token');
    expect(onSubmit).toHaveBeenCalledTimes(1);
    expect(container.querySelector('[data-turnstile-submit]')?.textContent).toBe('Send request');

    root.unmount();
    container.remove();
  });

  it.each([
    ['details-new', 'details-turnstile'],
    ['review', 'review-turnstile'],
  ])('renders the %s form widget into its own box, invisible unless Cloudflare needs a click', async (screen, boxId) => {
    (window as { __theralinkSpa?: unknown }).__theralinkSpa = { panel: null, basename: '', echo: null, turnstileEnabled: true, turnstileSiteKey: 'key' };
    const render = vi.fn((_element: HTMLElement, _options: Record<string, unknown>) => 'widget');
    window.turnstile = { render, remove: vi.fn() };

    const { unmount } = await mountBookingScreen(recorded(screen));

    expect(render).toHaveBeenCalledTimes(1);
    expect(render.mock.calls[0][0].id).toBe(boxId);
    expect(render.mock.calls[0][1]).toMatchObject({ sitekey: 'key', appearance: 'interaction-only' });

    unmount();
  });
});
