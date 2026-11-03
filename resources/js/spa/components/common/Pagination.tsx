import { ChevronLeftIcon, ChevronRightIcon } from './icons';
import { formatNumber } from '@/lib/format';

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

type NumberedProps = {
  variant?: 'numbered';
  page?: number;
  currentPage?: number;
  lastPage: number;
  onPage: (page: number) => void;
  total?: number;
  perPage?: number;
  label?: string;
  maxVisible?: number;
  showSummary?: boolean;
  busy?: boolean;
};

type FooterProps = {
  variant: 'footer';
  total: number;
  perPage: number;
  currentPage: number;
  hasMore: boolean;
  hasPrev: boolean;
  onNext: () => void;
  onPrev: () => void;
  label?: string;
  busy?: boolean;
};

export type PaginationProps = NumberedProps | FooterProps;

const pageButton = 'inline-flex h-8 min-w-8 items-center justify-center rounded-control border border-border bg-surface px-2 text-control text-foreground disabled:opacity-50';
const pageButtonActive = 'border-primary bg-primary text-primary-foreground';

/** Page control. `numbered` is the page list. `footer` is the previous / next summary. */
export function Pagination(props: PaginationProps) {
  if (props.variant === 'footer') {
    return <FooterPager {...props} />;
  }

  return <NumberedPager {...props} />;
}

function NumberedPager({
  page,
  currentPage,
  lastPage,
  onPage,
  total,
  perPage = 1,
  label = 'records',
  maxVisible = 7,
  showSummary,
  variant,
  busy = false,
}: NumberedProps) {
  const last = Math.max(1, Math.trunc(lastPage));
  const current = Math.max(1, Math.min(Math.trunc(currentPage ?? page ?? 1), last));
  const count = total ?? last;
  const from = count === 0 ? 0 : (current - 1) * perPage + 1;
  const to = Math.min(current * perPage, count);
  const pages = visiblePageWindow(current, last, maxVisible);
  const summary = showSummary ?? variant === 'numbered';

  return (
    <nav className="flex flex-wrap items-center justify-between gap-3" aria-label="Pagination">
      {summary && (
        <p className="text-control text-muted-foreground">
          {count === 0 ? (
            `No ${label} found`
          ) : (
            <>
              Showing <strong className="text-foreground">{`${formatNumber(from)}–${formatNumber(to)}`}</strong> of{' '}
              <strong className="text-foreground">{formatNumber(count)}</strong> {label}
            </>
          )}
        </p>
      )}

      {last > 1 && (
        <div className="flex items-center gap-1" role="navigation" aria-label="Page navigation">
          <button type="button" className={pageButton} aria-label="Previous page" onClick={() => onPage(Math.max(1, current - 1))} disabled={busy || current <= 1}>
            <ChevronLeftIcon className="size-4" />
          </button>
          {pages.map((pageNumber) => (
            <button
              key={pageNumber}
              type="button"
              className={`${pageButton} ${pageNumber === current ? pageButtonActive : ''}`}
              onClick={() => onPage(pageNumber)}
              disabled={busy}
              aria-current={pageNumber === current ? 'page' : undefined}
            >
              {pageNumber}
            </button>
          ))}
          <button type="button" className={pageButton} aria-label="Next page" onClick={() => onPage(Math.min(last, current + 1))} disabled={busy || current >= last}>
            <ChevronRightIcon className="size-4" />
          </button>
        </div>
      )}
    </nav>
  );
}

function FooterPager({ total, perPage, currentPage, hasMore, hasPrev, onNext, onPrev, label = 'records', busy = false }: FooterProps) {
  const from = total === 0 ? 0 : (currentPage - 1) * perPage + 1;
  const to = Math.min(currentPage * perPage, total);
  const pages = perPage > 0 && total > 0 ? Math.ceil(total / perPage) : 1;
  const needsPagination = pages > 1 || hasMore || hasPrev;

  if (!needsPagination) {
    return null;
  }

  return (
    <nav className="flex flex-wrap items-center justify-between gap-3" aria-label="Pagination">
      <button type="button" className={pageButton} onClick={hasPrev ? onPrev : undefined} disabled={!hasPrev || busy}>
        ← Prev
      </button>
      <p className="text-control text-muted-foreground">
        Showing <strong className="text-foreground">{`${formatNumber(from)}–${formatNumber(to)}`}</strong> of{' '}
        <strong className="text-foreground">{formatNumber(total)}</strong> {label}
        <span aria-hidden="true"> · </span>
        Page <strong className="text-foreground">{currentPage}</strong> of <strong className="text-foreground">{pages}</strong>
      </p>
      <button type="button" className={pageButton} onClick={hasMore ? onNext : undefined} disabled={!hasMore || busy}>
        Next →
      </button>
    </nav>
  );
}
