// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply, type Handler } from '@/test/api';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SettingsPage } from './Settings';
import { SETTINGS_TABS, settingsPayload } from './settings/testing';
import { resolveTab } from './settings/types';

const open = (search = '', routes: Record<string, Handler> = { 'GET /physio/settings': { data: settingsPayload() } }) =>
  renderPage(<SettingsPage />, { path: `/physio-dashboard/settings${search}`, routes });

describe('SettingsPage', () => {
  it('opens on the profile tab and titles the page', async () => {
    const page = await open();
    await waitFor(() => byRole(page.root, 'tablist', 'Settings sections'));

    expect(page.meta().title).toBe('Settings');
    expect(byRole(page.root, 'tab', 'Profile')?.getAttribute('aria-selected')).toBe('true');
    expect(hasText(page.root, 'Personal details')).toBe(true);
  });

  it('opens the section in the URL, old section names included, and puts the picked tab in the URL', async () => {
    const page = await open('?section=locations');
    await waitFor(() => hasText(page.root, 'Clinic locations'));
    expect(byRole(page.root, 'tab', 'Practice')?.getAttribute('aria-selected')).toBe('true');

    await press(byRole(page.root, 'tab', 'Security'));
    expect(page.location().search).toBe('?section=security');
    expect(hasText(page.root, 'Change password')).toBe(true);
  });

  it('shows a busy form skeleton under the title, not a blank page, while the settings load', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await open('', { 'GET /physio/settings': () => new Promise((resolve) => { release = resolve; }) });

    expect(byRole(page.root, 'heading', 'Settings')).not.toBeNull();
    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    release({ data: settingsPayload() });
    await waitFor(() => byRole(page.root, 'tablist', 'Settings sections'));
    expect(page.root.querySelector('[aria-busy="true"]')).toBeNull();
  });

  it('shows a retryable error when the settings fail to load', async () => {
    const page = await open('', { 'GET /physio/settings': reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on('GET /physio/settings', { data: settingsPayload() });
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byRole(page.root, 'tablist', 'Settings sections'));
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
