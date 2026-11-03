import type { ShellData } from '../lib/shell/types';
import { useTheme } from '../lib/theme/useTheme';
import { AppShell } from './shared/AppShell';
import { ShellFrame } from './shared/ShellFrame';
import { ShellLink } from './shared/ShellLink';
import { ThemeSelector } from './shared/ThemeSelector';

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
      homeLabel="Treatment"
      relabel={relabelPatient}
      headerStart={
        <ShellLink href={shell.urls.dashboard} className="min-w-0 truncate text-control font-medium md:hidden">
          TheraLink <span className="font-normal text-muted-foreground">Your treatment portal</span>
        </ShellLink>
      }
      accountBefore={
        <>
          <ThemeSelector panel="patient" />
          {shell.urls.settings ? (
            <ShellLink href={shell.urls.settings} role="menuitem" className="block rounded-control px-3 py-2 text-control text-foreground hover:bg-[color-mix(in_srgb,var(--muted-foreground)_12%,transparent)]">
              Profile & appearance
            </ShellLink>
          ) : null}
        </>
      }
    />
  );
}
