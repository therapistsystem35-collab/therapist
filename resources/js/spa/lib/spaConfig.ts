/**
 * Server config printed by resources/views/spa.blade.php as window.__theralinkSpa (SpaController).
 * Read at runtime, so nothing environment-specific is baked into the Vite build.
 */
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

export type SpaConfig = {
  panel: Panel;
  basename: string;
  /** null when Reverb is not configured (no REVERB_APP_KEY). */
  echo: EchoServerConfig | null;
  /** Web-vitals beacon (filament/shared/web-vitals-rum). `enabled: false` skips the script. */
  rum: { enabled: boolean; endpoint: string; script: string; sample_rate: number };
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
      basename: '/next',
      echo: null,
      rum: { enabled: false, endpoint: '/rum/web-vitals', script: '', sample_rate: 1 },
    }
  );
}
