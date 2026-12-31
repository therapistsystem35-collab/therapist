import { useT } from '@/lib/i18n/I18nProvider';
import { useContentLang } from '@site/blog/contentLang';
import type { ArticleDate } from './ArticleMeta';
import { BlogImage, type BlogImageData } from './BlogImage';

export interface BlogCardPost {
  url: string;
  title: string;
  excerpt: string;
  /** The text's language and direction when the post is not written in the page's language. */
  lang?: string;
  dir?: 'ltr' | 'rtl';
  category?: string | null;
  image?: BlogImageData | null;
  published: ArticleDate;
  minutes: number;
}

/** One post in a blog grid (P:public/blog/partials/card). The whole card is the link. */
export function BlogCard({ post }: { post: BlogCardPost }) {
  const { t } = useT();
  const content = useContentLang(post.lang, post.dir);

  return (
    <article className="tl-blog-card">
      <a href={post.url} className="tl-blog-card__link">
        {post.image ? <BlogImage image={post.image} variant="card" sizes="(min-width: 1024px) 380px, (min-width: 640px) 50vw, 100vw" /> : null}
        <div className="tl-blog-card__body">
          {post.category ? <span className="tl-blog-card__category">{post.category}</span> : null}
          <h3 lang={content.lang} dir={content.dir} className={content.className}>{post.title}</h3>
          <p lang={content.lang} dir={content.dir} className={content.className}>{post.excerpt}</p>
          <span className="tl-blog-card__meta">
            <time dateTime={post.published.iso}>{post.published.label}</time>
            <span aria-hidden="true">·</span>
            {t('blog.minutes', { count: post.minutes })}
          </span>
        </div>
      </a>
    </article>
  );
}
