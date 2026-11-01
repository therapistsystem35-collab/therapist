import { useLocation } from 'react-router-dom';
import { filamentPath, isActivePath } from '../../lib/shell/paths';
import type { ShellData, ShellNavItem } from '../../lib/shell/types';
import { NotificationBadge } from '../shared/NavBadges';
import { RawSvg } from '../shared/RawSvg';
import { ShellLink } from '../shared/ShellLink';

/**
 * filament/patient/laralcn/mobile-nav.blade.php: bottom bar with every visible nav item.
 * Home is labelled "Treatment"; the notifications item carries the unread badge.
 */
export function PatientMobileNav({ shell }: { shell: ShellData }) {
  const currentPath = filamentPath(useLocation().pathname);
  const items = shell.navigation.flatMap((group) => group.items).filter((item): item is ShellNavItem & { url: string } => !item.ghost && item.url !== null);

  return (
    <nav className="pt-mobile-nav" aria-label="Main navigation">
      {items.map((item) => {
        const isHome = item.url === shell.urls.dashboard;
        const active = isActivePath(item.active_paths, currentPath);
        return (
          <ShellLink key={item.url} href={item.url} className="pt-mobile-nav__link" aria-current={active ? 'page' : undefined}>
            <span className="pt-mobile-nav__icon">
              <RawSvg svg={item.icon_svg} />
              {item.badge === 'notifications' ? <NotificationBadge panel="patient" initial={shell.badges.notifications} /> : null}
            </span>
            <span>{isHome ? 'Treatment' : item.label}</span>
          </ShellLink>
        );
      })}
    </nav>
  );
}
