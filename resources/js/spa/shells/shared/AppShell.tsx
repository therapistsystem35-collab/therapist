import { useCompactAdmin } from '@/lib/kit/adminKit';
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
  type SidebarPanel,
  type SidebarVariant,
} from '@/components/common/layout/Sidebar';
import { cn } from '@/lib/cn';
import { headerCrumbs, useCurrentPageMeta } from '../../lib/shell/pageMeta';
import type { ShellData } from '../../lib/shell/types';
import type { Panel } from '../../lib/spaConfig';
import { AccountMenu } from './AccountMenu';
import { HeaderBreadcrumb } from './HeaderBreadcrumb';
import { MobileNav } from './MobileNav';
import { PageBreadcrumb } from './PageBreadcrumb';
import { PanelPageSearch, type SearchDialog } from './PanelPageSearch';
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
 * The Physio top bar (production physio-panel.css): start | search | end, the outer two equal so the search is centred.
 * From 1024 to 1280px it wraps: the trail takes the first row, search and actions share the second.
 * Every size is a --shell-* variable (styles/tokens.css).
 */
const PHYSIO_BAR =
  'flex shrink-0 items-center gap-x-(--shell-topbar-gap) border-b border-border bg-background min-h-(--shell-topbar-min-h) px-(--shell-topbar-pad-x) py-(--shell-topbar-pad-y) md:rounded-t-(--shell-panel-radius) lg:max-[1280px]:flex-wrap lg:max-[1280px]:gap-y-(--shell-topbar-row-gap)';
