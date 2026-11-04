import { useEffect, useRef, useState } from 'react';
import { spaConfig } from '../spaConfig';
import { turnstileRenderOptions, type TurnstileLook } from './turnstileOptions';

function cspNonce(): string | undefined {
  return document.querySelector('meta[name="csp-nonce"]')?.getAttribute('content') ?? undefined;
}

type TurnstileApi = {
  render: (element: HTMLElement, options: Record<string, unknown>) => string;
  remove: (widgetId: string) => void;
};

declare global {
  interface Window {
    turnstile?: TurnstileApi;
  }
}

export function useTurnstile(elementId: string, look?: TurnstileLook): { token: string; failed: boolean } {
  const [token, setToken] = useState('');
  const [failed, setFailed] = useState(false);
  const widgetId = useRef<string | null>(null);
  // `look` is read once, when the widget renders: a new object on every render must not render it again.
  const lookRef = useRef(look);
  const siteKeyRaw = spaConfig().turnstileSiteKey ?? '';
  const siteKey = spaConfig().turnstileEnabled !== false && siteKeyRaw !== '' ? siteKeyRaw : '';

  useEffect(() => {
    lookRef.current = look;
  });

  useEffect(() => {
    const element = document.getElementById(elementId);

    if (!(element instanceof HTMLElement) || siteKey === '') {
      return;
    }

    let cancelled = false;

    const render = (): void => {
      if (cancelled || widgetId.current || !window.turnstile) {
        return;
      }

      widgetId.current = window.turnstile.render(
        element,
        turnstileRenderOptions(siteKey, {
          onToken: (value) => {
            setToken(value);
            setFailed(false);
          },
          onExpired: () => setToken(''),
          onFailed: () => {
            setToken('');
            setFailed(true);
          },
        }, lookRef.current),
      );
    };

    if (window.turnstile) {
      render();
    } else {
      const existing = document.getElementById('tl-turnstile-api');

      if (existing instanceof HTMLScriptElement) {
        existing.addEventListener('load', render);
      } else {
        const script = document.createElement('script');
        script.id = 'tl-turnstile-api';
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        script.async = true;
        const nonce = cspNonce();

        if (nonce) {
          script.nonce = nonce;
        }

        script.addEventListener('load', render);
        document.head.appendChild(script);
      }
    }

    return () => {
      cancelled = true;

      if (widgetId.current && window.turnstile) {
        window.turnstile.remove(widgetId.current);
        widgetId.current = null;
      }
    };
  }, [elementId, siteKey]);

  return { token, failed };
}
