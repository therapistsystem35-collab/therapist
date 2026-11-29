import { Link } from 'react-router-dom';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t, tChoice } from '@/lib/i18n/t';
import type { TherapistDetail } from '@/lib/api/patient/home';
import { patientStatusBadge } from '../classes';
import { caseButtonClass, caseCardClass, caseMetaClass, caseTitleClass } from './classes';

/** One treatment case on the therapist page: title and status, the dates line, and the way into its sessions. */
export function TherapistCaseCard({ item, day }: { item: TherapistDetail['cases'][number]; day: (label: string | null) => string }) {
  const { locale } = useLocale();
  const isActive = item.status === 'active';

  return (
    <article className={caseCardClass} data-pt="case-card">
      <div className="flex-1 min-w-0 upto-640:w-full">
        <div className="flex items-center flex-wrap gap-y-[0.375rem] gap-x-2">
          <h3 className={caseTitleClass} data-pt="case-title" dir="auto">
            {item.title ?? t('patient.therapist_detail_page.untitled_case')}
          </h3>
          <span className={patientStatusBadge({ tone: isActive ? 'success' : 'closed' })} data-pt="status-badge">
            {isActive ? t('patient.therapist_detail_page.active') : t('patient.therapist_detail_page.closed')}
          </span>
        </div>
        <p className={caseMetaClass} data-pt="case-meta">
          {isActive
            ? t('patient.therapist_detail_page.since_value', { value: day(item.injuryDate) })
            : t('patient.therapist_detail_page.closed_value', { value: day(item.endDate) })}
          {' '}
          <span className="my-0 mx-1 text-pt-border-strong dark:text-white" aria-hidden="true">·</span>
          {' '}
          {tChoice('patient.therapist_detail_page.sessions_count', item.sessionCount)}
        </p>
        {item.latestSessionDate ? (
          <p className={caseMetaClass} data-pt="case-meta">
            {t('patient.therapist_detail_page.latest_session_value', { value: formatServerDay(item.latestSessionDate, locale) })}
          </p>
        ) : null}
      </div>
      <Link className={caseButtonClass} data-pt="case-btn" to={`/patient-dashboard/case/${encodeURIComponent(item.encryptedId)}`}>
        {t('patient.therapist_detail_page.view_sessions_progress')}
      </Link>
    </article>
  );
}
