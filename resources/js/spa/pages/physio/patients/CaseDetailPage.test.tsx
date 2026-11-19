// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { invalid, reply } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseDetailPage } from './CaseDetailPage';

/*
 * The Physio case page as Filament draws it: one long page (no tabs). The header and its gear menu for open and
 * closed cases, the info card, Referral & Assessment (collapsed by default), the sessions carousel with the pain
 * chart, every modal and the writes they send. The session panel is Agent-5 territory: it is mocked here and only
 * its props are asserted. Reads answer inside `data`, as the Resources do. Modals are found by their title.
 */

const panel = vi.hoisted(() => ({ props: [] as Array<Record<string, unknown>>, dirty: false }));

vi.mock('@/pages/physio/patients/case/session/CaseSessionPanel', async () => {
  const { useCaseUnsaved: report } = await import('./case/caseUnsaved');
  return {
    CaseSessionPanel: (props: Record<string, unknown>) => {
      panel.props.push(props);
      report('session-treatment', panel.dirty);
      return <div role="region" aria-label="Session panel">{`panel ${String(props.sessionId)}`}</div>;
    },
  };
});

const PID = 'pat/1';
const CID = 'case+1';
const BASE = `/physio/patients/${encodeURIComponent(PID)}/cases/${encodeURIComponent(CID)}`;
const URL = `/physio-dashboard/patients/case?patient_id=${encodeURIComponent(PID)}&case_id=${encodeURIComponent(CID)}`;
const CASE = 'GET /physio/patients/:id/cases/:case';
const ok = { data: { updated: true } };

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
    injury_date: '2026-05-01',
    injury_date_label: 'May 1, 2026',
    end_date: null,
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
    pain_progression: { hasChart: false, points: [], totalSessions: 2, sessionsWithPainData: 2 },
    sessions: [
      { id: 's1', date: '2026-05-02', date_label: 'May 2, 2026', duration: 45, pain_before: 6, pain_after: 3, case_ordinal: 1 },
      { id: 's2', date: '2026-05-09', date_label: 'May 9, 2026', duration: 30, pain_before: 4, pain_after: 2, case_ordinal: 2 },
    ],
    assessments: [],
    assignable_templates: [{ id: 't1', name: 'Knee exam' }],
    links: { profile: '/physio-dashboard/patients/profile?patient_id=p', documents: '/physio-dashboard/patients/case-documents?patient_id=p', patients: '/physio-dashboard/patients' },
    brief_enabled: false,
    usage: { used: 1, limit: 5, remaining: 4, percent: 20, enabled: false },
    ...extra,
  };
}

const REFERRAL = [
  { label: 'Referred by Dr.', value: 'Dr. Saad' },
  { label: 'Date of referral', value: 'Apr 20, 2026' },
  { label: 'Chief Complaint', value: 'Knee gave way' },
  { label: 'Referral Diagnosis', value: 'Suspected ACL tear' },
];

const ASSESSMENTS = [
  { id: 'a1', name: 'Knee exam', filled: false, assigned_at_label: 'May 1, 2026', filled_at_label: null },
  { id: 'a2', name: 'Pain scale', filled: true, assigned_at_label: 'May 1, 2026', filled_at_label: 'May 3, 2026' },
];

async function open(payload: Record<string, unknown> = {}, path = URL, routes: Record<string, unknown> = {}) {
  const page = await renderPage(<CaseDetailPage />, {
    path,
    routes: {
      [CASE]: { data: casePayload(payload) },
      'GET /physio/case-suggestions': { data: { titles: [], injury_types: [], causes: [] } },
      ...routes,
    } as never,
  });
  await waitFor(() => byRole(page.root, 'heading', payload.title ? String(payload.title) : 'Knee sprain'), 'the case page');
  return page;
}

type Page = Awaited<ReturnType<typeof open>>;

const dialogTitled = (page: Page, title: string) => waitFor(() => byRole(page.root, 'dialog', title) ?? byRole(page.root, 'alertdialog', title), `the "${title}" dialog`);

async function gear(page: Page) {
  await key(byRole(page.root, 'button', 'Case actions'), 'Enter');
  return waitFor(() => byRole(page.root, 'menu'), 'the case actions menu');
}

async function expandReferral(page: Page) {
  await press(byRole(page.root, 'button', /Referral & Assessment/));
  await waitFor(() => hasText(page.root, 'Reason for Referral'), 'the referral blocks');
}

beforeEach(() => {
  window.localStorage.clear();
  panel.props = [];
  panel.dirty = false;
});

