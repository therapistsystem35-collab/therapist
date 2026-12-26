import type { Panel } from '../spaConfig';

/** GET /api/{panel}/shell — App\Core\Spa\SpaShellBuilder. All URLs are root-relative panel paths. */
/** Present when the therapist's plan lacks this page's feature; a click opens the upsell dialog instead of navigating. */
export type ShellPlanLock = {
  title: string;
  body: string;
  chip: string;
  upgrade_url: string;
};

export type ShellNavItem = {
  label: string;
  /** null only for the ghost "Upgrading" item. */
  url: string | null;
  /** Heroicons-style name (`heroicon-o-*`), mapped to a Lucide icon by `components/common/icons/registry.ts`. */
  icon: string | null;
  new_tab: boolean;
  ghost: boolean;
  badge: 'notifications' | 'contact-submissions' | null;
  /** Path globs (`*` = one or more path chars) for which the item is marked active. */
  active_paths: string[];
  plan_lock?: ShellPlanLock | null;
};

export type ShellNavGroup = {
  label: string | null;
  collapsible: boolean;
  collapsed: boolean;
  persist_key: string | null;
  items: ShellNavItem[];
};

export type ShellData = {
  panel: Panel;
  panel_label: string;
  user: { name: string; email: string; avatar_url: string | null };
  urls: { dashboard: string; logout: string; settings: string | null };
  brand: { logo: string; logo_light: string | null; icon: string; icon_light: string | null };
  navigation: ShellNavGroup[];
  badges: { notifications: number | null; contact_submissions: number | null };
  /** Admin panel only (null elsewhere): maintenance mode is on. */
  maintenance_mode?: boolean | null;
  search: { label: string; url: string; group: string | null; icon: string | null }[];
};
