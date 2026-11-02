import { useEffect, useRef, useState, type ReactNode } from 'react';
import { CssGate } from '../../components/loading/CssGate';
import { Button } from '../../components/ui/Button';
import { spaConfig } from '../../lib/spaConfig';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { AuthFrame } from '../../shells/AuthLayout';

function cspNonce(): string | undefined {
  return document.querySelector('meta[name="csp-nonce"]')?.getAttribute('content') ?? undefined;
}

const AUTH_CSS = [
  'css/filament/form-modal.css',
  'css/login.css',
  'css/filament/page-loader.css',
  'css/filament/loading.css',
  'css/heartbeat-loader.css',
];

export function useAuthStyles(): boolean {
  return usePageStyles({ page: AUTH_CSS });
}

export function AuthScreen({
  title,
  context,
  status,
  error,
  beforeCard,
  footer,
  children,
}: {
  title: string;
  context?: string;
  status?: string | null;
  error?: string | null;
  beforeCard?: ReactNode;
  footer?: ReactNode;
  children?: ReactNode;
}): ReactNode {
  const stylesReady = useAuthStyles();

  return (
    <>
      <CssGate state={stylesReady ? 'hidden' : 'active'} />
      <AuthFrame title={title} context={context} status={status} error={error} beforeCard={beforeCard} footer={footer}>
        {children}
      </AuthFrame>
    </>
  );
}

export function AuthButton({ pending, children }: { pending: boolean; children: string }): ReactNode {
  return (
    <Button variant="primary" type="submit" disabled={pending} busy={pending} busyLabel={children}>
      {children}
    </Button>
  );
}

export function useTurnstile(elementId: string): { token: string; failed: boolean } {
  const [token, setToken] = useState('');
  const [failed, setFailed] = useState(false);
  const widgetId = useRef<string | null>(null);
  const siteKey = spaConfig().turnstileSiteKey ?? '';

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

      widgetId.current = window.turnstile.render(element, {
        sitekey: siteKey,
        callback: (value: string) => {
          setToken(value);
          setFailed(false);
        },
        'expired-callback': () => setToken(''),
        'error-callback': () => {
          setToken('');
          setFailed(true);
        },
      });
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

export function firstError(errors: Record<string, string[]> | undefined, field: string): string {
  return errors?.[field]?.[0] ?? '';
}
