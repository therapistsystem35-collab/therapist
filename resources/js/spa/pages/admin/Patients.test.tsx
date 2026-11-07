// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { bodyOf, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { AdminPatientRow } from '../../lib/api/admin/patients';
import { PatientsPage } from './Patients';

const PATIENTS = '/admin/patients';

const row = (id: string | null, name: string, extra: Partial<AdminPatientRow> = {}): AdminPatientRow => ({
  id,
  name,
  initials: name.slice(0, 2).toUpperCase(),
  file_no: 'F-102',
  email: `${name.split(' ')[0].toLowerCase()}@example.test`,
  phone_display: '+961 70 123 456',
  phone_kind: 'mobile',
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
    routes: { [`GET ${PATIENTS}`]: list([row('p1', 'Rana Haddad', { relationship_count: 3 }), row('p2', 'Omar Khalil', { is_active: false })]), ...routes },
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
    expect(byRole(page.root, 'link', 'Dr. Maya Saab')?.getAttribute('href')).toBe('/admin-dashboard/therapist-details?therapist_id=th1');
    expect(byRole(page.root, 'link', '+2 more')?.getAttribute('href')).toBe('/admin-dashboard/patient-detail?patient=p1#linked-clinicians');
    expect(hasText(page.root, 'Disabled')).toBe(true);
  });

  it('filters at once and says the export follows the filters', async () => {
    const page = await loaded({ 'POST /admin-dashboard/exports/patients': { status: 'queued', title: 'Export queued' } });

    await choose(byLabel(page.root, 'Case status'), 'open');
    await waitFor(() => page.api.last(`GET ${PATIENTS}`)?.params?.case_status === 'open');
    expect(hasText(page.root, 'Exporting filtered results')).toBe(true);

    await press(byRole(page.root, 'button', 'Export Excel'));
    await waitFor(() => page.api.calls('POST /admin-dashboard/exports/patients').length === 1);
    expect(bodyOf(page.api.last('POST /admin-dashboard/exports/patients'))).toEqual({ case_status: 'open' });
  });

  it('waits for a pause before searching by therapist', async () => {
    const page = await loaded();

    await typeInto(byRole(page.root, 'textbox', 'Therapist name, phone, or email...'), 'maya');
    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 350));
    });

    await waitFor(() => page.api.last(`GET ${PATIENTS}`)?.params?.therapist_search === 'maya', 'the therapist search');
  });

  it('says when there are no patients, with filter-aware copy', async () => {
    const page = await open({ [`GET ${PATIENTS}`]: list([]) });

    await waitFor(() => hasText(page.root, 'Add a patient to get started.'));
  });
});

describe('admin PatientsPage: add', () => {
  async function openAdd(routes: Record<string, Handler>) {
    const page = await loaded({ [`GET ${PATIENTS}/therapists`]: { data: [{ id: 'th1', name: 'Dr. Maya Saab', type: 'Sports' }] }, ...routes });
    await press(byRole(page.root, 'button', 'Add patient'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'), 'the add form');
    await typeInto(byLabel(dialog, 'Phone'), '+96170111222');
    await typeInto(byLabel(dialog, 'First name'), 'Nadia');
    return { page, dialog };
  }

  async function pickTherapist(dialog: HTMLElement) {
    await typeInto(byLabel(dialog, 'Therapist'), 'maya');
    await press(await waitFor(() => byRole(dialog, 'button', 'Dr. Maya Saab · Sports'), 'the therapist suggestion'));
  }

  it('searches first, then creates a new patient with the picked therapist', async () => {
    const { page, dialog } = await openAdd({ [`POST ${PATIENTS}/search`]: { data: { state: 'notfound', results: [] } }, [`POST ${PATIENTS}`]: { data: { id: 'p9' } } });

    await press(byRole(dialog, 'button', 'Search'));
    await waitFor(() => hasText(dialog, 'No matching person. Creating a new patient.'));
    expect(bodyOf(page.api.last(`POST ${PATIENTS}/search`))).toMatchObject({ phone: '+96170111222', first_name: 'Nadia' });

    await pickTherapist(dialog);
    await press(byRole(dialog, 'button', 'Create patient'));

    await waitFor(() => page.api.calls(`POST ${PATIENTS}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PATIENTS}`))).toMatchObject({ first_name: 'Nadia', phone: '+96170111222', therapist_id: 'th1', existing_user_id: null, is_clinic_patient: true });
  });

  it('links an existing person found by the search', async () => {
    const { page, dialog } = await openAdd({
      [`POST ${PATIENTS}/search`]: { data: { state: 'results', results: [{ id: 'u5', name: 'Nadia Fares', initials: 'NF', phone: '+96170111222', email: null, dob: null }] } },
      [`POST ${PATIENTS}`]: { data: { id: 'p9' } },
    });

    await press(byRole(dialog, 'button', 'Search'));
    await press(await waitFor(() => byRole(dialog, 'radio', /Nadia Fares/), 'the match'));
    await pickTherapist(dialog);
    await press(byRole(dialog, 'button', 'Link patient'));

    await waitFor(() => page.api.calls(`POST ${PATIENTS}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PATIENTS}`))).toMatchObject({ existing_user_id: 'u5', therapist_id: 'th1' });
  });
});

describe('admin PatientsPage: unlink and delete', () => {
  it('unlinks only once DELETE is typed', async () => {
    const page = await loaded({ [`POST ${PATIENTS}/p1/unlink`]: { data: { unlinked: true } } });

    const dialog = await rowMenu(page.root, 'Rana Haddad', 'Unlink from therapist');
    expect(hasText(dialog, 'Remove Rana Haddad from Dr. Maya Saab?')).toBe(true);
    expect(byRole(dialog, 'button', 'Unlink')?.hasAttribute('disabled')).toBe(true);
    await typeInto(byLabel(dialog, 'Type DELETE to confirm'), 'DELETE');
    await press(byRole(dialog, 'button', 'Unlink'));

    await waitFor(() => page.api.calls(`POST ${PATIENTS}/p1/unlink`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PATIENTS}/p1/unlink`))).toEqual({ confirm: 'DELETE' });
  });

  it('lists what a permanent delete removes, and needs the guardian acknowledgement', async () => {
    const page = await loaded({
      [`GET ${PATIENTS}/p1/deletion`]: { data: { lines: ['3 cases', '12 sessions'], requires_guardian_ack: true, summary: {} } },
      [`DELETE ${PATIENTS}/p1`]: { data: { deleted: true } },
    });

    const dialog = await rowMenu(page.root, 'Rana Haddad', 'Permanently delete patient account');
    await waitFor(() => hasText(dialog, '12 sessions'), 'what will be deleted');
    await typeInto(byLabel(dialog, 'Type DELETE to confirm'), 'DELETE');
    expect(byRole(dialog, 'button', 'Delete account')?.hasAttribute('disabled')).toBe(true);
    await press(byRole(dialog, 'checkbox', 'This person is a guardian of other patients.'));
    await press(byRole(dialog, 'button', 'Delete account'));

    await waitFor(() => page.api.calls(`DELETE ${PATIENTS}/p1`).length === 1);
    expect(bodyOf(page.api.last(`DELETE ${PATIENTS}/p1`))).toEqual({ confirm: 'DELETE', guardian_ack: true });
  });

  it('offers no actions for a person with no therapist left', async () => {
    const page = await open({ [`GET ${PATIENTS}`]: list([row(null, 'Lina Saab', { therapist: null })]) });
    await waitFor(() => hasText(page.root, 'Lina Saab'), 'the patients');

    expect(byRole(page.root, 'button', /More actions for Lina Saab/)).toBeNull();
  });
});
