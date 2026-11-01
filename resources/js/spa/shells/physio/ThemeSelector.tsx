import { useRef, useState } from 'react';
import { isAxiosError } from 'axios';
import { api } from '../../lib/api/client';
import { cn } from '../../lib/cn';
import { useClickOutside, useEscapeKey } from '../../lib/overlay';
import { PANEL_THEMES, useTheme, type PanelTheme } from '../../lib/theme/useTheme';
import { toast } from '../../lib/toast/toast';

/**
 * App\Livewire\PhysioThemeSelector (livewire/physio-theme-selector.blade.php): applies instantly through
 * window.theralinkPhysioTheme, saves with PUT /api/physio/panel-theme, reverts + "Theme save failed" toast on error.
 */
const LABELS: Record<PanelTheme, string> = { colored: 'Colored', white: 'White', dark: 'Dark' };

export function ThemeSelector() {
  const { theme, setTheme } = useTheme('physio');
  const [open, setOpen] = useState(false);
  const rootRef = useRef<HTMLDivElement>(null);

  useClickOutside(rootRef, open, () => setOpen(false));
  useEscapeKey(open, () => setOpen(false));

  const apply = (value: PanelTheme) => {
    const previous = theme;
    setOpen(false);
    if (value === previous) {
      return;
    }
    setTheme(value);
    api.put<{ data: { theme: PanelTheme } }>('/physio/panel-theme', { theme: value }).catch((error: unknown) => {
      if (isAxiosError(error)) {
        setTheme(previous);
        toast({ title: 'Theme save failed', body: 'Something went wrong while saving your theme. Please try again.', status: 'danger' });
      }
    });
  };

  return (
    <div className="physio-theme-selector" aria-label="Panel theme" ref={rootRef}>
      <span className="physio-theme-selector__label">Theme</span>

      <div className="physio-theme-selector__dropdown">
        <button type="button" className="physio-theme-selector__trigger" onClick={() => setOpen((value) => !value)} aria-expanded={open ? 'true' : 'false'} aria-haspopup="menu">
          <span className="physio-theme-selector__trigger-label">{LABELS[theme] ?? 'Colored'}</span>
          <svg className="physio-theme-selector__chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="m6 9 6 6 6-6" />
          </svg>
        </button>

        {open && (
          <div className="physio-theme-selector__menu" role="menu">
            {PANEL_THEMES.map((value) => (
              <button
                key={value}
                type="button"
                className={cn('physio-theme-selector__menu-item', theme === value && 'is-active')}
                onClick={() => apply(value)}
                role="menuitemradio"
                aria-checked={theme === value ? 'true' : 'false'}
              >
                <span className={`physio-theme-selector__swatch physio-theme-selector__swatch--${value}`} aria-hidden="true" />
                <span>{LABELS[value]}</span>
                <svg className="physio-theme-selector__check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <path d="M20 6 9 17l-5-5" />
                </svg>
              </button>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
