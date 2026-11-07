// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply, type Handler } from '@/test/api';
import { byLabel, byRole, choose, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { MedicalHistory } from '../../../lib/api/physio/patientRecord';
import { MedicalHistoryPage } from './MedicalHistoryPage';

const HISTORY = '/physio/patients/p1/medical-history';

function history(extra: Partial<MedicalHistory> = {}): { data: MedicalHistory } {
  return {
    data: {
      name: 'Rana Haddad',
      sleep_pattern: 'Wakes twice a night.',
      categories: ['Lab result', 'Imaging'],
      chronic: [{ id: 'ch1', name: 'Hypertension', since: '2019-03-01', since_label: 'Mar 2019', notes: 'On medication' }],
      allergies: [],
      rehab: [{ id: 'r1', condition: 'ACL tear', treatment_type: 'Physiotherapy', duration: '3 months', clinic: 'Hamra Clinic', notes: null }],
      surgical: [{ id: 's1', name: 'Knee arthroscopy', date: '2020-05-10', date_label: 'May 10, 2020', hospital: 'AUBMC', surgeon: 'Dr. Saad', notes: null }],
      medications: [],
      documents: [{ id: 'doc1', file_name: 'blood-test.pdf', stem: 'blood-test', category: 'Lab result', file_type: 'PDF', size: '200 KB', date: 'Oct 1, 2026' }],
      ...extra,
    } as MedicalHistory,
  };
}

const open = (routes: Record<string, Handler> = {}, search = '?patient_id=p1') =>
  renderPage(<MedicalHistoryPage />, { path: `/physio-dashboard/patients/medical-history${search}`, routes: { [`GET ${HISTORY}`]: history(), ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => hasText(page.root, 'Hypertension'), 'the history');
  return page;
}

async function dialog(root: HTMLElement) {
  return waitFor(() => byRole(root, 'dialog'), 'the form');
}

/** Opens a row's ⋯ menu with the keyboard and picks an item. */
async function rowMenu(root: HTMLElement, row: string, item: string) {
  await key(byRole(root, 'button', `More actions for ${row}`), 'Enter');
  await press(await waitFor(() => byRole(root, 'menuitem', item), `the ${item} item`));
}

describe('MedicalHistoryPage: records', () => {
  it('shows the chronic conditions, the sleep pattern and the patient in the trail', async () => {
    const page = await loaded();

    expect(page.meta().title).toBe('Health Profile');
    expect(page.meta().breadcrumbs?.[1]).toEqual({ url: '/physio-dashboard/patients/profile?patient_id=p1', label: 'Rana Haddad' });
    expect(hasText(page.root, 'Mar 2019')).toBe(true);
    expect((byLabel(page.root, 'Sleep pattern') as HTMLTextAreaElement).value).toBe('Wakes twice a night.');
    expect(byRole(page.root, 'link', 'History')?.getAttribute('aria-current')).toBe('page');
  });

  it('adds a condition with the create field names', async () => {
    const page = await loaded({ [`POST ${HISTORY}/chronic`]: { data: { id: 'ch2' } } });

    await press(byRole(page.root, 'button', 'Add condition'));
    const form = await dialog(page.root);
    await typeInto(byLabel(form, /^Condition name/), 'Diabetes');
    await typeInto(byLabel(form, /^Notes/), 'Type 2');
    await press(byRole(form, 'button', 'Save'));

    await waitFor(() => page.api.calls(`POST ${HISTORY}/chronic`).length === 1);
    expect(bodyOf(page.api.last(`POST ${HISTORY}/chronic`))).toEqual({ form_chronic_disease: 'Diabetes', form_chronic_since: '', form_chronic_notes: 'Type 2' });
  });

  it('edits a record with its saved values and the edit field names', async () => {
    const page = await loaded({ [`PUT ${HISTORY}/rehab/r1`]: { data: { updated: true } } });

    await press(byRole(page.root, 'tab', 'Rehabilitation'));
    await press(byRole(page.root, 'button', 'Edit: ACL tear'));
    const form = await dialog(page.root);
    expect((byLabel(form, /^Clinic \/ facility/) as HTMLInputElement).value).toBe('Hamra Clinic');
    await typeInto(byLabel(form, /^Duration/), '4 months');
    await press(byRole(form, 'button', 'Save'));

    await waitFor(() => page.api.calls(`PUT ${HISTORY}/rehab/r1`).length === 1);
    expect(bodyOf(page.api.last(`PUT ${HISTORY}/rehab/r1`))).toEqual({
      editForm_condition: 'ACL tear',
      editForm_treatment_type: 'Physiotherapy',
      editForm_duration: '4 months',
      editForm_clinic: 'Hamra Clinic',
      editForm_rehab_notes: '',
    });
  });

  it('keeps the form open with the 422 under its field', async () => {
    const page = await loaded({ [`POST ${HISTORY}/allergy`]: invalid({ form_allergies: ['The allergy field is required.'] }) });

    await press(byRole(page.root, 'tab', 'Allergies'));
    expect(hasText(page.root, 'No allergies yet')).toBe(true);
    await press(byRole(page.root, 'button', 'Add allergy'));
    const form = await dialog(page.root);
    await press(byRole(form, 'button', 'Save'));

    await waitFor(() => hasText(form, 'The allergy field is required.'));
    expect(byRole(page.root, 'dialog')).not.toBeNull();
  });

  it('deletes a record after confirming', async () => {
    const page = await loaded({ [`DELETE ${HISTORY}/surgical/s1`]: { data: { deleted: true } } });

    await press(byRole(page.root, 'tab', 'Surgical History'));
    await rowMenu(page.root, 'Knee arthroscopy', 'Delete');
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(confirm, 'Delete Knee arthroscopy permanently?')).toBe(true);
    await press(byRole(confirm, 'button', 'Delete'));

    await waitFor(() => page.api.calls(`DELETE ${HISTORY}/surgical/s1`).length === 1);
  });

  it('gives each row one named Edit and keeps Delete last in its menu', async () => {
    const page = await loaded();

    expect(byRole(page.root, 'button', 'Edit: Hypertension')).not.toBeNull();
    expect(byRole(page.root, 'button', /^Delete/)).toBeNull();
    await key(byRole(page.root, 'button', 'More actions for Hypertension'), 'Enter');
    expect(await waitFor(() => byRole(page.root, 'menuitem', 'Delete'), 'the row menu')).not.toBeNull();
  });

  it('explains an empty medication list', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'tab', 'Chronic medication'));
    expect(hasText(page.root, 'Chronic medication records will appear here.')).toBe(true);
  });
});

