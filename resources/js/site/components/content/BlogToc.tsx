import { Collapsible } from '@/components/common/Collapsible';
import { useT } from '@/lib/i18n/I18nProvider';

export interface TocItem {
  id: string;
  title: string;
}

/** Same threshold as public/blog/partials/toc: a short article gets no table of contents. */
const MIN_ITEMS = 3;

function TocList({ items }: { items: TocItem[] }) {
  return (
    <ol className="grid gap-2 text-control">
      {items.map((item) => (
        <li key={item.id}>
          <a href={`#${item.id}`} className="text-muted-foreground hover:text-primary">
            {item.title}
          </a>
        </li>
      ))}
    </ol>
  );
}

/** "On this page": a sticky side list (`desktop`) or a closed disclosure above the body (`mobile`). */
export function BlogToc({ items, variant }: { items: TocItem[]; variant: 'desktop' | 'mobile' }) {
  const { t } = useT();

  if (items.length < MIN_ITEMS) {
    return null;
  }

  if (variant === 'mobile') {
    return (
      <div className="rounded-lg border border-border bg-card p-2 lg:hidden">
        <Collapsible>
          <Collapsible.Trigger>{t('blog.on_this_page')}</Collapsible.Trigger>
          <Collapsible.Content>
            <div className="px-2 pb-2 pt-1">
              <TocList items={items} />
            </div>
          </Collapsible.Content>
        </Collapsible>
      </div>
    );
  }

  return (
    <nav className="sticky top-28 hidden gap-3 lg:grid" aria-labelledby="toc-heading">
      <h2 id="toc-heading" className="text-label font-semibold uppercase tracking-wide text-foreground">
        {t('blog.on_this_page')}
      </h2>
      <TocList items={items} />
    </nav>
  );
}
