import { useLocation } from 'react-router-dom';
import { useT } from '@/lib/i18n/I18nProvider';
import { isActivePath, shellPath } from '../../lib/shell/paths';
import type { ShellData } from '../../lib/shell/types';
import { ShellLink } from '../shared/ShellLink';
import { NavGlyph } from './icons';
import { navItems, useNavLabel } from './nav';
import { mobileNavClass, mobileNavIconClass, mobileNavLinkClass } from './classes';

export function PatientMobileNav({ shell }: { shell: ShellData }) {
  const { t } = useT();
  const currentPath = shellPath(useLocation().pathname);
  const label = useNavLabel(shell);

  return (
    <nav className={mobileNavClass} data-pt="mobile-nav" aria-label={t('patient.shell.main_navigation')}>
      {navItems(shell)
        .filter((item) => !item.url.endsWith('/notifications'))
        .map((item) => {
          const active = isActivePath(item.active_paths, currentPath);
          return (
            <ShellLink key={item.url} href={item.url} className={mobileNavLinkClass} data-pt="mobile-nav-link" aria-current={active ? 'page' : undefined}>
              <span className={mobileNavIconClass}>
                <NavGlyph name={item.icon} />
              </span>
              <span>{item.url.endsWith('/profile') ? t('patient.mobile.profile') : label(item)}</span>
            </ShellLink>
          );
        })}
    </nav>
  );
}
