import type { ReactNode } from 'react';
import type { Breadcrumb } from '../../lib/shell/pageMeta';
import { ShellLink } from './ShellLink';

/** Shell header breadcrumb. Ancestor crumbs are hidden below the `md` breakpoint. */
export function HeaderBreadcrumb({ crumbs, relabel = (label) => label }: { crumbs: Breadcrumb[]; relabel?: (label: string) => string }) {
  return (
    <nav aria-label="breadcrumb" className="min-w-0">
      <ol className="flex flex-wrap items-center gap-1.5 text-control text-muted">
        {crumbs.map((crumb, index) => {
          const ancestor = index < crumbs.length - 1;
          return (
            <CrumbFragment key={`${index}-${crumb.label}`}>
              {index > 0 && (
                <li role="presentation" aria-hidden="true" className={ancestor ? 'hidden md:inline-flex' : 'inline-flex'}>
                  <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" className="size-3.5" aria-hidden="true">
                    <path d="m9 18 6-6-6-6" />
                  </svg>
                </li>
              )}
              <li className={ancestor ? 'hidden items-center md:inline-flex' : 'inline-flex items-center'}>
                {crumb.url ? (
                  <ShellLink href={crumb.url} className="truncate hover:text-foreground">
                    {relabel(crumb.label)}
                  </ShellLink>
                ) : (
                  <span role="link" aria-disabled="true" aria-current="page" className="truncate text-foreground">
                    {relabel(crumb.label)}
                  </span>
                )}
              </li>
            </CrumbFragment>
          );
        })}
      </ol>
    </nav>
  );
}

function CrumbFragment({ children }: { children: ReactNode }) {
  return <>{children}</>;
}
