import { Fragment } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';

type Element = number[] | '...';

/**
 * Laravel's `onEachSide(1)` window (Illuminate\Pagination\UrlWindow): every page when there are fewer than 10,
 * otherwise the first and last two pages, the current page with one neighbour each side, and gaps between.
 */
export function paginationElements(current: number, last: number): Element[] {
  const range = (from: number, to: number): number[] => Array.from({ length: to - from + 1 }, (_, i) => from + i);
  const side = 1;
  const window = side + 4;

  if (last < side * 2 + 8) {
    return [range(1, last)];
  }
  if (current <= window) {
    return [range(1, window + side), '...', range(last - 1, last)];
  }
  if (current > last - window) {
    return [range(1, 2), '...', range(last - (window + side - 1), last)];
  }

  return [range(1, 2), '...', range(current - side, current + side), '...', range(last - 1, last)];
}

/**
 * Blog index pagination (P:public/blog/partials/pagination). Real links (crawlable, rel=prev/next).
 * `pageUrl(n)` comes from the server's paginator URLs.
 */
export function BlogPagination({ currentPage, lastPage, pageUrl }: { currentPage: number; lastPage: number; pageUrl: (page: number) => string }) {
  const { t } = useT();

  if (lastPage <= 1) {
    return null;
  }

  return (
    <nav className="tl-pagination" role="navigation" aria-label={t('blog.pagination_label')}>
      <ul className="tl-pagination__list">
        <li className="tl-pagination__item tl-pagination__item--prev">
          {currentPage > 1 ? (
            <a className="tl-pagination__link" href={pageUrl(currentPage - 1)} rel="prev">
              <span aria-hidden="true" className="tl-pagination__arrow">‹</span>
              <span className="tl-pagination__label">{t('blog.previous')}</span>
            </a>
          ) : (
            <span className="tl-pagination__link is-disabled" aria-disabled="true">
              <span aria-hidden="true" className="tl-pagination__arrow">‹</span>
              <span className="tl-pagination__label">{t('blog.previous')}</span>
            </span>
          )}
        </li>

        {paginationElements(currentPage, lastPage).map((element, index) =>
          element === '...' ? (
            <li key={`gap-${index}`} className="tl-pagination__item tl-pagination__item--num">
              <span className="tl-pagination__gap" aria-hidden="true">…</span>
            </li>
          ) : (
            <Fragment key={`pages-${index}`}>
              {element.map((page) => (
                <li key={page} className="tl-pagination__item tl-pagination__item--num">
                  {page === currentPage ? (
                    <span className="tl-pagination__link is-current" aria-current="page" aria-label={t('blog.current_page', { page })}>{page}</span>
                  ) : (
                    <a className="tl-pagination__link" href={pageUrl(page)} aria-label={t('blog.go_to_page', { page })}>{page}</a>
                  )}
                </li>
              ))}
            </Fragment>
          ),
        )}

        <li className="tl-pagination__item tl-pagination__item--status" aria-hidden="true">
          {t('blog.page_of', { current: currentPage, last: lastPage })}
        </li>

        <li className="tl-pagination__item tl-pagination__item--next">
          {currentPage < lastPage ? (
            <a className="tl-pagination__link" href={pageUrl(currentPage + 1)} rel="next">
              <span className="tl-pagination__label">{t('blog.next')}</span>
              <span aria-hidden="true" className="tl-pagination__arrow">›</span>
            </a>
          ) : (
            <span className="tl-pagination__link is-disabled" aria-disabled="true">
              <span className="tl-pagination__label">{t('blog.next')}</span>
              <span aria-hidden="true" className="tl-pagination__arrow">›</span>
            </span>
          )}
        </li>
      </ul>
    </nav>
  );
}
