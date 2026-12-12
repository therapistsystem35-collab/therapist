import { Fragment } from 'react';
import { Link } from 'react-router-dom';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { formatNumber } from '@/lib/format';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { TherapistDetail } from '@/lib/api/patient/home';
import { cn } from '@/lib/cn';
import { PatientPageBreadcrumb } from '../PatientPageBreadcrumb';
import { PatientPageHeader } from '../PatientPageHeader';
import { patientBackLinkClass, patientContactSummaryClass, patientStatusBadge } from '../classes';
import {
  contactDetailsClass,
  emptyClass,
  emptyDescriptionClass,
  emptyIconWrapClass,
  emptyTitleClass,
  folderIconClass,
  groupCountClass,
  groupHeadingClass,
  sectionLabelClass,
  therapistPageClass,
} from './classes';
import { TherapistCaseCard } from './TherapistCaseCard';

/**
 * The patient therapist detail at the look of the Filament Patient page (utilities in ./classes.ts).
 * Any case that is not active reads as closed, as production does.
 */

/** Left-to-right run (phone, email) inside Arabic text. */
const isolate = (value: string) => `\u2066${value}\u2069`;

type Props = { detail: TherapistDetail | undefined; failed: boolean; pending: boolean; retrying: boolean; onRetry: () => void };

export function TherapistDetailView({ detail, failed, pending, retrying, onRetry }: Props) {
  const { locale } = useLocale();

  // The API prints "Oct 1, 2026"; production printed these two dates as `M d, Y` ("Oct 01, 2026").
  const day = (label: string | null) => (label === null ? '—' : formatServerDay(locale === 'ar' ? label : label.replace(/^([A-Za-z]{3}) (\d),/, '$1 0$2,'), locale));

  const groups = [
    { key: 'open', label: t('patient.therapist_detail_page.active_treatment') },
    { key: 'closed', label: t('patient.therapist_detail_page.past_treatment') },
  ] as const;

  return (
    <div className={therapistPageClass}>
      <Link className={patientBackLinkClass} data-pt="back-link" to="/patient-dashboard">
        {t('patient.therapist_detail_page.back_to_your_treatment')}
      </Link>
      {detail ? (
        <PatientPageBreadcrumb
          labelKey="patient.therapist_detail_page.breadcrumb"
          items={[
            { url: '/patient-dashboard', label: t('patient.therapist_detail_page.home') },
            { url: null, label: detail.pageTitle ?? t('patient.therapist_detail_page.therapist') },
          ]}
        />
      ) : null}

      {failed && detail === undefined ? <ErrorState onRetry={onRetry} retrying={retrying} /> : null}
      {pending ? <PageSkeleton variant="detail" /> : null}

      {detail ? (
        <>
          <PatientPageHeader
            title={detail.therapist.name ?? t('patient.therapist_detail_page.your_therapist')}
            subtitle={detail.therapist.type ?? t('patient.therapist_detail_page.therapist')}
            titlePt="header-title"
            subtitlePt="header-subtitle"
            autoDir
            titleClassName="dark:text-white"
            subtitleClassName="dark:text-pt-text-muted"
            meta={(
              <>
                <span className={patientStatusBadge({ tone: detail.isActive ? 'success' : 'muted' })} data-pt="badge">
                  {detail.isActive ? t('patient.therapist_detail_page.active') : t('patient.therapist_detail_page.inactive')}
                </span>
                <span className={patientStatusBadge({ tone: 'muted' })} data-pt="badge">
                  {t('patient.therapist_detail_page.access_approved')}
                </span>
              </>
            )}
          />

          <details className={contactDetailsClass} data-pt="contact-summary">
            <summary className={patientContactSummaryClass}>{t('patient.therapist_detail_page.contact_therapist')}</summary>
            <div className="flex flex-col">
              {detail.therapist.phone ? (
                <a className="contact-link inline-flex items-center gap-1.5 min-h-12 text-inherit no-underline [overflow-wrap:anywhere] touch-manipulation dark:text-(--white)" href={`tel:${detail.therapist.phone}`}>
                  {t('patient.therapist_detail_page.call_value', { value: isolate(detail.therapist.phoneDisplay ?? detail.therapist.phone) })}
                </a>
              ) : null}
              {detail.therapist.email ? (
                <a className="contact-link inline-flex items-center gap-1.5 min-h-12 text-inherit no-underline [overflow-wrap:anywhere] touch-manipulation dark:text-(--white)" href={`mailto:${detail.therapist.email}`}>
                  {t('patient.therapist_detail_page.email_value', { value: isolate(detail.therapist.email) })}
                </a>
              ) : null}
            </div>
          </details>

          <section>
            <p className={sectionLabelClass} data-pt="section-label">
              <span className={cn(folderIconClass, 'w-[14px] h-[14px] text-pt-text-muted')} aria-hidden="true" />
              {t('patient.therapist_detail_page.treatment_cases')}
            </p>

            {detail.cases.length === 0 ? (
              <div className={emptyClass} role="status" data-pt="empty-state">
                <div className={emptyIconWrapClass} aria-hidden="true">
                  <span className={cn(folderIconClass, 'w-8 h-8')} />
                </div>
                <h3 className={emptyTitleClass}>{t('patient.therapist_detail_page.no_cases_yet')}</h3>
                <p className={emptyDescriptionClass}>{t('patient.therapist_detail_page.cases_opened_by_your_therapist_will_appear')}</p>
              </div>
            ) : (
              groups.map((group) => {
                const cards = detail.cases.filter((item) => (item.status === 'active') === (group.key === 'open'));
                if (cards.length === 0) {
                  return null;
                }
                return (
                  <Fragment key={group.key}>
                    <h2 className={groupHeadingClass} data-pt="group-heading">
                      {group.label} <span className={groupCountClass}>{formatNumber(cards.length)}</span>
                    </h2>
                    <div className="flex flex-wrap gap-3">
                      {cards.map((item) => (
                        <TherapistCaseCard key={item.encryptedId} item={item} day={day} />
                      ))}
                    </div>
                  </Fragment>
                );
              })
            )}
          </section>
        </>
      ) : null}
    </div>
  );
}
