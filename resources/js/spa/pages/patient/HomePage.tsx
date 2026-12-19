import {
  carePageClass,
  careGridClass,
  careTitleClass,
  careStatsClass,
  careStatClass,
  careStatValueClass,
  careEmptyClass,
  careEmptyIconClass,
  careEmptyTitleClass,
  careEmptyDescriptionClass,
} from '@/components/patient/classes';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { formatDay } from '@/lib/dates/format';
import { formatNumber } from '@/lib/format';
import { useState } from 'react';
import { Link } from 'react-router-dom';
import { CalendarPlusIcon, ChevronRightIcon, DumbbellIcon, MapPinIcon, StethoscopeIcon, CalendarDaysIcon } from '@/components/common/icons';
import { PersonPicker, usePeople, usePerson } from '@/components/patient/PersonPicker';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { useMyBookings } from '@/lib/api/patient/booking';
import type { HomeRelationship } from '@/lib/api/patient/home';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { useApproveReportsAccess, useDeclineReportsAccess, useDismissCareTeamNotice, usePatientHome } from '../../lib/api/patient/home';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t, tChoice } from '@/lib/i18n/t';
import { DocumentTextIcon, GuardianUserIcon, UserGroupIcon } from './components/HomeIcons';
import { HomeTherapistCard } from '@/components/patient/components/HomeTherapistCard';
import {
  homeAmberBadgeClass,
  homeGuardianBannerClass,
  homeNoticeBodyClass,
  homeNoticeClass,
  homeNoticeDismissClass,
  homeNoticeMessageClass,
  homeNoticeTitleClass,
  homeNoticesClass,
  homeTopClass,
} from '@/components/patient/homeClasses';

function needsApproval(relationship: HomeRelationship) {
  return relationship.status === 'pending' && !relationship.expired;
}

function useCareScope() {
  const homeQuery = usePatientHome();
  const source = homeQuery.data;
  const scope = usePeople(source?.people);
  const { choose } = usePerson();
  const { person } = scope;
  const home = source && {
    ...source,
    guardian: person ? null : source.guardian,
    relationships: source.relationships.filter((row) => !person || row.personKey === person.key),
    notices: source.notices.filter((row) => !person || row.personKey === person.key),
  };

  return { homeQuery, home, scope, choose };
}

function CareLoading({ query }: { query: ReturnType<typeof usePatientHome> }) {
  return query.isError ? <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} /> : <PageSkeleton variant="detail" />;
}

export function HomePage() {
  const { locale } = useLocale();
  const title = t('patient.shell.nav_home');
  usePageMeta({ title });
  const { homeQuery, home, scope, choose } = useCareScope();
  const { person } = scope;
  const bookings = useMyBookings(!!home?.bookingEnabled);
  const dismiss = useDismissCareTeamNotice();
  if (!home) return <CareLoading query={homeQuery} />;
  const pending = home.relationships.some(needsApproval);
  const next =
    home.bookingEnabled &&
    person &&
    bookings.data
      ?.filter((row) => row.state === 'confirmed' && row.personKey === person.key && (row.start ?? 0) * 1000 > Date.now())
      .sort((a, b) => a.start! - b.start!)[0];
  const latest = home.relationships.filter((row) => row.latest).sort((a, b) => b.latest!.date.localeCompare(a.latest!.date))[0];
  const checking = home.bookingEnabled && bookings.isPending;
  return (
    <div className="pt-stack pt-home">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <h1>{title}</h1>
        <PersonPicker {...scope} onPick={choose} />
      </header>
      {checking && <PageSkeleton variant="detail" />}
      {next && (
        <section className="pt-hero">
          <div className="pt-status">
            <span>{t('patient.mobile.next')}</span>
            <strong>{next.statusText}</strong>
          </div>
          <h2>{next.when}</h2>
          <p>
            <StethoscopeIcon aria-hidden="true" />
            {next.therapistName}
          </p>
          <p>
            <MapPinIcon aria-hidden="true" />
            {[next.location, next.zoneLabel ?? next.zone].filter(Boolean).join(' · ')}
          </p>
          <Link to="/patient-dashboard/visits" className="pt-action">
            <CalendarDaysIcon aria-hidden="true" />
            {t('patient.mobile.manage')}
          </Link>
        </section>
      )}
      {!checking && !next && home.canBook && (
        <section className="pt-hero">
          <CalendarDaysIcon aria-hidden="true" />
          <h2>{t('patient.mobile.book')}</h2>
          <p>{t('patient.mobile.start')}</p>
          <Link className="pt-action" to="/patient-dashboard/online-booking" data-book-appointment-link>
            <CalendarPlusIcon aria-hidden="true" />
            {t('patient.home_page.book_an_appointment')}
          </Link>
        </section>
      )}

      {!checking && !next && home.bookingEnabled && !home.canBook && (
        <Link className="pt-shortcut" to="/patient-dashboard/visits">
          <span className="pt-glyph">
            <CalendarDaysIcon aria-hidden="true" />
          </span>
          <strong>{t('patient.mobile.see_visits')}</strong>
          <ChevronRightIcon className="rtl:rotate-180" aria-hidden="true" />
        </Link>
      )}
      {next && home.canBook && (
        <Link className="pt-action pt-secondary" to="/patient-dashboard/online-booking" data-book-appointment-link>
          <CalendarPlusIcon aria-hidden="true" />
          {t('patient.mobile.book')}
        </Link>
      )}
      {latest?.latest && (
        <Link
          className="pt-shortcut"
          to={'/patient-dashboard/case/' + encodeURIComponent(latest.latest.caseId)}
          state={{ session: latest.latest.sessionId }}
        >
          <span className="pt-glyph">
            <DumbbellIcon aria-hidden="true" />
          </span>
          <span>
            <strong>{t('patient.mobile.latest')}</strong>
            <small>{[latest.latest.title, latest.therapist.name, formatDay(latest.latest.date, locale)].filter(Boolean).join(' · ')}</small>
          </span>
          <ChevronRightIcon className="rtl:rotate-180" aria-hidden="true" />
        </Link>
      )}

      <Link className="pt-shortcut" to="/patient-dashboard/care">
        <span className="pt-glyph">
          <StethoscopeIcon aria-hidden="true" />
        </span>
        <span>
          <strong>{t('patient.home_page.your_care_team')}</strong>
          <small>{pending ? t('patient.mobile.pending_access') : t('patient.mobile.care_hint')}</small>
        </span>
        <ChevronRightIcon className="rtl:rotate-180" aria-hidden="true" />
      </Link>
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
                    <p className={homeNoticeTitleClass} dir="auto">
                      {notice.title}
                    </p>
                    <p className={homeNoticeMessageClass} dir="auto">
                      {notice.message}
                    </p>
                  </div>
                  <button
                    type="button"
                    className={homeNoticeDismissClass}
                    aria-label={t('patient.home_page.dismiss_notice')}
                    disabled={dismiss.isPending}
                    onClick={() => dismiss.mutate(notice.patientId)}
                  >
                    {t('patient.home_page.got_it')}
                  </button>
                </article>
              ))}
            </div>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

