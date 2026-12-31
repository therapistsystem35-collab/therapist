import { useEffect, useRef, useState } from 'react';
import { spaConfig } from '../spaConfig';
import { turnstileRenderOptions, type TurnstileLook } from './turnstileOptions';
import { whenTurnstileReady } from './turnstileScript';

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

    whenTurnstileReady(render);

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
