import { useEffect, useRef } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import type { BlogIndexProps } from './schema';

const CHIP =
  'inline-flex h-9 shrink-0 items-center rounded-full border border-border bg-card px-4 text-control font-medium text-foreground hover:border-primary aria-[current=page]:border-primary aria-[current=page]:bg-primary aria-[current=page]:text-primary-foreground';

/**
 * The category row (`.tl-blog-categories`). On a phone it scrolls sideways; the current chip is
 * scrolled to the middle once, as public/js/blog.js did.
 */
export function CategoryNav({ categories }: { categories: BlogIndexProps['categories'] }) {
  const { t } = useT();
  const row = useRef<HTMLUListElement>(null);

  useEffect(() => {
    const list = row.current;
    const active = list?.querySelector<HTMLElement>('[aria-current="page"]');
    if (!list || !active || list.scrollWidth <= list.clientWidth) {
      return;
    }

    const rowBox = list.getBoundingClientRect();
    const box = active.getBoundingClientRect();
    list.scrollLeft += box.left + box.width / 2 - (rowBox.left + rowBox.width / 2);
  }, []);

  return (
    <nav aria-label={t('blog.category_nav_label')}>
      <ul ref={row} className="flex gap-2 overflow-x-auto pb-1" data-blog-categories>
        <li>
          <a href={categories.all.url} className={CHIP} aria-current={categories.all.current ? 'page' : undefined}>
            {t('blog.all_categories')}
          </a>
        </li>
        {categories.items.map((category) => (
          <li key={category.slug}>
            <a href={category.url} className={CHIP} aria-current={category.current ? 'page' : undefined}>
              {category.name}
            </a>
          </li>
        ))}
      </ul>
    </nav>
  );
}
