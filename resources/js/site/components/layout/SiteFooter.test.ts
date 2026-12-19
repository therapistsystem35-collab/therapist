// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { marketingFixture, registry } from '../../../renderer/registry/marketing';
import { renderPageParts } from '../../../renderer/render/templates';

describe('public footer', () => {
  it.each(['en', 'ar'] as const)('links to the page top and configured destinations in %s', (locale) => {
    const props = marketingFixture('about');
    const { links, contact } = props.chrome;

    if (locale === 'ar') {
      links.blog = null;
    }

    const { body } = renderPageParts(registry['marketing.about'], props, { locale, dir: locale === 'ar' ? 'rtl' : 'ltr' });
    const doc = new DOMParser().parseFromString(body, 'text/html');
    const footer = doc.querySelector('footer')!;
    const back = footer.querySelector<HTMLAnchorElement>('.tl-footer__back')!;

    expect(back.textContent).toBe(locale === 'ar' ? 'العودة إلى الأعلى' : 'Back to top');
    expect(doc.querySelector(back.hash)).toBe(doc.querySelector('[data-site-layout]'));
    expect(footer.querySelectorAll('nav a[aria-current="page"]')).toHaveLength(1);
    expect(footer.querySelector('nav a[aria-current]')?.getAttribute('href')).toBe(links.about);
    expect(Array.from(footer.querySelectorAll('nav a'), (link) => link.getAttribute('href'))).toEqual(
      [links.home, links.about, links.blog, links.policies, links.contact, links.signIn].filter(Boolean),
    );
    expect(Array.from(footer.querySelectorAll('.tl-footer__contact a'), (link) => link.getAttribute('href'))).toEqual([
      `tel:${contact.phoneE164}`, `mailto:${contact.email}`, contact.instagramUrl,
    ]);
    expect(footer.querySelectorAll('svg[aria-hidden="true"]')).toHaveLength(4);
  });
});
