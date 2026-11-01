import { SidebarHeader, SidebarMenu, SidebarMenuItem, SidebarMenuLink, SidebarTrigger } from '../../components/laralcn/Sidebar';
import type { ShellData } from '../../lib/shell/types';
import { ShellLink } from './ShellLink';

/**
 * filament/shared/laralcn/sidebar-header.blade.php + sidebar-brand-button.blade.php:
 * full logo when expanded, square icon when collapsed; light/dark variants when the panel has them.
 */
const LOGO_WIDTH = 703;
const LOGO_HEIGHT = 497;

export function SidebarBrandHeader({ shell }: { shell: ShellData }) {
  const { brand } = shell;

  return (
    <SidebarHeader className="laralcn-sidebar-header">
      <div className="laralcn-sidebar-header__row flex w-full items-center gap-1">
        <SidebarMenu className="min-w-0 flex-1">
          <SidebarMenuItem>
            <SidebarMenuLink
              size="lg"
              href={shell.urls.dashboard}
              tooltip={`TheraLink · ${shell.panel_label}`}
              className="laralcn-sidebar-brand-button hover:bg-transparent active:bg-transparent data-[active=true]:bg-transparent data-[state=open]:bg-transparent"
              renderLink={({ href, ...props }) => <ShellLink href={String(href)} {...props} />}
            >
              <div className="laralcn-sidebar-brand-mark flex w-full items-center justify-start overflow-visible">
                {brand.logo_light ? (
                  <>
                    <img src={brand.logo} alt="TheraLink" className="laralcn-sidebar-brand-logo laralcn-sidebar-brand-logo--on-dark" width={LOGO_WIDTH} height={LOGO_HEIGHT} loading="eager" fetchPriority="high" decoding="async" />
                    <img src={brand.logo_light} alt="TheraLink" className="laralcn-sidebar-brand-logo laralcn-sidebar-brand-logo--on-light" width={LOGO_WIDTH} height={LOGO_HEIGHT} loading="lazy" decoding="async" />
                  </>
                ) : (
                  <img src={brand.logo} alt="TheraLink" className="laralcn-sidebar-brand-logo" width={LOGO_WIDTH} height={LOGO_HEIGHT} loading="eager" fetchPriority="high" decoding="async" />
                )}
                {brand.icon_light ? (
                  <>
                    <img src={brand.icon} alt="" aria-hidden="true" className="laralcn-sidebar-brand-icon laralcn-sidebar-brand-icon--on-dark" width={32} height={32} loading="lazy" decoding="async" />
                    <img src={brand.icon_light} alt="" aria-hidden="true" className="laralcn-sidebar-brand-icon laralcn-sidebar-brand-icon--on-light" width={32} height={32} loading="lazy" decoding="async" />
                  </>
                ) : (
                  <img src={brand.icon} alt="" aria-hidden="true" className="laralcn-sidebar-brand-icon" width={32} height={32} loading="lazy" decoding="async" />
                )}
              </div>
            </SidebarMenuLink>
          </SidebarMenuItem>
        </SidebarMenu>

        <SidebarTrigger className="laralcn-sidebar-header-trigger shrink-0" />
      </div>
    </SidebarHeader>
  );
}
