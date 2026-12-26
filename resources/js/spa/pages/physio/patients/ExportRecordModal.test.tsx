// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply } from '@/test/api';
import { allByRole, byRole, hasText, key, nameOf, press, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PatientProfilePage } from './PatientProfilePage';

/*
 * The "Export patient record" modal on the physio patient profile (⋮ → Export record), as the Filament
 * export-modal partial: scope cards, the section checklist (its setScope rules), Export PDF, closing once queued.
 */

const PID = 'enc/pat 1';
const URL = `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(PID)}`;
const EXPORT = 'POST /physio-dashboard/exports/patient-record';
const ALL = ['personal_info', 'referral', 'medications', 'medical_history', 'surgical_history', 'rehabilitation', 'cases', 'notes'];
const ALL_LABELS = [
  'Personal information',
  'Referral, diagnosis & health background',
  'Medications',
  'Medical history',
  'Surgical history',
  'Previous rehabilitation',
  'Cases, sessions, examinations & documents',
  'Clinical notes & assessment forms',
];

function profile() {
  return {
    patient_id: PID, name: 'Ali Haddad', initials: 'AH', file_no: 'P-0015', reminders_enabled: true, reminders_locked_by: null, can_remove: true,
    activation: { can_send: false, can_resend: false, phone: null }, age: '34', age_years: 34, gender_key: 'male', date_of_birth: null,
    health_profile_count: 0, gender: 'Male', phone: null, phone_display: null, email: null, active_cases: 0, total_cases: 0, next_appointment: null,
    links: { appointments: '/physio-dashboard/patients/appointments?patient_id=p', patients: '/physio-dashboard/patients' }, cases: [], body_areas: [],
  };
}

type Page = Awaited<ReturnType<typeof renderPage>>;

async function render(answer: unknown = { status: 'queued', title: 'Patient record PDF queued' }) {
  const page = await renderPage(<PatientProfilePage />, {
    path: URL,
    routes: { 'GET /physio/patients/:id/profile': { data: profile() }, 'GET /physio/cases/suggestions': { titles: [], injury_types: [], causes: [] }, [EXPORT]: answer } as never,
  });
  await waitFor(() => hasText(page.root, 'Ali Haddad'));
  return page;
}

async function openModal(page: Page) {
  await key(byRole(page.root, 'button', 'More actions'), 'Enter');
  await press(await waitFor(() => byRole(page.root, 'menuitem', 'Export record'), 'the Export record item'));
  return waitFor(() => byRole(page.root, 'dialog', 'Export patient record'), 'the export modal');
}

async function openExport(answer?: unknown) {
  const page = await render(answer);
  return { page, dialog: await openModal(page) };
}

const boxes = (dialog: HTMLElement) => allByRole(dialog, 'checkbox');
const labels = (dialog: HTMLElement) => boxes(dialog).map(nameOf);
const ticked = (dialog: HTMLElement) => boxes(dialog).map((box) => box.getAttribute('aria-checked') === 'true');
const box = (dialog: HTMLElement, label: string) => byRole(dialog, 'checkbox', label);

