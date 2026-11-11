import type { Me } from '@/lib/auth/useMe';
import type { ShellData, ShellNavGroup, ShellNavItem } from '@/lib/shell/types';
import type { Panel } from '@/lib/spaConfig';

/*
 * Shell payloads for shell and page tests: GET /api/{panel}/shell (ShellResource) and GET /api/me (MeResource).
 */

const HOME: Record<Panel, string> = {
  admin: '/admin-dashboard',
  physio: '/physio-dashboard',
  patient: '/patient-dashboard',
};

/** One sidebar item. `active_paths` defaults to the url itself. */
export function navItem(label: string, url: string | null, extra: Partial<ShellNavItem> = {}): ShellNavItem {
  return { label, url, icon: null, new_tab: false, ghost: false, badge: null, active_paths: url ? [url] : [], ...extra };
}

export function navGroup(label: string | null, items: ShellNavItem[], extra: Partial<ShellNavGroup> = {}): ShellNavGroup {
  return { label, collapsible: false, collapsed: false, persist_key: null, items, ...extra };
}

export function shellData(panel: Panel, extra: Partial<ShellData> = {}): ShellData {
  const home = HOME[panel];
  return {
    panel,
    panel_label: panel === 'physio' ? 'Physio' : panel === 'admin' ? 'Admin' : 'Patient',
    user: { name: 'Maya Saab', email: 'maya@example.test', avatar_url: null, hello: panel === 'physio' ? 'Hello Dr. Saab' : null },
    urls: { dashboard: home, logout: '/logout', settings: `${home}/settings` },
    brand: { logo: '/logo.png', logo_light: null, icon: '/icon.png', icon_light: null },
    navigation: [navGroup(null, [navItem('Dashboard', home)])],
    badges: { notifications: null, contact_submissions: null },
    search: [],
    ...extra,
  };
}

export function meData(panel: Panel, extra: Partial<Me> = {}): { data: Me } {
  return {
    data: {
      name: 'Maya Saab',
      first_name: 'Maya',
      initials: 'MS',
      email: 'maya@example.test',
      role: panel === 'admin' ? 'admin' : panel === 'physio' ? 'therapist' : 'patient',
      panel,
      theme: null,
      inbox_channel: '',
      subscription: null,
      ...extra,
    },
  };
}
