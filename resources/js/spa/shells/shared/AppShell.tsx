import type { ReactNode } from 'react';
import { Outlet } from 'react-router-dom';
import { ContentLoader } from '@/components/common/loading/ContentLoader';
import { Button } from '@/components/common/Button';
import { Icon, PanelLeftIcon } from '@/components/common/icons';
import { Separator } from '@/components/common/Separator';
import { headerCrumbs, useCurrentPageMeta } from '../../lib/shell/pageMeta';
import type { ShellData } from '../../lib/shell/types';
import type { Panel } from '../../lib/spaConfig';
import { AccountMenu } from './AccountMenu';
import { HeaderBreadcrumb } from './HeaderBreadcrumb';
import { MobileNav } from './MobileNav';
import { PanelPageSearch } from './PanelPageSearch';
import { ShellChrome, useShellChrome } from './shellChrome';
import { SidebarAccountFooter } from './SidebarAccountFooter';
import { SidebarBrandHeader } from './SidebarBrandHeader';
import { SidebarNavGroups } from './SidebarNavGroups';
const COOKIE: Record<Panel, string> = {
  admin: 'admin_sidebar_state',
  physio: 'sidebar_state',
  patient: 'patient_sidebar_state',
};

/**
 * Shared panel chrome: sidebar, top bar, and the page column.
 * Each portal passes its nav (via shell data), brand, and the extras that belong only to that portal.
 * `wide` is the full column (Physio). `default` caps the page at 80rem (Patient and Admin).
 */
export function AppShell({
  shell,
  width = 'default',
  showSearch = false,
  showHeader = true,
  sidebarExtra,
  headerStart,
  headerEnd,
  accountBefore,
  relabel,
  mobile,
  mobilePrimary,
  homeLabel,
  contentClassName = 'tl-shell-content',
  patientFlow = false,
  theme,
}: {
  shell: ShellData;
  width?: 'default' | 'wide';
  showSearch?: boolean;
  showHeader?: boolean;
  sidebarExtra?: ReactNode;
  headerStart?: ReactNode;
  headerEnd?: ReactNode;
  accountBefore?: ReactNode;
  relabel?: (label: string) => string;
  mobile?: 'all' | 'more';
  mobilePrimary?: string[];
  homeLabel?: string;
  contentClassName?: string;
  patientFlow?: boolean;
  theme?: string;
}) {
  return (
    <ShellChrome cookieName={COOKIE[shell.panel]}>
      <AppShellLayout
        shell={shell}
        width={width}
        showSearch={showSearch}
        showHeader={showHeader}
        sidebarExtra={sidebarExtra}
        headerStart={headerStart}
        headerEnd={headerEnd}
        accountBefore={accountBefore}
        relabel={relabel}
        mobile={mobile}
        mobilePrimary={mobilePrimary}
        homeLabel={homeLabel}
        contentClassName={contentClassName}
        patientFlow={patientFlow}
        theme={theme}
      />
    </ShellChrome>
  );
}

function AppShellLayout(props: {
  shell: ShellData;
  width: 'default' | 'wide';
  showSearch: boolean;
  showHeader: boolean;
  sidebarExtra?: ReactNode;
  headerStart?: ReactNode;
  headerEnd?: ReactNode;
  accountBefore?: ReactNode;
  relabel?: (label: string) => string;
  mobile?: 'all' | 'more';
  mobilePrimary?: string[];
  homeLabel?: string;
  contentClassName: string;
  patientFlow: boolean;
  theme?: string;
}) {
  const { shell, width, showSearch, showHeader, sidebarExtra, headerStart, headerEnd, accountBefore, relabel, mobile, mobilePrimary, homeLabel, contentClassName, patientFlow, theme } = props;
  const { collapsed, isMobile, openMobile, setOpenMobile, toggleSidebar } = useShellChrome();
  const crumbs = headerCrumbs(useCurrentPageMeta(), shell.panel_label);

  return (
    <div className="flex h-svh w-full overflow-hidden bg-surface text-foreground" data-shell data-theme={theme}>
        {isMobile && openMobile ? <div className="fixed inset-0 z-30 bg-[color-mix(in_srgb,black_45%,transparent)] md:hidden" onClick={() => setOpenMobile(false)} /> : null}

        <aside
          data-shell-sidebar
          className={`flex h-full shrink-0 flex-col border-r border-[color:var(--sidebar-border,var(--border))] bg-[var(--sidebar,var(--background))] text-[var(--sidebar-foreground,inherit)] ${
            isMobile ? `fixed inset-y-0 left-0 z-40 w-72 ${openMobile ? 'translate-x-0' : '-translate-x-full'}` : collapsed ? 'w-12' : 'w-64'
          }`}
        >
          <SidebarBrandHeader shell={shell} />
          <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain">
            <SidebarNavGroups shell={shell} />
          </div>
          {!collapsed && sidebarExtra ? <div className="shrink-0 px-2">{sidebarExtra}</div> : null}
          <div className="shrink-0">
            <SidebarAccountFooter shell={shell} />
          </div>
        </aside>

        <div
          data-shell-main
          className="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden bg-surface"
          {...(patientFlow ? { 'data-physio-patient-flow': '' } : {})}
        >
          {showHeader && (
            <header data-shell-header className="flex shrink-0 items-center gap-2 border-b border-border bg-surface px-4 py-3 md:px-6">
              <div className="flex min-w-0 flex-1 items-center gap-2 overflow-hidden">
                <Button variant="ghost" size="sm" iconOnly aria-label="Toggle sidebar" onClick={toggleSidebar} icon={<Icon icon={PanelLeftIcon} />}>
                  Toggle sidebar
                </Button>
                <Separator orientation="vertical" />
                {headerStart}
                <HeaderBreadcrumb crumbs={crumbs} relabel={relabel} />
              </div>
              <div className="flex shrink-0 items-center gap-2">
                {showSearch ? <PanelPageSearch shell={shell} /> : null}
                {headerEnd}
                <AccountMenu name={shell.user.name} avatarUrl={shell.user.avatar_url} logoutUrl={shell.urls.logout} before={accountBefore} />
              </div>
            </header>
          )}

          <div className="relative flex min-h-0 flex-1 flex-col">
            <div data-shell-body className={`min-h-0 flex-1 overflow-y-auto overscroll-contain bg-surface pb-16 md:pb-0 ${width === 'wide' ? '' : 'mx-auto w-full max-w-7xl'}`}>
              <div className={contentClassName}>
                <Outlet />
              </div>
            </div>
            <ContentLoader />
          </div>

          {mobile ? <MobileNav shell={shell} mode={mobile} primaryUrls={mobilePrimary} homeLabel={homeLabel} /> : null}
        </div>
    </div>
  );
}
