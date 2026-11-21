import { formatNumber } from '@/lib/format';
import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import {
  useApproveReportsAccess,
  useDeclineReportsAccess,
  useDismissCareTeamNotice,
  usePatientHome,
  type HomeRelationship,
} from '../../lib/api/patient/home';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t, tChoice } from '@/lib/i18n/t';
import {
  DocumentTextIcon,
  FolderOutlineIcon,
  GuardianUserIcon,
  MailContactIcon,
  PhoneContactIcon,
  UserGroupIcon,
} from './components/HomeIcons';

/**
 * Patient home ("Your treatment"). Markup and class names follow the production Filament page
 * (styles/patient/home.css holds its resolved CSS); every string comes from patient.home_page.
 */

function PageHeading({ bookable, onBook }: { bookable: boolean; onBook: () => void }) {
  return (
    <header className="admin-page-header">
      <div className="admin-page-header__main">
        <div className="admin-page-header__copy">
          <div className="admin-page-header__title-row">
            <h1 className="admin-page-header__title" data-pt="page-title">{t('patient.home_page.your_treatment')}</h1>
          </div>
          <p className="admin-page-header__subtitle" data-pt="page-subtitle">{t('patient.home_page.follow_your_care_review_your_sessions_and_find')}</p>
        </div>
      </div>
      {bookable ? (
        <div className="admin-page-header__actions">
          <button type="button" className="tm-btn tm-btn--primary" data-pt="btn-book" data-book-appointment-link onClick={onBook}>
            {t('patient.home_page.book_an_appointment')}
          </button>
        </div>
      ) : null}
    </header>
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
      <div className="pt-home">
        <PageHeading bookable={false} onBook={() => undefined} />
        <ErrorState onRetry={() => void homeQuery.refetch()} retrying={homeQuery.isFetching} />
      </div>
    );
  }

  return (
    <>
      {home?.guardian || (home && home.notices.length > 0) ? (
        <div className="pt-home-top">
          {home.guardian ? (
            <div className="pt-guardian-banner" data-pt="guardian-banner">
              <GuardianUserIcon />
              {t('patient.home_page.viewing_name_s_account', { name: home.guardian.firstName })}
            </div>
          ) : null}

          {home.notices.length > 0 ? (
            <div className="pt-care-team-notices" role="status" aria-live="polite" aria-label={t('patient.home_page.care_team_notices')}>
              {home.notices.map((notice) => (
                <article className="pt-care-team-notice" data-pt="notice" key={notice.patientId}>
                  <div className="pt-care-team-notice-body">
                    <p className="pt-care-team-notice-title" dir="auto">{notice.title}</p>
                    <p className="pt-care-team-notice-message" dir="auto">{notice.message}</p>
                  </div>
                  <button
                    type="button"
                    className="pt-care-team-notice-dismiss"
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

      <div className="pt-home">
        <PageHeading bookable={home?.canBook === true} onBook={() => navigate('/patient-dashboard/book-appointment')} />

        {homeQuery.isPending ? <PageSkeleton variant="detail" /> : null}

        {home ? (
          <div className="pt-home-stats" role="group" aria-label={t('patient.home_page.care_team_summary')} data-pt="stats">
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
          <section className="pt-section therapists-section">
            <p className="pt-section-label" data-pt="section-label">
              <UserGroupIcon />
              {t('patient.home_page.your_care_team')}
            </p>
            <div className="pt-therapist-grid">
              {home.relationships.map((relationship) => (
                <TherapistCard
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
          <section className="pt-section">
            <div role="status" className="tl-empty-state tl-empty-state--default" data-pt="empty-state">
              <div className="tl-empty-state__icon-wrap" aria-hidden="true">
                <DocumentTextIcon className="tl-empty-state__icon" />
              </div>
              <h3 className="tl-empty-state__title">{t('patient.home_page.no_reports_yet')}</h3>
              <p className="tl-empty-state__description">{t('patient.home_page.your_therapist_hasn_t_shared_any_reports')}</p>
              <div className="tl-empty-state__actions">
                <span className="pt-badge pt-badge--amber">
                  <span className="pt-badge-dot" />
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
    <div className="pt-home-stat" role="img" aria-label={aria}>
      <p className="pt-home-stat-value" aria-hidden="true" data-pt="stat-value">{formatNumber(value)}</p>
      <p className="pt-home-stat-label" aria-hidden="true" data-pt="stat-label">{label}</p>
    </div>
  );
}

function TherapistCard({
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
  const { therapist, status, isActive, caseCount, countdownValue, countdownUnit, expired } = relationship;
  const therapistName = therapist.name ?? t('patient.home_page.your_therapist');
  const recordUrl = `/patient-dashboard/therapist/${encodeURIComponent(relationship.encryptedId)}`;

  return (
    <article className={`pt-therapist-card pt-therapist-card--${status === 'not_applicable' ? 'waiting' : status}`} data-pt="therapist-card">
      <div className="pt-therapist-card-panel">
        <div className="pt-therapist-card-identity">
          <div className="pt-therapist-card-title-row">
            <h3 className="pt-therapist-card-name" dir="auto" data-pt="therapist-name">{therapistName}</h3>
            {isActive ? (
              <span className="badge-active" data-pt="badge-active">{t('patient.home_page.active')}</span>
            ) : (
              <span className="badge-inactive" data-pt="badge-inactive">{t('patient.home_page.inactive')}</span>
            )}
          </div>
          <p className="pt-therapist-card-type" dir="auto" data-pt="therapist-type">{therapist.type ?? t('patient.home_page.therapist')}</p>

          <details className="pt-contact-details">
            <summary data-pt="contact-summary">{t('patient.home_page.contact_therapist')}</summary>
            <ul className="pt-therapist-card-contact">
              {therapist.phone ? (
                <li>
                  <a href={`tel:${therapist.phone}`} className="contact-link">
                    <PhoneContactIcon />
                    <bdi dir="ltr">{therapist.phoneDisplay || therapist.phone}</bdi>
                  </a>
                </li>
              ) : null}
              {therapist.email ? (
                <li>
                  <a href={`mailto:${therapist.email}`} className="contact-link">
                    <MailContactIcon />
                    <bdi dir="ltr">{therapist.email}</bdi>
                  </a>
                </li>
              ) : null}
            </ul>
          </details>

          <div className="pt-therapist-card-tags">
            {status === 'approved' ? <span className="pt-therapist-tag pt-therapist-tag--sky" data-pt="tag">{t('patient.home_page.access_approved')}</span> : null}
            {status === 'pending' ? <span className="pt-therapist-tag pt-therapist-tag--amber" data-pt="tag">{t('patient.home_page.pending_approval')}</span> : null}
            {status === 'pending' && countdownValue !== null && countdownUnit !== null ? (
              <span className={`pt-therapist-tag pt-therapist-tag--countdown${expired ? ' pt-therapist-tag--expired' : ''}`} data-pt="tag">
                {expired ? t('patient.home_page.expired') : tChoice(`patient.home_page.countdown_${countdownUnit}s`, countdownValue)}
              </span>
            ) : null}
            {status === 'not_applicable' ? <span className="pt-therapist-tag pt-therapist-tag--amber" data-pt="tag">{t('patient.home_page.waiting_for_therapist')}</span> : null}
            {status === 'declined' ? <span className="pt-therapist-tag pt-therapist-tag--muted" data-pt="tag">{t('patient.home_page.access_declined')}</span> : null}
          </div>
        </div>

        {status === 'approved' ? (
          <>
            <div className="mf-case-count" data-pt="case-count">
              <FolderOutlineIcon />
              {caseCount === 0 ? t('patient.home_page.no_cases_yet') : tChoice('patient.home_page.cases_on_record', caseCount)}
            </div>

            <div className="pt-therapist-card-actions">
              {caseCount === 0 ? (
                <div role="status" className="tl-empty-state tl-empty-state--compact" data-pt="empty-state">
                  <h3 className="tl-empty-state__title">{t('patient.home_page.no_records_yet')}</h3>
                  <p className="tl-empty-state__description">{t('patient.home_page.cases_and_shared_reports_will_appear_here')}</p>
                </div>
              ) : isActive ? (
                <Link
                  to={recordUrl}
                  className="tm-btn tm-btn--primary"
                  data-pt="btn-primary"
                  aria-label={t('patient.home_page.view_treatment_cases_with_name', { name: therapistName })}
                >
                  {t('patient.home_page.view_treatment')}
                </Link>
              ) : (
                <Link
                  to={recordUrl}
                  className="tm-btn tm-btn--cancel"
                  aria-label={t('patient.home_page.view_past_record_for_name', { name: therapistName })}
                >
                  {t('patient.home_page.view_past_record')}
                </Link>
              )}
            </div>
          </>
        ) : (
          <div className="pt-therapist-card-actions">
            {status === 'pending' && !expired ? (
              <>
                <button type="button" className="tm-btn tm-btn--ghost" disabled={busy} onClick={onDecline}>{t('patient.home_page.decline')}</button>
                <button type="button" className="tm-btn tm-btn--primary" data-pt="btn-primary" disabled={busy} onClick={onApprove}>{t('patient.home_page.approve')}</button>
              </>
            ) : status === 'pending' ? (
              <button type="button" className="tm-btn tm-btn--ghost" disabled>{t('patient.home_page.expired')}</button>
            ) : status === 'not_applicable' ? (
              <button type="button" className="tm-btn tm-btn--ghost" disabled>{t('patient.home_page.awaiting_access')}</button>
            ) : (
              <button type="button" className="tm-btn tm-btn--ghost" disabled>{t('patient.home_page.unavailable')}</button>
            )}
          </div>
        )}
      </div>
    </article>
  );
}
