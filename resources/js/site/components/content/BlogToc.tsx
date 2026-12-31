import { useT } from '@/lib/i18n/I18nProvider';
import type { ContentLangAttrs } from '@site/blog/contentLang';

export interface TocItem {
  id: string;
  title: string;
}

/** Same threshold as P:public/blog/partials/toc: a short article gets no table of contents. */
const MIN_ITEMS = 3;

function TocList({ items, content = {} }: { items: TocItem[]; content?: ContentLangAttrs }) {
  return (
    <ol lang={content.lang} dir={content.dir} className={content.className}>
      {items.map((item) => (
        <li key={item.id}>
          <a href={`#${item.id}`}>{item.title}</a>
        </li>
      ))}
    </ol>
  );
}

/** "On this page": a sticky side list (`desktop`) or a closed `<details>` above the body (`mobile`, hidden from 1024px). */
export function BlogToc({ items, variant, content }: { items: TocItem[]; variant: 'desktop' | 'mobile'; content?: ContentLangAttrs }) {
  const { t } = useT();

  if (items.length < MIN_ITEMS) {
    return null;
  }

  if (variant === 'mobile') {
    return (
      <details className="tl-article__toc tl-article__toc--mobile">
        <summary>{t('blog.on_this_page')}</summary>
        <TocList items={items} content={content} />
      </details>
    );
  }

  return (
    <nav className="tl-article__toc" aria-labelledby="toc-heading">
      <h2 id="toc-heading">{t('blog.on_this_page')}</h2>
      <TocList items={items} content={content} />
    </nav>
  );
}
