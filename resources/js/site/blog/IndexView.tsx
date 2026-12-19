import { useT } from '@/lib/i18n/I18nProvider';
import { BlogPagination } from '@site/components/content/BlogPagination';
import { BUTTON } from '@site/ui/buttons';
import { BlogContainer, BlogLayout } from '@site/blog/BlogLayout';
import { CategoryNav } from '@site/blog/CategoryNav';
import { EmptyBlog } from '@site/blog/EmptyBlog';
import { FeaturedPost } from '@site/blog/FeaturedPost';
import { PostGrid } from '@site/blog/PostGrid';
import type { BlogIndexProps } from '@site/blog/schema';

/** The index page body (P:public/blog/index); site/pages/blog/BlogIndexPage is the registry entry. */
export function IndexView(props: BlogIndexProps) {
  const { t } = useT();
  const { search, featured, posts, pagination } = props;
  const searching = search.query !== '';

  return (
    <BlogLayout chrome={props.chrome}>
      <BlogContainer className="tl-blog-content">
        <header className="tl-blog-hero">
          <div>
            <p className="tl-blog-eyebrow">{t('blog.label')}</p>
            <h1>{props.heading ?? t('blog.heading')}</h1>
          </div>
          <img src="/Images/blog-notebook.webp" alt="" width={912} height={456} decoding="async" />
        </header>
        <CategoryNav categories={props.categories} />
        {searching ? <h2 className="tl-blog-results-title">{t('blog.search_results', { query: search.query })}</h2> : null}

        {featured !== null ? (
          <>
            <FeaturedPost post={featured} />
            {posts.length > 0 ? (
              <>
                <section aria-labelledby="latest-heading">
                  <h2 id="latest-heading" className="tl-blog-results-title">{t('blog.latest_articles')}</h2>
                  <PostGrid posts={posts} />
                </section>
                <div className="tl-blog-pagination">
                  <BlogPagination currentPage={pagination.current} lastPage={pagination.last} pageUrl={(page) => pagination.urls[String(page)] ?? search.action} />
                </div>
              </>
            ) : null}
          </>
        ) : (
          <EmptyBlog searching={searching} clearUrl={search.action} />
        )}
      </BlogContainer>

      <section className="tl-section tl-section--close" aria-labelledby="blog-close-heading">
        <div className="tl-close">
          <h2 id="blog-close-heading">{t('blog.cta_title')}</h2>
          <p>{t('blog.cta_copy')}</p>
          <div className="tl-close__actions">
            <a className={BUTTON.primary} href={props.links.contact}>{t('blog.start_trial')}</a>
            <a className="tl-btn tl-close__secondary" href={props.links.features}>{t('blog.see_features')}</a>
          </div>
        </div>
      </section>
    </BlogLayout>
  );
}
