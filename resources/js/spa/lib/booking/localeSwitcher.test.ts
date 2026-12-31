import { describe, expect, it } from 'vitest';
import { recorded, renderBookingPage } from './testing';

/** The booking pages' language menu lists the languages the server offers (PublicLocale::supported()). The page shows the menu more than once. */
const options = (html: string): string[] => [...new Set([...html.matchAll(/<a[^>]*hrefLang="(\w+)"[^>]*data-locale-option/g)].map((match) => match[1]))];

describe('booking language menu', () => {
  it('lists English and Arabic for a payload without a language list', () => {
    const payload = recorded('landing');
    delete payload.locales;

    expect(options(renderBookingPage(payload))).toEqual(['en', 'ar']);
  });

  it('lists French when the server offers it, with its name and link', () => {
    const html = renderBookingPage({ ...recorded('landing'), locales: ['en', 'ar', 'fr'] });

    expect(options(html)).toEqual(['en', 'ar', 'fr']);
    expect(html).toContain('lang="fr"');
    expect(html).toContain('>French<');
    expect(html).toContain('lang=fr');
  });
});
