import { useT } from '@/lib/i18n/I18nProvider';

/** A date the server formatted for the page locale, with its machine-readable value. */
export interface ArticleDate {
  iso: string;
  label: string;
}

/**
 * The article byline (public/blog/show): author, reviewer, published (or "Draft" in preview),
 * updated, reading time. Copy is `blog.*`; the page loads the `blog` group.
 */
export function ArticleMeta({
  author,
  reviewer,
  published,
  updated,
  minutes,
  draft = false,
}: {
  author: string;
  reviewer?: string | null;
  published: ArticleDate;
  updated?: ArticleDate | null;
  minutes: number;
  draft?: boolean;
}) {
  const { t } = useT();

  return (
    <div className="flex flex-wrap gap-x-4 gap-y-1 text-control text-muted-foreground">
      <span>{t('blog.by', { name: author })}</span>
      {reviewer ? <span>{t('blog.reviewed_by', { name: reviewer })}</span> : null}
      <time dateTime={published.iso}>{draft ? t('blog.draft_label') : t('blog.published', { date: published.label })}</time>
      {updated ? <time dateTime={updated.iso}>{t('blog.updated', { date: updated.label })}</time> : null}
      <span>{t('blog.minutes', { count: minutes })}</span>
    </div>
  );
}
