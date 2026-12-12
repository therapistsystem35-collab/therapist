import { useLocation } from 'react-router-dom';
import { useT } from '@/lib/i18n/I18nProvider';
import { isActivePath, shellPath } from '../../lib/shell/paths';
import type { ShellData } from '../../lib/shell/types';
import { ShellLink } from '../shared/ShellLink';
import { NavGlyph } from './icons';
import { PatientNotificationCount } from './PatientNotificationCount';
import { navItems, useNavLabel } from './nav';
import { mobileNavClass, mobileNavIconClass, mobileNavLinkClass, unreadBadgeMobileNavClass } from './classes';

/** The phone bottom bar: every destination, 3 equal columns (production mobile-nav.blade.php). Home reads "Treatment". */
export function PatientMobileNav({ shell }: { shell: ShellData }) {
  const { t } = useT();
  const currentPath = shellPath(useLocation().pathname);
  const label = useNavLabel(shell);

  return (
    <nav className={mobileNavClass} data-pt="mobile-nav" aria-label={t('patient.shell.main_navigation')}>
      {navItems(shell).map((item) => {
        const active = isActivePath(item.active_paths, currentPath);
        return (
          <ShellLink key={item.url} href={item.url} className={mobileNavLinkClass} data-pt="mobile-nav-link" aria-current={active ? 'page' : undefined}>
            <span className={mobileNavIconClass}>
              <NavGlyph name={item.icon} />
              {item.badge === 'notifications' ? <PatientNotificationCount initial={shell.badges.notifications} className={unreadBadgeMobileNavClass} /> : null}
            </span>
            <span>{item.url === shell.urls.dashboard ? t('patient.shell.nav_treatment') : label(item)}</span>
          </ShellLink>
        );
      })}
    </nav>
  );
}
