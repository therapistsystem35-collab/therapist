import { useRef, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import {
  useExerciseDocumentUrl,
  useLoadSessionExercises,
  usePatientCase,
  useQueueCaseExport,
  useSessionExercises,
} from '../../lib/api/patient/cases';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t, tChoice } from '@/lib/i18n/t';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { formatNumber } from '@/lib/format';
import { formatServerDay } from '@/lib/dates/format';
import { cn } from '@/lib/cn';
import { PatientPageBreadcrumb } from '@/components/patient/PatientPageBreadcrumb';
import { PatientPageHeader } from '@/components/patient/PatientPageHeader';
import { patientBackLinkClass, patientStatusBadge } from '@/components/patient/classes';
import { DownloadTrayIcon } from './components/CaseIcons';
import { CaseExercisesModal } from './components/CaseExercisesModal';
import { CaseSessionHistory } from './components/CaseSessionHistory';
import { CasePainChartCard } from './components/CasePainChartCard';
import {
  caseDarkMutedClass,
  caseDownloadButtonClass,
  caseDownloadRowClass,
  casePageClass,
  caseProgressSectionClass,
  caseProgressStatClass,
  caseProgressStatLabelClass,
  caseProgressStatValueClass,
  caseProgressStatsClass,
  caseSummaryClass,
  caseSummaryDateClass,
  caseSummaryItemClass,
  caseSummaryItemNextClass,
  caseSummaryLabelClass,
  caseSummaryValueClass,
} from '@/components/patient/caseClasses';
import { padServerDay } from './components/serverDay';

/**
 * Patient case detail at the look of the Filament Patient page (case-detail.blade.php; utilities in components/caseClasses.ts).
 * The pain chart is a Chart.js canvas; the downloads queue the PDF and it arrives as a notification.
 */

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
      className={caseDownloadButtonClass}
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

  return (
    <div className={casePageClass}>
      <Link className={patientBackLinkClass} data-pt="back-link" to={therapistHref}>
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
          <PatientPageHeader
            title={detail.case.title ?? t('patient.case_detail_page.untitled_case')}
            subtitle={subtitle}
            meta={
              <span className={patientStatusBadge({ tone: isActive ? 'success' : 'muted' })} data-pt="status-badge">
                {isActive ? t('patient.case_detail_page.active') : t('patient.case_detail_page.closed')}
              </span>
            }
            titlePt="case-title"
            subtitlePt="case-subtitle"
            autoDir
            subtitleClassName={caseDarkMutedClass}
          />

          <section className={caseSummaryClass} data-pt="summary" aria-label={t('patient.case_detail_page.treatment_activity')}>
            <div className={caseSummaryItemClass}>
              <span className={caseSummaryValueClass}>{formatNumber(detail.totalSessions)}</span>
              <span className={caseSummaryLabelClass}>{tChoice('patient.case_detail_page.sessions_recorded', detail.totalSessions)}</span>
            </div>
            <div className={cn(caseSummaryItemClass, caseSummaryItemNextClass)}>
              <span className={caseSummaryDateClass}>
                {detail.latestSession ? day(detail.latestSession, detail.latestSessionIso, false) : t('patient.case_detail_page.no_sessions_yet')}
              </span>
              <span className={caseSummaryLabelClass}>{t('patient.case_detail_page.latest_session')}</span>
            </div>
          </section>

          {painSessions > 0 ? (
            <section className={caseProgressSectionClass} aria-label={t('patient.case_detail_page.pain_progression')}>
              <div className={caseProgressStatsClass}>
                <div className={caseProgressStatClass}>
                  <span className={caseProgressStatValueClass}>{formatNumber(painSessions)}</span>
                  <span className={caseProgressStatLabelClass}>{tChoice('patient.case_detail_page.sessions_with_pain_data', painSessions)}</span>
                </div>
                {!isActive ? reportLink : null}
              </div>

              {detail.pain.hasChart ? (
                <CasePainChartCard points={detail.pain.points} />
              ) : null}
            </section>
          ) : null}

          {!isActive && painSessions === 0 ? <div className={caseDownloadRowClass}>{reportLink}</div> : null}

          <CaseSessionHistory
            detail={detail}
            day={day}
            exportingSession={exportingSession}
            onDownload={(sessionId) => queueExport.mutate({ session: sessionId })}
            onExercises={(sessionId) => void openExercises(sessionId)}
          />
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
