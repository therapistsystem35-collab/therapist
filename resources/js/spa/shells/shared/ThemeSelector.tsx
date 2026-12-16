import { useReadOnly } from '@/components/common/readOnly';
import { useEffect, useId, useState } from 'react';
import { ChevronDownIcon, Icon, PaletteIcon } from '@/components/common/icons';
import { Button } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuRadioGroup } from '@/components/common/DropdownMenu';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { useSavePatientTheme, useSavePhysioPanelTheme, type PatientThemePreference } from '../../lib/api/shared/shell';
import { PANEL_THEMES, useTheme, type PanelTheme } from '../../lib/theme/useTheme';
import { t } from '@/lib/i18n/t';

/**
 * One theme control for Physio (Colored / White / Dark) and Patient
 * (System / Light / Dark / Colored). Physio is a labelled select in the top bar (the production look); Patient is a
 * radio group inside the account menu.
 * The visual theme is written to `document.documentElement[data-theme]` as colored, white, or dark.
 */

type ThemePreference = PatientThemePreference;
type VisualTheme = 'colored' | 'white' | 'dark';

const PHYSIO_LABELS: Record<PanelTheme, string> = {
  get colored() { return t('portal.shared_theme_selector.colored'); },
  get white() { return t('portal.shared_theme_selector.white'); },
  get dark() { return t('portal.shared_theme_selector.dark'); },
};
const PATIENT_OPTIONS: Array<{ value: ThemePreference; label: string }> = [
  { value: 'system', get label() { return t('portal.shared_theme_selector.system'); } },
  { value: 'light', get label() { return t('portal.shared_theme_selector.light'); } },
  { value: 'dark', get label() { return t('portal.shared_theme_selector.dark'); } },
  { value: 'colored', get label() { return t('portal.shared_theme_selector.colored'); } },
];

const SWATCH: Record<PanelTheme, string> = {
  colored: 'bg-linear-to-br from-[#2281bf] to-[#47ad95] ring-1 ring-black/5',
  white: 'border border-border bg-background',
  dark: 'bg-[#0f172a] ring-1 ring-white/10',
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

/** `inline` is the Patient control outside a menu (the profile page): a segmented control instead of menu items. */
export function ThemeSelector({ panel, inline = false, inMenu = false }: { panel: 'physio' | 'patient'; inline?: boolean; inMenu?: boolean }) {
  if (panel === 'physio') {
    return <PhysioThemeSelector inMenu={inMenu} />;
  }
  return <PatientThemeSelector inline={inline} />;
}

/** The kit Button takes no className, so the labelled trigger is styled from its wrapper (--shell-theme-* sizes). */
const TRIGGER_WRAP =
  'inline-flex min-w-0 [&>button]:h-(--shell-theme-h) [&>button]:min-w-(--shell-theme-min-w) [&>button]:justify-between [&>button]:gap-2 [&>button]:rounded-(--shell-theme-radius) [&>button]:border [&>button]:border-control-border [&>button]:bg-background [&>button]:ps-(--shell-theme-pad-s) [&>button]:pe-(--shell-theme-pad-e) [&>button]:text-(length:--shell-theme-font) [&>button]:font-semibold [&>button]:text-foreground [&>button]:shadow-none hover:[&>button]:border-primary/35 [&>button[data-state=open]]:border-primary/45 [&>button[data-state=open]_[data-chevron]]:rotate-180';

function PhysioThemeSelector({ inMenu }: { inMenu: boolean }) {
  const { theme, setTheme } = useTheme('physio');
  const save = useSavePhysioPanelTheme();
  // Theme is how the screen looks: it still switches when read only, it just is not saved.
  const readOnly = useReadOnly();
  const labelId = useId();
  const triggerId = useId();

  const apply = (value: PanelTheme) => {
    const previous = theme;
    if (value === previous) {
      return;
    }
    writeDataTheme(value);
    setTheme(value);
    if (readOnly) return;
    save.mutateAsync(value).catch(() => {
      writeDataTheme(previous);
      setTheme(previous);
    });
  };

  if (inMenu) {
    return (
      <DropdownMenuRadioGroup
        label={<span className="inline-flex items-center gap-2"><Icon icon={PaletteIcon} aria-hidden="true" />{t('physio.shell_physio_shell.theme')}</span>}
        value={theme}
        onChange={apply}
        options={PANEL_THEMES.map((value) => ({
          value,
          label: PHYSIO_LABELS[value],
          leading: <span className={`size-4 shrink-0 rounded-full ${SWATCH[value]}`} aria-hidden="true" />,
        }))}
      />
    );
  }

  return (
    <div className="inline-flex min-w-0 shrink items-center gap-(--shell-theme-gap)">
      <span id={labelId} className="text-(length:--shell-theme-label-font) font-semibold tracking-[0.04em] whitespace-nowrap text-muted-foreground uppercase max-[60rem]:hidden">
        {t('physio.shell_physio_shell.theme')}
      </span>
      <span className={TRIGGER_WRAP}>
        <DropdownMenu
          align="end"
          appearance="theme"
          label={t('portal.shells_shared_theme_selector.panel_theme')}
          trigger={
            <Button variant="secondary" size="sm" id={triggerId} aria-labelledby={`${labelId} ${triggerId}`}>
              <span className="truncate">{PHYSIO_LABELS[theme]}</span>
              <span data-chevron="" className="text-muted-foreground transition-transform"><Icon icon={ChevronDownIcon} /></span>
            </Button>
          }
        >
          <DropdownMenuRadioGroup
            value={theme}
            onChange={apply}
            options={PANEL_THEMES.map((value) => ({
              value,
              label: PHYSIO_LABELS[value],
              leading: <span className={`size-4 shrink-0 rounded-full ${SWATCH[value]}`} aria-hidden="true" />,
            }))}
          />
        </DropdownMenu>
      </span>
    </div>
  );
}

function PatientThemeSelector({ inline }: { inline: boolean }) {
  const [preference, setPreference] = useState<ThemePreference>(readPreference);
  const save = useSavePatientTheme();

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
    // Picking closes the account menu and unmounts this selector, so a mutate() onError would never run.
    save.mutateAsync(value).catch(() => {
      writeDataTheme(visualTheme(previous));
      patientManager()?.setTheme(previous);
      setPreference(previous);
    });
  };

  if (inline) {
    return <SegmentedControl label={t('portal.shells_shared_theme_selector.theme')} value={preference} onChange={(value) => apply(value as ThemePreference)} options={PATIENT_OPTIONS} />;
  }
  return <DropdownMenuRadioGroup label={t('portal.shells_shared_theme_selector.theme')} value={preference} onChange={apply} options={PATIENT_OPTIONS} />;
}
