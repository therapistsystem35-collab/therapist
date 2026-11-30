import { Pagination as PaginationNav, PaginationContent, PaginationEllipsis, PaginationItem,  } from '@/components/ui/pagination';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n/t';
import { StepButton, Summary, NAV_CLASS, SUMMARY_CLASS, STRONG_CLASS, PageOf } from './PaginationParts';
import { visiblePageWindow } from './visiblePageWindow';
import type { NumberedProps } from './paginationTypes';

export function NumberedPager({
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
  align = 'between',
}: NumberedProps) {
  const last = Math.max(1, Math.trunc(lastPage));
  const current = Math.max(1, Math.min(Math.trunc(currentPage ?? page ?? 1), last));
  const known = total !== undefined;
  const count = total ?? last;
  const from = count === 0 ? 0 : (current - 1) * perPage + 1;
  const to = Math.min(current * perPage, count);
  const pages = visiblePageWindow(current, last, maxVisible);
  const summary = showSummary ?? variant === 'numbered';

  return (
    <PaginationNav className={summary ? NAV_CLASS[align].summary : NAV_CLASS[align].plain}>
      {summary && (
        <p className={SUMMARY_CLASS[align]}>
          {!known ? <PageOf current={current} last={last} /> : count === 0 ? t('kit.pagination.no_label_found', { label }) : <Summary from={from} to={to} total={count} label={label} strong={STRONG_CLASS[align]} />}
        </p>
      )}

      {last > 1 && (
        <PaginationContent>
          <PaginationItem>
            <StepButton direction="previous" disabled={busy || current <= 1} onClick={() => onPage(Math.max(1, current - 1))} />
          </PaginationItem>
          {pages[0] > 1 && (
            <PaginationItem>
              <PaginationEllipsis />
            </PaginationItem>
          )}
          {pages.map((pageNumber) => (
            <PaginationItem key={pageNumber}>
              <Button
                variant={pageNumber === current ? 'outline' : 'ghost'}
                size="icon-sm"
                type="button"
                onClick={() => onPage(pageNumber)}
                disabled={busy}
                aria-current={pageNumber === current ? 'page' : undefined}
              >
                {pageNumber}
              </Button>
            </PaginationItem>
          ))}
          {pages[pages.length - 1] < last && (
            <PaginationItem>
              <PaginationEllipsis />
            </PaginationItem>
          )}
          <PaginationItem>
            <StepButton direction="next" disabled={busy || current >= last} onClick={() => onPage(Math.min(last, current + 1))} />
          </PaginationItem>
        </PaginationContent>
      )}
    </PaginationNav>
  );
}
