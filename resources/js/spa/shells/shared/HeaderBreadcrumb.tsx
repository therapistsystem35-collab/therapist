import type { ReactNode } from 'react';
import { cn } from '../../lib/cn';
import type { Breadcrumb } from '../../lib/shell/pageMeta';
import { ShellLink } from './ShellLink';

/**
 * Shell header breadcrumb (laralcn breadcrumb/* components as used in each shell-open).
 * All crumbs but the last get `collapsibleClass` (hidden on mobile by the panel CSS / `hidden md:block`).
 */
export function HeaderBreadcrumb({
  crumbs,
  className,
  collapsibleClass,
  separatorClass,
  relabel = (label) => label,
}: {
  crumbs: Breadcrumb[];
  className?: string;
  collapsibleClass: string;
  separatorClass: string;
  relabel?: (label: string) => string;
}) {
  return (
    <nav aria-label="breadcrumb" className={className}>
      <ol className="flex flex-wrap items-center gap-1.5 break-words text-sm text-muted-foreground sm:gap-2.5">
        {crumbs.map((crumb, index) => (
          <CrumbFragment key={`${index}-${crumb.label}`}>
            {index > 0 && (
              <li role="presentation" aria-hidden="true" className={cn('[&>svg]:size-3.5', separatorClass)}>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <path d="m9 18 6-6-6-6" />
                </svg>
              </li>
            )}
            <li className={cn('inline-flex items-center gap-1.5', index < crumbs.length - 1 && collapsibleClass)}>
              {crumb.url ? (
                <ShellLink href={crumb.url} className="transition-colors hover:text-foreground">
                  {relabel(crumb.label)}
                </ShellLink>
              ) : (
                <span role="link" aria-disabled="true" aria-current="page" className="font-normal text-foreground">
                  {relabel(crumb.label)}
                </span>
              )}
            </li>
          </CrumbFragment>
        ))}
      </ol>
    </nav>
  );
}

function CrumbFragment({ children }: { children: ReactNode }) {
  return <>{children}</>;
}
