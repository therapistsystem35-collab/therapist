// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { bodyOf, reply } from '@/test/api';
import { allByRole, byRole, key, press, waitFor } from '@/test/dom';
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

describe('ThemeSelector (physio select)', () => {
  async function pick(theme: string, answer: unknown) {
    document.documentElement.setAttribute('data-theme', 'colored');
    const page = await renderPage(<ThemeSelector panel="physio" />, { routes: { 'PUT /physio/panel-theme': answer } });
    await key(byRole(page.root, 'button', /Colored/), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitemradio', theme), 'the theme menu'));
    return page;
  }

  it('shows the label and the current theme, and offers Colored, White and Dark', async () => {
    document.documentElement.setAttribute('data-theme', 'colored');
    const page = await renderPage(<ThemeSelector panel="physio" />);

    expect(byRole(page.root, 'button', 'Theme Colored')).not.toBeNull();
    await key(byRole(page.root, 'button', /Colored/), 'Enter');
    const menu = await waitFor(() => byRole(page.root, 'menu', 'Panel theme'), 'the theme menu');
    expect(allByRole(menu, 'menuitemradio').map((item) => item.textContent)).toEqual(['Colored', 'White', 'Dark']);
    expect(byRole(menu, 'menuitemradio', 'Colored')?.getAttribute('data-state')).toBe('checked');
  });

  it('applies the theme at once and saves it', async () => {
    const page = await pick('Dark', { data: { theme: 'dark' } });

    expect(document.documentElement.getAttribute('data-theme')).toBe('dark');
    await waitFor(() => page.api.calls('PUT /physio/panel-theme').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/panel-theme'))).toEqual({ theme: 'dark' });
  });

  it('goes back to the previous theme when the save fails', async () => {
    await pick('White', reply(500, {}));

    await waitFor(() => document.documentElement.getAttribute('data-theme') === 'colored', 'the theme to roll back');
  });
});
