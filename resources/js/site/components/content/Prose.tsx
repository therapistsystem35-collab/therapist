/**
 * Long-form body text. `html` is markup the server has already sanitized (App\Domains\Blog\Services\BlogContentRenderer
 * for articles); this component adds no sanitizer of its own and must never receive unsanitized input.
 * Styled by production's `.tl-article__body` (spa/styles/site/blog.css).
 */
export function Prose({ html }: { html: string }) {
  return <div className="tl-article__body" dangerouslySetInnerHTML={{ __html: html }} />;
}
