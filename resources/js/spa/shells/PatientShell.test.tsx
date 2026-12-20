// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { bodyOf } from '@/test/api';
import { allByRole, byRole, hasText, key, press, textOf, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { meData, navGroup, navItem, shellData } from '@/test/shell';
import { PatientShell } from './PatientShell';

const home = navItem('Home', '/patient-dashboard', { icon: 'heroicon-o-home' });
const visits = navItem('Visits','/patient-dashboard/visits',{icon:'heroicon-o-calendar-days'});
const care = navItem('Care','/patient-dashboard/care',{icon:'heroicon-o-heart', active_paths: ['/patient-dashboard/care', '/patient-dashboard/therapist/*', '/patient-dashboard/case/*'] });
const notifications = navItem('Notifications', '/patient-dashboard/notifications', { icon: 'heroicon-o-bell', badge: 'notifications' });
const profile = navItem('Profile', '/patient-dashboard/profile', { icon: 'heroicon-o-user-circle' });

const shell = shellData('patient', {
  navigation: [navGroup(null, [home, visits, care, notifications, profile])],
  badges: { notifications: 3, contact_submissions: null },
  brand: { logo: '/Images/white-logo-dashbaord.png', logo_light: '/Images/Logo-dashboards.webp', icon: '/Images/white icon.png', icon_light: '/Images/black icon.png' },
  urls: { dashboard: '/patient-dashboard', logout: '/patient-dashboard/logout', settings: '/patient-dashboard/profile' },
});

const open = (options: { path?: string; locale?: 'en' | 'ar' } = {}) =>
  renderPage(<PatientShell />, {
    path: options.path ?? '/patient-dashboard',
    route: '/patient-dashboard/*',
    panel: 'patient',
    locale: options.locale,
    routes: { 'GET /me': meData('patient'), 'GET /patient/shell': { data: shell }, 'GET /patient/notifications/unread-count': { data: { unread_count: 3 } } },
  });

const pt = (root: ParentNode, name: string) => [...root.querySelectorAll<HTMLElement>('[data-pt]')].filter((node) => node.dataset.pt?.split(' ').includes(name));

beforeEach(() => {
  document.cookie = 'patient_sidebar_state=; path=/; max-age=0';
  window.localStorage.removeItem('patient_sidebar_state_desktop_open');
});

afterEach(() => {
  delete window.theralinkPatientTheme;
  document.documentElement.removeAttribute('data-theme');
  vi.unstubAllGlobals();
});

describe('PatientShell', () => {
  it('shows the four primary destinations with notifications in the header', async () => {
    const page = await open();
    await waitFor(() => pt(page.root, 'mobile-nav')[0]);

    expect(hasText(pt(page.root, 'breadcrumb')[0]!, 'Your treatment')).toBe(true);
    const bar = pt(page.root, 'mobile-nav')[0]!;
    expect(bar.getAttribute('aria-label')).toBe('Main navigation');
    expect(allByRole(bar, 'link').map((link) => link.textContent)).toEqual(['Home','Visits','Care','Profile']);
    expect(pt(page.root, 'mobile-nav-link')).toHaveLength(4);
    expect(pt(page.root, 'mobile-header')[0]?.querySelector('img')?.alt).toBe('TheraLink');
    expect(pt(page.root,'topbar')[0]?.querySelector('a[href="/patient-dashboard/notifications"]')).not.toBeNull();
  });

  it('lists all destinations in the sidebar with the unread count, and marks the current one', async () => {
    const page = await open();
    await waitFor(() => pt(page.root, 'sidebar')[0]);

    const items = pt(page.root, 'nav-item');
    expect(items.map((item) => textOf(item))).toEqual(['Home','Visits','Care','Notifications','Profile']);
    expect(pt(page.root, 'nav-item-active').map((item) => textOf(item))).toEqual(['Home']);
    expect(items[0]!.getAttribute('aria-current')).toBe('page');
    expect(textOf(items[3]!.parentElement)).toBe('Notifications3');
    expect(pt(page.root, 'sidebar-logo')[0]?.getAttribute('href')).toBe('/patient-dashboard');
  });

  it('keeps Care selected on a therapist or case page', async () => {
    const page = await open({ path: '/patient-dashboard/case/abc' });
    await waitFor(() => pt(page.root, 'nav-item-active')[0]);

    expect(pt(page.root, 'nav-item-active').map((item) => textOf(item))).toEqual(['Care']);
  });

  it('shows the account, with Sign out, at the foot of the sidebar', async () => {
    const page = await open();
    const footer = await waitFor(() => pt(page.root, 'account-footer')[0]);

    expect(hasText(footer, 'Maya Saab')).toBe(true);
    expect(hasText(footer, 'maya@example.test')).toBe(true);
    expect(byRole(footer, 'button', 'Sign out')?.closest('form')?.getAttribute('action')).toBe('/patient-dashboard/logout');
    expect(footer.querySelector('a')?.getAttribute('href')).toBe('/patient-dashboard/profile');
  });

  it('opens the account menu with Profile & appearance and Sign out, and no theme list', async () => {
    const page = await open();
    const trigger = await waitFor(() => byRole(page.root, 'button', 'Account menu'));
    expect(byRole(page.root, 'menu')).toBeNull();

    await press(trigger);
    const menu = await waitFor(() => byRole(page.root, 'menu'), 'the account menu');

    expect(allByRole(menu, 'menuitem').map((item) => item.textContent)).toEqual(['Profile & appearance', 'Sign out']);
    expect(byRole(menu, 'menuitem', 'Profile & appearance')?.getAttribute('href')).toBe('/patient-dashboard/profile');
    expect(allByRole(menu, 'menuitemradio')).toHaveLength(0);

    await key(trigger, 'Escape');
    expect(byRole(page.root, 'menu')).toBeNull();
  });

  it('collapses to the icon rail with Ctrl+B and remembers it like production', async () => {
    const page = await open();
    const sidebar = await waitFor(() => pt(page.root, 'sidebar')[0]);
    expect(sidebar.dataset.state).toBe('expanded');

    const event = new KeyboardEvent('keydown', { key: 'b', ctrlKey: true, bubbles: true, cancelable: true });
    window.dispatchEvent(event);
    await waitFor(() => sidebar.dataset.state === 'collapsed');

    expect(sidebar.dataset.collapsible).toBe('icon');
    expect(window.localStorage.getItem('patient_sidebar_state_desktop_open')).toBe('false');
    expect(document.cookie).toContain('patient_sidebar_state=false');
  });

  it('starts on the rail when the stored choice says so', async () => {
    window.localStorage.setItem('patient_sidebar_state_desktop_open', 'false');
    const page = await open();

    expect((await waitFor(() => pt(page.root, 'sidebar')[0])).dataset.state).toBe('collapsed');
  });

  it('offers Arabic in the top bar, saves the choice, then reloads', async () => {
    const reload = vi.fn();
    vi.stubGlobal('location', { ...window.location, reload });
    const page = await open();
    page.api.on('PUT /locale', { data: { locale: 'ar' } });
    const toggle = await waitFor(() => byRole(page.root, 'button', 'Switch to Arabic'));

    expect(toggle.textContent).toBe('العربية');
    await press(toggle);

    await waitFor(() => reload.mock.calls.length === 1, 'the reload');
    expect(bodyOf(page.api.last('PUT /locale'))).toEqual({ locale: 'ar' });
  });

  it('reads in Arabic with the switch back to English', async () => {
    const page = await open({ locale: 'ar' });
    await waitFor(() => pt(page.root, 'sidebar')[0]);

    expect(byRole(page.root, 'button', 'التبديل إلى الإنجليزية')?.textContent).toBe('English');
    expect(pt(page.root, 'nav-item').map((item) => textOf(item))).toEqual(['الرئيسية','المواعيد','العلاج','الإشعارات', 'الملف الشخصي']);
    expect(textOf(pt(page.root, 'mobile-nav')[0])).toContain('العلاج');
    expect(hasText(pt(page.root, 'breadcrumb')[0]!, 'علاجك')).toBe(true);
    expect(byRole(page.root, 'button', 'قائمة الحساب')).not.toBeNull();
  });
});
