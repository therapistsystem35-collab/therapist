// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { invalid, reply } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PatientDetailPage } from './PatientDetail';

/*
 * Characterisation test (UI standardization, Phase 6) for the Detail pilot, admin patient detail: what loads, what
 * each action sends, what asks for a confirmation. The `act*` helpers are the only place that knows how a guardian
 * action is operated.
 */

const PID = 'enc/pat 1';
const URL = `/admin-dashboard/patient-detail?patient=${encodeURIComponent(PID)}`;
const BASE = `/admin/patients/${encodeURIComponent(PID)}`;
const DETAIL = 'GET /admin/patients/:id';

function detail(extra: Record<string, unknown> = {}) {
  return {
    data: {
      id: PID,
      name: 'Ali Haddad',
      full_name: 'Ali Haddad',
      initials: 'AH',
      file_no: 'F-1001',
      is_active: true,
      has_password: true,
      date_of_birth: 'Apr 02, 1990',
      age: '36 years',
      gender: 'Male',
      phone_display: '+961 70 111 222',
      email: 'ali@example.test',
      nationality: 'Lebanese',
      blood_type: 'O+',
      address: 'Hamra, Beirut',
      created_on: 'Jan 02, 2026',
      last_login_at: 'Today',
      discipline: 'Physiotherapy',
      therapist: { id: 'T1', name: 'Maya Saab' },
      account: { account_type: 'Patient', created_by: 'Maya Saab' },
      booking_code: { value: 'A7K4M9QD', can_regenerate: true },
      therapists: [{ id: 'T1', name: 'Maya Saab', type: 'Physiotherapy', plan: 'Pro', file_no: 'F-1001', first_visit: 'Jan 05, 2026' }],
      portal: { badge: 'active', can_send: false, phone: '+96170111222', recipient_label: 'Patient', uses_guardian_phone: false, has_prior_send: false, last_sent: null, guardian: null },
      edit: { first_name: 'Ali', last_name: 'Haddad', middle_name: '', date_of_birth: '1990-04-02', gender: 'male', email: 'ali@example.test', phone: '+96170111222', nationality: 'Lebanese', blood_type: 'O+', address: 'Hamra, Beirut' },
      guardians: [{ id: 'g1', name: 'Rima Haddad', phone_display: '+961 3 000 000', email: 'rima@example.test', relationship: 'mother', active_patient_count: 2, has_claimed_account: true, edit: { first_name: 'Rima', last_name: 'Haddad', phone: '+9613000000', relationship: 'mother' } }],
      guardians_need_phone: false,
      phone_countries: [{ iso: 'LB', name: 'Lebanon', dial: '961', flag: '', example: '70 123 456', pinned: true }],
      nationalities: [],
      blood_types: ['A+', 'O+', 'B+'],
      ...extra,
    },
  };
}

async function open(extra: Record<string, unknown> = {}, routes: Record<string, unknown> = {}, path = URL) {
  const page = await renderPage(<PatientDetailPage />, { path, panel: 'admin', routes: { [DETAIL]: detail(extra), ...routes } as never });
  await waitFor(() => byRole(page.root, 'heading', 'Ali Haddad'), 'the patient name');
  return page;
}

/** How a person edits a guardian: returns the dialog. */
async function actEditGuardian(page: { root: HTMLElement }, name: string) {
  await press(byRole(page.root, 'button', `Edit: ${name}`));
  return waitFor(() => byRole(page.root, 'dialog', 'Edit guardian contact'), `the guardian dialog for ${name}`);
}

/** How a person removes a guardian: the confirmation comes next. */
async function actRemoveGuardian(page: { root: HTMLElement }, name: string) {
  await key(byRole(page.root, 'button', `More actions for ${name}`), 'Enter');
  await press(await waitFor(() => byRole(page.root, 'menuitem', 'Remove'), 'the guardian menu'));
  return waitFor(() => byRole(page.root, 'alertdialog', 'Remove guardian?'), 'the remove confirmation');
}

