// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { meData, navGroup, navItem, shellData } from '@/test/shell';
import { AdminShell } from './AdminShell';

const shell = shellData('admin', {
  brand: { logo: '/white-logo.png', logo_light: '/dark-logo.webp', icon: '/white-icon.png', icon_light: '/black-icon.png' },
  navigation: [navGroup(null, [navItem('Dashboard', '/admin-dashboard'), navItem('Contact submissions', '/admin-dashboard/contact-submissions', { badge: 'contact-submissions' })])],
  badges: { notifications: null, contact_submissions: 3 },
});

const open = (unviewed: number, data = shell, path = '/admin-dashboard') =>
  renderPage(<AdminShell />, {
    path,
    route: '/admin-dashboard/*',
    panel: 'admin',
    routes: {
      'GET /me': meData('admin'),
      'GET /admin/shell': { data },
      'GET /admin/contact-submissions/unviewed-count': { data: { unviewed_count: unviewed } },
    },
  });

describe('AdminShell', () => {
  it.each(['leads', 'whatsapp-messages', 'patients'])('shows no sidebar search on %s', async (route) => {
    const data = { ...shell, search: [{ label: 'Dashboard', url: '/admin-dashboard', group: null, icon: null }] };
    const page = await open(0, data, `/admin-dashboard/${route}`);
    await waitFor(() => byRole(page.root, 'link', /^Contact submissions/));
    expect(byRole(page.root, 'button', /^Search/)).toBeNull();
  });

  it.each([
    ['leads', false],
    ['patients', false],
    ['patient-detail?patient=1', false],
    ['whatsapp-messages', true],
  ])('sizes the page body on %s (capped: %s)', async (route, capped) => {
    const page = await open(0, shell, `/admin-dashboard/${route}`);
    await waitFor(() => byRole(page.root, 'link', /^Contact submissions/));
    const body = page.root.querySelector('[data-shell-body]');
    expect(body?.classList.contains('max-w-content')).toBe(capped);
    expect(body?.className).toContain('[scrollbar-gutter:stable]');
  });

  it('keeps the patients navigation item active while reading a patient', async () => {
    const data = { ...shell, navigation: [navGroup(null, [navItem('Patients', '/admin-dashboard/patients')])] };
    const page = await open(0, data, '/admin-dashboard/patient-detail?patient=1');
    const link = await waitFor(() => byRole(page.root, 'link', 'Patients'));
    expect(link.getAttribute('aria-current')).toBe('page');
  });

  it('has no top bar, and shows the unviewed contact submissions count', async () => {
    const page = await open(3);
    await waitFor(() => byRole(page.root, 'link', /^Contact submissions/));

    expect(page.root.querySelector('[data-shell-header]')).toBeNull();
    expect(byRole(page.root, 'button', 'Search pages…')).toBeNull();
    expect(byRole(page.root, 'link', 'Contact submissions3')).not.toBeNull();
  });

  it('shows the maintenance banner with a link to Settings only while maintenance mode is on', async () => {
    const on = await open(0, { ...shell, maintenance_mode: true });
    await waitFor(() => on.root.querySelector('[data-slot="alert"]'));

    expect(on.root.querySelector('[data-slot="alert"]')?.getAttribute('role')).toBe('alert');
    expect(on.root.querySelector('[data-slot="alert"]')?.textContent).toContain('Maintenance mode is on. Only admins can use TheraLink.');
    expect(byRole(on.root, 'link', 'Settings')?.getAttribute('href')).toBe('/admin-dashboard/settings');
  });

  it('shows no maintenance banner while maintenance mode is off', async () => {
    const page = await open(0, { ...shell, maintenance_mode: false });
    await waitFor(() => byRole(page.root, 'link', /^Contact submissions/));

    expect(page.root.querySelector('[data-slot="alert"]')).toBeNull();
  });

  it('keeps the collapse button in the sidebar, next to the logo', async () => {
    const page = await open(0);
    await waitFor(() => byRole(page.root, 'link', /^Contact submissions/));

    const toggle = byRole(page.root, 'button', 'Toggle sidebar');
    expect(toggle?.closest('[data-shell-sidebar]')).not.toBeNull();
  });

  it('paints the shell in the stored admin theme', async () => {
    window.theralinkAdminTheme = { getTheme: () => 'dark', setTheme: (theme: string) => theme };
    const page = await open(0);
    await waitFor(() => byRole(page.root, 'link', /^Contact submissions/));

    expect(page.root.querySelector('[data-shell]')?.getAttribute('data-theme')).toBe('dark');
    delete window.theralinkAdminTheme;
  });

  it.each([
    ['colored', '/white-logo.png'],
    ['dark', '/white-logo.png'],
    ['white', '/dark-logo.webp'],
  ])('shows the matching logo on the %s theme', async (theme, logo) => {
    document.documentElement.setAttribute('data-theme', theme);
    const page = await open(0);
    await waitFor(() => byRole(page.root, 'link', /^Contact submissions/));

    expect(page.root.querySelector('[data-shell-sidebar] img[alt="TheraLink"]')?.getAttribute('src')).toBe(logo);
    document.documentElement.removeAttribute('data-theme');
  });

  it('shows no count once everything was viewed', async () => {
    const page = await open(0);
    await waitFor(() => byRole(page.root, 'link', /^Contact submissions/));

    await waitFor(() => byRole(page.root, 'link', 'Contact submissions'), 'the count to clear');
  });

  it('sends a non-admin account to its own panel', async () => {
    const page = await renderPage(<AdminShell />, {
      path: '/admin-dashboard',
      route: '/admin-dashboard/*',
      panel: null,
      routes: { 'GET /me': meData('physio'), 'GET /admin/shell': { data: shell } },
    });

    expect(byRole(page.root, 'link', /^Contact submissions/)).toBeNull();
  });
});
