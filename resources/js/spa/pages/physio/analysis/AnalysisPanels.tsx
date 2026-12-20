import { useMemo, type ReactNode } from 'react';
import { AlarmClockOffIcon, CalendarOffIcon, ChartBarIcon, FolderXIcon, PersonStandingIcon, TrendingDownIcon } from '@/components/common/icons';
import { Badge } from '@/components/common/Badge';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { PeakBarChart } from '@/components/common/canvas/charts/PeakBarChart';
import { EmptyState } from '@/components/common/EmptyState';
import { FeatureLock, LockedActionButton } from '@/components/common/FeatureLock';
import type { IconComponent } from '@/components/common/icons';
import { AttentionTable, type AttentionRow } from '@/components/common/insights/AttentionTable';
import { BarList } from '@/components/common/insights/BarList';
import { CompletionSummary } from '@/components/common/insights/CompletionSummary';
import { HeatmapTable, type HeatmapRow } from '@/components/common/insights/HeatmapTable';
import { InsightCard } from '@/components/common/insights/InsightCard';
import { ChartSlot, type ChartSlotHeight } from '@/components/common/insights/InsightLayout';
import { InsightLegend } from '@/components/common/insights/InsightLegend';
import { InsightSummary } from '@/components/common/insights/InsightSummary';
import { PainChangeBars, PainChangeTiles } from '@/components/common/insights/PainChange';
import { SoftButton } from '@/components/common/SoftButton';
import type { Analysis, AnalysisUpgradeKey } from '@/lib/api/physio/analysis';
import type { Locale } from '@/lib/i18n/translator';
import { formatPercent, formatServerDay } from '@/lib/dates/format';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import { hourLabel, weekdayLabel, withAxisLabels } from './serverLabels';
import { busiestChart, leadTimeChart, openedClosedChart, peakChart, peakIndexOf, remindersChart, statusChart, type Palette } from '../analysisCharts';

const PENDING = '–';

type PanelProps = {
  /** The analysis, or undefined until the first answer. */
  data: Analysis | undefined;
  palette: Palette | null;
};

const sum = (values?: number[]) => (values ?? []).reduce((total, value) => total + value, 0);
const oneDecimal = (value: number) => value.toFixed(1);

/** The empty state of a chart panel, in the chart's reserved height. */
function ChartEmpty({ height, icon, title, description }: { height: ChartSlotHeight; icon: IconComponent; title?: string; description?: string }) {
  const { t } = useT();

  return (
    <ChartSlot height={height}>
      <EmptyState
        size="compact"
        icon={icon}
        title={title ?? t('physio.analysis_page.no_data_for_this_period')}
        description={description ?? t('physio.analysis_page.try_selecting_a_wider_date_range')}
      />
    </ChartSlot>
  );
}

/** What a locked panel shows: the plan that grants the metric. */
function Locked({ data, metric, height }: { data: Analysis | undefined; metric: AnalysisUpgradeKey; height: 180 | 200 | 220 | 250 }) {
  return <FeatureLock plan={data?.upgrade?.[metric] ?? null} height={height} />;
}

export function PeakHoursCard({ data, palette }: PanelProps) {
  const { t } = useT();
  const series = data?.charts.peakHours;
  const { locale } = useLocale();
  const config = useMemo(() => (series?.has_data && palette ? peakChart(withAxisLabels(series, locale), palette) : null), [series, palette, locale]);

  return (
    <InsightCard
      eyebrow={t('physio.analysis_page.eyebrow_demand_by_hour')}
      title={t('physio.analysis_page.peak_appointment_hours')}
      tip={{ label: t('physio.analysis_page.about_peak_hours'), text: t('physio.analysis_page.tip_peak_hours') }}
    >
      {data?.charts.locked.peakHours ? (
        <Locked data={data} metric="session_peak_hours" height={220} />
      ) : config && series ? (
        <ChartSlot height={220}>
          <PeakBarChart config={config} peakIndex={peakIndexOf(series)} label={t('physio.analysis_page.peak')} />
        </ChartSlot>
      ) : (
        <ChartEmpty height={220} icon={AlarmClockOffIcon} />
      )}
    </InsightCard>
  );
}

