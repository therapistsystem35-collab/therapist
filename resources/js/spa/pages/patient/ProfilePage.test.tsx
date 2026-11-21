// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, reply, type Handler, type RecordedRequest } from '@/test/api';
import { byLabel, byRole, hasText, press, submit, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { PatientProfile, ProfileForm } from '../../lib/api/patient/profile';
import { ProfilePage } from './ProfilePage';

const PROFILE = '/patient/profile';

const form = (extra: Partial<ProfileForm> = {}): ProfileForm => ({
  firstName: 'Rana',
  lastName: 'Haddad',
  middleName: '',
  dateOfBirth: '1992-04-10',
  gender: 'female',
  phone: '+96170123456',
  email: 'rana@example.test',
  nationality: 'Lebanese',
  bloodType: 'O+',
  address: '',
  ...extra,
});

function profile(extra: Partial<PatientProfile> = {}): PatientProfile {
  return {
    identities: [{ patientId: 'p1', userId: 'u1', name: 'Rana Haddad', initials: 'RH', isSelf: true }],
    selectedPatientId: 'p1',
    selectedUserId: 'u1',
    form: form(),
    isGuardian: false,
    guardedName: null,
    showPassword: true,
    guardianLink: false,
    remindersEnabled: true,
    actorPhone: '+96170123456',
    phoneCountries: [{ iso: 'LB', name: 'Lebanon', dial: '961', flag: '' }],
    nationalities: [{ iso: 'LB', name: 'Lebanese', flag: '' }],
    bloodTypes: ['A+', 'O+'],
    ...extra,
  } as PatientProfile;
}

const ward = profile({
  identities: [{ patientId: 'p1', userId: 'u1', name: 'Rana Haddad', initials: 'RH', isSelf: true }, { patientId: 'p2', userId: 'u2', name: 'Karim Haddad', initials: 'KH', isSelf: false }],
  selectedPatientId: 'p2',
  selectedUserId: 'u2',
  form: form({ firstName: 'Karim', phone: '' }),
  isGuardian: true,
  guardedName: 'Karim',
  showPassword: false,
  guardianLink: true,
});

const byPatient = (request: RecordedRequest) => ({ data: request.params?.patientId === 'p2' ? ward : profile({ identities: ward.identities }) });

const open = (routes: Record<string, Handler> = {}) =>
  renderPage(<ProfilePage />, { path: '/patient-dashboard/settings', panel: 'patient', routes: { [`GET ${PROFILE}`]: { data: profile() }, ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => byLabel(page.root, 'First name'), 'the profile');
  return page;
}

const identityForm = (root: HTMLElement) => root.querySelector<HTMLInputElement>('#profile-first-name')?.closest('form') ?? null;
const saved = (data: PatientProfile = profile(), status = 'saved') => ({ status, otherFieldsSaved: true, phoneTransfer: null, data });

describe('patient ProfilePage: identity', () => {
  it('opens the viewer’s own profile and saves the edited form', async () => {
    const page = await loaded({ [`PUT ${PROFILE}/p1`]: saved() });
    expect(page.api.last(`GET ${PROFILE}`)?.params).toBeUndefined();
    expect((byLabel(page.root, 'First name') as HTMLInputElement).value).toBe('Rana');

    await typeInto(byLabel(page.root, 'Middle name'), 'rose');
    await act(async () => {
      byLabel(page.root, 'Middle name')?.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
    });
    await submit(identityForm(page.root));

    await waitFor(() => page.api.calls(`PUT ${PROFILE}/p1`).length === 1);
    expect(bodyOf(page.api.last(`PUT ${PROFILE}/p1`))).toEqual(form({ middleName: 'Rose' }));
  });

  it('shows a 422 under its field', async () => {
    const page = await loaded({ [`PUT ${PROFILE}/p1`]: invalid({ email: ['The email has already been taken.'] }) });

    await submit(identityForm(page.root));

    await waitFor(() => hasText(page.root, 'The email has already been taken.'));
    expect(byLabel(page.root, 'Email')?.getAttribute('aria-invalid')).toBe('true');
  });

  it('lets a guardian switch to a managed profile and edit it', async () => {
    const page = await loaded({ [`GET ${PROFILE}`]: byPatient });

    await press(byRole(page.root, 'button', /Karim Haddad/));

    await waitFor(() => (byLabel(page.root, 'First name') as HTMLInputElement | null)?.value === 'Karim', 'the ward’s form');
    expect(page.api.last(`GET ${PROFILE}`)?.params).toEqual({ patientId: 'p2' });
    expect(hasText(page.root, 'Karim’s profile')).toBe(true);
    expect(hasText(page.root, 'Phone (optional)')).toBe(true);
    expect(hasText(page.root, 'Editing: Karim’s profile')).toBe(true);
    expect(hasText(page.root, 'Change Password')).toBe(false);
  });

  it('asks to confirm a phone transfer when the save needs one', async () => {
    const page = await loaded({ [`PUT ${PROFILE}/p1`]: { ...saved(profile(), 'needs_phone_transfer'), phoneTransfer: { old: '+96170123456', new: '+96171999888' } } });

    await submit(identityForm(page.root));

    const dialog = await waitFor(() => byRole(document.body, 'alertdialog'), 'the transfer confirmation');
    expect(hasText(dialog, '+96171999888')).toBe(true);
    expect(hasText(dialog, '+96170123456')).toBe(true);
  });
});

describe('patient ProfilePage: account', () => {
  it('changes the password and clears the fields', async () => {
    const page = await loaded({ 'PUT /me/password': { data: { saved: true } } });

    await press(byRole(page.root, 'button', /Change Password/));
    await typeInto(byLabel(page.root, 'Current password'), 'old-secret');
    await typeInto(byLabel(page.root, 'New password'), 'new-secret-1');
    await typeInto(byLabel(page.root, 'Confirm new password'), 'new-secret-1');
    await submit(page.root.querySelector('#current_password')?.closest('form'));

    await waitFor(() => (byLabel(page.root, 'Current password') as HTMLInputElement).value === '', 'the fields to clear');
    expect(bodyOf(page.api.last('PUT /me/password'))).toEqual({ current_password: 'old-secret', password: 'new-secret-1', password_confirmation: 'new-secret-1' });
  });

  it('shows the wrong current password under its field', async () => {
    const page = await loaded({ 'PUT /me/password': invalid({ current_password: ['The current password is incorrect.'] }) });

    await press(byRole(page.root, 'button', /Change Password/));
    await submit(page.root.querySelector('#current_password')?.closest('form'));

    await waitFor(() => hasText(page.root, 'The current password is incorrect.'));
  });

  it('picks the theme from the Theme dropdown on the page itself', async () => {
    const page = await loaded({ 'PUT /patient/theme': { data: { theme: 'dark' } } });

    expect(hasText(page.root, 'Colored')).toBe(true);
    await press(byRole(page.root, 'button', /Colored/));
    await press(byRole(page.root, 'menuitemradio', 'Dark'));

    expect(document.documentElement.getAttribute('data-theme')).toBe('dark');
    await waitFor(() => page.api.calls('PUT /patient/theme').length === 1);
    expect(bodyOf(page.api.last('PUT /patient/theme'))).toEqual({ theme: 'dark' });
    document.documentElement.removeAttribute('data-theme');
  });

  it('turns the appointment reminders off', async () => {
    const page = await loaded({ [`PUT ${PROFILE}/p1/reminders`]: { data: { enabled: false } } });

    await press(byRole(page.root, 'switch', 'Appointment reminders'));

    await waitFor(() => page.api.calls(`PUT ${PROFILE}/p1/reminders`).length === 1);
    expect(bodyOf(page.api.last(`PUT ${PROFILE}/p1/reminders`))).toEqual({ enabled: false });
  });
});

describe('patient ProfilePage: guardian access', () => {
  it('needs a full Lebanese number before the guardian can hand the login over', async () => {
    const page = await loaded({ [`GET ${PROFILE}`]: { data: ward } });

    expect(byRole(page.root, 'button', 'End my access to this profile')?.hasAttribute('disabled')).toBe(true);
    expect(hasText(page.root, 'Add a complete patient phone number')).toBe(true);
  });

  it('hands the login over to the patient’s number after confirming', async () => {
    const page = await loaded({
      [`GET ${PROFILE}`]: { data: { ...ward, form: form({ firstName: 'Karim', phone: '+96171999888' }) } },
      [`POST ${PROFILE}/p2/transfer-access`]: { data: { updated: true } },
    });

    await press(byRole(page.root, 'button', 'End my access to this profile'));
    const dialog = await waitFor(() => byRole(document.body, 'alertdialog'));
    await press(byRole(dialog, 'button', 'Confirm transfer'));

    await waitFor(() => page.api.calls(`POST ${PROFILE}/p2/transfer-access`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PROFILE}/p2/transfer-access`))).toEqual({ phone: '+96171999888' });
  });

  it('shows a retryable error when the profile fails to load', async () => {
    const page = await open({ [`GET ${PROFILE}`]: reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on(`GET ${PROFILE}`, { data: profile() });
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byLabel(page.root, 'First name'));
  });
});
