import { useT } from '@/lib/i18n/I18nProvider';
import type { ArticleDate } from './ArticleMeta';
import { BlogImage, type BlogImageData } from './BlogImage';

export interface BlogCardPost {
  url: string;
  title: string;
  excerpt: string;
  category?: string | null;
  image?: BlogImageData | null;
  published: ArticleDate;
  minutes: number;
}

/** One post in a blog grid (public/blog/partials/card). The whole card is the link. */
export function BlogCard({ post }: { post: BlogCardPost }) {
  const { t } = useT();

  return (
    <article className="h-full">
      <a href={post.url} className="grid h-full content-start gap-4 rounded-xl border border-border bg-card p-4 shadow-card transition-shadow hover:shadow-elevated-soft focus-visible:shadow-focus">
        {post.image ? <BlogImage image={post.image} sizes="(min-width: 1024px) 380px, (min-width: 640px) 50vw, 100vw" /> : null}
        <div className="grid gap-2">
          {post.category ? <span className="text-label font-semibold uppercase tracking-wide text-primary">{post.category}</span> : null}
          <h3 className="text-lg font-semibold">{post.title}</h3>
          <p className="text-control text-muted-foreground">{post.excerpt}</p>
          <span className="flex gap-2 text-label text-muted-foreground">
            <time dateTime={post.published.iso}>{post.published.label}</time>
            <span aria-hidden="true">·</span>
            <span>{t('blog.minutes', { count: post.minutes })}</span>
          </span>
        </div>
      </a>
    </article>
  );
}
