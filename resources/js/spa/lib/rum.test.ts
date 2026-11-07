// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

async function freshRum(enabled: boolean) {
  window.__theralinkSpa = {
    panel: 'physio',
    basename: '',
    echo: null,
    rum: { enabled, endpoint: '/rum/web-vitals', script: '/js/web-vitals-rum.js', sample_rate: 0.5 },
  };
  vi.resetModules();
  return import('./rum');
}

beforeEach(() => {
  document.head.innerHTML = '<meta name="csp-nonce" content="abc123">';
});

afterEach(() => {
  delete window.__theralinkSpa;
  delete window.__theralinkRum;
  document.head.innerHTML = '';
});

describe('bootRum', () => {
  it('loads nothing when RUM is off', async () => {
    const { bootRum } = await freshRum(false);
    bootRum('physio');

    expect(window.__theralinkRum).toBeUndefined();
    expect(document.head.querySelector('script')).toBeNull();
  });

  it('sets the beacon config and loads the script once, with the CSP nonce', async () => {
    const { bootRum } = await freshRum(true);
    bootRum('admin');
    bootRum('admin');

    expect(window.__theralinkRum).toEqual({
      enabled: true,
      endpoint: '/rum/web-vitals',
      panel: 'admin',
      route: null,
      path: window.location.pathname,
      sampleRate: 0.5,
    });
    const scripts = document.head.querySelectorAll('script');
    expect(scripts).toHaveLength(1);
    expect(scripts[0].getAttribute('src')).toBe('/js/web-vitals-rum.js');
    expect(scripts[0].nonce).toBe('abc123');
  });
});

describe('notifyRumNavigation', () => {
  it('updates the beacon path and re-arms the script', async () => {
    const { bootRum, notifyRumNavigation } = await freshRum(true);
    bootRum('physio');
    const navigated = vi.fn();
    document.addEventListener('theralink:navigated', navigated);

    notifyRumNavigation('/physio-dashboard/patients');

    expect(window.__theralinkRum?.path).toBe('/physio-dashboard/patients');
    expect(navigated).toHaveBeenCalledTimes(1);
    document.removeEventListener('theralink:navigated', navigated);
  });
});
