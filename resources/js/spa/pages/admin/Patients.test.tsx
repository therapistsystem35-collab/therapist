// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { AdminPatientRow } from '../../lib/api/admin/patients';
import { toast } from '../../lib/toast/toast';
import { PatientsPage } from './Patients';

vi.mock('../../lib/toast/toast', () => ({ toast: vi.fn() }));

const PATIENTS = '/admin/patients';

const row = (id: string | null, name: string, extra: Partial<AdminPatientRow> = {}): AdminPatientRow => ({
  id,
  name,
  initials: name.slice(0, 2).toUpperCase(),
  file_no: 'F-102',
  email: `${name.split(' ')[0].toLowerCase()}@example.test`,
  phone_display: '+961 70 123 456',
  phone_kind: null,
  case_status: 'Open',
  case_variant: 'warning',
  is_active: true,
  relationship_count: 1,
  therapist: { id: 'th1', name: 'Dr. Maya Saab', type: 'Sports' },
  ...extra,
});

function list(rows: AdminPatientRow[]) {
  return { data: rows, meta: { current_page: 1, last_page: 1, per_page: 20, total: rows.length }, stats: { total: 120, active: 110, disabled: 10, open: 40, closed: 80 }, phone_countries: [] };
}

const open = (routes: Record<string, Handler> = {}) =>
  renderPage(<PatientsPage />, {
    path: '/admin-dashboard/patients',
    panel: 'admin',
    routes: { [`GET ${PATIENTS}`]: list([row('p1', 'Rana Haddad', { relationship_count: 3 }), row('p2', 'Omar Khalil', { is_active: false, phone_kind: 'Guardian' })]), ...routes },
  });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => hasText(page.root, 'Rana Haddad'), 'the patients');
  return page;
}

async function rowMenu(root: HTMLElement, name: string, item: string) {
  await key(allByRole(root, 'button', `More actions for ${name}`)[0], 'Enter');
  await press(await waitFor(() => byRole(root, 'menuitem', item), 'the row menu'));
  return waitFor(() => byRole(root, 'alertdialog'), 'the confirmation');
}