const PHYSIO_BAR_START = 'flex min-w-0 flex-[1_1_0] items-center gap-2 overflow-hidden lg:max-[1280px]:basis-full';
const PHYSIO_BAR_SEARCH = 'flex min-w-0 flex-[0_1_var(--shell-search-w)] justify-center max-lg:hidden lg:max-[1280px]:flex-[1_1_auto]';
const PHYSIO_BAR_END = 'flex min-w-min flex-[1_1_0] items-center justify-end gap-(--shell-topbar-gap) lg:max-[1280px]:ms-auto lg:max-[1280px]:flex-none';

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
  sidebarSearch,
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
  sidebarToggle = 'header',
  tabletCollapsed = false,
  tabletRail = false,
  themeControl,
  notice,
}: {
  shell: ShellData;
  width?: ShellWidth;
  showSearch?: boolean;
  header?: 'full' | 'compact' | 'none';
  /** `inset` = floating page card inside a sidebar-colored frame (Physio). */
  variant?: SidebarVariant;
  sidebarExtra?: ReactNode;
  sidebarSearch?: SearchDialog;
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
  /** Where the collapse button lives: the top bar (default), or the sidebar's brand row, leaving the top bar one only below 768px (Physio). */
  sidebarToggle?: 'header' | 'sidebar';
  /** At 768-1023px the sidebar starts collapsed when no choice is stored (Physio). */
  tabletCollapsed?: boolean;
  /** At 768-1023px the sidebar is always the icon rail, whatever was stored (Admin). See SidebarProvider. */
  tabletRail?: boolean;
  /** The theme control, shown in the top bar just before the account menu. */
  themeControl?: ReactNode;
  /** Shown at the top of the page content on every page (the Admin maintenance banner). */
  notice?: ReactNode;
}) {
  return (
    <SidebarProvider cookieName={COOKIE[shell.panel]} theme={theme} variant={variant} tabletCollapsed={tabletCollapsed} tabletRail={tabletRail}>
      <AppShellLayout
        shell={shell}
        width={width}
        showSearch={showSearch}
        header={header}
        variant={variant}
        sidebarExtra={sidebarExtra}
        sidebarSearch={sidebarSearch}
        headerStart={headerStart}
        headerEnd={headerEnd}
        accountBefore={accountBefore}
        relabel={relabel}
        mobile={mobile}
        mobilePrimary={mobilePrimary}
        homeLabel={homeLabel}
        patientFlow={patientFlow}
        fill={fill}
        sidebarToggle={sidebarToggle}
        themeControl={themeControl}
        notice={notice}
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
  sidebarSearch?: SearchDialog;
  headerStart?: ReactNode;
  headerEnd?: ReactNode;
  accountBefore?: ReactNode;
  relabel?: (label: string) => string;
  mobile?: 'all' | 'more';
  mobilePrimary?: string[];
  homeLabel?: string;
  patientFlow: boolean;
  fill: boolean;
  sidebarToggle: 'header' | 'sidebar';
  themeControl?: ReactNode;
  notice?: ReactNode;
}) {
  const { shell, width, showSearch, header, variant, sidebarExtra, headerStart, headerEnd, accountBefore, relabel, mobile, mobilePrimary, homeLabel, patientFlow, fill, sidebarToggle, themeControl, notice } = props;
  const compactAdmin = useCompactAdmin();
  const collapsed = useSidebarCollapsed();
  const crumbs = headerCrumbs(useCurrentPageMeta(), shell.panel_label);
  const physio = shell.panel === 'physio';
  const sidebarPanel: SidebarPanel | undefined = shell.panel === 'patient' ? undefined : shell.panel;
  const accountMenu = <AccountMenu name={shell.user.name} avatarUrl={shell.user.avatar_url} logoutUrl={shell.urls.logout} before={accountBefore} physio={physio} />;
  // With the toggle in the sidebar, the top bar keeps one only below 768px, so a phone can still open the drawer.
  const toggle = (
    <>
      <SidebarTrigger panel={sidebarPanel} />
      <Separator orientation="vertical" />
    </>
  );
  const headerToggle = sidebarToggle === 'sidebar' ? <div className="flex items-center gap-2 md:hidden">{toggle}</div> : toggle;

  return (
    <>
        <Sidebar variant={variant}>
          <SidebarHeader>
            <SidebarBrandHeader shell={shell} toggle={header === 'none' || sidebarToggle === 'sidebar'} />
            {props.sidebarSearch && shell.search.length > 0 ? <PanelPageSearch shell={shell} sidebar={props.sidebarSearch} collapsed={collapsed} /> : null}
          </SidebarHeader>
          <SidebarContent panel={sidebarPanel}>
            <SidebarNavGroups shell={shell} />
          </SidebarContent>
          <SidebarFooter panel={sidebarPanel}>
            {!collapsed && sidebarExtra ? <div className="shrink-0 px-2">{sidebarExtra}</div> : null}
            <SidebarAccountFooter shell={shell} />
          </SidebarFooter>
        </Sidebar>

        <SidebarInset patientFlow={patientFlow}>
          {header === 'none' ? null : header === 'compact' ? (
            <header data-shell-header className="flex shrink-0 items-center justify-between gap-2 border-b border-border bg-background px-page-gutter py-1.5">
              <div className="flex min-w-0 flex-1 items-center gap-2 overflow-hidden">
                {sidebarToggle === 'sidebar' ? <div className="md:hidden"><SidebarTrigger panel={sidebarPanel} /></div> : <SidebarTrigger panel={sidebarPanel} />}
                {crumbs.length > 1 ? (
                  <>
                    <Separator orientation="vertical" />
                    <HeaderBreadcrumb crumbs={crumbs} relabel={relabel} physio={physio} />
                  </>
                ) : null}
              </div>
              {themeControl}
              {accountMenu}
            </header>
          ) : physio ? (
            <header data-shell-header className={PHYSIO_BAR}>
              <div className={PHYSIO_BAR_START}>
                {headerToggle}
                {headerStart}
                <HeaderBreadcrumb crumbs={crumbs} relabel={relabel} physio />
              </div>
              {showSearch ? (
                <div data-shell-search className={PHYSIO_BAR_SEARCH}>
                  <PanelPageSearch shell={shell} physio />
                </div>
              ) : null}
              <div className={PHYSIO_BAR_END}>
                {headerEnd}
                {themeControl}
                {accountMenu}
              </div>
            </header>
          ) : (
            // With search: three columns on desktop (trail | search | actions), the outer two equal so the search sits
            // in the true center of the bar. Phones keep one row, search just before the actions.
            <header
              data-shell-header
              className={`flex shrink-0 items-center gap-2 border-b border-border bg-background px-page-gutter py-3 ${showSearch ? 'md:grid md:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] md:gap-4' : ''}`}
            >
              <div className="flex min-w-0 flex-1 items-center gap-2 overflow-hidden">
                {headerToggle}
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
                {themeControl}
                {accountMenu}
              </div>
            </header>
          )}

          <div className="relative flex min-h-0 flex-1 flex-col">
            <div data-shell-body className={cn('min-h-0 flex-1 overflow-y-auto overscroll-contain', compactAdmin ? 'bg-subtle dark:bg-background' : 'bg-(--shell-body-bg)', shell.panel === 'admin' && '[scrollbar-gutter:stable]', physio ? 'pb-[calc(var(--shell-bottom-nav-h)+env(safe-area-inset-bottom))]' : 'pb-16', 'md:pb-0', fill && 'lg:flex lg:flex-col', BODY_WIDTH[width])}>
              <div className={`box-border w-full min-w-0 ${physio ? 'px-(--shell-page-pad-x) pt-(--shell-page-pad-top) pb-(--shell-page-pad-bottom)' : 'px-page-gutter py-4'}${fill ? ` lg:flex lg:flex-1 lg:flex-col${physio ? '' : ' lg:pt-3'}` : ''}`}>
                {notice}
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
