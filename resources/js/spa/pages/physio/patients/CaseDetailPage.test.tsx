// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { invalid, reply } from '@/test/api';
import { allByRole, byLabel, byRole, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseDetailPage } from './CaseDetailPage';

/*
 * Characterisation test (UI standardization, Phase 0) for the Physio case page: ids from the URL, the
 * header and tab rules for open and closed cases, and every write the page sends (the paths and payload
 * names are what matters). Reads answer inside `data`, as the Resources do. Modals are found by their title.
 */

const PID = 'pat/1';
const CID = 'case+1';
const BASE = `/physio/patients/${encodeURIComponent(PID)}/cases/${encodeURIComponent(CID)}`;
const URL = `/physio-dashboard/patients/case?patient_id=${encodeURIComponent(PID)}&case_id=${encodeURIComponent(CID)}`;
const CASE = 'GET /physio/patients/:id/cases/:case';

function casePayload(extra: Record<string, unknown> = {}) {
  return {
    patient_id: PID,
    case_id: CID,
    patient_name: 'Ali Haddad',
    title: 'Knee sprain',
    closed: false,
    status: 'active',
    status_label: 'Active',
    injury_type: 'Sprain',
    cause: 'Football',
    diagnose: 'Grade 2 sprain',
    severity: 'mild',
    severity_label: 'Mild',
    body_area: 'Knee',
    injury_date_label: 'May 1, 2026',
    end_date_label: null,
    notes: 'Warm up first.',
    discharge_summary: null,
    assessment_completed: true,
    body_areas: ['Knee', 'Shoulder'],
    referral: [],
    referral_form: { reffered_by: null, referred_date: null, note: null, pmh: null, family_history: null, general_health_status: null, referral_medication: null, diagnosis: null },
    activities: [],
    activities_form: { personal: null, work: null, leisure: null, devices: null },
    pain_points: [],
    sessions: [
      { id: 's1', date: '2026-05-02', date_label: 'May 2, 2026', duration: 45, pain_before: 6, pain_after: 3 },
      { id: 's2', date: '2026-05-09', date_label: 'May 9, 2026', duration: 30, pain_before: 4, pain_after: 2 },
    ],
    assessments: [],
    assignable_templates: [{ id: 't1', name: 'Knee exam' }],
    links: { profile: '/physio-dashboard/patients/profile?patient_id=p', documents: '/physio-dashboard/patients/case-documents?patient_id=p', patients: '/physio-dashboard/patients' },
    brief_enabled: false,
    usage: { used: 1, limit: 5, remaining: 4, percent: 20, enabled: false },
    ...extra,
  };
}

const sessionPayload = (extra: Record<string, unknown> = {}) => ({
  id: 's1',
  date: '2026-05-02',
  date_label: 'May 2, 2026',
  duration: 45,
  pain_before: 6,
  pain_after: 3,
  progression: null,
  notes: null,
  feedback: null,
  treatment: 'Ice and mobilisation',
  closed: false,
  exercises: [],
  exercises_without_dose: 0,
  templates: [],
  payment: { total: '$0', count: 0 },
  ...extra,
});

async function open(payload: Record<string, unknown> = {}, path = URL, routes: Record<string, unknown> = {}) {
  const page = await renderPage(<CaseDetailPage />, {
    path,
    routes: {
      [CASE]: { data: casePayload(payload) },
      'GET /physio/patients/:id/cases/:case/sessions/:session': { data: sessionPayload() },
      'GET /physio/case-suggestions': { data: { titles: [], injury_types: [], causes: [] } },
      ...routes,
    } as never,
  });
  await waitFor(() => byRole(page.root, 'heading', 'Knee sprain'), 'the case title');
  return page;
}

const dialogTitled = (page: Awaited<ReturnType<typeof open>>, title: string) => waitFor(() => byRole(page.root, 'dialog', title) ?? byRole(page.root, 'alertdialog', title), `the "${title}" dialog`);