describe('physio case: loading', () => {
  it('reads both ids from the URL and titles the page with the case; the trail is drawn in the page', async () => {
    const page = await open();

    expect(page.api.last(CASE)?.url).toBe(BASE);
    expect(page.meta().title).toBe('Knee sprain');
    const trail = byRole(page.root, 'navigation', 'breadcrumb');
    expect(trail?.textContent).toContain('Patients');
    expect(trail?.textContent).toContain('Ali Haddad');
    expect(trail?.textContent).toContain('Knee sprain');
    expect(byRole(page.root, 'heading', 'Knee sprain')?.tagName).toBe('H1');
  });

  it('sends no request without both ids, and says where to open a case', async () => {
    const page = await renderPage(<CaseDetailPage />, { path: '/physio-dashboard/patients/case?patient_id=p', routes: {} });

    expect(page.api.requests).toEqual([]);
    expect(hasText(page.root, 'Open a case from a patient profile.')).toBe(true);
  });

  it('is one page: no section tabs, the phone anchor nav and the record strip instead', async () => {
    const page = await open();

    expect(allByRole(page.root, 'tab', /^(Main|Assessments|Files)$/)).toEqual([]);
    const anchors = byRole(page.root, 'navigation', 'Case sections');
    expect(allByRole(anchors as HTMLElement, 'link').map((link) => link.textContent)).toEqual(['Overview', 'Sessions']);
    expect(allByRole(anchors as HTMLElement, 'button').map((button) => button.textContent)).toEqual(['Templates', 'Files']);
    expect(byRole(page.root, 'navigation', 'Patient record sections')?.textContent).toContain('Visits');
  });

  it('shows a busy skeleton while the case loads, and says when it is not found', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<CaseDetailPage />, { path: URL, routes: { [CASE]: () => new Promise((resolve) => { release = resolve; }) } as never });

    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    release({ data: casePayload() });
    await waitFor(() => byRole(page.root, 'heading', 'Knee sprain'));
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
    await waitFor(() => byRole(page.root, 'heading', 'Knee sprain'));
  });
});

describe('physio case: header and the gear menu', () => {
  it('lets an open case add a session, upload and be edited, closed and deleted, but not reopened', async () => {
    const page = await open();

    expect(byRole(page.root, 'button', 'Add session')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Upload doc')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Case brief')).toBeNull();
    expect(hasText(page.root, 'This case is closed.')).toBe(false);
    const menu = await gear(page);
    expect(allByRole(menu, 'menuitem').map((item) => item.textContent)).toEqual(['Templates', 'Documents', 'Page layout', 'Edit Case', 'Export case', 'Close Case', 'Delete Case']);
    expect(byRole(menu, 'menuitem', 'Documents')?.getAttribute('href')).toBe('/physio-dashboard/patients/case-documents?patient_id=p');
  });

  it('locks a closed case: the notice, no add or upload, and Reopen Case takes over', async () => {
    const page = await open({ closed: true, status: 'closed', status_label: 'Closed', end_date: '2026-05-20', end_date_label: 'May 20, 2026' });
    page.api.on('POST /physio/patients/:id/cases/:case/reopen', ok);

    expect(hasText(byRole(page.root, 'status') as HTMLElement, 'This case is closed. Data is read-only. Use Reopen Case to make changes.')).toBe(true);
    expect(byRole(page.root, 'button', 'Add session')).toBeNull();
    expect(byRole(page.root, 'button', 'Upload doc')).toBeNull();
    const menu = await gear(page);
    expect(allByRole(menu, 'menuitem').map((item) => item.textContent)).toEqual(['Templates', 'Documents', 'Page layout', 'Export case', 'Reopen Case']);

    await press(byRole(menu, 'menuitem', 'Reopen Case'));
    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/reopen'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/reopen')?.url).toBe(`${BASE}/reopen`);
  });

  it('shows the case brief button only when the brief is enabled, and loads it on open', async () => {
    const off = await open();
    expect(byRole(off.root, 'button', 'Case brief')).toBeNull();
    off.unmount();

    const on = await open({ brief_enabled: true }, URL, {
      'GET /physio/patients/:id/cases/:case/brief': { data: { status: 'none', failed_message: '', can_generate: true, generate_label: 'Generate', generate_busy_label: 'Generating…', sections_en: [], at_limit: false, usage: casePayload().usage, history: [] } },
    });
    expect(on.api.calls('GET /physio/patients/:id/cases/:case/brief')).toHaveLength(0);
    await press(byRole(on.root, 'button', 'Case brief'));
    await waitFor(() => on.api.last('GET /physio/patients/:id/cases/:case/brief'));
    expect(on.api.last('GET /physio/patients/:id/cases/:case/brief')?.url).toBe(`${BASE}/brief`);
  });

  it('keeps the case brief on a closed case', async () => {
    const page = await open({ closed: true, status: 'closed', brief_enabled: true });

    expect(byRole(page.root, 'button', 'Case brief')).not.toBeNull();
  });

  it('queues the case export for this case only', async () => {
    const page = await open({}, URL, { 'POST /physio-dashboard/exports/case-report': { status: 'queued' } });

    await press(byRole(await gear(page), 'menuitem', 'Export case'));

    await waitFor(() => page.api.last('POST /physio-dashboard/exports/case-report'));
    expect(page.api.last('POST /physio-dashboard/exports/case-report')?.data).toEqual({ patient_id: PID, case_id: CID, sections: ['cases'] });
  });

  it('opens the Page layout modal from the menu', async () => {
    const page = await open();

    await press(byRole(await gear(page), 'menuitem', 'Page layout'));
    const dialog = await dialogTitled(page, 'Page layout');
    expect(allByRole(dialog, 'switch')).toHaveLength(5);
  });
});