describe('admin PatientsPage: list', () => {
  it('lists the patients with their therapist, contact and status', async () => {
    const page = await loaded();

    expect(page.api.last(`GET ${PATIENTS}`)?.params).toEqual({ page: 1, search: '', therapist_search: '', case_status: 'all', account_status: 'all' });
    expect(hasText(page.root, 'Total patients120')).toBe(true);
    const therapist = byRole(page.root, 'link', 'Dr. Maya Saab');
    expect(therapist?.getAttribute('href')).toBe('/admin-dashboard/therapist-details?therapist_id=th1');
    expect(therapist?.getAttribute('target')).toBe('_blank');
    expect(byRole(page.root, 'link', '+2 more')?.getAttribute('href')).toBe('/admin-dashboard/patient-detail?patient=p1#linked-clinicians');
    expect(hasText(page.root, 'Disabled')).toBe(true);
  });

  it('shows what each stat counts, and marks a guardian phone with its own label', async () => {
    const page = await loaded();

    for (const text of ['All patients on the platform', 'Can log in to the portal', 'At least one active injury', 'No active injuries']) {
      expect(hasText(page.root, text), text).toBe(true);
    }
    expect(hasText(page.root, '+961 70 123 456Guardian')).toBe(true);
  });

  it('combines case and account shortcuts and clears them with Total patients', async () => {
    const page = await loaded();
    await press(byRole(page.root, 'button', 'Open cases'));
    await press(byRole(page.root, 'button', 'Active accounts'));
    await waitFor(() => page.api.last(`GET ${PATIENTS}`)?.params?.account_status === 'active');
    expect(page.api.last(`GET ${PATIENTS}`)?.params).toMatchObject({ case_status: 'open', page: 1 });
    await press(byRole(page.root, 'button', 'Total patients'));
    await waitFor(() => page.api.last(`GET ${PATIENTS}`)?.params?.account_status === 'all');
    expect(page.api.last(`GET ${PATIENTS}`)?.params?.case_status).toBe('all');
  });

  it('allows hiding a column and restoring the table without losing the patient link', async () => {
    const page = await loaded();
    await press(byRole(page.root, 'button', 'Display'));
    const contact = await waitFor(() => byRole(page.root, 'checkbox', 'Contact'));
    await press(contact);
    expect(page.root.querySelector('thead')?.textContent).not.toContain('Contact');
    expect(byRole(page.root, 'link', 'Rana Haddad')).not.toBeNull();
    await press(byRole(page.root, 'button', 'Reset view'));
    expect(page.root.querySelector('thead')?.textContent).toContain('Contact');
  });

  it('opens the patient when the row is clicked', async () => {
    const page = await loaded();

    await press(page.root.querySelector('tbody tr') as HTMLElement);

    expect(page.location().pathname).toBe('/admin-dashboard/patient-detail');
    expect(page.location().search).toBe('?patient=p1');
  });

  it('previews a patient without leaving the list', async () => {
    const page = await loaded({
      'GET /admin/patients/:id': { data: { name: 'Rana Haddad', email: 'rana@example.test', phone_display: '70123456', last_login_at: 'Yesterday', is_active: true, therapists: [], guardians: [] } },
    });
    await key(byRole(page.root, 'button', 'More actions for Rana Haddad'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Quick preview')));
    await waitFor(() => hasText(page.root, 'Yesterday'));
    expect(page.location().pathname).toBe('/admin-dashboard/patients');
  });

  it('labels the two search boxes and filters at once', async () => {
    const page = await loaded({ 'POST /admin-dashboard/exports/patients': { status: 'queued', title: 'Export queued' } });

    expect(hasText(page.root, 'Search patients')).toBe(true);
    expect(hasText(page.root, 'Therapist')).toBe(true);
    await choose(byLabel(page.root, 'Case status'), 'open');
    await waitFor(() => page.api.last(`GET ${PATIENTS}`)?.params?.case_status === 'open');
    expect(hasText(page.root, 'Exporting filtered results')).toBe(true);

    await press(byRole(page.root, 'button', 'Export Excel'));
    await waitFor(() => page.api.calls('POST /admin-dashboard/exports/patients').length === 1);
    expect(page.api.last('POST /admin-dashboard/exports/patients')?.data).toBeDefined();
  });

  it('exports the visible input even before the search debounce finishes', async () => {
    const route = 'POST /admin-dashboard/exports/patients';
    const page = await loaded({ [route]: { status: 'queued', title: 'Export queued' } });
    await typeInto(byLabel(page.root, 'Search patients'), 'Rana');
    await press(byRole(page.root, 'button', 'Export Excel'));
    await waitFor(() => page.api.last(route));
    expect(bodyOf(page.api.last(route))).toMatchObject({ search: 'Rana' });
  });

  it('waits for a pause before searching by name or by therapist', async () => {
    const page = await loaded();

    await typeInto(byLabel(page.root, 'Search patients'), 'rana');
    await typeInto(byLabel(page.root, 'Therapist'), 'maya');
    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 350));
    });

    await waitFor(() => page.api.last(`GET ${PATIENTS}`)?.params?.therapist_search === 'maya', 'the therapist search');
    expect(page.api.last(`GET ${PATIENTS}`)?.params?.search).toBe('rana');
  });

  it('says why nothing changed when the searches are throttled', async () => {
    const page = await loaded();
    page.api.on(`GET ${PATIENTS}`, reply(429, { message: 'Please wait a moment before searching again.' }));

    await typeInto(byLabel(page.root, 'Search patients'), 'rana');
    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 350));
    });

    await waitFor(() => vi.mocked(toast).mock.calls.some(([call]) => call.title === 'Too many searches'), 'the throttle toast');
    expect(hasText(page.root, 'Rana Haddad')).toBe(true);
  });

  it('says when there are no patients', async () => {
    const page = await open({ [`GET ${PATIENTS}`]: list([]) });

    await waitFor(() => hasText(page.root, 'No patients found.'));
    expect(hasText(page.root, 'Try adjusting your search or filters.')).toBe(true);
  });
});

