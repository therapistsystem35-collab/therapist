import { formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n/t';
import type { CaseSessionRow as SessionRow } from '@/lib/api/patient/cases';
import {
  caseSessionCardActionsClass,
  caseSessionCardClass,
  caseSessionCardDdClass,
  caseSessionCardDtClass,
  caseSessionCardHeadClass,
  caseSessionCardLabelClass,
  caseSessionCardTitleClass,
  caseSessionCardsClass,
  caseSessionDot,
} from '@/components/patient/caseClasses';
import type { SessionParts } from './CaseSessionHistory';

type Props = {
  sessions: SessionRow[];
  day: (label: string | null, iso: string | null) => string;
  parts: SessionParts;
};

/** The session cards that replace the table below 1200px. */
export function CaseSessionCards({ sessions, day, parts }: Props) {
  return (
    <div className={caseSessionCardsClass} aria-label={t('patient.case_detail_page.session_history')}>
      {sessions.map((session, index) => (
        <article className={caseSessionCardClass} data-pt="session-card" key={session.encryptedId}>
          <div className={caseSessionCardHeadClass}>
            <div>
              <span className={caseSessionCardLabelClass}>
                <span aria-hidden="true" className={caseSessionDot({ tone: session.painDot })} />
                {index === 0
                  ? t('patient.case_detail_page.session_ordinal_latest', { ordinal: formatNumber(session.ordinal) })
                  : parts.number(session)}
              </span>
              <p className={caseSessionCardTitleClass}>{day(session.date, session.dateIso)}</p>
            </div>
            {parts.paymentBadge(session)}
          </div>

          <dl className="flex flex-col gap-3 m-0 pt-3 border-t border-(--care-line)">
            <div className="min-w-0 flex items-baseline flex-wrap justify-between gap-x-4 gap-y-1">
              <dt className={caseSessionCardDtClass}>{t('patient.case_detail_page.duration')}</dt>
              <dd className={caseSessionCardDdClass}>{parts.duration(session)}</dd>
            </div>
            <div className="min-w-0 flex items-baseline flex-wrap justify-between gap-x-4 gap-y-1">
              <dt className={caseSessionCardDtClass}>{t('patient.case_detail_page.exercises')}</dt>
              <dd className={caseSessionCardDdClass} dir="auto">{parts.exerciseNames(session)}</dd>
            </div>
          </dl>

          <div className={caseSessionCardActionsClass} aria-label={t('patient.case_detail_page.session_actions')}>
            {parts.actions(session, true)}
          </div>
        </article>
      ))}
    </div>
  );
}