describe('physio case: info card', () => {
  it('shows every fact, the diagnosis, the timeline and the notes cells', async () => {
    const page = await open();
    const info = byRole(page.root, 'region', 'Case info') as HTMLElement;

    for (const text of ['Case type', 'Sprain', 'Cause', 'Football', 'Diagnosis', 'Grade 2 sprain', 'Status', 'Active', 'Severity', 'Mild', 'Body area', 'Knee', 'Timeline', 'May 01, 2026', 'Ongoing', 'Notes', 'Warm up first.', 'Discharge summary', 'Pain map', 'Not yet assessed']) {
      expect(hasText(info, text), text).toBe(true);
    }
    expect(hasText(info, 'No diagnosis yet')).toBe(false);
  });

  it('writes "—" for empty facts, "No diagnosis yet" with the hint, "No notes", and a closed timeline as start → end', async () => {
    const page = await open({ injury_type: null, cause: null, diagnose: null, severity: null, severity_label: null, body_area: null, notes: null, assessment_completed: false, end_date: '2026-05-20', end_date_label: 'May 20, 2026' });
    const info = byRole(page.root, 'region', 'Case info') as HTMLElement;

    expect(hasText(info, 'No diagnosis yet')).toBe(true);
    expect(hasText(info, 'Assign and fill a physical examination template first, then write the diagnosis here.')).toBe(true);
    expect(hasText(info, 'No notes')).toBe(true);
    expect(hasText(info, 'May 01, 2026 → May 20, 2026')).toBe(true);
    expect(hasText(info, 'Ongoing')).toBe(false);
    expect((info.textContent ?? '').match(/—/g)?.length).toBeGreaterThanOrEqual(5);
  });

  it('hides the diagnosis hint once a physical examination is complete', async () => {
    const page = await open({ diagnose: null });

    expect(hasText(page.root, 'No diagnosis yet')).toBe(true);
    expect(hasText(page.root, 'Assign and fill a physical examination template first')).toBe(false);
  });

  it('opens the full notes and discharge text from the eye buttons', async () => {
    const page = await open({ notes: 'Warm up first.\nThen stretch.' });

    await press(byRole(page.root, 'button', 'View full notes'));
    const dialog = await dialogTitled(page, 'Notes');
    expect(dialog.textContent).toContain('Then stretch.');
    await press(byRole(dialog, 'button', 'Close'));
    await waitFor(() => !byRole(page.root, 'dialog', 'Notes'));

    await press(byRole(page.root, 'button', 'View full discharge summary'));
    expect(hasText(await dialogTitled(page, 'Discharge summary'), '—')).toBe(true);
  });

  it('shows the edit buttons only while the case is open', async () => {
    const open_ = await open();
    expect(byRole(open_.root, 'button', 'Edit notes')).not.toBeNull();
    expect(byRole(open_.root, 'button', 'Edit discharge summary')).not.toBeNull();
    open_.unmount();

    const closed = await open({ closed: true, status: 'closed' });
    expect(byRole(closed.root, 'button', 'Edit notes')).toBeNull();
    expect(byRole(closed.root, 'button', 'Edit discharge summary')).toBeNull();
    expect(byRole(closed.root, 'button', 'View full notes')).not.toBeNull();
  });

  it('saves the pain map from its modal, and shows it read-only on a closed case', async () => {
    const point = { x: 0.5, y: 0.5, severity: 'mild' };
    const page = await open({ pain_points: [point] }, URL, { 'PUT /physio/patients/:id/cases/:case/pain-map': ok });

    expect(hasText(page.root, 'Pain map')).toBe(true);
    await press(byRole(page.root, 'button', 'View pain map'));
    const dialog = await dialogTitled(page, 'Pain Map');
    expect(hasText(dialog, '1 point marked')).toBe(true);
    await press(byRole(dialog, 'button', 'Clear all'));
    await press(byRole(dialog, 'button', 'Save'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/pain-map'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/pain-map')?.data).toEqual({ points: [] });
    page.unmount();

    const closed = await open({ closed: true, status: 'closed', pain_points: [point] });
    await press(byRole(closed.root, 'button', 'View pain map'));
    const readOnly = await dialogTitled(closed, 'Pain Map');
    expect(byRole(readOnly, 'button', 'Save')).toBeNull();
    expect(byRole(readOnly, 'button', 'Clear all')).toBeNull();
    expect(byRole(readOnly, 'button', 'Close')).not.toBeNull();
  });
});

