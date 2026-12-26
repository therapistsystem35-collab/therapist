import { BlogCard } from '@site/components/content/BlogCard';
import type { BlogCardProps } from './schema';

/** A grid of post cards (`.tl-blog-grid`): 1 column, 2 from 640px, 3 from 1024px. */
export function PostGrid({ posts }: { posts: BlogCardProps[] }) {
  return (
    <div className="tl-blog-grid">
      {posts.map((post) => (
        <BlogCard key={post.url} post={post} />
      ))}
    </div>
  );
}
