import { useT } from '@/lib/i18n/I18nProvider';
import { ArticleMeta } from '@site/components/content/ArticleMeta';
import { BlogImage } from '@site/components/content/BlogImage';
import { BlogToc } from '@site/components/content/BlogToc';
import { ArticleBody } from '@site/blog/ArticleBody';
import { ArticleHeader } from '@site/blog/ArticleHeader';
import { ArticleCta, ArticleFaq, AuthorBox, QuickAnswer } from '@site/blog/ArticleSections';
import { BlogContainer, BlogLayout } from '@site/blog/BlogLayout';
import { PostGrid } from '@site/blog/PostGrid';
import { useContentLang } from '@site/blog/contentLang';
import type { BlogArticleProps } from '@site/blog/schema';

/**
 * The article page body; site/pages/blog/BlogArticlePage is the registry entry. Laid out like the blog index: a hero
 * (back link, category, title, lead), a wide rounded cover, the meta row, one centred reading column, then more
 * articles as cards.
 */
export function ArticleView(props: BlogArticleProps) {
  const { t } = useT();
  const { byline } = props;
  const blogUrl = props.breadcrumbs[1]?.url ?? props.chrome.links.blog ?? '/';
  const content = useContentLang(props.contentLocale, props.contentDir);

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

        <BlogContainer>
          <ArticleMeta
            author={byline.author}
            photo={props.author?.photo ?? null}
            reviewer={byline.reviewer}
            reviewedOn={byline.reviewedOn}
            published={byline.published}
            updated={byline.updated}
            minutes={byline.minutes}
            draft={byline.draft}
            category={props.category}
          />
        </BlogContainer>

        <div className="tl-article__column">
          {props.tldr !== null ? <QuickAnswer tldr={props.tldr} content={content} /> : null}
          <BlogToc items={props.toc} variant="mobile" content={content} />
          <ArticleBody html={props.bodyHtml} content={content} />
          {props.faqs.length > 0 ? <ArticleFaq faqs={props.faqs} content={content} /> : null}
          <AuthorBox name={byline.author} profile={props.author} />
          <ArticleCta categorySlug={props.category?.slug ?? null} contactUrl={props.contactUrl} />
        </div>
      </article>

      {props.related.length > 0 ? (
        <section className="tl-article-related tl-blog-container" aria-labelledby="related-heading">
          <div className="tl-article-related__head">
            <h2 id="related-heading">{t('blog.more_articles')}</h2>
            <a className="tl-article-related__all" href={blogUrl}>{t('blog.back_to_blog')} <span aria-hidden="true">→</span></a>
          </div>
          <PostGrid posts={props.related} />
        </section>
      ) : null}
    </BlogLayout>
  );
}
