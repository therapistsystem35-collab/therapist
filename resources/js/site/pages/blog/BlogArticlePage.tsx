import { useT } from '@/lib/i18n/I18nProvider';
import { BlogImage } from '@site/components/content/BlogImage';
import { BlogToc } from '@site/components/content/BlogToc';
import { ArticleBody } from '@site/blog/ArticleBody';
import { ArticleHeader } from '@site/blog/ArticleHeader';
import { ArticleCta, ArticleFaq, AuthorBox, QuickAnswer } from '@site/blog/ArticleSections';
import { BlogContainer, BlogLayout } from '@site/blog/BlogLayout';
import { PostGrid } from '@site/blog/PostGrid';
import type { BlogArticleProps } from '@site/blog/schema';

/** `blog.article`: /{locale}/blog/{slug} and the admin preview (P:public/blog/show). */
export function BlogArticlePage(props: BlogArticleProps) {
  const { t } = useT();

  return (
    <BlogLayout chrome={props.chrome}>
      <article className="tl-article">
        <ArticleHeader article={props} />

        {props.cover !== null ? (
          <BlogContainer className="tl-article__cover">
            <BlogImage image={props.cover} className="tl-article__cover-image" eager sizes="(min-width: 1220px) 1076px, 100vw" />
          </BlogContainer>
        ) : null}

        <BlogContainer className="tl-article__layout">
          <div className="tl-article__column">
            {props.summary !== null ? <QuickAnswer summary={props.summary} /> : null}
            <BlogToc items={props.toc} variant="mobile" />
            <ArticleBody html={props.bodyHtml} />
            {props.faqs.length > 0 ? <ArticleFaq faqs={props.faqs} /> : null}
            <AuthorBox author={props.byline.author} />
            <ArticleCta categorySlug={props.category?.slug ?? null} contactUrl={props.contactUrl} />
          </div>
          <aside className="tl-article__toc-col">
            <BlogToc items={props.toc} variant="desktop" />
          </aside>
        </BlogContainer>
      </article>

      {props.related.length > 0 ? (
        <section className="tl-article-related tl-blog-container" aria-labelledby="related-heading">
          <h2 id="related-heading">{t('blog.related')}</h2>
          <PostGrid posts={props.related} />
        </section>
      ) : null}
    </BlogLayout>
  );
}
