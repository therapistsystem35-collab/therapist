// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { invalid, reply } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, nameOf, press, textOf, typeInto, waitFor, waitForGone } from '@/test/dom';
import { mockMedia } from '@/test/media';
import { renderPage } from '@/test/renderPage';
import { CaseDetailPage } from './CaseDetailPage';

/*
 * The Physio case page: a sticky header (title, status, meta line, Add session, Case brief from 1024px, the More menu)
 * over six tabs (Overview, Sessions, Progress, Assessments, Background, Files) whose active tab lives in `?tab=`. Every form
 * and the request it sends (same endpoint, same payload as before the tabs), the URL rules (deep links, legacy hashes,
 * one-shot `?action=`), the unsaved-changes guard on tab and session switches, and what each tab shows for open and
 * closed cases. The session panel is out of scope: it is mocked here (its props, its heading, its dirty report). Reads
 * answer inside `data`, as the Resources do. Modals are found by their title. jsdom is 1024px wide for `useIsMobile`
 * but matches no media query, so the page is in its below-1024px layout (and the Sessions tab one pane at a time)
 * unless a test mocks `(min-width: 1024px)` or `(min-width: 1280px)`.
 */

const panel = vi.hoisted(() => ({ props: [] as Array<Record<string, unknown>>, dirty: false }));

// The panel's contract with the page: its props, an h2 heading (tabIndex -1) handed over through `onHeadingReady` once
// it is drawn, and its unsaved edits reported under 'session-treatment'.
vi.mock('@/pages/physio/patients/case/session/CaseSessionPanel', async () => {
  const { useEffect, useRef } = await import('react');
  const { useCaseUnsaved: report } = await import('./case/caseUnsaved');
  return {
    CaseSessionPanel: (props: Record<string, unknown>) => {
      panel.props.push(props);
      report('session-treatment', panel.dirty);
      const heading = useRef<HTMLHeadingElement>(null);
      const ready = props.onHeadingReady as ((element: HTMLElement) => void) | undefined;
      useEffect(() => {
        if (heading.current !== null) ready?.(heading.current);
      }, [ready, props.sessionId]);
      return (
        <div role="region" aria-label="Session panel">
          <h2 ref={heading} tabIndex={-1}>{`Session ${String(props.sessionId)}`}</h2>
        </div>
      );
    },
  };
});

const PID = 'pat/1';
const CID = 'case+1';
const BASE = `/physio/patients/${encodeURIComponent(PID)}/cases/${encodeURIComponent(CID)}`;
const PATH = '/physio-dashboard/patients/case';
const URL = `${PATH}?patient_id=${encodeURIComponent(PID)}&case_id=${encodeURIComponent(CID)}`;
const CASE = 'GET /physio/patients/:id/cases/:case';
const DOCS = 'GET /physio/patients/:id/cases/:case/documents';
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
    physical_exam: { inspection: null, palpation: null, rom_strength_recorded: false, has_any_data: false },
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

const CLOSED = { closed: true, status: 'closed', status_label: 'Closed', end_date: '2026-05-20', end_date_label: 'May 20, 2026' };

const REFERRAL = [
  { label: 'Referred by Dr.', value: 'Dr. Saad' },
  { label: 'Date of referral', value: 'Apr 20, 2026' },
  { label: 'Chief Complaint', value: 'Knee gave way' },
  { label: 'Referral Diagnosis', value: 'Suspected ACL tear' },
];

const REFERRAL_FORM = { reffered_by: 'Dr. Saad', referred_date: '2026-04-20', note: 'Knee gave way', pmh: null, family_history: null, general_health_status: null, referral_medication: null, diagnosis: 'Suspected ACL tear' };

const ASSESSMENTS = [
  { id: 'a1', name: 'Knee exam', filled: false, assigned_at_label: 'May 1, 2026', filled_at_label: null },
  { id: 'a2', name: 'Pain scale', filled: true, assigned_at_label: 'May 1, 2026', filled_at_label: 'May 3, 2026' },
];

const CHART = {
  hasChart: true,
  points: [
    { label: 'May 2', ordinal: 1, before: 6, after: 3, progression: null },
    { label: 'May 9', ordinal: 2, before: 4, after: 2, progression: 'Improving' },
  ],
  totalSessions: 2,
  sessionsWithPainData: 2,
};

const DOC = { id: 'd1', file_name: 'xray.pdf', file_name_preview: 'xray.pdf', file_name_truncated: false, category: 'X-ray', category_preview: 'X-ray', category_truncated: false, file_type: 'PDF', size: '200 KB', date: 'May 3, 2026' };

const docsPayload = (documents: unknown[] = []) => ({ data: { patient_id: PID, patient_name: 'Ali Haddad', case_id: CID, title: 'Knee sprain', closed: false, documents } });

function render(path: string, payload: Record<string, unknown> = {}, routes: Record<string, unknown> = {}) {
  return renderPage(<CaseDetailPage />, {
    path,
    routes: {
      [CASE]: { data: casePayload(payload) },
      [DOCS]: docsPayload(),
      'GET /physio/case-suggestions': { data: { titles: [], injury_types: [], causes: [] } },
      'GET /physio/case-tabs': { data: { hidden: [] } },
      ...routes,
    } as never,
  });
}

async function open(payload: Record<string, unknown> = {}, path = URL, routes: Record<string, unknown> = {}) {
  const page = await render(path, payload, routes);
  await waitFor(() => byRole(page.root, 'heading', payload.title ? String(payload.title) : 'Knee sprain'), 'the case page');
  return page;
}

type Page = Awaited<ReturnType<typeof open>>;

const dialogTitled = (page: Page, title: string) => waitFor(() => byRole(page.root, 'dialog', title) ?? byRole(page.root, 'alertdialog', title), `the "${title}" dialog`);

const param = (page: Page, name: string) => new URLSearchParams(page.location().search).get(name);

const tabNames = (page: Page) => allByRole(page.root, 'tab').map(nameOf);

/** The selected tab's name; read straight from the DOM, so it also works while a modal hides the page from queries. */
const selectedTab = (page: Page) => nameOf(page.root.querySelector('[role="tab"][aria-selected="true"]') as HTMLElement);

const panelOf = (page: Page) => byRole(page.root, 'tabpanel') as HTMLElement;

/** The h2 card and section titles of the open tab, in document order. */
const panelHeadings = (page: Page) => allByRole(panelOf(page), 'heading').filter((heading) => heading.tagName === 'H2').map((heading) => textOf(heading));

async function openTab(page: Page, name: RegExp) {
  await press(byRole(page.root, 'tab', name));
  await waitFor(() => byRole(page.root, 'tab', name)?.getAttribute('aria-selected') === 'true' || null, `the ${String(name)} tab`);
}

async function more(page: Page) {
  await key(byRole(page.root, 'button', 'More case actions'), 'Enter');
  return waitFor(() => byRole(page.root, 'menu'), 'the More menu');
}

const menuItems = (menu: HTMLElement) => allByRole(menu, 'menuitem').map((item) => item.textContent);

let restoreMedia: (() => void) | undefined;

beforeEach(() => {
  window.localStorage.clear();
  panel.props = [];
  panel.dirty = false;
});

afterEach(() => {
  restoreMedia?.();
  restoreMedia = undefined;
});

describe('physio case: loading', () => {
  it('reads both ids from the URL, loads the case and its documents, and titles the page with the case; the trail is drawn in the page', async () => {
    const page = await open();

    expect(page.api.last(CASE)?.url).toBe(BASE);
    await waitFor(() => page.api.last(DOCS));
    expect(page.api.last(DOCS)?.url).toBe(`${BASE}/documents`);
    expect(page.meta().title).toBe('Knee sprain');
    const trail = byRole(page.root, 'navigation', 'breadcrumb');
    expect(trail?.textContent).toContain('Patients');
    expect(trail?.textContent).toContain('Ali Haddad');
    expect(trail?.textContent).toContain('Knee sprain');
    expect(byRole(page.root, 'heading', 'Knee sprain')?.tagName).toBe('H1');
    expect(page.api.unmatched).toEqual([]);
  });

  it('sends no request without both ids, and says where to open a case', async () => {
    const page = await renderPage(<CaseDetailPage />, { path: '/physio-dashboard/patients/case?patient_id=p', routes: {} });

    expect(page.api.requests).toEqual([]);
    expect(hasText(page.root, 'Open a case from a patient profile.')).toBe(true);
  });

  it('shows a busy skeleton while the case loads, and says when it is not found', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await render(URL, {}, { [CASE]: () => new Promise((resolve) => { release = resolve; }) });

    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    release({ data: casePayload() });
    await waitFor(() => byRole(page.root, 'heading', 'Knee sprain'));
    page.unmount();

    const missing = await render(URL, {}, { [CASE]: reply(404, {}) });
    await waitFor(() => hasText(missing.root, 'Case not found'));
    expect(byRole(missing.root, 'button', 'Try again')).toBeNull();
  });

  it('shows a retryable error when the case fails to load', async () => {
    const page = await render(URL, {}, { [CASE]: reply(500, {}) });

    await waitFor(() => byRole(page.root, 'alert'));
    page.api.on(CASE, { data: casePayload() });
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byRole(page.root, 'heading', 'Knee sprain'));
  });
});

