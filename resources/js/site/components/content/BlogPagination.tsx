import { ButtonLink } from '@/components/common/Button';
import { ChevronLeftIcon, ChevronRightIcon, Icon } from '@/components/common/icons';
import { visiblePageWindow } from '@/components/common/Pagination';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * Blog index pagination (public/blog/partials/pagination). Real links (crawlable, rel=prev/next),
 * the same page window as the app's Pagination. `pageUrl(n)` comes from the server's paginator URLs.
 */
export function BlogPagination({
  currentPage,
  lastPage,
  pageUrl,
  maxVisible = 7,
}: {
  currentPage: number;
  lastPage: number;
  pageUrl: (page: number) => string;
  maxVisible?: number;
}) {
  const { t } = useT();

  if (lastPage <= 1) {
    return null;
  }

  const pages = visiblePageWindow(currentPage, lastPage, maxVisible);
  const step = 'inline-flex h-9 items-center gap-1 rounded-md px-3 text-control text-muted-foreground';

  return (
    <nav aria-label={t('blog.pagination_label')}>
      <ul className="flex flex-wrap items-center justify-center gap-1">
        <li>
          {currentPage > 1 ? (
            <ButtonLink to={pageUrl(currentPage - 1)} variant="ghost" rel="prev">
              <Icon icon={ChevronLeftIcon} />
              <span>{t('blog.previous')}</span>
            </ButtonLink>
          ) : (
            <span className={step} aria-disabled="true">
              <Icon icon={ChevronLeftIcon} />
              <span>{t('blog.previous')}</span>
            </span>
          )}
        </li>

        {pages[0] > 1 ? <li aria-hidden="true" className="px-2 text-muted-foreground">…</li> : null}
        {pages.map((page) => (
          <li key={page}>
            {page === currentPage ? (
              <span
                className="inline-flex size-9 items-center justify-center rounded-md border border-border bg-background text-control font-semibold text-foreground"
                aria-current="page"
                aria-label={t('blog.current_page', { page })}
              >
                {page}
              </span>
            ) : (
              <ButtonLink to={pageUrl(page)} variant="ghost" aria-label={t('blog.go_to_page', { page })}>
                {page}
              </ButtonLink>
            )}
          </li>
        ))}
        {pages[pages.length - 1] < lastPage ? <li aria-hidden="true" className="px-2 text-muted-foreground">…</li> : null}

        <li aria-hidden="true" className="px-2 text-label text-muted-foreground">
          {t('blog.page_of', { current: currentPage, last: lastPage })}
        </li>

        <li>
          {currentPage < lastPage ? (
            <ButtonLink to={pageUrl(currentPage + 1)} variant="ghost" rel="next">
              <span>{t('blog.next')}</span>
              <Icon icon={ChevronRightIcon} />
            </ButtonLink>
          ) : (
            <span className={step} aria-disabled="true">
              <span>{t('blog.next')}</span>
              <Icon icon={ChevronRightIcon} />
            </span>
          )}
        </li>
      </ul>
    </nav>
  );
}