describe('physio case: referral and assessment', () => {
  it('is collapsed by default and opens on a click', async () => {
    const page = await open({ referral: REFERRAL });

    expect(byRole(page.root, 'button', /Referral & Assessment/)?.getAttribute('aria-expanded')).toBe('false');
    expect(hasText(page.root, 'Tap to expand')).toBe(true);
    expect(hasText(page.root, 'Reason for Referral')).toBe(false);

    await expandReferral(page);
    expect(byRole(page.root, 'button', /Referral & Assessment/)?.getAttribute('aria-expanded')).toBe('true');
  });

  it('shows only the filled referral fields, in Filament order, with the date in the page language', async () => {
    const page = await open({ referral: REFERRAL, activities: [{ label: 'Personal Activities', value: 'Stairs' }, { label: 'Leisure Activities', value: null }] });
    await expandReferral(page);
    const text = page.root.textContent ?? '';

    const order = ['Referred by Dr.', 'Date of referral', 'Chief Complaint', 'Referral Diagnosis'].map((label) => text.indexOf(label));
    expect(order.every((position) => position >= 0)).toBe(true);
    expect([...order].sort((a, b) => a - b)).toEqual(order);
    expect(hasText(page.root, 'Past Medical History')).toBe(false);
    expect(hasText(page.root, 'Dr. Saad')).toBe(true);
    expect(hasText(page.root, 'Personal Activities')).toBe(true);
    expect(hasText(page.root, 'Leisure Activities')).toBe(false);
  });

  it('says what is empty', async () => {
    const page = await open();
    await expandReferral(page);

    expect(hasText(page.root, 'No referral details')).toBe(true);
    expect(hasText(page.root, 'No activities details')).toBe(true);
    expect(hasText(page.root, 'No templates assigned yet.')).toBe(true);
  });

  it('is forced open by ?action=assign, which also opens the assign dialog, then drops the parameter', async () => {
    const page = await renderPage(<CaseDetailPage />, { path: `${URL}&action=assign`, routes: { [CASE]: { data: casePayload() } } as never });

    await dialogTitled(page, 'Assign template');
    expect(page.root.querySelector('[aria-controls][aria-expanded="true"]')?.textContent).toContain('Referral & Assessment');
    expect(page.location().search).not.toContain('action');
  });

  it('opens the card from the Templates menu item', async () => {
    const page = await open();

    await press(byRole(await gear(page), 'menuitem', 'Templates'));
    await waitFor(() => byRole(page.root, 'button', /Referral & Assessment/)?.getAttribute('aria-expanded') === 'true' || null, 'the card open');
  });

  it('edits the referral (all eight fields go) and the activities', async () => {
    const page = await open({ referral: REFERRAL }, URL, { 'PUT /physio/patients/:id/cases/:case/referral': ok, 'PUT /physio/patients/:id/cases/:case/activities': ok });
    await expandReferral(page);

    await press(byRole(page.root, 'button', 'Edit referral'));
    const referral = await dialogTitled(page, 'Edit Referral');
    expect(hasText(referral, 'Referral and reason for referral apply to this case only.')).toBe(true);
    await typeInto(byLabel(referral, /^Referred by Dr\./), 'Dr. Saad');
    await press(byRole(referral, 'button', 'Save changes'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/referral'));
    const sent = page.api.last('PUT /physio/patients/:id/cases/:case/referral')?.data as Record<string, unknown>;
    expect(sent.caseReferralEdit_reffered_by).toBe('Dr. Saad');
    expect(Object.keys(sent)).toHaveLength(8);

    await waitFor(() => !byRole(page.root, 'dialog', 'Edit Referral'), 'the referral dialog to close');
    await press(byRole(page.root, 'button', 'Edit activities'));
    const activities = await dialogTitled(page, 'Edit Activities');
    await typeInto(byLabel(activities, /^Personal Activities/), 'Climbs stairs slowly');
    await press(byRole(activities, 'button', 'Save changes'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/activities'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/activities')?.data).toMatchObject({ caseActivitiesEdit_activities_personal: 'Climbs stairs slowly' });
  });

  it('previews the referral as text', async () => {
    const page = await open({ referral: REFERRAL });
    await expandReferral(page);

    await press(byRole(page.root, 'button', 'View full referral'));
    const dialog = await dialogTitled(page, 'Reason for Referral');
    expect(dialog.textContent).toContain('Referred by Dr.: Dr. Saad');
    expect(dialog.textContent).toContain('Chief Complaint:');
  });

  it('lists the assigned templates with their badges and actions: Fill for unfilled, View and Delete for filled', async () => {
    const page = await open({ assessments: ASSESSMENTS });
    await expandReferral(page);

    expect(hasText(page.root, 'Knee exam')).toBe(true);
    expect(hasText(page.root, 'Not yet filled')).toBe(true);
    expect(hasText(page.root, 'Filled')).toBe(true);
    expect(hasText(page.root, 'Last filled May 3, 2026')).toBe(true);
    expect(allByRole(page.root, 'button', 'Fill')).toHaveLength(1);
    expect(allByRole(page.root, 'button', 'View')).toHaveLength(1);
    expect(allByRole(page.root, 'button', 'Delete')).toHaveLength(1);
  });

  it('offers no template actions but View on a closed case', async () => {
    const page = await open({ closed: true, status: 'closed', assessments: ASSESSMENTS });
    await expandReferral(page);

    expect(byRole(page.root, 'button', 'Assign template')).toBeNull();
    expect(byRole(page.root, 'button', 'Fill')).toBeNull();
    expect(byRole(page.root, 'button', 'Delete')).toBeNull();
    expect(byRole(page.root, 'button', 'View')).not.toBeNull();
  });

  it('assigns a template, then offers to show the templates', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/templates': ok });
    await expandReferral(page);

    await press(byRole(page.root, 'button', 'Assign template'));
    const dialog = await dialogTitled(page, 'Assign template');
    await press(byRole(dialog, 'combobox', 'Select a template'));
    await press(await waitFor(() => byRole(page.root, 'option', 'Knee exam'), 'the option'));
    await press(byRole(dialog, 'button', 'Assign'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/templates'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/templates')?.url).toBe(`${BASE}/templates`);
    expect(page.api.last('POST /physio/patients/:id/cases/:case/templates')?.data).toEqual({ template_id: 't1' });
    const done = await dialogTitled(page, 'Template assigned');
    expect(hasText(done, 'Would you like to view the case templates now?')).toBe(true);
  });

  const entry = (extra: Record<string, unknown> = {}) => ({
    data: {
      id: 'a1',
      name: 'Knee exam',
      filled: false,
      filled_at: null,
      filled_at_label: null,
      assigned_at: '2026-05-01',
      assigned_at_label: 'May 1, 2026',
      read_only: false,
      schema: { pages: [{ elements: [{ type: 'text', name: 'field_1', title: 'Findings' }] }] },
      answers: {},
      ...extra,
    },
  });

  it('fills a template in a modal and saves the whole answers object', async () => {
    const page = await open({ assessments: ASSESSMENTS }, URL, {
      'GET /physio/patients/:id/cases/:case/templates/:entry': entry(),
      'PUT /physio/patients/:id/cases/:case/templates/:entry': ok,
    });
    await expandReferral(page);

    await press(byRole(page.root, 'button', 'Fill'));
    const dialog = await dialogTitled(page, 'Knee exam');
    await waitFor(() => dialog.querySelector('input[type="text"], textarea'), 'the survey');
    expect(hasText(dialog, 'Fill any questions that are still open.')).toBe(true);
    await press(byRole(dialog, 'button', 'Save answers'));

    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/templates/:entry'));
    expect(page.api.last('GET /physio/patients/:id/cases/:case/templates/:entry')?.url).toBe(`${BASE}/templates/a1`);
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/templates/:entry')?.data).toEqual({ answers: {} });
    await waitFor(() => !byRole(page.root, 'dialog', 'Knee exam'));
  });

  it('views a filled template read-only, with no save', async () => {
    const page = await open({ assessments: ASSESSMENTS }, URL, {
      'GET /physio/patients/:id/cases/:case/templates/:entry': entry({ id: 'a2', name: 'Pain scale', filled: true, answers: { field_1: 'Swollen' } }),
    });
    await expandReferral(page);

    await press(byRole(page.root, 'button', 'View'));
    const dialog = await dialogTitled(page, 'Pain scale');
    expect(hasText(dialog, 'Review the saved answers.')).toBe(true);
    expect(byRole(dialog, 'button', 'Save answers')).toBeNull();
  });

  it('deletes an assigned template after confirming', async () => {
    const page = await open({ assessments: ASSESSMENTS }, URL, { 'DELETE /physio/patients/:id/cases/:case/templates/:entry': { data: { deleted: true } } });
    await expandReferral(page);

    await press(byRole(page.root, 'button', 'Delete'));
    const ask = await dialogTitled(page, 'Remove assigned template');
    expect(hasText(ask, 'Pain scale')).toBe(true);
    await press(byRole(ask, 'button', 'Remove template'));

    await waitFor(() => page.api.last('DELETE /physio/patients/:id/cases/:case/templates/:entry'));
    expect(page.api.last('DELETE /physio/patients/:id/cases/:case/templates/:entry')?.url).toBe(`${BASE}/templates/a2`);
  });
});

describe('physio case: closed case discharge card', () => {
  it('shows the collapsible Discharge summary, open by default, only for a closed case with a summary', async () => {
    const closed = await open({ closed: true, status: 'closed', discharge_summary: 'Back to sport.' });

    const toggle = byRole(closed.root, 'button', /^Discharge summary/);
    expect(toggle?.getAttribute('aria-expanded')).toBe('true');
    expect(hasText(closed.root, 'Final notes for this closed case')).toBe(true);
    expect(hasText(closed.root, 'Back to sport.')).toBe(true);
    closed.unmount();

    const noSummary = await open({ closed: true, status: 'closed' });
    expect(byRole(noSummary.root, 'button', /^Discharge summary/)).toBeNull();
    noSummary.unmount();

    const openCase = await open({ discharge_summary: 'Back to sport.' });
    expect(byRole(openCase.root, 'button', /^Discharge summary/)).toBeNull();
  });
});

describe('physio case: sessions', () => {
  it('lists the sessions as cards with the ordinal, date and pain, open by default', async () => {
    const page = await open();

    expect(byRole(page.root, 'button', /^Sessions/)?.getAttribute('aria-expanded')).toBe('true');
    expect(hasText(page.root, 'Treatment sessions for this case')).toBe(true);
    const cards = allByRole(page.root, 'tab');
    expect(cards.map((card) => card.textContent)).toEqual(['#1May 2, 202645 min · Pain 6→3', '#2May 9, 202630 min · Pain 4→2']);
    expect(byRole(page.root, 'button', 'New Session')).not.toBeNull();
    expect(hasText(page.root, 'Pain progression')).toBe(true);
    expect(hasText(page.root, 'Not enough pain data yet')).toBe(true);
  });

  it('says there are no sessions yet, and offers no chart', async () => {
    const page = await open({ sessions: [], pain_progression: { hasChart: false, points: [], totalSessions: 0, sessionsWithPainData: 0 } });

    expect(hasText(page.root, 'No sessions yet')).toBe(true);
    expect(hasText(page.root, 'Add the first session to start tracking progress.')).toBe(true);
    expect(hasText(page.root, 'Pain progression')).toBe(false);
  });

  it('hides New Session on a closed case', async () => {
    const page = await open({ closed: true, status: 'closed' });

    expect(byRole(page.root, 'button', 'New Session')).toBeNull();
    expect(allByRole(page.root, 'tab')).toHaveLength(2);
  });

  it('mounts the session panel for the card clicked, and a second click on it deselects', async () => {
    const page = await open();
    expect(byRole(page.root, 'region', 'Session panel')).toBeNull();

    await press(allByRole(page.root, 'tab')[1]);
    expect(page.location().search).toContain('session_id=s2');
    await waitFor(() => byRole(page.root, 'region', 'Session panel'));
    expect(panel.props.at(-1)).toMatchObject({ patientId: PID, caseId: CID, sessionId: 's2', caseClosed: false });
    expect(allByRole(page.root, 'tab')[1].getAttribute('aria-selected')).toBe('true');

    await press(allByRole(page.root, 'tab')[1]);
    expect(page.location().search).not.toContain('session_id');
    expect(byRole(page.root, 'region', 'Session panel')).toBeNull();
  });

  it('highlights the open card by case ordinal when the URL id is a stale encrypted one, and a click on it deselects', async () => {
    const page = await open({}, `${URL}&session_id=stale-encrypted-id`, {
      'GET /physio/patients/:id/cases/:case/sessions/:session': { data: { id: 'stale-encrypted-id', case_ordinal: 2 } },
    });

    await waitFor(() => allByRole(page.root, 'tab')[1]?.getAttribute('aria-selected') === 'true' || null, 'the ordinal-matched card');
    expect(allByRole(page.root, 'tab')[0].getAttribute('aria-selected')).toBe('false');

    await press(allByRole(page.root, 'tab')[1]);
    expect(page.location().search).not.toContain('session_id');
  });

  it('opens the session from a ?session_id link, passing the closed flag', async () => {
    const page = await open({ closed: true, status: 'closed' }, `${URL}&session_id=s1`);

    await waitFor(() => byRole(page.root, 'region', 'Session panel'));
    expect(panel.props.at(-1)).toMatchObject({ sessionId: 's1', caseClosed: true });
  });

  it('refetches the case when the panel reports a change, and clears the selection when it deleted the session', async () => {
    const page = await open({}, `${URL}&session_id=s1`);
    await waitFor(() => byRole(page.root, 'region', 'Session panel'));
    const props = panel.props.at(-1) as { onChanged: () => void; onDeleted: () => void };
    const before = page.api.calls(CASE).length;

    await waitFor(() => { props.onChanged(); return page.api.calls(CASE).length > before || null; }, 'a refetch');
    props.onDeleted();
    await waitFor(() => !page.location().search.includes('session_id') || null, 'the selection cleared');
  });

  it('asks before switching sessions while the panel has unsaved edits, and keeps the selection on Keep editing', async () => {
    panel.dirty = true;
    const page = await open({}, `${URL}&session_id=s1`);
    await waitFor(() => byRole(page.root, 'region', 'Session panel'));

    await press(allByRole(page.root, 'tab')[1]);
    const ask = await dialogTitled(page, 'Discard unsaved changes?');
    expect(page.location().search).toContain('session_id=s1');
    await press(byRole(ask, 'button', 'Keep editing'));
    await waitFor(() => !byRole(page.root, 'alertdialog'));
    expect(page.location().search).toContain('session_id=s1');

    await press(allByRole(page.root, 'tab')[1]);
    await press(byRole(await dialogTitled(page, 'Discard unsaved changes?'), 'button', 'Discard'));
    await waitFor(() => page.location().search.includes('session_id=s2') || null, 'the new selection');
  });

  it('draws the pain chart when there are two points with data', async () => {
    const page = await open({
      pain_progression: {
        hasChart: true,
        points: [
          { label: 'May 2', ordinal: 1, before: 6, after: 3, progression: null },
          { label: 'May 9', ordinal: 2, before: 4, after: 2, progression: 'Improving' },
        ],
        totalSessions: 2,
        sessionsWithPainData: 2,
      },
    });

    expect(byRole(page.root, 'img', 'Pain levels before and after across treatment sessions')).not.toBeNull();
    expect(hasText(page.root, 'Not enough pain data yet')).toBe(false);
  });
});

describe('physio case: Log Session', () => {
  it('opens with Filament defaults and sends every field, then selects the new session', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/sessions': { data: { id: 's9' } } });

    await press(byRole(page.root, 'button', 'Add session'));
    const dialog = await dialogTitled(page, 'Log Session');
    expect(hasText(dialog, 'New Session')).toBe(true);
    const now = new Date();
    const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    expect(dialog.querySelector('input[type="hidden"]')).toBeNull();
    expect((byLabel(dialog, 'Duration (minutes)') as HTMLInputElement).value).toBe('45');
    expect((byLabel(dialog, 'Pain level before') as HTMLInputElement).value).toBe('0');
    expect(allByRole(dialog, 'option').map((option) => option.textContent)).toContain('Excellent progress');

    await typeInto(byLabel(dialog, 'Duration (minutes)'), '50');
    await choose(byLabel(dialog, 'Progression evaluation'), 'Improving');
    await typeInto(byLabel(dialog, 'Pain level before'), '7');
    await typeInto(byLabel(dialog, 'Pain level after'), '3');
    await typeInto(byLabel(dialog, 'Notes'), 'Good range');
    await typeInto(byLabel(dialog, 'Feedback'), 'Felt easier');
    await press(byRole(dialog, 'button', 'Save session'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/sessions'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/sessions')?.url).toBe(`${BASE}/sessions`);
    expect(page.api.last('POST /physio/patients/:id/cases/:case/sessions')?.data).toEqual({
      sessionForm_date: today,
      sessionForm_duration: 50,
      sessionForm_progression: 'Improving',
      sessionForm_pain_before: 7,
      sessionForm_pain_after: 3,
      sessionForm_notes: 'Good range',
      sessionForm_feedback: 'Felt easier',
    });
    await waitFor(() => page.location().search.includes('session_id=s9') || null, 'session_id in the URL');
  });

  it('opens from the New Session button too, and keeps the modal open with the server messages on a 422', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/sessions': invalid({ sessionForm_date: ['The date is required.'] }) });

    await press(byRole(page.root, 'button', 'New Session'));
    const dialog = await dialogTitled(page, 'Log Session');
    await press(byRole(dialog, 'button', 'Save session'));

    await waitFor(() => hasText(dialog, 'The date is required.'));
    expect(byRole(page.root, 'dialog', 'Log Session')).not.toBeNull();
  });
});