describe('physio case: tabs and the URL', () => {
  it('has eight tabs in order (ISNCSCI and ICF on every case, Files last), Overview selected by default, one panel, and neither the record nav nor an anchor nav', async () => {
    const page = await open();

    expect(byRole(page.root, 'tablist', 'Case sections')).not.toBeNull();
    expect(tabNames(page)).toEqual(['Overview', 'Sessions 2', 'Progress', 'Assessments', 'Background', 'ISNCSCI', 'ICF', 'Files']);
    expect(selectedTab(page)).toBe('Overview');
    expect(allByRole(page.root, 'tabpanel')).toHaveLength(1);
    expect(nameOf(panelOf(page))).toBe('Overview');
    expect(page.location().search).not.toContain('tab=');
    expect(byRole(page.root, 'navigation', 'Patient record sections')).toBeNull();
    expect(byRole(page.root, 'navigation', 'Case sections')).toBeNull();
  });

  it('counts sessions, filled over assigned assessments and files, and hides a count at zero', async () => {
    const page = await open({ assessments: ASSESSMENTS }, URL, { [DOCS]: docsPayload([DOC]) });

    await waitFor(() => byRole(page.root, 'tab', 'Files 1'), 'the files count');
    expect(tabNames(page)).toEqual(['Overview', 'Sessions 2', 'Progress', 'Assessments 1 pending', 'Background', 'ISNCSCI', 'ICF', 'Files 1']);
    page.unmount();

    const empty = await open({ sessions: [], pain_progression: { hasChart: false, points: [], totalSessions: 0, sessionsWithPainData: 0 } });
    await waitFor(() => empty.api.last(DOCS));
    expect(tabNames(empty)).toEqual(['Overview', 'Sessions', 'Progress', 'Assessments', 'Background', 'ISNCSCI', 'ICF', 'Files']);
  });

  it('writes the tab to the URL on a switch, keeps it on a refresh, and does not refetch what is loaded', async () => {
    const page = await open();
    await waitFor(() => page.api.last(DOCS));
    const reads = [page.api.calls(CASE).length, page.api.calls(DOCS).length];

    await openTab(page, /^Background/);
    expect(param(page, 'tab')).toBe('background');
    expect(panelHeadings(page)).toEqual(['Reason for referral', 'Activities']);
    await openTab(page, /^Files/);
    expect(param(page, 'tab')).toBe('files');
    await openTab(page, /^Overview/);
    expect(param(page, 'tab')).toBe('overview');
    await openTab(page, /^Assessments/);
    expect([page.api.calls(CASE).length, page.api.calls(DOCS).length]).toEqual(reads);

    const at = `${page.location().pathname}${page.location().search}`;
    page.unmount();
    const again = await open({}, at);
    expect(selectedTab(again)).toBe('Assessments');
    expect(hasText(panelOf(again), 'No templates assigned yet.')).toBe(true);
  });

  it('opens the tab a ?tab= link names, follows the URL when it changes, and treats an unknown tab as Overview', async () => {
    const page = await open({}, `${URL}&tab=background`);
    expect(selectedTab(page)).toBe('Background');

    await page.visit(`${URL}&tab=sessions`);
    await waitFor(() => selectedTab(page) === 'Sessions 2' || null, 'the Sessions tab');
    page.unmount();

    const bogus = await open({}, `${URL}&tab=bogus`);
    expect(selectedTab(bogus)).toBe('Overview');
    await waitFor(() => param(bogus, 'tab') === 'overview' || null, 'the tab rewritten');
  });

  it('maps the old hash links to their tab and drops the hash', async () => {
    const sessions = await open({}, `${URL}#patient-case-sessions`);
    await waitFor(() => sessions.location().hash === '' || null, 'the hash dropped');
    expect(param(sessions, 'tab')).toBe('sessions');
    expect(selectedTab(sessions)).toBe('Sessions 2');
    sessions.unmount();

    const info = await open({}, `${URL}#case-info-section`);
    await waitFor(() => info.location().hash === '' || null, 'the hash dropped');
    expect(param(info, 'tab')).toBe('overview');
    expect(selectedTab(info)).toBe('Overview');
  });

  it('opens the Sessions tab for a ?session_id link without a tab, and leaves the URL as it is', async () => {
    const page = await open({}, `${URL}&session_id=s1`);

    await waitFor(() => byRole(page.root, 'region', 'Session panel'));
    expect(selectedTab(page)).toBe('Sessions 2');
    expect(param(page, 'tab')).toBeNull();
    expect(param(page, 'session_id')).toBe('s1');
  });

  it('drops the open session when leaving the Sessions tab', async () => {
    const page = await open({}, `${URL}&tab=sessions&session_id=s1`);
    await waitFor(() => byRole(page.root, 'region', 'Session panel'));

    await openTab(page, /^Overview/);
    expect(param(page, 'tab')).toBe('overview');
    expect(param(page, 'session_id')).toBeNull();
  });

  it('asks before switching tab while the session panel has unsaved edits: Keep editing stays, Discard switches', async () => {
    panel.dirty = true;
    const page = await open({}, `${URL}&tab=sessions&session_id=s1`);
    await waitFor(() => byRole(page.root, 'region', 'Session panel'));

    await press(byRole(page.root, 'tab', 'Overview'));
    const ask = await dialogTitled(page, 'Discard unsaved changes?');
    expect(param(page, 'tab')).toBe('sessions');
    await press(byRole(ask, 'button', 'Keep editing'));
    await waitForGone(() => byRole(page.root, 'alertdialog'), 'the prompt');
    expect(param(page, 'tab')).toBe('sessions');
    expect(param(page, 'session_id')).toBe('s1');
    expect(selectedTab(page)).toBe('Sessions 2');

    await press(byRole(page.root, 'tab', 'Overview'));
    await press(byRole(await dialogTitled(page, 'Discard unsaved changes?'), 'button', 'Discard'));
    await waitFor(() => param(page, 'tab') === 'overview' || null, 'the Overview tab');
    expect(param(page, 'session_id')).toBeNull();
    expect(selectedTab(page)).toBe('Overview');
    // Confirmed once: the tab switch is not asked again by the leave blocker.
    await waitForGone(() => byRole(page.root, 'alertdialog'), 'the prompt');
  });

  it('asks before the browser Back changes the tab while the session has unsaved edits, once', async () => {
    const page = await open({}, URL);
    panel.dirty = true;
    await press(byRole(page.root, 'button', 'Open session #2'));
    await waitFor(() => byRole(page.root, 'heading', 'Session s2'));

    await page.visit(-1 as unknown as string);
    const ask = await dialogTitled(page, 'Discard unsaved changes?');
    expect(param(page, 'tab')).toBe('sessions');
    await press(byRole(ask, 'button', 'Discard'));
    await waitFor(() => selectedTab(page) === 'Overview' || null, 'the Overview tab');
    await waitForGone(() => byRole(page.root, 'alertdialog'), 'the prompt');
  });

  it('shows no eye (view full) buttons and no "New Session" on any tab', async () => {
    const page = await open({ referral: REFERRAL, assessments: ASSESSMENTS, discharge_summary: 'Back to sport.' });

    for (const name of [/^Overview/, /^Sessions/, /^Progress/, /^Assessments/, /^Background/, /^Files/]) {
      await openTab(page, name);
      expect(allByRole(page.root, 'button', /^View full/), String(name)).toEqual([]);
      expect(hasText(page.root, 'New Session'), String(name)).toBe(false);
    }
  });
});

describe('physio case: header and the More menu', () => {
  it('draws the title, the status and the meta line; an open case adds a session and has the full menu', async () => {
    const page = await open();
    const header = byRole(page.root, 'heading', 'Knee sprain')?.closest('header') as HTMLElement;

    expect(hasText(header, 'Active')).toBe(true);
    expect(textOf(header.querySelector('[data-case-meta]'))).toBe('Sprain · Mild severity · Since May 01, 2026');
    expect(header.querySelector('[data-case-meta] [data-case-meta-dot]')?.getAttribute('aria-hidden')).toBe('true');
    expect(byRole(page.root, 'button', 'Add session')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Upload doc')).toBeNull();
    expect(byRole(page.root, 'button', 'Case brief')).toBeNull();
    expect(hasText(page.root, 'This case is closed.')).toBe(false);
    expect(byRole(page.root, 'button', 'More case actions')).not.toBeNull();
    const menu = await more(page);
    expect(menuItems(menu)).toEqual(['Upload document', 'Export case', 'Discharge summary', 'Customize layout', 'Edit case details', 'Close Case', 'Delete Case']);
  });

  it('locks a closed case: the notice, the range in the meta line, no Add session, and Reopen Case (no confirm) takes over', async () => {
    const page = await open(CLOSED);
    page.api.on('POST /physio/patients/:id/cases/:case/reopen', ok);

    expect(hasText(byRole(page.root, 'status') as HTMLElement, 'This case is closed. Data is read-only. Use Reopen Case to make changes.')).toBe(true);
    expect(textOf(page.root.querySelector('[data-case-meta]'))).toBe('Sprain · Mild severity · May 01, 2026 to May 20, 2026');
    expect(hasText(byRole(page.root, 'heading', 'Knee sprain')?.closest('header') as HTMLElement, 'Closed')).toBe(true);
    expect(byRole(page.root, 'button', 'Add session')).toBeNull();
    const menu = await more(page);
    expect(menuItems(menu)).toEqual(['Export case', 'Customize layout', 'Reopen Case']);

    await press(byRole(menu, 'menuitem', 'Reopen Case'));
    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/reopen'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/reopen')?.url).toBe(`${BASE}/reopen`);
  });

  it('puts the case brief in the header from 1024px, loading it only on open; never when the brief is off', async () => {
    restoreMedia = mockMedia(['(min-width: 1024px)']);
    const off = await open();
    expect(byRole(off.root, 'button', 'Case brief')).toBeNull();
    expect(menuItems(await more(off))).not.toContain('Case brief');
    off.unmount();

    const on = await open({ brief_enabled: true }, URL, {
      'GET /physio/patients/:id/cases/:case/brief': { data: { status: 'none', failed_message: '', can_generate: true, generate_label: 'Generate', generate_busy_label: 'Generating…', sections_en: [], at_limit: false, usage: casePayload().usage, history: [] } },
    });
    expect(on.api.calls('GET /physio/patients/:id/cases/:case/brief')).toHaveLength(0);
    expect(menuItems(await more(on))).not.toContain('Case brief');
    await key(byRole(on.root, 'menu'), 'Escape');
    await waitForGone(() => byRole(on.root, 'menu'), 'the menu');
    await press(byRole(on.root, 'button', 'Case brief'));
    await waitFor(() => on.api.last('GET /physio/patients/:id/cases/:case/brief'));
    expect(on.api.last('GET /physio/patients/:id/cases/:case/brief')?.url).toBe(`${BASE}/brief`);
  });

  it('moves the case brief into the More menu below 1024px', async () => {
    const page = await open({ brief_enabled: true }, URL, {
      'GET /physio/patients/:id/cases/:case/brief': { data: { status: 'none', failed_message: '', can_generate: true, generate_label: 'Generate', generate_busy_label: 'Generating…', sections_en: [], at_limit: false, usage: casePayload().usage, history: [] } },
    });

    expect(byRole(page.root, 'button', 'Case brief')).toBeNull();
    const menu = await more(page);
    expect(menuItems(menu)[0]).toBe('Case brief');
    await press(byRole(menu, 'menuitem', 'Case brief'));
    await waitFor(() => page.api.last('GET /physio/patients/:id/cases/:case/brief'));
  });

  it('keeps the case brief on a closed case, in the header and in the menu', async () => {
    const narrow = await open({ ...CLOSED, brief_enabled: true });
    expect(menuItems(await more(narrow))).toEqual(['Case brief', 'Export case', 'Customize layout', 'Reopen Case']);
    narrow.unmount();

    restoreMedia = mockMedia(['(min-width: 1024px)']);
    const wide = await open({ ...CLOSED, brief_enabled: true });
    expect(byRole(wide.root, 'button', 'Case brief')).not.toBeNull();
  });

  it('queues the case export for this case only', async () => {
    const page = await open({}, URL, { 'POST /physio-dashboard/exports/case-report': { status: 'queued' } });

    await press(byRole(await more(page), 'menuitem', 'Export case'));

    await waitFor(() => page.api.last('POST /physio-dashboard/exports/case-report'));
    expect(page.api.last('POST /physio-dashboard/exports/case-report')?.data).toEqual({ patient_id: PID, case_id: CID, sections: ['cases'] });
  });

  it('opens the discharge summary form from the menu on its current text', async () => {
    const page = await open({ discharge_summary: 'Back to sport.' });

    await press(byRole(await more(page), 'menuitem', 'Discharge summary'));
    const dialog = await dialogTitled(page, 'Edit Discharge Summary');
    expect((byLabel(dialog, 'Discharge summary') as HTMLTextAreaElement).value).toBe('Back to sport.');
  });
});

