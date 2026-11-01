/**
 * Links between panel pages during the migration (plan Phase 1.5).
 *
 * Paths are always written as today's Filament paths ('/physio-dashboard/patients?x=1').
 * - Migrated (lib/navigation/migratedPages.ts) → client-side <Link>; the router adds the basename
 *   ('/next' in preview, '' after cutover).
 * - Not migrated yet → plain <a href> to the Filament page (full load, leaves the SPA).
 */
import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { Link, matchPath } from 'react-router-dom';
import { MIGRATED_PAGES } from './migratedPages';
import { spaConfig } from '../spaConfig';

function pathnameOf(path: string): string {
  return path.split(/[?#]/, 1)[0] || '/';
}

/** Whether React serves this Filament path. */
export function isMigrated(path: string): boolean {
  const pathname = pathnameOf(path);

  return MIGRATED_PAGES.some((pattern) => matchPath({ path: pattern, end: true }, pathname) !== null);
}

/**
 * Full browser URL for a Filament path: inside the SPA (with basename) when migrated, else the old page.
 * Use for window.location / plain anchors; inside JSX prefer <PanelLink>.
 */
export function panelHref(path: string): string {
  return isMigrated(path) ? `${spaConfig().basename}${path}` : path;
}

type PanelLinkProps = Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'href'> & {
  /** Today's Filament path, e.g. '/physio-dashboard/patients'. */
  to: string;
  children?: ReactNode;
};

export function PanelLink({ to, children, ...rest }: PanelLinkProps) {
  if (isMigrated(to)) {
    return (
      <Link to={to} {...rest}>
        {children}
      </Link>
    );
  }

  return (
    <a href={to} {...rest}>
      {children}
    </a>
  );
}
