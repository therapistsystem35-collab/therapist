// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply, type RecordedRequest } from '@/test/api';
import { allByRole, byRole, hasText, press, textOf, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { Analysis } from '../../lib/api/physio/analysis';
import { PhysioAnalysisPage } from './AnalysisPage';

// jsdom has no canvas; the charts have their own tests (analysisCharts.test.ts).
vi.mock('@/components/common/canvas/charts/ChartJs', () => ({ ChartJs: () => <div data-chart="" /> }));
// The booking modal has its own test: here it only shows which patient it was opened for.
vi.mock('./patients/PatientBookingModal', async () => {
  const { Button } = await import('@/components/common/Button');

  return {
    PatientBookingModal: ({ patientId, onClose }: { patientId: string; onClose: () => void }) => (
      <section aria-label="Booking">
        Booking for {patientId}
        <Button onClick={onClose}>Close booking</Button>
      </section>
    ),
  };
});

const LIST = 'GET /physio/analysis';

const SLOT_CELLS = [
  { rate: 40, missed: 4, attended: 6, rated: 10, sparse: false, level: 3 },
  { rate: null, missed: 1, attended: 2, rated: 3, sparse: true, level: 2 },
];

function week(day: string, cells = SLOT_CELLS) {
  return { day, cells, rate: 30, rated: 13, sparse: false };
}

const noShow = {
  has_data: true,
  hours: [{ hour: 9, label: '9am' }, { hour: 10, label: '10am' }],
  rows: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((day) => week(day)),
  overall_rate: 23,
  rated: 91,
  missed: 21,
  attended: 70,
  min_sample: 10,
};

/** Everything granted, with data in every panel. */
function full(): Analysis {
  return {
    period: 'monthly',
    onlineBooking: { total: 5, new_patients: 4, returning_patients: 1 },
    exports_enabled: true,
    exports_upgrade_plan: null,
    access: { reminders_sent: true },
    upgrade: {},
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
      caseCompletionRate: { rate: 62.5, closed_this_period: 5, caseload_in_period: 8, period_range: 'Nov 1 – Nov 30', trend_display: '+10% vs previous period', trend_positive: true, trend_negative: false },
      clinicalPainChange: { has_data: true, relief: 2.4, lasting: 3.1, relief_sessions: 20, lasting_cases: 6, min_sessions: 5, min_cases: 3 },
      unbookedPatients: {
        patients: [{ patient_id: 'enc/p1', full_name: 'Rana Haddad', initials: 'RH', last_session_date: 'Oct 02, 2026', days_inactive: 40, open_cases_count: 1 }],
        flagged_count: 1,
        truncated: false,
      },
      remindersSent: { count: 12, trend: '+3', trend_up: true },
      exerciseUsage: { has_data: true, rows: [{ exercise_id: 'enc/e1', name: 'Bridge', times_prescribed: 9, patients: 3, share: 100 }] },
      bodyAreas: { has_data: true, rows: [{ body_area: 'Knee', count: 6, share: 40 }] },
      keyInsight: { message: 'Tuesdays are your busiest day.' },
    },
    charts: {
      appointmentsByStatus: { has_data: true, labels: ['Oct'], completed: [30], missed: [3], cancelled: [1], totals: { completed: 30, missed: 3, cancelled: 1 } },
      casesOpenedVsClosed: { has_data: true, labels: ['Oct'], opened: [4, 2], closed: [3, 1] },
      peakHours: { has_data: true, labels: ['9am'], counts: [4], peak_index: 0 },
      dayPeakHours: (() => {
        const slots = Array.from({ length: 48 }, (_, slot) => ({ slot, start: `${String(Math.floor(slot / 2)).padStart(2, '0')}:${slot % 2 ? '30' : '00'}`, end: '', minutes: slot === 20 ? 60 : 0, average: slot === 20 ? 0.07 : 0, level: slot === 20 ? 5 : 0, peak: slot === 20 }));
        return { has_data: true, slots, days: 30, max_average: 0.07, peak: slots[20], first: slots[20], last: slots[20], busiest: { from_slot: 17, to_slot: 20, start: '08:30', end: '10:30', share: 100 } };
      })(),
      busiestDays: { has_data: true, labels: ['Tue'], counts: [7], peak_index: 0 },
      remindersSent: { has_data: true, labels: ['Oct 1'], sent: [2] },
      noShowBySlot: noShow,
      bookingLeadTime: { has_data: true, labels: ['Same day'], counts: [5], total: 20, median_days: 3, same_day_share: 25, backdated: 0 },
      locked: {},
    },
  };
}