describe('physio case: case writes', () => {
  it('edits the case: Filament fields, severity click-to-clear, every caseEdit_ field', async () => {
    const page = await open({}, URL, { 'PUT /physio/patients/:id/cases/:case/info': ok });

    await press(byRole(await gear(page), 'menuitem', 'Edit Case'));
    const dialog = await dialogTitled(page, 'Edit Case');
    expect(hasText(dialog, 'Use Close Case to discharge and close this case.')).toBe(true);
    await typeInto(byLabel(dialog, /^Diagnosis/), 'Grade 3 sprain');
    await choose(byLabel(dialog, /^Status/), 'on_hold');
    await press(byRole(dialog, 'radio', 'Mild'));
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/info'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/info')?.url).toBe(`${BASE}/info`);
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/info')?.data).toEqual({
      caseEdit_diagnose: 'Grade 3 sprain',
      caseEdit_injury_type: 'Sprain',
      caseEdit_cause: 'Football',
      caseEdit_status: 'on_hold',
      caseEdit_severity: null,
      caseEdit_body_area: 'Knee',
      caseEdit_notes: 'Warm up first.',
      caseEdit_discharge_summary: '',
    });
  });

  it('edits the notes and the discharge summary in their own dialogs (6 rows)', async () => {
    const page = await open({}, URL, { 'PUT /physio/patients/:id/cases/:case/notes': ok, 'PUT /physio/patients/:id/cases/:case/discharge': ok });

    await press(byRole(page.root, 'button', 'Edit notes'));
    const notes = await dialogTitled(page, 'Edit Notes');
    expect((byLabel(notes, 'Notes') as HTMLTextAreaElement).value).toBe('Warm up first.');
    expect((byLabel(notes, 'Notes') as HTMLTextAreaElement).rows).toBe(6);
    expect(hasText(notes, 'Update clinical notes for this case.')).toBe(true);
    await typeInto(byLabel(notes, 'Notes'), 'Warm up for ten minutes.');
    await press(byRole(notes, 'button', 'Save notes'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/notes'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/notes')?.data).toEqual({ caseFieldEdit_notes: 'Warm up for ten minutes.' });

    await waitFor(() => !byRole(page.root, 'dialog', 'Edit Notes'), 'the notes dialog to close');
    await press(byRole(page.root, 'button', 'Edit discharge summary'));
    const discharge = await dialogTitled(page, 'Edit Discharge Summary');
    await typeInto(byLabel(discharge, 'Discharge summary'), 'Back to sport.');
    await press(byRole(discharge, 'button', 'Save summary'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/discharge'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/discharge')?.data).toEqual({ caseFieldEdit_discharge_summary: 'Back to sport.' });
  });

  it('closes the case with the Filament copy and an end date that defaults to today', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/close': ok });

    await press(byRole(await gear(page), 'menuitem', 'Close Case'));
    const dialog = await dialogTitled(page, 'Close case');
    expect(hasText(dialog, 'Closing a case locks sessions, documents, and assessments as read-only.')).toBe(true);
    await press(byRole(dialog, 'button', 'Close case'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/close'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/close')?.url).toBe(`${BASE}/close`);
    const sent = page.api.last('POST /physio/patients/:id/cases/:case/close')?.data as { closeCaseForm_end_date: string };
    expect(sent.closeCaseForm_end_date).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  });

  it('deletes the case only once DELETE is typed exactly, and follows the redirect', async () => {
    const page = await open({}, URL, { 'DELETE /physio/patients/:id/cases/:case': { data: { deleted: true, redirect: '/physio-dashboard/patients' } } });

    await press(byRole(await gear(page), 'menuitem', 'Delete Case'));
    const ask = await dialogTitled(page, 'Delete Case');
    expect(hasText(ask, 'This action cannot be undone')).toBe(true);
    const confirm = () => byRole(ask, 'button', 'Delete Case') as HTMLButtonElement;
    expect(confirm().disabled).toBe(true);

    await typeInto(byLabel(ask, 'Confirmation'), 'delete');
    expect(confirm().disabled).toBe(true);
    await typeInto(byLabel(ask, 'Confirmation'), 'DELETE');
    await press(confirm());

    await waitFor(() => page.api.last('DELETE /physio/patients/:id/cases/:case'));
    expect(page.api.last('DELETE /physio/patients/:id/cases/:case')?.data).toEqual({ confirm: 'DELETE' });
    await waitFor(() => page.location().pathname === '/physio-dashboard/patients');
  });
});