export function BusiestDaysCard({ data, palette }: PanelProps) {
  const { t } = useT();
  const series = data?.charts.busiestDays;
  const { locale } = useLocale();
  const config = useMemo(() => (series?.has_data && palette ? busiestChart(withAxisLabels(series, locale), palette) : null), [series, palette, locale]);

  return (
    <InsightCard
      eyebrow={t('physio.analysis_page.eyebrow_demand_by_day')}
      title={t('physio.analysis_page.busiest_days')}
      tip={{ label: t('physio.analysis_page.about_busiest_days'), text: t('physio.analysis_page.tip_busiest_days'), align: 'end' }}
    >
      {data?.charts.locked.busiestDays ? (
        <Locked data={data} metric="session_busiest_days" height={220} />
      ) : config ? (
        <ChartSlot height={220}>
          <ChartJs config={config} lazy />
        </ChartSlot>
      ) : (
        <ChartEmpty height={220} icon={CalendarOffIcon} />
      )}
    </InsightCard>
  );
}

export function UnbookedCard({ data, onBook, onExport, exporting }: { data: Analysis; onBook: (patientId: string) => void; onExport: () => void; exporting: boolean }) {
  const { t, tChoice } = useT();
  const { locale } = useLocale();
  const unbooked = data.dashboard.unbookedPatients;
  if (!unbooked) {
    return null;
  }

  const rows: AttentionRow[] = unbooked.patients.map((patient) => ({
    key: patient.patient_id,
    name: patient.full_name,
    initials: patient.initials,
    to: `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patient.patient_id)}`,
    lastActivity: locale === 'ar' && patient.last_session_date ? formatServerDay(patient.last_session_date, locale) : patient.last_session_date,
    days: patient.days_inactive,
    daysText: tChoice('physio.analysis_page.days_count', patient.days_inactive),
    openCases: patient.open_cases_count,
    openText: t('physio.analysis_page.open_count', { count: patient.open_cases_count }),
    bookLabel: t('physio.analysis_page.book_aria', { name: patient.full_name }),
    onBook: () => onBook(patient.patient_id),
  }));
  const exportLabel = t('physio.analysis_page.export');
  const reason = data.exports_upgrade_plan ? t('physio.analysis_page.export_lock_plan', { plan: data.exports_upgrade_plan }) : t('physio.analysis_page.export_lock_none');

  return (
    <InsightCard
      eyebrow={t('physio.analysis_page.eyebrow_needs_attention')}
      title={t('physio.analysis_page.mid_treatment_nothing_booked')}
      tip={{ label: t('physio.analysis_page.about_unbooked'), text: t('physio.analysis_page.tip_unbooked') }}
      headerEnd={
        unbooked.flagged_count > 0 ? (
          <>
            <Badge tone="warning">{tChoice('physio.analysis_page.unbooked_badge', unbooked.flagged_count)}</Badge>
            {data.exports_enabled ? (
              <SoftButton tone="info" size="compact" onClick={onExport} busy={exporting} busyLabel={t('physio.analysis_page.queuing')}>
                {exportLabel}
              </SoftButton>
            ) : (
              <LockedActionButton compact label={exportLabel} reason={reason} />
            )}
          </>
        ) : undefined
      }
    >
      <AttentionTable
        rows={rows}
        labels={{
          patient: t('physio.analysis_page.patient'),
          lastActivity: t('physio.analysis_page.last_activity'),
          days: t('physio.analysis_page.days_since_activity'),
          openCases: t('physio.analysis_page.open_cases'),
          actions: t('physio.analysis_page.actions'),
          book: t('physio.analysis_page.book'),
          noVisits: t('physio.analysis_page.no_visits_yet'),
          empty: t('physio.analysis_page.unbooked_empty'),
        }}
        footnote={unbooked.truncated ? t('physio.analysis_page.unbooked_truncated', { shown: unbooked.patients.length, total: unbooked.flagged_count }) : undefined}
      />
    </InsightCard>
  );
}

