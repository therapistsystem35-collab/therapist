import { useLocale } from '@/lib/i18n/I18nProvider';

/** The attributes that mark text in another language than the page (`lang`, `dir`, `.tl-content-lang`). */
export type ContentLangAttrs = { lang?: string; dir?: 'ltr' | 'rtl'; className?: string };

/**
 * A post the reader's language has no version of is shown in another one (the blog's fallback): its title, excerpt and
 * body then carry their own `lang` and `dir`, so screen readers, hyphenation, direction and the font follow the text.
 * Nothing is added when the text is in the page's language.
 */
export function contentLangAttrs(pageLocale: string, lang: string | undefined, dir: 'ltr' | 'rtl' | undefined): ContentLangAttrs {
  if (lang === undefined || lang === pageLocale) {
    return {};
  }

  return { lang, dir: dir ?? 'ltr', className: 'tl-content-lang' };
}

export function useContentLang(lang: string | undefined, dir: 'ltr' | 'rtl' | undefined): ContentLangAttrs {
  const { locale } = useLocale();

  return contentLangAttrs(locale, lang, dir);
}

/** Joins a component's own class with the content-language class. */
export const withContentClass = (own: string, attrs: ContentLangAttrs) => (attrs.className ? `${own} ${attrs.className}` : own);
