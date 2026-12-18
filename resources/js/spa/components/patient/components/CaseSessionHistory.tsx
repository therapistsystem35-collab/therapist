import { careEmptyClass, careEmptyIconClass, careEmptyTitleClass, careEmptyDescriptionClass } from '@/components/patient/classes';
import type { ReactElement } from 'react';
import { cn } from '@/lib/cn';
import { formatNumber } from '@/lib/format';
import { t, tChoice } from '@/lib/i18n/t';
import type { CaseSessionRow as SessionRow, PatientCaseDetail } from '@/lib/api/patient/cases';
import { CalendarDaysIcon, DownloadIcon, DumbbellIcon, FileTextIcon } from '@/components/common/icons';
import {
  caseActionButtonClass,
  caseActionGroupClass,
  caseCardExercisesButtonClass,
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
          <button
            type="button"
            className={cn(caseActionButtonClass, inCard && caseCardExercisesButtonClass)}
            data-pt="exercises-btn"
            title={t('patient.case_detail_page.view_exercises')}
            aria-label={[t('patient.case_detail_page.view_exercises'), day(session.date, session.dateIso)].join(' · ')}
            onClick={() => onExercises(session.encryptedId)}
          >
            <DumbbellIcon size={18} aria-hidden="true" />
            <span>{t('patient.case_detail_page.exercises')}</span>
          </button>
          <a
            className={caseActionButtonClass}
            data-pt="view-report-btn"
            href={session.viewPath}
            target="_blank"
            rel="noopener noreferrer"
            title={t('patient.case_detail_page.view_session_report')}
            aria-label={[t('patient.case_detail_page.view_report'), day(session.date, session.dateIso)].join(' · ')}
          >
            <FileTextIcon size={18} aria-hidden="true" />
            <span>{t('patient.case_detail_page.view_report')}</span>
          </a>
          <button
            type="button"
            className={caseActionButtonClass}
            data-pt="download-btn"
            title={t('patient.case_detail_page.download_session_report')}
            aria-label={[t('patient.mobile.prepare'), day(session.date, session.dateIso)].join(' · ')}
            disabled={exporting}
            aria-busy={exporting ? 'true' : undefined}
            onClick={() => onDownload(session.encryptedId)}
          >
            <DownloadIcon size={18} aria-hidden="true" />
            <span>{exporting ? t('patient.case_detail_page.generating') : t('patient.mobile.prepare')}</span>
          </button>
        </>
      );
    },
  };

  return (
    <section>
      <div className={caseSectionHeadingClass}>
        <h2 className={caseSectionLabelClass}>
          <CalendarDaysIcon aria-hidden="true" size={20} />
          {t('patient.case_detail_page.session_history')}
        </h2>
        <span className={caseSectionHintClass}>
          {detail.capped
            ? t('patient.case_detail_page.newest_shown_sessions_of_total_sessions', {
                shown_sessions: formatNumber(detail.shownSessions),
                total_sessions: formatNumber(detail.totalSessions),
              })
            : t('patient.case_detail_page.newest_first')}
        </span>
      </div>

      {detail.sessions.length === 0 ? (
        <div className={careEmptyClass} role="status" data-pt="empty-state">
          <div className={careEmptyIconClass} aria-hidden="true">
            <CalendarDaysIcon className="block w-8 h-8" />
          </div>
          <h3 className={careEmptyTitleClass}>{t('patient.case_detail_page.no_sessions_yet')}</h3>
          <p className={careEmptyDescriptionClass}>{t('patient.case_detail_page.sessions_for_this_case_will_appear_here_once')}</p>
        </div>
      ) : (
        <>
          <div className={caseTableWrapClass}>
            <table className="w-full border-collapse text-[0.9rem]" data-pt="session-table">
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
                      <span className={caseSessionNumberClass}>
                        <span aria-hidden="true" className={caseSessionDot({ tone: session.painDot })} />
                        {parts.number(session)}
                      </span>
                      {day(session.date, session.dateIso)}
                    </td>
                    <td className={caseTdClass}>{parts.duration(session)}</td>
                    <td className={cn(caseTdClass, caseExercisesCellClass)} dir="auto">
                      {parts.exerciseNames(session)}
                    </td>
                    <td className={cn(caseTdClass, 'align-middle')}>{parts.paymentBadge(session)}</td>
                    <td className={cn(caseTdClass, 'text-end w-[43%]')}>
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
