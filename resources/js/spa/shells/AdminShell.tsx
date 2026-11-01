import type { CSSProperties } from 'react';
import { Outlet } from 'react-router-dom';
import { Separator } from '../components/laralcn/Separator';
import { Sidebar, SidebarContent, SidebarProvider, SidebarRail, SidebarTrigger } from '../components/laralcn/Sidebar';
import { headerCrumbs, useCurrentPageMeta } from '../lib/shell/pageMeta';
import type { ShellData } from '../lib/shell/types';
import { AccountMenu } from './shared/AccountMenu';
import { FilamentMain } from './shared/FilamentMain';
import { HeaderBreadcrumb } from './shared/HeaderBreadcrumb';
import { PanelPageSearch } from './shared/PanelPageSearch';
import { ShellFrame } from './shared/ShellFrame';
import { SidebarAccountFooter } from './shared/SidebarAccountFooter';
import { SidebarBrandHeader } from './shared/SidebarBrandHeader';
import { SidebarNavGroups } from './shared/SidebarNavGroups';

/**
 * Admin shell — filament/admin/laralcn/shell-open.blade.php + shell-close, inside Filament's `.fi-layout`
 * (navigation and topbar are off, so the page sits in `fi-main-ctn > main.fi-main.fi-width-7xl`).
 */
const WIDTH = { '--sidebar-width': '16rem', '--sidebar-width-icon': '3rem', '--sidebar-width-mobile': '18rem' } as CSSProperties;

export function AdminShell() {
  return (
    <ShellFrame panel="admin" brand="TheraLink">
      {(shell) => <AdminChrome shell={shell} />}
    </ShellFrame>
  );
}

function AdminChrome({ shell }: { shell: ShellData }) {
  const crumbs = headerCrumbs(useCurrentPageMeta(), shell.panel_label);

  return (
    <div className="fi-layout">
      <div className="admin-laralcn-shell" data-admin-laralcn-shell>
        <SidebarProvider cookieName="admin_sidebar_state">
          <div className="admin-laralcn-shell__provider group/sidebar-wrapper flex min-h-svh w-full" style={WIDTH}>
            <Sidebar>
              <SidebarBrandHeader shell={shell} />
              <SidebarContent>
                <SidebarNavGroups shell={shell} />
              </SidebarContent>
              <SidebarAccountFooter shell={shell} />
              <SidebarRail />
            </Sidebar>

            <div className="admin-laralcn-shell__inset relative flex min-h-svh flex-1 flex-col bg-background min-w-0">
              <header className="admin-laralcn-shell__header relative flex shrink-0 items-center gap-2 border-b border-border px-6 py-3 md:px-8">
                <div className="flex min-w-0 flex-1 items-center gap-2 pr-2">
                  <SidebarTrigger className="laralcn-shell-header-trigger -ml-1" />
                  <Separator orientation="vertical" className="laralcn-shell-header-separator mr-1 h-4" />
                  <HeaderBreadcrumb crumbs={crumbs} className="min-w-0" collapsibleClass="hidden md:block" separatorClass="hidden md:block" />
                </div>

                <PanelPageSearch shell={shell} />

                <div className="admin-laralcn-shell__header-account">
                  <AccountMenu
                    buttonClassName="admin-laralcn-shell__header-avatar-btn"
                    avatarClassName="admin-laralcn-shell__header-avatar size-8"
                    fallbackClassName="bg-[#3E6AB3] text-white"
                    name={shell.user.name}
                    avatarUrl={shell.user.avatar_url}
                    logoutUrl={shell.urls.logout}
                  />
                </div>
              </header>

              <div className="admin-laralcn-shell__body flex flex-1 flex-col min-h-0">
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
