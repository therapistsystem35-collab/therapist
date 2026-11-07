// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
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
      initials: 'AH',
      file_no: 'F-1001',
      is_active: true,
      date_of_birth: '1990-04-02',
      age: '36 yrs',
      gender: 'Male',
      phone_display: '+961 70 111 222',
      email: 'ali@example.test',
      nationality: 'Lebanese',
      blood_type: 'O+',
      address: 'Hamra, Beirut',
      created_on: 'Jan 2, 2026',
      last_login_at: 'Today',
      discipline: 'Physiotherapy',
      therapist: { id: 'T1', name: 'Dr. Maya Saab' },
      portal: { badge: 'active', can_send: false, phone: '+96170111222' },
      edit: { first_name: 'Ali', last_name: 'Haddad', middle_name: '', date_of_birth: '1990-04-02', gender: 'male', email: 'ali@example.test', phone: '+96170111222', nationality: 'Lebanese', blood_type: 'O+', address: 'Hamra, Beirut' },
      guardians: [{ id: 'g1', name: 'Rima Haddad', phone_display: '+961 3 000 000', relationship: 'mother', edit: { first_name: 'Rima', last_name: 'Haddad', phone: '+9613000000', relationship: 'mother' } }],
      phone_countries: [{ iso: 'LB', name: 'Lebanon', dial: '961', flag: '', example: '70 123 456', pinned: true }],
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
  return waitFor(() => byRole(page.root, 'dialog', 'Edit guardian'), `the guardian dialog for ${name}`);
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
    expect(hasText(page.root, 'F-1001')).toBe(true);
    expect(hasText(page.root, 'Active')).toBe(true);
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

  it('shows the assigned therapist as a link when there is an id, and as plain text when there is none', async () => {
    const linked = await open();
    expect(byRole(linked.root, 'link', 'Dr. Maya Saab')?.getAttribute('href')).toBe('/admin-dashboard/therapist-details?therapist_id=T1');
    linked.unmount();

    const plain = await open({ therapist: { id: null, name: 'Dr. Removed' } });
    expect(hasText(plain.root, 'Dr. Removed')).toBe(true);
    expect(byRole(plain.root, 'link', 'Dr. Removed')).toBeNull();
  });
});

describe('admin patient detail: account', () => {
  it('switches the account with the new state', async () => {
    const page = await open({}, { 'PATCH /admin/patients/:id/active': { data: { is_active: false } } });

    await press(byRole(page.root, 'switch'));

    await waitFor(() => page.api.last('PATCH /admin/patients/:id/active'));
    expect(page.api.last('PATCH /admin/patients/:id/active')?.url).toBe(`${BASE}/active`);
    expect(page.api.last('PATCH /admin/patients/:id/active')?.data).toEqual({ is_active: false });
  });

  it('offers the activation link only when the portal can send one, and sends the phone', async () => {
    const without = await open();
    expect(byRole(without.root, 'button', 'Send activation link')).toBeNull();
    without.unmount();

    const page = await open({ portal: { badge: 'not_activated', can_send: true, phone: '+96170111222' } }, { 'POST /admin/patients/:id/activation': { data: { sent: true } } });
    await press(byRole(page.root, 'button', 'Send activation link'));

    await waitFor(() => page.api.last('POST /admin/patients/:id/activation'));
    expect(page.api.last('POST /admin/patients/:id/activation')?.data).toEqual({ phone: '+96170111222' });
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
    await press(byRole(page.root, 'button', 'Save changes'));

    await waitFor(() => page.api.last('PUT /admin/patients/:id'));
    expect(page.api.last('PUT /admin/patients/:id')?.url).toBe(BASE);
    expect(page.api.last('PUT /admin/patients/:id')?.data).toMatchObject({ first_name: 'Ali', last_name: 'Haddad-Nasr', blood_type: 'O+', password: '', password_confirmation: '' });
    await waitFor(() => byLabel(page.root, 'First name') === null, 'the form to close');
  });

  it('keeps the form open and shows the server message when the save is refused', async () => {
    const page = await open({}, { 'PUT /admin/patients/:id': invalid({ email: ['That email is already used.'] }) }, `${URL}&edit=identity`);

    await press(byRole(page.root, 'button', 'Save changes'));

    await waitFor(() => hasText(page.root, 'That email is already used.'));
    expect(byLabel(page.root, 'First name')).not.toBeNull();
  });

  it('leaves the form without saving on Cancel', async () => {
    const page = await open({}, {}, `${URL}&edit=identity`);

    await press(byRole(page.root, 'button', 'Cancel'));

    expect(byLabel(page.root, 'First name')).toBeNull();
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
    await press(byRole(dialog, 'button', 'Save changes'));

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
    await press(byRole(again, 'button', 'Remove'));
    await waitFor(() => page.api.last('DELETE /admin/patients/:id/guardians/:guardian'));
    expect(page.api.last('DELETE /admin/patients/:id/guardians/:guardian')?.url).toBe(`${BASE}/guardians/g1`);
  });

  it('shows a dash when the patient has no guardians', async () => {
    const page = await open({ guardians: [] });

    expect(byRole(page.root, 'button', /More actions for/)).toBeNull();
  });
});

describe('admin patient detail: frame', () => {
  it('has a link back to the patients list', async () => {
    const page = await open();

    expect(byRole(page.root, 'link', 'Patients')?.getAttribute('href')).toBe('/admin-dashboard/patients');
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

    expect(page.root.querySelector('#linked-clinicians a')?.textContent).toBe('Dr. Maya Saab');
  });

  it('groups the identity form into Identity, Contact and Password, with a show button on both password fields', async () => {
    const page = await open({}, {}, `${URL}&edit=identity`);

    for (const heading of ['Identity', 'Contact', 'Password']) {
      expect(byRole(page.root, 'heading', heading)).not.toBeNull();
    }
    expect(allByRole(page.root, 'button', 'Show password')).toHaveLength(2);
  });
});
