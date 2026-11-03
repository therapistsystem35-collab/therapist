const PROSE = [
  'grid gap-5 text-lead text-foreground',
  '[&_h2]:mt-6 [&_h2]:text-title [&_h2]:font-bold [&_h2]:tracking-tight [&_h2]:scroll-mt-28',
  '[&_h3]:mt-4 [&_h3]:text-xl [&_h3]:font-semibold [&_h3]:scroll-mt-28',
  '[&_a]:font-medium [&_a]:text-primary [&_a]:underline [&_a]:underline-offset-2',
  '[&_ul]:grid [&_ul]:list-disc [&_ul]:gap-2 [&_ul]:ps-6 [&_ol]:grid [&_ol]:list-decimal [&_ol]:gap-2 [&_ol]:ps-6',
  '[&_blockquote]:border-s-4 [&_blockquote]:border-primary [&_blockquote]:ps-4 [&_blockquote]:text-muted-foreground',
  '[&_img]:h-auto [&_img]:max-w-full [&_img]:rounded-lg [&_figcaption]:text-control [&_figcaption]:text-muted-foreground',
  '[&_table]:w-full [&_table]:border-collapse [&_table]:text-control [&_th]:border-b [&_th]:border-border [&_th]:p-2 [&_th]:text-start [&_td]:border-b [&_td]:border-border [&_td]:p-2',
  '[&_hr]:border-border [&_code]:rounded-sm [&_code]:bg-muted [&_code]:px-1',
].join(' ');

/**
 * Long-form body text (blog articles, policies). `html` is markup the server has already
 * sanitized (App\Domains\Blog\Services\BlogContentRenderer for articles); this component adds no
 * sanitizer of its own and must never receive unsanitized input.
 */
export function Prose({ html }: { html: string }) {
  return <div className={PROSE} dangerouslySetInnerHTML={{ __html: html }} />;
}