describe('physio case: upload doc', () => {
  const listResponse = { data: { patient_id: PID, patient_name: 'Ali Haddad', case_id: CID, title: 'Knee sprain', closed: false, documents: [] } };

  async function pickFile(dialog: HTMLElement) {
    const input = dialog.querySelector<HTMLInputElement>('input[type="file"]')!;
    const file = new File(['%PDF'], 'referral.pdf', { type: 'application/pdf' });
    Object.defineProperty(input, 'files', { value: [file], configurable: true });
    input.dispatchEvent(new Event('change', { bubbles: true }));
    await waitFor(() => true);
    return file;
  }

  it('uploads a file with its category, then offers the case documents', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/documents': listResponse });

    await press(byRole(page.root, 'button', 'Upload doc'));
    const dialog = await dialogTitled(page, 'Upload document');
    expect(hasText(dialog, 'Attach a file to this case.')).toBe(true);
    expect(hasText(dialog, 'PDF, JPG, PNG, WebP — max 20MB')).toBe(true);
    expect(dialog.querySelector('input[type="file"]')?.getAttribute('accept')).toBe('.pdf,.jpg,.jpeg,.png,.webp');
    expect(allByRole(dialog, 'option').map((option) => option.textContent)).toEqual(['— Select —', 'X-ray', 'MRI / CT scan', 'Lab result', 'Referral letter', 'Insurance document', 'Consent form', 'Progress report', 'Other']);

    const file = await pickFile(dialog);
    await choose(byLabel(dialog, /^Category/), 'Referral letter');
    await press(byRole(dialog, 'button', 'Upload'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/documents'));
    const body = page.api.last('POST /physio/patients/:id/cases/:case/documents')?.data as FormData;
    expect(body.get('caseUploadFile')).toBe(file);
    expect(body.get('caseUploadCategory')).toBe('Referral letter');

    const done = await dialogTitled(page, 'Document uploaded');
    expect(hasText(done, 'Would you like to view the case documents now?')).toBe(true);
    await press(byRole(done, 'button', 'View it now'));
    await waitFor(() => page.location().pathname === '/physio-dashboard/patients/case-documents' || null, 'the documents page');
  });

  it('keeps the modal open with the 422 under the file, and "No thank you" closes the success step', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/documents': invalid({ caseUploadFile: ['The file may not be greater than 20 MB.'] }) });

    await press(byRole(page.root, 'button', 'Upload doc'));
    const dialog = await dialogTitled(page, 'Upload document');
    await press(byRole(dialog, 'button', 'Upload'));

    await waitFor(() => hasText(dialog, 'The file may not be greater than 20 MB.'));
    expect(byRole(page.root, 'dialog', 'Upload document')).not.toBeNull();

    page.api.on('POST /physio/patients/:id/cases/:case/documents', listResponse);
    await pickFile(dialog);
    await press(byRole(dialog, 'button', 'Upload'));
    const done = await dialogTitled(page, 'Document uploaded');
    await press(byRole(done, 'button', 'No thank you'));
    await waitForGone(() => byRole(page.root, 'alertdialog', 'Document uploaded'));
    expect(page.location().pathname).toBe('/physio-dashboard/patients/case');
  });

  it('opens from ?action=upload and drops the parameter', async () => {
    const page = await renderPage(<CaseDetailPage />, { path: `${URL}&action=upload`, routes: { [CASE]: { data: casePayload() } } as never });

    await dialogTitled(page, 'Upload document');
    expect(page.location().search).not.toContain('action');
  });
});

