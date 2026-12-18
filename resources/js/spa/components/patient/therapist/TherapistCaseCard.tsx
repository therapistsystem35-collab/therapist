import { therapistCardHeaderClass, therapistCardTitleClass, therapistFactsClass } from '@/components/patient/therapist/classes';
import { careCardClass } from '@/components/patient/classes';
import { CalendarDaysIcon, ChevronRightIcon, HistoryIcon } from '@/components/common/icons';
import { Link } from 'react-router-dom';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t, tChoice } from '@/lib/i18n/t';
import type { TherapistCase } from '@/lib/api/patient/home';
import { CaseStatus } from './CareDetails';

export function TherapistCaseCard({ item, day }: { item: TherapistCase; day: (label: string | null) => string }) {
  const { locale } = useLocale();
  return (
    <article className={careCardClass} data-pt="case-card">
      <header className={therapistCardHeaderClass}>
        <h4 className={therapistCardTitleClass + ' flex-[1_1_8rem]'} data-pt="case-title">
          <bdi>{item.title ?? t('patient.therapist_detail_page.untitled_case')}</bdi>
        </h4>
        <CaseStatus status={item.status} />
      </header>
      <div className={therapistFactsClass}>
        <p data-pt="case-meta">
          <CalendarDaysIcon aria-hidden="true" />
          <span>
            {item.status !== 'closed'
              ? t('patient.therapist_detail_page.since_value', { value: day(item.injuryDate) })
              : t('patient.therapist_detail_page.closed_value', { value: day(item.endDate) })}
            {' · '}
            {tChoice('patient.therapist_detail_page.sessions_count', item.sessionCount)}
          </span>
        </p>
        {item.latestSessionDate && (
          <p data-pt="case-meta">
            <HistoryIcon aria-hidden="true" />
            {t('patient.therapist_detail_page.latest_session_value', { value: formatServerDay(item.latestSessionDate, locale) })}
          </p>
        )}
      </div>
      <Link className="pt-action pt-secondary mt-auto" data-pt="case-btn" to={`/patient-dashboard/case/${encodeURIComponent(item.encryptedId)}`}>
        {t('patient.therapist_detail_page.view_sessions_progress')}
        <ChevronRightIcon aria-hidden="true" className="rtl:rotate-180" />
      </Link>
    </article>
  );
}
