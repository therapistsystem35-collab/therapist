// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cspNonce, whenTurnstileReady } from './turnstileScript';

afterEach(() => {
  document.head.innerHTML = '';
  delete window.turnstile;
});

describe('whenTurnstileReady', () => {
  it('runs at once when the API is already on the page', () => {
    window.turnstile = { render: vi.fn(), remove: vi.fn() };
    const ready = vi.fn();

    whenTurnstileReady(ready);

    expect(ready).toHaveBeenCalledTimes(1);
    expect(document.getElementById('tl-turnstile-api')).toBeNull();
  });

  it('adds the script once, with the CSP nonce, and runs every waiter when it loads', () => {
    document.head.innerHTML = '<meta name="csp-nonce" content="abc123" id="theralink-csp-nonce">';
    const first = vi.fn();
    const second = vi.fn();

    whenTurnstileReady(first);
    whenTurnstileReady(second);

    const scripts = document.head.querySelectorAll('script#tl-turnstile-api');
    expect(scripts).toHaveLength(1);
    const script = scripts[0] as HTMLScriptElement;
    expect(script.src).toBe('https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit');
    expect(script.async).toBe(true);
    expect(script.nonce).toBe('abc123');
    expect(first).not.toHaveBeenCalled();

    script.dispatchEvent(new Event('load'));

    expect(first).toHaveBeenCalledTimes(1);
    expect(second).toHaveBeenCalledTimes(1);
  });
});

describe('cspNonce', () => {
  it('is undefined without a nonce meta or with an empty one', () => {
    expect(cspNonce()).toBeUndefined();

    document.head.innerHTML = '<meta name="csp-nonce" content="">';

    expect(cspNonce()).toBeUndefined();
  });
});
