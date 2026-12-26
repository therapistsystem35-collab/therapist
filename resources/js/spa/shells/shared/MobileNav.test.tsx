// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { allByRole, byRole, press, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { navGroup, navItem, shellData } from '@/test/shell';
import { AppShell } from './AppShell';

const shell = shellData('physio', {
  navigation: [
    navGroup(null, [navItem('Dashboard', '/physio-dashboard'), navItem('Patients', '/physio-dashboard/patients'), navItem('Appointments', '/physio-dashboard/appointments')]),
    navGroup('Practice', [
      navItem('Analytics', '/physio-dashboard/analysis'),
      navItem('Income', '/physio-dashboard/income-statement'),
      navItem('Help centre', 'https://help.theralink.test', { new_tab: true }),
      navItem('Templates', null, { ghost: true }),
    ]),
  ],
});

const open = (path: string, primary?: string[]) =>
  renderPage(<AppShell shell={shell} mobile="more" mobilePrimary={primary} />, { path, route: '/physio-dashboard/*' });

const bar = (root: HTMLElement) => byRole(root, 'navigation', 'Mobile navigation')!;

describe('MobileNav (more)', () => {
  it('pins the chosen pages and puts the rest, with sign out, behind More', async () => {
    const page = await open('/physio-dashboard', ['/physio-dashboard', '/physio-dashboard/appointments']);
    expect(allByRole(bar(page.root), 'link').map((link) => link.textContent)).toEqual(['Dashboard', 'Appointments']);

    await press(byRole(bar(page.root), 'button', 'More'));
    const sheet = await waitFor(() => byRole(page.root, 'dialog', /More/), 'the More sheet');

    expect(allByRole(sheet, 'link').map((link) => link.textContent)).toEqual(['Patients', 'Analytics', 'Income', 'Help centre']);
    expect(byRole(sheet, 'link', 'Help centre')?.getAttribute('target')).toBe('_blank');
    expect(byRole(sheet, 'button', 'Sign out')).not.toBeNull();
  });

  it('pins the first three pages without a list, and marks a sub-page under its section', async () => {
    const page = await open('/physio-dashboard/patients/profile');

    expect(allByRole(bar(page.root), 'link').map((link) => link.textContent)).toEqual(['Dashboard', 'Patients', 'Appointments']);
    expect(byRole(bar(page.root), 'link', 'Patients')?.getAttribute('aria-current')).toBe('page');
    expect(byRole(bar(page.root), 'link', 'Dashboard')?.hasAttribute('aria-current')).toBe(false);
  });

  it('closes the sheet after going to a page from it', async () => {
    const page = await open('/physio-dashboard');
    await press(byRole(bar(page.root), 'button', 'More'));
    const sheet = await waitFor(() => byRole(page.root, 'dialog', /More/), 'the More sheet');

    await press(byRole(sheet, 'link', 'Analytics'));

    expect(page.location().pathname).toBe('/physio-dashboard/analysis');
    await waitForGone(() => byRole(page.root, 'dialog', /More/), 'the More sheet');
  });
});

describe('MobileNav (Physio look)', () => {
  it('labels the first tab with the home label and sizes the bar from the shell variables', async () => {
    const page = await renderPage(<AppShell shell={shell} mobile="more" homeLabel="Home" />, { path: '/physio-dashboard/patients', route: '/physio-dashboard/*' });

    expect(allByRole(bar(page.root), 'link').map((link) => link.textContent)).toEqual(['Home', 'Patients', 'Appointments']);
    expect(bar(page.root).className).toContain('min-h-[calc(var(--shell-bottom-nav-h)+env(safe-area-inset-bottom))]');
    expect(byRole(bar(page.root), 'link', 'Patients')?.className).toContain('bg-tile');
    expect(byRole(bar(page.root), 'link', 'Patients')?.className).toContain('min-h-(--shell-bottom-nav-item-min-h)');
  });

  it('keeps the Admin bar and More drawer as they were', async () => {
    const admin = { ...shell, panel: 'admin' as const };
    const page = await renderPage(<AppShell shell={admin} mobile="more" />, { path: '/physio-dashboard', route: '/physio-dashboard/*' });

    expect(bar(page.root).className).toBe('fixed inset-x-0 bottom-0 z-30 flex border-t border-border bg-background md:hidden');
    await press(byRole(bar(page.root), 'button', 'More'));
    const drawer = await waitFor(() => byRole(page.root, 'dialog', /More/), 'the More drawer');
    expect(byRole(drawer, 'button', 'Sign out')).not.toBeNull();
  });
});

describe('MobileNav (all)', () => {
  it('lists every page and has no More', async () => {
    const page = await renderPage(<AppShell shell={shell} mobile="all" />, { path: '/physio-dashboard', route: '/physio-dashboard/*' });

    expect(allByRole(bar(page.root), 'link')).toHaveLength(6);
    expect(byRole(bar(page.root), 'button', 'More')).toBeNull();
  });
});
