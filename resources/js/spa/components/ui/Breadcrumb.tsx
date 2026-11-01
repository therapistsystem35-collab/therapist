import { Link } from 'react-router-dom';
import { cn } from '../../lib/cn';

/**
 * Breadcrumb — React port of resources/views/components/ui/breadcrumb.blade.php (in-page breadcrumb,
 * not the shell's laralcn breadcrumb). Items without `url` are the current page.
 *
 *   nav.tl-breadcrumb aria-label=Breadcrumb > ol.tl-breadcrumb__list[.tl-breadcrumb__list--truncate]
 *     li.tl-breadcrumb__item > a.tl-breadcrumb__link | span.tl-breadcrumb__current[aria-current=page][title]
 *
 * Links are client-side (react-router <Link>) — the Blade used wire:navigate.
 */
export interface BreadcrumbItem {
  label: string;
  url?: string | null;
}

export function Breadcrumb({ items, truncate = false, className }: { items: BreadcrumbItem[]; truncate?: boolean; className?: string }) {
  return (
    <nav className={cn('tl-breadcrumb', className)} aria-label="Breadcrumb">
      <ol className={cn('tl-breadcrumb__list', truncate && 'tl-breadcrumb__list--truncate')}>
        {items.map((item, index) => {
          const isCurrent = item.url === undefined || item.url === null || item.url === '';
          return (
            <li key={`${index}-${item.label}`} className="tl-breadcrumb__item">
              {isCurrent ? (
                <span className="tl-breadcrumb__current" aria-current="page" title={item.label}>
                  {item.label}
                </span>
              ) : (
                <Link className="tl-breadcrumb__link" to={item.url as string}>
                  {item.label}
                </Link>
              )}
            </li>
          );
        })}
      </ol>
    </nav>
  );
}
