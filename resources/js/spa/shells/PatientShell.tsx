import { DropdownMenuLinkItem } from '@/components/common/DropdownMenu';
import type { ShellData } from '../lib/shell/types';
import { useTheme } from '../lib/theme/useTheme';
import { AppShell } from './shared/AppShell';
import { ShellFrame } from './shared/ShellFrame';
import { ShellLink } from './shared/ShellLink';
import { ThemeSelector } from './shared/ThemeSelector';
import { t } from '@/lib/i18n/t';

/** Patient chrome. The treatment label, profile link, and theme control are the extras. */
export function PatientShell() {
  return (
    <ShellFrame panel="patient" brand="TheraLink · Patient Portal">
      {(shell) => <PatientChrome shell={shell} />}
    </ShellFrame>
  );
}

function relabelPatient(label: string): string {
  return label === 'Patient' ? 'Your treatment' : label;
}

function PatientChrome({ shell }: { shell: ShellData }) {
  const { theme } = useTheme('patient');

  return (
    <AppShell
      shell={shell}
      width="default"
      theme={theme}
      mobile="all"
      homeLabel={t('portal.patient_shell.treatment')}
      relabel={relabelPatient}
      headerStart={
        <ShellLink href={shell.urls.dashboard} className="min-w-0 truncate text-control font-medium md:hidden">{t('patient.shell_patient_shell.theralink')}<span className="font-normal text-muted-foreground">{t('patient.shell_patient_shell.your_treatment_portal')}</span>
        </ShellLink>
      }
      accountBefore={
        <>
          <ThemeSelector panel="patient" />
          {shell.urls.settings ? (
            <DropdownMenuLinkItem>
              <ShellLink href={shell.urls.settings}>{t('patient.shell_patient_shell.profile_appearance')}</ShellLink>
            </DropdownMenuLinkItem>
          ) : null}
        </>
      }
    />
  );
}
