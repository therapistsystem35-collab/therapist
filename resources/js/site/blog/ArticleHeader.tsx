import { useT } from '@/lib/i18n/I18nProvider';
import { BlogContainer } from './BlogLayout';
import type { BlogArticleProps } from './schema';

/**
 * The article hero (`.tl-article-hero`): preview notice, "Back to blog", the category, the page's h1 and the excerpt as
 * its lead. The breadcrumb trail stays in the BreadcrumbList JSON-LD; the page shows the back link instead.
 */
export function ArticleHeader({ article }: { article: BlogArticleProps }) {
  const { t } = useT();
  const blogUrl = article.breadcrumbs[1]?.url ?? article.chrome.links.blog ?? '/';

  return (
    <header className="tl-article-hero">
      <BlogContainer>
        {article.preview ? <p className="tl-article__preview-notice" role="note">{t('blog.preview_notice')}</p> : null}
        <a className="tl-article__back" href={blogUrl}>
          <span aria-hidden="true" className="tl-article__back-arrow">←</span>
          {t('blog.back_to_blog')}
        </a>
        <div className="tl-article__intro">
          {article.category ? <a className="tl-article__category" href={article.category.url}>{article.category.name}</a> : null}
          <h1>{article.title}</h1>
          {article.excerpt !== '' ? <p className="tl-article__lead">{article.excerpt}</p> : null}
        </div>
      </BlogContainer>
    </header>
  );
}
