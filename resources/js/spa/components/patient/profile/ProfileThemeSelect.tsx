import { useEffect, useRef, useState } from 'react';
import { useSavePatientTheme, type PatientThemePreference } from '@/lib/api/shared/shell';
import { visualTheme, writeDataTheme } from '@/shells/shared/ThemeSelector';
import { t } from '@/lib/i18n/t';
import { ChevronDownGlyph, ThemeCheckGlyph } from '@/components/common/icons/custom/PatientProfileIcons';
import { themeChevronClass, themeDropdownClass, themeLabelClass, themeSelectorClass, themeTriggerClass } from './profileClasses';

/**
 * The production appearance control (resources/views/livewire/patient-theme-selector.blade.php): a "Theme" label and a
 * dropdown of Colored / White / Dark. It saves through the same patient-theme API and boot script as the shell's selector,
 * which this page does not use because the shell's inline form is a four-way segmented control.
 */
type Visual = 'colored' | 'white' | 'dark';

const THEMES: Array<{ value: Visual; preference: PatientThemePreference }> = [
  { value: 'colored', preference: 'colored' },
  { value: 'white', preference: 'light' },
  { value: 'dark', preference: 'dark' },
];

type Manager = { setTheme: (theme: string) => string; getPreference?: () => string; preference?: string };

const manager = (): Manager | undefined => window.theralinkPatientTheme as Manager | undefined;

function readPreference(): PatientThemePreference {
  const current = manager()?.getPreference?.() ?? manager()?.preference ?? 'colored';
  return current === 'system' || current === 'light' || current === 'dark' || current === 'colored' ? current : 'colored';
}

const label = (value: Visual): string =>
  value === 'colored' ? t('patient.profile_page.theme_colored') : value === 'white' ? t('patient.profile_page.theme_white') : t('patient.profile_page.theme_dark');

export function ProfileThemeSelect() {
  const [preference, setPreference] = useState<PatientThemePreference>(readPreference);
  const [open, setOpen] = useState(false);
  const root = useRef<HTMLDivElement>(null);
  const save = useSavePatientTheme();
  const current = visualTheme(preference) as Visual;

  useEffect(() => {
    const onApplied = (event: Event) => {
      const next = (event as CustomEvent<{ preference?: string }>).detail?.preference;
      setPreference(next === 'system' || next === 'light' || next === 'dark' || next === 'colored' ? next : 'colored');
    };
    document.addEventListener('patient-theme-applied', onApplied);
    return () => document.removeEventListener('patient-theme-applied', onApplied);
  }, []);

  useEffect(() => {
    if (!open) {
      return;
    }
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpen(false);
      }
    };
    const onPointer = (event: MouseEvent) => {
      if (root.current && !root.current.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener('keydown', onKey);
    document.addEventListener('mousedown', onPointer);
    return () => {
      document.removeEventListener('keydown', onKey);
      document.removeEventListener('mousedown', onPointer);
    };
  }, [open]);

  const apply = (next: PatientThemePreference) => {
    const previous = preference;
    setOpen(false);
    if (next === previous) {
      return;
    }
    setPreference(next);
    writeDataTheme(visualTheme(next));
    manager()?.setTheme(next);
    save.mutateAsync(next).catch(() => {
      writeDataTheme(visualTheme(previous));
      manager()?.setTheme(previous);
      setPreference(previous);
    });
  };

  return (
    <div className={themeSelectorClass} ref={root} aria-label={t('patient.profile_page.panel_theme')}>
      <span className={themeLabelClass}>
        {t('patient.profile_page.theme')}
      </span>
      <div className={themeDropdownClass}>
        <button type="button" className={themeTriggerClass} aria-haspopup="menu" aria-expanded={open} onClick={() => setOpen((value) => !value)}>
          <span className="truncate">{label(current)}</span>
          <span className={themeChevronClass}><ChevronDownGlyph /></span>
        </button>
        {open ? (
          <div className="patient-theme-selector__menu" role="menu">
            {THEMES.map((theme) => (
              <button
                key={theme.value}
                type="button"
                role="menuitemradio"
                aria-checked={current === theme.value}
                className={`patient-theme-selector__menu-item${current === theme.value ? ' is-active' : ''}`}
                onClick={() => apply(theme.preference)}
              >
                <span className={`patient-theme-selector__swatch patient-theme-selector__swatch--${theme.value}`} aria-hidden="true" />
                <span className="patient-theme-selector__item-label">{label(theme.value)}</span>
                <span className="patient-theme-selector__check"><ThemeCheckGlyph /></span>
              </button>
            ))}
          </div>
        ) : null}
      </div>
    </div>
  );
}
