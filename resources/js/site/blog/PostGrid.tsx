import type { ReactNode } from 'react';
import { BlogCard } from '@site/components/content/BlogCard';
import type { BlogCardProps } from './schema';

/** A grid of post cards (`.tl-blog-grid`), under a heading (visible, or only for screen readers). */
export function PostGrid({ id, heading, hideHeading = false, posts }: { id: string; heading: ReactNode; hideHeading?: boolean; posts: BlogCardProps[] }) {
  return (
    <section aria-labelledby={id} className="grid gap-5">
      <h2 id={id} className={hideHeading ? 'sr-only' : 'text-title font-bold tracking-tight'}>
        {heading}
      </h2>
      <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3" data-blog-grid>
        {posts.map((post) => (
          <BlogCard key={post.url} post={post} />
        ))}
      </div>
    </section>
  );
}
