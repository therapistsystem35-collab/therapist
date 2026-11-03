import { Fragment } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { ArticleMeta } from '@site/components/content/ArticleMeta';
import type { BlogArticleProps } from './schema';

/** The article hero (`.tl-article-hero`): preview notice, breadcrumbs, category, the h1 and the byline. */
export function ArticleHeader({ article }: { article: BlogArticleProps }) {
  const { t } = useT();
  const { byline } = article;

  return (
    <header className="bg-primary/5 py-section-sm">
      <div className="mx-auto grid w-[min(100%_-_2.5rem,72rem)] gap-4">
        {article.preview ? (
          <p role="note" className="rounded-md border border-warning bg-warning/10 px-3 py-2 text-control text-foreground">
            {t('blog.preview_notice')}
          </p>
        ) : null}
        <nav aria-label={t('blog.breadcrumb_label')} className="flex flex-wrap items-center gap-2 text-control text-muted-foreground">
          {article.breadcrumbs.map((crumb, index) => (
            <Fragment key={crumb.url}>
              {index > 0 ? <span aria-hidden="true">/</span> : null}
              <a href={crumb.url} className="hover:text-primary">{crumb.name}</a>
            </Fragment>
          ))}
        </nav>
        {article.category ? (
          <a href={article.category.url} className="w-fit text-label font-semibold uppercase tracking-wide text-primary">
            {article.category.name}
          </a>
        ) : null}
        <h1 className="max-w-4xl text-display-sm font-extrabold tracking-tight">{article.title}</h1>
        <ArticleMeta
          author={byline.author}
          reviewer={byline.reviewer}
          published={byline.published}
          updated={byline.updated}
          minutes={byline.minutes}
          draft={byline.draft}
        />
      </div>
    </header>
  );
}
