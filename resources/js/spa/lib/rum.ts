/**
 * Web-vitals RUM — the same beacon as filament/shared/web-vitals-rum.blade.php: sets window.__theralinkRum and
 * loads public/js/filament/web-vitals-rum.js (LCP / CLS / INP / TTFB → POST /rum/web-vitals). That script
 * re-arms on `livewire:navigated`, so the shells dispatch that event after each route change.
 *
 * The host view passes the config (enabled flag, sample rate, endpoint) in window.__theralinkSpa.rum.
 */
import { spaConfig } from './spaConfig';

declare global {
  interface Window {
    __theralinkRum?: Record<string, unknown>;
    __theralinkRumBooted?: boolean;
  }
}

let loaded = false;

export function bootRum(panel: string): void {
  const rum = spaConfig().rum;
  if (loaded || !rum?.enabled) {
    return;
  }
  loaded = true;

  window.__theralinkRum = {
    enabled: true,
    endpoint: rum.endpoint,
    panel,
    route: null,
    path: window.location.pathname,
    sampleRate: rum.sample_rate,
  };

  const script = document.createElement('script');
  script.src = rum.script;
  const nonce = document.querySelector<HTMLMetaElement>('meta[name="csp-nonce"]')?.content
    ?? document.querySelector<HTMLScriptElement>('script[nonce]')?.nonce;
  if (nonce) {
    script.nonce = nonce;
  }
  document.head.appendChild(script);
}

/** After a client-side route change: let the RUM script re-arm (it listens for livewire:navigated). */
export function notifyRumNavigation(path: string): void {
  if (window.__theralinkRum) {
    window.__theralinkRum.path = path;
  }
  document.dispatchEvent(new Event('livewire:navigated'));
}
