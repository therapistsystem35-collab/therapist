import { z } from 'zod';
import { iconSchema } from '@site/marketing/schema';

/**
 * Props of the 404 page (errors.404), built by App\Http\Errors\ErrorPageResponder from App\Core\ErrorPages\NotFoundPageContext
 * and config/not_found_page.php. It has its own schema: unlike the other error pages it has no logout form, retry link or login.
 */
export const notFoundPageSchema = z.object({
  code: z.literal('404'),
  appName: z.string().min(1),
  /** A signed-out visitor: "Back to home" and no "Go back" button. */
  isGuest: z.boolean(),
  /** The signed-in user's dashboard, or the public home for a guest. */
  homeUrl: z.string().min(1),
  /** Absolute versioned favicon links (MarketingSeo::icons); the prerendered page has no Laravel, so it omits them and gets relative ones. */
  icons: z.array(iconSchema).optional(),
  stretchSeconds: z.number().int().min(5).max(120),
  game: z.object({
    displacedCount: z.number().int().min(1).max(8),
    snapDistance: z.number().int().min(1),
    keyStep: z.number().int().min(1),
    idleHintSeconds: z.number().int().min(1),
  }),
});

export type NotFoundPageProps = z.infer<typeof notFoundPageSchema>;

/**
 * A signed-out visitor, the config defaults (config/not_found_page.php): the fixture, and the props of the
 * page prerendered at build (public/build/errors/404.html), which has no Laravel to ask, so its home link is `/`.
 */
export function guestNotFoundProps(): NotFoundPageProps {
  return {
    code: '404',
    appName: 'TheraLink',
    isGuest: true,
    homeUrl: '/',
    stretchSeconds: 20,
    game: { displacedCount: 6, snapDistance: 9, keyStep: 4, idleHintSeconds: 4 },
  };
}
