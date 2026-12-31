/**
 * Server config (SpaController) that App\Core\Spa\SpaDocument prints as the #app-bootstrap JSON;
 * the inline boot script (resources/js/documents/boot.ts) sets it as window.__theralinkSpa.
 * Read at runtime, so nothing environment-specific is baked into the Vite build.
 */
import type { Locale } from '@/lib/i18n/translator';

export type Panel = 'admin' | 'physio' | 'patient';

export type EchoServerConfig = {
  broadcaster: 'reverb';
  key: string;
  wsHost: string;
  wsPort: number | string;
  wssPort: number | string;
  authEndpoint: string;
  disableStats?: boolean;
  encrypted?: boolean;
  forceTLS: boolean;
  enabledTransports: ('ws' | 'wss')[];
};

export type LoginLockout = {
  blocked: boolean;
  seconds_remaining: number;
  message: string;
};

export type SpaConfig = {
  /** null on the auth host (login has no panel shell). */
  panel: Panel | null;
  basename: string;
  /** null when Reverb is not configured (no REVERB_APP_KEY). */
  echo: EchoServerConfig | null;
  /** Web-vitals beacon (public/js/web-vitals-rum.js). `enabled: false` skips the script. */
  rum: { enabled: boolean; endpoint: string; script: string; sample_rate: number };
  /** When false, auth/booking skip the Turnstile widget. */
  turnstileEnabled?: boolean;
  /** Public Cloudflare site key. Empty when Turnstile is disabled. */
  turnstileSiteKey?: string;
  /** Shown on the login page while maintenance mode blocks sign-in. Null or absent otherwise. */
  maintenanceNotice?: string | null;
  /** Flash + lockout the login page reads on render. Present on the login host only. */
  login?: {
    email: string;
    error: string | null;
    status: string | null;
    lockout: LoginLockout | null;
  };
  /** Flash the other auth screens read on a full document load. */
  auth?: {
    status: string | null;
    error: string | null;
    errors: Record<string, string[]>;
    old: Record<string, string>;
    email?: string | null;
    token?: string | null;
    activate?: 'valid' | 'expired' | 'consumed';
  };
  locale?: string;
  /** The languages a user may pick (PublicLocale::supported()). English and Arabic when absent. */
  locales?: Locale[];
  dir?: 'ltr' | 'rtl';
  appName?: string;
};

declare global {
  interface Window {
    __theralinkSpa?: SpaConfig;
  }
}

export function spaConfig(): SpaConfig {
  return (
    window.__theralinkSpa ?? {
      panel: 'physio',
      basename: '',
      echo: null,
      rum: { enabled: false, endpoint: '/rum/web-vitals', script: '', sample_rate: 1 },
    }
  );
}
