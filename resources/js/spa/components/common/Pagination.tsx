import {
  Pagination as PaginationNav,
  PaginationContent,
  PaginationEllipsis,
  PaginationItem,
} from '@/components/ui/pagination';
import { Button } from '@/components/ui/button';
import { Select } from '@/components/common/Select';
import { formatCount } from '@/lib/admin/format';
import { ChevronLeftIcon, ChevronRightIcon } from './icons';
import { formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';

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
  /**
   * `center` stacks the summary over the page buttons, both centred, with the record pages' summary type
   * (Filament x-ui.pagination-numbered). Default `between` (unchanged).
   */
  align?: 'between' | 'center';
};

type FooterProps = {
  variant: 'footer';
  /** Leave out when the server sends no total; the pager then shows only the page number. */
  total?: number;
  perPage: number;
  currentPage: number;
  hasMore: boolean;
  hasPrev: boolean;
  onNext: () => void;
  onPrev: () => void;
  label?: string;
  busy?: boolean;
  /**
   * `filament`: the shared cursor footer of the physio panel: visible "← Prev" / "Next →" (`prevLabel`, `nextLabel`), 34px buttons
   * (44px below 1024px), and on phones the summary on top with the two buttons stacked under it. `admin`: "Showing 1 to 10 of 18", a rows-per-page
   * control (from 640px), and labelled Previous / Next buttons, 44px below 1024px, on one row at every width. Default `default` (unchanged).
   */
  look?: 'default' | 'filament' | 'admin';
  prevLabel?: string;
  nextLabel?: string;
  /** `look="admin"`: the rows-per-page choices, with `onPerPage`. Leave out for no control. */
  perPageOptions?: number[];
  onPerPage?: (perPage: number) => void;
  /**
   * `look="admin"`: keep the pager (summary and rows per page) on a single page of results, so the rows-per-page control stays
   * reachable. It is still hidden when there are no rows. Default false (unchanged: hidden on one page).
   */
  alwaysShow?: boolean;
};

export type PaginationProps = NumberedProps | FooterProps;

/** Page control. `numbered` is the page list. `footer` is the previous / next summary. */
export function Pagination(props: PaginationProps) {
  if (props.variant === 'footer') {
    return <FooterPager {...props} />;
  }

  return <NumberedPager {...props} />;
}

/** Previous / next as small outline buttons (the label hides on phones, the icon stays), calling back instead of linking. */
function StepButton({ direction, disabled, onClick, text }: { direction: 'previous' | 'next'; disabled: boolean; onClick: () => void; text?: string }) {
  const { t } = useT();
  const previous = direction === 'previous';

  if (text !== undefined) {
    return (
      <Button
        variant="outline"
        size="sm"
        type="button"
        className="h-auto min-h-[2.1rem] px-3.5 max-lg:min-h-11 max-sm:min-w-30"
        aria-label={previous ? t('kit.pagination.go_previous') : t('kit.pagination.go_next')}
        disabled={disabled}
        onClick={onClick}
      >
        {text}
      </Button>
    );
  }

  return (
    <Button
      variant="outline"
      size="sm"
      type="button"
      className="gap-1"
      aria-label={previous ? t('kit.pagination.go_previous') : t('kit.pagination.go_next')}
      disabled={disabled}
      onClick={onClick}
    >
      {previous ? <ChevronLeftIcon aria-hidden="true" className="rtl:rotate-180" /> : null}
      <span className="hidden sm:block">{previous ? t('kit.pagination.previous') : t('kit.pagination.next')}</span>
      {previous ? null : <ChevronRightIcon aria-hidden="true" className="rtl:rotate-180" />}
    </Button>
  );
}

function Summary({ from, to, total, label, strong = 'text-foreground' }: { from: number; to: number; total: number; label: string; strong?: string }) {
  return (
    <>{t('kit.app.common_pagination.showing')}<strong className={strong}>{`${formatNumber(from)}–${formatNumber(to)}`}</strong>{t('kit.app.common_pagination.of')}{' '}
      <strong className={strong}>{formatNumber(total)}</strong> {label}
    </>
  );
}

const NAV_CLASS = {
  between: { summary: 'flex-wrap items-center justify-between gap-3', plain: 'flex-wrap items-center justify-center gap-3' },
  center: { summary: 'flex-col items-center gap-[0.85rem]', plain: 'flex-col items-center gap-[0.85rem]' },
} as const;

const SUMMARY_CLASS = {
  between: 'text-sm text-muted-foreground',
  center: 'm-0 text-center text-[0.82rem] leading-[1.45] text-muted-foreground',
} as const;

const STRONG_CLASS = { between: 'text-foreground', center: 'font-semibold text-foreground' } as const;

/** The summary when the server sends no total: only the page and how many there are. */
function PageOf({ current, last }: { current: number; last: number }) {
  return <>{t('kit.app.common_pagination.page')}<strong className="text-foreground">{formatNumber(current)}</strong>{t('kit.app.common_pagination.of_2')}<strong className="text-foreground">{formatNumber(last)}</strong></>;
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

function FooterPager({ total: knownTotal, perPage, currentPage, hasMore, hasPrev, onNext, onPrev, label = 'records', busy = false, look = 'default', prevLabel, nextLabel, perPageOptions, onPerPage, alwaysShow = false }: FooterProps) {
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
