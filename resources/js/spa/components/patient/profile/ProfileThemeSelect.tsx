import { ChevronDownIcon } from '@/components/common/icons';
import { useEffect, useState } from 'react';
import { useSavePatientTheme, type PatientThemePreference } from '@/lib/api/shared/shell';
import { useMediaQuery } from '@/lib/hooks/useMediaQuery';
import { PATIENT_PHONE_QUERY, patientVisualTheme } from '@/lib/theme/patientTheme';
import { visualTheme, writeDataTheme } from '@/shells/shared/ThemeSelector';
import { t } from '@/lib/i18n/t';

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
  value === 'colored'
    ? t('patient.profile_page.theme_colored')
    : value === 'white'
      ? t('patient.profile_page.theme_white')
      : t('patient.profile_page.theme_dark');

export function ProfileThemeSelect() {
  const [preference, setPreference] = useState<PatientThemePreference>(readPreference);
  const save = useSavePatientTheme();
  const phone = useMediaQuery(PATIENT_PHONE_QUERY);
  const prefersDark = useMediaQuery('(prefers-color-scheme: dark)');
  const current = patientVisualTheme(preference, phone, prefersDark);
  const options = phone ? THEMES.filter((theme) => theme.value !== 'colored') : THEMES;

  useEffect(() => {
    const onApplied = (event: Event) => {
      const next = (event as CustomEvent<{ preference?: string }>).detail?.preference;
      setPreference(next === 'system' || next === 'light' || next === 'dark' || next === 'colored' ? next : 'colored');
    };
    document.addEventListener('patient-theme-applied', onApplied);
    return () => document.removeEventListener('patient-theme-applied', onApplied);
  }, []);

  const apply = (next: PatientThemePreference) => {
    const previous = preference;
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
    <span className="pt-setting-value">
      {label(current)} <ChevronDownIcon aria-hidden="true" size={17} />
      <select
        aria-label={t('patient.profile_page.appearance')}
        disabled={save.isPending}
        value={current}
        onChange={(event) => {
          const theme = options.find((item) => item.value === event.target.value);
          if (theme) apply(theme.preference);
        }}
      >
        {options.map((theme) => (
          <option key={theme.value} value={theme.value}>
            {label(theme.value)}
          </option>
        ))}
      </select>
    </span>
  );
}
