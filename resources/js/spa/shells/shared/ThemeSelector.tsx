import { useEffect, useRef, useState } from 'react';
import { isAxiosError } from 'axios';
import { Button } from '@/components/common/Button';
import { api } from '../../lib/api/client';
import { useClickOutside, useEscapeKey } from '../../lib/overlay';
import { PANEL_THEMES, useTheme, type PanelTheme } from '../../lib/theme/useTheme';
import { toast } from '../../lib/toast/toast';

/**
 * One theme control for Physio (Colored / White / Dark) and Patient (System / Light / Dark / Colored).
 * The visual theme is written to `document.documentElement[data-theme]` as colored, white, or dark.
 */

type ThemePreference = 'system' | 'light' | 'dark' | 'colored';
type VisualTheme = 'colored' | 'white' | 'dark';

const PHYSIO_LABELS: Record<PanelTheme, string> = { colored: 'Colored', white: 'White', dark: 'Dark' };
const PATIENT_OPTIONS: Array<{ value: ThemePreference; label: string }> = [
  { value: 'system', label: 'System' },
  { value: 'light', label: 'Light' },
  { value: 'dark', label: 'Dark' },
  { value: 'colored', label: 'Colored' },
];

const SWATCH: Record<PanelTheme, string> = {
  colored: 'bg-primary',
  white: 'border border-border bg-surface',
  dark: 'bg-foreground',
};

type PatientManager = {
  setTheme: (theme: string) => string;
  getTheme: () => string;
  getPreference?: () => string;
  preference?: string;
};

function patientManager(): PatientManager | undefined {
  return window.theralinkPatientTheme as PatientManager | undefined;
}

export function visualTheme(preference: string): VisualTheme {
  if (preference === 'system') {
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'white';
  }
  if (preference === 'light' || preference === 'white') {
    return 'white';
  }
  if (preference === 'dark') {
    return 'dark';
  }
  return 'colored';
}

export function writeDataTheme(visual: VisualTheme): void {
  document.documentElement.setAttribute('data-theme', visual);
  document.documentElement.style.colorScheme = visual === 'dark' ? 'dark' : 'light';
}

function readPreference(): ThemePreference {
  const current = patientManager()?.getPreference?.() ?? patientManager()?.preference ?? 'colored';
  return current === 'system' || current === 'light' || current === 'dark' || current === 'colored' ? current : 'colored';
}

export function ThemeSelector({ panel }: { panel: 'physio' | 'patient' }) {
  if (panel === 'physio') {
    return <PhysioThemeSelector />;
  }
  return <PatientThemeSelector />;
}

function PhysioThemeSelector() {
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
    writeDataTheme(value);
    setTheme(value);
    api.put<{ data: { theme: PanelTheme } }>('/physio/panel-theme', { theme: value }).catch((error: unknown) => {
      if (isAxiosError(error)) {
        writeDataTheme(previous);
        setTheme(previous);
        toast({ title: 'Theme save failed', body: 'Something went wrong while saving your theme. Please try again.', status: 'danger' });
      }
    });
  };

  return (
    <div className="relative" aria-label="Panel theme" ref={rootRef}>
      <Button variant="secondary" size="sm" type="button" onClick={() => setOpen((value) => !value)} aria-expanded={open} aria-haspopup="menu">
        {PHYSIO_LABELS[theme] ?? 'Colored'}
      </Button>
      {open && (
        <div className="absolute right-0 z-50 mt-2 min-w-40 rounded-control border border-border bg-surface p-1 shadow-card" role="menu">
          {PANEL_THEMES.map((value) => (
            <Button key={value} variant={theme === value ? 'primary' : 'ghost'} size="sm" type="button" onClick={() => apply(value)} role="menuitemradio" aria-checked={theme === value}>
              <span className={`size-3 shrink-0 rounded-full ${SWATCH[value]}`} aria-hidden="true" />
              {PHYSIO_LABELS[value]}
            </Button>
          ))}
        </div>
      )}
    </div>
  );
}

function PatientThemeSelector() {
  const [preference, setPreference] = useState<ThemePreference>(readPreference);

  useEffect(() => {
    const onApplied = (event: Event) => {
      const next = (event as CustomEvent<{ preference?: string }>).detail?.preference;
      setPreference(next === 'system' || next === 'light' || next === 'dark' || next === 'colored' ? next : 'colored');
    };
    document.addEventListener('patient-theme-applied', onApplied);
    return () => document.removeEventListener('patient-theme-applied', onApplied);
  }, []);

  useEffect(() => {
    if (preference !== 'system') {
      return;
    }
    const media = window.matchMedia('(prefers-color-scheme: dark)');
    const onChange = () => writeDataTheme(media.matches ? 'dark' : 'white');
    media.addEventListener('change', onChange);
    return () => media.removeEventListener('change', onChange);
  }, [preference]);

  const apply = (value: ThemePreference) => {
    const previous = preference;
    if (value === previous) {
      return;
    }
    setPreference(value);
    writeDataTheme(visualTheme(value));
    patientManager()?.setTheme(value);
    api.put('/patient/theme', { theme: value }).catch((error: unknown) => {
      if (isAxiosError(error)) {
        writeDataTheme(visualTheme(previous));
        patientManager()?.setTheme(previous);
        setPreference(previous);
        toast({ title: 'Theme save failed', body: 'Something went wrong while saving your theme. Please try again.', status: 'danger' });
      }
    });
  };

  return (
    <div className="grid grid-cols-2 gap-1 p-1" role="group" aria-label="Theme">
      {PATIENT_OPTIONS.map((option) => (
        <Button key={option.value} variant={preference === option.value ? 'primary' : 'secondary'} size="sm" type="button" aria-pressed={preference === option.value} onClick={() => apply(option.value)}>
          {option.label}
        </Button>
      ))}
    </div>
  );
}
