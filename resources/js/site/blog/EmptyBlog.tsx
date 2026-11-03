import { ButtonLink } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { useT } from '@/lib/i18n/I18nProvider';

/** No posts: true-empty copy, or search-empty copy with a way back to the full list. */
export function EmptyBlog({ searching, clearUrl }: { searching: boolean; clearUrl: string }) {
  const { t } = useT();

  return searching ? (
    <EmptyState
      title={t('blog.search_empty_title')}
      description={t('blog.search_empty_copy')}
      action={<ButtonLink to={clearUrl}>{t('blog.clear_search')}</ButtonLink>}
    />
  ) : (
    <EmptyState title={t('blog.empty_title')} description={t('blog.empty_copy')} />
  );
}
