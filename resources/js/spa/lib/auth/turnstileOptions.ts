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
): Record<string, unknown> {
  return {
    sitekey: siteKey,
    callback: handlers.onToken,
    'before-interactive-callback': handlers.onInteractive,
    'after-interactive-callback': handlers.onChecking,
    'expired-callback': handlers.onExpired,
    'error-callback': handlers.onFailed,
    'timeout-callback': handlers.onFailed,
  };
}
