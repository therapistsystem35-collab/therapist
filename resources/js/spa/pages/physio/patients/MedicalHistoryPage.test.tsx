// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, press, textOf, typeInto, waitFor } from '@/test/dom';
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
      chronic: [{ id: 'ch1', name: 'Hypertension', since: '2019-03-01', since_label: 'Mar 1, 2019', notes: 'On medication' }],
      allergies: [],
      rehab: [{ id: 'r1', condition: 'ACL tear', treatment_type: 'Physiotherapy', duration: '3 months', clinic: 'Hamra Clinic', notes: null }],
      surgical: [{ id: 's1', name: 'Knee arthroscopy', date: '2020-05-10', date_label: 'May 10, 2020', hospital: 'AUBMC', surgeon: 'Dr. Saad', notes: null }],
      medications: [],
      documents: [{ id: 'doc1', file_name: 'blood-test.pdf', stem: 'blood-test', category: 'Lab result', file_type: 'pdf', size: '200 KB', date: 'Oct 1, 2026' }],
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

const headers = (root: ParentNode) => Array.from(root.querySelectorAll('th')).map((cell) => textOf(cell));
/** The open inline row (add or edit): its Save sits there, not on the sleep pattern card. */
const openRow = (root: HTMLElement) => root.querySelector<HTMLElement>('tr[data-state="add"], tr[data-state="edit"]')!;

describe('MedicalHistoryPage: shell', () => {
  it('draws the trail in the page, the panel label in the top bar, one plain title and the record tabs', async () => {
    const page = await loaded();

    expect(page.meta()).toEqual({ title: 'Health Profile', header: 'panel' });
    const trail = byRole(page.root, 'link', 'Patients')?.closest('nav');
    expect(byRole(page.root, 'link', 'Patients')?.getAttribute('href')).toBe('/physio-dashboard/patients');
    expect(byRole(page.root, 'link', 'Rana Haddad')?.getAttribute('href')).toBe('/physio-dashboard/patients/profile?patient_id=p1');
    expect(textOf(trail)).toContain('Health Profile');
    expect(allByRole(page.root, 'heading').filter((node) => node.tagName === 'H1').map((node) => textOf(node))).toEqual(['Health Profile']);
    expect(hasText(page.root, 'Medical history')).toBe(false);
    expect(allByRole(page.root, 'tab').map((tab) => textOf(tab))).toEqual(['Chronic Conditions', 'Allergies', 'Rehabilitation', 'Surgical History', 'Chronic medication', 'Documents']);
    expect(byRole(page.root, 'link', 'History')?.getAttribute('aria-current')).toBe('page');
  });

  it('keeps the sleep pattern card', async () => {
    const page = await loaded();

    expect((byLabel(page.root, 'Sleep pattern') as HTMLTextAreaElement).value).toBe('Wakes twice a night.');
  });
});

