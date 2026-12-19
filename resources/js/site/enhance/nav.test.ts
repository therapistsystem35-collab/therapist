// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { renderPageParts } from '../../renderer/render/templates';
import { registry } from '../../renderer/registry/marketing';

/** The header as the server renders it: the marketing.about fixture through renderPageParts, in the given locale. */
function mountAbout(locale: 'en' | 'ar'): void {
  const entry = registry['marketing.about'];
  const dir = locale === 'ar' ? 'rtl' : 'ltr';
  document.documentElement.lang = locale;
  document.documentElement.dir = dir;
  document.body.innerHTML = renderPageParts(entry, entry.fixture, { locale, dir }).body;
}

function stubDesktop(desktop: boolean): (matches: boolean) => void {
  const listeners = new Set<(event: { matches: boolean }) => void>();
  const query = {
    matches: !desktop,
    addEventListener: (_type: string, listener: (event: { matches: boolean }) => void) => listeners.add(listener),
    removeEventListener: (_type: string, listener: (event: { matches: boolean }) => void) => listeners.delete(listener),
  };
  vi.stubGlobal('matchMedia', vi.fn(() => query));

  return (next) => {
    query.matches = !next;
    listeners.forEach((listener) => listener(query));
  };
}

async function runNav(): Promise<void> {
  vi.resetModules();
  await import('./nav');
}

const toggle = () => document.querySelector<HTMLElement>('[data-nav-toggle]') as HTMLElement;
const menu = () => document.querySelector<HTMLElement>('[data-nav-menu]') as HTMLElement;

describe('site nav enhancement', () => {
  beforeEach(() => {
    window.location.hash = '';
  });

  afterEach(() => {
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
    document.documentElement.className = '';
  });

  it('renders production hooks, ids and plain locale links', () => {
    mountAbout('en');

    expect(document.querySelector('header.tl-nav[data-public-nav]')).not.toBeNull();
    expect(toggle().getAttribute('aria-controls')).toBe('tl-public-mobile-menu');
    expect(menu().id).toBe('tl-public-mobile-menu');
    expect(document.querySelector('#tl-nav-locale-menu-desktop')).not.toBeNull();
    expect(document.querySelector('#tl-nav-locale-menu-mobile')).not.toBeNull();

    const options = Array.from(document.querySelectorAll<HTMLAnchorElement>('#tl-nav-locale-menu-desktop a[role="option"]'));
    expect(options.map((link) => [link.hreflang, link.lang, link.getAttribute('href')])).toEqual([
      ['en', 'en', 'https://theralink.test/en/about'],
      ['ar', 'ar', 'https://theralink.test/ar/about'],
    ]);
  });

  it.each([
    ['en', 'Open navigation', 'Close navigation'],
    ['ar', 'فتح التنقل', 'إغلاق التنقل'],
  ] as const)('keeps the menu labels localized in %s', async (locale, open, close) => {
    mountAbout(locale);
    stubDesktop(false);
    await runNav();

    expect(window.matchMedia).toHaveBeenCalledWith('(max-width: 72rem)');
    expect(toggle().getAttribute('aria-label')).toBe(open);
    toggle().click();
    expect(toggle().getAttribute('aria-expanded')).toBe('true');
    expect(toggle().getAttribute('aria-label')).toBe(close);
    expect(menu().hidden).toBe(false);
    expect(document.querySelector('.tl-nav')?.classList.contains('is-menu-open')).toBe(true);

    toggle().click();
    expect(toggle().getAttribute('aria-expanded')).toBe('false');
    expect(toggle().getAttribute('aria-label')).toBe(open);
    expect(menu().hidden).toBe(true);
  });

  it('starts compact on a restored scroll position and expands at the top', async () => {
    mountAbout('en');
    stubDesktop(true);
    vi.stubGlobal('scrollY', 180);
    await runNav();
    const nav = document.querySelector('[data-public-nav]')!;
    expect(nav.classList.contains('is-scrolled')).toBe(true);
    vi.stubGlobal('scrollY', 0);
    window.dispatchEvent(new Event('scroll'));
    expect(nav.classList.contains('is-scrolled')).toBe(false);
  });

  it('dismisses the language list first and closes the drawer when focus leaves', async () => {
    mountAbout('ar');
    stubDesktop(false);
    await runNav();
    toggle().click();
    const trigger = menu().querySelector<HTMLElement>('[data-locale-trigger]')!;
    trigger.click();
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    expect(trigger.getAttribute('aria-expanded')).toBe('false');
    expect(document.activeElement).toBe(trigger);
    expect(menu().hidden).toBe(false);
    document.querySelector<HTMLElement>('.tl-skip-link')!.focus();
    expect(menu().hidden).toBe(true);
  });

  it('closes on Escape and returns focus to the toggle, on an outside pointerdown, and on a nav link click', async () => {
    mountAbout('en');
    stubDesktop(false);
    await runNav();

    toggle().click();
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    expect(menu().hidden).toBe(true);
    expect(document.activeElement).toBe(toggle());

    toggle().click();
    document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }));
    expect(menu().hidden).toBe(true);

    toggle().click();
    menu().querySelector('a')?.addEventListener('click', (event) => event.preventDefault());
    menu().querySelector<HTMLAnchorElement>('a')?.click();
    expect(menu().hidden).toBe(true);
  });

  it('keeps the drawer open when a language is picked, and closes it when the desktop links appear', async () => {
    mountAbout('en');
    const crossTo = stubDesktop(false);
    await runNav();

    toggle().click();
    const option = menu().querySelector<HTMLAnchorElement>('[data-locale-option]') as HTMLAnchorElement;
    option.addEventListener('click', (event) => event.preventDefault());
    option.click();
    expect(menu().hidden).toBe(false);

    crossTo(true);
    expect(menu().hidden).toBe(true);
    expect(toggle().getAttribute('aria-expanded')).toBe('false');
  });

  it('toggles the language list and closes it on Escape', async () => {
    mountAbout('en');
    stubDesktop(true);
    await runNav();

    const switcher = document.querySelector('[data-locale-switcher]') as HTMLElement;
    const trigger = switcher.querySelector<HTMLElement>('[data-locale-trigger]') as HTMLElement;
    const list = switcher.querySelector<HTMLElement>('[data-locale-menu]') as HTMLElement;

    trigger.click();
    expect(list.hidden).toBe(false);
    expect(trigger.getAttribute('aria-expanded')).toBe('true');
    expect(switcher.classList.contains('is-open')).toBe(true);

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    expect(list.hidden).toBe(true);
    expect(trigger.getAttribute('aria-expanded')).toBe('false');
  });

  it('appends the page hash to the locale links', async () => {
    mountAbout('en');
    stubDesktop(true);
    window.location.hash = '#faq';
    await runNav();

    const hrefs = Array.from(document.querySelectorAll<HTMLAnchorElement>('[data-locale-option]')).map((link) => link.getAttribute('href'));
    expect(hrefs.every((href) => href?.endsWith('#faq'))).toBe(true);
  });
});
