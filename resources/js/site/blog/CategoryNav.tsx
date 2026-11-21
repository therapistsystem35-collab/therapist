import { useT } from '@/lib/i18n/I18nProvider';
import type { BlogIndexProps } from './schema';

/** The category pills (`.tl-blog-categories`). On a phone the row scrolls; enhance/blog.ts centres the current one. */
export function CategoryNav({ categories }: { categories: BlogIndexProps['categories'] }) {
  const { t } = useT();

  return (
    <nav aria-label={t('blog.category_nav_label')}>
      <ul className="tl-blog-categories">
        <li>
          <a href={categories.all.url} aria-current={categories.all.current ? 'page' : undefined}>{t('blog.all_categories')}</a>
        </li>
        {categories.items.map((category) => (
          <li key={category.slug}>
            <a href={category.url} aria-current={category.current ? 'page' : undefined}>{category.name}</a>
          </li>
        ))}
      </ul>
    </nav>
  );
}
