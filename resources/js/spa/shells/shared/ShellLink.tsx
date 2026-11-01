import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { isMigrated } from '../../lib/shell/paths';

/**
 * Link to a panel path (/physio-dashboard/…). Panel pages are client-side routes.
 * Downloads, reports, and a new browser tab stay a normal link.
 */
export interface ShellLinkProps extends Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'href'> {
  href: string;
  children?: ReactNode;
}

export function ShellLink({ href, target, children, ...rest }: ShellLinkProps) {
  if (target !== '_blank' && isMigrated(href)) {
    return (
      <Link to={href} {...rest}>
        {children}
      </Link>
    );
  }
  return (
    <a href={href} target={target} {...rest}>
      {children}
    </a>
  );
}