describe('admin PatientsPage: add', () => {
  const THERAPISTS = [
    { id: 'th1', name: 'Maya Saab', type: 'Sports', email: 'maya@example.test', phone: '+96170000001' },
    { id: 'th2', name: 'Omar Khalil', type: 'Neuro', email: null, phone: null },
  ];

  async function openAdd(routes: Record<string, Handler> = {}) {
    const page = await loaded({ [`GET ${PATIENTS}/therapists`]: { data: THERAPISTS }, ...routes });
    await press(byRole(page.root, 'button', 'Add patient'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'), 'the add form');
    await typeInto(byLabel(dialog, /^First name/), 'Nadia');
    await typeInto(byLabel(dialog, /^Last name/), 'Fares');
    return { page, dialog };
  }

  async function pickTherapist(page: { root: HTMLElement }, dialog: HTMLElement, name = 'Maya Saab') {
    await press(byRole(dialog, 'combobox', 'Select therapist…'));
    await press(await waitFor(() => byRole(page.root, 'option', new RegExp(name)), 'the therapist option'));
  }

  it('starts empty: no gender chosen, nobody picked, the full therapist list, a password block and the guardian off', async () => {
    const { page, dialog } = await openAdd();

    expect((byLabel(dialog, /^Gender/) as HTMLSelectElement).value).toBe('');
    expect(byLabel(dialog, /^Password$/)).not.toBeNull();
    expect(byLabel(dialog, /^Confirm password$/)).not.toBeNull();
    expect(allByRole(dialog, 'button', 'Generate password')).toHaveLength(1);
    expect(byRole(dialog, 'checkbox', 'Clinic patient')?.getAttribute('aria-checked')).toBe('false');
    expect(byRole(dialog, 'checkbox', 'Private patient')?.getAttribute('aria-checked')).toBe('false');
    expect(byLabel(dialog, /^Guardian first name/)).toBeNull();
    expect(byRole(dialog, 'button', '+ Create patient')).not.toBeNull();
    expect(byRole(dialog, 'button', 'Search')).not.toBeNull();

    await press(byRole(dialog, 'combobox', 'Select therapist…'));
    await waitFor(() => allByRole(page.root, 'option').length === 2, 'both therapists, with no typing');
    expect(page.api.last(`GET ${PATIENTS}/therapists`)?.params).toBeUndefined();
  });

  it('searches first, then creates a new patient with the picked therapist and practice setting', async () => {
    const { page, dialog } = await openAdd({ [`POST ${PATIENTS}/search`]: { data: { state: 'notfound', results: [] } }, [`POST ${PATIENTS}`]: { data: { id: 'p9' } } });

    await press(byRole(dialog, 'button', 'Search'));
    await waitFor(() => hasText(dialog, 'No patient found with this information.'));
    expect(hasText(dialog, 'Patient will be created with this information')).toBe(true);
    expect(hasText(dialog, 'Name:Nadia Fares')).toBe(true);
    expect(bodyOf(page.api.last(`POST ${PATIENTS}/search`))).toMatchObject({ first_name: 'Nadia', last_name: 'Fares' });

    await pickTherapist(page, dialog);
    await press(byRole(dialog, 'checkbox', 'Private patient'));
    await press(byRole(dialog, 'button', 'Create new patient'));

    await waitFor(() => page.api.calls(`POST ${PATIENTS}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PATIENTS}`))).toMatchObject({
      first_name: 'Nadia',
      last_name: 'Fares',
      therapist_id: 'th1',
      existing_user_id: null,
      is_clinic_patient: false,
      is_private_patient: true,
      direct_create: false,
    });
  });

  it('creates straight away from "+ Create patient", with the password and a guardian', async () => {
    const { page, dialog } = await openAdd({ [`POST ${PATIENTS}`]: { data: { id: 'p9' } } });

    await pickTherapist(page, dialog, 'Omar Khalil');
    await press(byRole(dialog, 'checkbox', 'Clinic patient'));
    await typeInto(byLabel(dialog, /^Password$/), 'secret-pass-1');
    await typeInto(byLabel(dialog, /^Confirm password$/), 'secret-pass-1');
    await press(byRole(dialog, 'switch', 'Has a guardian'));
    await typeInto(byLabel(dialog, /^Guardian first name/), 'Rima');
    await typeInto(byLabel(dialog, /^Guardian last name/), 'Fares');
    await choose(byLabel(dialog, /^Guardian relationship/), 'mother');
    await press(byRole(dialog, 'button', '+ Create patient'));

    await waitFor(() => page.api.calls(`POST ${PATIENTS}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PATIENTS}`))).toMatchObject({
      therapist_id: 'th2',
      is_clinic_patient: true,
      password: 'secret-pass-1',
      guardian_first_name: 'Rima',
      guardian_last_name: 'Fares',
      guardian_relationship: 'mother',
      direct_create: true,
    });
  });

  it('does not send a password that was not confirmed', async () => {
    const { page, dialog } = await openAdd();

    await typeInto(byLabel(dialog, /^Password$/), 'secret-pass-1');
    await typeInto(byLabel(dialog, /^Confirm password$/), 'other');
    await press(byRole(dialog, 'button', '+ Create patient'));

    await waitFor(() => hasText(dialog, 'Password confirmation does not match.'));
    expect(page.api.calls(`POST ${PATIENTS}`)).toHaveLength(0);
  });

  it('shows the duplicate-phone message under the phone', async () => {
    const { dialog } = await openAdd({ [`POST ${PATIENTS}`]: invalid({ phone: ['A patient with this phone number is already assigned to the selected therapist.'] }) });

    await press(byRole(dialog, 'button', '+ Create patient'));

    await waitFor(() => hasText(dialog, 'A patient with this phone number is already assigned to the selected therapist.'));
  });

  it('links an existing person found by the search, and can go back to the search', async () => {
    const { page, dialog } = await openAdd({
      [`POST ${PATIENTS}/search`]: { data: { state: 'results', results: [{ id: 'u5', name: 'Nadia Fares', initials: 'NF', phone: '+96170111222', email: null, dob: null }] } },
      [`POST ${PATIENTS}`]: { data: { id: 'p9' } },
    });

    await press(byRole(dialog, 'button', 'Search'));
    await waitFor(() => hasText(dialog, '1 patient found. Select the correct one.'));
    expect(byRole(dialog, 'radio', 'Not listed? Create new patient')).not.toBeNull();
    expect(byRole(dialog, 'button', 'Create patient')).toBeNull();

    await press(await waitFor(() => byRole(dialog, 'radio', /Nadia Fares/), 'the match'));
    expect((byLabel(dialog, /^First name/) as HTMLInputElement).disabled).toBe(true);
    await pickTherapist(page, dialog);
    await press(byRole(dialog, 'checkbox', 'Clinic patient'));
    await press(byRole(dialog, 'button', 'Create patient'));

    await waitFor(() => page.api.calls(`POST ${PATIENTS}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PATIENTS}`))).toMatchObject({ existing_user_id: 'u5', therapist_id: 'th1', direct_create: false });
  });

  it('goes back to the search with "← Search again"', async () => {
    const { dialog } = await openAdd({ [`POST ${PATIENTS}/search`]: { data: { state: 'notfound', results: [] } } });

    await press(byRole(dialog, 'button', 'Search'));
    await waitFor(() => byRole(dialog, 'button', '← Search again'));
    await press(byRole(dialog, 'button', '← Search again'));

    expect(byRole(dialog, 'button', 'Search')).not.toBeNull();
    expect(hasText(dialog, 'No patient found with this information.')).toBe(false);
  });
});