describe('physio case: Overview', () => {
  const full = { assessments: ASSESSMENTS, diagnose: null, discharge_summary: 'Back to sport.' };

  it('stacks the cards in priority order below 1024px', async () => {
    const page = await open(full);

    expect(panelHeadings(page)).toEqual(['To do', 'Pain trend', 'Last session', 'Clinical summary', 'Notes', 'Discharge summary', 'Pain map']);
  });

  it('puts the trend beside to do, last session and pain map from 1024px, then clinical summary and notes, then the discharge summary', async () => {
    restoreMedia = mockMedia(['(min-width: 1024px)']);
    const page = await open(full);

    expect(panelHeadings(page)).toEqual(['Pain trend', 'To do', 'Last session', 'Pain map', 'Clinical summary', 'Notes', 'Discharge summary']);
  });

  it('lists what is left to do: the unfilled assessments (to the Assessments tab) and a missing diagnosis (to the Edit Case form)', async () => {
    const page = await open({ assessments: ASSESSMENTS, diagnose: null });

    expect(hasText(page.root, 'Diagnosis not written yet')).toBe(false);
    await press(byRole(page.root, 'button', '1 assessment to fill'));
    await waitFor(() => param(page, 'tab') === 'assessments' || null, 'the Assessments tab');
    expect(selectedTab(page)).toBe('Assessments 1 pending');

    await openTab(page, /^Overview/);
    await press(byRole(page.root, 'button', 'Add diagnosis'));
    await dialogTitled(page, 'Edit clinical summary');
  });

  it('counts several unfilled assessments, and hides To do when nothing is left or the case is closed', async () => {
    const many = await open({ assessments: [ASSESSMENTS[0], { ...ASSESSMENTS[0], id: 'a3' }] });
    expect(byRole(many.root, 'button', '2 assessments to fill')).not.toBeNull();
    expect(hasText(many.root, 'Diagnosis not written yet')).toBe(false);
    many.unmount();

    const done = await open();
    expect(panelHeadings(done)).not.toContain('To do');
    done.unmount();

    const closed = await open({ ...CLOSED, assessments: ASSESSMENTS, diagnose: null });
    expect(panelHeadings(closed)).not.toContain('To do');
  });

  it('summarises the pain trend above the chart, or says how to get one', async () => {
    const page = await open({ pain_progression: CHART });

    expect(textOf(page.root).replace(/[\u2066\u2069]/g,'')).toContain('Before treatment: 6 → 4 /10 across 2 sessions');
    expect(textOf(page.root).replace(/[\u2066\u2069]/g,'')).toContain('Last visit: 4 → 2 /10');
    expect(byRole(page.root, 'img', 'Pain levels before and after across treatment sessions')).not.toBeNull();
    expect(hasText(page.root, 'Log two sessions with pain levels to see the trend.')).toBe(false);
    page.unmount();

    const none = await open();
    expect(hasText(none.root, 'Log two sessions with pain levels to see the trend.')).toBe(true);
    expect(byRole(none.root, 'img', 'Pain levels before and after across treatment sessions')).toBeNull();
  });

  it('shows the newest session on one line with its pain, and opens it on the Sessions tab with focus on its heading', async () => {
    const page = await open();
    const text = textOf(panelOf(page));

    expect(text).toContain('Session 2, May 9, 2026, 30 min');
    expect(text).toContain('Pain before 4, after 2');
    expect(hasText(panelOf(page), 'Pain')).toBe(true);
    // No stacked Number / Date / Duration labels: the only labelled fields left are the Clinical summary card's.
    expect([...panelOf(page).querySelectorAll('dt')].map((term) => term.textContent)).toEqual(['Diagnosis', 'Cause']);
    await press(byRole(page.root, 'button', 'Open session #2'));
    await waitFor(() => byRole(page.root, 'region', 'Session panel'));
    expect(param(page, 'tab')).toBe('sessions');
    expect(param(page, 'session_id')).toBe('s2');
    expect(selectedTab(page)).toBe('Sessions 2');
    await waitFor(() => document.activeElement === byRole(page.root, 'heading', 'Session s2') || null, 'focus on the session heading');
  });

  it('leaves out what the newest session lacks from its line', async () => {
    const page = await open({ sessions: [{ id: 's3', date: '2026-05-10', date_label: 'May 10, 2026', duration: null, pain_before: null, pain_after: null, case_ordinal: null }] });

    expect(textOf(panelOf(page))).toContain('May 10, 2026');
    expect(textOf(panelOf(page))).not.toContain('min');
    expect(byRole(page.root, 'button', 'Open session')).not.toBeNull();
  });

  it('moves Last session to the top of the side column when there is nothing to do', async () => {
    restoreMedia = mockMedia(['(min-width: 1024px)']);
    const page = await open();

    expect(panelHeadings(page)).toEqual(['Pain trend', 'Last session', 'Pain map', 'Clinical summary', 'Notes', 'Discharge summary']);
  });

  it('offers Add session when there is no session yet (open case only)', async () => {
    const page = await open({ sessions: [] });

    expect(hasText(panelOf(page), 'No sessions yet')).toBe(true);
    expect(byRole(panelOf(page), 'button', 'Add session')).not.toBeNull();
    page.unmount();

    const closed = await open({ ...CLOSED, sessions: [] });
    expect(hasText(panelOf(closed), 'No sessions yet')).toBe(true);
    expect(byRole(closed.root, 'button', 'Add session')).toBeNull();
  });

  it('shows the diagnosis first (the lead) and the cause in Clinical summary, and one Edit that opens the clinical summary form', async () => {
    const page = await open();
    const card = byRole(panelOf(page), 'heading', 'Clinical summary')?.closest('[data-slot="card"]') as HTMLElement;

    expect([...card.querySelectorAll('dt')].map((term) => term.textContent)).toEqual(['Diagnosis', 'Cause']);
    expect(card.querySelector('[data-slot="case-field"] [data-case-lead]')).not.toBeNull();
    expect(panelOf(page).querySelector('[data-emphasis]')).toBeNull();
    expect(panelOf(page).querySelector('[data-slot="case-field"]')).toBe(card.querySelector('[data-slot="case-field"]'));
    for (const label of ['Case type', 'Severity', 'Body area', 'Status', 'Timeline']) {
      expect(hasText(card, label), label).toBe(false);
    }
    expect(hasText(card, 'Grade 2 sprain')).toBe(true);
    expect(hasText(card, 'Football')).toBe(true);
    expect(hasText(card, 'field empty')).toBe(false);
    await press(byRole(card, 'button', 'Edit clinical summary'));
    await dialogTitled(page, 'Edit clinical summary');
  });

  it('says "No diagnosis yet" with the hint until a physical examination is complete, and shows an empty cause as a dash with an Add link', async () => {
    const page = await open({ diagnose: null, cause: null, assessment_completed: false });

    expect(hasText(page.root, 'No diagnosis yet')).toBe(true);
    expect(hasText(page.root, 'Assign and fill a physical examination template first, then write the diagnosis here.')).toBe(true);
    expect(hasText(page.root, 'field empty')).toBe(false);
    expect(hasText(page.root, 'Not set')).toBe(true);
    const cause = [...page.root.querySelectorAll('dt')].find((term) => term.textContent === 'Cause');
    expect(cause?.nextElementSibling?.textContent).toContain('Not set');
    expect(byRole(cause?.nextElementSibling as HTMLElement, 'button', 'Add cause')).not.toBeNull();
    const add = byRole(page.root, 'button', 'Add cause') as HTMLElement;
    expect(add.textContent).toBe('Add');
    await press(add);
    await dialogTitled(page, 'Edit clinical summary');
    page.unmount();

    const complete = await open({ diagnose: null });
    expect(hasText(complete.root, 'No diagnosis yet')).toBe(true);
    expect(hasText(complete.root, 'Assign and fill a physical examination template first')).toBe(false);
  });

  it('shows the notes or "No notes"', async () => {
    const page = await open({ notes: null });

    expect(hasText(page.root, 'No notes')).toBe(true);
    await press(byRole(page.root, 'button', 'Add notes') as HTMLElement);
    await dialogTitled(page, 'Edit Notes');
    page.unmount();

    const notes = await open();
    expect(hasText(panelOf(notes), 'Warm up first.')).toBe(true);
  });

  it('shows notes holding only safety blocks as a banner and the empty Notes card', async () => {
    const page = await open({ notes: 'Red flags: none reported' });
    const banner = byRole(panelOf(page), 'region', 'Safety notes') as HTMLElement;
    const notesCard = byRole(panelOf(page), 'heading', 'Notes')?.closest('[data-slot="card"]') as HTMLElement;

    expect([...banner.querySelectorAll('[data-note-title]')].map((node) => node.textContent)).toEqual(['Red flags']);
    expect(hasText(notesCard, 'No notes')).toBe(true);
    expect(byRole(notesCard, 'button', 'Add notes')).not.toBeNull();
  });

  it('hoists red flags and precautions into the safety banner and leaves the plan in the Notes card', async () => {
    const page = await open({ notes: 'Seen today.\n\nPlan: HEP daily\n\nRed flags: none reported\nPrecautions: no deep squats' });
    const banner = byRole(panelOf(page), 'region', 'Safety notes') as HTMLElement;
    const notesCard = byRole(panelOf(page), 'heading', 'Notes')?.closest('[data-slot="card"]') as HTMLElement;

    expect([...banner.querySelectorAll('[data-note-title]')].map((node) => node.textContent)).toEqual(['Red flags', 'Precautions']);
    expect([...notesCard.querySelectorAll('[data-note-title]')].map((node) => node.textContent)).toEqual(['Plan']);
    expect(hasText(notesCard, 'Seen today.')).toBe(true);
    expect(hasText(notesCard, 'none reported')).toBe(false);
    expect(panelHeadings(page)).not.toContain('Red flags');
    expect(panelHeadings(page)).not.toContain('Plan');
  });

  it('puts the safety banner before To do on a narrow screen and before Pain trend from 1024px', async () => {
    const narrow = await open({ notes: 'Red flags: none reported', diagnose: null });
    const todo = byRole(panelOf(narrow), 'heading', 'To do') as HTMLElement;
    const narrowBanner = byRole(panelOf(narrow), 'region', 'Safety notes') as HTMLElement;
    expect(narrowBanner.compareDocumentPosition(todo) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    narrow.unmount();

    restoreMedia = mockMedia(['(min-width: 1024px)']);
    const wide = await open({ notes: 'Red flags: none reported' });
    const trend = byRole(panelOf(wide), 'heading', 'Pain trend') as HTMLElement;
    const wideBanner = byRole(panelOf(wide), 'region', 'Safety notes') as HTMLElement;
    expect(wideBanner.compareDocumentPosition(trend) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  });

  it('titles a precautions alias as typed in the banner', async () => {
    const page = await open({ notes: 'Contraindications: no ultrasound' });
    const banner = byRole(panelOf(page), 'region', 'Safety notes') as HTMLElement;

    expect([...banner.querySelectorAll('[data-note-title]')].map((node) => node.textContent)).toEqual(['Contraindications']);
  });

  it('opens the notes form from the banner Edit and saves the same payload', async () => {
    const page = await open({ notes: 'Red flags: none reported' }, URL, { 'PUT /physio/patients/:id/cases/:case/notes': ok });

    await press(byRole(page.root, 'button', 'Edit safety notes') as HTMLElement);
    const notes = await dialogTitled(page, 'Edit Notes');
    await typeInto(byLabel(notes, 'Notes'), 'Red flags: none');
    await press(byRole(notes, 'button', 'Save notes'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/notes'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/notes')?.data).toEqual({ notes: 'Red flags: none' });
  });

  it('offers no banner Edit on a closed case, and keeps discharge alerts tinted in place with no banner', async () => {
    const page = await open({ ...CLOSED, notes: 'Red flags: none reported', discharge_summary: 'Plan: rest\n\nRed flags: none' });

    expect(byRole(page.root, 'button', 'Edit safety notes')).toBeNull();
    const card = byRole(panelOf(page), 'heading', 'Discharge summary')?.closest('[data-slot="card"]') as HTMLElement;
    expect(card.querySelector('[data-note-block="red_flags"]')?.hasAttribute('data-note-alert')).toBe(true);
    expect(card.querySelector('[data-note-block="plan"]')?.hasAttribute('data-note-alert')).toBe(false);
    expect(allByRole(panelOf(page), 'region', 'Safety notes')).toHaveLength(1);
  });

  it('always shows the discharge card; an open case with none offers Add', async () => {
    const openNone = await open();
    expect(panelHeadings(openNone)).toContain('Discharge summary');
    expect(hasText(openNone.root, 'No discharge summary')).toBe(true);
    expect(byRole(openNone.root, 'button', 'Edit discharge summary')).toBeNull();
    await press(byRole(openNone.root, 'button', 'Add discharge summary') as HTMLElement);
    await dialogTitled(openNone, 'Edit Discharge Summary');
    openNone.unmount();

    const openWritten = await open({ discharge_summary: 'Back to sport.' });
    expect(panelHeadings(openWritten)).toContain('Discharge summary');
    expect(hasText(panelOf(openWritten), 'Back to sport.')).toBe(true);
    expect([...openWritten.root.querySelectorAll('[data-slot="badge"]')].some((badge) => badge.textContent === 'Draft')).toBe(true);
    expect(allByRole(openWritten.root, 'button', 'Edit discharge summary')).toHaveLength(1);
    await press(byRole(openWritten.root, 'button', 'View discharge summary'));
    expect(byRole(openWritten.root, 'button', 'Hide discharge summary')?.getAttribute('aria-expanded')).toBe('true');
    await press(byRole(openWritten.root, 'button', 'Hide discharge summary'));
    expect(byRole(openWritten.root, 'button', 'View discharge summary')).not.toBeNull();
    openWritten.unmount();

    const twoSentences = await open({ discharge_summary: 'Back to sport. Review in six weeks.' });
    expect(hasText(panelOf(twoSentences), 'Back to sport.')).toBe(true);
    expect(hasText(panelOf(twoSentences), 'Review in six weeks.')).toBe(false);
    await press(byRole(twoSentences.root, 'button', 'View discharge summary'));
    expect(hasText(panelOf(twoSentences), 'Review in six weeks.')).toBe(true);
    twoSentences.unmount();

    const closedNone = await open(CLOSED);
    expect(panelHeadings(closedNone)).toContain('Discharge summary');
    expect(hasText(panelOf(closedNone), 'No discharge summary')).toBe(true);
    expect(byRole(closedNone.root, 'button', 'Add discharge summary')).toBeNull();
    closedNone.unmount();

    const closedWritten = await open({ ...CLOSED, discharge_summary: 'Back to sport.' });
    expect(hasText(panelOf(closedWritten), 'Back to sport.')).toBe(true);
    expect([...closedWritten.root.querySelectorAll('[data-slot="badge"]')].some((badge) => badge.textContent === 'Draft')).toBe(false);
    expect(byRole(closedWritten.root, 'button', 'View discharge summary')).toBeNull();
  });

  it('shows the edit buttons only while the case is open', async () => {
    const openCase = await open({ discharge_summary: 'Back to sport.', cause: null });
    for (const name of ['Edit notes', 'Edit discharge summary', 'Edit pain map', 'Add cause']) {
      expect(byRole(openCase.root, 'button', name), name).not.toBeNull();
    }
    expect(menuItems(await more(openCase))).toContain('Edit case details');
    expect(allByRole(openCase.root, 'button', 'Edit pain map')).toHaveLength(1);
    expect(allByRole(openCase.root, 'button', 'View pain map')).toHaveLength(1);
    openCase.unmount();

    const closed = await open({ ...CLOSED, discharge_summary: 'Back to sport.', cause: null });
    for (const name of ['Edit notes', 'Edit discharge summary', 'Edit pain map', 'Add cause']) {
      expect(byRole(closed.root, 'button', name), name).toBeNull();
    }
    expect(menuItems(await more(closed))).not.toContain('Edit case details');
    expect(byRole(closed.root, 'button', 'View pain map')).not.toBeNull();
  });

  it('saves the pain map from its modal, and shows it read-only on a closed case', async () => {
    const point = { x: 0.5, y: 0.5, severity: 'mild' };
    const page = await open({ pain_points: [point] }, URL, { 'PUT /physio/patients/:id/cases/:case/pain-map': ok });

    expect(hasText(panelOf(page), '1 point marked')).toBe(true);
    expect(hasText(panelOf(page), 'Mild')).toBe(true);
    await press(byRole(page.root, 'button', 'Edit pain map'));
    const dialog = await dialogTitled(page, 'Pain Map');
    expect(hasText(dialog, '1 point marked')).toBe(true);
    await press(byRole(dialog, 'button', 'Clear all'));
    await press(byRole(dialog, 'button', 'Save'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/pain-map'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/pain-map')?.url).toBe(`${BASE}/pain-map`);
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/pain-map')?.data).toEqual({ points: [] });
    page.unmount();

    const closed = await open({ ...CLOSED, pain_points: [point] });
    await press(byRole(closed.root, 'button', 'View pain map'));
    const readOnly = await dialogTitled(closed, 'Pain Map');
    expect(byRole(readOnly, 'button', 'Save')).toBeNull();
    expect(byRole(readOnly, 'button', 'Clear all')).toBeNull();
    expect(byRole(readOnly, 'button', 'Close')).not.toBeNull();
  });

  it('captions an empty pain map "Not yet assessed"', async () => {
    const page = await open();

    expect(hasText(panelOf(page), 'Not yet assessed')).toBe(true);
  });
});

describe('physio case: Sessions', () => {
  const sessionsUrl = `${URL}&tab=sessions`;
  const SPLIT = ['(min-width: 1280px)', '(min-width: 1024px)'];
  const ROW_2 = '#2, May 9, 2026, 30 min, Pain before 4, after 2';
  const ROW_1 = '#1, May 2, 2026, 45 min, Pain before 6, after 3';

  const list = (page: Page) => byRole(page.root, 'list', 'Sessions');
  const rows = (page: Page) => allByRole(list(page) as HTMLElement, 'button');
  const current = (page: Page) => rows(page).filter((row) => row.getAttribute('aria-current') === 'true').map(nameOf);
  const heading = (page: Page, id: string) => byRole(page.root, 'heading', `Session ${id}`);
  const bar = (page: Page) => byRole(page.root, 'navigation', 'Session navigation');

  it('lists the sessions newest first, each row one button (number, date, duration, pain), with no heading and no second Add session', async () => {
    const page = await open({}, sessionsUrl);

    expect(panelHeadings(page)).toEqual([]);
    expect(rows(page).map(nameOf)).toEqual([ROW_2, ROW_1]);
    expect(textOf(rows(page)[0])).toContain('#2');
    expect(textOf(rows(page)[0])).toContain('May 9, 2026');
    expect(textOf(rows(page)[0])).toContain('30 min');
    expect(textOf(rows(page)[1])).toContain('45 min');
    expect(current(page)).toEqual([]);
    expect(byRole(page.root, 'table', 'Sessions')).toBeNull();
    expect(allByRole(panelOf(page), 'button', 'Add session')).toHaveLength(0);
    expect(allByRole(page.root, 'button', 'Add session')).toHaveLength(1);
    expect(allByRole(page.root, 'button', /^Open session/)).toEqual([]);
  });

  it('says there are no sessions yet, with the one Add session of the empty state on an open case only', async () => {
    const page = await open({ sessions: [] }, sessionsUrl);

    expect(hasText(page.root, 'No sessions yet')).toBe(true);
    expect(hasText(page.root, 'Add the first session to start tracking progress.')).toBe(true);
    expect(list(page)).toBeNull();
    expect(allByRole(panelOf(page), 'button', 'Add session')).toHaveLength(1);
    page.unmount();

    const closed = await open({ ...CLOSED, sessions: [] }, sessionsUrl);
    expect(byRole(closed.root, 'button', 'Add session')).toBeNull();
  });

  it('shows the empty state across the tab from 1280px too, and picks nothing', async () => {
    restoreMedia = mockMedia(SPLIT);
    const page = await open({ sessions: [] }, sessionsUrl);

    expect(hasText(panelOf(page), 'No sessions yet')).toBe(true);
    expect(list(page)).toBeNull();
    expect(param(page, 'session_id')).toBeNull();
  });

  it('keeps the rows on a closed case, with no Add session', async () => {
    const page = await open(CLOSED, sessionsUrl);

    expect(byRole(page.root, 'button', 'Add session')).toBeNull();
    expect(rows(page)).toHaveLength(2);
  });

  describe('below 1280px: one pane at a time', () => {
    it('does not pick a session by itself', async () => {
      const page = await open({}, sessionsUrl);
      await waitFor(() => page.api.last(DOCS));

      expect(param(page, 'session_id')).toBeNull();
      expect(byRole(page.root, 'region', 'Session panel')).toBeNull();
    });

    it('opens a row as the session alone, under Back to sessions and previous / next, and focuses its heading', async () => {
      const page = await open({}, sessionsUrl);

      await press(byRole(page.root, 'button', ROW_2));
      expect(param(page, 'session_id')).toBe('s2');
      expect(param(page, 'tab')).toBe('sessions');
      await waitFor(() => byRole(page.root, 'region', 'Session panel'));
      expect(panel.props.at(-1)).toMatchObject({ patientId: PID, caseId: CID, sessionId: 's2', caseClosed: false });
      expect(list(page)).toBeNull();
      await waitFor(() => document.activeElement === heading(page, 's2') || null, 'focus on the session heading');

      const nav = bar(page) as HTMLElement;
      expect(allByRole(nav, 'button').map(nameOf)).toEqual(['Back to sessions', 'Previous session', 'Next session']);
      expect((byRole(nav, 'button', 'Previous session') as HTMLButtonElement).disabled).toBe(false);
      expect((byRole(nav, 'button', 'Next session') as HTMLButtonElement).disabled).toBe(true);
    });

    it('steps to the previous (older) and next (newer) session, disabled at the ends, without adding history', async () => {
      const page = await open({}, sessionsUrl);
      await press(byRole(page.root, 'button', ROW_2));
      await waitFor(() => heading(page, 's2'));

      await press(byRole(page.root, 'button', 'Previous session'));
      await waitFor(() => heading(page, 's1'), 'the older session');
      expect(param(page, 'session_id')).toBe('s1');
      expect((byRole(page.root, 'button', 'Previous session') as HTMLButtonElement).disabled).toBe(true);
      expect((byRole(page.root, 'button', 'Next session') as HTMLButtonElement).disabled).toBe(false);
      await waitFor(() => document.activeElement === heading(page, 's1') || null, 'focus on the new heading');

      await press(byRole(page.root, 'button', 'Next session'));
      await waitFor(() => heading(page, 's2'), 'the newer session');

      // Back from a session returns to the list: previous / next replaced the entry the row opened.
      await page.visit(-1 as unknown as string);
      await waitFor(() => list(page), 'the list again');
      expect(param(page, 'session_id')).toBeNull();
      expect(param(page, 'tab')).toBe('sessions');
    });

    it('goes back to the list with Back to sessions, focus on the row it came from', async () => {
      const page = await open({}, `${sessionsUrl}&session_id=s1`);
      await waitFor(() => heading(page, 's1'));

      await press(byRole(page.root, 'button', 'Back to sessions'));
      await waitFor(() => list(page), 'the list');
      expect(param(page, 'session_id')).toBeNull();
      expect(byRole(page.root, 'region', 'Session panel')).toBeNull();
      expect(document.activeElement).toBe(byRole(page.root, 'button', ROW_1));
    });

    it('focuses the heading of a ?session_id deep link, and finds the open row by case ordinal for a stale id', async () => {
      const page = await open({}, `${URL}&session_id=stale-encrypted-id`, {
        'GET /physio/patients/:id/cases/:case/sessions/:session': { data: { id: 'stale-encrypted-id', case_ordinal: 2 } },
      });

      await waitFor(() => document.activeElement === heading(page, 'stale-encrypted-id') || null, 'focus on the heading');
      await waitFor(() => (byRole(page.root, 'button', 'Previous session') as HTMLButtonElement | null)?.disabled === false || null, 'the ordinal-matched position');
      expect((byRole(page.root, 'button', 'Next session') as HTMLButtonElement).disabled).toBe(true);
    });
  });

  describe('from 1280px: list and session side by side', () => {
    it('opens the latest session when none is in the URL, replacing the URL entry, without moving focus', async () => {
      restoreMedia = mockMedia(SPLIT);
      const page = await open();

      await page.visit(sessionsUrl);
      await waitFor(() => param(page, 'session_id') === 's2' || null, 'the latest session picked');
      await waitFor(() => heading(page, 's2'));
      expect(current(page)).toEqual([ROW_2]);
      expect(list(page)).not.toBeNull();
      expect(bar(page)).toBeNull();
      expect(document.activeElement).not.toBe(heading(page, 's2'));

      // Replaced, not pushed: Back leaves the Sessions tab.
      await page.visit(-1 as unknown as string);
      await waitFor(() => selectedTab(page) === 'Overview' || null, 'the Overview tab');
    });

    it('opens another row beside the list and marks it current, without moving focus', async () => {
      restoreMedia = mockMedia(SPLIT);
      const page = await open({}, sessionsUrl);
      await waitFor(() => heading(page, 's2'));

      // Split view keeps list and panel in place, so neither a pick nor the open row again scrolls or focuses (2f3cf57b7).
      await press(byRole(page.root, 'button', ROW_1));
      await waitFor(() => heading(page, 's1'));
      expect(param(page, 'session_id')).toBe('s1');
      expect(current(page)).toEqual([ROW_1]);
      expect(document.activeElement).not.toBe(heading(page, 's1'));

      // The open row again changes nothing: no new history entry, no remount, no focus move.
      const mounts = panel.props.length;
      await press(byRole(page.root, 'button', ROW_1));
      expect(document.activeElement).not.toBe(heading(page, 's1'));
      expect(param(page, 'session_id')).toBe('s1');
      expect(panel.props.length - mounts).toBeLessThanOrEqual(1);
    });

    it('marks the open row by case ordinal when the URL id is a stale encrypted one', async () => {
      restoreMedia = mockMedia(SPLIT);
      const page = await open({}, `${URL}&session_id=stale-encrypted-id`, {
        'GET /physio/patients/:id/cases/:case/sessions/:session': { data: { id: 'stale-encrypted-id', case_ordinal: 2 } },
      });

      await waitFor(() => current(page).length > 0 || null, 'the ordinal-matched row');
      expect(current(page)).toEqual([ROW_2]);
      expect(param(page, 'session_id')).toBe('stale-encrypted-id');
    });
  });

  it('opens the session from a ?session_id link, passing the closed flag', async () => {
    const page = await open(CLOSED, `${URL}&tab=sessions&session_id=s1`);

    await waitFor(() => byRole(page.root, 'region', 'Session panel'));
    expect(panel.props.at(-1)).toMatchObject({ sessionId: 's1', caseClosed: true });
    expect(selectedTab(page)).toBe('Sessions 2');
  });

  it('does not refetch the case itself when the panel reports a change or a delete (the session writes update its cache), and clears the selection on a delete', async () => {
    const page = await open({}, `${URL}&tab=sessions&session_id=s1`);
    await waitFor(() => byRole(page.root, 'region', 'Session panel'));
    const props = panel.props.at(-1) as { onChanged: () => void; onDeleted: () => void };
    const before = page.api.calls(CASE).length;

    props.onChanged();
    props.onDeleted();
    await waitFor(() => param(page, 'session_id') === null || null, 'the selection cleared');
    expect(page.api.calls(CASE).length).toBe(before);
    expect(param(page, 'tab')).toBe('sessions');
  });

  describe('unsaved edits in the session', () => {
    const ask = (page: Page) => dialogTitled(page, 'Discard unsaved changes?');
    const prompts = (page: Page) => allByRole(page.root, 'alertdialog', 'Discard unsaved changes?');

    it('asks before opening another row (from 1280px): Keep editing stays, Discard switches, once', async () => {
      restoreMedia = mockMedia(SPLIT);
      panel.dirty = true;
      const page = await open({}, `${URL}&tab=sessions&session_id=s1`);
      await waitFor(() => heading(page, 's1'));

      await press(byRole(page.root, 'button', ROW_2));
      await press(byRole(await ask(page), 'button', 'Keep editing'));
      await waitForGone(() => byRole(page.root, 'alertdialog'), 'the prompt');
      expect(param(page, 'session_id')).toBe('s1');

      await press(byRole(page.root, 'button', ROW_2));
      await press(byRole(await ask(page), 'button', 'Discard'));
      await waitFor(() => param(page, 'session_id') === 's2' || null, 'the new selection');
      await waitForGone(() => byRole(page.root, 'alertdialog'), 'the prompt, not asked again');
    });

    it('asks before previous, next and Back to sessions', async () => {
      panel.dirty = true;
      const page = await open({}, `${URL}&tab=sessions&session_id=s2`);
      await waitFor(() => heading(page, 's2'));

      await press(byRole(page.root, 'button', 'Previous session'));
      await press(byRole(await ask(page), 'button', 'Keep editing'));
      await waitForGone(() => byRole(page.root, 'alertdialog'), 'the prompt');
      expect(param(page, 'session_id')).toBe('s2');

      await press(byRole(page.root, 'button', 'Back to sessions'));
      await press(byRole(await ask(page), 'button', 'Keep editing'));
      await waitForGone(() => byRole(page.root, 'alertdialog'), 'the prompt');
      expect(param(page, 'session_id')).toBe('s2');

      await press(byRole(page.root, 'button', 'Previous session'));
      await press(byRole(await ask(page), 'button', 'Discard'));
      await waitFor(() => param(page, 'session_id') === 's1' || null, 'the older session');
      await waitForGone(() => byRole(page.root, 'alertdialog'), 'the prompt, not asked again');

      await press(byRole(page.root, 'button', 'Back to sessions'));
      await press(byRole(await ask(page), 'button', 'Discard'));
      await waitFor(() => list(page), 'the list');
      expect(prompts(page)).toHaveLength(0);
    });

    it('asks before the browser Back leaves the session: Keep editing stays, Discard goes back to the list', async () => {
      const page = await open({}, sessionsUrl);
      // The panel mounts with unsaved edits.
      panel.dirty = true;
      await press(byRole(page.root, 'button', ROW_2));
      await waitFor(() => heading(page, 's2'));

      await page.visit(-1 as unknown as string);
      await press(byRole(await ask(page), 'button', 'Keep editing'));
      await waitForGone(() => byRole(page.root, 'alertdialog'), 'the prompt');
      expect(param(page, 'session_id')).toBe('s2');
      expect(heading(page, 's2')).not.toBeNull();

      await page.visit(-1 as unknown as string);
      await press(byRole(await ask(page), 'button', 'Discard'));
      await waitFor(() => list(page), 'back on the list');
      expect(param(page, 'session_id')).toBeNull();
      expect(prompts(page)).toHaveLength(0);
    });
  });
});

describe('physio case: Add session', () => {
  it('opens with pain scores unset and sends every field, then opens the new session on the Sessions tab', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/sessions': { data: { id: 's9' } } });

    await press(byRole(page.root, 'button', 'Add session'));
    const dialog = await dialogTitled(page, 'Add session');
    expect(hasText(dialog, 'New Session')).toBe(false);
    expect(hasText(dialog, 'Log Session')).toBe(false);
    const now = new Date();
    const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    expect(dialog.querySelector('input[type="hidden"]')).toBeNull();
    expect((byLabel(dialog, 'Duration (minutes)') as HTMLInputElement).value).toBe('45');
    const scores = (side: string) => dialog.querySelector('#log-session-pain-' + side)!;
    expect(scores('before').querySelector('[aria-pressed=true]')).toBeNull();
    await press(byRole(scores('before'), 'button', '0'));
    expect(textOf(scores('before'))).toContain('0/10');
    expect(allByRole(dialog, 'option').map((option) => option.textContent)).toContain('Excellent progress');

    await typeInto(byLabel(dialog, 'Duration (minutes)'), '50');
    await choose(byLabel(dialog, 'Progression evaluation'), 'Improving');
    await press(byRole(scores('before'), 'button', '7'));
    await press(byRole(scores('after'), 'button', '3'));
    await typeInto(byLabel(dialog, 'Notes'), 'Good range');
    await typeInto(byLabel(dialog, 'Feedback'), 'Felt easier');
    await press(byRole(dialog, 'button', 'Save session'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/sessions'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/sessions')?.url).toBe(`${BASE}/sessions`);
    expect(page.api.last('POST /physio/patients/:id/cases/:case/sessions')?.data).toEqual({
      date: today,
      duration: 50,
      progression: 'Improving',
      pain_before: 7,
      pain_after: 3,
      notes: 'Good range',
      feedback: 'Felt easier',
    });
    await waitFor(() => param(page, 'session_id') === 's9' || null, 'session_id in the URL');
    expect(param(page, 'tab')).toBe('sessions');
  });

  it('opens from the empty Sessions tab too, and keeps the modal open with the server messages on a 422', async () => {
    const page = await open({ sessions: [] }, `${URL}&tab=sessions`, { 'POST /physio/patients/:id/cases/:case/sessions': invalid({ date: ['The date is required.'] }) });

    await press(byRole(panelOf(page), 'button', 'Add session'));
    const dialog = await dialogTitled(page, 'Add session');
    await press(byRole(dialog, 'button', 'Save session'));

    await waitFor(() => hasText(dialog, 'The date is required.'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/sessions')?.data).toMatchObject({
      pain_before: null,
      pain_after: null,
    });
    expect(byRole(page.root, 'dialog', 'Add session')).not.toBeNull();
  });
});

describe('physio case: Assessments', () => {
  const assessmentsUrl = `${URL}&tab=assessments`;
  const ENTRY = 'GET /physio/patients/:id/cases/:case/templates/:entry';
  const SAVE = 'PUT /physio/patients/:id/cases/:case/templates/:entry';
  const PROGRESS = 'GET /physio/patients/:id/cases/:case/progress';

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

  const JOINTS = ['neck', 'shoulder', 'elbow', 'wrist', 'hip', 'knee', 'ankle'];
  const label = (key: string) => key.charAt(0).toUpperCase() + key.slice(1);
  const ROM_SCHEMA = {
    pages: [{
      elements: [{
        type: 'matrixdropdown',
        name: 'field_9',
        columns: [{ name: 'left', title: 'Left', min: 0, max: 360 }, { name: 'right', title: 'Right', min: 0, max: 360 }],
        rows: JOINTS.map((value) => ({ value, text: label(value) })),
      }],
    }],
  };
  const ROM_ROWS = [
    { id: 'r2', name: 'ROM Assessment', filled: false, assigned_at_label: 'Dec 29, 2026', filled_at_label: null },
    { id: 'r1', name: 'ROM Assessment', filled: true, assigned_at_label: 'Dec 28, 2026', filled_at_label: 'Dec 28, 2026 8:58 PM' },
  ];
  const series = (unit: string, entries: unknown[]) => ({
    available: entries.length > 0,
    template_name: 'ROM Assessment',
    rows: JOINTS.map((key) => ({ key, label: label(key) })),
    columns: [{ key: 'left', label: 'Left' }, { key: 'right', label: 'Right' }],
    min: 0,
    max: 360,
    unit,
    entries,
  });
  const progress = {
    data: {
      pain: {},
      rom: series('°', [{ filled_at: '2026-12-28T20:58:00+00:00', date: '2026-12-28', date_label: 'Dec 28', session_ordinal: null, values: { neck: { left: 70, right: 72 }, knee: { left: 95, right: 135 } } }]),
      strength: series('/5', []),
    },
  };
  const romRoutes = {
    [PROGRESS]: progress,
    [ENTRY]: (request: { url: string }) => request.url.endsWith('/r1')
      ? entry({ id: 'r1', name: 'ROM Assessment', filled: true, filled_at: '2026-12-28T20:58:00+00:00', filled_at_label: 'Dec 28, 2026 8:58 PM', schema: ROM_SCHEMA, answers: { field_9: { neck: { left: '70', right: '72' }, knee: { left: '95', right: '135' } } } })
      : entry({ id: 'r2', name: 'ROM Assessment', assigned_at_label: 'Dec 29, 2026', schema: ROM_SCHEMA, answers: [] }),
  };

  const list = (page: Page) => byRole(panelOf(page), 'list', 'Assigned assessments') as HTMLElement;
  const rows = (page: Page) => allByRole(list(page), 'button');
  const current = (page: Page) => rows(page).find((row) => row.getAttribute('aria-current') === 'true');

  it('lists the assigned templates on the side with one status each, and opens the newest pending one ready to fill', async () => {
    const page = await open({ assessments: ASSESSMENTS }, assessmentsUrl, { [ENTRY]: entry() });

    expect(textOf(panelOf(page))).toContain('1 filled · 1 pending');
    expect(rows(page).map(textOf)).toEqual(['Knee examAssigned May 1, 2026Pending', 'Pain scaleFilled May 3, 2026Filled']);
    expect(textOf(current(page))).toContain('Knee exam');
    expect(byRole(panelOf(page), 'heading', 'Knee exam')?.tagName).toBe('H2');
    await waitFor(() => byRole(panelOf(page), 'button', 'Save assessment'), 'the open form');
    expect(byRole(panelOf(page), 'button', 'Delete Knee exam, assigned May 1, 2026')).not.toBeNull();
    expect(byRole(panelOf(page), 'button', 'Assign template')).not.toBeNull();
    expect(byRole(panelOf(page), 'table', 'Assessments')).toBeNull();
    expect(panelOf(page).querySelector('img[alt="Pain map body chart"]')).toBeNull();
    expect(page.api.last(ENTRY)?.url).toBe(`${BASE}/templates/a1`);
  });

  it('shows a filled template read-only until Edit answers, and Cancel goes back to reading', async () => {
    const page = await open({ assessments: ASSESSMENTS }, assessmentsUrl, {
      [ENTRY]: (request: { url: string }) => request.url.endsWith('/a2') ? entry({ id: 'a2', name: 'Pain scale', filled: true, filled_at_label: 'May 3, 2026', answers: { field_1: 'Swollen' } }) : entry(),
    });

    await press(rows(page)[1]);
    await waitFor(() => page.api.last(ENTRY)?.url.endsWith('/a2') || null, 'the filled entry');
    expect(textOf(current(page))).toContain('Pain scale');
    const edit = await waitFor(() => byRole(panelOf(page), 'button', 'Edit answers'), 'Edit answers');
    expect(byRole(panelOf(page), 'button', 'Save assessment')).toBeNull();
    await press(edit);
    await waitFor(() => byRole(panelOf(page), 'button', 'Save assessment'));
    await press(byRole(panelOf(page), 'button', 'Cancel'));
    await waitFor(() => byRole(panelOf(page), 'button', 'Edit answers'));
  });

  it('says no template is assigned yet, with Assign template', async () => {
    const page = await open({}, assessmentsUrl);

    expect(hasText(page.root, 'No templates assigned yet.')).toBe(true);
    expect(allByRole(panelOf(page), 'button', 'Assign template')).toHaveLength(1);
  });

  it('offers no writes on a closed case: no Assign, Delete or Edit, and a pending form says to reopen the case', async () => {
    const page = await open({ ...CLOSED, assessments: ASSESSMENTS }, assessmentsUrl, { [ENTRY]: entry({ read_only: true }) });

    await waitFor(() => hasText(panelOf(page), 'Not filled. Reopen the case to fill it.') || null, 'the closed note');
    expect(byRole(page.root, 'button', 'Assign template')).toBeNull();
    expect(byRole(page.root, 'button', /^Delete /)).toBeNull();
    expect(byRole(page.root, 'button', 'Save assessment')).toBeNull();
    expect(byRole(page.root, 'button', 'Edit answers')).toBeNull();
  });

  it('assigns with one button and opens the new form in place, ready to fill', async () => {
    const page = await open({ assessments: ASSESSMENTS }, assessmentsUrl, {
      'POST /physio/patients/:id/cases/:case/templates': ok,
      [ENTRY]: entry(),
    });
    await press(byRole(page.root, 'button', 'Assign template'));
    const dialog = await dialogTitled(page, 'Assign template');
    expect(allByRole(dialog, 'button').map(nameOf).filter((name) => name.startsWith('Assign'))).toEqual(['Assign']);
    await press(byRole(dialog, 'combobox', 'Select a template'));
    await press(await waitFor(() => byRole(page.root, 'option', 'Knee exam'), 'the option'));
    await press(byRole(dialog, 'button', 'Assign'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/templates'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/templates')?.url).toBe(`${BASE}/templates`);
    expect(page.api.last('POST /physio/patients/:id/cases/:case/templates')?.data).toEqual({ template_id: 't1' });
    await waitForGone(() => byRole(page.root, 'dialog', 'Assign template'));
    await waitFor(() => byRole(panelOf(page), 'button', 'Save assessment'));
    expect(textOf(current(page))).toContain('Knee exam');
    expect(page.api.last(ENTRY)?.url).toBe(`${BASE}/templates/a1`);
    expect(param(page, 'tab')).toBe('assessments');
  });

  it('opens on the Assessments tab with the assign dialog from ?action=assign, then drops the parameter', async () => {
    const page = await render(`${URL}&action=assign`);

    await dialogTitled(page, 'Assign template');
    await waitFor(() => !page.location().search.includes('action') || null, 'the parameter dropped');
    expect(param(page, 'tab')).toBe('assessments');
    expect(selectedTab(page)).toBe('Assessments');
  });

  it('fills a template in place and saves the whole answers object', async () => {
    const page = await open({ assessments: ASSESSMENTS }, assessmentsUrl, { [ENTRY]: entry(), [SAVE]: ok });

    await waitFor(() => panelOf(page).querySelector('input[type="text"], textarea'), 'the survey');
    await press(byRole(panelOf(page), 'button', 'Save assessment'));

    await waitFor(() => page.api.last(SAVE));
    expect(page.api.last(SAVE)?.url).toBe(`${BASE}/templates/a1`);
    expect(page.api.last(SAVE)?.data).toEqual({ answers: {} });
  });

  it('fills a ROM grid as a table: the previous values, the live gap and count, Clear, and numbers in the saved answer', async () => {
    const page = await open({ assessments: ROM_ROWS }, assessmentsUrl, { ...romRoutes, [SAVE]: ok });
    const cell = (name: string) => byRole(panelOf(page), 'textbox', name) as HTMLInputElement;

    await waitFor(() => cell('Knee, Left'), 'the grid');
    await waitFor(() => hasText(panelOf(page), 'was 95°') || null, 'the previous values');
    expect(cell('Knee, Left').getAttribute('aria-describedby')).not.toBeNull();
    expect(hasText(panelOf(page), '0 of 14')).toBe(true);
    expect(hasText(panelOf(page), '14 left. Blanks can be saved.')).toBe(true);

    await typeInto(cell('Knee, Left'), '110');
    await typeInto(cell('Knee, Right'), '135');
    expect(hasText(panelOf(page), '2 of 14')).toBe(true);
    expect(textOf(panelOf(page))).toContain('Knee 25°');
    expect(panelOf(page).querySelector('[data-notable]')?.textContent).toBe('25°');
    expect(textOf(current(page))).toContain('Unsaved');

    await press(byRole(panelOf(page), 'button', 'Clear'));
    expect(cell('Knee, Left').value).toBe('');
    await typeInto(cell('Hip, Left'), '118');
    await typeInto(cell('Hip, Right'), '120');
    await press(byRole(panelOf(page), 'button', 'Save assessment'));

    await waitFor(() => page.api.last(SAVE));
    expect(page.api.last(SAVE)?.url).toBe(`${BASE}/templates/r2`);
    expect(page.api.last(SAVE)?.data).toEqual({ answers: { field_9: { hip: { left: 118, right: 120 } } } });
  });

  it('reads a filled ROM grid with its facts: assigned, measured and the widest gap, tinted when notable', async () => {
    const page = await open({ assessments: ROM_ROWS }, assessmentsUrl, romRoutes);

    await press(rows(page)[1]);
    await waitFor(() => byRole(panelOf(page), 'button', 'Edit answers'), 'the filled grid');
    const table = byRole(panelOf(page), 'table') as HTMLElement;
    expect(allByRole(table, 'row').map((row) => textOf(row))).toContain('Knee95°135°40°');
    expect(textOf(panelOf(page))).toContain('4 of 14');
    expect(textOf(panelOf(page))).toContain('Knee 40°');
    expect([...panelOf(page).querySelectorAll('[data-notable]')].map((node) => node.textContent)).toEqual(['40°']);
    expect(byRole(panelOf(page), 'textbox')).toBeNull();
    expect(hasText(panelOf(page), 'was 70°')).toBe(false);
  });

  it('asks before leaving unsaved answers for another assessment', async () => {
    const page = await open({ assessments: ROM_ROWS }, assessmentsUrl, romRoutes);
    const cell = await waitFor(() => byRole(panelOf(page), 'textbox', 'Neck, Left'), 'the grid');

    await typeInto(cell, '60');
    await press(rows(page)[1]);
    await press(byRole(await dialogTitled(page, 'Discard unsaved changes?'), 'button', 'Keep editing'));
    expect(textOf(current(page))).toContain('Dec 29, 2026');
    expect((byRole(panelOf(page), 'textbox', 'Neck, Left') as HTMLInputElement).value).toBe('60');

    await press(rows(page)[1]);
    await press(byRole(await dialogTitled(page, 'Discard unsaved changes?'), 'button', 'Discard'));
    await waitFor(() => byRole(panelOf(page), 'button', 'Edit answers'), 'the filled grid');
    expect(textOf(current(page))).toContain('Filled Dec 28, 2026');
  });

  it('has no Compare until a template has two forms with answers', async () => {
    const page = await open({ assessments: ASSESSMENTS }, assessmentsUrl, { [ENTRY]: entry() });

    await waitFor(() => byRole(panelOf(page), 'button', 'Save assessment'), 'the open form');
    expect(byRole(panelOf(page), 'button', 'Compare')).toBeNull();
  });

  it('compares two forms of one template like sessions: other templates and pending forms locked, earlier against later', async () => {
    const COMPARE_ROWS = [
      { id: 'r3', name: 'ROM Assessment', filled: true, assigned_at_label: 'Dec 29, 2026', filled_at_label: 'Dec 29, 2026 9:00 AM' },
      { id: 'r2', name: 'ROM Assessment', filled: false, assigned_at_label: 'Dec 29, 2026', filled_at_label: null },
      { id: 's1', name: 'Muscle Strength Assessment', filled: true, assigned_at_label: 'Dec 19, 2026', filled_at_label: 'Dec 19, 2026 9:00 AM' },
      { id: 'r1', name: 'ROM Assessment', filled: true, assigned_at_label: 'Dec 28, 2026', filled_at_label: 'Dec 28, 2026 8:58 PM' },
    ];
    const rom = (id: string, filledAt: string, label: string, values: Record<string, unknown>) =>
      entry({ id, name: 'ROM Assessment', filled: true, filled_at: filledAt, filled_at_label: label, schema: ROM_SCHEMA, answers: { field_9: values } });
    const page = await open({ assessments: COMPARE_ROWS }, assessmentsUrl, {
      [PROGRESS]: progress,
      [ENTRY]: (request: { url: string }) => request.url.endsWith('/r1')
        ? rom('r1', '2026-12-28T20:58:00+00:00', 'Dec 28, 2026 8:58 PM', { neck: { left: '70', right: '72' }, knee: { left: '95', right: '135' } })
        : request.url.endsWith('/r3')
          ? rom('r3', '2026-12-29T09:00:00+00:00', 'Dec 29, 2026 9:00 AM', { knee: { left: '110', right: '135' } })
          : entry({ id: request.url.split('/').pop(), name: 'ROM Assessment', schema: ROM_SCHEMA, answers: [] }),
    });
    const box = (name: RegExp) => byRole(list(page), 'checkbox', name) as HTMLElement;

    await press(await waitFor(() => byRole(panelOf(page), 'button', 'Compare'), 'Compare'));
    expect(hasText(panelOf(page), 'Select two forms of the same template.')).toBe(true);
    expect(byRole(panelOf(page), 'button', 'Assign template')).toBeNull();
    expect(box(/^Select ROM Assessment, Assigned Dec 29/)?.getAttribute('disabled')).not.toBeNull();
    expect(box(/^Select Muscle Strength/)?.getAttribute('disabled')).toBeNull();

    await press(box(/^Select ROM Assessment, Filled Dec 28/));
    expect(hasText(panelOf(page), 'Pick another ROM Assessment form. Other templates are locked.')).toBe(true);
    expect(box(/^Select Muscle Strength/)?.getAttribute('disabled')).not.toBeNull();
    expect(byRole(panelOf(page), 'button', 'Compare')?.hasAttribute('disabled')).toBe(true);
    await press(box(/^Select ROM Assessment, Filled Dec 29/));
    await press(byRole(panelOf(page), 'button', 'Compare'));

    await waitFor(() => byRole(panelOf(page), 'heading', 'Compare ROM Assessment'), 'the comparison');
    await waitFor(() => hasText(panelOf(page), '3 of 4 values changed') || null, 'the summary');
    const table = byRole(panelOf(page), 'table') as HTMLElement;
    const lines = allByRole(table, 'row').slice(1).map((row) => textOf(row));
    expect(lines).toEqual(['Neck · Left70°——', 'Neck · Right72°——', 'Knee · Left95°110°+15°']);
    expect(textOf(allByRole(table, 'row')[0])).toContain('EarlierDec 28, 2026');
    await press(byRole(panelOf(page), 'switch', 'Show changed rows only'));
    expect(allByRole(table, 'row').slice(1).map((row) => textOf(row))).toContain('Knee · Right135°135°0°');
    expect(rows(page).filter((row) => row.getAttribute('aria-current') === 'true')).toHaveLength(2);

    await press(byRole(panelOf(page), 'button', 'Back to assessment'));
    await waitForGone(() => byRole(panelOf(page), 'heading', 'Compare ROM Assessment'));
  });

  it('deletes an assigned template after confirming', async () => {
    const page = await open({ assessments: ASSESSMENTS }, assessmentsUrl, {
      [ENTRY]: entry(),
      'DELETE /physio/patients/:id/cases/:case/templates/:entry': { data: { deleted: true } },
    });

    await press(await waitFor(() => byRole(panelOf(page), 'button', /^Delete Knee exam/), 'the delete action'));
    const ask = await dialogTitled(page, 'Remove assigned template');
    expect(hasText(ask, 'Knee exam')).toBe(true);
    await press(byRole(ask, 'button', 'Remove template'));

    await waitFor(() => page.api.last('DELETE /physio/patients/:id/cases/:case/templates/:entry'));
    expect(page.api.last('DELETE /physio/patients/:id/cases/:case/templates/:entry')?.url).toBe(`${BASE}/templates/a1`);
  });
});

describe('physio case: Background', () => {
  const backgroundUrl = `${URL}&tab=background`;

  it('shows only the filled referral and activity fields, in clinical order, and counts the empty ones', async () => {
    const page = await open(
      {
        referral: REFERRAL,
        referral_form: REFERRAL_FORM,
        activities: [{ label: 'Personal Activities', value: 'Stairs' }, { label: 'Leisure Activities', value: null }],
        activities_form: { personal: 'Stairs', work: null, leisure: null, devices: null },
      },
      backgroundUrl,
    );
    const text = textOf(panelOf(page));

    expect(panelHeadings(page)).toEqual(['Reason for referral', 'Activities']);
    expect(allByRole(panelOf(page), 'heading').filter((heading) => heading.tagName === 'H3').map(textOf)).toEqual(['Referral']);
    const order = ['Referred by', 'Date of referral', "Referring doctor's diagnosis", 'Chief complaint'].map((label) => text.indexOf(label));
    expect(order.every((position) => position >= 0)).toBe(true);
    expect([...order].sort((a, b) => a - b)).toEqual(order);
    expect(hasText(page.root, 'Dr. Saad')).toBe(true);
    expect(hasText(page.root, 'Apr 20, 2026')).toBe(true);
    expect(hasText(page.root, 'Past medical history')).toBe(false);
    expect(hasText(page.root, 'Personal activities')).toBe(true);
    expect(hasText(page.root, 'Leisure activities')).toBe(false);
    expect(hasText(page.root, '4 fields empty')).toBe(true);
    expect(hasText(page.root, '3 fields empty')).toBe(true);
    expect(byRole(page.root, 'button', 'Add referral details')?.textContent).toBe('Add');
    expect(byRole(page.root, 'button', 'Add activities details')?.textContent).toBe('Add');
  });

  it('shows the referring doctor and date on one facts line, the diagnosis as the lead, and the empty count as a badge', async () => {
    const page = await open({ referral: REFERRAL, referral_form: REFERRAL_FORM }, backgroundUrl);
    const term = (label: string) => [...page.root.querySelectorAll('dt')].find((node) => node.textContent === label);

    expect(term('Referred by')?.nextElementSibling?.textContent).toBe('Dr. Saad');
    expect(term('Date of referral')?.nextElementSibling?.textContent).toBe('Apr 20, 2026');
    expect(term("Referring doctor's diagnosis")?.nextElementSibling?.textContent).toContain('Suspected ACL tear');
    expect(term("Referring doctor's diagnosis")?.closest('[data-slot="case-field"]')).toBe(panelOf(page).querySelector('[data-slot="case-field"]'));
    expect(term("Referring doctor's diagnosis")?.nextElementSibling?.querySelector('[data-case-lead]')).not.toBeNull();
    expect(term('Date of referral')?.closest('[data-slot="case-facts"]')).not.toBeNull();
    expect(panelOf(page).querySelector('[data-slot="case-facts"] svg')).toBeNull();
    for (const slot of ['case-fact-tile', 'case-highlight', 'case-activity-tile']) {
      expect(panelOf(page).querySelector(`[data-slot="${slot}"]`), slot).toBeNull();
    }
    expect([...page.root.querySelectorAll('[data-slot="badge"]')].some((badge) => badge.textContent === '4 fields empty')).toBe(true);
    expect(byRole(page.root, 'button', 'Add referral details')).not.toBeNull();
  });

  it('keeps both sections and a long value whole, with the two sections side by side from 1280px', async () => {
    restoreMedia = mockMedia(['(min-width: 1280px)', '(min-width: 1024px)']);
    const long = 'Knee gave way on the stairs twice last week, with swelling the next morning and pain on kneeling.';
    const page = await open({ referral: [{ label: 'Chief Complaint', value: long }], referral_form: { ...REFERRAL_FORM, note: long } }, backgroundUrl);

    expect(panelHeadings(page)).toEqual(['Reason for referral', 'Activities']);
    expect(hasText(panelOf(page), long)).toBe(true);
  });

  it('lists medication one item per line, puts unknown labels last in Medical history, skips blank values and gives activity rows no icons', async () => {
    const page = await open(
      {
        referral: [
          { label: 'Smoking', value: 'No' },
          { label: 'Medication', value: 'Ibuprofen 400mg; Paracetamol\nOmeprazole' },
          { label: 'Chief Complaint', value: 'Knee gave way' },
          { label: 'Family History', value: '   ' },
        ],
        referral_form: REFERRAL_FORM,
        activities: [{ label: 'Personal Activities', value: 'Stairs' }, { label: 'Leisure Activities', value: 'Cycling' }],
        activities_form: { personal: 'Stairs', work: null, leisure: 'Cycling', devices: null },
      },
      backgroundUrl,
    );
    const terms = [...page.root.querySelectorAll('dt')];
    const term = (label: string) => terms.find((node) => node.textContent === label);

    expect(term('Medication')?.nextElementSibling?.querySelectorAll('li')).toHaveLength(3);
    const smoking = term('Smoking');
    const complaint = term('Chief complaint');
    expect(smoking).toBeDefined();
    expect(complaint).toBeDefined();
    expect(terms.indexOf(smoking!)).toBeGreaterThan(terms.indexOf(complaint!));
    expect(terms.indexOf(smoking!)).toBeGreaterThan(terms.indexOf(term('Medication')!));
    expect(term('Family history')).toBeUndefined();
    expect(term('Medication')?.querySelector('svg')).toBeNull();
    for (const label of ['Personal activities', 'Leisure activities']) {
      expect(term(label)?.querySelector('svg'), label).toBeNull();
    }
    expect(allByRole(panelOf(page), 'heading').filter((heading) => heading.tagName === 'H3').map(textOf)).toEqual(['Referral', 'Medical history']);
  });

  it('orders the activities Work, Personal, Leisure, Assistive devices', async () => {
    const page = await open(
      {
        activities: [
          { label: 'Leisure Activities', value: 'Cycling' },
          { label: 'Personal Activities', value: 'Stairs' },
          { label: 'Occupational / Work Activities', value: 'Desk job' },
          { label: 'Assistive / Adaptive Devices', value: 'Cane' },
        ],
        activities_form: { personal: 'Stairs', work: 'Desk job', leisure: 'Cycling', devices: 'Cane' },
      },
      backgroundUrl,
    );

    expect([...panelOf(page).querySelectorAll('dt')].map((node) => node.textContent)).toEqual([
      'Occupational / work activities',
      'Personal activities',
      'Leisure activities',
      'Assistive / adaptive devices',
    ]);
  });

  it('shows only the Medical history group when the referral has only a medical history field', async () => {
    const page = await open({ referral: [{ label: 'Family History', value: 'Father: ACL' }], referral_form: REFERRAL_FORM }, backgroundUrl);

    expect(allByRole(panelOf(page), 'heading').filter((heading) => heading.tagName === 'H3').map(textOf)).toEqual(['Medical history']);
  });

  it('says what is empty, and Add opens the section form', async () => {
    const page = await open({}, backgroundUrl);

    expect(hasText(page.root, 'No referral details')).toBe(true);
    expect(hasText(page.root, 'No activities details')).toBe(true);
    await press(byRole(page.root, 'button', 'Add referral details'));
    await dialogTitled(page, 'Edit Referral');
  });

  it('offers no Edit or Add on a closed case', async () => {
    const page = await open({ ...CLOSED, referral: REFERRAL, referral_form: REFERRAL_FORM }, backgroundUrl);

    for (const name of ['Edit referral', 'Edit activities', 'Add referral details', 'Add activities details']) {
      expect(byRole(page.root, 'button', name), name).toBeNull();
    }
    expect(hasText(page.root, '4 fields empty')).toBe(true);
  });

  it('edits the referral: all eight fields go, on the current values', async () => {
    const page = await open({ referral: REFERRAL, referral_form: REFERRAL_FORM }, backgroundUrl, { 'PUT /physio/patients/:id/cases/:case/referral': ok });

    await press(byRole(page.root, 'button', 'Edit referral'));
    const referral = await dialogTitled(page, 'Edit Referral');
    expect(hasText(referral, 'Referral and reason for referral apply to this case only.')).toBe(true);
    await typeInto(byLabel(referral, /^Referred by/), 'Dr. Salem');
    await press(byRole(referral, 'button', 'Save changes'));

    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/referral'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/referral')?.url).toBe(`${BASE}/referral`);
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/referral')?.data).toEqual({
      reffered_by: 'Dr. Salem',
      referred_date: '2026-04-20',
      note: 'Knee gave way',
      pmh: '',
      family_history: '',
      general_health_status: '',
      referral_medication: '',
      diagnosis: 'Suspected ACL tear',
    });
  });

  it('edits the activities: all four fields go', async () => {
    const page = await open({ activities_form: { personal: null, work: 'Desk job', leisure: null, devices: null } }, backgroundUrl, { 'PUT /physio/patients/:id/cases/:case/activities': ok });

    await press(byRole(page.root, 'button', 'Edit activities'));
    const activities = await dialogTitled(page, 'Edit Activities');
    await typeInto(byLabel(activities, /^Personal activities/), 'Climbs stairs slowly');
    await press(byRole(activities, 'button', 'Save changes'));

    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/activities'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/activities')?.url).toBe(`${BASE}/activities`);
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/activities')?.data).toEqual({
      activities_personal: 'Climbs stairs slowly',
      activities_work: 'Desk job',
      activities_leisure: '',
      activities_devices: '',
    });
  });
});

