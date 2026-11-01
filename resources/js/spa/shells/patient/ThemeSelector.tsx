import { useEffect, useState } from 'react';
import { isAxiosError } from 'axios';
import { api } from '../../lib/api/client';
import { cn } from '../../lib/cn';
import { toast } from '../../lib/toast/toast';

/**
 * System / Light / Dark / Colored for the patient shell.
 * Light is stored as panel_theme "white". System follows the OS scheme and is stored as "system".
 * Colored is the branded theme and is stored as "colored".
 * The header account menu and the profile Appearance section share this control.
 */
export type ThemePreference = 'system' | 'light' | 'dark' | 'colored';

const OPTIONS: Array<{ value: ThemePreference; label: string }> = [
  { value: 'system', label: 'System' },
  { value: 'light', label: 'Light' },
  { value: 'dark', label: 'Dark' },
  { value: 'colored', label: 'Colored' },
];

type ThemeManager = {
  setTheme: (theme: string) => string;
  getTheme: () => string;
  getPreference?: () => string;
  preference?: string;
};

function manager(): ThemeManager | undefined {
  return window.theralinkPatientTheme as ThemeManager | undefined;
}

function readPreference(): ThemePreference {
  const current = manager()?.getPreference?.() ?? manager()?.preference ?? 'colored';
  return current === 'system' || current === 'light' || current === 'dark' || current === 'colored' ? current : 'colored';
}

export function PatientThemeSelector() {
  const [preference, setPreference] = useState<ThemePreference>(readPreference);

  useEffect(() => {
    const onApplied = (event: Event) => {
      const next = (event as CustomEvent<{ preference?: string }>).detail?.preference;
      setPreference(next === 'system' || next === 'light' || next === 'dark' || next === 'colored' ? next : 'colored');
    };
    document.addEventListener('patient-theme-applied', onApplied);
    return () => document.removeEventListener('patient-theme-applied', onApplied);
  }, []);

  const apply = (value: ThemePreference) => {
    const previous = preference;
    if (value === previous) {
      return;
    }
    setPreference(value);
    manager()?.setTheme(value);
    api.put('/patient/theme', { theme: value }).catch((error: unknown) => {
      if (isAxiosError(error)) {
        manager()?.setTheme(previous);
        setPreference(previous);
        toast({
          title: 'Theme save failed',
          body: 'Something went wrong while saving your theme. Please try again.',
          status: 'danger',
        });
      }
    });
  };

  return (
    <div className="grid grid-cols-2 gap-1 p-1" role="group" aria-label="Theme">
      {OPTIONS.map((option) => (
        <button
          key={option.value}
          type="button"
          aria-pressed={preference === option.value}
          className={cn(
            'rounded-md px-2 py-1.5 text-xs font-medium',
            preference === option.value ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent hover:text-accent-foreground',
          )}
          onClick={() => apply(option.value)}
        >
          {option.label}
        </button>
      ))}
    </div>
  );
}
