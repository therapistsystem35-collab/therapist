import { therapistCardHeaderClass, therapistCardTitleClass, therapistFactsClass } from '@/components/patient/therapist/classes';
import { careCardClass, careBadgeClass } from '@/components/patient/classes';
import { ArrowRightIcon, ClockIcon, DumbbellIcon, FolderOpenIcon, ShieldCheckIcon, StethoscopeIcon } from '@/components/common/icons';
import { Link } from 'react-router-dom';
import { formatDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t, tChoice } from '@/lib/i18n/t';
import type { HomeRelationship } from '@/lib/api/patient/home';
import { TherapistContact } from '../therapist/CareDetails';

export function HomeTherapistCard({
  relationship,
  busy,
  onApprove,
  onDecline,
}: {
  relationship: HomeRelationship;
  busy: boolean;
  onApprove: () => void;
  onDecline: () => void;
}) {
  const { locale } = useLocale();
  const { therapist, status, isActive, caseCount, countdownValue, countdownUnit, expired, latest } = relationship;
  const therapistName = therapist.name ?? t('patient.home_page.your_therapist');
  const pending = status === 'pending' && !expired;

  return (
    <article className={careCardClass} data-pt="therapist-card">
      <header className={therapistCardHeaderClass}>
        <span className="grid place-items-center shrink-0 size-[46px] rounded-2xl bg-(--care-mint) text-(--care-good)">
          <StethoscopeIcon aria-hidden="true" />
        </span>
        <div className="flex-[1_1_6.25rem]">
          <h3 className={therapistCardTitleClass} data-pt="therapist-name">
            <bdi>{therapistName}</bdi>
          </h3>
          <p className="text-(--care-secondary) text-[0.9rem]" data-pt="therapist-type">
            <bdi>{therapist.type ?? t('patient.home_page.therapist')}</bdi>
          </p>
        </div>
        <span className={careBadgeClass} data-state={isActive ? 'active' : 'inactive'} data-pt={isActive ? 'badge-active' : 'badge-inactive'}>
          {isActive ? t('patient.home_page.active') : t('patient.home_page.inactive')}
        </span>
      </header>

      {status === 'approved' ? (
        <>
          <div className={therapistFactsClass + ' border-t border-(--care-line) pt-3'}>
            <span data-pt="case-count">
              <FolderOpenIcon aria-hidden="true" />
              {caseCount === 0 ? t('patient.home_page.no_cases_yet') : tChoice('patient.home_page.cases_on_record', caseCount)}
            </span>
            <span className="text-(--care-good)" data-pt="tag">
              <ShieldCheckIcon aria-hidden="true" />
              {t('patient.home_page.access_approved')}
            </span>
          </div>
          {caseCount === 0 ? (
            <div role="status" data-pt="empty-state">
              <strong>{t('patient.home_page.no_records_yet')}</strong>
              <p className="text-(--care-secondary) text-[0.9rem]">{t('patient.home_page.cases_and_shared_reports_will_appear_here')}</p>
            </div>
          ) : (
            <div className="mt-auto">
              <Link
                to={`/patient-dashboard/therapist/${encodeURIComponent(relationship.encryptedId)}`}
                className={isActive ? 'pt-action' : 'pt-action pt-secondary'}
                data-pt={isActive ? 'btn-primary' : undefined}
                aria-label={
                  isActive
                    ? t('patient.home_page.view_treatment_cases_with_name', { name: therapistName })
                    : t('patient.home_page.view_past_record_for_name', { name: therapistName })
                }
              >
                {isActive ? t('patient.home_page.view_treatment') : t('patient.home_page.view_past_record')}
                <ArrowRightIcon aria-hidden="true" className="rtl:rotate-180" />
              </Link>
              {latest && (
                <Link
                  className="pt-action pt-secondary"
                  to={`/patient-dashboard/case/${encodeURIComponent(latest.caseId)}`}
                  state={{ session: latest.sessionId }}
                >
                  <DumbbellIcon aria-hidden="true" />
                  <span>
                    {t('patient.mobile.latest')} · {formatDay(latest.date, locale)}
                  </span>
                </Link>
              )}
            </div>
          )}
        </>
      ) : pending ? (
        <>
          <div className="p-3 rounded-xl bg-pt-home-amber-bg text-pt-home-amber-text text-[0.9rem]">
            <strong className="flex items-center gap-2 [&_svg]:size-[18px]" data-pt="tag">
              <ClockIcon aria-hidden="true" />
              {t('patient.home_page.pending_approval')}
            </strong>
            {countdownValue != null && countdownUnit && (
              <span data-pt="tag">{tChoice(`patient.home_page.countdown_${countdownUnit}s`, countdownValue)}</span>
            )}
          </div>
          <p>
            {relationship.patientName && (
              <strong>
                <bdi>{relationship.patientName}</bdi> ·{' '}
              </strong>
            )}
            {t('patient.mobile.explain')}
          </p>
          <div className="mt-auto grid grid-cols-[repeat(auto-fit,minmax(min(100%,7rem),1fr))] gap-3 [&_.pt-action]:mt-0!">
            <button type="button" className="pt-action pt-danger" disabled={busy} onClick={onDecline}>
              {t('patient.home_page.decline')}
            </button>
            <button type="button" className="pt-action" data-pt="btn-primary" disabled={busy} onClick={onApprove}>
              {t('patient.home_page.approve')}
            </button>
          </div>
        </>
      ) : (
        <>
          <p data-pt="tag">
            {status === 'declined'
              ? t('patient.home_page.access_declined')
              : status === 'pending'
                ? t('patient.home_page.pending_approval')
                : t('patient.home_page.waiting_for_therapist')}
          </p>
          <button type="button" className="pt-action pt-secondary" disabled>
            {status === 'pending'
              ? t('patient.home_page.expired')
              : status === 'not_applicable'
                ? t('patient.home_page.awaiting_access')
                : t('patient.home_page.unavailable')}
          </button>
        </>
      )}
      <TherapistContact therapist={therapist} />
    </article>
  );
}