describe('physio case: Files', () => {
  it('lists the case documents with Upload document in the head', async () => {
    const page = await open({}, `${URL}&tab=files`, { [DOCS]: docsPayload([DOC]) });

    await waitFor(() => byRole(page.root, 'table', 'Files'), 'the files table');
    expect(panelHeadings(page)).toEqual(['Files']);
    expect(hasText(panelOf(page), 'xray.pdf')).toBe(true);
    expect(byRole(page.root, 'button', 'Download xray.pdf')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Delete xray.pdf')).not.toBeNull();
    expect(byRole(panelOf(page), 'button', 'Upload document')).not.toBeNull();
  });

  it('says there are no files yet, and its Upload document opens the upload dialog', async () => {
    const page = await open({}, `${URL}&tab=files`);

    await waitFor(() => hasText(page.root, 'No files yet.') || null, 'the empty state');
    expect(panelHeadings(page)).toEqual([]);
    expect(allByRole(panelOf(page), 'button', 'Upload document')).toHaveLength(1);
    await press(byRole(panelOf(page), 'button', 'Upload document'));
    await dialogTitled(page, 'Upload document');
  });
});

describe('physio case: case writes', () => {
  it('edits the case from the menu: Filament fields, severity click-to-clear, every caseEdit_ field', async () => {
    const page = await open({}, URL, { 'PUT /physio/patients/:id/cases/:case/info': ok });

    await press(byRole(await more(page), 'menuitem', 'Edit case details'));
    const dialog = await dialogTitled(page, 'Edit Case');
    expect(hasText(dialog, 'Use Close Case to discharge and close this case.')).toBe(true);
    // The same fields as New case and the patient page's Edit case: title and start date too, required.
    expect((byLabel(dialog, /^Case title/) as HTMLInputElement).value).toBe('Knee sprain');
    expect(byLabel(dialog, /^Case title/)?.getAttribute('aria-required')).toBe('true');
    expect(dialog.querySelector('#edit-case-injury-date')?.getAttribute('aria-required')).toBe('true');
    expect(byLabel(dialog, /^Injury type/)).not.toBeNull();
    await typeInto(byLabel(dialog, /^Diagnosis/), 'Grade 3 sprain');
    await choose(byLabel(dialog, /^Status/), 'on_hold');
    await press(byRole(dialog, 'radio', 'Mild'));
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/info'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/info')?.url).toBe(`${BASE}/info`);
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/info')?.data).toEqual({
      title: 'Knee sprain',
      injury_date: '2026-05-01',
      diagnose: 'Grade 3 sprain',
      injury_type: 'Sprain',
      cause: 'Football',
      status: 'on_hold',
      severity: null,
      body_area: 'Knee',
      notes: 'Warm up first.',
      discharge_summary: '',
    });
  });

  it('leaves the start date out of the save for an old case that has none', async () => {
    const page = await open({ injury_date: null }, URL, { 'PUT /physio/patients/:id/cases/:case/info': ok });

    await press(byRole(await more(page), 'menuitem', 'Edit case details'));
    const dialog = await dialogTitled(page, 'Edit Case');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/info'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/info')?.data).not.toHaveProperty('injury_date');
  });

  it('edits the notes and the discharge summary in their own dialogs (6 rows)', async () => {
    const page = await open({ discharge_summary: 'Back to sport.' }, URL, { 'PUT /physio/patients/:id/cases/:case/notes': ok, 'PUT /physio/patients/:id/cases/:case/discharge': ok });

    await press(byRole(page.root, 'button', 'Edit notes'));
    const notes = await dialogTitled(page, 'Edit Notes');
    expect((byLabel(notes, 'Notes') as HTMLTextAreaElement).value).toBe('Warm up first.');
    expect((byLabel(notes, 'Notes') as HTMLTextAreaElement).rows).toBe(6);
    expect(hasText(notes, 'Update clinical notes for this case.')).toBe(true);
    await typeInto(byLabel(notes, 'Notes'), 'Warm up for ten minutes.');
    await press(byRole(notes, 'button', 'Save notes'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/notes'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/notes')?.url).toBe(`${BASE}/notes`);
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/notes')?.data).toEqual({ notes: 'Warm up for ten minutes.' });

    await waitFor(() => !byRole(page.root, 'dialog', 'Edit Notes'), 'the notes dialog to close');
    await press(byRole(page.root, 'button', 'Edit discharge summary'));
    const discharge = await dialogTitled(page, 'Edit Discharge Summary');
    await typeInto(byLabel(discharge, 'Discharge summary'), 'Back to work.');
    await press(byRole(discharge, 'button', 'Save summary'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/discharge'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/discharge')?.url).toBe(`${BASE}/discharge`);
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/discharge')?.data).toEqual({ discharge_summary: 'Back to work.' });
  });

  it('writes the discharge summary from the menu when none exists yet', async () => {
    const page = await open({}, URL, { 'PUT /physio/patients/:id/cases/:case/discharge': ok });

    await press(byRole(await more(page), 'menuitem', 'Discharge summary'));
    const discharge = await dialogTitled(page, 'Edit Discharge Summary');
    expect((byLabel(discharge, 'Discharge summary') as HTMLTextAreaElement).value).toBe('');
    await typeInto(byLabel(discharge, 'Discharge summary'), 'Back to sport.');
    await press(byRole(discharge, 'button', 'Save summary'));
    await waitFor(() => page.api.last('PUT /physio/patients/:id/cases/:case/discharge'));
    expect(page.api.last('PUT /physio/patients/:id/cases/:case/discharge')?.data).toEqual({ discharge_summary: 'Back to sport.' });
  });

  it('closes the case with the Filament copy and an end date that defaults to today', async () => {
    const page = await open({ discharge_summary: 'Back to sport.' }, URL, { 'POST /physio/patients/:id/cases/:case/close': ok });

    await press(byRole(await more(page), 'menuitem', 'Close Case'));
    const dialog = await dialogTitled(page, 'Close case');
    expect(hasText(dialog, 'Closing a case locks sessions, documents, and assessments as read-only.')).toBe(true);
    expect(hasText(dialog, 'This case has no discharge summary yet.')).toBe(false);
    expect(byRole(dialog, 'button', 'Write discharge summary first')).toBeNull();
    await press(byRole(dialog, 'button', 'Close case'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/close'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/close')?.url).toBe(`${BASE}/close`);
    const sent = page.api.last('POST /physio/patients/:id/cases/:case/close')?.data as Record<string, string>;
    expect(Object.keys(sent)).toEqual(['end_date']);
    expect(sent.end_date).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  });

  it('offers "Write discharge summary first" in the close form when the summary is empty, which opens the discharge form', async () => {
    const page = await open();

    await press(byRole(await more(page), 'menuitem', 'Close Case'));
    const dialog = await dialogTitled(page, 'Close case');
    expect(hasText(dialog, 'This case has no discharge summary yet.')).toBe(true);
    await press(byRole(dialog, 'button', 'Write discharge summary first'));

    await dialogTitled(page, 'Edit Discharge Summary');
    await waitForGone(() => byRole(page.root, 'dialog', 'Close case'), 'the close form');
    expect(page.api.calls('POST /physio/patients/:id/cases/:case/close')).toHaveLength(0);
  });

  it('deletes the case only once DELETE is typed exactly, and follows the redirect', async () => {
    const page = await open({}, URL, { 'DELETE /physio/patients/:id/cases/:case': { data: { deleted: true, redirect: '/physio-dashboard/patients' } } });

    await press(byRole(await more(page), 'menuitem', 'Delete Case'));
    const ask = await dialogTitled(page, 'Delete Case');
    expect(hasText(ask, 'This action cannot be undone')).toBe(true);
    const confirm = () => byRole(ask, 'button', 'Delete Case') as HTMLButtonElement;
    expect(confirm().disabled).toBe(true);

    await typeInto(byLabel(ask, 'Confirmation'), 'delete');
    expect(confirm().disabled).toBe(true);
    await typeInto(byLabel(ask, 'Confirmation'), 'DELETE');
    await press(confirm());

    await waitFor(() => page.api.last('DELETE /physio/patients/:id/cases/:case'));
    expect(page.api.last('DELETE /physio/patients/:id/cases/:case')?.url).toBe(BASE);
    expect(page.api.last('DELETE /physio/patients/:id/cases/:case')?.data).toEqual({ confirm: 'DELETE' });
    await waitFor(() => page.location().pathname === '/physio-dashboard/patients');
  });
});

