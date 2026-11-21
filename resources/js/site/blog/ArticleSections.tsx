import { useT } from '@/lib/i18n/I18nProvider';
import { BUTTON } from '@site/ui/buttons';
import type { BlogArticleProps } from './schema';

/** "Quick answer" (`.tl-article__quick-answer`): the post summary above the body. */
export function QuickAnswer({ summary }: { summary: string }) {
  const { t } = useT();

  return (
    <aside className="tl-article__quick-answer" aria-labelledby="quick-answer-heading">
      <h2 id="quick-answer-heading">{t('blog.quick_answer')}</h2>
      <p>{summary}</p>
    </aside>
  );
}

/** The article FAQ (`.tl-article__faq`): one `<details>` per question. */
export function ArticleFaq({ faqs }: { faqs: BlogArticleProps['faqs'] }) {
  const { t } = useT();

  return (
    <section className="tl-article__faq" aria-labelledby="faq-heading">
      <h2 id="faq-heading">{t('blog.faq')}</h2>
      {faqs.map((faq, index) => (
        <details key={index}>
          <summary>{faq.question}</summary>
          <p>{faq.answer}</p>
        </details>
      ))}
    </section>
  );
}

/** "About the author" (`.tl-article__author`). */
export function AuthorBox({ author }: { author: string }) {
  const { t } = useT();

  return (
    <section className="tl-article__author" aria-labelledby="author-heading">
      <h2 id="author-heading">{t('blog.about_author')}</h2>
      <p>{author}</p>
      <p>{t('blog.platform_sentence')}</p>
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
