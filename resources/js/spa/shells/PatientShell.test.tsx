// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, reply, type Handler } from '@/test/api';
import { allByRole, byRole, hasText, key, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { meData, navGroup, navItem, shellData } from '@/test/shell';
import { PatientShell } from './PatientShell';

const shell = shellData('patient', {
  navigation: [navGroup(null, [navItem('Home', '/patient-dashboard'), navItem('Exercises', '/patient-dashboard/exercises'), navItem('Appointments', '/patient-dashboard/appointments')])],
});

const open = (extra: Record<string, Handler> = {}) =>
  renderPage(<PatientShell />, {
    path: '/patient-dashboard',
    route: '/patient-dashboard/*',
    panel: 'patient',
    routes: { 'GET /me': meData('patient'), 'GET /patient/shell': { data: shell }, 'PUT /patient/theme': { data: { theme: 'dark' } }, ...extra },
  });

async function openAccountMenu(root: HTMLElement) {
  await waitFor(() => byRole(root, 'button', 'Account menu'));
  await key(byRole(root, 'button', 'Account menu'), 'Enter');
  return waitFor(() => byRole(root, 'menu'), 'the account menu');
}

afterEach(() => {
  delete window.theralinkPatientTheme;
  document.documentElement.removeAttribute('data-theme');
});

describe('PatientShell', () => {
  it('calls the panel "Your treatment" in the header, and "Treatment" on the phone bar', async () => {
    const page = await open();
    await waitFor(() => byRole(page.root, 'navigation', 'Mobile navigation'));

    expect(hasText(page.root.querySelector('[data-shell-header]')!, 'Your treatment')).toBe(true);
    const phoneBar = byRole(page.root, 'navigation', 'Mobile navigation')!;
    expect(allByRole(phoneBar, 'link').map((link) => link.textContent)).toEqual(['Treatment', 'Exercises', 'Appointments']);
    expect(byRole(phoneBar, 'button', 'More')).toBeNull();
  });

  it('puts the theme and the profile link in the account menu', async () => {
    const page = await open();
    const menu = await openAccountMenu(page.root);

    expect(allByRole(menu, 'menuitemradio').map((item) => item.textContent)).toEqual(['System', 'Light', 'Dark', 'Colored']);
    expect(byRole(menu, 'menuitem', 'Profile & appearance')?.getAttribute('href')).toBe('/patient-dashboard/settings');
  });

  it('applies a theme at once and saves it, through the theme manager', async () => {
    const setTheme = vi.fn((theme: string) => theme);
    window.theralinkPatientTheme = { setTheme, getTheme: () => 'colored', getPreference: () => 'colored' } as never;
    const page = await open();
    const menu = await openAccountMenu(page.root);

    await press(byRole(menu, 'menuitemradio', 'Dark'));

    expect(document.documentElement.getAttribute('data-theme')).toBe('dark');
    expect(setTheme).toHaveBeenCalledWith('dark');
    await waitFor(() => page.api.calls('PUT /patient/theme').length === 1);
    expect(bodyOf(page.api.last('PUT /patient/theme'))).toEqual({ theme: 'dark' });
  });

  it('puts the previous theme back when the save fails, though picking closed the menu', async () => {
    const setTheme = vi.fn((theme: string) => theme);
    window.theralinkPatientTheme = { setTheme, getTheme: () => 'colored', getPreference: () => 'colored' } as never;
    const page = await open({ 'PUT /patient/theme': reply(500, {}) });
    const menu = await openAccountMenu(page.root);

    await press(byRole(menu, 'menuitemradio', 'Light'));

    await waitFor(() => setTheme.mock.calls.length === 2, 'the theme to roll back');
    expect(setTheme.mock.calls).toEqual([['light'], ['colored']]);
    expect(document.documentElement.getAttribute('data-theme')).toBe('colored');
  });
});
