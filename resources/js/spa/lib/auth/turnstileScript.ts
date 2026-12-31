/** Cloudflare Turnstile's explicit-render API, loaded once per page by whenTurnstileReady(). */
export type TurnstileApi = {
  render: (element: HTMLElement, options: Record<string, unknown>) => string;
  remove: (widgetId: string) => void;
};

declare global {
  interface Window {
    turnstile?: TurnstileApi;
  }
}

const SCRIPT_ID = 'tl-turnstile-api';

/** The page's CSP nonce (SpaDocument renders it), or undefined when there is none. */
export function cspNonce(): string | undefined {
  return document.querySelector<HTMLMetaElement>('meta[name="csp-nonce"]')?.content || undefined;
}

/**
 * Calls onReady once window.turnstile exists: at once when api.js already ran, otherwise when it
 * loads. The script tag is added once per page, with the CSP nonce.
 */
export function whenTurnstileReady(onReady: () => void): void {
  if (window.turnstile) {
    onReady();

    return;
  }

  const existing = document.getElementById(SCRIPT_ID);

  if (existing instanceof HTMLScriptElement) {
    existing.addEventListener('load', onReady);

    return;
  }

  const script = document.createElement('script');
  script.id = SCRIPT_ID;
  script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
  script.async = true;
  const nonce = cspNonce();

  if (nonce) {
    script.nonce = nonce;
  }

  script.addEventListener('load', onReady);
  document.head.appendChild(script);
}