describe('physio patient profile: export record modal', () => {
  it('opens on the full record: production title, subtitle, description, cards and every section checked', async () => {
    const { dialog } = await openExport();

    expect(hasText(dialog, 'Ali Haddad · File No P-0015')).toBe(true);
    expect(hasText(dialog, 'Full record includes every section. Cases only exports sessions and clinical notes — uncheck anything you want omitted.')).toBe(true);
    expect(byRole(dialog, 'radiogroup', 'Export scope')).not.toBeNull();
    const full = byRole(dialog, 'radio', 'Full record');
    const cases = byRole(dialog, 'radio', 'Cases only');
    expect(full?.getAttribute('aria-checked')).toBe('true');
    expect(cases?.getAttribute('aria-checked')).toBe('false');
    expect(document.getElementById(full?.getAttribute('aria-describedby') ?? '')?.textContent).toBe('All sections & history');
    expect(document.getElementById(cases?.getAttribute('aria-describedby') ?? '')?.textContent).toBe('Sessions & notes');
    expect(labels(dialog)).toEqual(ALL_LABELS);
    expect(ticked(dialog)).toEqual(ALL_LABELS.map(() => true));
    expect(byRole(dialog, 'button', 'Cancel')).not.toBeNull();
    expect(byRole(dialog, 'button', 'Export PDF')).not.toBeNull();
  });

  it('sends every section for the full record and closes once queued', async () => {
    const { page, dialog } = await openExport();

    await press(byRole(dialog, 'button', 'Export PDF'));

    await waitFor(() => page.api.last(EXPORT));
    expect(page.api.last(EXPORT)?.data).toEqual({ patient_id: PID, sections: ALL });
    await waitForGone(() => byRole(page.root, 'dialog', 'Export patient record'), 'the export modal');
  });

  it('cases only shows and sends just cases and notes', async () => {
    const { page, dialog } = await openExport();

    await press(byRole(dialog, 'radio', 'Cases only'));
    expect(byRole(dialog, 'radio', 'Cases only')?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(dialog, 'radio', 'Full record')?.getAttribute('aria-checked')).toBe('false');
    expect(labels(dialog)).toEqual(['Cases, sessions, examinations & documents', 'Clinical notes & assessment forms']);
    expect(ticked(dialog)).toEqual([true, true]);
    await press(byRole(dialog, 'button', 'Export PDF'));

    await waitFor(() => page.api.last(EXPORT));
    expect(page.api.last(EXPORT)?.data).toEqual({ patient_id: PID, sections: ['cases', 'notes'] });
  });

  it('sends only the boxes left checked, in production order', async () => {
    const { page, dialog } = await openExport();

    await press(box(dialog, 'Medications'));
    await press(box(dialog, 'Clinical notes & assessment forms'));
    expect(box(dialog, 'Medications')?.getAttribute('aria-checked')).toBe('false');
    await press(byRole(dialog, 'button', 'Export PDF'));

    await waitFor(() => page.api.last(EXPORT));
    expect(page.api.last(EXPORT)?.data).toEqual({ patient_id: PID, sections: ['personal_info', 'referral', 'medical_history', 'surgical_history', 'rehabilitation', 'cases'] });
  });

  it('lets every box go unchecked, as production does (no minimum)', async () => {
    const { page, dialog } = await openExport();

    await press(byRole(dialog, 'radio', 'Cases only'));
    await press(box(dialog, 'Cases, sessions, examinations & documents'));
    await press(box(dialog, 'Clinical notes & assessment forms'));
    expect(byRole(dialog, 'button', 'Export PDF')?.hasAttribute('disabled')).toBe(false);
    await press(byRole(dialog, 'button', 'Export PDF'));

    await waitFor(() => page.api.last(EXPORT));
    expect(page.api.last(EXPORT)?.data).toEqual({ patient_id: PID, sections: [] });
  });

  it('switching scope re-checks the boxes: full checks all, cases only re-checks cases and notes', async () => {
    const { dialog } = await openExport();

    await press(box(dialog, 'Medications'));
    await press(box(dialog, 'Cases, sessions, examinations & documents'));
    await press(byRole(dialog, 'radio', 'Cases only'));
    expect(ticked(dialog)).toEqual([true, true]);
    await press(box(dialog, 'Clinical notes & assessment forms'));
    await press(byRole(dialog, 'radio', 'Full record'));
    expect(labels(dialog)).toEqual(ALL_LABELS);
    expect(ticked(dialog)).toEqual(ALL_LABELS.map(() => true));
  });

  it('every open starts again on the full record with every box checked', async () => {
    const page = await render();
    let dialog = await openModal(page);

    await press(byRole(dialog, 'radio', 'Cases only'));
    await press(box(dialog, 'Clinical notes & assessment forms'));
    await press(byRole(dialog, 'button', 'Cancel'));
    await waitForGone(() => byRole(page.root, 'dialog', 'Export patient record'), 'the export modal');

    dialog = await openModal(page);
    expect(byRole(dialog, 'radio', 'Full record')?.getAttribute('aria-checked')).toBe('true');
    expect(ticked(dialog)).toEqual(ALL_LABELS.map(() => true));
  });

  it('shows "Exporting PDF…" while the request runs', async () => {
    let finish: (value: unknown) => void = () => {};
    const { page, dialog } = await openExport(() => new Promise((resolve) => { finish = resolve; }));

    await press(byRole(dialog, 'button', 'Export PDF'));

    await waitFor(() => byRole(dialog, 'button', 'Exporting PDF…'), 'the busy label');
    expect(byRole(dialog, 'button', 'Cancel')?.hasAttribute('disabled')).toBe(true);
    finish({ status: 'queued', title: 'Patient record PDF queued' });
    await waitForGone(() => byRole(page.root, 'dialog', 'Export patient record'), 'the export modal');
  });

  it('stays open when the export fails', async () => {
    const { page, dialog } = await openExport(reply(500, { message: 'Down' }));

    await press(byRole(dialog, 'button', 'Export PDF'));

    await waitFor(() => page.api.last(EXPORT));
    await waitFor(() => byRole(dialog, 'button', 'Export PDF') && !byRole(dialog, 'button', 'Export PDF')?.hasAttribute('disabled'), 'the idle submit button');
    expect(byRole(page.root, 'dialog', 'Export patient record')).not.toBeNull();
  });
});
