// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { useDocumentTheme } from './useDocumentTheme';
import { normalizeTheme, useTheme } from './useTheme';

function ThemeSwitch() {
  const { theme, setTheme } = useTheme('physio');
  return (
    <>
      <p>Theme: {theme}</p>
      <button type="button" onClick={() => setTheme('dark')}>
        Dark
      </button>
    </>
  );
}

function AppliedTheme() {
  return <p>Applied: {useDocumentTheme()}</p>;
}

afterEach(() => {
  delete window.theralinkPhysioTheme;
  document.documentElement.removeAttribute('data-theme');
});

describe('normalizeTheme', () => {
  it('accepts the three themes in any case, and falls back to colored', () => {
    expect(normalizeTheme(' Dark ')).toBe('dark');
    expect(normalizeTheme('white')).toBe('white');
    expect(normalizeTheme('neon')).toBe('colored');
    expect(normalizeTheme(null)).toBe('colored');
  });
});

describe('useTheme', () => {
  it('starts from the theme manager and keeps what it applied', async () => {
    const setTheme = vi.fn(() => 'white');
    window.theralinkPhysioTheme = { getTheme: () => 'dark', setTheme };
    const page = await renderPage(<ThemeSwitch />);
    expect(hasText(page.root, 'Theme: dark')).toBe(true);

    await press(byRole(page.root, 'button', 'Dark'));
    expect(setTheme).toHaveBeenCalledWith('dark');
    expect(hasText(page.root, 'Theme: white')).toBe(true);
  });

  it('without a manager, reads html[data-theme] and follows the applied event', async () => {
    document.documentElement.setAttribute('data-theme', 'white');
    const page = await renderPage(<ThemeSwitch />);
    expect(hasText(page.root, 'Theme: white')).toBe(true);

    await act(async () => {
      document.dispatchEvent(new CustomEvent('physio-theme-applied', { detail: { theme: 'dark' } }));
    });
    expect(hasText(page.root, 'Theme: dark')).toBe(true);

    await act(async () => {
      document.dispatchEvent(new CustomEvent('patient-theme-applied', { detail: { theme: 'white' } }));
    });
    expect(hasText(page.root, 'Theme: dark')).toBe(true);
  });
});

describe('useDocumentTheme', () => {
  it('follows html[data-theme] as the theme bootstrap switches it', async () => {
    const page = await renderPage(<AppliedTheme />);
    expect(hasText(page.root, 'Applied: colored')).toBe(true);

    await act(async () => {
      document.documentElement.setAttribute('data-theme', 'dark');
      await Promise.resolve();
    });
    expect(hasText(page.root, 'Applied: dark')).toBe(true);
  });
});