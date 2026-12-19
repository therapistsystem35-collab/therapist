import { BellIcon, ChevronLeftIcon } from '@/components/common/icons';
import { PersonProvider, usePerson } from '@/components/patient/PersonPicker';
import { PatientNotificationCount } from './PatientNotificationCount';
import { useEffect, useLayoutEffect, useRef } from 'react';
import { Link, Outlet, useLocation, useNavigate, useNavigationType } from 'react-router-dom';
import { ContentLoader } from '@/components/common/loading/ContentLoader';
import { useT } from '@/lib/i18n/I18nProvider';
import { headerCrumbs, useCurrentPageMeta } from '../../lib/shell/pageMeta';
import type { ShellData } from '../../lib/shell/types';
import { useTheme } from '../../lib/theme/useTheme';
import { ShellLink } from '../shared/ShellLink';
import { PatientAccountMenu } from './PatientAccountMenu';
import { PatientBreadcrumb } from './PatientBreadcrumb';
import { PatientLocaleToggle } from './PatientLocaleToggle';
import { PatientMobileNav } from './PatientMobileNav';
import { PatientSidebarBody } from './PatientSidebarBody';
import { usePatientSidebar } from './usePatientSidebar';
import {
  bodyClass,
  insetClass,
  mobileBrandClass,
  pageClass,
  shellProviderClass,
  documentShellClass,
  shellRootClass,
  sheetInnerClass,
  sheetOverlayClass,
  sheetPanelClass,
  sidebarClass,
  sidebarGapClass,
  sidebarInnerClass,
  sidebarPanelClass,
  sidebarRailClass,
  topbarClass,
  topbarEndClass,
  topbarStartClass,
} from './classes';

/**
 * The Patient chrome of the production Filament panel: a gradient frame holding the sidebar (15rem, or a 3rem icon rail)
 * and a floating content card with the top bar. Phones get a sticky brand header and a bottom nav.
 * Sizes and colours live in styles/patient-tokens.css; the utilities in ./classes.ts (the collapsed rail, white theme and phone
 * sheet are variants there too).
 */
export function PatientLayout({ shell }: { shell: ShellData }) {
  const { t } = useT();
  const { theme } = useTheme('patient');
  const sidebar = usePatientSidebar();
  const crumbs = headerCrumbs(useCurrentPageMeta(), shell.panel_label);
  const { pathname, state } = useLocation();
  const onNotifications = pathname.replace(/\/$/, '').endsWith('/notifications');
  const collapsed = !sidebar.open && !sidebar.isMobile;

  useEffect(() => {
    const classes = documentShellClass.split(' ');
    document.documentElement.classList.add(...classes);
    return () => document.documentElement.classList.remove(...classes);
  }, []);

  return (
    <div className={shellRootClass} data-shell="" data-pshell="" data-theme={theme} data-page={onNotifications ? 'notifications' : undefined}>
      <a href="#patient-content" className="pt-skip">
        {t('patient.mobile.skip')}
      </a>
      <div className={shellProviderClass}>
        <div className={sidebarClass} data-pt="sidebar" data-state={sidebar.open ? 'expanded' : 'collapsed'} data-collapsible={collapsed ? 'icon' : undefined}>
          <div className={sidebarGapClass} />
          <div className={sidebarPanelClass}>
            <div className={sidebarInnerClass}>
              <PatientSidebarBody shell={shell} onToggle={sidebar.toggle} />
            </div>
            <button
              type="button"
              className={sidebarRailClass}
              aria-label={t('patient.shell.toggle_sidebar')}
              title={t('patient.shell.toggle_sidebar')}
              tabIndex={-1}
              onClick={sidebar.toggle}
            />
          </div>
        </div>

        {sidebar.isMobile && sidebar.openMobile ? (
          <div>
            <div className={sheetOverlayClass} onClick={sidebar.closeMobile} />
            <div className={sheetPanelClass} role="dialog" aria-modal="true" aria-label={t('patient.shell.main_navigation')}>
              <div className={sheetInnerClass}>
                <PatientSidebarBody shell={shell} onToggle={sidebar.toggle} />
              </div>
            </div>
          </div>
        ) : null}

        <div className={insetClass}>
          <header className={topbarClass} data-pt="topbar">
            <div className={topbarStartClass}>
              <ShellLink href={shell.urls.dashboard} className={mobileBrandClass} data-pt="mobile-header">
                <img src="/Images/Logo-dashboards.svg" alt={t('patient.shell.mobile_brand')} width="110" height="36" />
              </ShellLink>
              <PatientBreadcrumb crumbs={crumbs} />
            </div>
            <div className={topbarEndClass}>
              <PatientLocaleToggle />
              <Link
                to="/patient-dashboard/notifications"
                state={onNotifications ? state : { returnToPanel: true }}
                replace={onNotifications}
                className="pt-bell"
                aria-current={onNotifications ? 'page' : undefined}
              >
                <BellIcon aria-hidden="true" size={21} />
                <span className="sr-only">{t('patient.shell.nav_notifications')}</span>
                <PatientNotificationCount initial={shell.badges.notifications} />
              </Link>
              <PatientAccountMenu shell={shell} />
            </div>
          </header>

          <PatientMobileNav shell={shell} />

          <div className={bodyClass}>
            <main id="patient-content" tabIndex={-1} className={pageClass}>
              <PersonProvider>
                <PatientContent inbox={onNotifications} />
              </PersonProvider>
            </main>
            <ContentLoader />
          </div>
        </div>
      </div>
    </div>
  );
}

/** Keep scroll positions in this signed-in shell, never in persistent browser storage. */
function PatientContent({ inbox }: { inbox: boolean }) {
  const { t } = useT();
  const { selected } = usePerson();
  const location = useLocation();
  const navigate = useNavigate();
  const action = useNavigationType();
  const positions = useRef(new Map<string, number>());
  const previous = useRef('');
  const destination = location.pathname.split('/').at(-1);
  const tab = ['patient-dashboard', 'visits', 'care', 'profile', 'notifications'].includes(destination ?? '');
  const key = (tab ? destination : location.key) + '/' + (selected?.key ?? '');

  useLayoutEffect(() => {
    const saved = positions.current;
    const main = document.getElementById('patient-content');
    if (previous.current !== location.key && !location.hash) {
      main?.focus({ preventScroll: true });
      const offset = tab || action === 'POP' ? (saved.get(key) ?? 0) : 0;
      if (window.scrollY !== offset) window.scrollTo(0, offset);
    }
    previous.current = location.key;
    return () => {
      saved.set(key, window.scrollY);
    };
  }, [location.key, location.hash, key, tab, action]);

  return (
    <>
      {inbox &&
        (location.state?.returnToPanel ? (
          <button type="button" className="pt-back" onClick={() => void navigate(-1)}>
            <ChevronLeftIcon className="rtl:rotate-180" aria-hidden="true" />
            {t('patient.mobile.back')}
          </button>
        ) : (
          <Link className="pt-back" to="/patient-dashboard">
            <ChevronLeftIcon className="rtl:rotate-180" aria-hidden="true" />
            {t('patient.shell.nav_home')}
          </Link>
        ))}
      <Outlet />
    </>
  );
}
