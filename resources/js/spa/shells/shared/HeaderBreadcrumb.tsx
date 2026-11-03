import type { ReactNode } from 'react';
import type { Breadcrumb } from '../../lib/shell/pageMeta';
import { ShellLink } from './ShellLink';

const MAX_VISIBLE = 4;
const CRUMB_MAX = 'max-w-[8rem] sm:max-w-[10rem] md:max-w-[12rem] lg:max-w-[16rem]';

/**
 * Shell header breadcrumb only (pages must not render a second trail in the body).
 * - Mobile: ancestors hidden; current crumb only.
 * - Desktop: long trails collapse the middle to an ellipsis.
 * - Every label truncates with a title tooltip.
 */
export function HeaderBreadcrumb({ crumbs, relabel = (label) => label }: { crumbs: Breadcrumb[]; relabel?: (label: string) => string }) {
  if (crumbs.length === 0) {
    return null;
  }

  const visible = collapseCrumbs(crumbs);

  return (
    <nav aria-label="breadcrumb" className="min-w-0 flex-1 overflow-hidden">
      <ol className="flex min-w-0 items-center gap-1.5 overflow-hidden text-control text-muted-foreground">
        {visible.map((crumb, index) => {
          const ancestor = index < visible.length - 1;
          const key = crumb.kind === 'ellipsis' ? `ellipsis-${index}` : `${index}-${crumb.label}`;

          return (
            <CrumbFragment key={key}>
              {index > 0 && (
                <li role="presentation" aria-hidden="true" className={ancestor ? 'hidden shrink-0 md:inline-flex' : 'inline-flex shrink-0'}>
                  <Chevron />
                </li>
              )}
              {crumb.kind === 'ellipsis' ? (
                <li className="hidden shrink-0 md:inline-flex" aria-hidden="true">
                  <span className="px-0.5 text-muted-foreground">…</span>
                </li>
              ) : (
                <li className={`min-w-0 ${ancestor ? `hidden md:inline-flex ${CRUMB_MAX}` : `inline-flex min-w-0 ${CRUMB_MAX}`}`}>
                  {crumb.url ? (
                    <ShellLink href={crumb.url} className="block truncate hover:text-foreground" title={relabel(crumb.label)}>
                      {relabel(crumb.label)}
                    </ShellLink>
                  ) : (
                    <span role="link" aria-disabled="true" aria-current="page" className="block truncate font-medium text-foreground" title={relabel(crumb.label)}>
                      {relabel(crumb.label)}
                    </span>
                  )}
                </li>
              )}
            </CrumbFragment>
          );
        })}
      </ol>
    </nav>
  );
}

type VisibleCrumb =
  | { kind: 'crumb'; label: string; url: string | null }
  | { kind: 'ellipsis' };

function collapseCrumbs(crumbs: Breadcrumb[]): VisibleCrumb[] {
  const mapped: VisibleCrumb[] = crumbs.map((crumb) => ({ kind: 'crumb', label: crumb.label, url: crumb.url }));
  if (mapped.length <= MAX_VISIBLE) {
    return mapped;
  }

  return [mapped[0], { kind: 'ellipsis' }, ...mapped.slice(-(MAX_VISIBLE - 2))];
}

function Chevron() {
  return (
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" className="size-3.5" aria-hidden="true">
      <path d="m9 18 6-6-6-6" />
    </svg>
  );
}

function CrumbFragment({ children }: { children: ReactNode }) {
  return <>{children}</>;
}
