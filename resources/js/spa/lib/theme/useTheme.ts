import { useCallback, useEffect, useState } from 'react';

/**
 * useTheme() — colored | white | dark for Physio, Admin and Patient (shells.md §3, §4).
 *
 * The host document's inline boot script (resources/js/documents/boot.ts) applies the
 * stored theme before first paint and exposes window.theralinkPhysioTheme / theralinkAdminTheme / theralinkPatientTheme
 * ({ setTheme, getTheme }): html[data-theme], color-scheme, the shell's [data-theme] attribute, the favicon
 * swap and the `{panel}-theme-applied` DOM event. This hook drives that API and mirrors the value into
 * React state.
 */
export type PanelTheme = 'colored' | 'white' | 'dark';
export type ThemedPanel = 'physio' | 'admin' | 'patient';

export const PANEL_THEMES: PanelTheme[] = ['colored', 'white', 'dark'];

type ThemeManager = { setTheme: (theme: string) => string; getTheme: () => string };

declare global {
  interface Window {
    theralinkPhysioTheme?: ThemeManager;
    theralinkAdminTheme?: ThemeManager;
    theralinkPatientTheme?: ThemeManager;
  }
}

function manager(panel: ThemedPanel): ThemeManager | undefined {
  if (panel === 'physio') {
    return window.theralinkPhysioTheme;
  }
  return panel === 'admin' ? window.theralinkAdminTheme : window.theralinkPatientTheme;
}

export function normalizeTheme(value: unknown): PanelTheme {
  const theme = typeof value === 'string' ? value.trim().toLowerCase() : '';
  return (PANEL_THEMES as string[]).includes(theme) ? (theme as PanelTheme) : 'colored';
}

export function useTheme(panel: ThemedPanel): { theme: PanelTheme; setTheme: (theme: PanelTheme) => void } {
  const [theme, setThemeState] = useState<PanelTheme>(() =>
    normalizeTheme(manager(panel)?.getTheme() ?? document.documentElement.getAttribute('data-theme')),
  );

  useEffect(() => {
    const onApplied = (event: Event) => setThemeState(normalizeTheme((event as CustomEvent<{ theme?: string }>).detail?.theme));
    document.addEventListener(`${panel}-theme-applied`, onApplied);
    return () => document.removeEventListener(`${panel}-theme-applied`, onApplied);
  }, [panel]);

  const setTheme = useCallback(
    (next: PanelTheme) => {
      const applied = manager(panel)?.setTheme(next);
      setThemeState(normalizeTheme(applied ?? next));
    },
    [panel],
  );

  return { theme, setTheme };
}
