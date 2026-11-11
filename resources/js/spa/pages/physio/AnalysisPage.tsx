import { useMemo, useState } from 'react';
import { CalendarDaysIcon, LockIcon } from '@/components/common/icons';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { ChartFrame } from '@/components/common/canvas/charts/parts';
import { DateRangeFilter } from '@/components/common/DateRangeFilter';
import { IdentityCell } from '@/components/common/IdentityCell';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ChartCard } from '@/components/common/ChartCard';
import { DataTable } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Text } from '@/components/common/Text';
import { usePhysioAnalysis } from '@/lib/api/physio/analysis';
import { useRememberPeriod } from '@/lib/api/physio/income';
import { useQueuePanelExport } from '../../lib/api/queuePanelExport';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { activityChart, countChart, openedClosedChart, peakChart, readPalette, remindersChart, statusChart } from './analysisCharts';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

function LockedInsight({ plan }: { plan: string | null }) {
  return (
    <EmptyState
      title={plan ? t('physio.analysis_page.available_on_plan_plan', { plan }) : t('physio.analysis_page.not_included_in_your_plan')}
      description={plan ? t('physio.analysis_page.upgrade_your_subscription_to_unlock_this_insight') : t('physio.analysis_page.contact_support_if_you_need_this_insight')}
      size="compact"
      icon={LockIcon}
    />
  );
}

function ChartContent({ config }: { config: ReturnType<typeof statusChart> | null }) {
  return config
    ? <ChartJs config={config} />
    : <EmptyState title={t('physio.analysis_page.no_data_for_this_period')} description={t('physio.analysis_page.try_selecting_a_wider_date_range')} size="compact" icon={CalendarDaysIcon} />;
}

