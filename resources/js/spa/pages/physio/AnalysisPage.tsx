import { useMemo, useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { CalendarDaysIcon, CheckCircleIcon, LockClosedIcon } from '@heroicons/react/24/outline';
import { ChartJs } from '../../components/charts/ChartJs';
import { BusyButton } from '../../components/loading/BusyButton';
import { EmptyState } from '../../components/ui/EmptyState';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { physioBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import { countChart, openedClosedChart, peakChart, readPalette, remindersChart, statusChart } from './analysisCharts';

type StatCards = {
  sessions_completed: number;
  sessions_completed_trend: string;
  sessions_completed_trend_up: boolean;
  active_patients: number;
  active_patients_trend: string;
  active_patients_trend_up: boolean;
  new_patients: number;
  new_patients_trend: string;
  new_patients_trend_up: boolean;
  sessions_in_period: number;
  sessions_in_period_trend: string;
  sessions_in_period_trend_up: boolean;
};

type HeatCell = { rated: number; missed: number; rate: number | null; level: number; sparse: boolean };
type HeatRow = { day: string; cells: HeatCell[]; rated: number; rate: number | null; sparse: boolean };

type AnalysisPayload = {
  period: string;
  dateFrom: string;
  dateTo: string;
  access: Record<string, boolean>;
  exports_enabled: boolean;
  exports_upgrade_plan: string | null;
  upgrade: Record<string, string | null>;
  dashboard: {
    statCards: StatCards | null;
    caseCompletionRate: {
      rate?: number;
      period_range?: string;
      closed_this_period?: number;
      caseload_in_period?: number;
      trend_positive?: boolean;
      trend_negative?: boolean;
      trend_display?: string;
      trend_label?: string;
    } | null;
    clinicalPainChange: {
      has_data?: boolean;
      relief?: number | null;
      lasting?: number | null;
      relief_sessions?: number;
      lasting_cases?: number;
      min_sessions?: number;
      min_cases?: number;
    } | null;
    unbookedPatients: {
      patients: { patient_id: string; full_name: string; initials: string; last_session_date: string | null; days_inactive: number; open_cases_count: number }[];
      flagged_count: number;
      truncated: boolean;
    } | null;
    remindersSent: { count: number; trend: string; trend_up: boolean } | null;
    exerciseUsage: { has_data: boolean; rows: { exercise_id: string; name: string; times_prescribed: number; patients: number; share: number }[] } | null;
    bodyAreas: { has_data: boolean; rows: { body_area: string; count: number; share: number }[] } | null;
    keyInsight: { message?: string };
  };
  charts: {
    appointmentsByStatus: { has_data?: boolean; labels?: string[]; completed?: number[]; missed?: number[]; cancelled?: number[]; totals?: Record<string, number>; sparse?: boolean };
    casesOpenedVsClosed: { has_data?: boolean; labels?: string[]; opened?: number[]; closed?: number[]; sparse?: boolean };
    peakHours: { has_data?: boolean; labels?: string[]; counts?: number[] };
    busiestDays: { has_data?: boolean; labels?: string[]; counts?: number[] };
    remindersSent: { has_data?: boolean; labels?: string[]; sent?: number[] };
    noShowBySlot: { has_data?: boolean; hours?: { label: string }[]; rows?: HeatRow[]; overall_rate?: number | null; missed?: number; rated?: number; min_sample?: number };
    bookingLeadTime: { has_data?: boolean; labels?: string[]; counts?: number[] };
    locked: Record<string, boolean>;
  };
};

function plural(count: number, word: string): string {
  return `${count} ${word}${count === 1 ? '' : 's'}`;
}

function Lock({ plan, height }: { plan: string | null; height: number }) {
  const label = plan ? `Available on ${plan} plan` : 'Not included in your plan';

  return (
    <div className="analytics-feature-lock" style={{ minHeight: height }} role="status" aria-label={label}>
      <div className="analytics-feature-lock__badge">
        <LockClosedIcon className="analytics-feature-lock__icon" aria-hidden="true" />
        <span>{label}</span>
      </div>
      <p className="analytics-feature-lock__hint">
        {plan ? 'Upgrade your subscription to unlock this insight.' : 'Contact support if you need this insight.'}
      </p>
    </div>
  );
}

function ChartEmpty({ title = 'No data for this period', description = 'Try selecting a wider date range' }: { title?: string; description?: string }) {
  return (
    <div className="analytics-chart-empty-wrap" style={{ height: 220 }}>
      <EmptyState title={title} description={description} size="compact" icon={CalendarDaysIcon} />
    </div>
  );
}

export function PhysioAnalysisPage() {
  usePageStyles({
    page: [
      'css/filament/Physio/Pages/analytics.css',
      'css/filament/Physio/Pages/appointments.css',
      'css/filament/modal-overlay.css',
    ],
    bundles: physioBundleStyles('Analysis'),
  });
  const [period, setPeriod] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [appliedFrom, setAppliedFrom] = useState('');
  const [appliedTo, setAppliedTo] = useState('');
  const [exporting, setExporting] = useState<string | null>(null);
  const filters = { period, dateFrom: appliedFrom, dateTo: appliedTo };
  const analysis = useQuery({
    queryKey: queryKeys.physio.analysis(filters),
    queryFn: async () => (await api.get<AnalysisPayload>('/physio/analysis', {
      params: {
        period: period || undefined,
        dateFrom: appliedFrom || undefined,
        dateTo: appliedTo || undefined,
      },
    })).data,
  });
  const remember = useMutation({
    mutationFn: async (next: string) => api.post('/physio/ui-prefs/period', { period: next }),
  });
  const data = analysis.data;
  const activePeriod = data?.period ?? 'monthly';
  const custom = appliedFrom !== '' && appliedTo !== '';
  const palette = useMemo(() => readPalette(document.querySelector('.analytics-page')), [data]);
  const charts = data?.charts;
  const statusConfig = useMemo(
    () => (charts?.appointmentsByStatus.has_data ? statusChart(charts.appointmentsByStatus, palette) : null),
    [charts, palette],
  );
  const casesConfig = useMemo(
    () => (charts?.casesOpenedVsClosed.has_data ? openedClosedChart(charts.casesOpenedVsClosed, palette) : null),
    [charts, palette],
  );
  const peakConfig = useMemo(
    () => (charts?.peakHours.has_data ? peakChart(charts.peakHours, palette) : null),
    [charts, palette],
  );
  const busiestConfig = useMemo(
    () => (charts?.busiestDays.has_data ? countChart('Sessions', charts.busiestDays, palette.volume) : null),
    [charts, palette],
  );
  const remindersConfig = useMemo(
    () => (charts?.remindersSent.has_data ? remindersChart(charts.remindersSent, palette) : null),
    [charts, palette],
  );
  const leadConfig = useMemo(
    () => (charts?.bookingLeadTime.has_data ? countChart('Bookings', charts.bookingLeadTime, palette.volume) : null),
    [charts, palette],
  );

  const choosePeriod = (next: string) => {
    setPeriod(next);
    setDateFrom('');
    setDateTo('');
    setAppliedFrom('');
    setAppliedTo('');
    remember.mutate(next);
  };

  const queueExport = async (url: string, fields: Record<string, string>) => {
    setExporting(url);
    try {
      const response = await axios.post(url, fields, {
        withCredentials: true,
        withXSRFToken: true,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      toast({ title: response.data.title ?? 'Export queued', body: response.data.body, status: 'info' });
    } catch {
      toast({ title: 'Export failed', body: 'The export could not be queued.', status: 'danger' });
    } finally {
      setExporting(null);
    }
  };

  const cards = data?.dashboard.statCards;
  const pain = data?.dashboard.clinicalPainChange;
  const completion = data?.dashboard.caseCompletionRate;
  const unbooked = data?.dashboard.unbookedPatients;
  const noShow = charts?.noShowBySlot;

  return (
    <div className="analytics-page">
      <header className="analytics-page__header">
        <div>
          <h1 className="analytics-page__title">Analytics</h1>
          <p className="analytics-page__subtitle">Track sessions, caseload trends, and clinical insights for your practice.</p>
        </div>
        <div className="analytics-page__header-actions">
          {data?.exports_enabled ? (
            <>
              <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit" onClick={() => void queueExport('/physio-dashboard/exports/analytics/pdf', { period: activePeriod, date_from: appliedFrom, date_to: appliedTo })}>
                <BusyButton idleLabel="Export PDF" busyLabel="Queuing…" busy={exporting === '/physio-dashboard/exports/analytics/pdf'} />
              </button>
              <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit" onClick={() => void queueExport('/physio-dashboard/exports/analytics/xlsx', { period: activePeriod, date_from: appliedFrom, date_to: appliedTo })}>
                <BusyButton idleLabel="Export Excel" busyLabel="Queuing…" busy={exporting === '/physio-dashboard/exports/analytics/xlsx'} />
              </button>
            </>
          ) : (
            <Lock plan={data?.exports_upgrade_plan ?? null} height={44} />
          )}
        </div>
      </header>

      <div className="analytics-card analytics-toolbar">
        <div className="analytics-toolbar__groups">
          <div className="analytics-filter-group">
            <span className="analytics-filter-group__label">Period</span>
            <div className="analytics-period-pills">
              {(['weekly', 'monthly', 'yearly'] as const).map((key) => (
                <button key={key} type="button" className={!custom && activePeriod === key ? 'is-active' : ''} onClick={() => choosePeriod(key)}>
                  {key === 'weekly' ? 'Weekly' : key === 'monthly' ? 'Monthly' : 'Yearly'}
                </button>
              ))}
            </div>
          </div>
          <div className="analytics-filter-group analytics-filter-group--date">
            <label htmlFor="analytics-date-from">Date range</label>
            <input id="analytics-date-from" type="date" aria-label="From date" value={dateFrom} onChange={(event) => setDateFrom(event.target.value)} />
            <span className="date-to">to</span>
            <input id="analytics-date-to" type="date" aria-label="To date" value={dateTo} onChange={(event) => setDateTo(event.target.value)} />
            <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit pcd-btn--compact analytics-date-range__apply" disabled={dateFrom === '' || dateTo === ''} onClick={() => { setAppliedFrom(dateFrom); setAppliedTo(dateTo); }}>
              <BusyButton idleLabel="Apply" busyLabel="Applying…" busy={analysis.isFetching} />
            </button>
            {custom && (
              <button type="button" className="pcd-btn pcd-btn--ghost pcd-btn--section-edit pcd-btn--compact" aria-label="Clear date range" onClick={() => { setDateFrom(''); setDateTo(''); setAppliedFrom(''); setAppliedTo(''); }}>
                <span className="pcd-btn__label">Clear</span>
              </button>
            )}
          </div>
        </div>
      </div>

      <div className={`analytics-stat-grid${data?.access.reminders_sent ? ' analytics-stat-grid--five' : ''}${data && !data.access.stat_cards ? ' is-locked-preview' : ''}`}>
        <Stat label="Sessions completed" value={cards?.sessions_completed ?? 0} trend={cards?.sessions_completed_trend ?? '0'} up={cards?.sessions_completed_trend_up ?? true} />
        <Stat label="Active patients" value={cards?.active_patients ?? 0} trend={cards?.active_patients_trend ?? '0'} up={cards?.active_patients_trend_up ?? true} />
        <Stat label="New patients" value={cards?.new_patients ?? 0} trend={cards?.new_patients_trend ?? '0'} up={cards?.new_patients_trend_up ?? true} />
        <Stat label="Appointments held" value={cards?.sessions_in_period ?? 0} trend={cards?.sessions_in_period_trend ?? '0'} up={cards?.sessions_in_period_trend_up ?? true} />
        {data?.access.reminders_sent && (
          <Stat label="Reminders sent" value={data.dashboard.remindersSent?.count ?? 0} trend={data.dashboard.remindersSent?.trend ?? '0'} up={data.dashboard.remindersSent?.trend_up ?? true} />
        )}
      </div>

      {data?.dashboard.keyInsight.message && (
        <div className="analytics-insight">
          <span className="analytics-insight-dot" aria-hidden="true" />
          <p className="analytics-insight-text"><strong>Key insight</strong> — {data.dashboard.keyInsight.message}</p>
        </div>
      )}

      {unbooked && (
        <div className="analytics-card analytics-chart-card analytics-inactive-card analytics-unbooked-card">
          <span className="analytics-eyebrow">Needs attention</span>
          <div className="analytics-inactive-header">
            <h2 className="analytics-chart-title">Mid-treatment, nothing booked</h2>
            {unbooked.flagged_count > 0 && (
              <div className="analytics-inactive-header-actions">
                <span className="analytics-flag-badge">{plural(unbooked.flagged_count, 'patient')}</span>
              </div>
            )}
          </div>
          <div className="analytics-inactive-scroll inactive-scroll">
            <table className="analytics-table analytics-inactive-table">
              <thead>
                <tr>
                  <th scope="col" className="analytics-inactive-col-patient">Patient</th>
                  <th scope="col" className="analytics-inactive-col-session">Last activity</th>
                  <th scope="col" className="analytics-inactive-col-days">Days since activity</th>
                  <th scope="col" className="analytics-inactive-col-cases">Open cases</th>
                </tr>
              </thead>
              <tbody>
                {unbooked.patients.length === 0 ? (
                  <tr>
                    <td colSpan={4} className="analytics-inactive-empty">
                      <CheckCircleIcon className="analytics-inactive-empty__icon" aria-hidden="true" />
                      <p>Every patient with an open case has a next appointment</p>
                    </td>
                  </tr>
                ) : unbooked.patients.map((patient) => (
                  <tr key={patient.patient_id}>
                    <td className="analytics-inactive-col-patient">
                      <PanelLink to={`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patient.patient_id)}`} className="analytics-patient-cell analytics-patient-link">
                        <span className="analytics-avatar" aria-hidden="true">{patient.initials}</span>
                        <span className="analytics-patient-name" title={patient.full_name}>{patient.full_name}</span>
                      </PanelLink>
                    </td>
                    <td className="analytics-inactive-col-session">{patient.last_session_date || <span className="analytics-null">No visits yet</span>}</td>
                    <td className="analytics-inactive-col-days">
                      <span className={`analytics-pill ${patient.days_inactive > 35 ? 'analytics-pill--red' : 'analytics-pill--amber'}`}>{plural(patient.days_inactive, 'day')}</span>
                    </td>
                    <td className="analytics-inactive-col-cases">{patient.open_cases_count} open</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {unbooked.truncated && (
            <p className="analytics-inactive-truncated-note">
              Showing the {unbooked.patients.length} longest-waiting of {unbooked.flagged_count} — export for the full list.
            </p>
          )}
        </div>
      )}

      <div className="analytics-two-col">
        <div className="analytics-card analytics-chart-card">
          <span className="analytics-eyebrow">Appointment outcomes</span>
          <h2 className="analytics-chart-title">Appointments by status</h2>
          <div className="analytics-legend">
            {(['completed', 'missed', 'cancelled'] as const).map((key) => (
              <span className="analytics-legend-item" key={key}>
                <span className={`analytics-legend-swatch analytics-legend-swatch--${key}`} />
                {key[0].toUpperCase() + key.slice(1)}
                <span className="analytics-legend-count">{charts?.appointmentsByStatus.totals?.[key] ?? 0}</span>
              </span>
            ))}
          </div>
          {statusConfig ? <div className="analytics-chart-wrap h-[220px]"><ChartJs config={statusConfig} /></div> : <ChartEmpty />}
        </div>
        <div className="analytics-card analytics-chart-card analytics-pain-card">
          <span className="analytics-eyebrow">Clinical insights</span>
          <h2 className="analytics-chart-title">Pain relief vs lasting change</h2>
          {pain === null || pain === undefined ? (
            <Lock plan={data?.upgrade.clinical_pain_change ?? null} height={180} />
          ) : pain.has_data ? (
            <div className="analytics-pain-card__pair">
              <div className="analytics-pain-card__metric">
                <p className="analytics-pain-card__label">Session change</p>
                <p className="analytics-pain-card__value">{pain.relief === null || pain.relief === undefined ? 'Not enough sessions yet' : <>{pain.relief.toFixed(1)} <span className="analytics-pain-card__unit">points</span></>}</p>
                <p className="analytics-pain-card__meta">{plural(pain.relief_sessions ?? 0, 'session')}</p>
              </div>
              <div className="analytics-pain-card__metric">
                <p className="analytics-pain-card__label">Case change</p>
                <p className="analytics-pain-card__value">{pain.lasting === null || pain.lasting === undefined ? 'Not enough cases yet' : <>{pain.lasting.toFixed(1)} <span className="analytics-pain-card__unit">points</span></>}</p>
                <p className="analytics-pain-card__meta">{plural(pain.lasting_cases ?? 0, 'case')}</p>
              </div>
            </div>
          ) : (
            <ChartEmpty title="No scored sessions in this period" description="Record pain before and after a session to see it here." />
          )}
        </div>
      </div>

      {data?.access.reminders_sent && (
        <div className="analytics-card analytics-chart-card analytics-reminders-card">
          <span className="analytics-eyebrow">Patient reminders</span>
          <h2 className="analytics-chart-title">WhatsApp reminders sent</h2>
          {remindersConfig ? <div className="analytics-chart-wrap analytics-chart-wrap--reminders"><ChartJs config={remindersConfig} /></div> : <ChartEmpty />}
        </div>
      )}

      <div className="analytics-two-col">
        <div className="analytics-card analytics-chart-card">
          <span className="analytics-eyebrow">Caseload</span>
          <h2 className="analytics-chart-title">Cases opened vs closed</h2>
          {charts?.locked.casesOpenedVsClosed ? <Lock plan={data?.upgrade.case_opened_closed ?? null} height={200} /> : casesConfig ? <div className="analytics-chart-wrap h-[200px]"><ChartJs config={casesConfig} /></div> : <ChartEmpty />}
        </div>
        <div className="analytics-card analytics-chart-card analytics-case-completion-card">
          <span className="analytics-eyebrow">Throughput</span>
          <h2 className="analytics-chart-title">Case completion rate</h2>
          {completion ? (
            <div className="analytics-case-completion-body" style={{ ['--completion-rate' as string]: Math.min(100, Math.max(0, completion.rate ?? 0)) }}>
              {completion.period_range && <p className="analytics-case-completion-period">{completion.period_range}</p>}
              <div className="analytics-case-completion-ring">
                <p className="analytics-case-completion-rate-value">{(completion.rate ?? 0).toFixed(1)}%</p>
                <p className="analytics-case-completion-rate-caption">Completion rate</p>
              </div>
              <p className="analytics-case-completion-counts">{completion.closed_this_period ?? 0} of {completion.caseload_in_period ?? 0} cases closed</p>
              <span className={`analytics-case-completion-trend-chip ${completion.trend_positive ? 'analytics-case-completion-trend-chip--up' : completion.trend_negative ? 'analytics-case-completion-trend-chip--down' : 'analytics-case-completion-trend-chip--neutral'}`}>
                {completion.trend_display ?? `${completion.trend_label ?? '0'} vs previous period`}
              </span>
            </div>
          ) : (
            <Lock plan={data?.upgrade.case_completion_rate ?? null} height={180} />
          )}
        </div>
      </div>

      <div className="analytics-two-col analytics-two-col--equal">
        <div className="analytics-card analytics-chart-card">
          <span className="analytics-eyebrow">Demand by hour</span>
          <h2 className="analytics-chart-title">Peak appointment hours</h2>
          {charts?.locked.peakHours ? <Lock plan={data?.upgrade.session_peak_hours ?? null} height={220} /> : peakConfig ? <div className="analytics-peak-chart-wrap"><ChartJs config={peakConfig} /></div> : <ChartEmpty />}
        </div>
        <div className="analytics-card analytics-chart-card">
          <span className="analytics-eyebrow">Demand by day</span>
          <h2 className="analytics-chart-title">Busiest days of the week</h2>
          {charts?.locked.busiestDays ? <Lock plan={data?.upgrade.session_busiest_days ?? null} height={220} /> : busiestConfig ? <div className="analytics-chart-wrap h-[220px]"><ChartJs config={busiestConfig} /></div> : <ChartEmpty />}
        </div>
      </div>

      <div className="analytics-two-col analytics-two-col--equal">
        <div className="analytics-card analytics-chart-card analytics-noshow-card">
          <span className="analytics-eyebrow">Attendance</span>
          <h2 className="analytics-chart-title">No-show rate by weekday and hour</h2>
          {charts?.locked.noShowBySlot ? <Lock plan={data?.upgrade.no_show_by_slot ?? null} height={250} /> : noShow?.has_data && noShow.rows && noShow.hours ? (
            <>
              <p className="analytics-noshow-summary">
                {noShow.overall_rate !== null && noShow.overall_rate !== undefined ? <><strong>{noShow.overall_rate}%</strong> overall · {noShow.missed} missed of {noShow.rated}</> : <><strong>Not enough completed or missed appointments to calculate</strong> · {noShow.missed} missed of {noShow.rated}</>}
              </p>
              <div className="analytics-heatmap-scroll">
                <table className="analytics-heatmap">
                  <caption className="analytics-sr-only">No-show rate by weekday and start hour</caption>
                  <thead>
                    <tr>
                      <th scope="col"><span className="analytics-sr-only">Day</span></th>
                      {noShow.hours.map((hour) => <th scope="col" key={hour.label}>{hour.label}</th>)}
                      <th scope="col">Day</th>
                    </tr>
                  </thead>
                  <tbody>
                    {noShow.rows.map((row) => (
                      <tr key={row.day}>
                        <th scope="row">{row.day}</th>
                        {row.cells.map((cell, index) => (
                          <td key={`${row.day}-${noShow.hours?.[index]?.label}`} className={`analytics-heat analytics-heat--${cell.level}${cell.sparse ? ' analytics-heat--sparse' : ''}`}>
                            {cell.rate !== null ? `${cell.rate}%` : ''}
                          </td>
                        ))}
                        <td className={`analytics-heat-total${row.sparse ? ' analytics-heat--sparse' : ''}`}>{row.rate !== null ? `${row.rate}%` : '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </>
          ) : <ChartEmpty title="No attended or missed appointments in this period" description="Completed or missed appointments build the rate." />}
        </div>
        <div className="analytics-card analytics-chart-card">
          <span className="analytics-eyebrow">Booking habits</span>
          <h2 className="analytics-chart-title">Booking lead time</h2>
          {charts?.locked.bookingLeadTime ? <Lock plan={data?.upgrade.booking_lead_time ?? null} height={220} /> : leadConfig ? <div className="analytics-chart-wrap h-[220px]"><ChartJs config={leadConfig} /></div> : <ChartEmpty />}
        </div>
      </div>

      {(data?.dashboard.exerciseUsage || data?.dashboard.bodyAreas) && (
        <div className="analytics-reference">
          <h2 className="analytics-reference__heading">For reference</h2>
          <div className="analytics-two-col analytics-two-col--equal">
            {data.dashboard.exerciseUsage && (
              <div className="analytics-card analytics-chart-card analytics-barlist-card">
                <span className="analytics-eyebrow">Exercise library</span>
                <h2 className="analytics-chart-title">Exercise library usage</h2>
                {data.dashboard.exerciseUsage.has_data ? (
                  <ul className="analytics-barlist">
                    {data.dashboard.exerciseUsage.rows.map((row) => (
                      <li className="analytics-barlist__row" key={row.exercise_id}>
                        <PanelLink className="analytics-barlist__label analytics-patient-link" to={`/physio-dashboard/exercises/details?exercise=${encodeURIComponent(row.exercise_id)}`}>{row.name}</PanelLink>
                        <span className="analytics-barlist__track" aria-hidden="true"><span className="analytics-barlist__fill" style={{ width: `${row.share}%` }} /></span>
                        <span className="analytics-barlist__value">{row.times_prescribed}× <span className="analytics-barlist__sub">{plural(row.patients, 'patient')}</span></span>
                      </li>
                    ))}
                  </ul>
                ) : <ChartEmpty />}
              </div>
            )}
            {data.dashboard.bodyAreas && (
              <div className="analytics-card analytics-chart-card analytics-barlist-card">
                <span className="analytics-eyebrow">Case mix</span>
                <h2 className="analytics-chart-title">Body areas of new cases</h2>
                {data.dashboard.bodyAreas.has_data ? (
                  <ul className="analytics-barlist">
                    {data.dashboard.bodyAreas.rows.map((row) => (
                      <li className="analytics-barlist__row" key={row.body_area}>
                        <span className="analytics-barlist__label">{row.body_area}</span>
                        <span className="analytics-barlist__track" aria-hidden="true"><span className="analytics-barlist__fill analytics-barlist__fill--caseload" style={{ width: `${row.share}%` }} /></span>
                        <span className="analytics-barlist__value">{row.count}</span>
                      </li>
                    ))}
                  </ul>
                ) : <ChartEmpty />}
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
}

function Stat({ label, value, trend, up }: { label: string; value: number; trend: string; up: boolean }) {
  return (
    <div className="analytics-card analytics-stat-card">
      <div>
        <p className="analytics-stat-label">{label}</p>
        <p className="analytics-stat-value">{value}</p>
        <p className={`analytics-stat-trend ${up ? 'analytics-stat-trend--up' : 'analytics-stat-trend--down'}`}>{trend}</p>
      </div>
    </div>
  );
}