export function StatusCard({ data, palette }: PanelProps) {
  const { t } = useT();
  const series = data?.charts.appointmentsByStatus;
  const { locale } = useLocale();
  const config = useMemo(() => (series?.has_data && palette ? statusChart(withAxisLabels(series, locale), palette) : null), [series, palette, locale]);
  const count = (key: string) => (data ? (series?.totals?.[key] ?? 0) : PENDING);

  return (
    <InsightCard
      eyebrow={t('physio.analysis_page.eyebrow_appointment_outcomes')}
      title={t('physio.analysis_page.appointments_by_status')}
      tip={{ label: t('physio.analysis_page.about_status'), text: t('physio.analysis_page.tip_status') }}
      legend={
        <InsightLegend
          items={[
            { swatch: 'completed', label: t('physio.analysis_page.legend_completed'), count: count('completed') },
            { swatch: 'missed', label: t('physio.analysis_page.legend_missed'), count: count('missed') },
            { swatch: 'cancelled', label: t('physio.analysis_page.legend_cancelled'), count: count('cancelled') },
          ]}
        />
      }
    >
      {config ? (
        <ChartSlot height={220}>
          <ChartJs config={config} lazy />
        </ChartSlot>
      ) : (
        <ChartEmpty height={220} icon={CalendarOffIcon} />
      )}
    </InsightCard>
  );
}

export function PainCard({ data }: { data: Analysis | undefined }) {
  const { t, tChoice } = useT();
  const pain = data?.dashboard.clinicalPainChange;
  const tip = { label: t('physio.analysis_page.about_pain'), text: t('physio.analysis_page.tip_pain'), align: 'end' as const };
  const relief = pain?.relief ?? null;
  const lasting = pain?.lasting ?? null;
  const max = Math.max(1, relief ?? 0, lasting ?? 0);
  const share = (value: number | null) => (value === null ? 0 : Math.min(100, Math.max(0, (value / max) * 100)));
  const figure = (value: number | null) => (value === null ? '—' : oneDecimal(value));
  const needs = (figureValue: number | null, count: number | undefined) => (figureValue === null ? t('physio.analysis_page.pain_needs', { count: count ?? 0 }) : '');

  let body: ReactNode = null;
  if (pain === null) {
    body = <Locked data={data} metric="clinical_pain_change" height={180} />;
  } else if (pain && !pain.has_data) {
    body = (
      <EmptyState
        size="compact"
        icon={TrendingDownIcon}
        title={t('physio.analysis_page.no_scored_sessions_in_this_period')}
        description={t('physio.analysis_page.pain_empty_description')}
      />
    );
  } else if (pain) {
    body = (
      <>
        <PainChangeTiles
          metrics={[
            {
              key: 'session',
              label: t('physio.analysis_page.session_change'),
              value: relief === null ? null : oneDecimal(relief),
              unit: t('physio.analysis_page.points_unit'),
              pending: t('physio.analysis_page.not_enough_sessions'),
              meta: `${tChoice('physio.analysis_page.pain_sessions_count', pain.relief_sessions ?? 0)}${needs(relief, pain.min_sessions)}`,
            },
            {
              key: 'case',
              label: t('physio.analysis_page.case_change'),
              value: lasting === null ? null : oneDecimal(lasting),
              unit: t('physio.analysis_page.points_unit'),
              pending: t('physio.analysis_page.not_enough_cases'),
              meta: `${tChoice('physio.analysis_page.pain_cases_count', pain.lasting_cases ?? 0)}${needs(lasting, pain.min_cases)}`,
            },
          ]}
        />
        {relief !== null || lasting !== null ? (
          <PainChangeBars
            label={t('physio.analysis_page.pain_comparison')}
            bars={[
              { key: 'session', label: t('physio.analysis_page.pain_comparison_session'), percent: share(relief), value: figure(relief), tone: 'volume' },
              { key: 'case', label: t('physio.analysis_page.pain_comparison_case'), percent: share(lasting), value: figure(lasting), tone: 'closed' },
            ]}
          />
        ) : null}
      </>
    );
  }

  return (
    <InsightCard eyebrow={t('physio.analysis_page.eyebrow_clinical_insights')} title={t('physio.analysis_page.pain_relief_vs_lasting_change')} tip={tip} tipPlacement="end" minHeight="chart">
      {body}
    </InsightCard>
  );
}

