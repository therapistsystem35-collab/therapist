import { useT } from '@/lib/i18n/I18nProvider';
import { BlogImage } from '@site/components/content/BlogImage';
import { BlogToc } from '@site/components/content/BlogToc';
import { ArticleBody } from '@site/blog/ArticleBody';
import { ArticleHeader } from '@site/blog/ArticleHeader';
import { ArticleCta, ArticleFaq, AuthorBox, QuickAnswer } from '@site/blog/ArticleSections';
import { BlogContainer, BlogLayout } from '@site/blog/BlogLayout';
import { PostGrid } from '@site/blog/PostGrid';
import type { BlogArticleProps } from '@site/blog/schema';

/** The article page body (P:public/blog/show); site/pages/blog/BlogArticlePage is the registry entry. */
export function ArticleView(props: BlogArticleProps) {
  const { t } = useT();

  return (
    <BlogLayout chrome={props.chrome}>
      <article className="tl-article">
        <ArticleHeader article={props} />

        {props.cover !== null ? (
          <BlogContainer className="tl-article__cover">
            <figure>
              <BlogImage image={props.cover} variant="cover" eager sizes="(min-width: 1220px) 1076px, 100vw" />
              {props.coverCaption !== null ? <figcaption className="tl-article__caption">{props.coverCaption}</figcaption> : null}
            </figure>
          </BlogContainer>
        ) : null}

        <BlogContainer className="tl-article__layout">
          <div className="tl-article__column">
            {props.tldr !== null ? <QuickAnswer tldr={props.tldr} /> : null}
            <BlogToc items={props.toc} variant="mobile" />
            <ArticleBody html={props.bodyHtml} />
            {props.faqs.length > 0 ? <ArticleFaq faqs={props.faqs} /> : null}
            <AuthorBox name={props.byline.author} profile={props.author} />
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