describe('MedicalHistoryPage: records', () => {
  it('shows each tab as one titled card with the add button in its header and production columns', async () => {
    const page = await loaded();

    expect(byRole(page.root, 'heading', 'Chronic Conditions')).not.toBeNull();
    expect(headers(page.root)).toEqual(['#', 'Condition name', 'Since', 'Notes', '']);
    expect(hasText(page.root, '01 Mar 2019')).toBe(true);
    expect(allByRole(page.root, 'button', 'Add condition')).toHaveLength(2);

    await press(byRole(page.root, 'tab', 'Rehabilitation'));
    expect(byRole(page.root, 'heading', 'Previous Rehabilitation')).not.toBeNull();
    expect(headers(page.root)).toEqual(['#', 'Condition', 'Treatment type', 'Duration', 'Clinic / facility', 'Notes', '']);

    await press(byRole(page.root, 'tab', 'Surgical History'));
    expect(headers(page.root)).toEqual(['#', 'Surgery name', 'Date', 'Hospital', 'Surgeon', 'Notes', '']);
    expect(hasText(page.root, '10 May 2020')).toBe(true);

    await press(byRole(page.root, 'tab', 'Chronic medication'));
    expect(headers(page.root)).toEqual(['#', 'Chronic medication', 'Start date', 'End date', 'Dose / freq.', 'Comments', '']);
    expect(allByRole(page.root, 'button', 'Add chronic medication')).toHaveLength(2);
  });

  it('keeps the headers over an empty table, with the empty state and the quick add', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'tab', 'Allergies'));
    expect(headers(page.root)).toEqual(['#', 'Allergy name', 'Since', 'Notes', '']);
    expect(hasText(page.root, 'No allergies yet')).toBe(true);

    await press(byRole(page.root, 'tab', 'Chronic medication'));
    expect(hasText(page.root, 'No medications yet')).toBe(true);
    expect(hasText(page.root, 'Chronic medication records will appear here.')).toBe(true);
  });

  it('adds a condition in an inline row with the create field names', async () => {
    const page = await loaded({ [`POST ${HISTORY}/chronic`]: { data: { id: 'ch2' } } });

    await press(byRole(page.root, 'button', 'Add condition'));
    expect(byRole(page.root, 'dialog')).toBeNull();
    expect(byRole(page.root, 'button', 'Add condition')).toBeNull();
    const name = byLabel(page.root, /^Condition name/) as HTMLInputElement;
    expect(name.getAttribute('aria-required')).toBe('true');
    expect(name.closest('tr')?.getAttribute('data-state')).toBe('add');
    expect(hasText(page.root, '0 / 500')).toBe(true);
    expect(hasText(page.root, '0 / 2,000')).toBe(true);
    await typeInto(name, 'Diabetes');
    await typeInto(byLabel(page.root, /^Notes/), 'Type 2');
    expect(hasText(page.root, '8 / 500')).toBe(true);
    await press(byRole(openRow(page.root), 'button', 'Save'));

    await waitFor(() => page.api.calls(`POST ${HISTORY}/chronic`).length === 1);
    expect(bodyOf(page.api.last(`POST ${HISTORY}/chronic`))).toEqual({ form_chronic_disease: 'Diabetes', form_chronic_since: '', form_chronic_notes: 'Type 2' });
    await waitFor(() => byLabel(page.root, /^Condition name/) === null, 'the row to close');
  });

  it('edits a record in its row with its saved values and the edit field names', async () => {
    const page = await loaded({ [`PUT ${HISTORY}/rehab/r1`]: { data: { updated: true } } });

    await press(byRole(page.root, 'tab', 'Rehabilitation'));
    await press(byRole(page.root, 'button', 'Edit: ACL tear'));
    expect(byRole(page.root, 'dialog')).toBeNull();
    expect((byLabel(page.root, /^Clinic \/ facility/) as HTMLInputElement).value).toBe('Hamra Clinic');
    await typeInto(byLabel(page.root, /^Duration/), '4 months');
    await press(byRole(openRow(page.root), 'button', 'Save'));

    await waitFor(() => page.api.calls(`PUT ${HISTORY}/rehab/r1`).length === 1);
    expect(bodyOf(page.api.last(`PUT ${HISTORY}/rehab/r1`))).toEqual({
      editForm_condition: 'ACL tear',
      editForm_treatment_type: 'Physiotherapy',
      editForm_duration: '4 months',
      editForm_clinic: 'Hamra Clinic',
      editForm_rehab_notes: '',
    });
  });

  it('keeps the row open with the 422 under its field', async () => {
    const page = await loaded({ [`POST ${HISTORY}/allergy`]: invalid({ form_allergies: ['The allergy field is required.'] }) });

    await press(byRole(page.root, 'tab', 'Allergies'));
    await press(byRole(page.root, 'button', 'Add allergy'));
    expect(hasText(page.root, 'No allergies yet')).toBe(false);
    await press(byRole(openRow(page.root), 'button', 'Save'));

    await waitFor(() => hasText(page.root, 'The allergy field is required.'));
    expect(byLabel(page.root, /^Allergy name/)).not.toBeNull();
  });

  it('deletes a record after the inline confirmation row', async () => {
    const page = await loaded({ [`DELETE ${HISTORY}/surgical/s1`]: { data: { deleted: true } } });

    await press(byRole(page.root, 'tab', 'Surgical History'));
    await press(byRole(page.root, 'button', 'Delete: Knee arthroscopy'));
    expect(byRole(page.root, 'alertdialog')).toBeNull();
    expect(hasText(page.root, 'Delete this surgical record? This cannot be undone.')).toBe(true);
    await press(byRole(page.root, 'button', 'Delete'));

    await waitFor(() => page.api.calls(`DELETE ${HISTORY}/surgical/s1`).length === 1);
  });

  it('cancels a delete without a request', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'button', 'Delete: Hypertension'));
    expect(hasText(page.root, 'Delete this condition? This cannot be undone.')).toBe(true);
    await press(byRole(page.root, 'button', 'Cancel'));

    expect(hasText(page.root, 'Delete this condition?')).toBe(false);
    expect(page.api.calls(`DELETE ${HISTORY}/chronic/ch1`)).toHaveLength(0);
  });

  it('gives each row an edit and a delete square named after it', async () => {
    const page = await loaded();

    expect(byRole(page.root, 'button', 'Edit: Hypertension')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Delete: Hypertension')).not.toBeNull();
    expect(byRole(page.root, 'button', /More actions/)).toBeNull();
  });

  it('adds a medication with the medication field names, Dose editing the dosage and Comments the frequency', async () => {
    const page = await loaded({ [`POST ${HISTORY}/medications`]: { data: { id: 'm1' } } });

    await press(byRole(page.root, 'tab', 'Chronic medication'));
    await press(byRole(page.root, 'button', 'Add chronic medication'));
    await typeInto(byLabel(page.root, /^Chronic medication/), 'Metformin');
    await typeInto(byLabel(page.root, /^Dose \/ freq\./), '500mg');
    await typeInto(byLabel(page.root, /^Comments/), 'Twice daily');
    await press(byRole(openRow(page.root), 'button', 'Save'));

    await waitFor(() => page.api.calls(`POST ${HISTORY}/medications`).length === 1);
    expect(bodyOf(page.api.last(`POST ${HISTORY}/medications`))).toEqual({
      medForm_name: 'Metformin',
      medForm_start_date: '',
      medForm_end_date: '',
      medForm_dosage: '500mg',
      medForm_frequency: 'Twice daily',
    });
  });

  it('edits and deletes a medication with its text buttons', async () => {
    const meds = history({ medications: [{ id: 'm1', name: 'Metformin', dosage: '500mg', frequency: 'Twice daily', start_date: '2024-01-02', end_date: null, start_label: null, end_label: null }] });
    const page = await loaded({
      [`GET ${HISTORY}`]: meds,
      [`PUT ${HISTORY}/medications/m1`]: { data: { updated: true } },
      [`DELETE ${HISTORY}/medications/m1`]: { data: { deleted: true } },
    });

    await press(byRole(page.root, 'tab', 'Chronic medication'));
    expect(hasText(page.root, '500mg · Twice daily')).toBe(true);
    expect(hasText(page.root, 'Jan 02, 2024')).toBe(true);
    await press(byRole(page.root, 'button', 'Edit'));
    await typeInto(byLabel(page.root, /^Dose \/ freq\./), '850mg');
    await press(byRole(openRow(page.root), 'button', 'Save'));
    await waitFor(() => page.api.calls(`PUT ${HISTORY}/medications/m1`).length === 1);
    expect(bodyOf(page.api.last(`PUT ${HISTORY}/medications/m1`))).toEqual({
      medEditForm_name: 'Metformin',
      medEditForm_start_date: '2024-01-02',
      medEditForm_end_date: '',
      medEditForm_dosage: '850mg',
      medEditForm_frequency: 'Twice daily',
    });

    await waitFor(() => byLabel(page.root, /^Dose \/ freq\./) === null, 'the row to close');
    await press(byRole(page.root, 'button', 'Delete'));
    expect(hasText(page.root, 'Delete Metformin? This cannot be undone.')).toBe(true);
    await press(byRole(page.root, 'button', 'Delete'));
    await waitFor(() => page.api.calls(`DELETE ${HISTORY}/medications/m1`).length === 1);
  });
});