export function RemindersCard({ data, palette }: PanelProps) {
  const { t } = useT();
  const series = data?.charts.remindersSent;
  const { locale } = useLocale();
  const config = useMemo(() => (series?.has_data && palette ? remindersChart(withAxisLabels(series, locale), palette) : null), [series, palette, locale]);

  return (
    <InsightCard
      eyebrow={t('physio.analysis_page.eyebrow_patient_reminders')}
      title={t('physio.analysis_page.whatsapp_reminders_sent')}
      tip={{ label: t('physio.analysis_page.about_reminders_chart'), text: t('physio.analysis_page.tip_reminders_chart') }}
      legend={<InsightLegend items={[{ swatch: 'volume', label: t('physio.analysis_page.reminders_sent') }]} />}
    >
      {config ? (
        <ChartSlot height={200}>
          <ChartJs config={config} lazy />
        </ChartSlot>
      ) : (
        <ChartEmpty height={200} icon={CalendarOffIcon} />
      )}
    </InsightCard>
  );
}

export function CasesCard({ data, palette }: PanelProps) {
  const { t } = useT();
  const series = data?.charts.casesOpenedVsClosed;
  const locked = data?.charts.locked.casesOpenedVsClosed === true;
  const { locale } = useLocale();
  const config = useMemo(() => (series?.has_data && palette ? openedClosedChart(withAxisLabels(series, locale), palette) : null), [series, palette, locale]);

  return (
    <InsightCard
      eyebrow={t('physio.analysis_page.eyebrow_caseload')}
      title={t('physio.analysis_page.cases_opened_vs_closed')}
      tip={{ label: t('physio.analysis_page.about_cases'), text: t('physio.analysis_page.tip_cases') }}
      legend={
        locked ? undefined : (
          <InsightLegend
            items={[
              { swatch: 'volume', label: t('physio.analysis_page.legend_opened'), count: data ? sum(series?.opened) : PENDING },
              { swatch: 'closed', label: t('physio.analysis_page.legend_closed'), count: data ? sum(series?.closed) : PENDING },
            ]}
          />
        )
      }
    >
      {locked ? (
        <Locked data={data} metric="case_opened_closed" height={200} />
      ) : config ? (
        <ChartSlot height={200}>
          <ChartJs config={config} lazy />
        </ChartSlot>
      ) : (
        <ChartEmpty height={200} icon={FolderXIcon} />
      )}
    </InsightCard>
  );
}

export function CompletionCard({ data }: { data: Analysis | undefined }) {
  const { t } = useT();
  const { locale } = useLocale();
  const completion = data?.dashboard.caseCompletionRate;
  const rate = Number(completion?.rate ?? 0);

  return (
    <InsightCard eyebrow={t('physio.analysis_page.eyebrow_throughput')} title={t('physio.analysis_page.case_completion_rate')} minHeight="completion">
      {completion === null ? (
        <Locked data={data} metric="case_completion_rate" height={180} />
      ) : completion ? (
        <CompletionSummary
          period={completion.period_range}
          value={rate}
          rate={formatPercent(oneDecimal(rate), locale)}
          caption={t('physio.analysis_page.completion_rate')}
          counts={t('physio.analysis_page.cases_closed_of', { closed: completion.closed_this_period ?? 0, caseload: completion.caseload_in_period ?? 0 })}
          trend={completion.trend_positive ? 'up' : completion.trend_negative ? 'down' : 'flat'}
          trendText={completion.trend_display ?? t('physio.analysis_page.trend_vs_previous', { label: completion.trend_label ?? '0' })}
        />
      ) : null}
    </InsightCard>
  );
}

