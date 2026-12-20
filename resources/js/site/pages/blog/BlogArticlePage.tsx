import { ArticleView } from '@site/blog/ArticleView';
import type { BlogArticleProps } from '@site/blog/schema';

/** `blog.article`: /{locale}/blog/{slug} and the admin preview (P:public/blog/show). */
export function BlogArticlePage(props: BlogArticleProps) {
  return <ArticleView {...props} />;
}
