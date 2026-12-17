import type { ShellNavGroup, ShellNavItem } from '../shell/types';

/**
 * The admin sidebar's developer tools, by route key (the last path segment of the item's URL, never its label).
 * The shell payload carries no separate route key, so the URL's last segment is the key.
 */
export const DEVELOPER_ROUTE_KEYS: readonly string[] = ['whish-pay', 'seeds'];

/** The last path segment of a panel URL: "/admin-dashboard/whish-pay?x=1" is "whish-pay". Null for a ghost item. */
export function navRouteKey(url: string | null): string | null {
  if (url === null) {
    return null;
  }
  const path = url.split(/[?#]/)[0] ?? '';
  const last = path.replace(/\/+$/, '').split('/').pop();

  return last === undefined || last === '' ? null : last;
}

export interface DeveloperSplit {
  /** The groups without the developer items. */
  groups: ShellNavGroup[];
  /** The developer items, in the order the server sent them (Whish Pay, then Seeds). */
  developer: ShellNavItem[];
  /** The index in `groups` of the group that shows the "Developer" label (the last labelled group, System); -1 when there is none. */
  hostIndex: number;
}

/**
 * Whish Pay and Seeds leave their server groups (Business, System) and go to the end of the last labelled group,
 * under a "Developer" label. Every other item keeps its group and order. With no developer item, or no labelled
 * group to host them, nothing moves.
 */
export function splitDeveloperItems(groups: ShellNavGroup[]): DeveloperSplit {
  const isDeveloper = (item: ShellNavItem) => {
    const key = navRouteKey(item.url);

    return key !== null && DEVELOPER_ROUTE_KEYS.includes(key);
  };
  const developer = groups.flatMap((group) => group.items.filter(isDeveloper));
  let hostIndex = -1;
  groups.forEach((group, index) => {
    if (group.label !== null) {
      hostIndex = index;
    }
  });

  if (developer.length === 0 || hostIndex === -1) {
    return { groups, developer: [], hostIndex: -1 };
  }

  return {
    groups: groups.map((group) => ({ ...group, items: group.items.filter((item) => !isDeveloper(item)) })),
    developer,
    hostIndex,
  };
}

/**
 * Sentence-case labels for the admin nav, by route key. The server sends Title Case labels ("Subscription Plans") and the
 * backend is frozen, so the admin shell relabels them here. Each key is `admin.shell.nav.<route key>`; a route not listed
 * keeps the server's label.
 */
export const ADMIN_NAV_LABEL_KEYS: readonly string[] = [
  'exercise-library-import',
  'blog-posts',
  'blog-categories',
  'ai-usage',
  'ai-brief-limits',
  'subscription-plans',
  'company-expenses',
  'system-errors',
  'contact-submissions',
  'system-activity',
  'whatsapp-messages',
  'blocked-numbers',
];

/** The label an admin nav item shows: the sentence-case one for a known route, else the server's label. */
export function adminNavLabel(item: ShellNavItem, translate: (key: string) => string): string {
  const key = navRouteKey(item.url);

  return key !== null && ADMIN_NAV_LABEL_KEYS.includes(key) ? translate(`admin.shell.nav.${key}`) : item.label;
}

/** Detail and edit routes belong to their directory in the sidebar and mobile menu. */
export function adminSectionPath(path: string) {
  const section = path.replace(/^\/admin-dashboard\//, '').split('/')[0];
  const parent: Record<string, string> = {
    'patient-detail': 'patients',
    'therapist-details': 'therapists',
    'exercise-details': 'exercises',
    'plan-details': 'subscription-plans',
    'subscription-plans': 'subscription-plans',
    'blog-posts': 'blog-posts',
    'blog-categories': 'blog-categories',
  };
  return parent[section] ? `/admin-dashboard/${parent[section]}` : path;
}
