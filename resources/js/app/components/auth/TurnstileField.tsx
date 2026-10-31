import { useEffect, useId, useRef } from 'react';

type TurnstileFieldProps = {
    onToken: (token: string) => void;
};

declare global {
    interface Window {
        turnstile?: {
            render: (
                el: HTMLElement,
                options: {
                    sitekey: string;
                    callback: (token: string) => void;
                    'expired-callback'?: () => void;
                    'error-callback'?: () => void;
                },
            ) => string;
            remove?: (widgetId: string) => void;
        };
        onloadTurnstileCallback?: () => void;
    }
}

function siteKey(): string {
    return document.querySelector('meta[name="turnstile-site-key"]')?.getAttribute('content')?.trim() ?? '';
}

function isLocalBrowserHost(): boolean {
    const host = window.location.hostname;

    return host === 'localhost' || host === '127.0.0.1' || host === '::1';
}

export function TurnstileField({ onToken }: TurnstileFieldProps) {
    const hostRef = useRef<HTMLDivElement | null>(null);
    const widgetIdRef = useRef<string | null>(null);
    const reactId = useId();
    const key = siteKey();
    const bypassLocal = !key || isLocalBrowserHost();

    useEffect(() => {
        // Real Cloudflare widgets often fail on localhost hostnames; SPA submit
        // stays disabled until a token arrives — bypass locally so login works.
        if (bypassLocal) {
            onToken('local-dev');

            return;
        }

        const renderWidget = () => {
            if (!hostRef.current || !window.turnstile) {
                return;
            }

            if (widgetIdRef.current && window.turnstile.remove) {
                window.turnstile.remove(widgetIdRef.current);
            }

            widgetIdRef.current = window.turnstile.render(hostRef.current, {
                sitekey: key,
                callback: onToken,
                'expired-callback': () => onToken(''),
                'error-callback': () => onToken(''),
            });
        };

        if (window.turnstile) {
            renderWidget();

            return;
        }

        const existing = document.querySelector<HTMLScriptElement>('script[data-turnstile-api]');
        if (existing) {
            existing.addEventListener('load', renderWidget);

            return () => existing.removeEventListener('load', renderWidget);
        }

        window.onloadTurnstileCallback = renderWidget;
        const script = document.createElement('script');
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?onload=onloadTurnstileCallback';
        script.async = true;
        script.defer = true;
        script.dataset.turnstileApi = '1';
        document.head.appendChild(script);

        return () => {
            if (widgetIdRef.current && window.turnstile?.remove) {
                window.turnstile.remove(widgetIdRef.current);
            }
        };
    }, [bypassLocal, key, onToken]);

    if (bypassLocal) {
        return (
            <p
                className="rounded-tl-md border border-tl-border bg-tl-surface-alt px-3 py-2 text-xs text-tl-muted"
                data-testid={`turnstile-local-${reactId}`}
            >
                Cloudflare Turnstile is skipped on localhost (dev bypass).
            </p>
        );
    }

    return <div ref={hostRef} className="cf-turnstile" />;
}
