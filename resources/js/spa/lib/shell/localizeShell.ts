import { t } from '@/lib/i18n/t';
import type { Locale } from '@/lib/i18n/translator';
import type { ShellData } from './types';

/*
 * The shell API sends English nav labels. For the physio panel they are mapped to translations by the stable item
 * path (and the constant group label); anything unknown keeps the API label, and English is returned untouched.
 */

const PHYSIO_BASE = '/physio-dashboard';

const ITEM_KEYS: Record<string, string> = {
  '': 'dashboard',
  '/patients': 'patients',
  '/appointments': 'appointments',
  '/exercises': 'exercises',
  '/templates': 'templates',
  '/library': 'library',
  '/analysis': 'analytics',
  '/income-statement': 'my_income',
  '/subscription': 'subscription',
  '/reminders': 'reminders',
  '/notifications': 'notifications',
  '/settings': 'settings',
};

const GROUP_KEYS: Record<string, string> = { Clinical: 'group_clinical', Business: 'group_business', Account: 'group_account' };

function itemKey(url: string | null): string | null {
  if (url === null) {
    return null;
  }
  const start = url.indexOf(PHYSIO_BASE);
  if (start === -1) {
    return null;
  }
  const rest = url.slice(start + PHYSIO_BASE.length).split(/[?#]/)[0].replace(/\/+$/, '');

  return ITEM_KEYS[rest] ?? null;
}

const translate = (key: string | null, fallback: string): string => (key === null ? fallback : t(`physio.shell_nav.${key}`));

/** The physio shell with translated nav, group, search and panel labels; the same object for any other panel or English. */
export function localizeShell(shell: ShellData, locale: Locale): ShellData {
  if (shell.panel !== 'physio' || locale === 'en') {
    return shell;
  }

  return {
    ...shell,
    panel_label: t('physio.shell_nav.panel_physio'),
    navigation: shell.navigation.map((group) => ({
      ...group,
      label: group.label === null ? null : translate(GROUP_KEYS[group.label] ?? null, group.label),
      items: group.items.map((item) => ({ ...item, label: translate(itemKey(item.url), item.label) })),
    })),
    search: shell.search.map((page) => ({
      ...page,
      label: translate(itemKey(page.url), page.label),
      group: page.group === null ? null : translate(GROUP_KEYS[page.group] ?? null, page.group),
    })),
  };
}
