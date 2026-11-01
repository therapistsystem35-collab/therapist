import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { isMigrated } from '../../lib/shell/paths';

/**
 * Link to a Filament path (/physio-dashboard/…): a client-side React Router link when that page is migrated
 * (it then resolves under the /next basename), otherwise a normal link to today's Filament page — so the
 * shell's navigation always works during the migration (plan §1.5).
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
