// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply, type Handler } from '@/test/api';
import { byLabel, byRole, hasText, press, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SettingsPage } from './Settings';
import { SETTINGS_TABS, settingsPayload } from './settings/testing';
import { resolveTab } from './settings/types';

const open = (search = '', routes: Record<string, Handler> = { 'GET /physio/settings': { data: settingsPayload() } }) =>
  renderPage(<SettingsPage />, { path: `/physio-dashboard/settings${search}`, routes });

describe('SettingsPage', () => {
  it('opens on the profile section and titles the page', async () => {
    const page = await open();
    await waitFor(() => byRole(page.root, 'navigation', 'Settings sections'));

    expect(page.meta().title).toBe('Settings');
    expect(byRole(page.root, 'button', 'Profile')?.getAttribute('aria-current')).toBe('page');
    expect(hasText(page.root, 'Personal details')).toBe(true);
    expect(byRole(page.root, 'heading', 'Settings')).not.toBeNull();
    expect(hasText(page.root, 'Manage your profile, appointments, exercise library, categories and security.')).toBe(true);
  });

  it('opens the section in the URL, old section names included, and puts the picked section in the URL', async () => {
    const page = await open('?section=locations');
    await waitFor(() => hasText(page.root, 'Clinic locations'));
    expect(byRole(page.root, 'button', 'Practice')?.getAttribute('aria-current')).toBe('page');

    await press(byRole(page.root, 'button', 'Security'));
    expect(page.location().search).toBe('?section=security');
    expect(hasText(page.root, 'Change password')).toBe(true);
  });

  it.each([
    ['profile', /^First name/, 'Rana'],
    ['practice', /^LBP rate/, '91000'],
    ['reminders', /^Name on the message/, 'Rana'],
    ['security', /^New password/, 'new-secret-1'],
  ] as const)('asks before leaving edits to %s and keeps the draft on cancel', async (section, label, value) => {
    const page = await open(`?section=${section}`);
    const field = await waitFor(() => byLabel(page.root, label) as HTMLInputElement);
    await typeInto(field, value);
    await press(byRole(page.root, 'button', 'Exercises'));
    const prompt = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(page.location().search).toBe(`?section=${section}`);
    await press(byRole(prompt, 'button', 'Keep editing'));
    await waitForGone(() => byRole(page.root, 'alertdialog'));
    expect(field.value.replaceAll(',', '')).toBe(value);

    await press(byRole(page.root, 'button', 'Exercises'));
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog')), 'button', 'Discard'));
    await waitFor(() => page.location().search === '?section=exercises');
  });

  it('shows a notice instead of the Booking tab while the platform has online booking paused', async () => {
    const page = await open('?section=booking', { 'GET /physio/settings': { data: settingsPayload({ booking_paused: true }) } });
    const notice = await waitFor(() => page.root.querySelector('[data-booking-paused]') as HTMLElement | null, 'the paused notice');

    expect(hasText(notice, 'Online booking is paused for now')).toBe(true);
    expect(hasText(notice, 'the requests already waiting in your calendar still work')).toBe(true);
    expect(page.api.calls('GET /physio/settings/booking')).toHaveLength(0);
  });

  it('allows leaving a saved profile without a second prompt', async () => {
    const page = await open('', {
      'GET /physio/settings': { data: settingsPayload() },
      'PUT /physio/settings/profile': { data: { saved: true } },
    });
    await typeInto(await waitFor(() => byLabel(page.root, /^First name/)), 'Rana');
    await press(byRole(page.root, 'button', 'Save changes'));
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog')), 'button', 'Confirm save'));
    await waitForGone(() => byRole(page.root, 'alertdialog'));
    await press(byRole(page.root, 'button', 'Security'));
    expect(page.location().search).toBe('?section=security');
  });

  it('lists the sections in a sidebar, one entry each, and shows only the open one', async () => {
    const page = await open();
    await waitFor(() => byRole(page.root, 'navigation', 'Settings sections'));

    const entries = Array.from(page.root.querySelectorAll('nav[aria-label="Settings sections"] button')).map((button) => button.textContent);
    expect(entries).toEqual([
      'ProfileName and contact',
      'PracticeLocations and billing',
      'BookingOnline appointments',
      'RemindersWhatsApp messages',
      'ExercisesDefault library',
      'CategoriesIncome and expenses',
      'SecurityPassword and devices',
    ]);
    expect(byRole(page.root, 'tab', 'Profile')).toBeNull();
    expect(hasText(page.root, 'Change password')).toBe(false);
  });

  it('shows a busy form skeleton, not a blank page, while the settings load', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await open('', { 'GET /physio/settings': () => new Promise((resolve) => { release = resolve; }) });

    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    release({ data: settingsPayload() });
    await waitFor(() => byRole(page.root, 'navigation', 'Settings sections'));
    expect(page.root.querySelector('[aria-busy="true"]')).toBeNull();
  });

  it('shows a retryable error when the settings fail to load', async () => {
    const page = await open('', { 'GET /physio/settings': reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on('GET /physio/settings', { data: settingsPayload() });
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byRole(page.root, 'navigation', 'Settings sections'));
  });
});

describe('resolveTab', () => {
  it('maps old section names, and falls back when a tab is not offered', () => {
    expect(resolveTab('account', SETTINGS_TABS)).toBe('profile');
    expect(resolveTab('appointment', SETTINGS_TABS)).toBe('practice');
    expect(resolveTab('nonsense', SETTINGS_TABS)).toBe('profile');
    expect(resolveTab(null, SETTINGS_TABS)).toBe('profile');

    const withoutExtras = SETTINGS_TABS.filter((tab) => tab.key !== 'reminders' && tab.key !== 'booking');
    expect(resolveTab('reminders', withoutExtras)).toBe('practice');
    expect(resolveTab('booking', withoutExtras)).toBe('profile');
  });
});
