import { useEffect, type CSSProperties } from 'react';
import { Outlet, useLocation } from 'react-router-dom';
import { SparklesIcon } from '@heroicons/react/24/outline';
import { Separator } from '../components/laralcn/Separator';
import { Sidebar, SidebarContent, SidebarProvider, SidebarRail, SidebarTrigger } from '../components/laralcn/Sidebar';
import { filamentPath, pathMatches } from '../lib/shell/paths';
import { headerCrumbs, useCurrentPageMeta } from '../lib/shell/pageMeta';
import type { ShellData } from '../lib/shell/types';
import { useTheme } from '../lib/theme/useTheme';
import { bindFirstLetterCapitalize } from '../lib/uiPrefs/firstLetterCapitalize';
import { AccountMenu } from './shared/AccountMenu';
import { FilamentMain } from './shared/FilamentMain';
import { HeaderBreadcrumb } from './shared/HeaderBreadcrumb';
import { PanelPageSearch } from './shared/PanelPageSearch';
import { ShellFrame } from './shared/ShellFrame';
import { SidebarAccountFooter } from './shared/SidebarAccountFooter';
import { SidebarBrandHeader } from './shared/SidebarBrandHeader';
import { SidebarNavGroups } from './shared/SidebarNavGroups';
import { BriefUsageMeter } from './physio/BriefUsageMeter';
import { GlobalPopups, openDailyBriefing } from './physio/GlobalPopups';
import { PhysioMobileNav } from './physio/PhysioMobileNav';
import { ThemeSelector } from './physio/ThemeSelector';

/**
 * Physio shell — filament/physio/laralcn/shell-open.blade.php + shell-close.
 * Themes (colored / white / dark), immersive pages (appointments, template builder), patient-flow
 * attribute, mobile nav, brief-usage meter, and the BODY_END popups (referral gift → expiry → briefing).
 */
const WIDTH = { '--sidebar-width': '16rem', '--sidebar-width-icon': '3rem', '--sidebar-width-mobile': '18rem' } as CSSProperties;

export function PhysioShell() {
  return (
    <ShellFrame panel="physio" brand="TheraLink">
      {(shell) => <PhysioChrome shell={shell} />}
    </ShellFrame>
  );
}

function PhysioChrome({ shell }: { shell: ShellData }) {
  const path = filamentPath(useLocation().pathname);
  const { theme } = useTheme('physio');
  const crumbs = headerCrumbs(useCurrentPageMeta(), shell.panel_label);
  const immersive = pathMatches('/physio-dashboard/appointments', path) || pathMatches('/physio-dashboard/templates/create', path);
  const patientFlow = pathMatches('/physio-dashboard/patients', path) || pathMatches('/physio-dashboard/patients/*', path);

  useEffect(() => bindFirstLetterCapitalize(), []);

  return (
    <>
      <div className="fi-layout">
        <div className="physio-laralcn-shell" data-physio-laralcn-shell data-theme={theme}>
          <SidebarProvider cookieName="sidebar_state">
            <div className="physio-laralcn-shell__provider group/sidebar-wrapper flex w-full" style={WIDTH}>
              <div className="physio-laralcn-sidebar-scope">
                <Sidebar>
                  <SidebarBrandHeader shell={shell} />
                  <SidebarContent>
                    <SidebarNavGroups shell={shell} />
                  </SidebarContent>
                  <div className="physio-brief-usage-slot">
                    <BriefUsageMeter />
                  </div>
                  <SidebarAccountFooter shell={shell} />
                  <SidebarRail />
                </Sidebar>
                <PhysioMobileNav shell={shell} />
              </div>

              <div className="physio-laralcn-shell__inset relative flex flex-1 flex-col min-w-0" {...(patientFlow ? { 'data-physio-patient-flow': '' } : {})}>
                {!immersive && (
                  <header className="physio-laralcn-shell__header shrink-0 border-b border-border">
                    <div className="physio-laralcn-shell__header-start">
                      <SidebarTrigger className="laralcn-shell-header-trigger -ml-1" />
                      <Separator orientation="vertical" className="laralcn-shell-header-separator mr-1 h-4" />
                      <HeaderBreadcrumb
                        crumbs={crumbs}
                        className="min-w-0"
                        collapsibleClass="physio-laralcn-shell__breadcrumb-collapsible"
                        separatorClass="physio-laralcn-shell__breadcrumb-collapsible"
                      />
                    </div>

                    <PanelPageSearch shell={shell} />

                    <div className="physio-laralcn-shell__header-end">
                      <button type="button" className="physio-daily-briefing-trigger" aria-label="Daily briefing" title="Daily briefing" onClick={openDailyBriefing}>
                        <SparklesIcon className="size-4" />
                      </button>
                      <ThemeSelector />
                      <div className="physio-laralcn-shell__header-account">
                        <AccountMenu
                          buttonClassName="physio-laralcn-shell__header-avatar-btn"
                          avatarClassName="physio-laralcn-shell__header-avatar size-8"
                          fallbackClassName="physio-theme-avatar-fallback"
                          name={shell.user.name}
                          avatarUrl={shell.user.avatar_url}
                          logoutUrl={shell.urls.logout}
                        />
                      </div>
                    </div>
                  </header>
                )}

                <div className="physio-laralcn-shell__body flex flex-1 flex-col min-h-0">
                  <FilamentMain width="none">
                    <div className="physio-page-shell tl-shell-content">
                      <Outlet />
                    </div>
                  </FilamentMain>
                </div>
              </div>
            </div>
          </SidebarProvider>
        </div>
      </div>
      <GlobalPopups />
    </>
  );
}
