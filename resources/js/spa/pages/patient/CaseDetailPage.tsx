import { patientBackLinkClass, carePageClass, careHeroTitleClass, careStatsClass, careStatClass, careStatValueClass } from '@/components/patient/classes';
import { isAxiosError } from 'axios';
import { useState } from 'react';
import { Link, useLocation, useParams } from 'react-router-dom';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { useExerciseDocumentUrl, usePatientCase, useQueueCaseExport, useSessionExercises } from '../../lib/api/patient/cases';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t, tChoice } from '@/lib/i18n/t';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { formatNumber } from '@/lib/format';
import { formatServerDay } from '@/lib/dates/format';
import { DownloadIcon, DumbbellIcon, StethoscopeIcon } from '@/components/common/icons';
import { PatientPageBreadcrumb } from '@/components/patient/PatientPageBreadcrumb';
import { CareOwner, CaseStatus } from '@/components/patient/therapist/CareDetails';
import { CaseExercisesModal } from './components/CaseExercisesModal';
import { CaseSessionHistory } from '@/components/patient/components/CaseSessionHistory';
import { CasePainChartCard } from '@/components/patient/components/CasePainChartCard';
import { padServerDay } from './components/serverDay';

export function CaseDetailPage() {
  const { encryptedInjuryId = '' } = useParams();
  const { locale } = useLocale();
  const detailQuery = usePatientCase(encryptedInjuryId);
  const queueExport = useQueueCaseExport();
  const exportTarget = queueExport.isPending ? queueExport.variables : undefined;
  const exportingCase = exportTarget !== undefined && 'case' in exportTarget;
  const exportingSession = exportTarget !== undefined && 'session' in exportTarget ? exportTarget.session : null;
  const detail = detailQuery.data;
  const closed = detail?.case.status === 'closed';
  const therapistHref = detail ? `/patient-dashboard/therapist/${encodeURIComponent(detail.therapist.encryptedPatientId)}` : '/patient-dashboard';

  // `M j, Y` as the API sends it (the summary); `M d, Y` (`padded`) for the header, the session rows and the modal, as production printed them.
  const day = (label: string | null, iso: string | null, padded = true) =>
    label ? formatServerDay(padded && locale !== 'ar' ? padServerDay(label) : label, locale, iso) : '—';
  const caseDate = detail ? day(detail.case.injuryDate, detail.case.injuryDateIso) : '—';
  const subtitle = closed
    ? t('patient.case_detail_page.closed_on', { date: day(detail.case.endDate, detail.case.endDateIso) })
    : detail?.case.status === 'on_hold'
      ? t('patient.therapist_detail_page.since_value', { value: caseDate })
      : t('patient.case_detail_page.active_since', { date: caseDate });

  usePageMeta({
    title: detail?.case.title ?? t('patient.case_detail_page.case'),
    breadcrumbs: [
      { url: '/patient-dashboard', label: t('patient.case_detail_page.home') },
      { url: detail ? therapistHref : null, label: detail?.therapist.name ?? t('patient.case_detail_page.therapist') },
      { url: null, label: detail?.case.title ?? t('patient.case_detail_page.case') },
    ],
  });

  const initial = useLocation().state?.session;
  const [viewingSession, setViewingSession] = useState<string | null>(typeof initial === 'string' ? initial : null);
  const exercisesQuery = useSessionExercises(encryptedInjuryId, viewingSession);
  const documentUrl = useExerciseDocumentUrl(encryptedInjuryId);
  const openExercises = setViewingSession;
  const closeExercises = () => setViewingSession(null);
  const latest = detail?.sessions.find((session) => session.exercises.length);
  const missing = isAxiosError(exercisesQuery.error) && [403, 404].includes(exercisesQuery.error.response?.status ?? 0);

  const openDocument = (documentId: string, download: boolean) => {
    documentUrl.mutate(
      { documentId, download },
      {
        onSuccess: (url) => {
          if (url) {
            window.open(url, '_blank', 'noopener,noreferrer');
          }
        },
      },
    );
  };

  const exportQueued = queueExport.isSuccess || (isAxiosError(queueExport.error) && queueExport.error.response?.status === 409);
  const reportLink = (
    <button
      type="button"
      className="pt-action pt-secondary"
      data-pt="report-link"
      title={t('patient.case_detail_page.download_full_case_report_pdf')}
      disabled={exportingCase}
      aria-busy={exportingCase ? 'true' : undefined}
      onClick={() => queueExport.mutate({ case: encryptedInjuryId })}
    >
      <DownloadIcon aria-hidden="true" />
      {exportingCase ? t('patient.case_detail_page.generating') : t('patient.case_detail_page.download_case_report')}
    </button>
  );

  return (
    <div className={carePageClass + ' max-w-5xl!'}>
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

      {detailQuery.isError && detail === undefined ? <ErrorState onRetry={() => void detailQuery.refetch()} retrying={detailQuery.isFetching} /> : null}

      {detailQuery.isPending ? <PageSkeleton variant="detail" /> : null}

      {detail ? (
        <>
          <header className="pt-hero @container">
            <div className="pt-status">
              <span data-pt="case-subtitle">{subtitle}</span>
              <CaseStatus status={detail.case.status} />
            </div>
            <h1 className={careHeroTitleClass} data-pt="case-title">
              <bdi>{detail.case.title ?? t('patient.case_detail_page.untitled_case')}</bdi>
            </h1>
            {detail.therapist.name && (
              <p>
                <StethoscopeIcon aria-hidden="true" />
                <bdi>{detail.therapist.name}</bdi>
              </p>
            )}
            <CareOwner name={detail.patientName ?? undefined} />
            <section className={careStatsClass + ' items-baseline'} data-pt="summary" aria-label={t('patient.case_detail_page.treatment_activity')}>
              <div className={careStatClass}>
                <strong className={careStatValueClass}>{formatNumber(detail.totalSessions)}</strong>
                <span>{tChoice('patient.case_detail_page.sessions_recorded', detail.totalSessions)}</span>
              </div>
              <div className={careStatClass + ' grow-[1.35]'}>
                <strong className="text-[1.06rem] leading-tight font-extrabold">
                  {detail.latestSession ? day(detail.latestSession, detail.latestSessionIso, false) : t('patient.case_detail_page.no_sessions_yet')}
                </strong>
                <span>{t('patient.case_detail_page.latest_session')}</span>
              </div>
            </section>
            {latest && (
              <button className="pt-action" type="button" onClick={() => openExercises(latest.encryptedId)}>
                <DumbbellIcon aria-hidden="true" />
                <span>
                  {t('patient.mobile.latest')} · {day(latest.date, latest.dateIso)}
                </span>
              </button>
            )}
          </header>
          {closed && reportLink}
          {exportQueued && (
            <div role="status">
              <Link className="pt-review" to="/patient-dashboard/notifications">
                {t('patient.mobile.requested')}
              </Link>
            </div>
          )}
          <CasePainChartCard pain={detail.pain} />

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
        open={viewingSession !== null}
        unavailable={missing}
        patientName={detail?.patientName ?? undefined}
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