describe('physio case: upload document', () => {
  async function pickFile(dialog: HTMLElement) {
    const input = dialog.querySelector<HTMLInputElement>('input[type="file"]')!;
    const file = new File(['%PDF'], 'referral.pdf', { type: 'application/pdf' });
    Object.defineProperty(input, 'files', { value: [file], configurable: true });
    input.dispatchEvent(new Event('change', { bubbles: true }));
    await waitFor(() => true);
    return file;
  }

  it('uploads a file with its category from the More menu, without a second prompt', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/documents': docsPayload([DOC]) });
    page.api.on(DOCS, docsPayload([DOC]));

    await press(byRole(await more(page), 'menuitem', 'Upload document'));
    const dialog = await dialogTitled(page, 'Upload document');
    expect(hasText(dialog, 'Attach a file to this case.')).toBe(true);
    expect(hasText(dialog, 'PDF, JPG, PNG or WebP, up to 20 MB')).toBe(true);
    expect(dialog.querySelector('input[type="file"]')?.getAttribute('accept')).toBe('.pdf,.jpg,.jpeg,.png,.webp');
    expect(allByRole(dialog, 'option').map((option) => option.textContent)).toEqual(['Select…', 'X-ray', 'MRI / CT scan', 'Lab result', 'Referral letter', 'Insurance document', 'Consent form', 'Progress report', 'Other']);

    const file = await pickFile(dialog);
    await choose(byLabel(dialog, /^Category/), 'Referral letter');
    await press(byRole(dialog, 'button', 'Upload'));

    await waitFor(() => page.api.last('POST /physio/patients/:id/cases/:case/documents'));
    expect(page.api.last('POST /physio/patients/:id/cases/:case/documents')?.url).toBe(`${BASE}/documents`);
    const body = page.api.last('POST /physio/patients/:id/cases/:case/documents')?.data as FormData;
    expect(body.get('file')).toBe(file);
    expect(body.get('category')).toBe('Referral letter');

    await waitForGone(() => byRole(page.root, 'dialog', 'Upload document'));
    expect(byRole(page.root, 'alertdialog', 'Document uploaded')).toBeNull();
    expect(selectedTab(page)).toBe('Overview');
  });

  it('keeps the modal open with the 422 under the file, then closes after success', async () => {
    const page = await open({}, URL, { 'POST /physio/patients/:id/cases/:case/documents': invalid({ file: ['The file may not be greater than 20 MB.'] }) });

    await press(byRole(await more(page), 'menuitem', 'Upload document'));
    const dialog = await dialogTitled(page, 'Upload document');
    await press(byRole(dialog, 'button', 'Upload'));

    await waitFor(() => hasText(dialog, 'The file may not be greater than 20 MB.'));
    expect(byRole(page.root, 'dialog', 'Upload document')).not.toBeNull();

    page.api.on('POST /physio/patients/:id/cases/:case/documents', docsPayload());
    await pickFile(dialog);
    await press(byRole(dialog, 'button', 'Upload'));
    await waitForGone(() => byRole(page.root, 'dialog', 'Upload document'));
    expect(byRole(page.root, 'alertdialog', 'Document uploaded')).toBeNull();
    expect(selectedTab(page)).toBe('Overview');
  });

  it('opens from ?action=upload on the Overview tab and drops the parameter', async () => {
    const page = await render(`${URL}&action=upload`);

    await dialogTitled(page, 'Upload document');
    await waitFor(() => !page.location().search.includes('action') || null, 'the parameter dropped');
    expect(param(page, 'tab')).toBeNull();
    expect(selectedTab(page)).toBe('Overview');
  });

  it('opens on the Files tab with the upload dialog from the old documents link (?section=files&action=upload)', async () => {
    const page = await render(`${URL}&section=files&action=upload`);

    await dialogTitled(page, 'Upload document');
    await waitFor(() => param(page, 'tab') === 'files' || null, 'the Files tab');
    expect(page.location().search).not.toContain('action');
    expect(page.location().search).not.toContain('section');
  });
});

