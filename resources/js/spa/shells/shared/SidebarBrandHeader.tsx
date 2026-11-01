import { Bars3Icon } from '@heroicons/react/24/outline';
import { useEffect, useState } from 'react';
import { Button } from '../../components/ui/Button';
import type { ShellData } from '../../lib/shell/types';
import { ShellLink } from './ShellLink';
import { useShellChrome } from './shellChrome';

/** Full logo when the sidebar is expanded, square icon when it is collapsed. Light artwork when the theme is white. */
const LOGO_WIDTH = 703;
const LOGO_HEIGHT = 497;

function useDocumentTheme(): string {
  const [theme, setTheme] = useState(() => document.documentElement.getAttribute('data-theme') ?? 'colored');

  useEffect(() => {
    const sync = () => setTheme(document.documentElement.getAttribute('data-theme') ?? 'colored');
    const observer = new MutationObserver(sync);
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    return () => observer.disconnect();
  }, []);

  return theme;
}

export function SidebarBrandHeader({ shell }: { shell: ShellData }) {
  const { collapsed, toggleSidebar } = useShellChrome();
  const theme = useDocumentTheme();
  const { brand } = shell;
  const light = theme === 'white';
  const logo = light && brand.logo_light ? brand.logo_light : brand.logo;
  const icon = light && brand.icon_light ? brand.icon_light : brand.icon;

  return (
    <div className={`flex items-center gap-1 px-2 py-3 ${collapsed ? 'flex-col' : ''}`}>
      <ShellLink href={shell.urls.dashboard} className="flex min-w-0 flex-1 items-center" title={`TheraLink · ${shell.panel_label}`}>
        {collapsed ? (
          <img src={icon} alt="" aria-hidden="true" className="size-8 object-contain" width={32} height={32} />
        ) : (
          <img src={logo} alt="TheraLink" className="h-8 w-auto max-w-full object-contain" width={LOGO_WIDTH} height={LOGO_HEIGHT} />
        )}
      </ShellLink>
      <Button variant="ghost" size="sm" iconOnly aria-label="Toggle sidebar" onClick={toggleSidebar} icon={<Bars3Icon className="size-4" />}>
        Toggle sidebar
      </Button>
    </div>
  );
}
