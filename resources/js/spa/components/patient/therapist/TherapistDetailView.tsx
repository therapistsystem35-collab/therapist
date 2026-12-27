import {
  patientBackLinkClass,
  carePageClass,
  careGridClass,
  careTitleClass,
  careHeroTitleClass,
  careBadgeClass,
  careEmptyClass,
  careEmptyIconClass,
  careEmptyTitleClass,
  careEmptyDescriptionClass,
} from '@/components/patient/classes';
import { FolderOpenIcon, ShieldCheckIcon, StethoscopeIcon } from '@/components/common/icons';
import { Link } from 'react-router-dom';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { formatNumber } from '@/lib/format';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { TherapistDetail } from '@/lib/api/patient/home';
import { PatientPageBreadcrumb } from '../PatientPageBreadcrumb';
import { CareOwner, TherapistContact } from './CareDetails';
import { TherapistCaseCard } from './TherapistCaseCard';

type Props = { detail: TherapistDetail | undefined; failed: boolean; pending: boolean; retrying: boolean; onRetry: () => void };

export function TherapistDetailView({ detail, failed, pending, retrying, onRetry }: Props) {
  const { locale } = useLocale();

  // The API prints "Oct 1, 2026"; production printed these two dates as `M d, Y` ("Oct 01, 2026").
  const day = (label: string | null) =>
    label === null ? '—' : formatServerDay(locale === 'ar' ? label : label.replace(/^([A-Za-z]{3}) (\d),/, '$1 0$2,'), locale);

  const groups = [
    { key: 'open', label: t('patient.therapist_detail_page.active_treatment') },
    { key: 'closed', label: t('patient.therapist_detail_page.past_treatment') },
  ] as const;

  return (
    <div className={carePageClass + ' max-w-[52rem]!'}>
      <Link className={patientBackLinkClass} data-pt="back-link" to="/patient-dashboard/care">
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
          <header className="pt-hero">
            <div className="pt-status">
              <span className="flex items-center gap-2" data-pt="header-subtitle">
                <StethoscopeIcon aria-hidden="true" size={20} />
                <bdi>{detail.therapist.type ?? t('patient.therapist_detail_page.therapist')}</bdi>
              </span>
              <span className={careBadgeClass} data-state={detail.isActive ? 'active' : 'inactive'} data-pt="badge">
                {detail.isActive ? t('patient.therapist_detail_page.active') : t('patient.therapist_detail_page.inactive')}
              </span>
            </div>
            <h1 className={careHeroTitleClass} data-pt="header-title">
              <bdi>{detail.therapist.name ?? t('patient.therapist_detail_page.your_therapist')}</bdi>
            </h1>
            <CareOwner name={detail.patientName ?? undefined} />
            <p data-pt="badge">
              <ShieldCheckIcon aria-hidden="true" />
              {t('patient.therapist_detail_page.access_approved')}
            </p>
            <TherapistContact therapist={detail.therapist} />
          </header>

          <section className="grid gap-4">
            <h2 className={careTitleClass} data-pt="section-label">
              <FolderOpenIcon aria-hidden="true" />
              {t('patient.therapist_detail_page.treatment_cases')}
            </h2>

            {detail.cases.length === 0 ? (
              <div className={careEmptyClass} role="status" data-pt="empty-state">
                <div className={careEmptyIconClass} aria-hidden="true">
                  <FolderOpenIcon size={32} />
                </div>
                <h3 className={careEmptyTitleClass}>{t('patient.therapist_detail_page.no_cases_yet')}</h3>
                <p className={careEmptyDescriptionClass}>{t('patient.therapist_detail_page.cases_opened_by_your_therapist_will_appear')}</p>
              </div>
            ) : (
              groups.map((group) => {
                const cards = detail.cases.filter((item) => (item.status !== 'closed') === (group.key === 'open'));
                if (cards.length === 0) {
                  return null;
                }
                return (
                  <div key={group.key} className="grid gap-2">
                    <h3 className="flex items-center gap-2 text-(--care-secondary) font-bold text-[0.95rem]" data-pt="group-heading">
                      {group.label}{' '}
                      <span className="rounded-full text-(--care-blue) bg-(--care-tint) px-2 py-0.5 text-[0.85rem]">{formatNumber(cards.length)}</span>
                    </h3>
                    <div className={careGridClass}>
                      {cards.map((item) => (
                        <TherapistCaseCard key={item.encryptedId} item={item} day={day} />
                      ))}
                    </div>
                  </div>
                );
              })
            )}
          </section>
        </>
      ) : null}
    </div>
  );
}
