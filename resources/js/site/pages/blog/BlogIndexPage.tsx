import { ButtonLink } from '@/components/common/Button';
import { useT } from '@/lib/i18n/I18nProvider';
import { BlogPagination } from '@site/components/content/BlogPagination';
import { ClosingCta } from '@site/components/sections/ClosingCta';
import { BlogHero } from '@site/blog/BlogHero';
import { BlogContainer, BlogLayout, ResultsTitle } from '@site/blog/BlogLayout';
import { CategoryNav } from '@site/blog/CategoryNav';
import { EmptyBlog } from '@site/blog/EmptyBlog';
import { FeaturedPost } from '@site/blog/FeaturedPost';
import { PostGrid } from '@site/blog/PostGrid';
import type { BlogIndexProps } from '@site/blog/schema';

/** `blog.index`: /{locale}/blog and /{locale}/blog/category/{slug} (was public/blog/index.blade.php). */
export function BlogIndexPage(props: BlogIndexProps) {
  const { t } = useT();
  const { search, featured, posts, pagination } = props;
  const searching = search.query !== '';

  return (
    <BlogLayout chrome={props.chrome} head={props.head} jsonLd={props.jsonLd}>
      <BlogHero heading={props.heading} description={props.description} action={search.action} query={search.query} />

      <BlogContainer>
        <CategoryNav categories={props.categories} />
        {searching ? <ResultsTitle>{t('blog.search_results', { query: search.query })}</ResultsTitle> : null}

        {featured !== null ? (
          <>
            <FeaturedPost post={featured} />
            {posts.length > 0 ? (
              <>
                <PostGrid id="latest-heading" heading={t('blog.latest_articles')} hideHeading posts={posts} />
                <BlogPagination currentPage={pagination.current} lastPage={pagination.last} pageUrl={(page) => pagination.urls[String(page)] ?? search.action} />
              </>
            ) : null}
          </>
        ) : (
          <EmptyBlog searching={searching} clearUrl={search.action} />
        )}
      </BlogContainer>

      <ClosingCta
        id="blog-close"
        heading={t('blog.cta_title')}
        lead={t('blog.cta_copy')}
        actions={(
          <>
            <ButtonLink to={props.links.contact}>{t('blog.start_trial')}</ButtonLink>
            <ButtonLink to={props.links.features} variant="secondary">{t('blog.see_features')}</ButtonLink>
          </>
        )}
      />
    </BlogLayout>
  );
}