function analysis(change: (data: Analysis) => void = () => undefined): { data: Analysis } {
  const data = full();
  change(data);

  return { data };
}

const open = (answer: unknown = analysis()) =>
  renderPage(<PhysioAnalysisPage />, {
    path: '/physio-dashboard/analysis',
    routes: {
      [LIST]: answer,
      'POST /physio/ui-prefs/period': { data: { period: 'weekly' } },
      'POST /physio-dashboard/exports/analytics/pdf': { status: 'queued', title: 'Export queued' },
      'POST /physio-dashboard/exports/analytics/xlsx': { status: 'queued', title: 'Export queued' },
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

/** A loaded page whose answer is `analysis(change)`, with the insight kept so `loaded` can tell it is there. */
const withChange = (change: (data: Analysis) => void) => loaded(analysis(change));

/** The heatmap is the table captioned by its screen reader name; the unbooked list is the other table. */
const heatmap = (root: HTMLElement) => allByRole(root, 'table').find((table) => table.querySelector('caption')?.textContent === 'No-show rate by weekday and start hour') ?? null;

const headings = (root: HTMLElement) => allByRole(root, 'heading').map((heading) => textOf(heading));

describe('PhysioAnalysisPage', () => {
  it('shows the online appointment split as a chart with only the requested counts', async () => {
    const page = await open();
    const section = await waitFor(() => byRole(page.root, 'region', 'Online booking'));

    expect(hasText(section, 'Online appointments5')).toBe(true);
    expect(hasText(section, 'New patients4')).toBe(true);
    expect(hasText(section, 'Returning patients1')).toBe(true);
    expect(hasText(section, 'Booking link visitors')).toBe(false);
    expect(hasText(section, 'Booking requests')).toBe(false);
    expect(hasText(section, 'Busiest booking day')).toBe(false);
    expect(hasText(section, 'Peak appointment hours')).toBe(false);
    expect(section.querySelector('[role="img"]')?.getAttribute('aria-label')).toBeTruthy();
  });

  it('shows zero counts and one empty line when the period has no online appointments', async () => {
    const page = await open(analysis((data) => {
      data.onlineBooking = { total: 0, new_patients: 0, returning_patients: 0 };
    }));
    const section = await waitFor(() => byRole(page.root, 'region', 'Online booking'));

    expect(hasText(section, 'Online appointments0')).toBe(true);
    expect(hasText(section, 'No online appointments in this period')).toBe(true);
    expect(section.textContent?.match(/No online appointments in this period/g)).toHaveLength(1);
    expect(section.querySelector('[role="img"]')).toBeNull();
  });
  it('lays the sections out in the order of the Filament page', async () => {
    const page = await loaded();

    expect(headings(page.root)).toEqual([
      'Analytics',
      'When your day is busiest',
      'Busiest days of the week',
      'Mid-treatment, nothing booked',
      'Appointments by status',
      'Pain relief vs lasting change',
      'WhatsApp reminders sent',
      'Cases opened vs closed',
      'Case completion rate',
      'No-show rate by weekday and hour',
      'Booking lead time',
      'For reference',
      'Exercise library usage',
      'Body areas of new cases',
      'Online booking',
    ]);
    expect(hasText(page.root, 'Key insight — Tuesdays are your busiest day.')).toBe(true);
    expect(hasText(page.root, 'Appointment activity')).toBe(false);
  });

  it('loads the remembered period and shows the cards with their trends', async () => {
    const page = await loaded();

    expect(page.api.calls(LIST)[0].params).toEqual({ period: undefined, dateFrom: undefined, dateTo: undefined });
    expect(hasText(page.root, 'Sessions completed34+12%')).toBe(true);
    expect(hasText(page.root, 'Active patients18+2')).toBe(true);
    expect(hasText(page.root, 'New patients5-1')).toBe(true);
    expect(hasText(page.root, 'Appointments held40+4')).toBe(true);
    expect(hasText(page.root, 'Reminders sent12+3')).toBe(true);
    expect(byRole(page.root, 'button', 'About sessions completed')).not.toBeNull();
    expect(byRole(page.root, 'button', 'About appointments held')).not.toBeNull();
    expect(byRole(page.root, 'button', 'About reminders sent')).not.toBeNull();
  });

  it('shows four cards, and no reminders chart, when reminders are not granted', async () => {
    const page = await withChange((data) => {
      data.dashboard.remindersSent = null;
      data.upgrade = { reminders_sent: 'Pro' };
    });

    expect(hasText(page.root, 'Appointments held')).toBe(true);
    expect(hasText(page.root, 'Reminders sent')).toBe(false);
    expect(headings(page.root)).not.toContain('WhatsApp reminders sent');
  });

  it('blurs the cards under a named lock when the plan has no stat cards', async () => {
    const page = await withChange((data) => {
      data.dashboard.statCards = null;
      data.upgrade = { stat_cards: 'Pro' };
    });

    expect(byRole(page.root, 'status', 'Available on Pro plan')).not.toBeNull();
    expect(hasText(page.root, 'Upgrade your subscription to unlock this insight.')).toBe(true);
  });

  it('names the plan on every locked panel, or says it is not included', async () => {
    const page = await withChange((data) => {
      data.dashboard.caseCompletionRate = null;
      data.dashboard.clinicalPainChange = null;
      data.charts.locked = { dayPeakHours: true, busiestDays: true, casesOpenedVsClosed: true, noShowBySlot: true, bookingLeadTime: true };
      data.upgrade = {
        session_peak_hours: 'Starter',
        session_busiest_days: 'Starter',
        case_opened_closed: 'Pro',
        case_completion_rate: 'Pro',
        clinical_pain_change: 'Max',
        no_show_by_slot: 'Max',
        booking_lead_time: null,
      };
    });

    expect(allByRole(page.root, 'status', 'Available on Starter plan')).toHaveLength(2);
    expect(allByRole(page.root, 'status', 'Available on Pro plan')).toHaveLength(2);
    expect(allByRole(page.root, 'status', 'Available on Max plan')).toHaveLength(2);
    expect(allByRole(page.root, 'status', 'Not included in your plan')).toHaveLength(1);
    expect(hasText(page.root, 'Contact support if you need this insight.')).toBe(true);
    expect(page.root.querySelector('[data-chart]')).not.toBeNull();
  });

  it('switches the period, and remembers it for the next visit', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'radio', 'Weekly'));

    await waitFor(() => page.api.calls(LIST).some((request: RecordedRequest) => request.params?.period === 'weekly'));
    expect(bodyOf(page.api.last('POST /physio/ui-prefs/period'))).toEqual({ period: 'weekly' });
  });

  it('applies a custom range, and Clear drops the dates without touching the period', async () => {
    // As PhysioPeriodInput: `period` is a pill only.
    const page = await loaded((request: RecordedRequest) => (request.params?.period === 'custom' ? invalid({ period: ['The selected period is invalid.'] }) : analysis()));
    const before = page.api.calls(LIST).length;

    expect(byRole(page.root, 'button', 'Apply')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Clear date range')).toBeNull();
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

    const applied = page.api.calls(LIST).length;
    await press(byRole(page.root, 'button', 'Clear date range'));
    await waitFor(() => page.api.calls(LIST).length > applied, 'the request without the dates');
    expect(page.api.last(LIST)?.params?.dateFrom).toBeUndefined();
    expect(page.api.calls('POST /physio/ui-prefs/period')).toHaveLength(0);
  });

  it('queues the exports with the period, leaving out blank dates', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'button', 'Export PDF'));
    await waitFor(() => page.api.calls('POST /physio-dashboard/exports/analytics/pdf').length === 1);
    expect(bodyOf(page.api.last('POST /physio-dashboard/exports/analytics/pdf'))).toEqual({ period: 'monthly' });

    await press(byRole(page.root, 'button', 'Export Excel'));
    await waitFor(() => page.api.calls('POST /physio-dashboard/exports/analytics/xlsx').length === 1);

    await press(byRole(page.root, 'button', 'Export'));
    await waitFor(() => page.api.calls('POST /physio-dashboard/exports/unbooked-patients').length === 1);
    expect(bodyOf(page.api.last('POST /physio-dashboard/exports/unbooked-patients'))).toEqual({});
  });

  it('locks the three export buttons, with the plan in the reason', async () => {
    const page = await withChange((data) => {
      data.exports_enabled = false;
      data.exports_upgrade_plan = 'Pro';
    });

    for (const name of ['Export PDF', 'Export Excel', 'Export']) {
      expect(byRole(page.root, 'button', name)?.getAttribute('aria-disabled')).toBe('true');
    }
    await press(byRole(page.root, 'button', 'Export PDF'));
    await waitFor(() => hasText(page.root, 'Exports are available on the Pro plan.'), 'the reason');
    expect(page.api.calls('POST /physio-dashboard/exports/analytics/pdf')).toHaveLength(0);
  });

  it('says exports are not included when no plan grants them', async () => {
    const page = await withChange((data) => {
      data.exports_enabled = false;
    });

    await press(byRole(page.root, 'button', 'Export Excel'));
    await waitFor(() => hasText(page.root, 'Exports are not included in your plan.'), 'the reason');
  });

  it('shows the pain tiles with their comparison bars', async () => {
    const page = await loaded();

    expect(hasText(page.root, '2.4 points')).toBe(true);
    expect(hasText(page.root, '3.1 points')).toBe(true);
    expect(hasText(page.root, '20 sessions')).toBe(true);
    expect(hasText(page.root, '6 cases')).toBe(true);
    expect(byRole(page.root, 'group', 'Pain change comparison')).not.toBeNull();
    expect(hasText(page.root, 'a figure needs')).toBe(false);
  });

  it('shows a count and no figure while a pain sample is too small', async () => {
    const page = await withChange((data) => {
      data.dashboard.clinicalPainChange = { has_data: true, relief: null, lasting: null, relief_sessions: 1, lasting_cases: 1, min_sessions: 5, min_cases: 3 };
    });

    expect(hasText(page.root, 'Not enough sessions yet')).toBe(true);
    expect(hasText(page.root, 'Not enough cases yet')).toBe(true);
    expect(hasText(page.root, '1 session (a figure needs 5)')).toBe(true);
    expect(hasText(page.root, '1 case (a figure needs 3)')).toBe(true);
    expect(byRole(page.root, 'group', 'Pain change comparison')).toBeNull();
  });

  it('asks for a pain score when no session was scored', async () => {
    const page = await withChange((data) => {
      data.dashboard.clinicalPainChange = { has_data: false };
    });

    expect(hasText(page.root, 'No scored sessions in this period')).toBe(true);
    expect(hasText(page.root, 'Record pain before and after a session to see it here.')).toBe(true);
  });

  it('draws the completion ring with its counts and trend', async () => {
    const page = await loaded();

    expect(hasText(page.root, 'Nov 1 – Nov 30')).toBe(true);
    expect(hasText(page.root, '62.5%')).toBe(true);
    expect(hasText(page.root, '5 of 8 cases closed')).toBe(true);
    expect(hasText(page.root, '+10% vs previous period')).toBe(true);
  });

  it('reads the no-show heatmap, with a hatched cell that has too few appointments', async () => {
    const page = await loaded();
    const table = heatmap(page.root);

    expect(table).not.toBeNull();
    expect(hasText(page.root, '23% overall · 21 missed of 91')).toBe(true);
    expect(table?.querySelectorAll('td[aria-label="Mon 9am: 4 missed of 10, 40% no-show"]')).toHaveLength(1);
    expect(table?.querySelector('td[title="4 missed of 10"]')?.textContent).toBe('40%');
    const sparse = table?.querySelector('td[title="1 missed of 3 — too few for a rate"]');
    expect(sparse?.textContent).toBe('');
    expect(sparse?.getAttribute('aria-label')).toBe('Mon 10am: 1 missed of 3, too few for a rate');
    expect(byRole(page.root, 'group', 'No-show rate color scale')).not.toBeNull();
  });

  it('says a rate needs more appointments when the whole sample is small', async () => {
    const page = await withChange((data) => {
      data.charts.noShowBySlot = { ...noShow, overall_rate: null, rated: 4, missed: 1 };
    });

    expect(hasText(page.root, 'Not enough completed or missed appointments to calculate · 1 missed of 4 (a rate needs 10)')).toBe(true);
  });

  it('explains an empty heatmap', async () => {
    const page = await withChange((data) => {
      data.charts.noShowBySlot = { has_data: false };
    });

    expect(hasText(page.root, 'No attended or missed appointments in this period')).toBe(true);
    expect(hasText(page.root, 'Completed or missed appointments build the rate.')).toBe(true);
    expect(heatmap(page.root)).toBeNull();
  });

  it('summarises booking lead time', async () => {
    const page = await loaded();

    expect(hasText(page.root, 'Median 3 days · 25% same day · 20 bookings')).toBe(true);
    expect(hasText(page.root, 'logged after the fact')).toBe(false);
  });

  it('adds the bookings logged after the fact to the lead time summary', async () => {
    const page = await withChange((data) => {
      data.charts.bookingLeadTime = { ...data.charts.bookingLeadTime, median_days: 1, backdated: 4 };
    });

    expect(hasText(page.root, 'Median 1 day · 25% same day · 20 bookings · 4 logged after the fact, excluded')).toBe(true);
  });

  it('lists the patients who need a booking, and opens the booking for the row', async () => {
    const page = await loaded();

    expect(byRole(page.root, 'link', 'Rana Haddad')?.getAttribute('href')).toBe('/physio-dashboard/patients/profile?patient_id=enc%2Fp1');
    expect(hasText(page.root, '1 patient')).toBe(true);
    expect(hasText(page.root, '40 days')).toBe(true);
    expect(hasText(page.root, '1 open')).toBe(true);
    expect(hasText(page.root, 'Oct 02, 2026')).toBe(true);

    const before = page.api.calls(LIST).length;
    await press(byRole(page.root, 'button', 'Book an appointment for Rana Haddad'));
    expect(hasText(page.root, 'Booking for enc/p1')).toBe(true);

    await press(byRole(page.root, 'button', 'Close booking'));
    expect(byRole(page.root, 'region', 'Booking')).toBeNull();
    await waitFor(() => page.api.calls(LIST).length > before, 'the refetch after the booking closes');
  });

  it('says every open case has a next appointment, and shows no badge or export', async () => {
    const page = await withChange((data) => {
      data.dashboard.unbookedPatients = { patients: [], flagged_count: 0, truncated: false };
    });

    expect(hasText(page.root, 'Every patient with an open case has a next appointment')).toBe(true);
    expect(byRole(page.root, 'button', 'Export')).toBeNull();
    expect(hasText(page.root, '0 patients')).toBe(false);
  });

  it('notes that the list is cut, and a patient without visits', async () => {
    const page = await withChange((data) => {
      data.dashboard.unbookedPatients = {
        patients: [{ patient_id: 'enc/p2', full_name: 'Omar Said', initials: 'OS', last_session_date: null, days_inactive: 20, open_cases_count: 0 }],
        flagged_count: 12,
        truncated: true,
      };
    });

    expect(hasText(page.root, 'Showing the 1 longest-waiting of 12 — export for the full list.')).toBe(true);
    expect(hasText(page.root, '12 patients')).toBe(true);
    expect(hasText(page.root, 'No visits yet')).toBe(true);
    expect(hasText(page.root, '20 days')).toBe(true);
  });

  it('leaves the unbooked card out when the plan does not list patients', async () => {
    const page = await withChange((data) => {
      data.dashboard.unbookedPatients = null;
    });

    expect(headings(page.root)).not.toContain('Mid-treatment, nothing booked');
  });

  it('shows both reference panels, with their bars and units', async () => {
    const page = await loaded();

    expect(byRole(page.root, 'link', 'Bridge')?.getAttribute('href')).toBe('/physio-dashboard/exercises/details?exercise=enc%2Fe1');
    expect(hasText(page.root, '9×')).toBe(true);
    expect(hasText(page.root, '3 patients')).toBe(true);
    expect(hasText(page.root, 'Knee')).toBe(true);
    expect(hasText(page.root, '6cases')).toBe(true);
  });

  it('shows one reference panel when the plan has the other one out', async () => {
    const page = await withChange((data) => {
      data.dashboard.exerciseUsage = null;
    });

    expect(headings(page.root)).toEqual(expect.arrayContaining(['For reference', 'Body areas of new cases']));
    expect(headings(page.root)).not.toContain('Exercise library usage');
  });

  it('leaves the reference section out when the plan has both panels out', async () => {
    const page = await withChange((data) => {
      data.dashboard.exerciseUsage = null;
      data.dashboard.bodyAreas = null;
    });

    expect(headings(page.root)).not.toContain('For reference');
  });

  it('shows the empty reference panels when access is granted and there is no data', async () => {
    const page = await withChange((data) => {
      data.dashboard.exerciseUsage = { has_data: false, rows: [] };
      data.dashboard.bodyAreas = { has_data: false, rows: [] };
    });

    expect(headings(page.root)).toEqual(expect.arrayContaining(['Exercise library usage', 'Body areas of new cases']));
    expect(allByRole(page.root, 'status', /No data for this period/).length).toBeGreaterThanOrEqual(2);
  });

  it('keeps the empty chart states, with the wider-range hint', async () => {
    const page = await withChange((data) => {
      data.charts.dayPeakHours = { has_data: false };
      data.charts.appointmentsByStatus = { has_data: false };
    });

    expect(allByRole(page.root, 'status', /No data for this period/).length).toBeGreaterThanOrEqual(2);
    expect(hasText(page.root, 'Try selecting a wider date range')).toBe(true);
    expect(hasText(page.root, 'Completed–')).toBe(false);
  });

  it('counts the outcomes in the legend', async () => {
    const page = await loaded();

    expect(hasText(page.root, 'Completed30')).toBe(true);
    expect(hasText(page.root, 'Missed3')).toBe(true);
    expect(hasText(page.root, 'Cancelled1')).toBe(true);
    expect(hasText(page.root, 'Opened6')).toBe(true);
    expect(hasText(page.root, 'Closed4')).toBe(true);
  });

  it('shows a retryable error when the analysis fails', async () => {
    const page = await open(reply(500, {}));
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on(LIST, analysis());
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Tuesdays are your busiest day.'));
  });
});
