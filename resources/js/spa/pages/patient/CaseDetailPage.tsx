import { useLayoutEffect, useMemo, useRef, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import type { ChartConfiguration } from 'chart.js';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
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
import { t, tChoice } from '@/lib/i18n/t';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { formatNumber } from '@/lib/format';
import { formatMonthDay, formatServerDay } from '@/lib/dates/format';
import type { Locale } from '@/lib/i18n/translator';
import { PatientPageBreadcrumb } from '@/components/patient/PatientPageBreadcrumb';
import { Bars3OutlineIcon, CalendarDaysOutlineIcon, DownloadTrayIcon, EyeOutlineIcon } from './components/CaseIcons';
import { CaseExercisesModal } from './components/CaseExercisesModal';
import { padServerDay } from './components/serverDay';

/**
 * Patient case detail at the look of the Filament Patient page (case-detail.blade.php, styles/patient/case-detail.css).
 * The pain chart is a Chart.js canvas; the downloads queue the PDF and it arrives as a notification.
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

/** The production `.cd-pain-chart-card` chart variables (styles/patient/case-detail.css). */
function readChartTheme(root: Element): ChartTheme {
  const styles = getComputedStyle(root);
  const value = (prop: string) => styles.getPropertyValue(prop).trim();
  return {
    before: value('--cd-chart-before-color'),
    after: value('--cd-chart-after-color'),
    beforeSoft: value('--cd-chart-before-soft'),
    afterSoft: value('--cd-chart-after-soft'),
    grid: value('--cd-chart-grid'),
    tick: value('--cd-chart-tick'),
    tickSoft: value('--cd-chart-tick-soft'),
    textMuted: value('--cd-chart-text-muted'),
    tooltipBg: value('--cd-chart-tooltip-bg'),
    tooltipText: value('--cd-chart-tooltip-text'),
    tooltipBorder: value('--cd-chart-tooltip-border'),
  };
}

/** The API's `M j` label of a point ("Nov 1"), in the app locale. */
function pointDay(label: string, locale: Locale): string {
  const match = /^([A-Za-z]{3}) (\d{1,2})$/.exec(label);
  const month = match === null ? -1 : ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'].indexOf(match[1].toLowerCase());
  if (locale !== 'ar' || match === null || month < 0) {
    return label;
  }
  return formatMonthDay(`2000-${String(month + 1).padStart(2, '0')}-${match[2].padStart(2, '0')}`, locale) ?? label;
}

function painChartConfig(points: PainPoint[], theme: ChartTheme, locale: Locale): ChartConfiguration<'line'> {
  return {
    type: 'line',
    data: {
      labels: points.map((point) => (point.ordinal ? t('patient.case_detail_page.chart_ordinal', { ordinal: formatNumber(point.ordinal) }) : pointDay(point.label, locale))),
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
          ticks: { stepSize: 1, padding: 8, callback: (value) => formatNumber(Number(value)), color: theme.tickSoft, font: { size: 11, weight: 500 } },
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
            label: (item) => `${item.dataset.label ?? ''}: ${formatNumber(item.parsed.y ?? 0)}`,
            title(items) {
              const item = items[0];
              if (!item) {
                return '';
              }
              const point = points[item.dataIndex];
              return point ? (point.label ? pointDay(point.label, locale) : item.label) : item.label || '';
            },
            afterBody(items) {
              const item = items[0];
              if (!item) {
                return;
              }
              const point = points[item.dataIndex];
              if (point?.progression) {
                return t('patient.case_detail_page.progression_value', { value: point.progression });
              }
            },
          },
        },
      },
    },
  };
}

