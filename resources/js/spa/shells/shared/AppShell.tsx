import type { ReactNode } from 'react';
import { Outlet } from 'react-router-dom';
import { ContentLoader } from '@/components/common/loading/ContentLoader';
import { Separator } from '@/components/common/Separator';
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarHeader,
  SidebarInset,
  SidebarProvider,
  SidebarTrigger,
  useSidebarCollapsed,
  type SidebarVariant,
} from '@/components/common/layout/Sidebar';
import { headerCrumbs, useCurrentPageMeta } from '../../lib/shell/pageMeta';
import type { ShellData } from '../../lib/shell/types';
import type { Panel } from '../../lib/spaConfig';
import { AccountMenu } from './AccountMenu';
import { HeaderBreadcrumb } from './HeaderBreadcrumb';
import { MobileNav } from './MobileNav';
import { PageBreadcrumb } from './PageBreadcrumb';
import { PanelPageSearch } from './PanelPageSearch';
import { SidebarAccountFooter } from './SidebarAccountFooter';
import { SidebarBrandHeader } from './SidebarBrandHeader';
import { SidebarNavGroups } from './SidebarNavGroups';
const COOKIE: Record<Panel, string> = {
  admin: 'admin_sidebar_state',
  physio: 'sidebar_state',
  patient: 'patient_sidebar_state',
};

/** The page column: `default` caps at 80rem (Admin, Patient), `wide` at 96rem (Physio), `full` has no cap (workspace pages). */
const BODY_WIDTH = {
  default: 'mx-auto w-full max-w-content',
  wide: 'mx-auto w-full max-w-content-wide',
  full: '',
} as const;

type ShellWidth = keyof typeof BODY_WIDTH;

/**
 * Shared panel chrome: sidebar, top bar, and the page column.
 * Each portal passes its nav (via shell data), brand, and the extras that belong only to that portal.
 * The header and the page body use the same side gutter, so their left edges line up.
 * `header="compact"` is for workspace pages that need every pixel: no search, and the breadcrumb only on a nested
 * page (a trail of two or more), but the sidebar toggle and the account menu stay reachable. `header="none"` drops the bar: the page starts at the top, the collapse
 * button moves to the sidebar's brand row, nested pages show their trail above the page (PageBreadcrumb), and the sidebar footer (account, sign out) and the mobile nav carry the rest.
 */
export function AppShell({
  shell,
  width = 'default',
  showSearch = false,
  header = 'full',
  variant = 'sidebar',
  sidebarExtra,
  headerStart,
  headerEnd,
  accountBefore,
  relabel,
  mobile,
  mobilePrimary,
  homeLabel,
  patientFlow = false,
  fill = false,
  theme,
}: {
  shell: ShellData;
  width?: ShellWidth;
  showSearch?: boolean;
  header?: 'full' | 'compact' | 'none';
  /** `inset` = floating page card inside a sidebar-colored frame (Physio). */
  variant?: SidebarVariant;
  sidebarExtra?: ReactNode;
  headerStart?: ReactNode;
  headerEnd?: ReactNode;
  accountBefore?: ReactNode;
  relabel?: (label: string) => string;
  mobile?: 'all' | 'more';
  mobilePrimary?: string[];
  homeLabel?: string;
  patientFlow?: boolean;
  /** From lg up the page column becomes a flex column that fills the body, so a page can stretch to the window (the Appointments calendar). */
  fill?: boolean;
  theme?: string;
}) {
  return (
    <SidebarProvider cookieName={COOKIE[shell.panel]} theme={theme} variant={variant}>
      <AppShellLayout
        shell={shell}
        width={width}
        showSearch={showSearch}
        header={header}
        variant={variant}
        sidebarExtra={sidebarExtra}
        headerStart={headerStart}
        headerEnd={headerEnd}
        accountBefore={accountBefore}
        relabel={relabel}
        mobile={mobile}
        mobilePrimary={mobilePrimary}
        homeLabel={homeLabel}
        patientFlow={patientFlow}
        fill={fill}
      />
    </SidebarProvider>
  );
}

