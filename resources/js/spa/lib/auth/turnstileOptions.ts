export interface TurnstileLook {
  appearance?: 'always' | 'interaction-only';
  size?: 'normal' | 'compact';
}

/** Cloudflare Turnstile explicit-render option bag (keys kept out of pages/). */
export function turnstileRenderOptions(
  siteKey: string,
  handlers: {
    onToken: (token: string) => void;
    onInteractive?: () => void;
    onChecking?: () => void;
    onExpired?: () => void;
    onFailed?: () => void;
  },
  /** The booking forms: `interaction-only` (no widget unless Cloudflare needs a click), `compact` on narrow screens. */
  look: TurnstileLook = {},
): Record<string, unknown> {
  return {
    sitekey: siteKey,
    ...(look.appearance ? { appearance: look.appearance } : {}),
    ...(look.size ? { size: look.size } : {}),
    callback: handlers.onToken,
    'before-interactive-callback': handlers.onInteractive,
    'after-interactive-callback': handlers.onChecking,
    'expired-callback': handlers.onExpired,
    'error-callback': handlers.onFailed,
    'timeout-callback': handlers.onFailed,
  };
}
