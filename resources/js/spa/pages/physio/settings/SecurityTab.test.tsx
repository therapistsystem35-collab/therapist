// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, hasText, press, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { DevicesPanel, PasswordForm } from './SecurityTab';

const field = (root: HTMLElement, label: RegExp) => byLabel(root, label) as HTMLInputElement;

async function fill(root: HTMLElement, next: string, confirm: string) {
  await typeInto(field(root, /^Current password/), 'old-secret');
  await typeInto(field(root, /^New password/), next);
  await typeInto(field(root, /^Confirm password/), confirm);
}

const openPassword = (routes: Record<string, Handler>) => renderPage(<PasswordForm />, { routes });

async function requestChange(root: HTMLElement) {
  await press(byRole(root, 'button', 'Change password'));
  return waitFor(() => byRole(root, 'alertdialog'));
}

describe('PasswordForm', () => {
  it('says whether the two new passwords match', async () => {
    const page = await openPassword({});

    await fill(page.root, 'new-secret-1', 'new-secret-2');
    expect(hasText(page.root, 'Passwords do not match')).toBe(true);
    await typeInto(field(page.root, /^Confirm password/), 'new-secret-1');
    expect(hasText(page.root, 'Passwords match')).toBe(true);
    expect(hasText(page.root, 'At least 8 characters')).toBe(true);
  });

  it('keeps the user at the confirmation field until the passwords match', async () => {
    const page = await openPassword({});
    await fill(page.root, 'new-secret-1', 'new-secret-2');
    await press(byRole(page.root, 'button', 'Change password'));
    expect(byRole(page.root, 'alertdialog')).toBeNull();
    const confirm = field(page.root, /^Confirm password/);
    expect(document.activeElement).toBe(confirm);
    expect(confirm.getAttribute('aria-invalid')).toBe('true');
    await typeInto(confirm, 'new-secret-1');
    expect(confirm.getAttribute('aria-invalid')).not.toBe('true');
    await requestChange(page.root);
  });

  it('asks before changing the password, then changes it and clears the form', async () => {
    const page = await openPassword({ 'PUT /physio/settings/password': { data: { saved: true } } });

    await fill(page.root, 'new-secret-1', 'new-secret-1');
    const dialog = await requestChange(page.root);
    expect(page.api.calls('PUT /physio/settings/password')).toHaveLength(0);
    expect(hasText(dialog, 'Confirm before updating your account password.')).toBe(true);
    expect(hasText(dialog, 'Your new password will replace the current one for this therapist account.')).toBe(true);
    expect(hasText(dialog, 'You will need to use the new password the next time you sign in.')).toBe(true);
    await press(byRole(dialog, 'button', 'Confirm change'));

    await waitFor(() => field(page.root, /^Current password/).value === '', 'the form to clear');
    expect(bodyOf(page.api.last('PUT /physio/settings/password'))).toEqual({ current_password: 'old-secret', password: 'new-secret-1', password_confirmation: 'new-secret-1' });
    await waitForGone(() => byRole(page.root, 'alertdialog'));
  });

  it('keeps the form when the confirm is cancelled', async () => {
    const page = await openPassword({});

    await fill(page.root, 'new-secret-1', 'new-secret-1');
    await press(byRole(await requestChange(page.root), 'button', 'Cancel'));

    await waitForGone(() => byRole(page.root, 'alertdialog'));
    expect(page.api.calls('PUT /physio/settings/password')).toHaveLength(0);
    expect(field(page.root, /^New password/).value).toBe('new-secret-1');
  });

  it('keeps what was typed and shows the 422', async () => {
    const page = await openPassword({ 'PUT /physio/settings/password': invalid({ current_password: ['The current password is incorrect.'] }) });

    await fill(page.root, 'new-secret-1', 'new-secret-1');
    await press(byRole(await requestChange(page.root), 'button', 'Confirm change'));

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

  it('marks this device and logs another out after confirming', async () => {
    const page = await renderPage(<DevicesPanel devices={devices} />, { routes: { 'POST /physio/settings/devices/:id/revoke': { data: { devices: [devices[0]] } } } });
    expect(hasText(page.root, '2 active devices — sign out devices you no longer use.')).toBe(true);
    expect(hasText(page.root, 'Chrome on WindowsThis device')).toBe(true);
    expect(allByRole(page.root, 'button', 'Log out')).toHaveLength(1);

    await press(byRole(page.root, 'button', 'Log out'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Log out this device?')).toBe(true);
    expect(dialog.textContent).toContain('Log out Safari on iPhone?');
    expect(hasText(dialog, "This immediately ends that device's session. It stays logged out until it signs in again, and this does not affect your current session.")).toBe(true);
    await press(byRole(dialog, 'button', 'Log out device'));

    await waitFor(() => page.api.calls('POST /physio/settings/devices/:id/revoke').length === 1);
    expect(page.api.last('POST /physio/settings/devices/:id/revoke')?.url).toBe('/physio/settings/devices/d2/revoke');
  });

  it('says when no device is signed in', async () => {
    const page = await renderPage(<DevicesPanel devices={[]} />);

    expect(hasText(page.root, 'No active devices.')).toBe(true);
  });
});