function AppShellLayout(props: {
  shell: ShellData;
  width: ShellWidth;
  showSearch: boolean;
  header: 'full' | 'compact' | 'none';
  variant: SidebarVariant;
  sidebarExtra?: ReactNode;
  headerStart?: ReactNode;
  headerEnd?: ReactNode;
  accountBefore?: ReactNode;
  relabel?: (label: string) => string;
  mobile?: 'all' | 'more';
  mobilePrimary?: string[];
  homeLabel?: string;
  patientFlow: boolean;
  fill: boolean;
}) {
  const { shell, width, showSearch, header, variant, sidebarExtra, headerStart, headerEnd, accountBefore, relabel, mobile, mobilePrimary, homeLabel, patientFlow, fill } = props;
  const collapsed = useSidebarCollapsed();
  const crumbs = headerCrumbs(useCurrentPageMeta(), shell.panel_label);

  return (
    <>
        <Sidebar variant={variant}>
          <SidebarHeader>
            <SidebarBrandHeader shell={shell} toggle={header === 'none'} />
          </SidebarHeader>
          <SidebarContent>
            <SidebarNavGroups shell={shell} />
          </SidebarContent>
          <SidebarFooter>
            {!collapsed && sidebarExtra ? <div className="shrink-0 px-2">{sidebarExtra}</div> : null}
            <SidebarAccountFooter shell={shell} />
          </SidebarFooter>
        </Sidebar>

        <SidebarInset patientFlow={patientFlow}>
          {header === 'none' ? null : header === 'compact' ? (
            <header data-shell-header className="flex shrink-0 items-center justify-between gap-2 border-b border-border bg-background px-page-gutter py-1.5">
              <div className="flex min-w-0 flex-1 items-center gap-2 overflow-hidden">
                <SidebarTrigger />
                {crumbs.length > 1 ? (
                  <>
                    <Separator orientation="vertical" />
                    <HeaderBreadcrumb crumbs={crumbs} relabel={relabel} />
                  </>
                ) : null}
              </div>
              <AccountMenu name={shell.user.name} avatarUrl={shell.user.avatar_url} logoutUrl={shell.urls.logout} before={accountBefore} />
            </header>
          ) : (
            // With search: three columns on desktop (trail | search | actions), the outer two equal so the search sits
            // in the true center of the bar. Phones keep one row, search just before the actions.
            <header
              data-shell-header
              className={`flex shrink-0 items-center gap-2 border-b border-border bg-background px-page-gutter py-3 ${showSearch ? 'md:grid md:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] md:gap-4' : ''}`}
            >
              <div className="flex min-w-0 flex-1 items-center gap-2 overflow-hidden">
                <SidebarTrigger />
                <Separator orientation="vertical" />
                {headerStart}
                <HeaderBreadcrumb crumbs={crumbs} relabel={relabel} />
              </div>
              {showSearch ? (
                <div data-shell-search className="flex shrink-0 justify-center">
                  <PanelPageSearch shell={shell} />
                </div>
              ) : null}
              <div className="flex shrink-0 items-center justify-end gap-2">
                {headerEnd}
                <AccountMenu name={shell.user.name} avatarUrl={shell.user.avatar_url} logoutUrl={shell.urls.logout} before={accountBefore} />
              </div>
            </header>
          )}

          <div className="relative flex min-h-0 flex-1 flex-col">
            <div data-shell-body className={`min-h-0 flex-1 overflow-y-auto overscroll-contain bg-background pb-16 md:pb-0 ${fill ? 'lg:flex lg:flex-col ' : ''}${BODY_WIDTH[width]}`}>
              <div className={`box-border w-full min-w-0 px-page-gutter py-4${fill ? ' lg:flex lg:flex-1 lg:flex-col lg:pt-3' : ''}`}>
                {header === 'none' ? <PageBreadcrumb /> : null}
                <Outlet />
              </div>
            </div>
            <ContentLoader />
          </div>

          {mobile ? <MobileNav shell={shell} mode={mobile} primaryUrls={mobilePrimary} homeLabel={homeLabel} /> : null}
        </SidebarInset>
    </>
  );
}
