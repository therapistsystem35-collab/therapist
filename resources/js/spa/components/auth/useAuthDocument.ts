import { useLayoutEffect } from 'react';
import type { Direction, Locale } from '@/lib/i18n/translator';

/**
 * While the login page is mounted: the gradient body, no page scroll (the page scrolls itself when
 * the card does not fit), and, in Arabic, the document language and direction. Everything is put
 * back on unmount.
 */
export function useAuthDocument(locale: Locale, dir: Direction): void {
  useLayoutEffect(() => {
    const html = document.documentElement;
    const body = document.body;
    const addedBody = ['auth-theme-gradient', 'tl-fit-viewport'].filter((name) => !body.classList.contains(name));
    const addedHtml = html.classList.contains('tl-fit-viewport') ? [] : ['tl-fit-viewport'];
    const previousLang = html.getAttribute('lang');
    const previousDir = html.getAttribute('dir');

    body.classList.add(...addedBody);
    html.classList.add(...addedHtml);

    if (locale === 'ar') {
      html.setAttribute('lang', locale);
      html.setAttribute('dir', dir);
    }

    return () => {
      body.classList.remove(...addedBody);
      html.classList.remove(...addedHtml);

      if (body.classList.length === 0) {
        body.removeAttribute('class');
      }

      if (locale === 'ar') {
        for (const [name, value] of [['lang', previousLang], ['dir', previousDir]] as const) {
          if (value === null) {
            html.removeAttribute(name);
          } else {
            html.setAttribute(name, value);
          }
        }
      }
    };
  }, [locale, dir]);
}
