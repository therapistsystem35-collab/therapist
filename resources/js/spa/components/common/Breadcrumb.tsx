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
 * `appearance="page"`: the trail drawn in a page body above the record header (Filament x-ui.breadcrumb,
 * shared/breadcrumb.css): 13px muted text, ancestors as semibold accent links with a 44px hit area, a "/" between
 * crumbs and a plain current crumb. With `truncate` only the current crumb is cut (22rem, 12.5rem below md).
 */
const PAGE = {
  list: 'gap-0 text-[0.8125rem] leading-[1.4] text-muted-foreground sm:gap-0',
  item: 'min-w-0 gap-0',
  separator: 'mx-[0.35rem] font-normal',
  link: 'inline-flex min-h-11 min-w-11 items-center font-semibold text-primary no-underline hover:text-primary-ink',
  current: 'font-normal text-muted-foreground',
  currentTruncate: 'inline-block max-w-[min(100%,22rem)] truncate align-bottom max-md:max-w-[min(100%,12.5rem)]',
} as const;

/**
 * Breadcrumb trail. An item without a url is the current page.
 * `maxVisible` collapses the middle into an ellipsis, `currentOnlyBelowMd` shows only the
 * current crumb on phones, and `truncate` caps each label's width (full label in `title`).
 * `appearance="page"` is the in-page record trail (see PAGE); default `trail` (unchanged).
 */
export function Breadcrumb({
  items,
  truncate = false,
  maxVisible,
  currentOnlyBelowMd = false,
  appearance = 'trail',
}: {
  items: BreadcrumbItem[];
  truncate?: boolean;
  maxVisible?: number;
  currentOnlyBelowMd?: boolean;
  appearance?: 'trail' | 'page';
}) {
  if (appearance === 'page') {
    return <PageTrail items={items} truncate={truncate} />;
  }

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

function PageTrail({ items, truncate }: { items: BreadcrumbItem[]; truncate: boolean }) {
  return (
    <BreadcrumbNav data-appearance="page" className="max-w-full min-w-0">
      <BreadcrumbList className={PAGE.list}>
        {items.map((item, index) => (
          <Fragment key={`${index}-${item.label}`}>
            {index > 0 && <BreadcrumbSeparator className={PAGE.separator}>/</BreadcrumbSeparator>}
            <BreadcrumbEntry className={PAGE.item}>
              {item.url ? (
                <BreadcrumbLink asChild className={PAGE.link}>
                  <PanelLink to={item.url}>{item.label}</PanelLink>
                </BreadcrumbLink>
              ) : (
                <BreadcrumbPage className={cn(PAGE.current, truncate && PAGE.currentTruncate)} title={item.label}>
                  {item.label}
                </BreadcrumbPage>
              )}
            </BreadcrumbEntry>
          </Fragment>
        ))}
      </BreadcrumbList>
    </BreadcrumbNav>
  );
}
