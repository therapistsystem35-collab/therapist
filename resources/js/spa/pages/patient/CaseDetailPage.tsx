import { useLayoutEffect, useMemo, useRef, useState } from 'react';
import { useParams } from 'react-router-dom';
import { CalendarDaysIcon, HeartIcon } from '@/components/common/icons';
import type { ChartConfiguration } from 'chart.js';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ChartCard } from '@/components/common/ChartCard';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { BackLink, EntityHeader } from '@/components/common/layout/EntityHeader';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { SummaryStrip } from '@/components/common/SummaryStrip';
import {
  useExerciseDocumentUrl,
  useLoadSessionExercises,
  usePatientCase,
  useQueueCaseExport,
  useSessionExercises,
  type CaseSessionRow as SessionRow,
  type PainChartPoint as PainPoint,
} from '../../lib/api/patient/cases';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { useDocumentTheme } from '@/lib/theme/useDocumentTheme';
import { t } from '@/lib/i18n/t';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { formatServerDay } from '@/lib/dates/format';

/**
 * Patient case detail. Kit components own the look; the pain chart is a Chart.js canvas.
 */

type ChartTheme = {
  before: string;
  after: string;
  beforeSoft: string;
  afterSoft: string;
  grid: string;
  tick: string;
  tickSoft: string;
  textMuted: string;
  tooltipBg: string;
  tooltipText: string;
  tooltipBorder: string;
};

function readChartTheme(root: Element): ChartTheme {
  const styles = getComputedStyle(root);
  const value = (prop: string, fallback: string) => {
    const read = styles.getPropertyValue(prop).trim();
    if (read !== '') {
      return read;
    }
    return styles.getPropertyValue(fallback).trim();
  };
  return {
    before: value('--pain-chart-before-color', '--chart-pain-before'),
    after: value('--pain-chart-after-color', '--chart-pain-after'),
    beforeSoft: value('--pain-chart-before-soft', '--chart-pain-before-soft'),
    afterSoft: value('--pain-chart-after-soft', '--chart-pain-after-soft'),
    grid: value('--pain-chart-grid', '--chart-grid'),
    tick: value('--pain-chart-tick', '--chart-tick'),
    tickSoft: value('--pain-chart-tick-soft', '--chart-tick-soft'),
    textMuted: value('--pain-chart-text-muted', '--chart-text-muted'),
    tooltipBg: value('--pain-chart-tooltip-bg', '--chart-tooltip-bg'),
    tooltipText: value('--pain-chart-tooltip-text', '--chart-tooltip-text'),
    tooltipBorder: value('--pain-chart-tooltip-border', '--chart-tooltip-border'),
  };
}

