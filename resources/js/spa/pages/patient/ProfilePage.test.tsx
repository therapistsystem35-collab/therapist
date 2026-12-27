// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, reply, type Handler, type RecordedRequest } from '@/test/api';
import { byLabel, byRole, choose, hasText, press, submit, typeInto, waitFor } from '@/test/dom';
import { mockMedia } from '@/test/media';
import { PATIENT_PHONE_QUERY } from '@/lib/theme/patientTheme';
import { shellData } from '@/test/shell';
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
    bookingCode: null,
    support: { whatsapp: '+96171000000', email: 'help@example.test' },
    ...extra,
  } as PatientProfile;
}

const ward = profile({
  identities: [{ patientId: 'p1', userId: 'u1', name: 'Rana Haddad', initials: 'RH', personKey: 'person-1', selected: false, isSelf: true }, { patientId: 'p2', userId: 'u2', name: 'Karim Haddad', initials: 'KH', personKey: 'person-2', selected: true, isSelf: false }],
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
  renderPage(<ProfilePage />, { path: '/patient-dashboard/settings', panel: 'patient', routes: { 'GET /patient/shell': { data: shellData('patient') }, [`GET ${PROFILE}`]: { data: profile() }, ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await press(await waitFor(() => byRole(page.root, 'button', /Personal details/), 'the profile'));
  return page;
}

const identityForm = (root: HTMLElement) => root.querySelector<HTMLInputElement>('#profile-first-name')?.closest('form') ?? null;
const saved = (data: PatientProfile = profile(), status = 'saved') => ({ status, otherFieldsSaved: true, phoneTransfer: null, data });

describe('patient ProfilePage: settings overview', () => {
  it('starts with a compact overview and keeps a draft when the patient closes and reopens details', async () => {
    const page = await open();
    const details = await waitFor(() => byRole(page.root, 'button', /Personal details/));
    expect(details.getAttribute('aria-expanded')).toBe('false');
    expect(byLabel(page.root, 'First name')).toBeNull();
    expect(byRole(page.root, 'combobox', 'Switch profile')).toBeNull();
    expect(byRole(page.root, 'button', 'Sign out')?.closest('form')?.getAttribute('method')).toBe('POST');
    await press(details);
    await typeInto(byLabel(page.root, 'First name'), 'Lara');
    await press(details);
    expect(hasText(details, 'Unsaved changes')).toBe(true);
    await press(details);
    expect((byLabel(page.root, 'First name') as HTMLInputElement).value).toBe('Lara');
  });

  it('shows one line instead of the booking code card when managing another person', async () => {
    const page = await open({ [`GET ${PROFILE}`]: { data: { ...ward, ownerName: 'Rana Haddad', bookingCode: 'A7K4M9QD' } } });
    await waitFor(() => (hasText(page.root, 'Karim books online with your booking code.') ? true : null), 'the dependent line');
    expect(byRole(page.root, 'button', 'Show code')).toBeNull();
    expect(hasText(page.root, 'Your booking code')).toBe(false);
    expect(hasText(page.root, 'A7K4M9QD')).toBe(false);
    expect(hasText(page.root, 'Lost your code? Contact us')).toBe(false);
  });

  it('shows the code card on My profile and the line once the guardian switches to a dependent', async () => {
    const page = await loaded({ [`GET ${PROFILE}`]: (request: RecordedRequest) => ({ data: request.params?.patientId === 'p2' ? { ...ward, bookingCode: 'A7K4M9QD' } : profile({ identities: ward.identities, bookingCode: 'A7K4M9QD' }) }) });
    expect(hasText(page.root, 'Your booking code')).toBe(true);
    expect(hasText(page.root, 'books online with your booking code')).toBe(false);
    await choose(byRole(page.root, 'combobox', 'Switch profile'), 'p2');
    await waitFor(() => (hasText(page.root, 'Karim books online with your booking code.') ? true : null), 'the dependent line');
    expect(hasText(page.root, 'Your booking code')).toBe(false);
  });
});

describe('patient ProfilePage: booking code', () => {
  it('shows the account code with copy and the support contacts under "Lost your code?"', async () => {
    const page = await loaded({ [`GET ${PROFILE}`]: { data: profile({ bookingCode: 'A7K4M9QD' }) } });

    expect(hasText(page.root, 'Your booking code')).toBe(true);
    expect(hasText(page.root, 'A7K4M9QD')).toBe(false);
    await press(byRole(page.root, 'button', 'Show code'));
    expect(hasText(page.root, 'A7K4M9QD')).toBe(true);
    expect(byRole(page.root, 'button', 'Copy booking code')).not.toBeNull();
    expect(hasText(page.root, 'Lost your code? Contact us')).toBe(true);
    expect(byRole(page.root, 'link', 'WhatsApp')?.getAttribute('href')).toBe('https://wa.me/96171000000');
    expect(byRole(page.root, 'link', 'Email')?.getAttribute('href')).toBe('mailto:help@example.test');
  });

  it('shows no code card without a code', async () => {
    const page = await loaded();

    expect(hasText(page.root, 'Your booking code')).toBe(false);
  });
});

describe('patient ProfilePage: identity', () => {
  it('keeps unsaved edits through an encrypted ID refresh for the same person', async () => {
    let refresh = 0;
    const page = await loaded({[`GET ${PROFILE}`]: () => ({ data: profile({personKey:'self', selectedUserId:'user'+(++refresh),selectedPatientId:'file'+refresh}) })});
    await typeInto(byLabel(page.root, 'First name'), 'Lara');
    await act(async () => {await page.client.invalidateQueries()});
    expect(refresh).toBeGreaterThan(1);
    expect((byLabel(page.root, 'First name') as HTMLInputElement).value).toBe('Lara');
  });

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
    await waitFor(() => byRole(page.root, 'button', /Personal details/)?.getAttribute('aria-expanded') === 'false');
  });

  it('saves a phone edit submitted from the keyboard before the input blurs', async () => {
    const page = await loaded({ [`PUT ${PROFILE}/p1`]: saved() });
    await typeInto(page.root.querySelector('#profile-phone-local'), '71999888');
    await submit(identityForm(page.root));
    await waitFor(() => page.api.calls(`PUT ${PROFILE}/p1`).length === 1);
    expect(bodyOf(page.api.last(`PUT ${PROFILE}/p1`))).toMatchObject({ phone: '+96171999888' });
  });

  it('shows a 422 under its field', async () => {
    const page = await loaded({ [`PUT ${PROFILE}/p1`]: invalid({ email: ['The email has already been taken.'] }) });

    await submit(identityForm(page.root));

    await waitFor(() => hasText(page.root, 'The email has already been taken.'));
    expect(byLabel(page.root, 'Email')?.getAttribute('aria-invalid')).toBe('true');
  });

  it('protects edits when switching people and never applies a discarded draft to a dependent', async () => {
    const page = await loaded({ [`GET ${PROFILE}`]: byPatient });
    await typeInto(byLabel(page.root, 'First name'), 'Lara');
    await choose(byRole(page.root, 'combobox', 'Switch profile'), 'p2');
    await press(await waitFor(()=>byRole(page.root,'button','Keep editing')));
    expect((byLabel(page.root,'First name') as HTMLInputElement).value).toBe('Lara');
    await choose(byRole(page.root, 'combobox', 'Switch profile'), 'p2');
    await press(await waitFor(()=>byRole(page.root,'button','Discard changes')));
    await waitFor(()=>(byLabel(page.root,'First name') as HTMLInputElement | null)?.value==='Karim');
    expect(page.api.calls(`PUT ${PROFILE}/p1`)).toHaveLength(0);
  });

  it('lets a guardian switch to a managed profile and edit it', async () => {
    const page = await loaded({ [`GET ${PROFILE}`]: byPatient });

    await choose(byRole(page.root, 'combobox', 'Switch profile'), 'p2');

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

    await waitFor(() => byRole(page.root, 'button', /Change Password/)?.getAttribute('aria-expanded') === 'false');
    await press(byRole(page.root, 'button', /Change Password/));
    expect((byLabel(page.root, 'Current password') as HTMLInputElement).value).toBe('');
    expect(bodyOf(page.api.last('PUT /me/password'))).toEqual({ current_password: 'old-secret', password: 'new-secret-1', password_confirmation: 'new-secret-1' });
  });

  it('shows the wrong current password under its field', async () => {
    const page = await loaded({ 'PUT /me/password': invalid({ current_password: ['The current password is incorrect.'] }) });

    await press(byRole(page.root, 'button', /Change Password/));
    await submit(page.root.querySelector('#current_password')?.closest('form'));

    await waitFor(() => hasText(page.root, 'The current password is incorrect.'));
  });

  it('offers only White and Dark on phones without saving over the desktop preference on load', async () => {
    const restore = mockMedia([PATIENT_PHONE_QUERY], 390);
    try {
      const page = await open({ 'PUT /patient/theme': { data: { theme: 'dark' } } });
      const select = await waitFor(() => byRole(page.root, 'combobox', 'Appearance') as HTMLSelectElement | null);
      expect(Array.from(select.options, (option) => option.text)).toEqual(['White', 'Dark']);
      expect(select.value).toBe('white');
      expect(page.api.calls('PUT /patient/theme')).toHaveLength(0);
      await choose(select, 'dark');
      await waitFor(() => page.api.calls('PUT /patient/theme').length === 1);
      expect(bodyOf(page.api.last('PUT /patient/theme'))).toEqual({ theme: 'dark' });
      expect(select.value).toBe('dark');
    } finally {
      restore();
      document.documentElement.removeAttribute('data-theme');
      document.documentElement.style.colorScheme = '';
    }
  });

  it('keeps all three themes on desktop and saves a selection', async () => {
    const page = await loaded({ 'PUT /patient/theme': { data: { theme: 'dark' } } });

    const select = byRole(page.root, 'combobox', 'Appearance') as HTMLSelectElement;
    expect(Array.from(select.options, (option) => option.text)).toEqual(['Colored', 'White', 'Dark']);
    expect(select.value).toBe('colored');
    await choose(select, 'dark');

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
    await waitFor(() => byRole(page.root, 'button', /Personal details/));
  });
});
