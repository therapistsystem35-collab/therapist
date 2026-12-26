import { therapistContactClass, therapistContactLinkClass } from '@/components/patient/therapist/classes';
import { careBadgeClass, careSummaryClass } from '@/components/patient/classes';
import { ChevronDownIcon, MailIcon, PhoneIcon, UserIcon } from '@/components/common/icons';
import type { PatientCaseStatus } from '@/lib/api/patient/cases';
import type { TherapistDetail } from '@/lib/api/patient/home';
import { t } from '@/lib/i18n/t';

export function CaseStatus({ status }: { status: PatientCaseStatus }) {
  return (
    <span className={careBadgeClass} data-state={status === 'on_hold' ? 'paused' : status} data-pt="status-badge">
      {status === 'on_hold'
        ? t('patient.mobile.paused')
        : status === 'active'
          ? t('patient.case_detail_page.active')
          : t('patient.case_detail_page.closed')}
    </span>
  );
}

export function CareOwner({ name }: { name?: string }) {
  if (!name) return null;
  return (
    <p>
      <UserIcon aria-hidden="true" />
      <span>
        {t('patient.mobile.who')} <bdi>{name}</bdi>
      </span>
    </p>
  );
}

export function TherapistContact({ therapist }: { therapist: TherapistDetail['therapist'] }) {
  const { phone, phoneDisplay, email } = therapist;
  if (!phone && !email) return null;

  return (
    <details className={therapistContactClass}>
      <summary className={careSummaryClass} data-pt="contact-summary">
        <PhoneIcon aria-hidden="true" />
        {t('patient.therapist_detail_page.contact_therapist')}
        <ChevronDownIcon aria-hidden="true" />
      </summary>
      {phone && (
        <a
          className={therapistContactLinkClass}
          href={`tel:${phone}`}
          aria-label={t('patient.therapist_detail_page.call_value', { value: phoneDisplay || phone })}
        >
          <PhoneIcon aria-hidden="true" />
          <bdi dir="ltr">{phoneDisplay || phone}</bdi>
        </a>
      )}
      {email && (
        <a className={therapistContactLinkClass} href={`mailto:${email}`} aria-label={t('patient.therapist_detail_page.email_value', { value: email })}>
          <MailIcon aria-hidden="true" />
          <bdi dir="ltr">{email}</bdi>
        </a>
      )}
    </details>
  );
}