function painChartConfig(points: PainPoint[], theme: ChartTheme): ChartConfiguration<'line'> {
  return {
    type: 'line',
    data: {
      labels: points.map((point) => (point.ordinal ? `#${point.ordinal}` : point.label)),
      datasets: [
        {
          label: t('patient.case_detail_page.pain_before'),
          data: points.map((point) => (point.before === null ? null : Number(point.before))),
          borderColor: theme.before,
          backgroundColor: theme.beforeSoft,
          pointBackgroundColor: theme.before,
          pointBorderColor: theme.before,
          pointHoverBackgroundColor: theme.before,
          pointHoverBorderColor: theme.before,
          pointRadius: 2.5,
          pointHoverRadius: 5,
          pointHitRadius: 12,
          tension: 0.3,
          spanGaps: false,
          borderWidth: 2,
        },
        {
          label: t('patient.case_detail_page.pain_after'),
          data: points.map((point) => (point.after === null ? null : Number(point.after))),
          borderColor: theme.after,
          backgroundColor: theme.afterSoft,
          pointBackgroundColor: theme.after,
          pointBorderColor: theme.after,
          pointHoverBackgroundColor: theme.after,
          pointHoverBorderColor: theme.after,
          pointRadius: 2.5,
          pointHoverRadius: 5,
          pointHitRadius: 12,
          tension: 0.3,
          spanGaps: false,
          borderWidth: 2,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      scales: {
        y: {
          beginAtZero: true,
          max: 10,
          ticks: { stepSize: 1, padding: 8, color: theme.tickSoft, font: { size: 11, weight: 500 } },
          grid: { color: theme.grid, lineWidth: 1, drawTicks: false },
          border: { display: false },
        },
        x: {
          grid: { display: false },
          border: { display: false },
          ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 8, color: theme.tick, font: { size: 11, weight: 600 }, padding: 6 },
        },
      },
      plugins: {
        legend: {
          display: true,
          position: 'bottom',
          align: 'start',
          labels: {
            boxWidth: 8,
            boxHeight: 8,
            padding: 18,
            usePointStyle: true,
            pointStyle: 'circle',
            color: theme.textMuted,
            font: { size: 12, weight: 500 },
          },
        },
        tooltip: {
          enabled: true,
          position: 'nearest',
          caretPadding: 8,
          padding: { top: 10, right: 12, bottom: 10, left: 12 },
          cornerRadius: 8,
          displayColors: true,
          usePointStyle: true,
          boxWidth: 8,
          boxHeight: 8,
          boxPadding: 4,
          backgroundColor: theme.tooltipBg,
          titleColor: theme.tooltipText,
          bodyColor: theme.textMuted,
          borderColor: theme.tooltipBorder,
          borderWidth: 1,
          titleFont: { size: 12, weight: 600 },
          bodyFont: { size: 12, weight: 500 },
          callbacks: {
            title(items) {
              const item = items[0];
              if (!item) {
                return '';
              }
              const point = points[item.dataIndex];
              return point ? point.label || item.label : item.label || '';
            },
            afterBody(items) {
              const item = items[0];
              if (!item) {
                return;
              }
              const point = points[item.dataIndex];
              if (point?.progression) {
                return `Progression: ${point.progression}`;
              }
            },
          },
        },
      },
    },
  };
}

function plural(count: number, word: string): string {
  return count === 1 ? word : `${word}s`;
}

export function CaseDetailPage() {
  const { encryptedInjuryId = '' } = useParams();
  const { locale } = useLocale();
  const detailQuery = usePatientCase(encryptedInjuryId);
  const queueExport = useQueueCaseExport();
  const exportTarget = queueExport.isPending ? queueExport.variables : undefined;
  const exportingCase = exportTarget !== undefined && 'case' in exportTarget;
  const exportingSession = exportTarget !== undefined && 'session' in exportTarget ? exportTarget.session : null;
  const exportSession = (sessionId: string) => queueExport.mutate({ session: sessionId });
  const detail = detailQuery.data;
  const status = detail?.case.status;
  const therapistHref = detail ? `/patient-dashboard/therapist/${encodeURIComponent(detail.therapist.encryptedPatientId)}` : '/patient-dashboard';

  const day = (label: string | null, iso: string | null) => (label ? formatServerDay(label, locale, iso) : '—');
  const subtitle = detail
    ? detail.case.status === 'closed'
      ? t('patient.case_detail_page.closed_on', { date: day(detail.case.endDate, detail.case.endDateIso) })
      : t(detail.case.status === 'on_hold' ? 'patient.case_detail_page.on_hold_opened' : 'patient.case_detail_page.active_since', { date: day(detail.case.injuryDate, detail.case.injuryDateIso) })
    : undefined;

  usePageMeta({
    title: detail?.case.title ?? t('patient.case_detail_page.case'),
    breadcrumbs: [
      { url: '/patient-dashboard', label: t('patient.case_detail_page.home') },
      { url: detail ? therapistHref : null, label: detail?.therapist.name ?? t('patient.case_detail_page.therapist') },
      { url: null, label: detail?.case.title ?? t('patient.case_detail_page.case') },
    ],
  });

  const chartCardRef = useRef<HTMLDivElement>(null);
  const [theme, setTheme] = useState<ChartTheme>(() =>
    typeof document !== 'undefined' ? readChartTheme(document.documentElement) : {
      before: '',
      after: '',
      beforeSoft: '',
      afterSoft: '',
      grid: '',
      tick: '',
      tickSoft: '',
      textMuted: '',
      tooltipBg: '',
      tooltipText: '',
      tooltipBorder: '',
    },
  );
  const points = useMemo(() => detail?.pain.points ?? [], [detail]);
  const chartConfig = useMemo(() => painChartConfig(points, theme), [points, theme]);
  const hasChart = detail?.pain.hasChart === true;
  const documentTheme = useDocumentTheme();
  useLayoutEffect(() => {
    if (chartCardRef.current) {
      setTheme(readChartTheme(chartCardRef.current));
    }
  }, [hasChart, documentTheme]);

  const [exercisesOpen, setExercisesOpen] = useState(false);
  const [viewingSession, setViewingSession] = useState<string | null>(null);
  const opening = useRef(false);
  const exercisesQuery = useSessionExercises(encryptedInjuryId, viewingSession);
  const loadExercises = useLoadSessionExercises(encryptedInjuryId);
  const documentUrl = useExerciseDocumentUrl(encryptedInjuryId);

  const openExercises = async (sessionId: string) => {
    if (opening.current) {
      return;
    }
    opening.current = true;
    try {
      await loadExercises(sessionId);
      setViewingSession(sessionId);
      setExercisesOpen(true);
    } finally {
      opening.current = false;
    }
  };

  const openDocument = (documentId: string, download: boolean) => {
    documentUrl.mutate({ documentId, download }, {
      onSuccess: (url) => {
        if (url) {
          window.open(url, '_blank', 'noopener,noreferrer');
        }
      },
    });
  };

  const exercises = exercisesQuery.data;

  const sessionColumns: DataTableColumn<SessionRow>[] = [
    {
      key: 'date',
      header: t('patient.case_detail_page.date'),
      render: (session) => (
        <span>
          <span className="sr-only">{t('patient.case_detail_page.pain')}{session.painDot}. </span>{t('patient.case_detail_page.session')}{session.ordinal} · {session.date}
        </span>
      ),
    },
    {
      key: 'durationMinutes',
      header: t('patient.case_detail_page.duration'),
      render: (session) => (session.durationMinutes !== null ? `${session.durationMinutes} min` : '—'),
    },
    {
      key: 'exercises',
      header: t('patient.case_detail_page.exercises'),
      render: (session) => (session.exercises.length > 0 ? session.exercises.join(', ') : '—'),
    },
    {
      key: 'paid',
      header: t('patient.case_detail_page.payment'),
      render: (session) => <Badge tone={session.paid ? 'success' : 'warning'}>{session.paid ? t('patient.case_detail_page.paid') : t('patient.case_detail_page.not_paid')}</Badge>,
    },
    {
      key: 'actions',
      header: t('patient.case_detail_page.actions'),
      render: (session) => (
        <SessionActions
          session={session}
          exporting={exportingSession === session.encryptedId}
          onExport={() => exportSession(session.encryptedId)}
          onExercises={() => void openExercises(session.encryptedId)}
        />
      ),
    },
  ];

  return (
    <Page>
      {detail === undefined ? <BackLink to={therapistHref} label={t('patient.case_detail_page.back_to_treatment_cases')} /> : null}

      {detailQuery.isError && detail === undefined ? (
        <ErrorState onRetry={() => void detailQuery.refetch()} retrying={detailQuery.isFetching} />
      ) : null}

      {detailQuery.isPending ? <PageSkeleton variant="detail" /> : null}

      {detail ? (
        <>
          <EntityHeader
            back={{ to: therapistHref, label: t('patient.case_detail_page.back_to_treatment_cases') }}
            title={detail.case.title ?? t('patient.case_detail_page.untitled_case')}
            meta={subtitle}
            badges={
              status === 'closed' ? <Badge tone="neutral">{t('patient.case_detail_page.closed')}</Badge>
                : status === 'on_hold' ? <Badge tone="warning">{t('patient.case_detail_page.on_hold')}</Badge>
                  : <Badge tone="success">{t('patient.case_detail_page.active')}</Badge>
            }
            actions={
              status === 'closed' ? (
                <Button variant="secondary" type="button" title={t('patient.case_detail_page.download_full_case_report_pdf')} busy={exportingCase} busyLabel={t('patient.case_detail_page.generating')} onClick={() => queueExport.mutate({ case: encryptedInjuryId })}>{t('patient.case_detail_page.download_case_report')}</Button>
              ) : undefined
            }
          />

          <SummaryStrip
            label={t('patient.case_detail_page.session_history')}
            items={[
              { label: `${plural(detail.totalSessions, 'Session')} recorded`, value: detail.totalSessions },
              { label: t('patient.case_detail_page.latest_session'), value: detail.latestSession ? formatServerDay(detail.latestSession, locale, detail.latestSessionIso) : t('patient.case_detail_page.no_sessions_yet') },
              ...(detail.pain.sessionsWithPainData > 0 ? [{ label: `${plural(detail.pain.sessionsWithPainData, 'Session')} with pain data`, value: detail.pain.sessionsWithPainData }] : []),
            ]}
          />

          {detail.pain.hasChart ? (
            <div ref={chartCardRef}>
              <ChartCard title={t('patient.case_detail_page.pain_progression')}>
                <p>{t('patient.case_detail_page.before_and_after_pain_levels_across_sessions')}</p>
                <ChartJs lazy config={chartConfig} role="img" aria-label={t('patient.case_detail_page.pain_levels_before_and_after_across_your')} />
              </ChartCard>
            </div>
          ) : null}

          <div className="flex flex-col gap-3">
            <h2>{t('patient.case_detail_page.session_history')}</h2>
            <p>{detail.capped ? t('patient.case_detail_page.newest_shown_sessions_of_total_sessions', { shown_sessions: detail.shownSessions, total_sessions: detail.totalSessions }) : t('patient.case_detail_page.newest_first')}</p>

            {detail.sessions.length === 0 ? (
              <EmptyState title={t('patient.case_detail_page.no_sessions_yet')} description={t('patient.case_detail_page.sessions_for_this_case_will_appear_here_once')} icon={CalendarDaysIcon} />
            ) : (
              <>
                <div className="hidden md:block">
                  <DataTable columns={sessionColumns} rows={detail.sessions} rowKey={(row) => row.encryptedId} />
                </div>
                <div className="flex flex-col gap-3 md:hidden">
                  {detail.sessions.map((session, index) => (
                    <Card
                      key={session.encryptedId}
                      title={t('patient.case_detail_page.session_ordinalvalue', { ordinal: session.ordinal, value: index === 0 ? ' · Latest' : '' })}
                      subtitle={session.date}
                      actions={
                        <SessionActions
                          session={session}
                          exporting={exportingSession === session.encryptedId}
                          onExport={() => exportSession(session.encryptedId)}
                          onExercises={() => void openExercises(session.encryptedId)}
                        />
                      }
                    >
                      <div className="flex flex-col gap-2">
                        <Badge tone={session.paid ? 'success' : 'warning'}>{session.paid ? t('patient.case_detail_page.paid') : t('patient.case_detail_page.not_paid')}</Badge>
                        <DescriptionList
                          items={[
                            { label: t('patient.case_detail_page.duration'), value: session.durationMinutes !== null ? `${session.durationMinutes} min` : '—' },
                            { label: t('patient.case_detail_page.exercises'), value: session.exercises.length > 0 ? session.exercises.join(', ') : '—' },
                          ]}
                        />
                      </div>
                    </Card>
                  ))}
                </div>
              </>
            )}
          </div>
        </>
      ) : null}

      <FormModal
        title={t('patient.case_detail_page.session_exercises')}
        subtitle={t('patient.case_detail_page.sets_reps_and_attachments_for_this_session')}
        dialogId="patient-session-exercises"
        size="wide"
        open={exercisesOpen}
        onClose={() => {
          setExercisesOpen(false);
          setViewingSession(null);
        }}
      >
        {exercisesQuery.isError && exercises === undefined ? (
          <ErrorState size="compact" onRetry={() => void exercisesQuery.refetch()} retrying={exercisesQuery.isFetching} />
        ) : exercises === undefined ? (
          <EmptyState title={t('patient.case_detail_page.select_a_session')} description={t('patient.case_detail_page.choose_exercises_on_a_session_row_to_load')} icon={CalendarDaysIcon} size="compact" />
        ) : (
          <div className="flex flex-col gap-4">
            <p>{exercises.date || t('patient.case_detail_page.session_2')}</p>
            {(exercises.notes || exercises.feedback || exercises.treatment) && (
              <DescriptionList
                items={[
                  ...(exercises.notes ? [{ label: t('patient.case_detail_page.session_notes'), value: exercises.notes }] : []),
                  ...(exercises.feedback ? [{ label: t('patient.case_detail_page.feedback'), value: exercises.feedback }] : []),
                  ...(exercises.treatment ? [{ label: t('patient.case_detail_page.treatment'), value: exercises.treatment }] : []),
                ]}
              />
            )}
            {exercises.exercises.length === 0 ? (
              <EmptyState title={t('patient.case_detail_page.no_exercises_yet')} description={t('patient.case_detail_page.no_exercises_recorded_for_this_session')} icon={HeartIcon} size="compact" />
            ) : (
              exercises.exercises.map((exercise, index) => (
                <Card key={`${exercise.name}-${index}`} title={exercise.name}>
                  <div className="flex flex-col gap-3">
                    <DescriptionList
                      columns={2}
                      items={[
                        ...(exercise.sets !== null ? [{ label: t('patient.case_detail_page.sets'), value: String(exercise.sets) }] : []),
                        ...(exercise.reps !== null ? [{ label: t('patient.case_detail_page.repetitions'), value: String(exercise.reps) }] : []),
                        ...(exercise.durationSeconds !== null ? [{ label: t('patient.case_detail_page.duration_sec'), value: String(exercise.durationSeconds) }] : []),
                        ...(exercise.weight !== null ? [{ label: t('patient.case_detail_page.weight_kg'), value: exercise.weight }] : []),
                        ...(exercise.equipment ? [{ label: t('patient.case_detail_page.equipment'), value: exercise.equipment }] : []),
                        ...(exercise.notes ? [{ label: t('patient.case_detail_page.notes'), value: exercise.notes }] : []),
                      ]}
                    />
                    {(exercise.videoUrl || exercise.documents.length > 0) && (
                      <div className="flex flex-wrap gap-2">
                        {exercise.videoUrl ? (
                          <a href={exercise.videoUrl} target="_blank" rel="noopener noreferrer">{t('patient.case_detail_page.watch_video')}</a>
                        ) : null}
                        {exercise.documents.map((document) => (
                          <Button key={document.id} variant="secondary" type="button" onClick={() => openDocument(document.id, !document.isImage)}>
                            {document.name}
                          </Button>
                        ))}
                      </div>
                    )}
                  </div>
                </Card>
              ))
            )}
          </div>
        )}
        <div className="flex flex-wrap gap-2">
          <Button
            variant="secondary"
            type="button"
            onClick={() => {
              setExercisesOpen(false);
              setViewingSession(null);
            }}
          >{t('patient.case_detail_page.close')}</Button>
        </div>
      </FormModal>
    </Page>
  );
}

function SessionActions({
  session,
  exporting,
  onExport,
  onExercises,
}: {
  session: SessionRow;
  exporting: boolean;
  onExport: () => void;
  onExercises: () => void;
}) {
  return (
    <div className="flex flex-wrap gap-2" aria-label={t('patient.case_detail_page.session_actions')}>
      <Button variant="secondary" type="button" onClick={() => window.open(session.viewPath, '_blank', 'noopener,noreferrer')}>{t('patient.case_detail_page.view_report')}</Button>
      <Button variant="secondary" type="button" busy={exporting} busyLabel={t('patient.case_detail_page.generating')} onClick={onExport}>{t('patient.case_detail_page.download_pdf')}</Button>
      <Button variant="secondary" type="button" onClick={onExercises}>{t('patient.case_detail_page.exercises')}</Button>
    </div>
  );
}
