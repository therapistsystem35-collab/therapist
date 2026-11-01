/**
 * Links inside a panel.
 *
 * A path under the current panel's dashboard is a client-side route. The router is the list of
 * pages. Downloads, reports, and anything outside the three panels stay a normal browser load.
 */
import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { panelOf } from './documentHost';
import { spaConfig } from '../spaConfig';

function pathnameOf(path: string): string {
  return path.split(/[?#]/, 1)[0] || '/';
}

/** A GET that must hit Laravel (PDF, export file), not the React router. */
function isServerDocument(pathname: string): boolean {
  return /\/(exports|view|physio-exports|therapist-exports)(\/|$)/.test(pathname);
}

/** Whether this path stays inside the React document. */
export function isMigrated(path: string): boolean {
  const pathname = pathnameOf(path);

  return panelOf(pathname) !== null && !isServerDocument(pathname);
}

/**
 * Browser URL for a panel path. Client routes include the basename the host set
 * (empty on the live panels).
 */
export function panelHref(path: string): string {
  return isMigrated(path) ? `${spaConfig().basename}${path}` : path;
}

type PanelLinkProps = Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'href'> & {
  /** Panel path, e.g. '/physio-dashboard/patients'. */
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