export function PhysioAnalysisPage() {
  usePageMeta({ title: t('physio.analysis_page.analytics') });
  const [period, setPeriod] = useState('');
  const [customOpen, setCustomOpen] = useState(false);
  const [appliedFrom, setAppliedFrom] = useState('');
  const [appliedTo, setAppliedTo] = useState('');
  const pdfExport = useQueuePanelExport('/physio-dashboard/exports/analytics/pdf');
  const excelExport = useQueuePanelExport('/physio-dashboard/exports/analytics/xlsx');
  const unbookedExport = useQueuePanelExport('/physio-dashboard/exports/unbooked-patients');
  const analysis = usePhysioAnalysis({ period, dateFrom: appliedFrom, dateTo: appliedTo });
  const remember = useRememberPeriod();
  const data = analysis.data;
  const activePeriod = data?.period ?? 'monthly';
  const palette = useMemo(() => (data ? readPalette(document.documentElement) : null), [data]);
  const charts = data?.charts;
  const activity = charts?.appointmentActivity;
  const activityConfig = useMemo(() => activity?.has_data && palette ? activityChart(activity, palette) : null, [activity, palette]);
  const statusConfig = useMemo(() => charts?.appointmentsByStatus.has_data && palette ? statusChart(charts.appointmentsByStatus, palette) : null, [charts, palette]);
  const casesConfig = useMemo(() => charts?.casesOpenedVsClosed.has_data && palette ? openedClosedChart(charts.casesOpenedVsClosed, palette) : null, [charts, palette]);
  const peakConfig = useMemo(() => charts?.peakHours.has_data && palette ? peakChart(charts.peakHours, palette) : null, [charts, palette]);
  const busiestConfig = useMemo(() => charts?.busiestDays.has_data && palette ? countChart('Sessions', charts.busiestDays, palette.volume) : null, [charts, palette]);
  const remindersConfig = useMemo(() => charts?.remindersSent.has_data && palette ? remindersChart(charts.remindersSent, palette) : null, [charts, palette]);
  const leadConfig = useMemo(() => charts?.bookingLeadTime.has_data && palette ? countChart('Bookings', charts.bookingLeadTime, palette.volume) : null, [charts, palette]);

  const choosePeriod = (next: string) => {
    setPeriod(next);
    setCustomOpen(false);
    setAppliedFrom('');
    setAppliedTo('');
    remember.mutate(next);
  };

  const exportBody = { period: activePeriod, date_from: appliedFrom, date_to: appliedTo };

  const cards = data?.dashboard.statCards;
  const unbooked = data?.dashboard.unbookedPatients;
  const completion = data?.dashboard.caseCompletionRate;
  const pain = data?.dashboard.clinicalPainChange;
  const custom = appliedFrom !== '' && appliedTo !== '';

  return (
    <Page>
      <PageHeader
        title={t('physio.analysis_page.analytics')}
        subtitle={t('physio.analysis_page.track_sessions_caseload_trends_and_clinical_insights_for')}
        actions={data?.exports_enabled ? (
          <>
            <Button variant="secondary" onClick={() => pdfExport.mutate(exportBody)} busy={pdfExport.isPending}>{t('physio.analysis_page.export_pdf')}</Button>
            <Button variant="secondary" onClick={() => excelExport.mutate(exportBody)} busy={excelExport.isPending}>{t('physio.analysis_page.export_excel')}</Button>
          </>
        ) : <Badge tone="warning">{data?.exports_upgrade_plan ? t('physio.analysis_page.exports_require_exports_upgrade_plan', { exports_upgrade_plan: data.exports_upgrade_plan }) : t('physio.analysis_page.exports_unavailable')}</Badge>}
      />
      <DateRangeFilter
        value={custom || customOpen ? 'custom' : activePeriod}
        onChange={(next) => next === 'custom' ? setCustomOpen(true) : choosePeriod(next)}
        range={{ from: appliedFrom, to: appliedTo }}
        onRange={(range) => { setAppliedFrom(range.from); setAppliedTo(range.to); }}
        onClear={() => choosePeriod('')}
      />
      {analysis.isError && data === undefined ? (
        <ErrorState onRetry={() => void analysis.refetch()} retrying={analysis.isFetching} />
      ) : (
        <>
          <Card
            title={t('physio.analysis_page.appointment_activity')}
            subtitle={t('physio.analysis_page.morning_hours_hint')}
            headerActions={activity?.has_data ? (
              <Text tone="default" weight="semibold">{t('physio.analysis_page.appointments_per_hour', { count: activity.rate ?? 0 })}</Text>
            ) : undefined}
            actions={activity?.has_data && activity.peak_label ? (
              <Text tone="muted" size="caption">{t('physio.analysis_page.peak_morning_hour', { hour: activity.peak_label, count: activity.peak_value ?? 0 })}</Text>
            ) : undefined}
          >
            {activityConfig ? (
              <ChartFrame height="md">
                <ChartJs config={activityConfig} aria-label={t('physio.analysis_page.appointment_activity')} />
              </ChartFrame>
            ) : (
              <EmptyState
                title={t('physio.analysis_page.no_morning_appointments')}
                description={t('physio.analysis_page.try_selecting_a_wider_date_range')}
                size="compact"
                icon={CalendarDaysIcon}
              />
            )}
          </Card>
          <StatGrid>
            <StatCard loading={analysis.isPending} label={t('physio.analysis_page.sessions_completed')} value={cards?.sessions_completed ?? 0} delta={cards?.sessions_completed_trend ?? '0'} tone={cards?.sessions_completed_trend_up ? 'success' : 'danger'} />
            <StatCard loading={analysis.isPending} label={t('physio.analysis_page.active_patients')} value={cards?.active_patients ?? 0} delta={cards?.active_patients_trend ?? '0'} tone={cards?.active_patients_trend_up ? 'success' : 'danger'} />
            <StatCard loading={analysis.isPending} label={t('physio.analysis_page.new_patients')} value={cards?.new_patients ?? 0} delta={cards?.new_patients_trend ?? '0'} tone={cards?.new_patients_trend_up ? 'success' : 'danger'} />
            <StatCard loading={analysis.isPending} label={t('physio.analysis_page.appointments_held')} value={cards?.sessions_in_period ?? 0} delta={cards?.sessions_in_period_trend ?? '0'} tone={cards?.sessions_in_period_trend_up ? 'success' : 'danger'} />
            {data?.access.reminders_sent ? <StatCard loading={analysis.isPending} label={t('physio.analysis_page.reminders_sent')} value={data.dashboard.remindersSent?.count ?? 0} delta={data.dashboard.remindersSent?.trend ?? '0'} /> : null}
          </StatGrid>
          {data?.dashboard.keyInsight.message ? <Card title={t('physio.analysis_page.key_insight')}>{data.dashboard.keyInsight.message}</Card> : null}
          {unbooked ? (
            <Card
              title={t('physio.analysis_page.mid_treatment_nothing_booked')}
              subtitle={`${unbooked.flagged_count} patients need attention`}
              headerActions={data?.exports_enabled && unbooked.flagged_count > 0 ? (
                <Button variant="secondary" size="sm" onClick={() => unbookedExport.mutate(exportBody)} busy={unbookedExport.isPending}>{t('physio.case_export.export')}</Button>
              ) : undefined}
            >
              <DataTable
                columns={[
                  { key: 'patient', header: t('physio.analysis_page.patient'), render: (row) => <IdentityCell name={row.full_name} initials={row.initials} to={`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(row.patient_id)}`} /> },
                  { key: 'last', header: t('physio.analysis_page.last_activity'), render: (row) => row.last_session_date ?? 'No visits yet' },
                  { key: 'days', header: t('physio.analysis_page.inactive'), render: (row) => <Badge tone={row.days_inactive > 35 ? 'danger' : 'warning'}>{row.days_inactive}{t('physio.analysis_page.days')}</Badge> },
                  { key: 'cases', header: t('physio.analysis_page.open_cases'), render: (row) => row.open_cases_count },
                ]}
                rows={unbooked.patients}
                rowKey={(row) => row.patient_id}
                empty={<EmptyState title={t('physio.analysis_page.every_open_case_has_a_next_appointment')} size="compact" />}
              />
            </Card>
          ) : null}
          <div className="grid gap-4 lg:grid-cols-2">
            <ChartCard title={t('physio.analysis_page.appointments_by_status')}><ChartContent config={statusConfig} /></ChartCard>
            <Card title={t('physio.analysis_page.pain_relief_vs_lasting_change')}>
              {pain === null || pain === undefined ? <LockedInsight plan={null} /> : pain.has_data ? (
                <StatGrid>
                  <StatCard loading={analysis.isPending} label={t('physio.analysis_page.session_change')} value={pain.relief?.toFixed(1) ?? 'Not enough data'} delta={`${pain.relief_sessions ?? 0} sessions`} />
                  <StatCard loading={analysis.isPending} label={t('physio.analysis_page.case_change')} value={pain.lasting?.toFixed(1) ?? 'Not enough data'} delta={`${pain.lasting_cases ?? 0} cases`} />
                </StatGrid>
              ) : <EmptyState title={t('physio.analysis_page.no_scored_sessions_in_this_period')} size="compact" />}
            </Card>
            <ChartCard title={t('physio.analysis_page.cases_opened_vs_closed')}>{charts?.locked.casesOpenedVsClosed ? <LockedInsight plan={null} /> : <ChartContent config={casesConfig} />}</ChartCard>
            <Card title={t('physio.analysis_page.case_completion_rate')}>{completion ? <StatCard loading={analysis.isPending} label={t('physio.analysis_page.completion_rate')} value={`${(completion.rate ?? 0).toFixed(1)}%`} delta={completion.trend_display ?? `${completion.closed_this_period ?? 0} of ${completion.caseload_in_period ?? 0} cases closed`} /> : <LockedInsight plan={null} />}</Card>
            <ChartCard title={t('physio.analysis_page.peak_appointment_hours')}>{charts?.locked.peakHours ? <LockedInsight plan={null} /> : <ChartContent config={peakConfig} />}</ChartCard>
            <ChartCard title={t('physio.analysis_page.busiest_days')}><ChartContent config={busiestConfig} /></ChartCard>
            {data?.access.reminders_sent ? <ChartCard title={t('physio.analysis_page.whatsapp_reminders_sent')}><ChartContent config={remindersConfig} /></ChartCard> : null}
            <ChartCard title={t('physio.analysis_page.booking_lead_time')}>{charts?.locked.bookingLeadTime ? <LockedInsight plan={null} /> : <ChartContent config={leadConfig} />}</ChartCard>
          </div>
          {data?.dashboard.exerciseUsage?.has_data ? (
            <Card title={t('physio.analysis_page.exercise_library_usage')}>
              <DataTable columns={[
                { key: 'name', header: t('physio.analysis_page.exercise'), render: (row) => <PanelLink to={`/physio-dashboard/exercises/details?exercise=${encodeURIComponent(row.exercise_id)}`}>{row.name}</PanelLink> },
                { key: 'times_prescribed', header: t('physio.analysis_page.prescribed') },
                { key: 'patients', header: t('physio.analysis_page.patients') },
              ]} rows={data.dashboard.exerciseUsage.rows} rowKey={(row) => row.exercise_id} />
            </Card>
          ) : null}
          {data?.dashboard.bodyAreas?.has_data ? <DataTable columns={[{ key: 'body_area', header: t('physio.analysis_page.body_area') }, { key: 'count', header: t('physio.analysis_page.cases') }, { key: 'share', header: t('physio.analysis_page.share'), render: (row) => `${row.share}%` }]} rows={data.dashboard.bodyAreas.rows} rowKey={(row) => row.body_area} /> : null}
        </>
      )}
    </Page>
  );
}