export function CarePage() {
  const title = t('patient.mobile.care');
  usePageMeta({ title });
  const { homeQuery, home, scope, choose } = useCareScope();
  const { person } = scope;
  const [decision, setDecision] = useState<HomeRelationship | null>(null);
  const approve = useApproveReportsAccess();
  const decline = useDeclineReportsAccess();
  if (!home) return <CareLoading query={homeQuery} />;
  const therapists = !person ? home.stats.therapists : new Set(home.relationships.map((file) => file.therapistKey ?? file.encryptedId)).size;
  const active = !person
    ? home.stats.active
    : new Set(home.relationships.filter((file) => file.isActive).map((file) => file.therapistKey ?? file.encryptedId)).size;

  return (
    <>
      <div className={carePageClass + ' max-w-[52rem]!'}>
        <header className="flex flex-wrap items-center justify-between gap-3">
          <h1>{title}</h1>
          <PersonPicker {...scope} onPick={choose} />
        </header>
        {home.relationships.length > 0 ? (
          <section className="grid gap-4">
            <header className="pt-hero @container">
              <h2 className={careTitleClass} data-pt="section-label">
                <UserGroupIcon />
                {t('patient.home_page.your_care_team')}
              </h2>
              <div className={careStatsClass} role="group" aria-label={t('patient.home_page.care_team_summary')} data-pt="stats">
                <Stat
                  value={therapists}
                  label={tChoice('patient.home_page.stat_therapists', therapists)}
                  aria={tChoice('patient.home_page.connected_therapists_aria', therapists)}
                />
                <Stat value={active} label={t('patient.home_page.with_active_care')} aria={tChoice('patient.home_page.active_therapists_aria', active)} />
                {!person && (
                  <Stat
                    value={home.stats.files}
                    label={t('patient.home_page.files')}
                    aria={tChoice('patient.home_page.total_files_aria', home.stats.files)}
                  />
                )}
              </div>
            </header>
            <div className={careGridClass}>
              {[...home.relationships]
                .sort((a, b) => Number(needsApproval(b)) - Number(needsApproval(a)))
                .map((relationship) => (
                  <HomeTherapistCard
                    key={relationship.encryptedId}
                    relationship={relationship}
                    busy={approve.isPending || decline.isPending}
                    onApprove={() => approve.mutate(relationship.encryptedId)}
                    onDecline={() => setDecision(relationship)}
                  />
                ))}
            </div>
          </section>
        ) : (
          <section className="flex flex-col gap-[0.875rem]">
            <div role="status" className={careEmptyClass} data-pt="empty-state">
              <div className={careEmptyIconClass} aria-hidden="true">
                <DocumentTextIcon className="block w-8 h-8" />
              </div>
              <h2 className={careEmptyTitleClass}>{t('patient.home_page.no_reports_yet')}</h2>
              <p className={careEmptyDescriptionClass}>{t('patient.home_page.your_therapist_hasn_t_shared_any_reports')}</p>
              <div className="flex flex-wrap items-center justify-center gap-2 mt-5">
                <span className={homeAmberBadgeClass}>
                  <span className="w-[6px] h-[6px] rounded-[50%] bg-pt-home-amber-dot shrink-0 inline-block" />
                  {t('patient.home_page.waiting_for_therapist')}
                </span>
              </div>
            </div>
          </section>
        )}
      </div>
      <ConfirmModal
        open={!!decision}
        title={t('patient.mobile.decline')}
        variant="danger"
        cancelLabel={t('patient.mobile.stay')}
        confirmLabel={t('patient.home_page.decline')}
        busy={decline.isPending}
        locked={decline.isPending}
        onClose={() => setDecision(null)}
        onConfirm={() => {
          if (decision) decline.mutate(decision.encryptedId, { onSuccess: () => setDecision(null) });
        }}
      >
        <strong>{[decision?.patientName, decision?.therapist.name].filter(Boolean).join(' · ')}</strong>
        <p>{t('patient.mobile.hidden')}</p>
      </ConfirmModal>
    </>
  );
}

function Stat({ value, label, aria }: { value: number; label: string; aria: string }) {
  return (
    <div className={careStatClass} role="img" aria-label={aria}>
      <strong className={careStatValueClass} aria-hidden="true" data-pt="stat-value">
        {formatNumber(value)}
      </strong>
      <span aria-hidden="true" data-pt="stat-label">
        {label}
      </span>
    </div>
  );
}
