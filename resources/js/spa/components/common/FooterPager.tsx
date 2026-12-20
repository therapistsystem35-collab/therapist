import { Pagination as PaginationNav, PaginationContent, PaginationItem,  } from '@/components/ui/pagination';
import { Button } from '@/components/ui/button';
import { Select } from '@/components/common/Select';
import { formatCount } from '@/lib/admin/format';
import { ChevronLeftIcon, ChevronRightIcon } from './icons';
import { formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import { StepButton, Summary } from './PaginationParts';
import type { FooterProps } from './paginationTypes';

export function FooterPager({ total: knownTotal, perPage, currentPage, hasMore, hasPrev, onNext, onPrev, label = 'records', busy = false, look = 'default', prevLabel, nextLabel, perPageOptions, onPerPage, alwaysShow = false }: FooterProps) {
  const filament = look === 'filament';
  const total = knownTotal ?? 0;
  const from = total === 0 ? 0 : (currentPage - 1) * perPage + 1;
  const to = Math.min(currentPage * perPage, total);
  const pages = perPage > 0 && total > 0 ? Math.ceil(total / perPage) : 1;
  const needsPagination = pages > 1 || hasMore || hasPrev;
  const known = knownTotal !== undefined;

  const keepVisible = alwaysShow && look === 'admin' && (!known || total > 0);

  if (!needsPagination && !keepVisible) {
    return null;
  }

  if (look === 'admin') {
    return <AdminFooter total={known ? total : undefined} from={from} to={to} currentPage={currentPage} hasMore={hasMore} hasPrev={hasPrev} onNext={onNext} onPrev={onPrev} busy={busy} perPage={perPage} perPageOptions={perPageOptions} onPerPage={onPerPage} />;
  }

  return (
    <PaginationNav>
      <PaginationContent className={filament ? 'w-full flex-wrap justify-center gap-x-4 gap-y-3 max-sm:flex-col max-sm:items-center' : 'w-full flex-wrap justify-between gap-3'}>
        <PaginationItem>
          <StepButton direction="previous" disabled={!hasPrev || busy} onClick={onPrev} text={filament ? prevLabel : undefined} />
        </PaginationItem>
        <PaginationItem className={filament ? 'max-sm:order-first max-sm:w-full max-sm:text-center' : undefined}>
          <p className="text-sm text-muted-foreground">
            {known ? (
              <>
                <Summary from={from} to={to} total={total} label={label} />
                <span aria-hidden="true"> · </span>{t('kit.app.common_pagination.page')}<strong className="text-foreground">{formatNumber(currentPage)}</strong>{t('kit.app.common_pagination.of_2')}<strong className="text-foreground">{formatNumber(pages)}</strong>
              </>
            ) : (
              <>{t('kit.app.common_pagination.page')}<strong className="text-foreground">{formatNumber(currentPage)}</strong></>
            )}
          </p>
        </PaginationItem>
        <PaginationItem>
          <StepButton direction="next" disabled={!hasMore || busy} onClick={onNext} text={filament ? nextLabel : undefined} />
        </PaginationItem>
      </PaginationContent>
    </PaginationNav>
  );
}

/** The admin footer pager: summary at the start, rows per page, then labelled Previous / Next (44px below 1024px). One row. */
function AdminFooter({ total, from, to, currentPage, hasMore, hasPrev, onNext, onPrev, busy, perPage, perPageOptions, onPerPage }: { total: number | undefined; from: number; to: number; currentPage: number; hasMore: boolean; hasPrev: boolean; onNext: () => void; onPrev: () => void; busy: boolean; perPage: number; perPageOptions?: number[]; onPerPage?: (perPage: number) => void }) {
  const { t } = useT();
  const step = 'max-lg:h-11 max-lg:min-w-20';

  return (
    <PaginationNav>
      <PaginationContent className="w-full flex-nowrap items-center justify-between gap-2 sm:gap-3">
        <PaginationItem className="min-w-0 flex-1">
          <p className="truncate text-sm text-muted-foreground" aria-live="polite">
            {total === undefined ? t('admin.ui.pagination.page', { page: formatCount(currentPage) }) : t('admin.ui.pagination.showing', { from: formatCount(from), to: formatCount(to), total: formatCount(total) })}
          </p>
        </PaginationItem>
        {perPageOptions !== undefined && perPageOptions.length > 0 && onPerPage !== undefined ? (
          <PaginationItem className="max-sm:hidden">
            <label className="inline-flex items-center gap-2 text-sm text-muted-foreground">
              {t('admin.ui.pagination.rows_per_page')}
              <Select value={String(perPage)} disabled={busy} onChange={(event) => onPerPage(Number(event.target.value))}>
                {perPageOptions.map((option) => (
                  <option key={option} value={option}>{option}</option>
                ))}
              </Select>
            </label>
          </PaginationItem>
        ) : null}
        <PaginationItem>
          <Button variant="outline" size="sm" type="button" className={step} disabled={!hasPrev || busy} onClick={onPrev}>
            <ChevronLeftIcon aria-hidden="true" className="rtl:rotate-180" />
            {t('admin.ui.pagination.previous')}
          </Button>
        </PaginationItem>
        <PaginationItem>
          <Button variant="outline" size="sm" type="button" className={step} disabled={!hasMore || busy} onClick={onNext}>
            {t('admin.ui.pagination.next')}
            <ChevronRightIcon aria-hidden="true" className="rtl:rotate-180" />
          </Button>
        </PaginationItem>
      </PaginationContent>
    </PaginationNav>
  );
}
