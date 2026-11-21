import { IndexView } from '@site/blog/IndexView';
import type { BlogIndexProps } from '@site/blog/schema';

/** `blog.index`: /{locale}/blog and /{locale}/blog/category/{slug} (P:public/blog/index). */
export function BlogIndexPage(props: BlogIndexProps) {
  return <IndexView {...props} />;
}
