import { ButtonLink } from '@/components/common/Button';
import { useT } from '@/lib/i18n/I18nProvider';
import type { BlogArticleProps } from './schema';

const BOX = 'grid gap-3 rounded-xl border border-border bg-card p-section-sm shadow-card';

/** "Quick answer" (`.tl-article__quick-answer`): the post summary above the body. */
export function QuickAnswer({ summary }: { summary: string }) {
  const { t } = useT();

  return (
    <aside aria-labelledby="quick-answer-heading" className="grid gap-2 rounded-xl border-s-4 border-primary bg-primary/5 p-5">
      <h2 id="quick-answer-heading" className="text-lg font-semibold">{t('blog.quick_answer')}</h2>
      <p className="text-lead">{summary}</p>
    </aside>
  );
}

/** The article FAQ (`.tl-article__faq`): one disclosure per question. */
export function ArticleFaq({ faqs }: { faqs: BlogArticleProps['faqs'] }) {
  const { t } = useT();

  return (
    <section aria-labelledby="faq-heading" className="grid gap-3" data-blog-faq>
      <h2 id="faq-heading" className="text-title font-bold tracking-tight">{t('blog.faq')}</h2>
      {faqs.map((faq, index) => (
        <details key={index} className="rounded-lg border border-border bg-card p-4 open:shadow-card">
          <summary className="cursor-pointer text-control font-semibold">{faq.question}</summary>
          <p className="mt-2 text-control text-muted-foreground">{faq.answer}</p>
        </details>
      ))}
    </section>
  );
}

/** "About the author" (`.tl-article__author`). */
export function AuthorBox({ author }: { author: string }) {
  const { t } = useT();

  return (
    <section aria-labelledby="author-heading" className={BOX}>
      <h2 id="author-heading" className="text-lg font-semibold">{t('blog.about_author')}</h2>
      <p className="font-medium">{author}</p>
      <p className="text-control text-muted-foreground">{t('blog.platform_sentence')}</p>
    </section>
  );
}

/**
 * The closing call to action (`.tl-article__cta`): the category's own copy
 * (`blog.category_ctas.{slug}`) when it has one, the generic copy otherwise.
 */
export function ArticleCta({ categorySlug, contactUrl }: { categorySlug: string | null; contactUrl: string }) {
  const { t, has } = useT();
  const key = categorySlug !== null ? `blog.category_ctas.${categorySlug}` : null;
  const own = key !== null && has(`${key}.title`);

  return (
    <aside aria-labelledby="article-cta-heading" className="grid gap-3 rounded-xl bg-site-navy p-section-sm text-site-on-solid shadow-elevated">
      <h2 id="article-cta-heading" className="text-title font-bold tracking-tight">{own ? t(`${key}.title`) : t('blog.generic_cta_title')}</h2>
      <p className="text-lead text-site-on-solid/85">{own ? t(`${key}.copy`) : t('blog.generic_cta_copy')}</p>
      <div>
        <ButtonLink to={contactUrl}>{t('blog.start_trial')}</ButtonLink>
      </div>
    </aside>
  );
}