describe('physio case: loading', () => {
  it('reads both ids from the URL and titles the page with the case and patient', async () => {
    const page = await open();

    expect(page.api.last(CASE)?.url).toBe(BASE);
    expect(page.meta().title).toBe('Knee sprain');
    expect(page.meta().breadcrumbs).toEqual([
      { url: '/physio-dashboard/patients', label: 'Patients' },
      { url: '/physio-dashboard/patients/profile?patient_id=p', label: 'Ali Haddad' },
      { url: null, label: 'Knee sprain' },
    ]);
  });

  it('sends no request without both ids', async () => {
    const page = await renderPage(<CaseDetailPage />, { path: '/physio-dashboard/patients/case?patient_id=p', routes: {} });

    expect(page.api.requests).toEqual([]);
  });

  it('shows a retryable error when the case fails to load', async () => {
    const page = await renderPage(<CaseDetailPage />, { path: URL, routes: { [CASE]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    page.api.on(CASE, { data: casePayload() });
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byRole(page.root, 'heading', 'Knee sprain'));
  });
});

describe('physio case: open and closed', () => {
  it('lets an open case be edited, closed and deleted, but not reopened', async () => {
    const page = await open();

    expect(byRole(page.root, 'button', 'Add session')?.hasAttribute('disabled')).toBe(false);
    expect(byRole(page.root, 'button', 'Close case')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Delete case')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Reopen case')).toBeNull();
  });

  it('locks a closed case: no new session, close or delete, and the reopen action takes over', async () => {
    const page = await open({ closed: true, status: 'closed', status_label: 'Closed', end_date_label: 'May 20, 2026' });
    page.api.on('POST /physio/patients/:id/cases/:case/reopen', { data: { updated: true } });

    expect(byRole(page.root, 'button', 'Add session')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Close case')).toBeNull();
    expect(byRole(page.root, 'button', 'Delete case')).toBeNull();

    await press(byRole(page.root, 'button', 'Reopen case'));
    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/reopen'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/reopen')?.url).toBe(`${BASE}/reopen`);
  });

  it('shows the case brief button only when the brief is enabled, and loads it on open', async () => {
    const off = await open();
    expect(byRole(off.root, 'button', 'Case brief')).toBeNull();
    off.unmount();

    const on = await open({ brief_enabled: true }, URL, {
      'GET /physio/patients/:id/cases/:case/brief': { data: { status: 'none', failed_message: '', can_generate: true, generate_label: 'Generate', generate_busy_label: 'Generating…', sections_en: [], at_limit: false, usage: casePayload().usage, history: [] } },
      'POST /physio/patients/:id/cases/:case/brief': { data: { status: 'pending' } },
    });
    expect(on.api.calls('GET /physio/patients/:id/cases/:case/brief')).toHaveLength(0);
    await press(byRole(on.root, 'button', 'Case brief'));
    await waitFor(() => on.api.last('GET /physio/patients/:id/cases/:case/brief'));
    expect(on.api.last('GET /physio/patients/:id/cases/:case/brief')?.url).toBe(`${BASE}/brief`);
  });

  it('queues the case export for this case only', async () => {
    const page = await open({}, URL, { 'POST /physio-dashboard/exports/case-report': { status: 'queued' } });

    await press(byRole(page.root, 'button', 'Export case'));

    await waitFor(() => page.api.last('POST /physio-dashboard/exports/case-report'));
    expect(page.api.last('POST /physio-dashboard/exports/case-report')?.data).toEqual({ patient_id: PID, case_id: CID, sections: ['cases'] });
  });
});

describe('physio case: case writes', () => {
  it('closes the case with an end date', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/close': { data: { updated: true } } });

    await press(byRole(page.root, 'button', 'Close case'));
    const dialog = await dialogTitled(page, 'Close case');
    await press(byRole(dialog, 'button', 'Close case'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/close'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/close')?.url).toBe(`${BASE}/close`);
    expect(Object.keys(page.api.last('POST /physio/patients/:id/cases/:case/close')?.data as object)).toEqual(['closeCaseForm_end_date']);
  });

  it('deletes the case only once DELETE is typed exactly, and follows the redirect', async () => {
    const page = await open({}, URL, { 'DELETE /physio/patients/:id/cases/:case': { data: { deleted: true, redirect: '/physio-dashboard/patients' } } });

    await press(byRole(page.root, 'button', 'Delete case'));
    const ask = await dialogTitled(page, 'Delete case?');
    const confirm = () => byRole(ask, 'button', 'Confirm') as HTMLButtonElement;
    expect(confirm().disabled).toBe(true);

    await typeInto(byLabel(ask, 'Type DELETE'), 'delete');
    expect(confirm().disabled).toBe(true);
    await typeInto(byLabel(ask, 'Type DELETE'), 'DELETE');
    await press(confirm());

    await waitFor(() => page.api.last('DELETE /physio/patients/:id/cases/:case'));
    expect(page.api.last('DELETE /physio/patients/:id/cases/:case')?.data).toEqual({ confirm: 'DELETE' });
    await waitFor(() => page.location().pathname === '/physio-dashboard/patients');
  });
});

