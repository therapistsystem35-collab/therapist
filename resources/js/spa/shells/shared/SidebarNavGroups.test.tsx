// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { navGroup, navItem, shellData } from '@/test/shell';
import { AppShell } from './AppShell';
import { PlanLockProvider } from './PlanLockDialog';

const shell = shellData('physio', {
  navigation: [
    navGroup(null, [navItem('Dashboard', '/physio-dashboard')]),
    navGroup('Clinic', [navItem('Patients', '/physio-dashboard/patients', { active_paths: ['/physio-dashboard/patients*'] }), navItem('Locations', '/physio-dashboard/locations')], {
      collapsible: true,
      collapsed: true,
      persist_key: 'physio.nav.clinic',
    }),
    navGroup('Account', [navItem('Help centre', 'https://help.theralink.test', { new_tab: true }), navItem('Templates', null, { ghost: true })]),
  ],
});

const sidebar = (root: HTMLElement) => root.querySelector<HTMLElement>('[data-shell-sidebar]')!;
const open = (path: string) => renderPage(<AppShell shell={shell} />, { path, route: '/physio-dashboard/*' });

afterEach(() => window.localStorage.clear());

describe('SidebarNavGroups', () => {
  it('starts a collapsed group closed, opens it on request and remembers it', async () => {
    const page = await open('/physio-dashboard');
    expect(hasText(sidebar(page.root), 'Locations')).toBe(false);

    await press(byRole(sidebar(page.root), 'button', 'Clinic'));
    expect(byRole(sidebar(page.root), 'link', 'Locations')).not.toBeNull();
    expect(window.localStorage.getItem('physio.nav.clinic')).toBe('true');
  });

  it('keeps the group of the current page open and marks the page', async () => {
    window.localStorage.setItem('physio.nav.clinic', 'false');
    const page = await open('/physio-dashboard/patients/profile');

    expect(byRole(sidebar(page.root), 'link', 'Patients')?.getAttribute('aria-current')).toBe('page');
    expect(byRole(sidebar(page.root), 'link', 'Locations')).not.toBeNull();
  });

  it('opens an outside link in a new tab, and shows an upgrading page as text, not a link', async () => {
    const page = await open('/physio-dashboard');
    const help = byRole(sidebar(page.root), 'link', 'Help centre');

    expect(help?.getAttribute('target')).toBe('_blank');
    expect(help?.getAttribute('rel')).toBe('noopener noreferrer');
    expect(byRole(sidebar(page.root), 'link', /Templates/)).toBeNull();
    expect(hasText(sidebar(page.root), 'TemplatesUpgrading')).toBe(true);
  });

  it('routes a panel link on the client', async () => {
    const page = await open('/physio-dashboard/patients');

    await press(byRole(sidebar(page.root), 'link', 'Dashboard'));
    expect(page.location().pathname).toBe('/physio-dashboard');
  });

  it('opens the plan-lock upsell instead of navigating for a locked item', async () => {
    const lockedShell = shellData('physio', {
      navigation: [
        navGroup('Account', [
          navItem('WhatsApp reminders', '/physio-dashboard/reminders', {
            plan_lock: {
              title: 'WhatsApp reminders are on the Basic plan.',
              body: 'TheraLink sends your patients a WhatsApp reminder before each appointment.',
              chip: 'Basic plan',
              upgrade_url: '/physio-dashboard/subscription',
            },
          }),
        ], { collapsible: true, persist_key: 'physio.nav.account' }),
      ],
    });
    const page = await renderPage(
      <PlanLockProvider>
        <AppShell shell={lockedShell} />
      </PlanLockProvider>,
      { path: '/physio-dashboard', route: '/physio-dashboard/*' },
    );

    await press(byRole(sidebar(page.root), 'link', /WhatsApp reminders/));
    expect(page.location().pathname).toBe('/physio-dashboard');
    expect(hasText(page.root, 'WhatsApp reminders are on the Basic plan.')).toBe(true);
    expect(hasText(page.root, 'Upgrade plan')).toBe(true);
  });
});

describe('SidebarNavGroups on Physio', () => {
  const physio = shellData('physio', {
    badges: { notifications: 3, contact_submissions: null },
    navigation: [
      navGroup('Clinical', [navItem('Patients', '/physio-dashboard/patients')], { collapsible: true, persist_key: 'physio.nav.clinical' }),
      navGroup('Account', [navItem('Notifications', '/physio-dashboard/notifications', { badge: 'notifications' })], { collapsible: true, persist_key: 'physio.nav.account' }),
    ],
  });

  it('folds each group and remembers it', async () => {
    const page = await renderPage(<AppShell shell={physio} />, { path: '/physio-dashboard', route: '/physio-dashboard/*' });

    expect(byRole(sidebar(page.root), 'link', 'Patients')).not.toBeNull();
    await press(byRole(sidebar(page.root), 'button', 'Clinical'));
    expect(hasText(sidebar(page.root), 'Patients')).toBe(false);
    expect(window.localStorage.getItem('physio.nav.clinical')).toBe('false');
  });

  it('draws the notification count as a sibling of the link, at the end of the row', async () => {
    const page = await renderPage(<AppShell shell={physio} />, { path: '/physio-dashboard', route: '/physio-dashboard/*' });
    const link = byRole(sidebar(page.root), 'link', 'Notifications');
    const badge = sidebar(page.root).querySelector<HTMLElement>('[data-sidebar="menu-badge"]');

    expect(link?.textContent).toBe('Notifications');
    expect(badge?.textContent).toBe('3');
    expect(badge?.parentElement).toBe(link?.parentElement);
  });
});
