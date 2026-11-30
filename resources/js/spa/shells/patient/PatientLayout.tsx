import { useEffect } from 'react';
import { Outlet, useLocation } from 'react-router-dom';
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
  mobileBrandTaglineClass,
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
  const onNotifications = useLocation().pathname.replace(/\/$/, '').endsWith('/notifications');
  const collapsed = !sidebar.open && !sidebar.isMobile;

  useEffect(() => {
    const classes = documentShellClass.split(' ');
    document.documentElement.classList.add(...classes);
    return () => document.documentElement.classList.remove(...classes);
  }, []);

  return (
    <div className={shellRootClass} data-shell="" data-pshell="" data-theme={theme} data-page={onNotifications ? 'notifications' : undefined}>
      <div className={shellProviderClass}>
        <div className={sidebarClass} data-pt="sidebar" data-state={sidebar.open ? 'expanded' : 'collapsed'} data-collapsible={collapsed ? 'icon' : undefined}>
          <div className={sidebarGapClass} />
          <div className={sidebarPanelClass}>
            <div className={sidebarInnerClass}>
              <PatientSidebarBody shell={shell} onToggle={sidebar.toggle} />
            </div>
            <button type="button" className={sidebarRailClass} aria-label={t('patient.shell.toggle_sidebar')} title={t('patient.shell.toggle_sidebar')} tabIndex={-1} onClick={sidebar.toggle} />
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
                {t('patient.shell.mobile_brand')} <span className={mobileBrandTaglineClass}>{t('patient.shell.mobile_tagline')}</span>
              </ShellLink>
              <PatientBreadcrumb crumbs={crumbs} />
            </div>
            <div className={topbarEndClass}>
              <PatientLocaleToggle />
              <PatientAccountMenu shell={shell} />
            </div>
          </header>

          <PatientMobileNav shell={shell} />

          <div className={bodyClass}>
            <div className={pageClass}>
              <Outlet />
            </div>
            <ContentLoader />
          </div>
        </div>
      </div>
    </div>
  );
}
