import { useT } from '@/lib/i18n/I18nProvider';

/** A date the server formatted for the page locale, with its machine-readable value. */
export interface ArticleDate {
  iso: string;
  label: string;
}

/** "MH" for "Maya Haddad, PT": the avatar's fallback when the author has no photo. */
function initials(name: string): string {
  const words = name.split(',')[0].trim().split(/\s+/).filter(Boolean);

  return words.slice(0, 2).map((word) => word.charAt(0).toUpperCase()).join('');
}

/**
 * The article's meta row under the cover (`.tl-article__meta`): "Written by" with the author's photo or initials,
 * "Published on" with the reading time (or "Draft" in preview) and the last content update, "Reviewed by" when a
 * clinician reviewed it, and "File under" with the category pill. Copy is `blog.*`.
 */
export function ArticleMeta({
  author,
  photo = null,
  reviewer,
  reviewedOn,
  published,
  updated,
  minutes,
  draft = false,
  category = null,
}: {
  author: string;
  photo?: string | null;
  reviewer?: string | null;
  reviewedOn?: ArticleDate | null;
  published: ArticleDate;
  updated?: ArticleDate | null;
  minutes: number;
  draft?: boolean;
  category?: { name: string; url: string } | null;
}) {
  const { t } = useT();

  return (
    <div className="tl-article__meta">
      <div className="tl-article__meta-main">
        <div className="tl-article__meta-item">
          <p className="tl-article__meta-label">{t('blog.written_by')}</p>
          <div className="tl-article__meta-author">
            {photo
              ? <img className="tl-article__avatar" src={photo} alt="" width={32} height={32} loading="lazy" decoding="async" />
              : <span className="tl-article__avatar" aria-hidden="true">{initials(author)}</span>}
            <p className="tl-article__meta-value">{author}</p>
          </div>
        </div>
        <div className="tl-article__meta-item">
          <p className="tl-article__meta-label">{t('blog.published_on')}</p>
          <p className="tl-article__meta-value">
            {draft ? t('blog.draft_label') : <time dateTime={published.iso}>{published.label}</time>}
            {' · '}
            {t('blog.minutes', { count: minutes })}
          </p>
          {updated ? <p className="tl-article__meta-note"><time dateTime={updated.iso}>{t('blog.updated', { date: updated.label })}</time></p> : null}
        </div>
        {reviewer ? (
          <div className="tl-article__meta-item">
            <p className="tl-article__meta-label">{t('blog.reviewed_by_label')}</p>
            <p className="tl-article__meta-value">{reviewer}</p>
            {reviewedOn ? <p className="tl-article__meta-note"><time dateTime={reviewedOn.iso}>{t('blog.reviewed_on_date', { date: reviewedOn.label })}</time></p> : null}
          </div>
        ) : null}
      </div>
      {category ? (
        <div className="tl-article__meta-item">
          <p className="tl-article__meta-label">{t('blog.file_under')}</p>
          <a className="tl-article__pill" href={category.url}>{category.name}</a>
        </div>
      ) : null}
    </div>
  );
}