function heatmapRows(slots: NonNullable<Analysis['charts']['noShowBySlot']>, t: ReturnType<typeof useT>['t'], locale: Locale): HeatmapRow[] {
  const hours = slots.hours ?? [];

  return (slots.rows ?? []).map((row) => ({
    day: weekdayLabel(row.day, locale),
    cells: row.cells.map((cell, index) => {
      const hour = hourLabel(hours[index]?.label ?? '', locale);
      const named = { day: weekdayLabel(row.day, locale), hour, missed: cell.missed, rated: cell.rated, rate: cell.rate ?? 0 };
      let label = t('physio.analysis_page.no_show_cell_aria_none', named);
      if (cell.rated > 0) {
        label = cell.rate !== null ? t('physio.analysis_page.no_show_cell_aria_rate', named) : t('physio.analysis_page.no_show_cell_aria_sparse', named);
      }

      return {
        level: cell.level,
        sparse: cell.sparse,
        text: cell.rate !== null ? formatPercent(cell.rate, locale) : null,
        title: cell.rated > 0 ? t(cell.sparse ? 'physio.analysis_page.no_show_cell_title_sparse' : 'physio.analysis_page.no_show_cell_title', named) : undefined,
        label,
      };
    }),
    total: {
      text: row.rate !== null ? formatPercent(row.rate, locale) : '—',
      sparse: row.sparse,
      title: row.rated > 0 ? t('physio.analysis_page.no_show_total_title', { rated: row.rated }) : undefined,
      label:
        row.rated > 0
          ? t(row.rate !== null ? 'physio.analysis_page.no_show_total_aria_rate' : 'physio.analysis_page.no_show_total_aria_sparse', { day: weekdayLabel(row.day, locale), rated: row.rated, rate: row.rate ?? 0 })
          : t('physio.analysis_page.no_show_total_aria_none', { day: weekdayLabel(row.day, locale) }),
    },
  }));
}

export function NoShowCard({ data }: { data: Analysis | undefined }) {
  const { t } = useT();
  const { locale } = useLocale();
  const slots = data?.charts.noShowBySlot;
  const locked = data?.charts.locked.noShowBySlot === true;
  const rows = useMemo(() => (slots?.has_data ? heatmapRows(slots, t, locale) : []), [slots, t, locale]);
  const missedOf = slots ? t('physio.analysis_page.no_show_missed_of', { missed: slots.missed ?? 0, rated: slots.rated ?? 0 }) : '';

  let body: ReactNode;
  if (locked) {
    body = <Locked data={data} metric="no_show_by_slot" height={250} />;
  } else if (slots?.has_data) {
    body = (
      <>
        <InsightSummary>
          {slots.overall_rate !== null && slots.overall_rate !== undefined ? (
            <>
              <strong>{formatPercent(slots.overall_rate, locale)}</strong> {t('physio.analysis_page.no_show_overall')} · {missedOf}
            </>
          ) : (
            <>
              <strong>{t('physio.analysis_page.no_show_not_enough')}</strong> · {missedOf} {t('physio.analysis_page.no_show_rate_needs', { count: slots.min_sample ?? 0 })}
            </>
          )}
        </InsightSummary>
        <HeatmapTable
          caption={t('physio.analysis_page.no_show_caption')}
          dayHeading={t('physio.analysis_page.day')}
          hours={(slots.hours ?? []).map((hour) => hourLabel(hour.label, locale))}
          rows={rows}
          legend={{ label: t('physio.analysis_page.no_show_legend'), low: t('physio.analysis_page.low'), high: t('physio.analysis_page.high'), aria: t('physio.analysis_page.no_show_legend_aria') }}
        />
      </>
    );
  } else {
    body = (
      <>
        {data ? null : <InsightSummary pending />}
        <ChartEmpty
          height={250}
          icon={CalendarOffIcon}
          title={data ? t('physio.analysis_page.no_show_empty_title') : t('physio.analysis_page.loading')}
          description={data ? t('physio.analysis_page.no_show_empty_description') : ''}
        />
      </>
    );
  }

  return (
    <InsightCard
      eyebrow={t('physio.analysis_page.eyebrow_attendance')}
      title={t('physio.analysis_page.no_show_by_weekday_and_hour')}
      tip={{ label: t('physio.analysis_page.about_no_show'), text: t('physio.analysis_page.tip_no_show', { min: slots?.min_sample ?? 10 }) }}
    >
      {body}
    </InsightCard>
  );
}

