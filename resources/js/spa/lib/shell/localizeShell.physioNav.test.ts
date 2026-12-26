import { describe, expect, it } from 'vitest';
import { setActiveTranslator } from '@/lib/i18n/t';
import { fullCatalog } from '@/lib/i18n/server';
import { createTranslator } from '@/lib/i18n/translator';
import { navGroup, navItem, shellData } from '@/test/shell';
import { localizeShell } from './localizeShell';

/** The 11 Physio sidebar items exactly as `SpaShellBuilder::physioItems()` sends them (group, English label, path). */
const PHYSIO_ITEMS = [
  ['Clinical', 'Dashboard', '/physio-dashboard'],
  ['Clinical', 'Patients', '/physio-dashboard/patients'],
  ['Clinical', 'Appointments', '/physio-dashboard/appointments'],
  ['Clinical', 'Exercises', '/physio-dashboard/exercises'],
  ['Clinical', 'Templates', '/physio-dashboard/templates'],
  ['Business', 'Analytics', '/physio-dashboard/analysis'],
  ['Business', 'My Income', '/physio-dashboard/income-statement'],
  ['Business', 'Subscription', '/physio-dashboard/subscription'],
  ['Account', 'WhatsApp reminders', '/physio-dashboard/reminders'],
  ['Account', 'Notifications', '/physio-dashboard/notifications'],
  ['Account', 'Settings', '/physio-dashboard/settings'],
] as const;

describe('localizeShell with the real Arabic catalog', () => {
  it('translates every Physio sidebar item and search entry; none keeps its English label', () => {
    setActiveTranslator(createTranslator('ar', fullCatalog('ar')));
    const groups = ['Clinical', 'Business', 'Account'].map((group) =>
      navGroup(group, PHYSIO_ITEMS.filter(([name]) => name === group).map(([, label, url]) => navItem(label, url))),
    );
    const search = PHYSIO_ITEMS.map(([group, label, url]) => ({ label, url, group, icon: null }));

    const shell = localizeShell(shellData('physio', { navigation: groups, search }), 'ar');

    const english = new Set<string>(PHYSIO_ITEMS.map(([, label]) => label));
    const labels = shell.navigation.flatMap((group) => group.items.map((item) => item.label));
    expect(labels).toHaveLength(11);
    expect(labels.filter((label) => english.has(label))).toEqual([]);
    expect(shell.search.filter((page) => english.has(page.label))).toEqual([]);
    expect(labels.every((label) => /[؀-ۿ]/.test(label))).toBe(true);
  });
});
