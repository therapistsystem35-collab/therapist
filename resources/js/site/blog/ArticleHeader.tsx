import { Fragment } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { ArticleMeta } from '@site/components/content/ArticleMeta';
import { BlogContainer } from './BlogLayout';
import type { BlogArticleProps } from './schema';

/** The article hero (`.tl-article-hero`): preview notice, breadcrumbs, category, the h1 and the byline. */
export function ArticleHeader({ article }: { article: BlogArticleProps }) {
  const { t } = useT();
  const { byline } = article;

  return (
    <header className="tl-article-hero">
      <BlogContainer>
        {article.preview ? <p className="tl-article__preview-notice" role="note">{t('blog.preview_notice')}</p> : null}
        <nav className="tl-article__breadcrumbs" aria-label={t('blog.breadcrumb_label')}>
          {article.breadcrumbs.map((crumb, index) => (
            <Fragment key={crumb.url}>
              {index > 0 ? <span aria-hidden="true">/</span> : null}
              <a href={crumb.url}>{crumb.name}</a>
            </Fragment>
          ))}
        </nav>
        {article.category ? <a className="tl-article__category" href={article.category.url}>{article.category.name}</a> : null}
        <h1>{article.title}</h1>
        <ArticleMeta
          author={byline.author}
          reviewer={byline.reviewer}
          reviewedOn={byline.reviewedOn}
          published={byline.published}
          updated={byline.updated}
          minutes={byline.minutes}
          draft={byline.draft}
        />
      </BlogContainer>
    </header>
  );
}
