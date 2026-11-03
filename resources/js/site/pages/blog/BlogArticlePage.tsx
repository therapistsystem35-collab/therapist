import { useT } from '@/lib/i18n/I18nProvider';
import { BlogImage } from '@site/components/content/BlogImage';
import { BlogToc } from '@site/components/content/BlogToc';
import { ArticleBody } from '@site/blog/ArticleBody';
import { ArticleHeader } from '@site/blog/ArticleHeader';
import { ArticleCta, ArticleFaq, AuthorBox, QuickAnswer } from '@site/blog/ArticleSections';
import { BlogContainer, BlogLayout } from '@site/blog/BlogLayout';
import { PostGrid } from '@site/blog/PostGrid';
import type { BlogArticleProps } from '@site/blog/schema';

/** `blog.article`: /{locale}/blog/{slug} and the admin preview (was public/blog/show.blade.php). */
export function BlogArticlePage(props: BlogArticleProps) {
  const { t } = useT();

  return (
    <BlogLayout chrome={props.chrome} head={props.head} jsonLd={props.jsonLd}>
      <article>
        <ArticleHeader article={props} />

        {props.cover !== null ? (
          <BlogContainer>
            <BlogImage image={props.cover} eager sizes="(min-width: 1220px) 1076px, 100vw" />
          </BlogContainer>
        ) : null}

        <BlogContainer>
          <div className="grid gap-10 lg:grid-cols-[minmax(0,1fr)_16rem]">
            <div className="grid min-w-0 gap-8">
              {props.summary !== null ? <QuickAnswer summary={props.summary} /> : null}
              <BlogToc items={props.toc} variant="mobile" />
              <ArticleBody html={props.bodyHtml} />
              {props.faqs.length > 0 ? <ArticleFaq faqs={props.faqs} /> : null}
              <AuthorBox author={props.byline.author} />
              <ArticleCta categorySlug={props.category?.slug ?? null} contactUrl={props.contactUrl} />
            </div>
            <aside data-blog-toc-column>
              <BlogToc items={props.toc} variant="desktop" />
            </aside>
          </div>
        </BlogContainer>
      </article>

      {props.related.length > 0 ? (
        <BlogContainer>
          <PostGrid id="related-heading" heading={t('blog.related')} posts={props.related} />
        </BlogContainer>
      ) : null}
    </BlogLayout>
  );
}
