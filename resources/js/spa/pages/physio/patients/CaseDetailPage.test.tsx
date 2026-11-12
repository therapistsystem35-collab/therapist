// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { invalid, reply } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseDetailPage } from './CaseDetailPage';

/*
 * Characterisation test (UI standardization, Phase 0) for the Physio case page: ids from the URL, the
 * header and tab rules for open and closed cases, and every write the page sends (the paths and payload
 * names are what matters). Reads answer inside `data`, as the Resources do. Modals are found by their title.
 * Case actions live in the Case info header menu (Radix opens on Enter).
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
  await waitFor(() => byRole(page.root, 'tablist', 'Case detail sections'), 'the case tabs');
  return page;
}

const dialogTitled = (page: Awaited<ReturnType<typeof open>>, title: string) => waitFor(() => byRole(page.root, 'dialog', title) ?? byRole(page.root, 'alertdialog', title), `the "${title}" dialog`);

async function caseMenu(page: Awaited<ReturnType<typeof open>>) {
  await key(byRole(page.root, 'button', 'More actions'), 'Enter');
  return waitFor(() => byRole(page.root, 'menu'), 'the case actions menu');
}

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

  it('sends no request without both ids, and says where to open a case', async () => {
    const page = await renderPage(<CaseDetailPage />, { path: '/physio-dashboard/patients/case?patient_id=p', routes: {} });

    expect(page.api.requests).toEqual([]);
    expect(hasText(page.root, 'Open a case from a patient profile.')).toBe(true);
  });

  it('shows the case section tabs including files, without the patient record strip', async () => {
    const page = await open();

    expect(byRole(page.root, 'navigation', 'Patient record sections')).toBeNull();
    expect(allByRole(page.root, 'tab').map((tab) => tab.textContent)).toEqual(['Main', 'Sessions2', 'Assessments', 'Files']);
  });

  it('opens the files tab from ?section=files and loads documents', async () => {
    const page = await open({}, `${URL}&section=files`, {
      'GET /physio/patients/:id/cases/:case/documents': {
        data: {
          patient_id: PID,
          case_id: CID,
          patient_name: 'Ali Haddad',
          title: 'Knee sprain',
          closed: false,
          documents: [],
        },
      },
    });

    expect(byRole(page.root, 'tab', 'Files')?.getAttribute('aria-selected')).toBe('true');
    await waitFor(() => hasText(page.root, 'No documents yet'));
  });

  it('opens upload from the Files tab Upload doc action', async () => {
    const page = await open({}, URL, {
      'GET /physio/patients/:id/cases/:case/documents': {
        data: {
          patient_id: PID,
          case_id: CID,
          patient_name: 'Ali Haddad',
          title: 'Knee sprain',
          closed: false,
          documents: [],
        },
      },
    });

    await press(byRole(page.root, 'tab', 'Files'));
    await waitFor(() => byRole(page.root, 'button', 'Upload doc'));
    expect(byRole(page.root, 'tablist', 'Case detail sections')?.textContent ?? '').not.toContain('Upload doc');
    await press(byRole(page.root, 'button', 'Upload doc'));
    await waitFor(() => hasText(page.root, 'Upload document'));
  });

  it('shows a busy skeleton while the case loads, and says when it is not found', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<CaseDetailPage />, { path: URL, routes: { [CASE]: () => new Promise((resolve) => { release = resolve; }) } as never });

    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    release({ data: casePayload() });
    await waitFor(() => byRole(page.root, 'tablist', 'Case detail sections'));
    page.unmount();

    const missing = await renderPage(<CaseDetailPage />, { path: URL, routes: { [CASE]: reply(404, {}) } });
    await waitFor(() => hasText(missing.root, 'Case not found'));
    expect(byRole(missing.root, 'button', 'Try again')).toBeNull();
  });

  it('shows a retryable error when the case fails to load', async () => {
    const page = await renderPage(<CaseDetailPage />, { path: URL, routes: { [CASE]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    page.api.on(CASE, { data: casePayload() });
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byRole(page.root, 'tablist', 'Case detail sections'));
  });
});

describe('physio case: open and closed', () => {
  it('lets an open case be edited, closed and deleted, but not reopened', async () => {
    const page = await open();

    expect(byRole(page.root, 'button', 'Add session')?.hasAttribute('disabled')).toBe(false);
    const menu = await caseMenu(page);
    expect(byRole(menu, 'menuitem', 'Edit case')).not.toBeNull();
    expect(byRole(menu, 'menuitem', 'Close case')).not.toBeNull();
    expect(byRole(menu, 'menuitem', 'Export case')).not.toBeNull();
    expect(byRole(menu, 'menuitem', 'Delete case')).not.toBeNull();
    expect(byRole(menu, 'menuitem', 'Reopen case')).toBeNull();
  });

  it('locks a closed case: no new session, close or delete, and the reopen action takes over', async () => {
    const page = await open({ closed: true, status: 'closed', status_label: 'Closed', end_date_label: 'May 20, 2026' });
    page.api.on('POST /physio/patients/:id/cases/:case/reopen', { data: { updated: true } });

    expect(byRole(page.root, 'button', 'Add session')?.hasAttribute('disabled')).toBe(true);
    const menu = await caseMenu(page);
    expect(byRole(menu, 'menuitem', 'Close case')).toBeNull();
    expect(byRole(menu, 'menuitem', 'Delete case')).toBeNull();
    expect(byRole(menu, 'menuitem', 'Edit case')).toBeNull();

    await press(byRole(menu, 'menuitem', 'Reopen case'));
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

  it('shows the brief sections as cards, and a failed brief as an alert', async () => {
    const page = await open({ brief_enabled: true, usage: { used: 1, limit: 5, remaining: 4, percent: 20, enabled: true } }, URL, {
      'GET /physio/patients/:id/cases/:case/brief': { data: { status: 'failed', failed_message: 'The brief could not be drafted.', can_generate: true, generate_label: 'Generate', generate_busy_label: 'Generating…', sections_en: [{ heading: 'Summary', body: 'Improving steadily.' }], at_limit: false, usage: casePayload().usage, history: [] } },
    });

    await press(byRole(page.root, 'button', 'Case brief'));
    const dialog = await dialogTitled(page, 'Case brief');
    await waitFor(() => hasText(dialog, 'Improving steadily.'));
    expect(byRole(dialog, 'heading', 'Summary')).not.toBeNull();
    expect(hasText(byRole(dialog, 'alert') ?? dialog, 'The brief could not be drafted.')).toBe(true);
    expect(hasText(dialog, '1 of 5')).toBe(true);
  });

  it('queues the case export for this case only', async () => {
    const page = await open({}, URL, { 'POST /physio-dashboard/exports/case-report': { status: 'queued' } });

    const menu = await caseMenu(page);
    await press(byRole(menu, 'menuitem', 'Export case'));

    await waitFor(() => page.api.last('POST /physio-dashboard/exports/case-report'));
    expect(page.api.last('POST /physio-dashboard/exports/case-report')?.data).toEqual({ patient_id: PID, case_id: CID, sections: ['cases'] });
  });
});

describe('physio case: case writes', () => {
  it('closes the case with an end date', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/close': { data: { updated: true } } });

    const menu = await caseMenu(page);
    await press(byRole(menu, 'menuitem', 'Close case'));
    const dialog = await dialogTitled(page, 'Close case');
    await press(byRole(dialog, 'button', 'Close case'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/close'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/close')?.url).toBe(`${BASE}/close`);
    expect(Object.keys(page.api.last('POST /physio/patients/:id/cases/:case/close')?.data as object)).toEqual(['closeCaseForm_end_date']);
  });

  it('deletes the case only once DELETE is typed exactly, and follows the redirect', async () => {
    const page = await open({}, URL, { 'DELETE /physio/patients/:id/cases/:case': { data: { deleted: true, redirect: '/physio-dashboard/patients' } } });

    const menu = await caseMenu(page);
    await press(byRole(menu, 'menuitem', 'Delete case'));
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

describe('physio case: the other case writes (pinned before the 7G redesign)', () => {
  const ok = { data: { updated: true } };

  it('edits the case info, sending severity as typed and every caseEdit_ field', async () => {
    const page = await open({}, URL, { 'PUT /physio/patients/:id/cases/:case/info': ok });

    const menu = await caseMenu(page);
    await press(byRole(menu, 'menuitem', 'Edit case'));
    const dialog = await dialogTitled(page, 'Case info');
    await typeInto(byLabel(dialog, /^Diagnosis/), 'Grade 3 sprain');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/info'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/info')?.url).toBe(`${BASE}/info`);
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/info')?.data).toMatchObject({ caseEdit_diagnose: 'Grade 3 sprain', caseEdit_severity: 'mild', caseEdit_status: 'active', caseEdit_body_area: 'Knee' });
  });

  it('edits the notes and the discharge summary in their own dialogs', async () => {
    const page = await open({}, URL, { 'PUT /physio/patients/:id/cases/:case/notes': ok, 'PUT /physio/patients/:id/cases/:case/discharge': ok });

    expect(hasText(page.root, 'No discharge summary')).toBe(true);
    await press(allByRole(page.root, 'button', 'Edit')[0]);
    const notes = await dialogTitled(page, 'Notes');
    expect((byLabel(notes, 'Notes') as HTMLTextAreaElement).value).toBe('Warm up first.');
    await typeInto(byRole(notes, 'textbox'), 'Warm up for ten minutes.');
    await press(byRole(notes, 'button', 'Save changes'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/notes'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/notes')?.data).toEqual({ caseFieldEdit_notes: 'Warm up for ten minutes.' });

    await waitFor(() => !byRole(page.root, 'dialog', 'Notes'), 'the notes dialog to close');
    await press(allByRole(page.root, 'button', 'Edit')[3]);
    const discharge = await dialogTitled(page, 'Discharge summary');
    await typeInto(byRole(discharge, 'textbox'), 'Back to sport.');
    await press(byRole(discharge, 'button', 'Save changes'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/discharge'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/discharge')?.data).toEqual({ caseFieldEdit_discharge_summary: 'Back to sport.' });
  });

  it('edits the referral (all eight fields go) and the activities', async () => {
    const page = await open({}, URL, { 'PUT /physio/patients/:id/cases/:case/referral': ok, 'PUT /physio/patients/:id/cases/:case/activities': ok });

    await press(allByRole(page.root, 'button', 'Edit')[1]);
    const referral = await dialogTitled(page, 'Referral');
    await typeInto(byLabel(referral, /^Referred by/), 'Dr. Saad');
    await press(byRole(referral, 'button', 'Save changes'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/referral'));
    const sent = page.api.last('PUT /physio/patients/:id/cases/:case/referral')?.data as Record<string, unknown>;
    expect(sent.caseReferralEdit_reffered_by).toBe('Dr. Saad');
    expect(Object.keys(sent)).toHaveLength(8);

    await waitFor(() => !byRole(page.root, 'dialog', 'Referral'), 'the referral dialog to close');
    await press(allByRole(page.root, 'button', 'Edit')[2]);
    const activities = await dialogTitled(page, 'Activities');
    await typeInto(byLabel(activities, /^Personal activities/), 'Climbs stairs slowly');
    await press(byRole(activities, 'button', 'Save changes'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/activities'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/activities')?.data).toMatchObject({ caseActivitiesEdit_activities_personal: 'Climbs stairs slowly' });
  });

  it('saves the pain map from its own button, and shows it read-only on a closed case', async () => {
    const point = { x: 0.5, y: 0.5, severity: 'mild' };
    const page = await open({ pain_points: [point] }, URL, { 'PUT /physio/patients/:id/cases/:case/pain-map': ok });

    await press(byRole(page.root, 'button', /^1 point/));
    const dialog = await dialogTitled(page, 'Pain Map');
    await press(byRole(dialog, 'button', 'Clear'));
    await press(byRole(dialog, 'button', 'Save pain map'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/pain-map'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/pain-map')?.data).toEqual({ points: [] });
    page.unmount();

    const closed = await open({ closed: true, status: 'closed', status_label: 'Closed', pain_points: [point] });
    await press(byRole(closed.root, 'button', /^1 point/));
    const readOnly = await dialogTitled(closed, 'Pain Map');
    expect(byRole(readOnly, 'button', 'Save pain map')).toBeNull();
    expect(byRole(readOnly, 'button', 'Clear')).toBeNull();
  });

  it('assigns a template to the case from the assessments tab', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/templates': ok });

    await press(byRole(page.root, 'tab', /Assessments/));
    await press(byRole(page.root, 'button', 'Assign template'));
    const dialog = await dialogTitled(page, 'Assign template');
    await choose(byLabel(dialog, /^Template/), 't1');
    await press(byRole(dialog, 'button', 'Assign'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/templates'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/templates')?.url).toBe(`${BASE}/templates`);
    expect(page.api.last('POST /physio/patients/:id/cases/:case/templates')?.data).toEqual({ template_id: 't1' });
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

  it('adds an exercise, assigns a session template and records a payment on the selected session', async () => {
    const page = await openSession();
    page.api.on('POST /physio/patients/:id/cases/:case/sessions/:session/templates', { data: { updated: true } });

    await press(byRole(page.root, 'button', 'Add'));
    const exercise = await dialogTitled(page, 'Add exercise');
    await waitFor(() => byLabel(exercise, /^Exercise/), 'the exercise list');
    await choose(byLabel(exercise, /^Exercise/), 'e1');
    await press(byRole(exercise, 'button', 'Add exercise'));
    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/sessions/:session/exercises'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/sessions/:session/exercises')?.url).toBe(`${BASE}/sessions/s1/exercises`);
    expect(page.api.last('POST /physio/patients/:id/cases/:case/sessions/:session/exercises')?.data).toEqual({ exerciseForm_exercise_id: 'e1' });

    await waitFor(() => !byRole(page.root, 'dialog', 'Add exercise'), 'the exercise dialog to close');
    await press(byRole(page.root, 'button', 'Assign'));
    const template = await dialogTitled(page, 'Assign template');
    await choose(byLabel(template, /^Template/), 't1');
    await press(byRole(template, 'button', 'Assign'));
    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/sessions/:session/templates'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/sessions/:session/templates')?.url).toBe(`${BASE}/sessions/s1/templates`);

    await waitFor(() => !byRole(page.root, 'dialog', 'Assign template'), 'the template dialog to close');
    await press(byRole(page.root, 'button', 'Record'));
    const payment = await dialogTitled(page, 'Record payment');
    await typeInto(byLabel(payment, /^Amount/), '30');
    await press(byRole(payment, 'button', 'Record payment'));
    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/sessions/:session/payment'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/sessions/:session/payment')?.data).toEqual({ paymentForm: { amount: '30', transactionDate: '2026-05-02' } });
  });

  it('opens the sessions tab straight from a ?session_id link', async () => {
    const page = await open({}, `${URL}&session_id=s1`);

    await waitFor(() => hasText(page.root, 'Ice and mobilisation'), 'the session from the link');
    expect(byRole(page.root, 'tab', /Sessions/)?.getAttribute('aria-selected')).toBe('true');
  });

  it('shows a busy placeholder while a picked session loads, and a retry when it fails', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await open({}, `${URL}&session_id=s1`, { 'GET /physio/patients/:id/cases/:case/sessions/:session': () => new Promise((resolve) => { release = resolve; }) });

    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    expect(hasText(page.root, 'Select a session')).toBe(false);
    release({ data: sessionPayload() });
    await waitFor(() => hasText(page.root, 'Ice and mobilisation'));
    page.unmount();

    const failed = await open({}, `${URL}&session_id=s1`, { 'GET /physio/patients/:id/cases/:case/sessions/:session': reply(500, {}) });
    await waitFor(() => byRole(failed.root, 'button', 'Try again'), 'the session retry');
    failed.api.on('GET /physio/patients/:id/cases/:case/sessions/:session', { data: sessionPayload() });
    await press(byRole(failed.root, 'button', 'Try again'));
    await waitFor(() => hasText(failed.root, 'Ice and mobilisation'));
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