describe('admin patient detail: loading', () => {
  it('reads the patient from ?patient and titles the page with the name', async () => {
    const page = await open();

    expect(page.api.last(DETAIL)?.url).toBe(BASE);
    expect(page.meta().title).toBe('Ali Haddad');
    expect(page.meta().breadcrumbs).toEqual([
      { url: '/admin-dashboard/patients', label: 'Patients' },
      { url: null, label: 'Ali Haddad' },
    ]);
    expect(hasText(page.root, 'F-1001 · Physiotherapy')).toBe(true);
    expect(hasText(page.root, 'Active')).toBe(true);
  });

  it('prints the identity and the account the way the Filament page does', async () => {
    const page = await open();

    for (const text of ['Date of birthApr 2, 1990', 'Age36 years', 'PasswordSet · hidden', 'Account typePatient', 'Portal accessActive', 'Created byMaya Saab', 'Created onJan 2, 2026', 'Last loginToday']) {
      expect(hasText(page.root, text), text).toBe(true);
    }
    expect(byRole(page.root, 'switch')?.parentElement?.textContent).toContain('Account active');
  });

  it('says the patient was not found, and asks nothing, without an id', async () => {
    const page = await renderPage(<PatientDetailPage />, { path: '/admin-dashboard/patient-detail', panel: 'admin', routes: {} });

    expect(hasText(page.root, 'Patient not found.')).toBe(true);
    expect(page.api.requests).toEqual([]);
  });

  it('shows a retryable error when the load fails', async () => {
    const page = await renderPage(<PatientDetailPage />, { path: URL, panel: 'admin', routes: { [DETAIL]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    page.api.on(DETAIL, detail());
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byRole(page.root, 'heading', 'Ali Haddad'));
  });

  it('lists every therapist relationship with the plan, file no and first visit, and links them in a new tab', async () => {
    const linked = await open({ therapists: [
      { id: 'T1', name: 'Maya Saab', type: 'Physiotherapy', plan: 'Pro', file_no: 'F-1001', first_visit: 'Jan 05, 2026' },
      { id: null, name: 'Omar Khalil', type: null, plan: null, file_no: 'F-77', first_visit: null },
    ] });
    expect(hasText(linked.root, 'Dr. Maya Saab')).toBe(true);
    expect(hasText(linked.root, 'Dr. Omar Khalil')).toBe(true);
    expect(hasText(linked.root, 'Physiotherapy · Pro')).toBe(true);
    expect(hasText(linked.root, 'File no: F-1001')).toBe(true);
    expect(hasText(linked.root, 'First visit: Jan 5, 2026')).toBe(true);
    expect(hasText(linked.root, 'First visit: —')).toBe(true);
    const view = allByRole(linked.root, 'link', 'View therapist →');
    expect(view).toHaveLength(1);
    expect(view[0].getAttribute('href')).toBe('/admin-dashboard/therapist-details?therapist_id=T1');
    expect(view[0].getAttribute('target')).toBe('_blank');
    expect(byRole(linked.root, 'link', 'View therapist profile')?.getAttribute('href')).toBe('/admin-dashboard/therapist-details?therapist_id=T1');
    linked.unmount();

    const none = await open({ therapist: null, therapists: [] });
    expect(hasText(none.root, 'No therapist assigned yet.')).toBe(true);
    expect(byRole(none.root, 'link', 'View therapist profile')).toBeNull();
  });
});

describe('admin patient detail: account', () => {
  it('switches the account with the new state', async () => {
    const page = await open({}, { 'PATCH /admin/patients/:id/active': { data: { is_active: false } } });

    await press(byRole(page.root, 'switch'));
    const ask = await waitFor(() => byRole(page.root, 'alertdialog', 'Disable account'), 'the disable confirmation');
    expect(page.api.calls('PATCH /admin/patients/:id/active')).toHaveLength(0);
    await press(byRole(ask, 'button', 'Disable account'));

    await waitFor(() => page.api.last('PATCH /admin/patients/:id/active'));
    expect(page.api.last('PATCH /admin/patients/:id/active')?.url).toBe(`${BASE}/active`);
    expect(page.api.last('PATCH /admin/patients/:id/active')?.data).toEqual({ is_active: false });
  });

  it('offers the activation link only when the portal can send one, and sends the phone', async () => {
    const without = await open();
    expect(byRole(without.root, 'button', 'Send activation link')).toBeNull();
    without.unmount();

    const page = await open({ portal: { badge: 'not_activated', can_send: true, phone: '+96170111222', recipient_label: 'Patient', uses_guardian_phone: false, has_prior_send: true, last_sent: '2 hours ago', guardian: null } }, { 'POST /admin/patients/:id/activation': { data: { sent: true } } });
    expect(hasText(page.root, 'Portal activation pending')).toBe(true);
    expect(hasText(page.root, 'Last sent 2 hours ago.')).toBe(true);
    expect(hasText(page.root, 'Patient phone')).toBe(true);
    await press(byRole(page.root, 'button', 'Send activation link'));

    await waitFor(() => page.api.last('POST /admin/patients/:id/activation'));
    expect(page.api.last('POST /admin/patients/:id/activation')?.data).toEqual({ phone: '+96170111222' });
  });

  it('shows the send limit under the number, and says a guardian gets the link when the patient has no phone', async () => {
    const page = await open(
      { portal: { badge: 'not_activated', can_send: true, phone: '+9613000000', recipient_label: 'Guardian', uses_guardian_phone: true, has_prior_send: false, last_sent: null, guardian: { name: 'Rima Haddad', relationship: 'mother', phone_display: '+961 3 000 000' } } },
      { 'POST /admin/patients/:id/activation': invalid({ phone: ['Too many activation links were sent to this number.'] }) },
    );
    expect(hasText(page.root, 'Activate guardian portal access')).toBe(true);
    expect(hasText(page.root, 'Guardian phone')).toBe(true);
    expect(hasText(page.root, 'This patient has no phone on file, so the activation link is sent to their guardian.')).toBe(true);

    await press(byRole(page.root, 'button', 'Send activation link'));

    await waitFor(() => hasText(page.root, 'Too many activation links were sent to this number.'), 'the limit message');
  });
});

describe('admin patient detail: identity', () => {
  it('opens the identity form from the Edit button, or directly with ?edit=identity', async () => {
    const page = await open();
    expect(byLabel(page.root, 'First name')).toBeNull();
    await press(allByRole(page.root, 'button', 'Edit')[0]);
    expect(byLabel(page.root, 'First name')).not.toBeNull();
    page.unmount();

    const direct = await open({}, {}, `${URL}&edit=identity`);
    expect(byLabel(direct.root, 'First name')).not.toBeNull();
  });

  it('saves the identity with PUT, with the password empty unless one was typed', async () => {
    const page = await open({}, { 'PUT /admin/patients/:id': { data: { updated: true, password_reset: false } } }, `${URL}&edit=identity`);

    await typeInto(byLabel(page.root, 'Last name'), 'Haddad-Nasr');
    await press(byRole(page.root, 'button', 'Save'));

    await waitFor(() => page.api.last('PUT /admin/patients/:id'));
    expect(page.api.last('PUT /admin/patients/:id')?.url).toBe(BASE);
    expect(page.api.last('PUT /admin/patients/:id')?.data).toMatchObject({ first_name: 'Ali', last_name: 'Haddad-Nasr', blood_type: 'O+', password: '', password_confirmation: '' });
    await waitFor(() => byLabel(page.root, 'First name') === null, 'the form to close');
  });

  it('keeps the form open and shows the server message when the save is refused', async () => {
    const page = await open({}, { 'PUT /admin/patients/:id': invalid({ email: ['That email is already used.'] }) }, `${URL}&edit=identity`);

    await press(byRole(page.root, 'button', 'Save'));

    await waitFor(() => hasText(page.root, 'That email is already used.'));
    expect(byLabel(page.root, 'First name')).not.toBeNull();
  });

  it('protects edited identity fields when navigating away', async () => {
    const page = await open({}, {}, `${URL}&edit=identity`);
    await typeInto(byLabel(page.root, 'Last name'), 'Test edit');
    await page.visit('/admin-dashboard/patients');
    const prompt = await waitFor(() => byRole(page.root, 'alertdialog'));
    await press(byRole(prompt, 'button', 'Keep editing'));
    expect((byLabel(page.root, 'Last name') as HTMLInputElement).value).toBe('Test edit');
  });

  it('leaves the form without saving on Cancel', async () => {
    const page = await open({}, {}, `${URL}&edit=identity`);

    await press(byRole(page.root, 'button', 'Cancel'));

    expect(byLabel(page.root, 'First name')).toBeNull();
    expect(new URLSearchParams(page.location().search).get('patient')).toBe(PID);
    expect(new URLSearchParams(page.location().search).has('edit')).toBe(false);
    expect(page.api.calls('PUT /admin/patients/:id')).toHaveLength(0);
  });
});

describe('admin patient detail: guardians', () => {
  it('opens a guardian with their values and saves them with PUT', async () => {
    const page = await open({}, { 'PUT /admin/patients/:id/guardians/:guardian': {} });

    const dialog = await actEditGuardian(page, 'Rima Haddad');
    expect((byLabel(dialog, 'First name') as HTMLInputElement).value).toBe('Rima');
    expect((byLabel(dialog, 'Relationship') as HTMLSelectElement).value).toBe('mother');
    await choose(byLabel(dialog, 'Relationship'), 'father');
    expect(hasText(dialog, 'Update the guardian contact used for portal access and WhatsApp messages.')).toBe(true);
    expect(hasText(dialog, 'This guardian is linked to 2 active patients. Contact changes apply to all of them.')).toBe(true);
    expect(hasText(dialog, 'This guardian has activated their account. Changing this phone also changes their login phone.')).toBe(true);
    await press(byRole(dialog, 'button', 'Save'));

    await waitFor(() => page.api.last('PUT /admin/patients/:id/guardians/:guardian'));
    expect(page.api.last('PUT /admin/patients/:id/guardians/:guardian')?.url).toBe(`${BASE}/guardians/g1`);
    expect(page.api.last('PUT /admin/patients/:id/guardians/:guardian')?.data).toEqual({ first_name: 'Rima', last_name: 'Haddad', phone: '+9613000000', relationship: 'father' });
  });

  it('removes a guardian only after a confirmation', async () => {
    const page = await open({}, { 'DELETE /admin/patients/:id/guardians/:guardian': { data: { removed: true } } });

    const ask = await actRemoveGuardian(page, 'Rima Haddad');
    expect(page.api.calls('DELETE /admin/patients/:id/guardians/:guardian')).toHaveLength(0);

    await key(ask, 'Escape');
    await waitFor(() => byRole(page.root, 'alertdialog') === null, 'the confirmation to close');
    expect(page.api.calls('DELETE /admin/patients/:id/guardians/:guardian')).toHaveLength(0);

    const again = await actRemoveGuardian(page, 'Rima Haddad');
    expect(hasText(again, 'This guardian will lose portal access to this patient. Clinical records are not affected.')).toBe(true);
    await press(byRole(again, 'button', 'Remove guardian'));
    await waitFor(() => page.api.last('DELETE /admin/patients/:id/guardians/:guardian'));
    expect(page.api.last('DELETE /admin/patients/:id/guardians/:guardian')?.url).toBe(`${BASE}/guardians/g1`);
  });

  it('shows the guardian card, with the email, only when the patient has guardians', async () => {
    const page = await open();
    expect(hasText(page.root, 'Linked guardian')).toBe(true);
    expect(hasText(page.root, 'Mother · +961 3 000 000 · rima@example.test')).toBe(true);
    page.unmount();

    const none = await open({ guardians: [] });
    expect(hasText(none.root, 'Linked guardian')).toBe(false);
    expect(byRole(none.root, 'button', /More actions for/)).toBeNull();
  });
});

describe('admin patient detail: frame', () => {
  it('has one way back to the patients list: the breadcrumb, not a second link in the header', async () => {
    const page = await open();

    expect(page.meta().breadcrumbs?.[0]).toEqual({ url: '/admin-dashboard/patients', label: 'Patients' });
    expect(byRole(page.root, 'link', 'Patients')).toBeNull();
  });

  it('shows a busy skeleton, not an empty page, while the patient loads', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<PatientDetailPage />, { path: URL, panel: 'admin', routes: { [DETAIL]: () => new Promise((resolve) => { release = resolve; }) } });

    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    expect(byRole(page.root, 'heading', 'Ali Haddad')).toBeNull();
    release(detail());
    await waitFor(() => byRole(page.root, 'heading', 'Ali Haddad'));
    expect(page.root.querySelector('[aria-busy="true"]')).toBeNull();
  });

  it('keeps the #linked-clinicians anchor, which the patients list links to', async () => {
    const page = await open();

    expect(page.root.querySelector('#linked-clinicians a')?.textContent).toBe('View therapist →');
  });

  it('shows the password status, the Filament placeholders and a show button on both password fields', async () => {
    const page = await open({}, {}, `${URL}&edit=identity`);

    expect(byRole(page.root, 'heading', 'Password')).not.toBeNull();
    expect(hasText(page.root, 'Set · hidden')).toBe(true);
    expect(page.root.querySelector('input[placeholder="Leave blank to keep current"]')).not.toBeNull();
    expect(page.root.querySelector('input[placeholder="Repeat new password"]')).not.toBeNull();
    expect(page.root.querySelector('textarea[placeholder="Town · District · Street · Building · Floor"]')).not.toBeNull();
    expect(allByRole(page.root, 'button', 'Show password')).toHaveLength(2);
    expect(byRole(page.root, 'button', 'Save')).not.toBeNull();
  });

  it('shows the account booking code once, with a copy button, and never per therapist', async () => {
    const writeText = vi.fn(async () => undefined);
    Object.defineProperty(window.navigator, 'clipboard', { value: { writeText }, configurable: true });
    const page = await open({ therapists: [
      { id: 'T1', name: 'Maya Saab', type: 'Physiotherapy', plan: 'Pro', file_no: 'F-1001', first_visit: 'Jan 05, 2026' },
      { id: 'T2', name: 'Omar Khalil', type: null, plan: null, file_no: 'F-77', first_visit: null },
    ] });

    expect(hasText(page.root, 'A7K4M9QD')).toBe(true);
    expect(allByRole(page.root, 'button', 'Copy booking code')).toHaveLength(1);
    await press(byRole(page.root, 'button', 'Copy booking code'));
    expect(writeText).toHaveBeenCalledWith('A7K4M9QD');
  });

  it('says there is no code before activation and offers no new code', async () => {
    const page = await open({ booking_code: { value: null, can_regenerate: false } });

    expect(hasText(page.root, 'No booking code yet. It is created when the patient activates their account.')).toBe(true);
    expect(byRole(page.root, 'button', 'Create new code')).toBeNull();
  });

  it('creates a new code only after a confirmation, with the registered-phone reminder beside the button', async () => {
    const page = await open({}, { 'POST /admin/patients/:id/booking-code': { data: { booking_code: 'ZZZZ2222' } } });
    expect(hasText(page.root, "Only do this when the request came from the patient's registered phone number.")).toBe(true);

    await press(byRole(page.root, 'button', 'Create new code'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog', 'Create a new booking code?'), 'the confirmation');
    expect(page.api.last('POST /admin/patients/:id/booking-code')).toBeUndefined();

    await press(byRole(dialog, 'button', 'Create new code'));
    await waitFor(() => page.api.last('POST /admin/patients/:id/booking-code'), 'the new code request');
  });

  it('says why when five new codes were already made this hour', async () => {
    const page = await open({}, { 'POST /admin/patients/:id/booking-code': reply(429, { message: 'Too many.' }) });

    await press(byRole(page.root, 'button', 'Create new code'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog', 'Create a new booking code?'), 'the confirmation');
    await press(byRole(dialog, 'button', 'Create new code'));

    await waitFor(() => hasText(page.root, 'Too many new codes for this account. Try again in an hour.'), 'the limit message');
  });
});
