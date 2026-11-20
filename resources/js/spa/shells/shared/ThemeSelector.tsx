import { useEffect, useId, useState } from 'react';
import { CheckIcon, ChevronDownIcon, Icon } from '@/components/common/icons';
import { DropdownMenuRadioGroup } from '@/components/common/DropdownMenu';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuRadioGroup as MenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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

const PHYSIO_LABELS: Record<PanelTheme, string> = { colored: 'Colored', white: 'White', dark: 'Dark' };
const PATIENT_OPTIONS: Array<{ value: ThemePreference; label: string }> = [
  { value: 'system', get label() { return t('portal.shared_theme_selector.system'); } },
  { value: 'light', get label() { return t('portal.shared_theme_selector.light'); } },
  { value: 'dark', get label() { return t('portal.shared_theme_selector.dark'); } },
  { value: 'colored', get label() { return t('portal.shared_theme_selector.colored'); } },
];

const SWATCH: Record<PanelTheme, string> = {
  colored: 'bg-primary',
  white: 'border border-border bg-background',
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

/** `inline` is the Patient control outside a menu (the profile page): a segmented control instead of menu items. */
export function ThemeSelector({ panel, inline = false }: { panel: 'physio' | 'patient'; inline?: boolean }) {
  if (panel === 'physio') {
    return <PhysioThemeSelector />;
  }
  return <PatientThemeSelector inline={inline} />;
}

/** Menu rows read the --shell-theme-* sizes; the checked one takes the accent. The kit's own indicator is hidden: the row ends in a check. */
const TRIGGER_CLASS =
  'group inline-flex h-(--shell-theme-h) min-w-(--shell-theme-min-w) items-center justify-between gap-2 rounded-(--shell-theme-radius) border border-control-border bg-background ps-(--shell-theme-pad-s) pe-(--shell-theme-pad-e) text-(length:--shell-theme-font) font-semibold text-foreground outline-none hover:border-primary/35 focus-visible:ring-[3px] focus-visible:ring-ring/50 data-[state=open]:border-primary/45';
const MENU_CLASS = 'w-(--shell-theme-menu-w) min-w-0 rounded-(--shell-theme-menu-radius) p-(--shell-theme-menu-pad) shadow-overlay';
const ITEM_CLASS =
  'group/item min-h-(--shell-theme-item-min-h) gap-2 rounded-sm px-(--shell-theme-item-pad-x) py-(--shell-theme-item-pad-y) text-(length:--shell-theme-item-font) font-semibold text-muted-foreground focus:bg-primary/10 focus:text-foreground data-[state=checked]:bg-primary/11 data-[state=checked]:text-primary-ink [&>span:first-child]:hidden';

function PhysioThemeSelector() {
  const { theme, setTheme } = useTheme('physio');
  const save = useSavePhysioPanelTheme();
  const labelId = useId();
  const triggerId = useId();

  const apply = (value: PanelTheme) => {
    const previous = theme;
    if (value === previous) {
      return;
    }
    writeDataTheme(value);
    setTheme(value);
    save.mutateAsync(value).catch(() => {
      writeDataTheme(previous);
      setTheme(previous);
    });
  };

  return (
    <div className="inline-flex min-w-0 shrink items-center gap-(--shell-theme-gap)">
      <span id={labelId} className="text-(length:--shell-theme-label-font) font-semibold tracking-[0.04em] whitespace-nowrap text-muted-foreground uppercase max-[60rem]:hidden">
        {t('physio.shell_physio_shell.theme')}
      </span>
      <DropdownMenu modal={false}>
        <DropdownMenuTrigger id={triggerId} aria-labelledby={`${labelId} ${triggerId}`} className={TRIGGER_CLASS}>
          <span className="truncate">{PHYSIO_LABELS[theme]}</span>
          <span className="text-muted-foreground transition-transform group-data-[state=open]:rotate-180"><Icon icon={ChevronDownIcon} /></span>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" aria-label={t('portal.shells_shared_theme_selector.panel_theme')} className={MENU_CLASS}>
          <MenuRadioGroup value={theme} onValueChange={(next) => apply(next as PanelTheme)}>
            {PANEL_THEMES.map((value) => (
              <DropdownMenuRadioItem key={value} value={value} className={ITEM_CLASS}>
                <span className={`size-3 shrink-0 rounded-full ${SWATCH[value]}`} aria-hidden="true" />
                <span className="flex-1">{PHYSIO_LABELS[value]}</span>
                <span className="invisible group-data-[state=checked]/item:visible"><Icon icon={CheckIcon} /></span>
              </DropdownMenuRadioItem>
            ))}
          </MenuRadioGroup>
        </DropdownMenuContent>
      </DropdownMenu>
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