export function CaseDetailPage() {
  const { encryptedInjuryId = '' } = useParams();
  const { locale } = useLocale();
  const detailQuery = usePatientCase(encryptedInjuryId);
  const queueExport = useQueueCaseExport();
  const exportTarget = queueExport.isPending ? queueExport.variables : undefined;
  const exportingCase = exportTarget !== undefined && 'case' in exportTarget;
  const exportingSession = exportTarget !== undefined && 'session' in exportTarget ? exportTarget.session : null;
  const detail = detailQuery.data;
  // Production: active, or closed. Any other status (on hold) reads as closed.
  const isActive = detail?.case.status === 'active';
  const therapistHref = detail ? `/patient-dashboard/therapist/${encodeURIComponent(detail.therapist.encryptedPatientId)}` : '/patient-dashboard';

  // `M j, Y` as the API sends it (the summary); `M d, Y` (`padded`) for the header, the session rows and the modal, as production printed them.
  const day = (label: string | null, iso: string | null, padded = true) => (label ? formatServerDay(padded && locale !== 'ar' ? padServerDay(label) : label, locale, iso) : '—');
  const subtitle = detail
    ? isActive
      ? t('patient.case_detail_page.active_since', { date: day(detail.case.injuryDate, detail.case.injuryDateIso) })
      : t('patient.case_detail_page.closed_on', { date: day(detail.case.endDate, detail.case.endDateIso) })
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
  const chartConfig = useMemo(() => painChartConfig(points, theme, locale), [points, theme, locale]);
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

  const closeExercises = () => {
    setExercisesOpen(false);
    setViewingSession(null);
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

  const painSessions = detail?.pain.sessionsWithPainData ?? 0;
  const reportLink = (
    <button
      type="button"
      className="cd-case-download-btn"
      data-pt="report-link"
      title={t('patient.case_detail_page.download_full_case_report_pdf')}
      disabled={exportingCase}
      aria-busy={exportingCase ? 'true' : undefined}
      onClick={() => queueExport.mutate({ case: encryptedInjuryId })}
    >
      <DownloadTrayIcon size={14} />
      {exportingCase ? t('patient.case_detail_page.generating') : t('patient.case_detail_page.download_case_report')}
    </button>
  );

  const sessionNumber = (session: SessionRow) => t('patient.case_detail_page.session_ordinal', { ordinal: formatNumber(session.ordinal) });
  const duration = (session: SessionRow) => (session.durationMinutes !== null ? tChoice('patient.case_detail_page.minutes_short', session.durationMinutes) : '—');
  const exerciseNames = (session: SessionRow) => (session.exercises.length > 0 ? session.exercises.join(', ') : '—');
  const paymentBadge = (session: SessionRow) => (
    <span className={`cd-payment-badge cd-payment-badge--${session.paid ? 'paid' : 'unpaid'}`} data-pt="payment-badge">
      <span className="cd-payment-badge__dot" aria-hidden="true" />
      {session.paid ? t('patient.case_detail_page.paid') : t('patient.case_detail_page.not_paid')}
    </span>
  );
  const actions = (session: SessionRow, labelled: boolean) => {
    const exporting = exportingSession === session.encryptedId;
    return (
      <>
        <a
          className="cd-download-icon-btn"
          data-pt="view-report-btn"
          href={session.viewPath}
          target="_blank"
          rel="noopener noreferrer"
          title={t('patient.case_detail_page.view_session_report')}
          aria-label={labelled ? t('patient.case_detail_page.view_session_report') : undefined}
        >
          <EyeOutlineIcon size={16} />
          <span>{t('patient.case_detail_page.view_report')}</span>
        </a>
        <button
          type="button"
          className="cd-download-icon-btn"
          data-pt="download-btn"
          title={t('patient.case_detail_page.download_session_report')}
          aria-label={labelled ? t('patient.case_detail_page.download_session_report') : undefined}
          disabled={exporting}
          aria-busy={exporting ? 'true' : undefined}
          onClick={() => queueExport.mutate({ session: session.encryptedId })}
        >
          <DownloadTrayIcon size={16} />
          <span>{exporting ? t('patient.case_detail_page.generating') : t('patient.case_detail_page.download_pdf')}</span>
        </button>
        <button
          type="button"
          className="cd-download-icon-btn"
          data-pt="exercises-btn"
          title={t('patient.case_detail_page.view_exercises')}
          aria-label={t('patient.case_detail_page.view_exercises')}
          onClick={() => void openExercises(session.encryptedId)}
        >
          <Bars3OutlineIcon size={16} />
          <span>{t('patient.case_detail_page.exercises')}</span>
        </button>
      </>
    );
  };

  return (
    <div className="cd-page">
      <Link className="pt-back-link" data-pt="back-link" to={therapistHref}>
        {t('patient.case_detail_page.back_to_treatment_cases')}
      </Link>
      {detail ? (
        <PatientPageBreadcrumb
          labelKey="patient.case_detail_page.breadcrumb"
          items={[
            { url: '/patient-dashboard', label: t('patient.case_detail_page.home') },
            { url: therapistHref, label: detail.therapist.name ?? t('patient.case_detail_page.therapist') },
            { url: null, label: detail.case.title ?? t('patient.case_detail_page.case') },
          ]}
        />
      ) : null}

      {detailQuery.isError && detail === undefined ? (
        <ErrorState onRetry={() => void detailQuery.refetch()} retrying={detailQuery.isFetching} />
      ) : null}

      {detailQuery.isPending ? <PageSkeleton variant="detail" /> : null}

      {detail ? (
        <>
          <header className="admin-page-header">
            <div className="admin-page-header__main">
              <div className="admin-page-header__copy">
                <div className="admin-page-header__title-row">
                  <h1 className="admin-page-header__title" data-pt="case-title" dir="auto">
                    {detail.case.title ?? t('patient.case_detail_page.untitled_case')}
                  </h1>
                  <div className="admin-page-header__meta">
                    <span className={`admin-page-header__badge admin-page-header__badge--${isActive ? 'success' : 'muted'}`} data-pt="status-badge">
                      {isActive ? t('patient.case_detail_page.active') : t('patient.case_detail_page.closed')}
                    </span>
                  </div>
                </div>
                <p className="admin-page-header__subtitle" data-pt="case-subtitle">{subtitle}</p>
              </div>
            </div>
          </header>

          <section className="pt-treatment-summary" data-pt="summary" aria-label={t('patient.case_detail_page.treatment_activity')}>
            <div>
              <span className="pt-treatment-summary__value">{formatNumber(detail.totalSessions)}</span>
              <span className="pt-treatment-summary__label">{tChoice('patient.case_detail_page.sessions_recorded', detail.totalSessions)}</span>
            </div>
            <div>
              <span className="pt-treatment-summary__value pt-treatment-summary__value--date">
                {detail.latestSession ? day(detail.latestSession, detail.latestSessionIso, false) : t('patient.case_detail_page.no_sessions_yet')}
              </span>
              <span className="pt-treatment-summary__label">{t('patient.case_detail_page.latest_session')}</span>
            </div>
          </section>

          {painSessions > 0 ? (
            <section className="cd-progress-section" aria-label={t('patient.case_detail_page.pain_progression')}>
              <div className="cd-progress-stats">
                <div className="cd-progress-stat">
                  <span className="cd-progress-stat__value">{formatNumber(painSessions)}</span>
                  <span className="cd-progress-stat__label">{tChoice('patient.case_detail_page.sessions_with_pain_data', painSessions)}</span>
                </div>
                {!isActive ? reportLink : null}
              </div>

              {detail.pain.hasChart ? (
                <div className="cd-pain-chart-card" data-pt="pain-chart" ref={chartCardRef}>
                  <div className="cd-pain-chart-card__head">
                    <p className="cd-pain-chart-card__label">{t('patient.case_detail_page.pain_progression')}</p>
                    <p className="cd-pain-chart-card__sub">{t('patient.case_detail_page.before_and_after_pain_levels_across_sessions')}</p>
                  </div>
                  <div className="cd-pain-chart-card__canvas-wrap">
                    <ChartJs lazy config={chartConfig} role="img" aria-label={t('patient.case_detail_page.pain_levels_before_and_after_across_your')} />
                  </div>
                </div>
              ) : null}
            </section>
          ) : null}

          {!isActive && painSessions === 0 ? <div className="cd-case-download-row">{reportLink}</div> : null}

          <section className="cd-sessions-section">
            <div className="pt-section-heading">
              <h2 className="cd-section-label">
                <CalendarDaysOutlineIcon size={14} />
                {t('patient.case_detail_page.session_history')}
              </h2>
              <span className="pt-section-hint">
                {detail.capped
                  ? t('patient.case_detail_page.newest_shown_sessions_of_total_sessions', { shown_sessions: formatNumber(detail.shownSessions), total_sessions: formatNumber(detail.totalSessions) })
                  : t('patient.case_detail_page.newest_first')}
              </span>
            </div>

            {detail.sessions.length === 0 ? (
              <div className="cd-empty-state cd-empty-state--default" role="status" data-pt="empty-state">
                <div className="cd-empty-state__icon-wrap" aria-hidden="true">
                  <CalendarDaysOutlineIcon />
                </div>
                <h3 className="cd-empty-state__title">{t('patient.case_detail_page.no_sessions_yet')}</h3>
                <p className="cd-empty-state__description">{t('patient.case_detail_page.sessions_for_this_case_will_appear_here_once')}</p>
              </div>
            ) : (
              <>
                <div className="cd-table-wrap">
                  <table className="cd-table" data-pt="session-table">
                    <thead>
                      <tr>
                        <th>{t('patient.case_detail_page.date')}</th>
                        <th>{t('patient.case_detail_page.duration')}</th>
                        <th>{t('patient.case_detail_page.exercises')}</th>
                        <th>{t('patient.case_detail_page.payment')}</th>
                        <th>{t('patient.case_detail_page.actions')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {detail.sessions.map((session) => (
                        <tr key={session.encryptedId} data-pt="session-row">
                          <td>
                            <span aria-hidden="true" className={`cd-session-dot cd-session-dot--${session.painDot}`} />
                            <span className="cd-session-number">{sessionNumber(session)}</span>
                            {day(session.date, session.dateIso)}
                          </td>
                          <td>{duration(session)}</td>
                          <td className="cd-cell-exercises" dir="auto">{exerciseNames(session)}</td>
                          <td className="cd-cell-payment">{paymentBadge(session)}</td>
                          <td className="cd-cell-action">
                            <div className="cd-action-group">{actions(session, false)}</div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                <div className="cd-session-cards" aria-label={t('patient.case_detail_page.session_history')}>
                  {detail.sessions.map((session, index) => (
                    <article className="cd-session-card" data-pt="session-card" key={session.encryptedId}>
                      <div className="cd-session-card__head">
                        <div>
                          <span className="cd-session-card__label">
                            <span aria-hidden="true" className={`cd-session-dot cd-session-dot--${session.painDot}`} />
                            {index === 0
                              ? t('patient.case_detail_page.session_ordinal_latest', { ordinal: formatNumber(session.ordinal) })
                              : sessionNumber(session)}
                          </span>
                          <p className="cd-session-card__title">{day(session.date, session.dateIso)}</p>
                        </div>
                        {paymentBadge(session)}
                      </div>

                      <dl className="cd-session-card__details">
                        <div className="cd-session-card__detail">
                          <dt>{t('patient.case_detail_page.duration')}</dt>
                          <dd>{duration(session)}</dd>
                        </div>
                        <div className="cd-session-card__detail cd-session-card__detail--full">
                          <dt>{t('patient.case_detail_page.exercises')}</dt>
                          <dd dir="auto">{exerciseNames(session)}</dd>
                        </div>
                      </dl>

                      <div className="cd-session-card__actions" aria-label={t('patient.case_detail_page.session_actions')}>
                        {actions(session, true)}
                      </div>
                    </article>
                  ))}
                </div>
              </>
            )}
          </section>
        </>
      ) : null}

      <CaseExercisesModal
        open={exercisesOpen}
        onClose={closeExercises}
        exercises={exercisesQuery.data}
        failed={exercisesQuery.isError}
        retrying={exercisesQuery.isFetching}
        onRetry={() => void exercisesQuery.refetch()}
        onOpenDocument={openDocument}
      />
    </div>
  );
}
