import { spaConfig, type Panel } from '../spaConfig';

/** The panel a path belongs to. Null for auth, booking, and public pages. */
export function panelOf(pathname: string): Panel | null {
  if (pathname === '/admin-dashboard' || pathname.startsWith('/admin-dashboard/')) return 'admin';
  if (pathname === '/physio-dashboard' || pathname.startsWith('/physio-dashboard/')) return 'physio';
  if (pathname === '/patient-dashboard' || pathname.startsWith('/patient-dashboard/')) return 'patient';

  return null;
}

/**
 * Each panel is its own document, with only that panel's stylesheets.
 * A client-side route change into another panel, or out to auth/booking/public,
 * loads that URL from scratch so the previous sheet does not stay behind.
 */
export function reloadIfDocumentHostChanged(pathname: string, search: string, hash: string): void {
  const served = spaConfig().panel;
  const next = panelOf(pathname);
  const servedIsPanel = served === 'admin' || served === 'physio' || served === 'patient';

  if (servedIsPanel && next !== served) {
    window.location.replace(pathname + search + hash);
  } else if (!servedIsPanel && next !== null) {
    window.location.replace(pathname + search + hash);
  }
}
