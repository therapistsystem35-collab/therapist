// @vitest-environment jsdom
import { createElement } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { turnstileRenderOptions } from '@/lib/auth/turnstileOptions';
import { bookingTurnstileLook, TurnstileSubmit } from '@/pages/booking/screens/parts';
import { press } from './testing';

afterEach(() => {
  delete (window as { __theralinkSpa?: unknown }).__theralinkSpa;
});

describe('booking bot check', () => {
  it('renders invisible unless Cloudflare needs a click', () => {
    expect(turnstileRenderOptions('key', { onToken: () => undefined }, bookingTurnstileLook())).toMatchObject({ sitekey: 'key', appearance: 'interaction-only' });
    expect(turnstileRenderOptions('key', { onToken: () => undefined })).not.toHaveProperty('appearance');
  });

  it('is compact below 360px, as the Blade widget was', () => {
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
    expect(button?.getAttribute('aria-disabled')).toBe('true');
    expect(button?.textContent).toBe('turnstile.checking');

    await press(button);
    expect(onSubmit).not.toHaveBeenCalled();

    await draw('token');
    expect(onSubmit).toHaveBeenCalledTimes(1);
    expect(container.querySelector('[data-turnstile-submit]')?.textContent).toBe('Send request');

    root.unmount();
    container.remove();
  });
});
