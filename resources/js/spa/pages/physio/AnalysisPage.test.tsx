// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply, type RecordedRequest } from '@/test/api';
import { allByRole, byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { Analysis } from '../../lib/api/physio/analysis';
import { PhysioAnalysisPage } from './AnalysisPage';

// jsdom has no canvas; the charts have their own tests (analysisCharts.test.ts).
vi.mock('@/components/common/canvas/charts/ChartJs', () => ({ ChartJs: () => <div data-chart="" /> }));

const LIST = 'GET /physio/analysis';

function analysis(extra: Partial<Analysis> = {}): { data: Analysis } {
  return {
    data: {
      period: 'monthly',
      exports_enabled: true,
      exports_upgrade_plan: null,
      access: { reminders_sent: false },
      dashboard: {
        statCards: {
          sessions_completed: 34,
          sessions_completed_trend: '+12%',
          sessions_completed_trend_up: true,
          active_patients: 18,
          active_patients_trend: '+2',
          active_patients_trend_up: true,
          new_patients: 5,
          new_patients_trend: '-1',
          new_patients_trend_up: false,
          sessions_in_period: 40,
          sessions_in_period_trend: '+4',
          sessions_in_period_trend_up: true,
        },
        caseCompletionRate: { rate: 62.5, closed_this_period: 5, caseload_in_period: 8 },
        clinicalPainChange: { has_data: true, relief: 2.4, lasting: 3.1, relief_sessions: 20, lasting_cases: 6 },
        unbookedPatients: { patients: [{ patient_id: 'enc/p1', full_name: 'Rana Haddad', initials: 'RH', last_session_date: '2 Oct 2026', days_inactive: 40, open_cases_count: 1 }], flagged_count: 1, truncated: false },
        remindersSent: null,
        exerciseUsage: null,
        bodyAreas: { has_data: true, rows: [{ body_area: 'Knee', count: 6, share: 40 }] },
        keyInsight: { message: 'Tuesdays are your busiest day.' },
      },
      charts: {
        appointmentActivity: {
          has_data: true,
          labels: ['8am', '9am', '10am', '11am', '12pm'],
          counts: [2, 5, 8, 3, 1],
          cumulative: [2, 7, 15, 18, 19],
          total: 19,
          rate: 3.8,
          peak_index: 2,
          peak_value: 8,
          peak_label: '10am',
        },
        appointmentsByStatus: { has_data: true, labels: ['Oct'], completed: [30], missed: [3], cancelled: [1] },
        casesOpenedVsClosed: { has_data: false },
        peakHours: { has_data: false },
        busiestDays: { has_data: false },
        remindersSent: { has_data: false },
        bookingLeadTime: { has_data: false },
        locked: { casesOpenedVsClosed: false, peakHours: true, bookingLeadTime: false },
      },
      ...extra,
    },
  };
}

const open = (answer: unknown = analysis()) =>
  renderPage(<PhysioAnalysisPage />, {
    path: '/physio-dashboard/analysis',
    routes: {
      [LIST]: answer,
      'POST /physio/ui-prefs/period': { data: { period: 'weekly' } },
      'POST /physio-dashboard/exports/analytics/pdf': { status: 'queued', title: 'Export queued' },
      'POST /physio-dashboard/exports/unbooked-patients': { status: 'queued', title: 'Export queued' },
    },
  });

async function pickDay(root: HTMLElement, trigger: HTMLElement | null, index: number) {
  await press(trigger);
  const calendar = await waitFor(() => byRole(root, 'dialog'), 'the calendar');
  await press(allByRole(calendar, 'button', /\d{4}$/)[index]);
}

async function loaded(answer?: unknown) {
  const page = await open(answer);
  await waitFor(() => hasText(page.root, 'Tuesdays are your busiest day.'), 'the analysis');
  return page;
}

describe('PhysioAnalysisPage', () => {
  it('loads the remembered period and shows the cards, the insight and the flagged patients', async () => {
    const page = await loaded();

    expect(page.api.calls(LIST)[0].params).toEqual({ period: undefined, dateFrom: undefined, dateTo: undefined });
    expect(hasText(page.root, 'Appointment activity')).toBe(true);
    expect(hasText(page.root, '3.8 / hour')).toBe(true);
    expect(hasText(page.root, 'Peak: 10am · 8 appointments')).toBe(true);
    expect(hasText(page.root, 'Sessions completed34+12%')).toBe(true);
    expect(hasText(page.root, '1 patients need attention')).toBe(true);
    expect(byRole(page.root, 'link', 'Rana Haddad')?.getAttribute('href')).toBe('/physio-dashboard/patients/profile?patient_id=enc%2Fp1');
    expect(hasText(page.root, '62.5%')).toBe(true);
    expect(hasText(page.root, 'Knee')).toBe(true);
  });

  it('switches the period, and remembers it for the next visit', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'radio', 'Weekly'));

    await waitFor(() => page.api.calls(LIST).some((request: RecordedRequest) => request.params?.period === 'weekly'));
    expect(bodyOf(page.api.last('POST /physio/ui-prefs/period'))).toEqual({ period: 'weekly' });
  });

  it('opens a custom range without a request, and applies it once both dates are set', async () => {
    // As PhysioPeriodInput: `period` is a pill only.
    const page = await loaded((request: RecordedRequest) => (request.params?.period === 'custom' ? invalid({ period: ['The selected period is invalid.'] }) : analysis()));
    const before = page.api.calls(LIST).length;

    await press(byRole(page.root, 'radio', 'Custom'));
    expect(byRole(page.root, 'radio', 'Custom')?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(page.root, 'button', 'Apply')?.hasAttribute('disabled')).toBe(true);
    expect(page.api.calls(LIST)).toHaveLength(before);

    // The date buttons are named "Pick a date" until one is chosen, so take both first.
    const triggers = allByRole(page.root, 'button', /^(Pick a date|From date|To date)/);
    await pickDay(page.root, triggers[0], 0);
    await pickDay(page.root, triggers[1], 6);
    await press(byRole(page.root, 'button', 'Apply'));

    await waitFor(() => page.api.calls(LIST).length > before, 'the custom range request');
    const params = page.api.last(LIST)?.params;
    expect(params?.period).toBeUndefined();
    expect(params?.dateFrom).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    expect(params?.dateTo).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    expect(byRole(page.root, 'alert')).toBeNull();
  });

  it('queues the exports with the current period', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'button', 'Export PDF'));
    await waitFor(() => page.api.calls('POST /physio-dashboard/exports/analytics/pdf').length === 1);
    expect(bodyOf(page.api.last('POST /physio-dashboard/exports/analytics/pdf'))).toEqual({ period: 'monthly', date_from: '', date_to: '' });

    await press(byRole(page.root, 'button', 'Export'));
    await waitFor(() => page.api.calls('POST /physio-dashboard/exports/unbooked-patients').length === 1);
  });

  it('says what the plan does not include', async () => {
    const base = analysis().data;
    const page = await loaded({ data: { ...base, exports_enabled: false, exports_upgrade_plan: 'Pro', dashboard: { ...base.dashboard, caseCompletionRate: null, clinicalPainChange: null } } });

    expect(hasText(page.root, 'Exports require Pro')).toBe(true);
    expect(byRole(page.root, 'button', 'Export PDF')).toBeNull();
    expect(hasText(page.root, 'Not included in your plan')).toBe(true);
    expect(hasText(page.root, 'No data for this period')).toBe(true);
  });

  it('shows a retryable error when the analysis fails', async () => {
    const page = await open(reply(500, {}));
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on(LIST, analysis());
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Tuesdays are your busiest day.'));
  });
});
