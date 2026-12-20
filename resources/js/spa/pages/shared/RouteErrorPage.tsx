import { isRouteErrorResponse, useRouteError } from 'react-router-dom';
import { ErrorState } from '@/components/common/ErrorState';
import { spaConfig } from '@/lib/spaConfig';

/** Panel documents are signed-in only, so their home is the panel root; other hosts get no home link. */
function panelHome(): string | undefined {
  const { panel, basename } = spaConfig();

  return panel === null ? undefined : `${basename}/${panel}-dashboard`;
}

/**
 * Route errorElement: a page that threw while rendering, or a lazy page that failed to load
 * after the stale-chunk reload (router.tsx) already ran. Inside a shell the sidebar stays usable.
 */
export function RouteErrorPage({ fullPage = false }: { fullPage?: boolean }) {
  const error = useRouteError();

  if (isRouteErrorResponse(error) && error.status === 404) {
    return <NotFoundPage fullPage={fullPage} />;
  }

  return <ErrorState kind="crash" onRetry={() => window.location.reload()} homeHref={panelHome()} fullPage={fullPage} />;
}

/** Catch-all route: a URL under a known host with no page. */
export function NotFoundPage({ fullPage = false }: { fullPage?: boolean }) {
  return <ErrorState kind="not_found" homeHref={panelHome()} fullPage={fullPage} />;
}
