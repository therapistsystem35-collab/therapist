import { useMemo, useState } from 'react';
import { BellIcon, CalendarCheckIcon, CalendarDaysIcon, DownloadIcon, FileTextIcon, Icon, UserPlusIcon, UsersIcon } from '@/components/common/icons';
import { ErrorState } from '@/components/common/ErrorState';
import { FeatureLock, LockedActionButton } from '@/components/common/FeatureLock';
import { InfoTip } from '@/components/common/InfoTip';
import { InsightBanner, InsightSectionHeading } from '@/components/common/insights/InsightSummary';
import { InsightHeaderActions, InsightPage, InsightRegion, InsightRow } from '@/components/common/insights/InsightLayout';
import { InsightStatGrid } from '@/components/common/insights/InsightStatGrid';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { PeriodRangeToolbar } from '@/components/common/PeriodRangeToolbar';
import { SoftButton } from '@/components/common/SoftButton';
import { StatCard } from '@/components/common/StatCard';
import { usePhysioAnalysis } from '@/lib/api/physio/analysis';
import { useRememberPeriod } from '@/lib/api/physio/income';
import { useQueuePanelExport } from '@/lib/api/queuePanelExport';
import { useT } from '@/lib/i18n/I18nProvider';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { useDocumentTheme } from '@/lib/theme/useDocumentTheme';
import { BodyAreasCard, BusiestDaysCard, CasesCard, CompletionCard, ExerciseUsageCard, LeadTimeCard, NoShowCard, PainCard, PeakHoursCard, RemindersCard, StatusCard, UnbookedCard } from './analysis/AnalysisPanels';
import { PatientBookingModal } from './patients/PatientBookingModal';
import { readPalette } from './analysisCharts';

