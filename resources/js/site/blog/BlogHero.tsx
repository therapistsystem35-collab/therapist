import { useT } from '@/lib/i18n/I18nProvider';
import { BUTTON } from '@site/ui/buttons';
import { SiteButton, SiteInput } from '@site/ui/controls';
import { BlogContainer } from './BlogLayout';

/**
 * The blog index header (`.tl-blog-hero`): eyebrow, the page's only h1, the lead, and a plain GET
 * search form, so search works before (and without) JavaScript.
 */
export function BlogHero({ heading, description, action, query }: { heading: string | null; description: string; action: string; query: string }) {
  const { t } = useT();

  return (
    <section className="tl-blog-hero" aria-labelledby="blog-hero-heading">
      <BlogContainer className="tl-blog-hero__inner">
        <p className="tl-blog-eyebrow">{t('blog.label')}</p>
        <h1 id="blog-hero-heading">{heading ?? t('blog.heading')}</h1>
        <p className="tl-blog-hero__lead">{description}</p>
        <form className="tl-blog-search" method="get" action={action} role="search">
          <label htmlFor="blog-search">{t('blog.search_label')}</label>
          <div className="tl-blog-search__row">
            <SiteInput
              id="blog-search"
              name="q"
              type="search"
              maxLength={100}
              defaultValue={query}
              placeholder={t('blog.search_placeholder')}
              autoComplete="off"
              enterKeyHint="search"
            />
            <SiteButton type="submit" className={BUTTON.primary}>{t('blog.search_button')}</SiteButton>
          </div>
        </form>
      </BlogContainer>
    </section>
  );
}
