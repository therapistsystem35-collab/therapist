// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableDom, hasText } from '@/test/dom';
import { useTurnstile } from './useTurnstile';

let root: Root | null = null;

function Widget() {
  const { token, failed } = useTurnstile('tl-turnstile', { appearance: 'interaction-only' });
  return (
    <>
      <div id="tl-turnstile" />
      <p>
        token={token} failed={String(failed)}
      </p>
    </>
  );
}

function configure(turnstileEnabled: boolean, turnstileSiteKey: string): void {
  window.__theralinkSpa = { panel: null, basename: '', echo: null, rum: { enabled: false, endpoint: '', script: '', sample_rate: 1 }, turnstileEnabled, turnstileSiteKey };
}

async function mount(): Promise<void> {
  const container = document.createElement('div');
  document.body.append(container);
  root = createRoot(container);
  await act(async () => root?.render(<Widget />));
}

function fakeTurnstile() {
  let options: Record<string, unknown> = {};
  const api = {
    render: vi.fn((_element: HTMLElement, given: Record<string, unknown>) => {
      options = given;
      return 'widget-1';
    }),
    remove: vi.fn(),
  };
  return { api, fire: (name: string, ...args: unknown[]) => act(async () => (options[name] as (...a: unknown[]) => void)(...args)) };
}

beforeEach(() => enableDom());

afterEach(() => {
  act(() => root?.unmount());
  root = null;
  delete window.turnstile;
  delete window.__theralinkSpa;
  document.body.innerHTML = '';
  document.head.innerHTML = '';
});

describe('useTurnstile', () => {
  it('renders no widget and loads no script when Turnstile is off or has no key', async () => {
    const turnstile = fakeTurnstile();
    window.turnstile = turnstile.api;

    configure(false, 'site-key');
    await mount();
    act(() => root?.unmount());

    configure(true, '');
    await mount();

    expect(turnstile.api.render).not.toHaveBeenCalled();
    expect(document.getElementById('tl-turnstile-api')).toBeNull();
  });

  it('renders the widget with its look, keeps the token, and clears it on failure', async () => {
    const turnstile = fakeTurnstile();
    window.turnstile = turnstile.api;
    configure(true, 'site-key');
    await mount();

    expect(turnstile.api.render).toHaveBeenCalledWith(
      document.getElementById('tl-turnstile'),
      expect.objectContaining({ sitekey: 'site-key', appearance: 'interaction-only' }),
    );

    await turnstile.fire('callback', 'abc');
    expect(hasText(document.body, 'token=abc failed=false')).toBe(true);

    await turnstile.fire('error-callback');
    expect(hasText(document.body, 'token= failed=true')).toBe(true);

    await turnstile.fire('callback', 'def');
    await turnstile.fire('expired-callback');
    expect(hasText(document.body, 'token= failed=false')).toBe(true);
  });

  it('removes the widget on unmount', async () => {
    const turnstile = fakeTurnstile();
    window.turnstile = turnstile.api;
    configure(true, 'site-key');
    await mount();

    act(() => root?.unmount());
    root = null;
    expect(turnstile.api.remove).toHaveBeenCalledWith('widget-1');
  });

  it('loads the Cloudflare script once, with the CSP nonce, and renders when it arrives', async () => {
    document.head.innerHTML = '<meta name="csp-nonce" content="n0nce">';
    configure(true, 'site-key');
    await mount();

    const script = document.getElementById('tl-turnstile-api') as HTMLScriptElement;
    expect(script.src).toBe('https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit');
    expect(script.nonce).toBe('n0nce');

    const turnstile = fakeTurnstile();
    window.turnstile = turnstile.api;
    await act(async () => {
      script.dispatchEvent(new Event('load'));
    });
    expect(turnstile.api.render).toHaveBeenCalledTimes(1);
  });
});
