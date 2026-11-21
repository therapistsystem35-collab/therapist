/** The article body (`.tl-article__body`): server-sanitized HTML (BlogContentRenderer), set in Literata. */
export function ArticleBody({ html }: { html: string }) {
  return <div className="tl-article__body" dangerouslySetInnerHTML={{ __html: html }} />;
}