describe('MedicalHistoryPage: documents', () => {
  it('uploads a document with its category', async () => {
    const page = await loaded({ [`POST ${HISTORY}/documents`]: { data: { id: 'doc2' } } });
    await press(byRole(page.root, 'tab', 'Documents'));

    await press(byRole(page.root, 'button', 'Upload document'));
    const form = await dialog(page.root);
    const input = form.querySelector<HTMLInputElement>('#history-upload-file')!;
    const file = new File(['%PDF'], 'mri.pdf', { type: 'application/pdf' });
    Object.defineProperty(input, 'files', { value: [file], configurable: true });
    await act(async () => {
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await choose(byLabel(form, /^Category/), 'Imaging');
    await press(byRole(form, 'button', 'Upload'));

    await waitFor(() => page.api.calls(`POST ${HISTORY}/documents`).length === 1);
    const body = page.api.last(`POST ${HISTORY}/documents`)?.data as FormData;
    expect(body.get('uploadFile')).toBe(file);
    expect(body.get('uploadCategory')).toBe('Imaging');
  });

  it('renames a document from its stem, opens it in a new tab, and deletes it', async () => {
    const opened = vi.spyOn(window, 'open').mockImplementation(() => null);
    const page = await loaded({
      [`PUT ${HISTORY}/documents/doc1`]: { data: { updated: true } },
      [`GET ${HISTORY}/documents/doc1/url`]: { data: { url: 'https://files.test/doc1' } },
      [`DELETE ${HISTORY}/documents/doc1`]: { data: { deleted: true } },
    });
    await press(byRole(page.root, 'tab', 'Documents'));

    await rowMenu(page.root, 'blood-test.pdf', 'Edit');
    const form = await dialog(page.root);
    expect((byLabel(form, /^File name/) as HTMLInputElement).value).toBe('blood-test');
    await typeInto(byLabel(form, /^File name/), 'cbc-october');
    await press(byRole(form, 'button', 'Save'));
    await waitFor(() => page.api.calls(`PUT ${HISTORY}/documents/doc1`).length === 1);
    expect(bodyOf(page.api.last(`PUT ${HISTORY}/documents/doc1`))).toEqual({ editFileName: 'cbc-october', editCategory: 'Lab result' });

    await waitFor(() => !byRole(page.root, 'dialog'), 'the form to close');
    await press(byRole(page.root, 'button', 'Download: blood-test.pdf'));
    await waitFor(() => opened.mock.calls.length === 1);
    expect(opened).toHaveBeenCalledWith('https://files.test/doc1', '_blank', 'noopener');
    opened.mockRestore();

    await rowMenu(page.root, 'blood-test.pdf', 'Delete');
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog'));
    await press(byRole(confirm, 'button', 'Delete'));
    await waitFor(() => page.api.calls(`DELETE ${HISTORY}/documents/doc1`).length === 1);
  });
});

describe('MedicalHistoryPage: states', () => {
  it('asks for a patient when the link has none', async () => {
    const page = await open({}, '');

    expect(hasText(page.root, 'Choose a patient.')).toBe(true);
    expect(page.api.requests).toHaveLength(0);
  });

  it('shows a retryable error when the history fails', async () => {
    const page = await open({ [`GET ${HISTORY}`]: reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on(`GET ${HISTORY}`, history());
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Hypertension'));
  });
});