describe('MedicalHistoryPage: documents', () => {
  it('uploads a document with its category from the inline panel', async () => {
    const page = await loaded({ [`POST ${HISTORY}/documents`]: { data: { id: 'doc2' } } });
    await press(byRole(page.root, 'tab', 'Documents'));

    await press(byRole(page.root, 'button', 'Upload Document'));
    expect(byRole(page.root, 'dialog')).toBeNull();
    expect(hasText(page.root, 'Upload New Document')).toBe(true);
    expect(hasText(page.root, 'PDF, JPG, PNG, WEBP — max 20MB')).toBe(true);
    expect(byRole(page.root, 'button', 'Upload Document')).toBeNull();
    const input = page.root.querySelector<HTMLInputElement>('#history-upload-file')!;
    const file = new File(['%PDF'], 'mri.pdf', { type: 'application/pdf' });
    Object.defineProperty(input, 'files', { value: [file], configurable: true });
    await act(async () => {
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await choose(byLabel(page.root, /^Category/), 'Imaging');
    await press(byRole(page.root, 'button', 'Upload'));

    await waitFor(() => page.api.calls(`POST ${HISTORY}/documents`).length === 1);
    const body = page.api.last(`POST ${HISTORY}/documents`)?.data as FormData;
    expect(body.get('uploadFile')).toBe(file);
    expect(body.get('uploadCategory')).toBe('Imaging');
  });

  it('shows production columns, renames a document inline from its stem, opens it in a new tab, and deletes it', async () => {
    const opened = vi.spyOn(window, 'open').mockImplementation(() => null);
    const page = await loaded({
      [`PUT ${HISTORY}/documents/doc1`]: { data: { updated: true } },
      [`GET ${HISTORY}/documents/doc1/url`]: { data: { url: 'https://files.test/doc1' } },
      [`DELETE ${HISTORY}/documents/doc1`]: { data: { deleted: true } },
    });
    await press(byRole(page.root, 'tab', 'Documents'));
    expect(headers(page.root)).toEqual(['File name', 'Category', 'Type', 'Size', 'Date', '']);

    await press(byRole(page.root, 'button', 'Edit: blood-test.pdf'));
    const name = byLabel(page.root, /^File name/) as HTMLInputElement;
    expect(name.value).toBe('blood-test');
    expect(hasText(page.root, '.pdf')).toBe(true);
    await typeInto(name, 'cbc-october');
    await press(byRole(openRow(page.root), 'button', 'Save'));
    await waitFor(() => page.api.calls(`PUT ${HISTORY}/documents/doc1`).length === 1);
    expect(bodyOf(page.api.last(`PUT ${HISTORY}/documents/doc1`))).toEqual({ editFileName: 'cbc-october', editCategory: 'Lab result' });

    await waitFor(() => byLabel(page.root, /^File name/) === null, 'the row to close');
    await press(byRole(page.root, 'button', 'Download: blood-test.pdf'));
    await waitFor(() => opened.mock.calls.length === 1);
    expect(opened).toHaveBeenCalledWith('https://files.test/doc1', '_blank', 'noopener');
    opened.mockRestore();

    await press(byRole(page.root, 'button', 'Delete: blood-test.pdf'));
    expect(hasText(page.root, 'Delete blood-test.pdf? This cannot be undone.')).toBe(true);
    await press(byRole(page.root, 'button', 'Delete'));
    await waitFor(() => page.api.calls(`DELETE ${HISTORY}/documents/doc1`).length === 1);
  });

  it('explains an empty documents tab', async () => {
    const page = await loaded({ [`GET ${HISTORY}`]: history({ documents: [] }) });
    await press(byRole(page.root, 'tab', 'Documents'));

    expect(hasText(page.root, 'No documents uploaded yet.')).toBe(true);
    expect(hasText(page.root, 'Upload X-rays, referral letters, scan results, or any relevant files.')).toBe(true);
  });
});

describe('MedicalHistoryPage: unsaved changes', () => {
  it('asks before discarding an edited row, and keeps it on Keep editing', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'button', 'Add condition'));
    await typeInto(byLabel(page.root, /^Condition name/), 'Diabetes');
    await press(byRole(page.root, 'button', 'Cancel'));

    const warn = await waitFor(() => byRole(page.root, 'alertdialog'), 'the discard warning');
    expect(hasText(warn, 'Discard unsaved changes?')).toBe(true);
    await press(byRole(warn, 'button', 'Keep editing'));
    expect((byLabel(page.root, /^Condition name/) as HTMLInputElement).value).toBe('Diabetes');

    await press(byRole(page.root, 'button', 'Cancel'));
    await press(await waitFor(() => byRole(page.root, 'button', 'Discard'), 'the discard button'));
    await waitFor(() => byLabel(page.root, /^Condition name/) === null, 'the row to close');
    expect(page.api.calls(`POST ${HISTORY}/chronic`)).toHaveLength(0);
  });

  it('closes an untouched row without asking', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'button', 'Add condition'));
    await press(byRole(page.root, 'button', 'Cancel'));

    await waitFor(() => byLabel(page.root, /^Condition name/) === null, 'the row to close');
    expect(byRole(page.root, 'alertdialog')).toBeNull();
  });

  it('asks before a tab switch drops an edited row', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'button', 'Add condition'));
    await typeInto(byLabel(page.root, /^Condition name/), 'Diabetes');
    await press(byRole(page.root, 'tab', 'Allergies'));

    const warn = await waitFor(() => byRole(page.root, 'alertdialog'), 'the discard warning');
    await press(byRole(warn, 'button', 'Discard'));
    await waitFor(() => hasText(page.root, 'No allergies yet'), 'the allergies tab');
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
