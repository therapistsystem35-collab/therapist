import { useEffect } from 'react';
import { useLocation } from 'react-router-dom';
import { Icon, SparklesIcon } from '@/components/common/icons';
import { Button } from '@/components/common/Button';
import { shellPath, pathMatches } from '../lib/shell/paths';
import type { ShellData } from '../lib/shell/types';
import { useTheme } from '../lib/theme/useTheme';
import { bindFirstLetterCapitalize } from '../lib/uiPrefs/firstLetterCapitalize';
import { AppShell } from './shared/AppShell';
import { ShellFrame } from './shared/ShellFrame';
import { ThemeSelector } from './shared/ThemeSelector';
import { BriefUsageMeter } from './physio/BriefUsageMeter';
import { GlobalPopups, openDailyBriefing } from './physio/GlobalPopups';
import { t } from '@/lib/i18n/t';

/** Physio chrome. Brief usage, the daily briefing, the theme control, and the global popups are the extras. */
export function PhysioShell() {
  return (
    <ShellFrame panel="physio" brand="TheraLink">
      {(shell) => <PhysioChrome shell={shell} />}
    </ShellFrame>
  );
}

function PhysioChrome({ shell }: { shell: ShellData }) {
  const path = shellPath(useLocation().pathname);
  const { theme } = useTheme('physio');
  // Appointments and the template editor need the full-bleed column; only the editor drops to the
  // compact header. Appointments keeps the same full shell header as every other physio page.
  const fullBleed = pathMatches('/physio-dashboard/appointments', path) || pathMatches('/physio-dashboard/templates/create', path);
  const compactHeader = pathMatches('/physio-dashboard/templates/create', path);
  const patientFlow = pathMatches('/physio-dashboard/patients', path) || pathMatches('/physio-dashboard/patients/*', path);

  useEffect(() => bindFirstLetterCapitalize(), []);

  return (
    <>
      <AppShell
        shell={shell}
        width={fullBleed ? 'full' : 'wide'}
        showSearch
        header={compactHeader ? 'compact' : 'full'}
        variant="inset"
        theme={theme}
        patientFlow={patientFlow}
        fill={pathMatches('/physio-dashboard/appointments', path)}
        sidebarExtra={<BriefUsageMeter />}
        mobile="more"
        mobilePrimary={['/physio-dashboard', '/physio-dashboard/patients', '/physio-dashboard/appointments']}
        headerEnd={
          <Button variant="ghost" size="sm" iconOnly aria-label={t('physio.shell_physio_shell.daily_briefing')} title={t('physio.shell_physio_shell.daily_briefing')} onClick={openDailyBriefing} icon={<Icon icon={SparklesIcon} />}>{t('physio.shell_physio_shell.daily_briefing')}</Button>
        }
        accountBefore={<ThemeSelector panel="physio" />}
      />
      <GlobalPopups />
    </>
  );
}