export function PhysioAnalysisPage() {
  const { t } = useT();
  usePageMeta({ title: t('physio.analysis_page.analytics') });
  const [period, setPeriod] = useState('');
  const [appliedFrom, setAppliedFrom] = useState('');
  const [appliedTo, setAppliedTo] = useState('');
  const [bookingPatient, setBookingPatient] = useState<string | null>(null);
  const pdfExport = useQueuePanelExport('/physio-dashboard/exports/analytics/pdf');
  const excelExport = useQueuePanelExport('/physio-dashboard/exports/analytics/xlsx');
  const unbookedExport = useQueuePanelExport('/physio-dashboard/exports/unbooked-patients');
  const analysis = usePhysioAnalysis({ period, dateFrom: appliedFrom, dateTo: appliedTo });
  const remember = useRememberPeriod();
  const theme = useDocumentTheme();
  const data = analysis.data;
  const activePeriod = data?.period ?? 'monthly';
  // Chart colours are baked into the configs, so they are read again when the theme switches.
  const palette = useMemo(() => {
    void theme;

    return data ? readPalette(document.documentElement) : null;
  }, [data, theme]);

  const choosePeriod = (next: string) => {
    setPeriod(next);
    setAppliedFrom('');
    setAppliedTo('');
    remember.mutate(next);
  };

  // The export forms post the period and the dates that are set, and nothing blank.
  const exportBody = {
    period: activePeriod,
    ...(appliedFrom !== '' ? { date_from: appliedFrom } : {}),
    ...(appliedTo !== '' ? { date_to: appliedTo } : {}),
  };
  const exportReason = data?.exports_upgrade_plan ? t('physio.analysis_page.export_lock_plan', { plan: data.exports_upgrade_plan }) : t('physio.analysis_page.export_lock_none');
  const pdfLabel = t('physio.analysis_page.export_pdf');
  const excelLabel = t('physio.analysis_page.export_excel');
  const queuing = t('physio.analysis_page.queuing');

  const cards = data?.dashboard.statCards;
  const reminders = data?.dashboard.remindersSent;
  const message = data?.dashboard.keyInsight.message;
  const trend = (up: boolean | undefined) => (up ?? true ? 'success' : 'danger');
  const hasExercise = Boolean(data?.dashboard.exerciseUsage);
  const hasBodyAreas = Boolean(data?.dashboard.bodyAreas);
  const loading = analysis.isPending;

  return (
    <InsightPage>
      <PageHeader
        title={t('physio.analysis_page.analytics')}
        subtitle={t('physio.analysis_page.track_sessions_caseload_trends_and_clinical_insights_for')}
        actions={
          data?.exports_enabled ? (
            <InsightHeaderActions>
              <SoftButton tone="info" icon={<Icon icon={FileTextIcon} />} onClick={() => pdfExport.mutate(exportBody)} busy={pdfExport.isPending} busyLabel={queuing}>
                {pdfLabel}
              </SoftButton>
              <SoftButton tone="info" icon={<Icon icon={DownloadIcon} />} onClick={() => excelExport.mutate(exportBody)} busy={excelExport.isPending} busyLabel={queuing}>
                {excelLabel}
              </SoftButton>
            </InsightHeaderActions>
          ) : data ? (
            <InsightHeaderActions>
              <LockedActionButton label={pdfLabel} reason={exportReason} />
              <LockedActionButton label={excelLabel} reason={exportReason} />
            </InsightHeaderActions>
          ) : undefined
        }
      />
      <PeriodRangeToolbar
        value={activePeriod}
        onChange={choosePeriod}
        range={{ from: appliedFrom, to: appliedTo }}
        onRange={(range) => {
          setAppliedFrom(range.from);
          setAppliedTo(range.to);
        }}
        onClear={() => {
          setAppliedFrom('');
          setAppliedTo('');
        }}
        applying={analysis.isFetching && appliedFrom !== ''}
      />
      {analysis.isError && data === undefined ? (
        <ErrorState onRetry={() => void analysis.refetch()} retrying={analysis.isFetching} />
      ) : (
        <>
          <InsightStatGrid
            five={Boolean(reminders)}
            busy={analysis.isFetching && !loading}
            busyLabel={t('physio.analysis_page.loading')}
            locked={data && cards === null ? <FeatureLock overlay plan={data.upgrade?.stat_cards ?? null} height={120} /> : undefined}
          >
            <StatCard
              variant="insight"
              loading={loading}
              icon={<CalendarCheckIcon />}
              label={
                <>
                  {t('physio.analysis_page.sessions_completed')}
                  <InfoTip label={t('physio.analysis_page.about_sessions_completed')} align="start">
                    {t('physio.analysis_page.tip_sessions_completed')}
                  </InfoTip>
                </>
              }
              value={cards?.sessions_completed ?? 0}
              delta={cards?.sessions_completed_trend ?? '0'}
              tone={trend(cards?.sessions_completed_trend_up)}
            />
            <StatCard
              variant="insight"
              loading={loading}
              icon={<UsersIcon />}
              iconTone="success"
              label={t('physio.analysis_page.active_patients')}
              value={cards?.active_patients ?? 0}
              delta={cards?.active_patients_trend ?? '0'}
              tone={trend(cards?.active_patients_trend_up)}
            />
            <StatCard
              variant="insight"
              loading={loading}
              icon={<UserPlusIcon />}
              iconTone="warning"
              label={t('physio.analysis_page.new_patients')}
              value={cards?.new_patients ?? 0}
              delta={cards?.new_patients_trend ?? '0'}
              tone={trend(cards?.new_patients_trend_up)}
            />
            <StatCard
              variant="insight"
              loading={loading}
              icon={<CalendarDaysIcon />}
              label={
                <>
                  {t('physio.analysis_page.appointments_held')}
                  <InfoTip label={t('physio.analysis_page.about_appointments_held')} align="end">
                    {t('physio.analysis_page.tip_appointments_held')}
                  </InfoTip>
                </>
              }
              value={cards?.sessions_in_period ?? 0}
              delta={cards?.sessions_in_period_trend ?? '0'}
              tone={trend(cards?.sessions_in_period_trend_up)}
            />
            {reminders ? (
              <StatCard
                variant="insight"
                loading={loading}
                icon={<BellIcon />}
                label={
                  <>
                    {t('physio.analysis_page.reminders_sent')}
                    <InfoTip label={t('physio.analysis_page.about_reminders_sent')} align="end">
                      {t('physio.analysis_page.tip_reminders_sent')}
                    </InfoTip>
                  </>
                }
                value={reminders.count}
                delta={reminders.trend}
                tone={trend(reminders.trend_up)}
              />
            ) : null}
          </InsightStatGrid>
          {message ? <InsightBanner label={t('physio.analysis_page.key_insight')}><span dir="auto">{message}</span></InsightBanner> : null}
          <InsightRegion measure={false} busy={analysis.isFetching} busyLabel={t('physio.analysis_page.loading')}>
            <InsightRow>
              <PeakHoursCard data={data} palette={palette} />
              <BusiestDaysCard data={data} palette={palette} />
            </InsightRow>
            {data ? (
              <UnbookedCard
                data={data}
                onBook={setBookingPatient}
                onExport={() => unbookedExport.mutate({})}
                exporting={unbookedExport.isPending}
              />
            ) : null}
            <InsightRow layout="wide">
              <StatusCard data={data} palette={palette} />
              <PainCard data={data} />
            </InsightRow>
            {reminders ? (
              <RemindersCard data={data} palette={palette} />
            ) : null}
            <InsightRow layout="wide">
              <CasesCard data={data} palette={palette} />
              <CompletionCard data={data} />
            </InsightRow>
            <InsightRow>
              <NoShowCard data={data} />
              <LeadTimeCard data={data} palette={palette} />
            </InsightRow>
            {data && (hasExercise || hasBodyAreas) ? (
              <>
                <InsightSectionHeading>{t('physio.analysis_page.for_reference')}</InsightSectionHeading>
                <InsightRow layout={hasExercise && hasBodyAreas ? 'equal' : 'single'}>
                  {hasExercise ? <ExerciseUsageCard data={data} /> : null}
                  {hasBodyAreas ? <BodyAreasCard data={data} /> : null}
                </InsightRow>
              </>
            ) : null}
          </InsightRegion>
          {data?.onlineBooking ? (
            <section aria-labelledby="online-booking-heading" className="grid min-w-0 gap-3.5">
              <h2 id="online-booking-heading" className="m-0 text-sm font-semibold text-foreground">{t('physio.analysis_page.online_booking')}</h2>
              <div className="grid min-w-0 items-center gap-4 sm:grid-cols-[minmax(9rem,0.7fr)_minmax(0,1.3fr)] sm:gap-8">
                <div className="grid gap-1">
                  <p className="m-0 text-sm text-muted-foreground">{t('physio.analysis_page.online_appointments')}</p>
                  <p className="m-0 text-3xl font-semibold leading-none tabular-nums text-foreground">{data.onlineBooking.total}</p>
                </div>
                {data.onlineBooking.total > 0 ? (
                  <div className="grid min-w-0 gap-3">
                    <div
                      role="img"
                      aria-label={t('physio.analysis_page.online_booking_chart_summary', {
                        total: data.onlineBooking.total,
                        new: data.onlineBooking.new_patients,
                        returning: data.onlineBooking.returning_patients,
                      })}
                      className="flex h-4 min-w-0 overflow-hidden rounded-full bg-muted"
                    >
                      {data.onlineBooking.new_patients > 0 ? (
                        <span className="h-full bg-primary" style={{ width: `${(data.onlineBooking.new_patients / data.onlineBooking.total) * 100}%` }} />
                      ) : null}
                      {data.onlineBooking.returning_patients > 0 ? (
                        <span className="h-full bg-status-success-dot" style={{ width: `${(data.onlineBooking.returning_patients / data.onlineBooking.total) * 100}%` }} />
                      ) : null}
                    </div>
                    <div className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                      <div className="flex min-w-0 items-center gap-2">
                        <span aria-hidden="true" className="size-2.5 shrink-0 rounded-full bg-primary" />
                        <span className="min-w-0 truncate text-muted-foreground">{t('physio.analysis_page.new_patients')}</span>
                        <span className="ms-auto tabular-nums font-semibold text-foreground">{data.onlineBooking.new_patients}</span>
                      </div>
                      <div className="flex min-w-0 items-center gap-2">
                        <span aria-hidden="true" className="size-2.5 shrink-0 rounded-full bg-status-success-dot" />
                        <span className="min-w-0 truncate text-muted-foreground">{t('physio.analysis_page.returning_patients')}</span>
                        <span className="ms-auto tabular-nums font-semibold text-foreground">{data.onlineBooking.returning_patients}</span>
                      </div>
                    </div>
                  </div>
                ) : (
                  <p className="m-0 text-sm text-muted-foreground">{t('physio.analysis_page.no_online_appointments_in_period')}</p>
                )}
              </div>
            </section>
          ) : null}
        </>
      )}
      {bookingPatient !== null ? (
        <PatientBookingModal
          patientId={bookingPatient}
          open
          onClose={() => {
            setBookingPatient(null);
            void analysis.refetch();
          }}
        />
      ) : null}
    </InsightPage>
  );
}
