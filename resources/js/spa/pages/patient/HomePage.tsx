import { formatNumber } from '@/lib/format';
import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import {
  useApproveReportsAccess,
  useDeclineReportsAccess,
  useDismissCareTeamNotice,
  usePatientHome,
} from '../../lib/api/patient/home';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t, tChoice } from '@/lib/i18n/t';
import { PatientPageHeader } from '@/components/patient/PatientPageHeader';
import { DocumentTextIcon, GuardianUserIcon, UserGroupIcon } from './components/HomeIcons';
import { HomeTherapistCard } from './components/HomeTherapistCard';
import {
  homeAmberBadgeClass,
  homeButtonClass,
  homeEmptyClass,
  homeEmptyDescriptionClass,
  homeEmptyIconWrapClass,
  homeEmptyTitleClass,
  homeGuardianBannerClass,
  homeNoticeBodyClass,
  homeNoticeClass,
  homeNoticeDismissClass,
  homeNoticeMessageClass,
  homeNoticeTitleClass,
  homeNoticesClass,
  homePageClass,
  homeSectionLabelClass,
  homeStatClass,
  homeStatLabelClass,
  homeStatValueClass,
  homeStatsClass,
  homeTherapistGridClass,
  homeTopClass,
} from '@/components/patient/homeClasses';

/**
 * Patient home ("Your treatment"). Markup follows the production Filament page (utilities in components/homeClasses.ts);
 * every string comes from patient.home_page.
 */

function PageHeading({ bookable, onBook }: { bookable: boolean; onBook: () => void }) {
  return (
    <PatientPageHeader
      title={t('patient.home_page.your_treatment')}
      subtitle={t('patient.home_page.follow_your_care_review_your_sessions_and_find')}
      subtitleClassName="dark:text-pt-text-muted!"
      actions={bookable ? (
        <button type="button" className={homeButtonClass('primary')} data-pt="btn-book" data-book-appointment-link onClick={onBook}>
          {t('patient.home_page.book_an_appointment')}
        </button>
      ) : null}
    />
  );
}

export function HomePage() {
  usePageMeta({ title: t('patient.home_page.home') });
  const navigate = useNavigate();
  const homeQuery = usePatientHome();
  const home = homeQuery.data;
  const [pendingAction, setPendingAction] = useState<string | null>(null);

  const approve = useApproveReportsAccess();
  const decline = useDeclineReportsAccess();
  const dismiss = useDismissCareTeamNotice();
  const settled = { onSettled: () => setPendingAction(null) };

  const run = (key: string, action: () => void) => {
    setPendingAction(key);
    action();
  };

  if (homeQuery.isError && home === undefined) {
    return (
      <div className={homePageClass}>
        <PageHeading bookable={false} onBook={() => undefined} />
        <ErrorState onRetry={() => void homeQuery.refetch()} retrying={homeQuery.isFetching} />
      </div>
    );
  }

  return (
    <>
      {home?.guardian || (home && home.notices.length > 0) ? (
        <div className={homeTopClass}>
          {home.guardian ? (
            <div className={homeGuardianBannerClass} data-pt="guardian-banner">
              <GuardianUserIcon />
              {t('patient.home_page.viewing_name_s_account', { name: home.guardian.firstName })}
            </div>
          ) : null}

          {home.notices.length > 0 ? (
            <div className={homeNoticesClass} role="status" aria-live="polite" aria-label={t('patient.home_page.care_team_notices')}>
              {home.notices.map((notice) => (
                <article className={homeNoticeClass} data-pt="notice" key={notice.patientId}>
                  <div className={homeNoticeBodyClass}>
                    <p className={homeNoticeTitleClass} dir="auto">{notice.title}</p>
                    <p className={homeNoticeMessageClass} dir="auto">{notice.message}</p>
                  </div>
                  <button
                    type="button"
                    className={homeNoticeDismissClass}
                    aria-label={t('patient.home_page.dismiss_notice')}
                    disabled={pendingAction === `dismiss:${notice.patientId}`}
                    onClick={() => run(`dismiss:${notice.patientId}`, () => dismiss.mutate(notice.patientId, settled))}
                  >
                    {t('patient.home_page.got_it')}
                  </button>
                </article>
              ))}
            </div>
          ) : null}
        </div>
      ) : null}

      <div className={homePageClass}>
        <PageHeading bookable={home?.canBook === true} onBook={() => navigate('/patient-dashboard/book-appointment')} />

        {homeQuery.isPending ? <PageSkeleton variant="detail" /> : null}

        {home ? (
          <div className={homeStatsClass} role="group" aria-label={t('patient.home_page.care_team_summary')} data-pt="stats">
            <Stat
              value={home.stats.therapists}
              label={tChoice('patient.home_page.stat_therapists', home.stats.therapists)}
              aria={tChoice('patient.home_page.connected_therapists_aria', home.stats.therapists)}
            />
            <Stat
              value={home.stats.active}
              label={t('patient.home_page.with_active_care')}
              aria={tChoice('patient.home_page.active_therapists_aria', home.stats.active)}
            />
            <Stat
              value={home.stats.files}
              label={t('patient.home_page.files')}
              aria={tChoice('patient.home_page.total_files_aria', home.stats.files)}
            />
          </div>
        ) : null}

        {home && home.relationships.length > 0 ? (
          <section className="flex flex-col gap-[0.875rem]">
            <p className={homeSectionLabelClass} data-pt="section-label">
              <UserGroupIcon />
              {t('patient.home_page.your_care_team')}
            </p>
            <div className={homeTherapistGridClass}>
              {home.relationships.map((relationship) => (
                <HomeTherapistCard
                  key={relationship.encryptedId}
                  relationship={relationship}
                  busy={pendingAction === `approve:${relationship.encryptedId}` || pendingAction === `decline:${relationship.encryptedId}`}
                  onApprove={() => run(`approve:${relationship.encryptedId}`, () => approve.mutate(relationship.encryptedId, settled))}
                  onDecline={() => run(`decline:${relationship.encryptedId}`, () => decline.mutate(relationship.encryptedId, settled))}
                />
              ))}
            </div>
          </section>
        ) : null}

        {home && home.relationships.length === 0 ? (
          <section className="flex flex-col gap-[0.875rem]">
            <div role="status" className={homeEmptyClass} data-pt="empty-state">
              <div className={homeEmptyIconWrapClass} aria-hidden="true">
                <DocumentTextIcon className="block w-8 h-8" />
              </div>
              <h3 className={homeEmptyTitleClass}>{t('patient.home_page.no_reports_yet')}</h3>
              <p className={homeEmptyDescriptionClass}>{t('patient.home_page.your_therapist_hasn_t_shared_any_reports')}</p>
              <div className="flex flex-wrap items-center justify-center gap-2 mt-5">
                <span className={homeAmberBadgeClass}>
                  <span className="w-[6px] h-[6px] rounded-[50%] bg-pt-home-amber-dot shrink-0 inline-block" />
                  {t('patient.home_page.waiting_for_therapist')}
                </span>
              </div>
            </div>
          </section>
        ) : null}
      </div>
    </>
  );
}

function Stat({ value, label, aria }: { value: number; label: string; aria: string }) {
  return (
    <div className={homeStatClass} role="img" aria-label={aria}>
      <p className={homeStatValueClass} aria-hidden="true" data-pt="stat-value">{formatNumber(value)}</p>
      <p className={homeStatLabelClass} aria-hidden="true" data-pt="stat-label">{label}</p>
    </div>
  );
}
