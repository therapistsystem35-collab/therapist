// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { bodyOf, reply } from '@/test/api';
import { byRole, key, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ThemeSelector, visualTheme, writeDataTheme } from './ThemeSelector';

const defaultMatchMedia = window.matchMedia;

function prefersDark(dark: boolean): void {
  window.matchMedia = (query: string) =>
    ({ matches: dark && query.includes('dark'), media: query, onchange: null, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {}, dispatchEvent: () => false }) as MediaQueryList;
}

afterEach(() => {
  window.matchMedia = defaultMatchMedia;
  document.documentElement.removeAttribute('data-theme');
  document.documentElement.style.colorScheme = '';
});

describe('visualTheme and writeDataTheme', () => {
  it('maps a saved preference to the theme the page shows', () => {
    prefersDark(true);
    expect(visualTheme('system')).toBe('dark');
    prefersDark(false);
    expect(visualTheme('system')).toBe('white');
    expect(visualTheme('light')).toBe('white');
    expect(visualTheme('dark')).toBe('dark');
    expect(visualTheme('anything')).toBe('colored');
  });

  it('writes the theme and the matching colour scheme on the page', () => {
    writeDataTheme('dark');
    expect(document.documentElement.getAttribute('data-theme')).toBe('dark');
    expect(document.documentElement.style.colorScheme).toBe('dark');

    writeDataTheme('white');
    expect(document.documentElement.style.colorScheme).toBe('light');
  });
});

describe('ThemeSelector (physio)', () => {
  async function pick(theme: string, answer: unknown) {
    document.documentElement.setAttribute('data-theme', 'colored');
    const page = await renderPage(<ThemeSelector panel="physio" />, { routes: { 'PUT /physio/panel-theme': answer } });
    await key(byRole(page.root, 'button', 'Colored'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitemradio', theme), 'the theme menu'));
    return page;
  }

  it('applies the theme at once, saves it and names it on the button', async () => {
    const page = await pick('Dark', { data: { theme: 'dark' } });

    expect(document.documentElement.getAttribute('data-theme')).toBe('dark');
    await waitFor(() => page.api.calls('PUT /physio/panel-theme').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/panel-theme'))).toEqual({ theme: 'dark' });
    expect(byRole(page.root, 'button', 'Dark')).not.toBeNull();
  });

  it('goes back to the previous theme when the save fails', async () => {
    const page = await pick('White', reply(500, {}));

    await waitFor(() => document.documentElement.getAttribute('data-theme') === 'colored', 'the theme to roll back');
    expect(byRole(page.root, 'button', 'Colored')).not.toBeNull();
  });
});
