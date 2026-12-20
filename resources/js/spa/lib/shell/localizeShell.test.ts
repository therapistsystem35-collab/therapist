import { describe, expect, it } from 'vitest';
import { createTranslator } from '@/lib/i18n/translator';
import { setActiveTranslator } from '@/lib/i18n/t';
import { navGroup, navItem, shellData } from '@/test/shell';
import { localizeShell } from './localizeShell';

const nav = {
  navigation: [
    navGroup('Clinical', [navItem('Dashboard', '/physio-dashboard'), navItem('Patients', '/physio-dashboard/patients'), navItem('Mystery', '/physio-dashboard/mystery')]),
    navGroup('Business', [navItem('Analytics', '/physio-dashboard/analysis'), navItem('My Income', '/physio-dashboard/income-statement')]),
    navGroup('Account', [navItem('Notifications', '/physio-dashboard/notifications'), navItem('Settings', '/physio-dashboard/settings')]),
  ],
  search: [{ label: 'Analytics', url: '/physio-dashboard/analysis', group: 'Business', icon: null }],
};

const catalog = {
  physio: {
    shell_nav: { dashboard: 'لوحة التحكم', patients: 'المرضى', analytics: 'التحليلات', my_income: 'دخلي', notifications: 'الإشعارات', settings: 'الإعدادات', group_clinical: 'السريري', group_business: 'الأعمال', group_account: 'الحساب', panel_physio: 'المعالج' },
  },
};

describe('localizeShell', () => {
  setActiveTranslator(createTranslator('ar', catalog));

  it('returns the very same shell in English', () => {
    const shell = shellData('physio', nav);
    expect(localizeShell(shell, 'en')).toBe(shell);
  });

  it('leaves the other panels alone', () => {
    const shell = shellData('patient', nav);
    expect(localizeShell(shell, 'ar')).toBe(shell);
  });

  it('translates physio nav, groups, search and the panel label by item path, keeping unknown labels', () => {
    const shell = localizeShell(shellData('physio', nav), 'ar');

    expect(shell.panel_label).toBe('المعالج');
    expect(shell.navigation.map((group) => group.label)).toEqual(['السريري', 'الأعمال', 'الحساب']);
    expect(shell.navigation.flatMap((group) => group.items.map((item) => item.label))).toEqual(['لوحة التحكم', 'المرضى', 'Mystery', 'التحليلات', 'دخلي', 'الإشعارات', 'الإعدادات']);
    expect(shell.search[0]).toMatchObject({ label: 'التحليلات', group: 'الأعمال' });
    expect(shell.navigation[0].items[1].url).toBe('/physio-dashboard/patients');
  });
});
