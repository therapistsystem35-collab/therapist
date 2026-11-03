import { useT } from '@/lib/i18n/I18nProvider';
import { BlogImage } from '@site/components/content/BlogImage';
import type { BlogCardProps } from './schema';

/** The newest post, large (`.tl-blog-featured`): image beside eyebrow, h2, excerpt and byline. */
export function FeaturedPost({ post }: { post: BlogCardProps }) {
  const { t } = useT();

  return (
    <section aria-labelledby="featured-heading">
      <a href={post.url} className="grid gap-6 rounded-2xl border border-border bg-card p-4 shadow-card transition-shadow hover:shadow-elevated-soft focus-visible:shadow-focus md:grid-cols-2 md:items-center">
        <div>{post.image ? <BlogImage image={post.image} sizes="(min-width: 900px) 55vw, 100vw" /> : null}</div>
        <div className="grid gap-3">
          <p className="text-label font-semibold uppercase tracking-wide text-primary">
            {t('blog.featured')}
            {post.category ? ` · ${post.category}` : null}
          </p>
          <h2 id="featured-heading" className="text-title font-bold tracking-tight">{post.title}</h2>
          <p className="text-control text-muted-foreground">{post.excerpt}</p>
          <p className="flex flex-wrap gap-2 text-label text-muted-foreground">
            <span>{t('blog.by', { name: post.author })}</span>
            <span aria-hidden="true">·</span>
            <time dateTime={post.published.iso}>{post.published.label}</time>
            <span aria-hidden="true">·</span>
            <span>{t('blog.minutes', { count: post.minutes })}</span>
          </p>
        </div>
      </a>
    </section>
  );
}
