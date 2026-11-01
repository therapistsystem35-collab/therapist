import type { CSSProperties } from 'react';
import { Outlet } from 'react-router-dom';
import { Separator } from '../components/laralcn/Separator';
import { Sidebar, SidebarContent, SidebarProvider, SidebarRail, SidebarTrigger } from '../components/laralcn/Sidebar';
import { headerCrumbs, useCurrentPageMeta } from '../lib/shell/pageMeta';
import type { ShellData } from '../lib/shell/types';
import { useTheme } from '../lib/theme/useTheme';
import { AccountMenu } from './shared/AccountMenu';
import { FilamentMain } from './shared/FilamentMain';
import { HeaderBreadcrumb } from './shared/HeaderBreadcrumb';
import { ShellFrame } from './shared/ShellFrame';
import { ShellLink } from './shared/ShellLink';
import { SidebarAccountFooter } from './shared/SidebarAccountFooter';
import { SidebarBrandHeader } from './shared/SidebarBrandHeader';
import { SidebarNavGroups } from './shared/SidebarNavGroups';
import { PatientMobileNav } from './patient/PatientMobileNav';
import { PatientThemeSelector } from './patient/ThemeSelector';

/**
 * Patient shell — filament/patient/laralcn/shell-open.blade.php + shell-close.
 * 15rem sidebar, no page search, "Your treatment" for the "Patient" crumb, Profile & appearance
 * in the account menu, bottom mobile nav, theme on `data-patient-laralcn-shell`.
 */
const WIDTH = { '--sidebar-width': '15rem', '--sidebar-width-icon': '3rem', '--sidebar-width-mobile': '18rem' } as CSSProperties;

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
  const crumbs = headerCrumbs(useCurrentPageMeta(), shell.panel_label);

  return (
    <div className="fi-layout">
      <div className="patient-laralcn-shell" data-patient-laralcn-shell data-theme={theme}>
        <SidebarProvider cookieName="patient_sidebar_state">
          <div className="patient-laralcn-shell__provider group/sidebar-wrapper flex min-h-svh w-full" style={WIDTH}>
            <Sidebar>
              <SidebarBrandHeader shell={shell} />
              <SidebarContent>
                <SidebarNavGroups shell={shell} />
              </SidebarContent>
              <SidebarAccountFooter shell={shell} />
              <SidebarRail />
            </Sidebar>

            <div className="patient-laralcn-shell__inset relative flex min-h-svh flex-1 flex-col bg-background min-w-0">
              <header className="patient-laralcn-shell__header relative flex shrink-0 items-center gap-2 border-b border-border">
                <div className="flex min-w-0 flex-1 items-center gap-2 pr-2">
                  <SidebarTrigger className="laralcn-shell-header-trigger -ml-1" />
                  <Separator orientation="vertical" className="laralcn-shell-header-separator mr-1 h-4" />
                  <ShellLink href={shell.urls.dashboard} className="pt-mobile-brand">
                    TheraLink <span>Your treatment portal</span>
                  </ShellLink>
                  <HeaderBreadcrumb
                    crumbs={crumbs}
                    className="pt-header-breadcrumb min-w-0"
                    collapsibleClass="patient-laralcn-shell__breadcrumb-collapsible"
                    separatorClass="patient-laralcn-shell__breadcrumb-collapsible"
                    relabel={relabelPatient}
                  />
                </div>

                <div className="patient-laralcn-shell__header-end">
                  <div className="patient-laralcn-shell__header-account">
                    <AccountMenu
                      buttonClassName="inline-flex size-8 shrink-0 items-center justify-center rounded-full outline-none ring-offset-background transition-opacity hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring"
                      avatarClassName="size-8"
                      name={shell.user.name}
                      avatarUrl={shell.user.avatar_url}
                      logoutUrl={shell.urls.logout}
                      menuClassName="min-w-[14rem]"
                      before={
                        <>
                          <PatientThemeSelector />
                          {shell.urls.settings ? (
                            <ShellLink href={shell.urls.settings} className="pt-account-link" role="menuitem">
                              Profile & appearance
                            </ShellLink>
                          ) : null}
                        </>
                      }
                    />
                  </div>
                </div>
              </header>

              <PatientMobileNav shell={shell} />

              <div className="patient-laralcn-shell__body flex flex-1 flex-col min-h-0">
                <FilamentMain width="7xl">
                  <div className="tl-shell-content">
                    <Outlet />
                  </div>
                </FilamentMain>
              </div>
            </div>
          </div>
        </SidebarProvider>
      </div>
    </div>
  );
}
