import { Fragment } from 'react';
import {
  Breadcrumb as BreadcrumbNav,
  BreadcrumbEllipsis,
  BreadcrumbItem as BreadcrumbEntry,
  BreadcrumbLink,
  BreadcrumbList,
  BreadcrumbPage,
  BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import { cn } from '@/lib/cn';
import { PanelLink } from '@/lib/navigation/PanelLink';

export interface BreadcrumbItem {
  label: string;
  url?: string | null;
}

type VisibleCrumb = { kind: 'crumb'; item: BreadcrumbItem } | { kind: 'ellipsis' };

const CRUMB_MAX = 'max-w-[8rem] sm:max-w-[10rem] md:max-w-[12rem] lg:max-w-[16rem]';

function visibleCrumbs(items: BreadcrumbItem[], maxVisible: number | undefined): VisibleCrumb[] {
  const crumbs: VisibleCrumb[] = items.map((item) => ({ kind: 'crumb', item }));
  if (maxVisible === undefined || maxVisible < 3 || crumbs.length <= maxVisible) {
    return crumbs;
  }

  return [crumbs[0], { kind: 'ellipsis' }, ...crumbs.slice(-(maxVisible - 2))];
}

/**
 * Breadcrumb trail. An item without a url is the current page.
 * `maxVisible` collapses the middle into an ellipsis, `currentOnlyBelowMd` shows only the
 * current crumb on phones, and `truncate` caps each label's width (full label in `title`).
 */
export function Breadcrumb({
  items,
  truncate = false,
  maxVisible,
  currentOnlyBelowMd = false,
}: {
  items: BreadcrumbItem[];
  truncate?: boolean;
  maxVisible?: number;
  currentOnlyBelowMd?: boolean;
}) {
  const visible = visibleCrumbs(items, maxVisible);
  const ancestorClass = currentOnlyBelowMd ? 'hidden md:inline-flex' : undefined;

  return (
    <BreadcrumbNav className={truncate ? 'min-w-0 overflow-hidden' : undefined}>
      <BreadcrumbList className={truncate ? 'min-w-0 flex-nowrap overflow-hidden' : undefined}>
        {visible.map((entry, index) => {
          const isLast = index === visible.length - 1;
          const key = entry.kind === 'ellipsis' ? `ellipsis-${index}` : `${index}-${entry.item.label}`;

          return (
            <Fragment key={key}>
              {index > 0 && <BreadcrumbSeparator className={ancestorClass} />}
              {entry.kind === 'ellipsis' ? (
                <BreadcrumbEntry className={ancestorClass}>
                  <BreadcrumbEllipsis className="size-4" />
                </BreadcrumbEntry>
              ) : (
                <BreadcrumbEntry className={cn(!isLast && ancestorClass, truncate && `min-w-0 ${CRUMB_MAX}`)}>
                  {entry.item.url ? (
                    <BreadcrumbLink asChild className={truncate ? 'block truncate' : undefined}>
                      <PanelLink to={entry.item.url} title={truncate ? entry.item.label : undefined}>
                        {entry.item.label}
                      </PanelLink>
                    </BreadcrumbLink>
                  ) : (
                    <BreadcrumbPage className={truncate ? 'block truncate' : undefined} title={truncate ? entry.item.label : undefined}>
                      {entry.item.label}
                    </BreadcrumbPage>
                  )}
                </BreadcrumbEntry>
              )}
            </Fragment>
          );
        })}
      </BreadcrumbList>
    </BreadcrumbNav>
  );
}