describe('admin PatientsPage: unlink and delete', () => {
  it('unlinks only once DELETE is typed', async () => {
    const page = await loaded({ [`POST ${PATIENTS}/p1/unlink`]: { data: { unlinked: true } } });

    const dialog = await rowMenu(page.root, 'Rana Haddad', 'Unlink from therapist');
    expect(hasText(dialog, "You are about to remove Rana Haddad from Dr. Maya Saab's patient list.")).toBe(true);
    expect(hasText(dialog, 'This person has 3 therapist relationships. Only this one will be unlinked.')).toBe(true);
    expect(byRole(dialog, 'button', 'Unlink from therapist')?.hasAttribute('disabled')).toBe(true);
    await typeInto(byLabel(dialog, 'Type DELETE to confirm'), 'DELETE');
    await press(byRole(dialog, 'button', 'Unlink from therapist'));

    await waitFor(() => page.api.calls(`POST ${PATIENTS}/p1/unlink`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PATIENTS}/p1/unlink`))).toEqual({ confirm: 'DELETE' });
    await waitFor(() => vi.mocked(toast).mock.calls.some(([call]) => call.title === 'Patient unlinked' && call.body === 'The patient was removed from this therapist relationship.'), 'the toast');
  });

  it('lists why a patient cannot be unlinked', async () => {
    const page = await loaded({ [`POST ${PATIENTS}/p2/unlink`]: invalid({ confirm: ['This patient has clinical records.'], reasons: ['2 cases', 'They have an active portal account'] }) });

    const dialog = await rowMenu(page.root, 'Omar Khalil', 'Unlink from therapist');
    await typeInto(byLabel(dialog, 'Type DELETE to confirm'), 'DELETE');
    await press(byRole(dialog, 'button', 'Unlink from therapist'));

    const blocked = await waitFor(() => byRole(page.root, 'alertdialog', 'Cannot unlink patient'), 'the blocked dialog');
    expect(hasText(blocked, 'This patient stays on the therapist list')).toBe(true);
    expect(hasText(blocked, 'This patient cannot be removed because:')).toBe(true);
    expect(hasText(blocked, '2 cases')).toBe(true);
    expect(hasText(blocked, 'They have an active portal account')).toBe(true);
    expect(byRole(blocked, 'button', 'Understood')).not.toBeNull();
  });

  it('lists what a permanent delete removes, and needs the guardian acknowledgement', async () => {
    const page = await loaded({
      [`GET ${PATIENTS}/p1/deletion`]: { data: { lines: ['3 cases', '12 sessions'], requires_guardian_ack: true, summary: { relationship_count: 3, guardian_of_others_count: 2, sole_guardian_of_others_count: 1 } } },
      [`DELETE ${PATIENTS}/p1`]: { data: { deleted: true } },
    });

    const dialog = await rowMenu(page.root, 'Rana Haddad', 'Permanently delete patient account');
    await waitFor(() => hasText(dialog, '12 sessions'), 'what will be deleted');
    expect(hasText(dialog, "You are about to permanently delete Rana Haddad's entire account, with every therapist relationship, not just this one. This cannot be undone.")).toBe(true);
    expect(hasText(dialog, 'This will permanently delete, across 3 therapist relationships:')).toBe(true);
    expect(hasText(dialog, 'This person is also a guardian for 2 other patients. 1 of them has no other active guardian.')).toBe(true);
    await typeInto(byLabel(dialog, 'Type DELETE to confirm'), 'DELETE');
    expect(byRole(dialog, 'button', 'Permanently delete')?.hasAttribute('disabled')).toBe(true);
    await press(byRole(dialog, 'checkbox', 'I understand this will remove their guardian access for these dependents.'));
    await press(byRole(dialog, 'button', 'Permanently delete'));

    await waitFor(() => page.api.calls(`DELETE ${PATIENTS}/p1`).length === 1);
    expect(bodyOf(page.api.last(`DELETE ${PATIENTS}/p1`))).toEqual({ confirm: 'DELETE', guardian_ack: true });
    await waitFor(() => vi.mocked(toast).mock.calls.some(([call]) => call.title === 'Patient permanently deleted'), 'the toast');
  });

  it('says so when a patient has nothing on file to delete', async () => {
    const page = await loaded({ [`GET ${PATIENTS}/p2/deletion`]: { data: { lines: [], requires_guardian_ack: false, summary: { relationship_count: 1, guardian_of_others_count: 0, sole_guardian_of_others_count: 0 } } } });

    const dialog = await rowMenu(page.root, 'Omar Khalil', 'Permanently delete patient account');

    await waitFor(() => hasText(dialog, 'No clinical records, documents, or appointments are on file for this patient.'));
    expect(hasText(dialog, 'This will permanently delete, across 1 therapist relationship:')).toBe(true);
  });

  it('offers no actions for a person with no therapist left', async () => {
    const page = await open({ [`GET ${PATIENTS}`]: list([row(null, 'Lina Saab', { therapist: null })]) });
    await waitFor(() => hasText(page.root, 'Lina Saab'), 'the patients');

    expect(byRole(page.root, 'button', /More actions for Lina Saab/)).toBeNull();
  });
});
