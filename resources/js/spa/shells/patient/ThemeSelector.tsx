import { useRef, useState } from 'react';
import { isAxiosError } from 'axios';
import { api } from '../../lib/api/client';
import { cn } from '../../lib/cn';
import { useClickOutside, useEscapeKey } from '../../lib/overlay';
import { PANEL_THEMES, useTheme, type PanelTheme } from '../../lib/theme/useTheme';
import { toast } from '../../lib/toast/toast';

/**
 * App\Livewire\PatientThemeSelector (livewire/patient-theme-selector.blade.php).
 * Applies instantly through window.theralinkPatientTheme, saves with PUT /api/patient/theme,
 * reverts and toasts "Theme save failed" when the save does not succeed.
 */
const LABELS: Record<PanelTheme, string> = { colored: 'Colored', white: 'White', dark: 'Dark' };

export function PatientThemeSelector() {
  const { theme, setTheme } = useTheme('patient');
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
    api.put<{ data: { theme: PanelTheme } }>('/patient/theme', { theme: value }).catch((error: unknown) => {
      if (isAxiosError(error)) {
        setTheme(previous);
        toast({
          title: 'Theme save failed',
          body: 'Something went wrong while saving your theme. Please try again.',
          status: 'danger',
        });
      }
    });
  };

  return (
    <div className="patient-theme-selector" aria-label="Panel theme" ref={rootRef}>
      <span className="patient-theme-selector__label">Theme</span>

      <div className="patient-theme-selector__dropdown">
        <button
          type="button"
          className="patient-theme-selector__trigger"
          onClick={() => setOpen((value) => !value)}
          aria-expanded={open ? 'true' : 'false'}
          aria-haspopup="menu"
        >
          <span className="patient-theme-selector__trigger-label">{LABELS[theme] ?? 'Colored'}</span>
          <svg className="patient-theme-selector__chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="m6 9 6 6 6-6" />
          </svg>
        </button>

        {open && (
          <div className="patient-theme-selector__menu" role="menu">
            {PANEL_THEMES.map((value) => (
              <button
                key={value}
                type="button"
                className={cn('patient-theme-selector__menu-item', theme === value && 'is-active')}
                onClick={() => apply(value)}
                role="menuitemradio"
                aria-checked={theme === value ? 'true' : 'false'}
              >
                <span className={`patient-theme-selector__swatch patient-theme-selector__swatch--${value}`} aria-hidden="true" />
                <span>{LABELS[value]}</span>
                <svg className="patient-theme-selector__check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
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
