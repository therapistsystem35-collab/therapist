import { Link } from 'react-router-dom';
import { BookingCodeValue } from '@/components/common/BookingCodeValue';
import { patientContactSummaryClass } from '@/components/patient/classes';
import { t, tChoice } from '@/lib/i18n/t';
import type { HomeRelationship } from '@/lib/api/patient/home';
import { FolderOutlineIcon, MailContactIcon, PhoneContactIcon } from '@/pages/patient/components/HomeIcons';
import {
  homeActiveBadgeClass,
  homeCardActionsClass,
  homeCardButtonClass,
  homeCardClass,
  homeCardNameClass,
  homeCardPanelClass,
  homeCardTypeClass,
  homeCaseCountClass,
  homeCompactEmptyClass,
  homeCompactEmptyDescriptionClass,
  homeCompactEmptyTitleClass,
  homeContactItemClass,
  homeContactLinkClass,
  homeContactListClass,
  homeInactiveBadgeClass,
  homeTagClass,
} from '@/components/patient/homeClasses';

/**
 * One care-team card on the patient home: the therapist, their status, contact details, the access tags and what the patient
 * can do next. Every face is a utility string from homeClasses.ts.
 */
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
  const { therapist, status, isActive, caseCount, countdownValue, countdownUnit, expired, bookingCode, bookingFor } = relationship;
  const therapistName = therapist.name ?? t('patient.home_page.your_therapist');
  const recordUrl = `/patient-dashboard/therapist/${encodeURIComponent(relationship.encryptedId)}`;

  return (
    <article className={homeCardClass(status === 'not_applicable' ? 'waiting' : status)} data-pt="therapist-card">
      <div className={homeCardPanelClass}>
        <div className="flex flex-col">
          <div className="flex items-center flex-wrap gap-2">
            <h3 className={homeCardNameClass} dir="auto" data-pt="therapist-name">{therapistName}</h3>
            {isActive ? (
              <span className={homeActiveBadgeClass} data-pt="badge-active">{t('patient.home_page.active')}</span>
            ) : (
              <span className={homeInactiveBadgeClass} data-pt="badge-inactive">{t('patient.home_page.inactive')}</span>
            )}
          </div>
          <p className={homeCardTypeClass} dir="auto" data-pt="therapist-type">{therapist.type ?? t('patient.home_page.therapist')}</p>

          <details className="mt-2 text-pt-text-secondary min-w-0">
            <summary className={patientContactSummaryClass} data-pt="contact-summary">{t('patient.home_page.contact_therapist')}</summary>
            <ul className={homeContactListClass}>
              {therapist.phone ? (
                <li className={homeContactItemClass}>
                  <a href={`tel:${therapist.phone}`} className={homeContactLinkClass}>
                    <PhoneContactIcon />
                    <bdi dir="ltr">{therapist.phoneDisplay || therapist.phone}</bdi>
                  </a>
                </li>
              ) : null}
              {therapist.email ? (
                <li className={homeContactItemClass}>
                  <a href={`mailto:${therapist.email}`} className={homeContactLinkClass}>
                    <MailContactIcon />
                    <bdi dir="ltr">{therapist.email}</bdi>
                  </a>
                </li>
              ) : null}
            </ul>
          </details>

          <div className="flex flex-wrap gap-[6px] mt-2">
            {status === 'approved' ? <span className={homeTagClass('sky')} data-pt="tag">{t('patient.home_page.access_approved')}</span> : null}
            {status === 'pending' ? <span className={homeTagClass('amber')} data-pt="tag">{t('patient.home_page.pending_approval')}</span> : null}
            {status === 'pending' && countdownValue !== null && countdownUnit !== null ? (
              <span className={homeTagClass(expired ? 'expired' : 'countdown')} data-pt="tag">
                {expired ? t('patient.home_page.expired') : tChoice(`patient.home_page.countdown_${countdownUnit}s`, countdownValue)}
              </span>
            ) : null}
            {status === 'not_applicable' ? <span className={homeTagClass('amber')} data-pt="tag">{t('patient.home_page.waiting_for_therapist')}</span> : null}
            {status === 'declined' ? <span className={homeTagClass('muted')} data-pt="tag">{t('patient.home_page.access_declined')}</span> : null}
          </div>

          {bookingCode ? (
            <div className="mt-3 flex flex-col gap-0.5 text-pt-text-secondary" data-pt="booking-code">
              <span className="text-xs font-semibold">
                {bookingFor ? t('patient.home_page.booking_code_for', { name: bookingFor }) : t('patient.home_page.booking_code')}
              </span>
              <span className="text-pt-text">
                <BookingCodeValue
                  code={bookingCode}
                  copyLabel={t('patient.home_page.copy_booking_code')}
                  copiedLabel={t('patient.home_page.booking_code_copied')}
                />
              </span>
              <span className="text-xs">{t('patient.home_page.booking_code_hint')}</span>
            </div>
          ) : null}
        </div>

        {status === 'approved' ? (
          <>
            <div className={homeCaseCountClass} data-pt="case-count">
              <FolderOutlineIcon />
              {caseCount === 0 ? t('patient.home_page.no_cases_yet') : tChoice('patient.home_page.cases_on_record', caseCount)}
            </div>

            <div className={homeCardActionsClass}>
              {caseCount === 0 ? (
                <div role="status" className={homeCompactEmptyClass} data-pt="empty-state">
                  <h3 className={homeCompactEmptyTitleClass}>{t('patient.home_page.no_records_yet')}</h3>
                  <p className={homeCompactEmptyDescriptionClass}>{t('patient.home_page.cases_and_shared_reports_will_appear_here')}</p>
                </div>
              ) : isActive ? (
                <Link
                  to={recordUrl}
                  className={homeCardButtonClass('primary')}
                  data-pt="btn-primary"
                  aria-label={t('patient.home_page.view_treatment_cases_with_name', { name: therapistName })}
                >
                  {t('patient.home_page.view_treatment')}
                </Link>
              ) : (
                <Link
                  to={recordUrl}
                  className={homeCardButtonClass('cancel')}
                  aria-label={t('patient.home_page.view_past_record_for_name', { name: therapistName })}
                >
                  {t('patient.home_page.view_past_record')}
                </Link>
              )}
            </div>
          </>
        ) : (
          <div className={homeCardActionsClass}>
            {status === 'pending' && !expired ? (
              <>
                <button type="button" className={homeCardButtonClass('ghost')} disabled={busy} onClick={onDecline}>{t('patient.home_page.decline')}</button>
                <button type="button" className={homeCardButtonClass('primary')} data-pt="btn-primary" disabled={busy} onClick={onApprove}>{t('patient.home_page.approve')}</button>
              </>
            ) : status === 'pending' ? (
              <button type="button" className={homeCardButtonClass('ghost')} disabled>{t('patient.home_page.expired')}</button>
            ) : status === 'not_applicable' ? (
              <button type="button" className={homeCardButtonClass('ghost')} disabled>{t('patient.home_page.awaiting_access')}</button>
            ) : (
              <button type="button" className={homeCardButtonClass('ghost')} disabled>{t('patient.home_page.unavailable')}</button>
            )}
          </div>
        )}
      </div>
    </article>
  );
}
