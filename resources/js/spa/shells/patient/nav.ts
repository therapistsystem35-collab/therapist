import { useT } from '@/lib/i18n/I18nProvider';
import type { ShellData, ShellNavItem } from '../../lib/shell/types';

export type PatientNavItem = ShellNavItem & { url: string };

/** The destinations the payload lists, in order (production drops hidden items and items without a URL). */
export function navItems(shell: ShellData): PatientNavItem[] {
  return shell.navigation.flatMap((group) => group.items).filter((item): item is PatientNavItem => !item.ghost && item.url !== null);
}

/** The payload labels are English; the patient destinations are translated here by where they point. */
export function useNavLabel(shell: ShellData): (item: ShellNavItem) => string {
  const { t } = useT();
  return (item) => {
    const url = (item.url ?? '').replace(/\/+$/, '');
    if (url === shell.urls.dashboard.replace(/\/+$/, '')) {
      return t('patient.shell.nav_home');
    }
    if (url.endsWith('/care')) return t('patient.mobile.care');
    if (url.endsWith('/visits')) return t('patient.mobile.visits');
    if (url.endsWith('/notifications')) {
      return t('patient.shell.nav_notifications');
    }
    if (url.endsWith('/profile')) {
      return t('patient.shell.nav_profile');
    }
    return item.label;
  };
}
