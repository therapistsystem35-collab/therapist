import { ChevronLeftIcon, ChevronRightIcon } from '@heroicons/react/24/outline';
import { cn } from '../../lib/cn';
import { formatNumber } from '../../lib/format';

/**
 * PaginationNumbered — React port of resources/views/components/ui/pagination-numbered.blade.php.
 *
 *   nav.tl-pagination.tl-pagination--numbered aria-label=Pagination
 *     [showSummary] p.tl-pagination__summary  "No {label} found" | "Showing <strong>a–b</strong> of <strong>n</strong> {label}"
 *     [lastPage > 1] div.tl-pagination__controls > button.tl-pagination__page-btn(--arrow|--active) …
 *
 * Visible window identical to the Blade (centred on the current page, `maxVisible` buttons).
 */
export interface PaginationNumberedProps {
  total: number;
  perPage: number;
  currentPage: number;
  lastPage: number;
  onPage: (page: number) => void;
  label?: string;
  maxVisible?: number;
  showSummary?: boolean;
  /** Blade `wire:loading.attr="disabled"`. */
  busy?: boolean;
  className?: string;
}

export function visiblePageWindow(currentPage: number, lastPage: number, maxVisible: number): number[] {
  if (lastPage <= 1) {
    return [];
  }
  if (lastPage <= maxVisible) {
    return Array.from({ length: lastPage }, (_, i) => i + 1);
  }
  let start = Math.max(1, currentPage - Math.floor(maxVisible / 2));
  const end = Math.min(lastPage, start + maxVisible - 1);
  start = Math.max(1, end - maxVisible + 1);
  return Array.from({ length: end - start + 1 }, (_, i) => start + i);
}

export function PaginationNumbered({
  total,
  perPage,
  currentPage,
  lastPage,
  onPage,
  label = 'records',
  maxVisible = 7,
  showSummary = true,
  busy = false,
  className,
}: PaginationNumberedProps) {
  const last = Math.max(1, Math.trunc(lastPage));
  const current = Math.max(1, Math.min(Math.trunc(currentPage), last));
  const from = total === 0 ? 0 : (current - 1) * perPage + 1;
  const to = Math.min(current * perPage, total);
  const pages = visiblePageWindow(current, last, maxVisible);

  return (
    <nav className={cn('tl-pagination tl-pagination--numbered', className)} aria-label="Pagination">
      {showSummary && (
        <p className="tl-pagination__summary">
          {total === 0 ? (
            `No ${label} found`
          ) : (
            <>
              Showing <strong>{`${formatNumber(from)}–${formatNumber(to)}`}</strong> of <strong>{formatNumber(total)}</strong> {label}
            </>
          )}
        </p>
      )}

      {last > 1 && (
        <div className="tl-pagination__controls" role="navigation" aria-label="Page navigation">
          <button
            type="button"
            className="tl-pagination__page-btn tl-pagination__page-btn--arrow"
            aria-label="Previous page"
            onClick={() => onPage(Math.max(1, current - 1))}
            disabled={busy || current <= 1}
          >
            <ChevronLeftIcon className="tl-pagination__page-icon" />
          </button>

          {pages.map((page) => (
            <button
              key={page}
              type="button"
              className={cn('tl-pagination__page-btn', page === current && 'tl-pagination__page-btn--active')}
              onClick={() => onPage(page)}
              disabled={busy}
              aria-current={page === current ? 'page' : undefined}
            >
              {page}
            </button>
          ))}

          <button
            type="button"
            className="tl-pagination__page-btn tl-pagination__page-btn--arrow"
            aria-label="Next page"
            onClick={() => onPage(Math.min(last, current + 1))}
            disabled={busy || current >= last}
          >
            <ChevronRightIcon className="tl-pagination__page-icon" />
          </button>
        </div>
      )}
    </nav>
  );
}
