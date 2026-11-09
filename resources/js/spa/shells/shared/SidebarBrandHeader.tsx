import { SidebarTrigger, useSidebarCollapsed } from '@/components/common/layout/Sidebar';
import { useDocumentTheme } from '@/lib/theme/useDocumentTheme';
import type { ShellData } from '../../lib/shell/types';
import { ShellLink } from './ShellLink';
import { t } from '@/lib/i18n/t';

/**
 * Full logo when the sidebar is expanded, square icon when it is collapsed. The white artwork on the colored and
 * dark themes, the dark artwork (`*_light`) on the white theme. `toggle` puts the collapse button here, for shells
 * with no top bar to hold it.
 */
const LOGO_WIDTH = 703;
const LOGO_HEIGHT = 497;

export function SidebarBrandHeader({ shell, toggle = false }: { shell: ShellData; toggle?: boolean }) {
  const collapsed = useSidebarCollapsed();
  const theme = useDocumentTheme();
  const { brand } = shell;
  const light = theme === 'white';
  const logo = light && brand.logo_light ? brand.logo_light : brand.logo;
  const icon = light && brand.icon_light ? brand.icon_light : brand.icon;

  return (
    <div className={`flex items-center gap-1 px-2 py-3 ${collapsed ? 'flex-col' : ''}`}>
      <ShellLink href={shell.urls.dashboard} className="flex min-w-0 flex-1 items-center" title={t('portal.shared_sidebar_brand_header.thera_link_panel_label', { panel_label: shell.panel_label })}>
        {collapsed ? (
          <img src={icon} alt="" aria-hidden="true" className="size-8 object-contain" width={32} height={32} />
        ) : (
          <img src={logo} alt={t('portal.shells_shared_sidebar_brand_header.theralink')} className="h-8 w-auto max-w-full object-contain" width={LOGO_WIDTH} height={LOGO_HEIGHT} />
        )}
      </ShellLink>
      {toggle ? <SidebarTrigger inSidebar /> : null}
    </div>
  );
}
