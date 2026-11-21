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

function stubDesktop(matches: boolean): (matches: boolean) => void {
  const listeners = new Set<(event: { matches: boolean }) => void>();
  vi.stubGlobal('matchMedia', () => ({
    matches,
    addEventListener: (_type: string, listener: (event: { matches: boolean }) => void) => listeners.add(listener),
    removeEventListener: (_type: string, listener: (event: { matches: boolean }) => void) => listeners.delete(listener),
  }));

  return (next) => listeners.forEach((listener) => listener({ matches: next }));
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

  it('opens and closes the drawer with aria-expanded, state class and English labels', async () => {
    mountAbout('ar');
    stubDesktop(false);
    await runNav();

    expect(document.documentElement.classList.contains('tl-nav-enhanced')).toBe(true);
    expect(toggle().getAttribute('aria-label')).toBe('Open navigation');

    toggle().click();
    expect(toggle().getAttribute('aria-expanded')).toBe('true');
    expect(toggle().getAttribute('aria-label')).toBe('Close navigation');
    expect(menu().hidden).toBe(false);
    expect(document.querySelector('.tl-nav')?.classList.contains('is-menu-open')).toBe(true);

    toggle().click();
    expect(toggle().getAttribute('aria-expanded')).toBe('false');
    expect(toggle().getAttribute('aria-label')).toBe('Open navigation');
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

  it('keeps the drawer open when a language is picked, and closes it when the viewport reaches 1081px', async () => {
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
