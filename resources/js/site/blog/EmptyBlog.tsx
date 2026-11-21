import { useT } from '@/lib/i18n/I18nProvider';
import { BUTTON } from '@site/ui/buttons';

/** No posts (`.tl-blog-empty`): true-empty copy, or search-empty copy with a way back to the full list. */
export function EmptyBlog({ searching, clearUrl }: { searching: boolean; clearUrl: string }) {
  const { t } = useT();

  return (
    <section className="tl-blog-empty">
      <h2>{searching ? t('blog.search_empty_title') : t('blog.empty_title')}</h2>
      <p>{searching ? t('blog.search_empty_copy') : t('blog.empty_copy')}</p>
      {searching ? <a className={BUTTON.primary} href={clearUrl}>{t('blog.clear_search')}</a> : null}
    </section>
  );
}