describe('physio case: sessions', () => {
  it('adds a session with the form fields, then selects it in the URL and opens the sessions tab', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/sessions': { data: { id: 's9' } } });

    await press(byRole(page.root, 'button', 'Add session'));
    const dialog = await dialogTitled(page, 'Add session');
    await typeInto(byLabel(dialog, 'Duration (minutes)'), '50');
    await press(byRole(dialog, 'button', 'Save session'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/sessions'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/sessions')?.url).toBe(`${BASE}/sessions`);
    expect(page.api.last('POST /physio/patients/:id/cases/:case/sessions')?.data).toMatchObject({
      sessionForm_duration: 50,
      sessionForm_pain_before: 0,
      sessionForm_pain_after: 0,
      sessionForm_notes: '',
    });
    await waitFor(() => page.location().search.includes('session_id=s9'), 'session_id in the URL');
    await waitFor(() => byRole(page.root, 'tab', /Sessions/)?.getAttribute('aria-selected') === 'true' || null, 'the sessions tab');
  });

  it('keeps the modal open with the server messages when adding a session fails', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/sessions': invalid({ sessionForm_date: ['The date is required.'] }) });

    await press(byRole(page.root, 'button', 'Add session'));
    const dialog = await dialogTitled(page, 'Add session');
    await press(byRole(dialog, 'button', 'Save session'));

    await waitFor(() => hasText(dialog, 'The date is required.'));
    expect(byRole(page.root, 'dialog', 'Add session')).not.toBeNull();
  });

  async function openSession() {
    const page = await open({}, `${URL}&session_id=s1`, {
      'PUT /physio/patients/:id/cases/:case/sessions/:session/treatment': { data: { updated: true } },
      'POST /physio/patients/:id/cases/:case/sessions/:session/payment': { data: { recorded: true } },
      'DELETE /physio/patients/:id/cases/:case/sessions/:session': { data: { deleted: true } },
      'GET /physio/exercises': { data: [{ id: 'e1', name: 'Wall squat' }] },
      'POST /physio/patients/:id/cases/:case/sessions/:session/exercises': { data: { id: 'x1' } },
    });
    await press(byRole(page.root, 'tab', /Sessions/));
    await waitFor(() => hasText(page.root, 'Ice and mobilisation'), 'the session details');
    return page;
  }

  it('loads the selected session from the URL, and a click on its card toggles the selection', async () => {
    const page = await openSession();
    expect(page.api.last('GET /physio/patients/:id/cases/:case/sessions/:session')?.url).toBe(`${BASE}/sessions/s1`);

    await press(byRole(page.root, 'button', /May 9, 2026/));
    expect(page.location().search).toContain('session_id=s2');

    await press(byRole(page.root, 'button', /May 9, 2026/));
    expect(page.location().search).not.toContain('session_id');
  });

  it('saves the treatment notes for the session', async () => {
    const page = await openSession();

    await press(allByRole(page.root, 'button', 'Edit')[0]);
    const dialog = await dialogTitled(page, 'Treatment');
    expect((byRole(dialog, 'textbox') as HTMLTextAreaElement).value).toBe('Ice and mobilisation');
    await typeInto(byRole(dialog, 'textbox'), 'Ice, mobilisation, taping');
    await press(byRole(dialog, 'button', 'Save treatment'));

    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/sessions/:session/treatment'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/sessions/:session/treatment')?.data).toEqual({ sessionTreatmentDraft: 'Ice, mobilisation, taping' });
  });

  it('deletes a session only after DELETE is typed, sending the confirmation word', async () => {
    const page = await openSession();

    await press(byRole(page.root, 'button', 'Delete session'));
    const ask = await dialogTitled(page, 'Delete session?');
    await typeInto(byLabel(ask, 'Type DELETE'), 'DELETE');
    await press(byRole(ask, 'button', 'Confirm'));

    await waitFor(() => page.api.last('DELETE /physio/patients/:id/cases/:case/sessions/:session'));
    expect(page.api.last('DELETE /physio/patients/:id/cases/:case/sessions/:session')?.url).toBe(`${BASE}/sessions/s1`);
    expect(page.api.last('DELETE /physio/patients/:id/cases/:case/sessions/:session')?.data).toEqual({ confirm: 'DELETE' });
  });

  it('hides every session edit on a closed case', async () => {
    const page = await open({ closed: true, status: 'closed', status_label: 'Closed' }, `${URL}&session_id=s1`, { 'GET /physio/patients/:id/cases/:case/sessions/:session': { data: sessionPayload({ closed: true }) } });
    await press(byRole(page.root, 'tab', /Sessions/));
    await waitFor(() => hasText(page.root, 'Ice and mobilisation'));

    expect(byRole(page.root, 'button', 'Delete session')).toBeNull();
    expect(byRole(page.root, 'button', 'Edit')).toBeNull();
    expect(byRole(page.root, 'button', 'Add')).toBeNull();
  });
});
