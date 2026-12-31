import { useT } from '@/lib/i18n/I18nProvider';
import { BlogImage } from '@site/components/content/BlogImage';
import { useContentLang } from './contentLang';
import type { BlogCardProps } from './schema';

/** The newest post, large (`.tl-blog-featured`): image beside eyebrow, h2, excerpt and byline. */
export function FeaturedPost({ post }: { post: BlogCardProps }) {
  const { t } = useT();
  const content = useContentLang(post.lang, post.dir);

  return (
    <section className="tl-blog-featured" aria-labelledby="featured-heading">
      <a className="tl-blog-featured__link" href={post.url}>
        {post.image ? (
          <div className="tl-blog-featured__media">
            <BlogImage image={post.image} sizes="(min-width: 900px) 55vw, 100vw" />
          </div>
        ) : null}
        <div className="tl-blog-featured__body">
          <p className="tl-blog-eyebrow">{t('blog.featured')}{post.category ? ` · ${post.category}` : ''}</p>
          <h2 id="featured-heading" lang={content.lang} dir={content.dir} className={content.className}>{post.title}</h2>
          <p lang={content.lang} dir={content.dir} className={content.className}>{post.excerpt}</p>
          <p className="tl-blog-card__meta">
            {t('blog.by', { name: post.author })} · <time dateTime={post.published.iso}>{post.published.label}</time> · {t('blog.minutes', { count: post.minutes })}
          </p>
        </div>
      </a>
    </section>
  );
}