describe('physio case: customize layout', () => {
  const TABS = 'GET /physio/case-tabs';
  const SAVE = 'PUT /physio/case-tabs';

  it('leaves the switched-off tabs out of the rail, and Overview stays even if the answer lists it', async () => {
    const page = await open({}, URL, { [TABS]: { data: { hidden: ['isncsci', 'icf', 'overview'] } } });

    await waitFor(() => (tabNames(page).includes('ICF') ? null : true), 'the ICF tab to go');
    expect(tabNames(page)).toEqual(['Overview', 'Sessions 2', 'Progress', 'Assessments', 'Background', 'Files']);
    expect(page.api.unmatched).toEqual([]);
  });

  it('keeps a switched-off tab in the rail while a link has it open', async () => {
    const page = await open({}, `${URL}&tab=progress`, { [TABS]: { data: { hidden: ['progress', 'files'] } } });

    await waitFor(() => (tabNames(page).some((name) => name.startsWith('Files')) ? null : true), 'the Files tab to go');
    expect(tabNames(page)).toEqual(['Overview', 'Sessions 2', 'Progress', 'Assessments', 'Background', 'ISNCSCI', 'ICF']);
    expect(selectedTab(page)).toBe('Progress');
  });

  it('opens from the More menu with every tab on but the saved ones, saves the switched-off tabs in rail order and redraws the rail', async () => {
    const page = await open({}, URL, {
      [TABS]: { data: { hidden: ['files'] } },
      [SAVE]: { data: { hidden: ['progress', 'icf'] } },
    });
    await waitFor(() => page.api.last(TABS));

    await press(byRole(await more(page), 'menuitem', 'Customize layout'));
    const dialog = await dialogTitled(page, 'Customize layout');
    const toggle = (name: string) => byRole(dialog, 'switch', name) as HTMLElement;

    expect(allByRole(dialog, 'switch').map(nameOf)).toEqual(['Overview', 'Sessions', 'Progress', 'Assessments', 'Background', 'ISNCSCI', 'ICF', 'Files']);
    expect(toggle('Overview').getAttribute('aria-checked')).toBe('true');
    expect(toggle('Overview').hasAttribute('disabled')).toBe(true);
    expect(toggle('Files').getAttribute('aria-checked')).toBe('false');
    expect(toggle('ICF').getAttribute('aria-checked')).toBe('true');

    await press(toggle('ICF'));
    await press(toggle('Files'));
    await press(toggle('Progress'));
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.last(SAVE));
    expect(page.api.last(SAVE)?.data).toEqual({ hidden: ['progress', 'icf'] });
    await waitForGone(() => byRole(page.root, 'dialog', 'Customize layout'), 'the dialog to close');
    expect(tabNames(page)).toEqual(['Overview', 'Sessions 2', 'Assessments', 'Background', 'ISNCSCI', 'Files']);
  });

  it('resets to every tab on, and closes without a request when nothing changed', async () => {
    const page = await open({}, URL, {
      [TABS]: { data: { hidden: ['isncsci'] } },
      [SAVE]: { data: { hidden: [] } },
    });
    await waitFor(() => page.api.last(TABS));

    await press(byRole(await more(page), 'menuitem', 'Customize layout'));
    let dialog = await dialogTitled(page, 'Customize layout');
    await press(byRole(dialog, 'button', 'Save changes'));
    await waitForGone(() => byRole(page.root, 'dialog', 'Customize layout'), 'the dialog to close');
    expect(page.api.calls(SAVE)).toHaveLength(0);

    await press(byRole(await more(page), 'menuitem', 'Customize layout'));
    dialog = await dialogTitled(page, 'Customize layout');
    await press(byRole(dialog, 'button', 'Reset to default'));
    expect((byRole(dialog, 'switch', 'ISNCSCI') as HTMLElement).getAttribute('aria-checked')).toBe('true');
    expect(byRole(dialog, 'button', 'Reset to default')?.hasAttribute('disabled')).toBe(true);
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.last(SAVE));
    expect(page.api.last(SAVE)?.data).toEqual({ hidden: [] });
    await waitFor(() => (tabNames(page).includes('ISNCSCI') ? true : null), 'the ISNCSCI tab back');
  });
});
