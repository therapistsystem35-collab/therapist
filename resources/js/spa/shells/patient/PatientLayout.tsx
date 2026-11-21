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

/**
 * The Patient chrome of the production Filament panel: a gradient frame holding the sidebar (15rem, or a 3rem icon rail)
 * and a floating content card with the top bar. Phones get a sticky brand header and a bottom nav.
 * Sizes and colours live in styles/patient-tokens.css; the rules in styles/patient-shell.css.
 */
export function PatientLayout({ shell }: { shell: ShellData }) {
  const { t } = useT();
  const { theme } = useTheme('patient');
  const sidebar = usePatientSidebar();
  const crumbs = headerCrumbs(useCurrentPageMeta(), shell.panel_label);
  const onNotifications = useLocation().pathname.replace(/\/$/, '').endsWith('/notifications');
  const collapsed = !sidebar.open && !sidebar.isMobile;

  return (
    <div className="pshell" data-shell="" data-pshell="" data-theme={theme} data-page={onNotifications ? 'notifications' : undefined}>
      <div className="pshell__provider">
        <div className="pshell-sidebar" data-pt="sidebar" data-state={sidebar.open ? 'expanded' : 'collapsed'} data-collapsible={collapsed ? 'icon' : undefined}>
          <div className="pshell-sidebar__gap" />
          <div className="pshell-sidebar__panel">
            <div className="pshell-sidebar__inner">
              <PatientSidebarBody shell={shell} onToggle={sidebar.toggle} />
            </div>
            <button type="button" className="pshell-rail" aria-label={t('patient.shell.toggle_sidebar')} title={t('patient.shell.toggle_sidebar')} tabIndex={-1} onClick={sidebar.toggle} />
          </div>
        </div>

        {sidebar.isMobile && sidebar.openMobile ? (
          <div>
            <div className="pshell-sheet__overlay" onClick={sidebar.closeMobile} />
            <div className="pshell-sheet__panel" role="dialog" aria-modal="true" aria-label={t('patient.shell.main_navigation')}>
              <div className="pshell-sheet__inner">
                <PatientSidebarBody shell={shell} onToggle={sidebar.toggle} />
              </div>
            </div>
          </div>
        ) : null}

        <div className="pshell-inset">
          <header className="pshell-topbar" data-pt="topbar">
            <div className="pshell-topbar__start">
              <ShellLink href={shell.urls.dashboard} className="pshell-mobile-brand" data-pt="mobile-header">
                {t('patient.shell.mobile_brand')} <span>{t('patient.shell.mobile_tagline')}</span>
              </ShellLink>
              <PatientBreadcrumb crumbs={crumbs} />
            </div>
            <div className="pshell-topbar__end">
              <PatientLocaleToggle />
              <PatientAccountMenu shell={shell} />
            </div>
          </header>

          <PatientMobileNav shell={shell} />

          <div className="pshell-body">
            <div className="pshell-page">
              <Outlet />
            </div>
            <ContentLoader />
          </div>
        </div>
      </div>
    </div>
  );
}