export function LeadTimeCard({ data, palette }: PanelProps) {
  const { t, tChoice } = useT();
  const series = data?.charts.bookingLeadTime;
  const locked = data?.charts.locked.bookingLeadTime === true;
  const config = useMemo(() => (series?.has_data && palette ? leadTimeChart(series, palette) : null), [series, palette]);
  const backdated = series?.backdated ?? 0;

  let body: ReactNode;
  if (locked) {
    body = <Locked data={data} metric="booking_lead_time" height={200} />;
  } else if (config && series) {
    body = (
      <>
        <InsightSummary>
          {t('physio.analysis_page.lead_median')} <strong>{tChoice('physio.analysis_page.lead_days', series.median_days ?? 0)}</strong> · {t('physio.analysis_page.lead_same_day', { share: series.same_day_share ?? 0 })} ·{' '}
          {t('physio.analysis_page.lead_bookings', { total: series.total ?? 0 })}
          {backdated > 0 ? ` · ${t('physio.analysis_page.lead_backdated', { count: backdated })}` : null}
        </InsightSummary>
        <ChartSlot height={200}>
          <ChartJs config={config} lazy />
        </ChartSlot>
      </>
    );
  } else {
    body = (
      <>
        {data ? null : <InsightSummary pending />}
        <ChartEmpty height={200} icon={CalendarOffIcon} />
      </>
    );
  }

  return (
    <InsightCard
      eyebrow={t('physio.analysis_page.eyebrow_booking_habits')}
      title={t('physio.analysis_page.booking_lead_time')}
      tip={{ label: t('physio.analysis_page.about_lead_time'), text: t('physio.analysis_page.tip_lead_time'), align: 'end' }}
    >
      {body}
    </InsightCard>
  );
}

export function ExerciseUsageCard({ data }: { data: Analysis }) {
  const { t, tChoice } = useT();
  const usage = data.dashboard.exerciseUsage;
  if (!usage) {
    return null;
  }

  return (
    <InsightCard
      eyebrow={t('physio.analysis_page.eyebrow_exercise_library')}
      title={t('physio.analysis_page.exercise_library_usage')}
      tip={{ label: t('physio.analysis_page.about_exercise_usage'), text: t('physio.analysis_page.tip_exercise_usage') }}
      minHeight="list"
    >
      {usage.has_data ? (
        <BarList
          items={usage.rows.map((row) => ({
            key: row.exercise_id,
            label: row.name,
            to: `/physio-dashboard/exercises/details?exercise=${encodeURIComponent(row.exercise_id)}`,
            percent: row.share,
            value: t('physio.analysis_page.times_prescribed', { count: row.times_prescribed }),
            sub: tChoice('physio.analysis_page.patients_count', row.patients),
          }))}
        />
      ) : (
        <ChartEmpty height={200} icon={ChartBarIcon} />
      )}
    </InsightCard>
  );
}

export function BodyAreasCard({ data }: { data: Analysis }) {
  const { t, tChoice } = useT();
  const areas = data.dashboard.bodyAreas;
  if (!areas) {
    return null;
  }

  return (
    <InsightCard
      eyebrow={t('physio.analysis_page.eyebrow_case_mix')}
      title={t('physio.analysis_page.body_areas_of_new_cases')}
      tip={{ label: t('physio.analysis_page.about_body_areas'), text: t('physio.analysis_page.tip_body_areas'), align: 'end' }}
      minHeight="list"
    >
      {areas.has_data ? (
        <BarList
          items={areas.rows.map((row) => ({
            key: row.body_area,
            label: row.body_area,
            percent: row.share,
            value: String(row.count),
            sub: tChoice('physio.analysis_page.cases_unit', row.count),
          }))}
        />
      ) : (
        <ChartEmpty height={200} icon={PersonStandingIcon} />
      )}
    </InsightCard>
  );
}
