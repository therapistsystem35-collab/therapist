// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { bodyOf, reply } from '@/test/api';
import { allByRole, byRole, hasText, key, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { meData, navGroup, navItem, shellData } from '@/test/shell';
import type { Handler } from '@/test/api';
import { PhysioShell } from './PhysioShell';

const shell = shellData('physio', {
  navigation: [
    navGroup(null, [
      navItem('Dashboard', '/physio-dashboard'),
      navItem('Patients', '/physio-dashboard/patients', { active_paths: ['/physio-dashboard/patients*'] }),
      navItem('Appointments', '/physio-dashboard/appointments'),
      navItem('Notifications', '/physio-dashboard/notifications', { badge: 'notifications' }),
    ]),
  ],
  badges: { notifications: 2, contact_submissions: null },
});

function routes(extra: Record<string, Handler> = {}): Record<string, Handler> {
  return {
    'GET /me': meData('physio'),
    'GET /physio/shell': { data: shell },
    'GET /physio/brief-usage': { data: { enabled: true, used: 3, limit: 10, percent: 30 } },

    'GET /physio/popups': { data: { referral_gift: false, expiry_notice: null, daily_briefing_seen_today: true } },
    'GET /physio/notifications/unread-count': { data: { unread_count: 2 } },
    'PUT /locale': { data: { locale: 'ar' } },
    'PUT /physio/panel-theme': { data: { theme: 'dark' } },
    ...extra,
  };
}

const open = (path = '/physio-dashboard', extra: Record<string, Handler> = {}) =>
  renderPage(<PhysioShell />, { path, route: '/physio-dashboard/*', routes: routes(extra) });

const gate = () => document.getElementById('tl-css-gate');

afterEach(() => document.documentElement.classList.remove('tl-css-pending'));

describe('PhysioShell', () => {
  it('holds the full-page loader until the shell arrives, then shows the nav and drops the curtain', async () => {
    document.documentElement.classList.add('tl-css-pending');
    let release: (value: unknown) => void = () => undefined;
    const page = await open('/physio-dashboard', { 'GET /physio/shell': () => new Promise((resolve) => (release = resolve)) });
    expect(gate()?.getAttribute('aria-busy')).toBe('true');
    expect(byRole(page.root, 'link', 'Patients')).toBeNull();

    release({ data: shell });
    await waitFor(() => byRole(page.root, 'link', 'Patients'), 'the sidebar');

    expect(gate()?.getAttribute('aria-busy')).toBe('false');
    expect(document.documentElement.classList.contains('tl-css-pending')).toBe(false);
    expect(document.title).toBe('TheraLink');
  });

  it('marks the current page in the nav and shows the unread count', async () => {
    const page = await open('/physio-dashboard/patients/profile');
    await waitFor(() => byRole(page.root, 'link', 'Patients'));

    expect(byRole(page.root, 'link', 'Patients')?.getAttribute('aria-current')).toBe('page');
    expect(byRole(page.root, 'link', 'Dashboard')?.hasAttribute('aria-current')).toBe(false);
    const notifications = byRole(page.root, 'link', /^Notifications/);
    expect(notifications).not.toBeNull();
    expect(notifications?.closest('li')?.textContent).toContain('2');
  });

  it('uses the inset shell frame so the page card floats beside the rail', async () => {
    const page = await open();
    await waitFor(() => byRole(page.root, 'link', 'Patients'));

    expect(page.root.querySelector('[data-shell]')?.getAttribute('data-shell-variant')).toBe('inset');
    expect(page.root.querySelector('[data-slot="sidebar"]')?.getAttribute('data-variant')).toBe('inset');
  });

  it('offers a full-page retry when the shell fails to load', async () => {
    const page = await open('/physio-dashboard', { 'GET /physio/shell': reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on('GET /physio/shell', { data: shell });
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byRole(page.root, 'link', 'Patients'));
  });

  it('shows the case-brief meter in the sidebar only when briefs are on', async () => {
    const on = await open();
    await waitFor(() => hasText(on.root, 'Case briefs'));
    expect(hasText(on.root, '3 / 10')).toBe(true);
    on.unmount();

    const off = await open('/physio-dashboard', { 'GET /physio/brief-usage': { data: { enabled: false, used: 0, limit: 0, percent: 0 } } });
    await waitFor(() => byRole(off.root, 'link', 'Patients'));
    expect(hasText(off.root, 'Case briefs')).toBe(false);
  });

  it('opens the daily briefing from the header', async () => {
    const page = await open('/physio-dashboard', { 'POST /physio/daily-briefing': reply(500, {}) });
    await waitFor(() => byRole(page.root, 'button', 'Daily briefing'));

    await press(byRole(page.root, 'button', 'Daily briefing'));
    await waitFor(() => page.api.calls('POST /physio/daily-briefing').length === 1, 'the briefing request');
    expect(byRole(page.root, 'dialog')).not.toBeNull();
  });

  it('hides shell chrome on appointments to give the calendar the full workspace height', async () => {
    const standard = await open('/physio-dashboard');
    await waitFor(() => byRole(standard.root, 'button', 'Search pages…'));
    expect(byRole(standard.root, 'button', 'Daily briefing')).not.toBeNull();
    standard.unmount();

    const appointments = await open('/physio-dashboard/appointments');
    await waitFor(() => byRole(appointments.root, 'link', 'Patients'));
    expect(appointments.root.querySelector('[data-shell-header]')).toBeNull();
    expect(byRole(appointments.root, 'button', 'Search pages…')).toBeNull();
    expect(byRole(appointments.root, 'button', 'Daily briefing')).toBeNull();
    expect(byRole(appointments.root, 'link', 'Appointments')).not.toBeNull();
  });

  it('keeps language and theme preferences inside the account menu', async () => {
    const page = await open();
    await waitFor(() => byRole(page.root, 'button', 'Account menu'));
    const bar = page.root.querySelector('[data-shell-header]') as HTMLElement;
    const names = allByRole(bar, 'button').map((button) => button.getAttribute('aria-label') ?? button.textContent ?? '');
    expect(names).toContain('Daily briefing');
    expect(names).not.toContain('Switch to Arabic');
    expect(names.some((label) => label.includes('Colored'))).toBe(false);

    await key(byRole(page.root, 'button', 'Account menu'), 'Enter');
    const menu = await waitFor(() => byRole(page.root, 'menu', 'Account menu'), 'the account menu');
    expect(hasText(menu, 'Language')).toBe(true);
    expect(hasText(menu, 'Theme')).toBe(true);
    expect(allByRole(menu, 'menuitemradio').map((item) => item.textContent?.trim())).toEqual(['English', 'العربية', 'Colored', 'White', 'Dark']);
    expect(byRole(menu, 'menuitemradio', 'English')?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(menu, 'menuitemradio', 'Colored')?.getAttribute('aria-checked')).toBe('true');
    expect(allByRole(menu, 'menuitem').map((item) => item.textContent?.trim())).toEqual(['Sign out']);

    await key(menu, 'ArrowDown');
    expect(document.activeElement?.getAttribute('role')).toBe('menuitemradio');
    expect(document.activeElement?.className).toContain('focus-visible:shadow-focus');
    await key(menu, 'Escape');
    await waitFor(() => byRole(page.root, 'menu', 'Account menu') === null, 'the menu to close on Escape');
    expect(document.activeElement).toBe(byRole(page.root, 'button', 'Account menu'));

    await key(byRole(page.root, 'button', 'Account menu'), 'Enter');
    const reopened = await waitFor(() => byRole(page.root, 'menu', 'Account menu'), 'the reopened account menu');

    await press(byRole(reopened, 'menuitemradio', 'Dark'));
    await waitFor(() => page.api.calls('PUT /physio/panel-theme').length === 1, 'the theme save');
    expect(bodyOf(page.api.last('PUT /physio/panel-theme'))).toEqual({ theme: 'dark' });
    expect(byRole(page.root, 'menu')).toBeNull();
  });

  it('keeps the toggle in the sidebar and calls the first phone tab Home', async () => {
    const page = await open();
    await waitFor(() => byRole(page.root, 'button', 'Account menu'));

    expect(byRole(page.root.querySelector('[data-slot="sidebar-header"]') as HTMLElement, 'button', 'Toggle sidebar')).not.toBeNull();
    expect(byRole(byRole(page.root, 'navigation', 'Mobile navigation')!, 'link', 'Home')).not.toBeNull();
  });

  it('signs out through the logout form from the account menu', async () => {
    const page = await open();
    await waitFor(() => byRole(page.root, 'button', 'Account menu'));
    const posted: string[] = [];
    page.root.addEventListener('submit', (event) => {
      event.preventDefault();
      posted.push((event.target as HTMLFormElement).getAttribute('action') ?? '');
    });

    await key(byRole(page.root, 'button', 'Account menu'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Sign out')));

    expect(posted).toEqual(['/logout']);
  });
});
