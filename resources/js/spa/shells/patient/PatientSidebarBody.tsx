import { useLocation } from 'react-router-dom';
import { useT } from '@/lib/i18n/I18nProvider';
import { isActivePath, shellPath } from '../../lib/shell/paths';
import type { ShellData } from '../../lib/shell/types';
import { LogoutForm } from '../shared/LogoutForm';
import { cn } from '@/lib/cn';
import { ShellLink } from '../shared/ShellLink';
import { NavGlyph, PanelGlyph, SignOutGlyph } from './icons';
import { PatientAvatar } from './PatientAvatar';
import { PatientNotificationCount } from './PatientNotificationCount';
import { useNavLabel } from './nav';
import {
  accountClass,
  accountEmailClass,
  accountIdentityClass,
  accountIdentityLinkClass,
  accountNameClass,
  brandIconClass,
  brandLinkClass,
  brandLogoClass,
  brandMarkClass,
  menuListClass,
  navGroupClass,
  navLinkClass,
  signOutButtonClass,
  sidebarContentClass,
  sidebarFooterClass,
  sidebarHeaderClass,
  sidebarHeaderRowClass,
  sidebarTriggerClass,
} from './classes';

/** Intrinsic size of the logo artwork (703×497); CSS sets the display height, the attributes prevent layout shift. */
const LOGO_WIDTH = 703;
const LOGO_HEIGHT = 497;

/** Logo (or the icon on the rail), the nav, and the account footer: the desktop panel and the phone sheet both render this. */
export function PatientSidebarBody({ shell, onToggle }: { shell: ShellData; onToggle: () => void }) {
  return (
    <>
      <SidebarHeader shell={shell} onToggle={onToggle} />
      <SidebarNav shell={shell} />
      <SidebarFooter shell={shell} />
    </>
  );
}

function SidebarHeader({ shell, onToggle }: { shell: ShellData; onToggle: () => void }) {
  const { t } = useT();
  const { brand } = shell;

  return (
    <div className={sidebarHeaderClass}>
      <div className={sidebarHeaderRowClass}>
        <ul className={cn(menuListClass, 'flex-1')}>
          <li className="relative">
            <ShellLink href={shell.urls.dashboard} className={brandLinkClass} data-pt="sidebar-logo">
              <div className={brandMarkClass}>
                <img src={brand.logo} alt={t('patient.shell.logo_alt')} className={cn(brandLogoClass, 'pshell-brand__logo--on-dark block')} width={LOGO_WIDTH} height={LOGO_HEIGHT} />
                {brand.logo_light ? <img src={brand.logo_light} alt={t('patient.shell.logo_alt')} className={cn(brandLogoClass, 'pshell-brand__logo--on-light hidden')} width={LOGO_WIDTH} height={LOGO_HEIGHT} /> : null}
                <img src={brand.icon} alt="" aria-hidden="true" className={cn(brandIconClass, 'pshell-brand__icon--on-dark')} width={32} height={32} />
                {brand.icon_light ? <img src={brand.icon_light} alt="" aria-hidden="true" className={cn(brandIconClass, 'pshell-brand__icon--on-light')} width={32} height={32} /> : null}
              </div>
            </ShellLink>
          </li>
        </ul>
        <button type="button" className={sidebarTriggerClass} aria-label={t('patient.shell.toggle_sidebar')} onClick={onToggle}>
          <PanelGlyph />
          <span className="sr-only">{t('patient.shell.toggle_sidebar')}</span>
        </button>
      </div>
    </div>
  );
}

function SidebarNav({ shell }: { shell: ShellData }) {
  const currentPath = shellPath(useLocation().pathname);
  const label = useNavLabel(shell);

  return (
    <div className={sidebarContentClass}>
      {shell.navigation.map((group, index) => (
        <div key={group.label ?? `group-${index}`} className={navGroupClass}>
          <ul className={menuListClass}>
            {group.items
              .filter((item) => !item.ghost && item.url !== null)
              .map((item) => {
                const active = isActivePath(item.active_paths, currentPath);
                return (
                  <li key={item.url} className="relative">
                    <ShellLink
                      href={item.url ?? shell.urls.dashboard}
                      className={navLinkClass}
                      data-pt={active ? 'nav-item nav-item-active' : 'nav-item'}
                      data-active={active ? 'true' : 'false'}
                      aria-current={active ? 'page' : undefined}
                    >
                      <NavGlyph name={item.icon} />
                      <span className="truncate">{label(item)}</span>
                    </ShellLink>
                    {item.badge === 'notifications' ? <PatientNotificationCount initial={shell.badges.notifications} /> : null}
                  </li>
                );
              })}
          </ul>
        </div>
      ))}
    </div>
  );
}

function SidebarFooter({ shell }: { shell: ShellData }) {
  const { t } = useT();
  const { user, urls } = shell;
  const identity = (
    <>
      <PatientAvatar src={user.avatar_url} name={user.name} rounded />
      <div className="pshell-account__copy flex-1 min-w-0">
        <p className={accountNameClass}>{user.name}</p>
        {user.email !== '' ? <p className={accountEmailClass}>{user.email}</p> : null}
      </div>
    </>
  );

  return (
    <div className={sidebarFooterClass} data-pt="account-footer">
      <div className={accountClass}>
        {urls.settings ? (
          <ShellLink href={urls.settings} className={cn(accountIdentityClass, accountIdentityLinkClass)}>
            {identity}
          </ShellLink>
        ) : (
          <div className={accountIdentityClass}>{identity}</div>
        )}
        <LogoutForm action={urls.logout}>
          <div className="shrink-0 m-0">
            <button type="submit" className={signOutButtonClass} title={t('patient.shell.sign_out')} aria-label={t('patient.shell.sign_out')}>
              <SignOutGlyph />
              <span className="pshell-signout__label">{t('patient.shell.sign_out')}</span>
            </button>
          </div>
        </LogoutForm>
      </div>
    </div>
  );
}
