// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { meData, navGroup, navItem, shellData } from '@/test/shell';
import { AdminShell } from './AdminShell';

const shell = shellData('admin', {
  navigation: [navGroup(null, [navItem('Dashboard', '/admin-dashboard'), navItem('Contact submissions', '/admin-dashboard/contact-submissions', { badge: 'contact-submissions' })])],
  badges: { notifications: null, contact_submissions: 3 },
});

const open = (unviewed: number) =>
  renderPage(<AdminShell />, {
    path: '/admin-dashboard',
    route: '/admin-dashboard/*',
    panel: 'admin',
    routes: {
      'GET /me': meData('admin'),
      'GET /admin/shell': { data: shell },
      'GET /admin/contact-submissions/unviewed-count': { data: { unviewed_count: unviewed } },
    },
  });

describe('AdminShell', () => {
  it('shows the page search and the unviewed contact submissions count', async () => {
    const page = await open(3);
    await waitFor(() => byRole(page.root, 'link', /^Contact submissions/));

    expect(byRole(page.root, 'button', 'Search pages…')).not.toBeNull();
    expect(byRole(page.root, 'link', 'Contact submissions3')).not.toBeNull();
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
