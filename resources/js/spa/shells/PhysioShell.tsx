import { useEffect, useMemo } from 'react';
import { useLocation } from 'react-router-dom';
import { Icon, SparklesIcon } from '@/components/common/icons';
import { Button } from '@/components/common/Button';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { localizeShell } from '../lib/shell/localizeShell';
import { shellPath, pathMatches } from '../lib/shell/paths';
import type { ShellData } from '../lib/shell/types';
import { useTheme } from '../lib/theme/useTheme';
import { bindFirstLetterCapitalize } from '../lib/uiPrefs/firstLetterCapitalize';
import { AppShell } from './shared/AppShell';
import { PlanLockProvider } from './shared/PlanLockDialog';
import { ShellFrame } from './shared/ShellFrame';
import { ThemeSelector } from './shared/ThemeSelector';
import { BriefUsageMeter } from './physio/BriefUsageMeter';
import { LocaleMenuOptions } from './physio/LocaleToggle';
import { GlobalPopups, openDailyBriefing } from './physio/GlobalPopups';
import { ReadOnlyBanner } from './physio/ReadOnlyBanner';
import { t } from '@/lib/i18n/t';
import { ReadOnlyProvider } from './physio/ReadOnlyProvider';
import { DropdownMenuSeparator } from '@/components/common/DropdownMenu';

/** Production Daily briefing button: --shell-icon-btn square, --shell-icon-btn-glyph sparkles, desktop only (from 1024px). */
const BRIEFING_BUTTON = 'flex max-lg:hidden [&>button]:size-(--shell-icon-btn) [&>button]:rounded-(--shell-icon-btn-radius) [&>button_svg]:size-(--shell-icon-btn-glyph)!';

/** Physio chrome. Brief usage, the daily briefing, the theme control, and the global popups are the extras. */
export function PhysioShell() {
  return (
    <ShellFrame panel="physio" brand="TheraLink">
      {(shell) => <PhysioChrome shell={shell} />}
    </ShellFrame>
  );
}

function PhysioChrome({ shell: apiShell }: { shell: ShellData }) {
  const { locale } = useLocale();
  const shell = useMemo(() => localizeShell(apiShell, locale), [apiShell, locale]);
  const path = shellPath(useLocation().pathname);
  const { theme } = useTheme('physio');
  // The calendar uses the whole vertical workspace; it keeps the sidebar but drops the top chrome.
  const appointments = pathMatches('/physio-dashboard/appointments', path);
  const fullBleed = appointments || pathMatches('/physio-dashboard/templates/create', path);
  const compactHeader = pathMatches('/physio-dashboard/templates/create', path);
  const patientFlow = pathMatches('/physio-dashboard/patients', path) || pathMatches('/physio-dashboard/patients/*', path);

  useEffect(() => bindFirstLetterCapitalize(), []);

  return (
    <ReadOnlyProvider>
      <PlanLockProvider>
        <AppShell
          shell={shell}
          width={fullBleed ? 'full' : 'wide'}
          showSearch
          header={appointments ? 'none' : compactHeader ? 'compact' : 'full'}
          variant="inset"
          theme={theme}
          patientFlow={patientFlow}
          fill={pathMatches('/physio-dashboard/appointments', path)}
          sidebarExtra={<BriefUsageMeter />}
          mobile="more"
          mobilePrimary={['/physio-dashboard', '/physio-dashboard/patients', '/physio-dashboard/appointments']}
          homeLabel={t('physio.shell_physio_shell.home')}
          sidebarToggle="sidebar"
          tabletCollapsed
          headerEnd={
            <div className={BRIEFING_BUTTON}>
              <Button writes variant="ghost" size="sm" iconOnly aria-label={t('physio.shell_physio_shell.daily_briefing')} title={t('physio.shell_physio_shell.daily_briefing')} onClick={openDailyBriefing} icon={<Icon icon={SparklesIcon} />}>{t('physio.shell_physio_shell.daily_briefing')}</Button>
            </div>
          }
          accountBefore={
            <>
              <LocaleMenuOptions />
              <DropdownMenuSeparator />
              <ThemeSelector panel="physio" inMenu />
            </>
          }
          notice={<ReadOnlyBanner />}
        />
        <GlobalPopups />
      </PlanLockProvider>
    </ReadOnlyProvider>
  );
}
