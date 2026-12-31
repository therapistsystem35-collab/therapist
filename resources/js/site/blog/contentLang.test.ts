import { describe, expect, it } from 'vitest';
import { registry, blogArticleFixture, blogIndexFixture } from '@renderer/registry/blog';
import { renderPage } from '@renderer/render/templates';
import { contentLangAttrs, withContentClass } from './contentLang';

const article = registry['blog.article'];
const index = registry['blog.index'];

describe('contentLangAttrs', () => {
  it('adds nothing for text in the page language or of no stated language', () => {
    expect(contentLangAttrs('fr', 'fr', 'ltr')).toEqual({});
    expect(contentLangAttrs('ar', undefined, undefined)).toEqual({});
  });

  it('marks text in another language with its language, direction and class', () => {
    expect(contentLangAttrs('fr', 'en', 'ltr')).toEqual({ lang: 'en', dir: 'ltr', className: 'tl-content-lang' });
    expect(contentLangAttrs('en', 'ar', 'rtl')).toEqual({ lang: 'ar', dir: 'rtl', className: 'tl-content-lang' });
    expect(contentLangAttrs('ar', 'fr', undefined)).toEqual({ lang: 'fr', dir: 'ltr', className: 'tl-content-lang' });
  });

  it('joins the class onto a component’s own', () => {
    expect(withContentClass('tl-article__body', {})).toBe('tl-article__body');
    expect(withContentClass('tl-article__body', contentLangAttrs('fr', 'en', 'ltr'))).toBe('tl-article__body tl-content-lang');
  });
});

describe('a post shown in another language than the page (the fallback)', () => {
  it('marks the article’s own text, not the page chrome', () => {
    const props = article.schema.parse({ ...blogArticleFixture(), contentLocale: 'en', contentDir: 'ltr' });
    const html = renderPage(article, props, { locale: 'ar', dir: 'rtl' });

    expect(html).toMatch(/<h1 lang="en" dir="ltr" class="tl-content-lang">Returning to running after a knee injury<\/h1>/);
    expect(html).toContain('class="tl-article__lead tl-content-lang"');
    expect(html).toMatch(/<div class="tl-article__body tl-content-lang" lang="en" dir="ltr">/);
    expect(html).toMatch(/<details lang="en" dir="ltr" class="tl-content-lang">/);
    // The page's own labels stay in the page language.
    expect(html).not.toMatch(/<h2 id="faq-heading"[^>]*lang=/);
  });

  it('marks nothing when the article is in the page language', () => {
    const props = article.schema.parse({ ...blogArticleFixture(), contentLocale: 'ar', contentDir: 'rtl' });

    expect(renderPage(article, props, { locale: 'ar', dir: 'rtl' })).not.toContain('tl-content-lang');
  });

  it('marks a card whose post is shown in another language', () => {
    const fixture = blogIndexFixture();
    const props = index.schema.parse({ ...fixture, posts: [{ ...fixture.posts[0], lang: 'ar', dir: 'rtl' }, fixture.posts[1]] });
    const html = renderPage(index, props, { locale: 'fr', dir: 'ltr' });

    expect(html.match(/<h3 lang="ar" dir="rtl" class="tl-content-lang">/g)).toHaveLength(1);
  });
});
