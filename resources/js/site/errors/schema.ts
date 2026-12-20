import { z } from 'zod';
import { iconSchema } from '@site/marketing/schema';

/** Every status with the shared error page (renderer/registry/errors.ts registers `errors.{code}`). The 404 has its own: errors/notFound. */
export const ERROR_CODES = ['400', '401', '402', '403', '405', '410', '413', '419', '429', '500', '502', '503'] as const;

export type ErrorCode = (typeof ERROR_CODES)[number];

/** The `errors.pages.{key}` copy group of each status. */
export const ERROR_KEYS: Record<ErrorCode, string> = {
  '400': 'bad_request',
  '401': 'unauthorized',
  '402': 'payment_required',
  '403': 'forbidden',
  '405': 'method_not_allowed',
  '410': 'gone',
  '413': 'payload_too_large',
  '419': 'page_expired',
  '429': 'too_many_requests',
  '500': 'server_error',
  '502': 'bad_gateway',
  '503': 'service_unavailable',
};

/**
 * Props of the error pages, built by App\Http\Errors\ErrorPageResponder. Every URL comes from Laravel;
 * the prerendered 5xx pages use root-relative ones.
 */
export const errorPageSchema = z.object({
  /** Absolute versioned favicon links (MarketingSeo::icons); the prerendered pages omit them and get relative ones. */
  icons: z.array(iconSchema).optional(),
  code: z.enum(ERROR_CODES),
  appName: z.string().min(1),
  signedIn: z.boolean(),
  /** The signed-in user's dashboard, if they have one. */
  homePath: z.string().nullable(),
  logoutUrl: z.string().nullable(),
  /** Only with a session; the sign-out form needs it. */
  csrfToken: z.string().nullable(),
  loginUrl: z.string(),
  /** The URL that failed ('' reloads the current page). */
  currentUrl: z.string(),
  /** The failed URL with a cache-busting `retry` query. */
  retryUrl: z.string(),
});

export type ErrorPageProps = z.infer<typeof errorPageSchema>;

/** A signed-out visitor: the fixture, and the props of the prerendered 5xx pages. */
export function guestErrorProps(code: ErrorCode): ErrorPageProps {
  return {
    code,
    appName: 'TheraLink',
    signedIn: false,
    homePath: null,
    logoutUrl: null,
    csrfToken: null,
    loginUrl: '/login',
    currentUrl: '',
    retryUrl: '',
  };
}
