import { useT } from '@/lib/i18n/I18nProvider';
import { BUTTON } from '@site/ui/buttons';
import type { ContentLangAttrs } from './contentLang';
import type { BlogArticleProps } from './schema';

/** "Quick answer" (`.tl-article__quick-answer`): the post's TL;DR, the direct answer above the body. */
export function QuickAnswer({ tldr, content = {} }: { tldr: string; content?: ContentLangAttrs }) {
  const { t } = useT();

  return (
    <aside className="tl-article__quick-answer" aria-labelledby="quick-answer-heading">
      <h2 id="quick-answer-heading">{t('blog.quick_answer')}</h2>
      <p lang={content.lang} dir={content.dir} className={content.className}>{tldr}</p>
    </aside>
  );
}

/** The article FAQ (`.tl-article__faq`): one `<details>` per question. */
export function ArticleFaq({ faqs, content = {} }: { faqs: BlogArticleProps['faqs']; content?: ContentLangAttrs }) {
  const { t } = useT();

  return (
    <section className="tl-article__faq" aria-labelledby="faq-heading">
      <h2 id="faq-heading">{t('blog.faq')}</h2>
      {faqs.map((faq, index) => (
        <details key={index} lang={content.lang} dir={content.dir} className={content.className}>
          <summary>{faq.question}</summary>
          <p>{faq.answer}</p>
        </details>
      ))}
    </section>
  );
}

/**
 * "About the author" (`.tl-article__author`): the public author's photo, name with credentials, job title, bio and
 * LinkedIn; a post without one shows the writer's name and the platform sentence.
 */
export function AuthorBox({ name, profile }: { name: string; profile: BlogArticleProps['author'] }) {
  const { t } = useT();

  return (
    <section className="tl-article__author" aria-labelledby="author-heading">
      <h2 id="author-heading">{t('blog.about_author')}</h2>
      <div className="tl-article__author-head">
        {profile?.photo ? <img className="tl-article__author-photo" src={profile.photo} alt="" width={64} height={64} loading="lazy" decoding="async" /> : null}
        <div>
          <p className="tl-article__author-name">{profile?.name ?? name}</p>
          {profile?.jobTitle ? <p className="tl-article__author-role">{profile.jobTitle}</p> : null}
        </div>
      </div>
      <p>{profile?.bio ?? t('blog.platform_sentence')}</p>
      {profile?.linkedin ? (
        <p>
          <a href={profile.linkedin} rel="noopener noreferrer me" target="_blank">{t('blog.author_linkedin', { name: profile.name })}</a>
        </p>
      ) : null}
    </section>
  );
}

/**
 * The closing call to action (`.tl-article__cta`, pale gradient, centred): the category's own copy
 * (`blog.category_ctas.{slug}`) when it has one, the generic copy otherwise.
 */
export function ArticleCta({ categorySlug, contactUrl }: { categorySlug: string | null; contactUrl: string }) {
  const { t, has } = useT();
  const key = categorySlug !== null ? `blog.category_ctas.${categorySlug}` : null;
  const own = key !== null && has(`${key}.title`);

  return (
    <aside className="tl-article__cta" aria-labelledby="article-cta-heading">
      <h2 id="article-cta-heading">{own ? t(`${key}.title`) : t('blog.generic_cta_title')}</h2>
      <p>{own ? t(`${key}.copy`) : t('blog.generic_cta_copy')}</p>
      <a className={BUTTON.primary} href={contactUrl}>{t('blog.start_trial')}</a>
    </aside>
  );
}
