import { Prose } from '@site/components/content/Prose';

/**
 * The article body: server HTML through Prose, plus the wide-table wrapper BlogContentRenderer adds
 * (`data-blog-table` > hint + `data-blog-table-scroll` region).
 */
const TABLES = [
  '[&_[data-blog-table]]:grid [&_[data-blog-table]]:gap-1',
  '[&_[data-blog-table-hint]]:text-label [&_[data-blog-table-hint]]:text-muted-foreground md:[&_[data-blog-table-hint]]:hidden',
  '[&_[data-blog-table-scroll]]:overflow-x-auto [&_[data-blog-table-scroll]]:rounded-lg [&_[data-blog-table-scroll]]:border [&_[data-blog-table-scroll]]:border-border',
  '[&_[data-blog-table-scroll]:focus-visible]:shadow-focus [&_[data-blog-table-scroll]:focus-visible]:outline-none',
].join(' ');

export function ArticleBody({ html }: { html: string }) {
  return (
    <div className={TABLES} data-blog-body>
      <Prose html={html} />
    </div>
  );
}
