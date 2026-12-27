// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, reply, type Handler } from '@/test/api';
import { allByRole, byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { CaseSessionRow, PatientCaseDetail, SessionExercises } from '../../lib/api/patient/cases';
import { toast } from '../../lib/toast/toast';
import { CaseDetailPage } from './CaseDetailPage';

// jsdom has no canvas; the chart is not under test here.
vi.mock('@/components/common/canvas/charts/ChartJs', () => ({ ChartJs: () => <div data-chart="" /> }));
vi.mock('../../lib/toast/toast', () => ({ toast: vi.fn(), clientToast: vi.fn() }));

const CASE = '/patient/cases/inj1';

const session = (id: string, ordinal: number, extra: Partial<CaseSessionRow> = {}): CaseSessionRow => ({
  encryptedId: id,
  ordinal,
  date: `Nov ${ordinal}, 2026`,
  dateIso: `2026-11-${String(ordinal).padStart(2, '0')}`,
  durationMinutes: 45,
  exercises: ['Wall squat', 'Bridge'],
  paid: ordinal !== 2,
  painDot: 'green',
  viewPath: `/patient-dashboard/sessions/${id}/view`,
  ...extra,
});

function detail(extra: Partial<PatientCaseDetail> = {}): { data: PatientCaseDetail } {
  return {
    data: {
      patientName: 'Rana Haddad',
      case: { title: 'Knee pain', status: 'active', injuryDate: 'Oct 1, 2026', injuryDateIso: '2026-10-01', endDate: null, endDateIso: null },
      therapist: { name: 'Dr. Maya Saab', encryptedPatientId: 'rel/1' },
      totalSessions: 2,
      shownSessions: 2,
      capped: false,
      latestSession: 'Nov 2, 2026',
      latestSessionIso: '2026-11-02',
      sessions: [session('s2', 2), session('s1', 1)],
      pain: { hasChart: true, points: [{ label: 'Nov 1', ordinal: 1, before: 7, after: 5, progression: null }], totalSessions: 2, sessionsWithPainData: 1 },
      ...extra,
    },
  };
}

const exercises: { data: SessionExercises } = {
  data: {
    date: 'Nov 2, 2026',
    dateIso: '2026-11-02',
    notes: 'Good range of motion',
    feedback: null,
    treatment: 'Manual therapy',
    exercises: [{ name: 'Wall squat', sets: 3, reps: 12, durationSeconds: null, weight: null, equipment: 'Wall', notes: null, videoUrl: 'https://videos.test/squat', documents: [{ id: 'd1', name: 'squat-guide.pdf', isImage: false }] }],
  },
};

const open = (routes: Record<string, Handler> = {}) =>
  renderPage(<CaseDetailPage />, { path: '/patient-dashboard/case/inj1', route: '/patient-dashboard/case/:encryptedInjuryId', panel: 'patient', routes: { [`GET ${CASE}`]: detail(), ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => byRole(page.root, 'heading', 'Knee pain'), 'the case');
  return page;
}

let opened: ReturnType<typeof vi.spyOn>;

beforeEach(() => {
  vi.mocked(toast).mockClear();
  opened = vi.spyOn(window, 'open').mockImplementation(() => null);
});

afterEach(() => opened.mockRestore());

describe('patient CaseDetailPage', () => {
  it('shows the case, its counts, the pain chart and the sessions, newest first', async () => {
    const page = await loaded();

    expect(page.meta().breadcrumbs).toEqual([
      { url: '/patient-dashboard', label: 'Home' },
      { url: '/patient-dashboard/therapist/rel%2F1', label: 'Dr. Maya Saab' },
      { url: null, label: 'Knee pain' },
    ]);
    expect(hasText(page.root, 'Active since Oct 01, 2026')).toBe(true);
    expect(hasText(page.root, 'Nov 2, 2026Latest session')).toBe(true);
    expect(hasText(page.root, '2Sessions recorded')).toBe(true);
    expect(hasText(page.root, '1Session with pain data')).toBe(true);
    expect(hasText(page.root, 'Pain progression')).toBe(true);
    expect(hasText(page.root, 'Session 2Nov 02, 2026')).toBe(true);
    expect(hasText(page.root, 'Wall squat, Bridge')).toBe(true);
    expect(hasText(page.root, '45 min')).toBe(true);
    expect(hasText(page.root, 'Session 2 · Latest')).toBe(true);
    expect(hasText(page.root, 'Not paid')).toBe(true);
    expect(byRole(page.root, 'button', 'Download case report')).toBeNull();
  });

  it('shows a single session’s scores without a chart and distinguishes zero from a missing score', async () => {
    const page = await loaded({
      [`GET ${CASE}`]: detail({
        pain: {
          hasChart: false,
          sessionsWithPainData: 1,
          totalSessions: 1,
          points: [{ label: 'Nov 1', ordinal: 1, before: 0, after: null, progression: null }],
        },
      }),
    });
    expect(page.root.querySelector('[data-chart]')).toBeNull();
    await press(page.root.querySelector('summary'));
    const table = page.root.querySelector('table[aria-label="Pain scores by session"]');
    expect(Array.from(table?.querySelectorAll('tbody td') ?? [], (cell) => cell.textContent)).toEqual(['0', '—']);
  });

  it('opens a session report and queues its PDF', async () => {
    const page = await loaded({ 'POST /patient/exports/session/s2': { data: { queued: true, title: 'Your PDF is being prepared', message: 'You will get a notification.' } } });

    const view = allByRole(page.root, 'link', /View report/)[0];
    expect(view.getAttribute('href')).toBe('/patient-dashboard/sessions/s2/view');
    expect(view.getAttribute('target')).toBe('_blank');
    expect(view.getAttribute('rel')).toBe('noopener noreferrer');

    await press(allByRole(page.root, 'button', /Prepare PDF/)[0]);
    await waitFor(() => vi.mocked(toast).mock.calls.length === 1);
    expect(toast).toHaveBeenCalledWith({ title: 'Your PDF is being prepared', body: 'You will get a notification.', status: 'success' });
  });

  it('offers the case report on a closed case, and warns when it is already being prepared', async () => {
    const base = detail().data;
    const page = await loaded({
      [`GET ${CASE}`]: { data: { ...base, case: { ...base.case, status: 'closed', endDate: 'Feb 20, 2026', endDateIso: '2026-02-20' } } },
      'POST /patient/exports/case/inj1': reply(409, { message: 'Your report is still being prepared.' }),
    });
    expect(hasText(page.root, 'Closed')).toBe(true);
    expect(hasText(page.root, 'Closed Feb 20, 2026')).toBe(true);

    await press(byRole(page.root, 'button', 'Download case report'));

    await waitFor(() => vi.mocked(toast).mock.calls.length === 1);
    await waitFor(() => page.root.querySelector('a[href="/patient-dashboard/notifications"]'));
    expect(toast).toHaveBeenCalledWith({ title: 'Export already in progress', body: 'Your report is still being prepared.', status: 'warning' });
  });

  it('shows the exercise dialog while loading, and opens an attachment', async () => {
    const page = await loaded({
      [`GET ${CASE}/sessions/s2/exercises`]: exercises,
      [`POST ${CASE}/documents/d1/url`]: { data: { url: 'https://files.test/d1' } },
    });

    await press(allByRole(page.root, 'button', /View exercises/)[0]);
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Session exercises/), 'the exercises');
    await waitFor(() => hasText(dialog, 'Good range of motion'));
    expect(hasText(dialog, 'Sets3')).toBe(true);
    expect(hasText(dialog, 'Repetitions12')).toBe(true);
    expect(byRole(dialog, 'link', 'Watch video')?.getAttribute('href')).toBe('https://videos.test/squat');

    await press(byRole(dialog, 'button', 'squat-guide.pdf'));
    await waitFor(() => opened.mock.calls.length === 1);
    expect(bodyOf(page.api.last(`POST ${CASE}/documents/d1/url`))).toEqual({ download: true });
    expect(opened).toHaveBeenCalledWith('https://files.test/d1', '_blank', 'noopener,noreferrer');
  });

  it('says when there are no sessions, and how many are shown when capped', async () => {
    const empty = await loaded({ [`GET ${CASE}`]: detail({ sessions: [], totalSessions: 0, pain: { hasChart: false, points: [], totalSessions: 0, sessionsWithPainData: 0 } }) });
    expect(hasText(empty.root, 'No sessions yet')).toBe(true);
    expect(hasText(empty.root, 'Pain progression')).toBe(false);
    empty.unmount();

    const capped = await loaded({ [`GET ${CASE}`]: detail({ capped: true, shownSessions: 2, totalSessions: 40 }) });
    expect(hasText(capped.root, 'Newest 2 of 40')).toBe(true);
  });

  it('keeps an on-hold case open, and falls back for a missing title, therapist and latest session', async () => {
    const base = detail().data;
    const page = await open({
      [`GET ${CASE}`]: { data: { ...base, case: { ...base.case, title: null, status: 'on_hold' }, therapist: { ...base.therapist, name: null }, latestSession: null, latestSessionIso: null, sessions: [] } },
    });
    await waitFor(() => byRole(page.root, 'heading', 'Untitled case'), 'the untitled case');

    expect(hasText(page.root, 'On hold')).toBe(true);
    expect(byRole(page.root, 'button', 'Download case report')).toBeNull();
    expect(page.root.querySelector('[data-pt="status-badge"]')?.textContent).toBe('On hold');
    expect(page.root.querySelector('[data-pt="case-subtitle"]')?.textContent).toBe('Since Oct 01, 2026');
    expect(hasText(page.root, 'No sessions yetLatest session')).toBe(true);
    expect(page.meta().breadcrumbs).toEqual([
      { url: '/patient-dashboard', label: 'Home' },
      { url: '/patient-dashboard/therapist/rel%2F1', label: 'Therapist' },
      { url: null, label: 'Case' },
    ]);
  });
});
