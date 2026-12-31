import { withContentClass, type ContentLangAttrs } from './contentLang';

/**
 * The article body (`.tl-article__body`): server-sanitized HTML (BlogContentRenderer), set in Literata. `content` marks a
 * body in another language than the page (contentLang).
 */
export function ArticleBody({ html, content = {} }: { html: string; content?: ContentLangAttrs }) {
  return <div className={withContentClass('tl-article__body', content)} lang={content.lang} dir={content.dir} dangerouslySetInnerHTML={{ __html: html }} />;
}
