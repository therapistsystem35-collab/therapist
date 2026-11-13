// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { DevicesPanel, PasswordForm } from './SecurityTab';

const field = (root: HTMLElement, label: RegExp) => byLabel(root, label) as HTMLInputElement;

async function fill(root: HTMLElement, next: string, confirm: string) {
  await typeInto(field(root, /^Current password/), 'old-secret');
  await typeInto(field(root, /^New password/), next);
  await typeInto(field(root, /^Confirm password/), confirm);
}

const openPassword = (routes: Record<string, Handler>) => renderPage(<PasswordForm />, { routes });

describe('PasswordForm', () => {
  it('says whether the two new passwords match', async () => {
    const page = await openPassword({});

    await fill(page.root, 'new-secret-1', 'new-secret-2');
    expect(hasText(page.root, 'Passwords do not match')).toBe(true);
    await typeInto(field(page.root, /^Confirm password/), 'new-secret-1');
    expect(hasText(page.root, 'Passwords match')).toBe(true);
  });

  it('changes the password and clears the form', async () => {
    const page = await openPassword({ 'PUT /physio/settings/password': { data: { saved: true } } });

    await fill(page.root, 'new-secret-1', 'new-secret-1');
    await press(byRole(page.root, 'button', 'Change password'));

    await waitFor(() => field(page.root, /^Current password/).value === '', 'the form to clear');
    expect(bodyOf(page.api.last('PUT /physio/settings/password'))).toEqual({ current_password: 'old-secret', password: 'new-secret-1', password_confirmation: 'new-secret-1' });
  });

  it('keeps what was typed and shows the 422', async () => {
    const page = await openPassword({ 'PUT /physio/settings/password': invalid({ current_password: ['The current password is incorrect.'] }) });

    await fill(page.root, 'new-secret-1', 'new-secret-1');
    await press(byRole(page.root, 'button', 'Change password'));

    await waitFor(() => hasText(page.root, 'The current password is incorrect.'));
    expect(field(page.root, /^New password/).value).toBe('new-secret-1');
  });

  it('shows and hides each password', async () => {
    const page = await openPassword({});

    await press(allByRole(page.root, 'button', 'Show password')[0]);
    expect(field(page.root, /^Current password/).type).toBe('text');
    expect(field(page.root, /^New password/).type).toBe('password');
  });

  it('fills new and confirm from the generator', async () => {
    const page = await openPassword({});

    await press(allByRole(page.root, 'button', 'Generate password')[0]);

    const next = field(page.root, /^New password/).value;
    expect(next.length).toBeGreaterThanOrEqual(8);
    expect(field(page.root, /^Confirm password/).value).toBe(next);
    expect(hasText(page.root, 'Passwords match')).toBe(true);
  });
});

describe('DevicesPanel', () => {
  const devices = [
    { id: 'd1', label: 'Chrome on Windows', is_current: true, is_revocable: false },
    { id: 'd2', label: 'Safari on iPhone', is_current: false, is_revocable: true },
  ];

  it('marks this device and signs another out after confirming', async () => {
    const page = await renderPage(<DevicesPanel devices={devices} />, { routes: { 'POST /physio/settings/devices/:id/revoke': { data: { devices: [devices[0]] } } } });
    expect(hasText(page.root, '2 active devices')).toBe(true);
    expect(hasText(page.root, 'Chrome on WindowsThis device')).toBe(true);
    expect(allByRole(page.root, 'button', 'Log out')).toHaveLength(1);

    await press(byRole(page.root, 'button', 'Log out'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Safari on iPhone')).toBe(true);
    await press(byRole(dialog, 'button', 'Log out'));

    await waitFor(() => page.api.calls('POST /physio/settings/devices/:id/revoke').length === 1);
    expect(page.api.last('POST /physio/settings/devices/:id/revoke')?.url).toBe('/physio/settings/devices/d2/revoke');
  });

  it('says when no device is signed in', async () => {
    const page = await renderPage(<DevicesPanel devices={[]} />);

    expect(hasText(page.root, 'No active devices.')).toBe(true);
  });
});