describe('physio case: page layout', () => {
  it('hides Referral & Assessment and the pain chart, and remembers it in this browser', async () => {
    const page = await open();

    await press(byRole(await gear(page), 'menuitem', 'Page layout'));
    const dialog = await dialogTitled(page, 'Page layout');
    expect(hasText(dialog, 'Overview and Sessions stay visible.')).toBe(true);
    await press(byRole(dialog, 'switch', 'Show Referral & Assessment'));
    await press(byRole(dialog, 'switch', 'Show Pain progression'));

    expect(byRole(page.root, 'button', /Referral & Assessment/)).toBeNull();
    expect(hasText(page.root, 'Not enough pain data yet')).toBe(false);
    expect(window.localStorage.getItem('theralink.physio.caseDetail.showReferral')).toBe('false');
    expect(window.localStorage.getItem('theralink.physio.caseDetail.showPainProgression')).toBe('false');
    expect(window.localStorage.getItem('theralink.physio.sessionPanel.showTreatment')).toBeNull();

    await press(byRole(dialog, 'button', 'Done'));
    page.unmount();
    const again = await open();
    expect(byRole(again.root, 'button', /Referral & Assessment/)).toBeNull();
    expect(byRole(again.root, 'button', /^Sessions/)).not.toBeNull();
  });
});

