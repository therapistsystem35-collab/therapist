import { cn } from '../../lib/cn';
import { formatNumber } from '../../lib/format';

/**
 * PaginationFooter — React port of resources/views/components/ui/pagination-footer.blade.php
 * (prev/next pager with a summary; renders nothing when everything fits on one page).
 *
 *   nav.tl-pagination aria-label=Pagination
 *     button.tl-pagination__btn.tl-pagination__btn--prev.tl-pagination__btn--arrow "← Prev"
 *     p.tl-pagination__summary  Showing <strong>a–b</strong> of <strong>n</strong> {label} · Page <strong>x</strong> of <strong>y</strong>
 *     button.tl-pagination__btn.tl-pagination__btn--next.tl-pagination__btn--arrow "Next →"
 */
export interface PaginationFooterProps {
  total: number;
  perPage: number;
  currentPage: number;
  hasMore: boolean;
  hasPrev: boolean;
  onNext: () => void;
  onPrev: () => void;
  label?: string;
  busy?: boolean;
  className?: string;
}

export function PaginationFooter({
  total,
  perPage,
  currentPage,
  hasMore,
  hasPrev,
  onNext,
  onPrev,
  label = 'records',
  busy = false,
  className,
}: PaginationFooterProps) {
  const from = total === 0 ? 0 : (currentPage - 1) * perPage + 1;
  const to = Math.min(currentPage * perPage, total);
  const pages = perPage > 0 && total > 0 ? Math.ceil(total / perPage) : 1;
  const needsPagination = pages > 1 || hasMore || hasPrev;

  if (!needsPagination) {
    return null;
  }

  return (
    <nav className={cn('tl-pagination', className)} aria-label="Pagination">
      <button
        type="button"
        className="tl-pagination__btn tl-pagination__btn--prev tl-pagination__btn--arrow"
        onClick={hasPrev ? onPrev : undefined}
        disabled={!hasPrev || busy}
      >
        ← Prev
      </button>

      <p className="tl-pagination__summary">
        Showing <strong>{`${formatNumber(from)}–${formatNumber(to)}`}</strong> of <strong>{formatNumber(total)}</strong> {label}
        <span aria-hidden="true"> · </span>
        Page <strong>{currentPage}</strong> of <strong>{pages}</strong>
      </p>

      <button
        type="button"
        className="tl-pagination__btn tl-pagination__btn--next tl-pagination__btn--arrow"
        onClick={hasMore ? onNext : undefined}
        disabled={!hasMore || busy}
      >
        Next →
      </button>
    </nav>
  );
}
