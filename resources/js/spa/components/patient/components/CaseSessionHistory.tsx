import type { ReactElement } from 'react';
import { cn } from '@/lib/cn';
import { formatNumber } from '@/lib/format';
import { t, tChoice } from '@/lib/i18n/t';
import type { CaseSessionRow as SessionRow, PatientCaseDetail } from '@/lib/api/patient/cases';
import { Bars3OutlineIcon, CalendarDaysOutlineIcon, DownloadTrayIcon, EyeOutlineIcon } from '@/pages/patient/components/CaseIcons';
import {
  caseActionButtonClass,
  caseActionGroupClass,
  caseCardExercisesButtonClass,
  caseEmptyClass,
  caseEmptyDescriptionClass,
  caseEmptyIconWrapClass,
  caseEmptyTitleClass,
  caseExercisesCellClass,
  casePaymentBadge,
  casePaymentDot,
  caseRowClass,
  caseSectionHeadingClass,
  caseSectionHintClass,
  caseSectionLabelClass,
  caseSessionDot,
  caseSessionNumberClass,
  caseTableWrapClass,
  caseTdClass,
  caseThClass,
  caseTheadClass,
} from '@/components/patient/caseClasses';
import { CaseSessionCards } from './CaseSessionCards';

type Props = {
  detail: PatientCaseDetail;
  /** A session day as the page prints it (`M d, Y`, or the Arabic date). */
  day: (label: string | null, iso: string | null) => string;
  /** The session whose PDF is being queued. */
  exportingSession: string | null;
  onDownload: (sessionId: string) => void;
  onExercises: (sessionId: string) => void;
};

export type SessionParts = {
  number: (session: SessionRow) => string;
  duration: (session: SessionRow) => string;
  exerciseNames: (session: SessionRow) => string;
  paymentBadge: (session: SessionRow) => ReactElement;
  actions: (session: SessionRow, inCard: boolean) => ReactElement;
};

/** The case page's session history: a table from 1200px, cards below (production case-detail.blade.php). */
export function CaseSessionHistory({ detail, day, exportingSession, onDownload, onExercises }: Props) {
  const parts: SessionParts = {
    number: (session) => t('patient.case_detail_page.session_ordinal', { ordinal: formatNumber(session.ordinal) }),
    duration: (session) => (session.durationMinutes !== null ? tChoice('patient.case_detail_page.minutes_short', session.durationMinutes) : '—'),
    exerciseNames: (session) => (session.exercises.length > 0 ? session.exercises.join(', ') : '—'),
    paymentBadge: (session) => {
      const tone = session.paid ? 'paid' : 'unpaid';
      return (
        <span className={casePaymentBadge({ tone })} data-pt="payment-badge">
          <span className={casePaymentDot({ tone })} aria-hidden="true" />
          {session.paid ? t('patient.case_detail_page.paid') : t('patient.case_detail_page.not_paid')}
        </span>
      );
    },
    actions: (session, inCard) => {
      const exporting = exportingSession === session.encryptedId;
      return (
        <>
          <a
            className={caseActionButtonClass}
            data-pt="view-report-btn"
            href={session.viewPath}
            target="_blank"
            rel="noopener noreferrer"
            title={t('patient.case_detail_page.view_session_report')}
            aria-label={inCard ? t('patient.case_detail_page.view_session_report') : undefined}
          >
            <EyeOutlineIcon size={16} className="shrink-0" />
            <span>{t('patient.case_detail_page.view_report')}</span>
          </a>
          <button
            type="button"
            className={caseActionButtonClass}
            data-pt="download-btn"
            title={t('patient.case_detail_page.download_session_report')}
            aria-label={inCard ? t('patient.case_detail_page.download_session_report') : undefined}
            disabled={exporting}
            aria-busy={exporting ? 'true' : undefined}
            onClick={() => onDownload(session.encryptedId)}
          >
            <DownloadTrayIcon size={16} className="shrink-0" />
            <span>{exporting ? t('patient.case_detail_page.generating') : t('patient.case_detail_page.download_pdf')}</span>
          </button>
          <button
            type="button"
            className={cn(caseActionButtonClass, inCard && caseCardExercisesButtonClass)}
            data-pt="exercises-btn"
            title={t('patient.case_detail_page.view_exercises')}
            aria-label={t('patient.case_detail_page.view_exercises')}
            onClick={() => onExercises(session.encryptedId)}
          >
            <Bars3OutlineIcon size={16} className="shrink-0" />
            <span>{t('patient.case_detail_page.exercises')}</span>
          </button>
        </>
      );
    },
  };

  return (
    <section>
      <div className={caseSectionHeadingClass}>
        <h2 className={caseSectionLabelClass}>
          <CalendarDaysOutlineIcon size={14} className="text-pt-text-muted" />
          {t('patient.case_detail_page.session_history')}
        </h2>
        <span className={caseSectionHintClass}>
          {detail.capped
            ? t('patient.case_detail_page.newest_shown_sessions_of_total_sessions', { shown_sessions: formatNumber(detail.shownSessions), total_sessions: formatNumber(detail.totalSessions) })
            : t('patient.case_detail_page.newest_first')}
        </span>
      </div>

      {detail.sessions.length === 0 ? (
        <div className={caseEmptyClass} role="status" data-pt="empty-state">
          <div className={caseEmptyIconWrapClass} aria-hidden="true">
            <CalendarDaysOutlineIcon className="block w-8 h-8" />
          </div>
          <h3 className={caseEmptyTitleClass}>{t('patient.case_detail_page.no_sessions_yet')}</h3>
          <p className={caseEmptyDescriptionClass}>{t('patient.case_detail_page.sessions_for_this_case_will_appear_here_once')}</p>
        </div>
      ) : (
        <>
          <div className={caseTableWrapClass}>
            <table className="w-full border-collapse text-[0.8125rem]" data-pt="session-table">
              <thead className={caseTheadClass}>
                <tr>
                  <th className={caseThClass}>{t('patient.case_detail_page.date')}</th>
                  <th className={caseThClass}>{t('patient.case_detail_page.duration')}</th>
                  <th className={caseThClass}>{t('patient.case_detail_page.exercises')}</th>
                  <th className={caseThClass}>{t('patient.case_detail_page.payment')}</th>
                  <th className={caseThClass}>{t('patient.case_detail_page.actions')}</th>
                </tr>
              </thead>
              <tbody>
                {detail.sessions.map((session) => (
                  <tr key={session.encryptedId} className={caseRowClass} data-pt="session-row">
                    <td className={caseTdClass}>
                      <span aria-hidden="true" className={caseSessionDot({ tone: session.painDot })} />
                      <span className={caseSessionNumberClass}>{parts.number(session)}</span>
                      {day(session.date, session.dateIso)}
                    </td>
                    <td className={caseTdClass}>{parts.duration(session)}</td>
                    <td className={cn(caseTdClass, caseExercisesCellClass)} dir="auto">{parts.exerciseNames(session)}</td>
                    <td className={cn(caseTdClass, 'align-middle')}>{parts.paymentBadge(session)}</td>
                    <td className={cn(caseTdClass, 'text-end w-auto')}>
                      <div className={caseActionGroupClass}>{parts.actions(session, false)}</div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <CaseSessionCards sessions={detail.sessions} day={day} parts={parts} />
        </>
      )}
    </section>
  );
}
