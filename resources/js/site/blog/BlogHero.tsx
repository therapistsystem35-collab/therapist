import { Button } from '@/components/common/Button';
import { Input } from '@/components/common/Input';
import { Label } from '@/components/common/Label';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * The blog index header (`.tl-blog-hero`): eyebrow, the page's only h1, the lead, and a plain GET
 * search form, so search works before (and without) JavaScript.
 */
export function BlogHero({ heading, description, action, query }: { heading: string | null; description: string; action: string; query: string }) {
  const { t } = useT();

  return (
    <section aria-labelledby="blog-hero-heading" className="bg-hero-gradient py-section-sm text-site-on-solid">
      <div className="mx-auto grid w-[min(100%_-_2.5rem,72rem)] gap-4">
        <p className="text-label font-semibold uppercase tracking-widest text-site-accent-bright">{t('blog.label')}</p>
        <h1 id="blog-hero-heading" className="text-display-sm font-extrabold tracking-tight">{heading ?? t('blog.heading')}</h1>
        <p className="max-w-2xl text-lead text-site-on-solid/85">{description}</p>
        <form method="get" action={action} role="search" className="grid max-w-xl gap-2 rounded-xl bg-background p-3 text-foreground shadow-elevated-soft">
          <Label htmlFor="blog-search">{t('blog.search_label')}</Label>
          <div className="flex gap-2">
            <div className="min-w-0 flex-1">
              <Input
                id="blog-search"
                name="q"
                type="search"
                maxLength={100}
                defaultValue={query}
                placeholder={t('blog.search_placeholder')}
                autoComplete="off"
                enterKeyHint="search"
              />
            </div>
            <Button type="submit">{t('blog.search_button')}</Button>
          </div>
        </form>
      </div>
    </section>
  );
}
