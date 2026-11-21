import { Fragment } from 'react';
import { Link } from 'react-router-dom';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { formatNumber } from '@/lib/format';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t, tChoice } from '@/lib/i18n/t';
import type { TherapistDetail } from '@/lib/api/patient/home';
import { PatientPageBreadcrumb } from '../PatientPageBreadcrumb';

/**
 * The patient therapist detail at the look of the Filament Patient page (styles/patient/therapist-detail.css).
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
    <div className="td-page">
      <Link className="pt-back-link" data-pt="back-link" to="/patient-dashboard">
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
          <header className="admin-page-header">
            <div className="admin-page-header__main">
              <div className="admin-page-header__copy">
                <div className="admin-page-header__title-row">
                  <h1 className="admin-page-header__title" data-pt="header-title" dir="auto">
                    {detail.therapist.name ?? t('patient.therapist_detail_page.your_therapist')}
                  </h1>
                  <div className="admin-page-header__meta">
                    <span className={`admin-page-header__badge admin-page-header__badge--${detail.isActive ? 'success' : 'muted'}`} data-pt="badge">
                      {detail.isActive ? t('patient.therapist_detail_page.active') : t('patient.therapist_detail_page.inactive')}
                    </span>
                    <span className="admin-page-header__badge admin-page-header__badge--muted" data-pt="badge">
                      {t('patient.therapist_detail_page.access_approved')}
                    </span>
                  </div>
                </div>
                <p className="admin-page-header__subtitle" data-pt="header-subtitle" dir="auto">
                  {detail.therapist.type ?? t('patient.therapist_detail_page.therapist')}
                </p>
              </div>
            </div>
          </header>

          <details className="pt-contact-details td-contact-details" data-pt="contact-summary">
            <summary>{t('patient.therapist_detail_page.contact_therapist')}</summary>
            <div className="pt-contact-links">
              {detail.therapist.phone ? (
                <a className="contact-link" href={`tel:${detail.therapist.phone}`}>
                  {t('patient.therapist_detail_page.call_value', { value: isolate(detail.therapist.phoneDisplay ?? detail.therapist.phone) })}
                </a>
              ) : null}
              {detail.therapist.email ? (
                <a className="contact-link" href={`mailto:${detail.therapist.email}`}>
                  {t('patient.therapist_detail_page.email_value', { value: isolate(detail.therapist.email) })}
                </a>
              ) : null}
            </div>
          </details>

          <section className="td-cases-section">
            <p className="td-section-label" data-pt="section-label">
              <span className="td-folder-icon" aria-hidden="true" />
              {t('patient.therapist_detail_page.treatment_cases')}
            </p>

            {detail.cases.length === 0 ? (
              <div className="td-empty" role="status" data-pt="empty-state">
                <div className="td-empty__icon-wrap" aria-hidden="true">
                  <span className="td-folder-icon" />
                </div>
                <h3 className="td-empty__title">{t('patient.therapist_detail_page.no_cases_yet')}</h3>
                <p className="td-empty__description">{t('patient.therapist_detail_page.cases_opened_by_your_therapist_will_appear')}</p>
              </div>
            ) : (
              groups.map((group) => {
                const cards = detail.cases.filter((item) => (item.status === 'active') === (group.key === 'open'));
                if (cards.length === 0) {
                  return null;
                }
                return (
                  <Fragment key={group.key}>
                    <h2 className="pt-group-heading" data-pt="group-heading">
                      {group.label} <span>{formatNumber(cards.length)}</span>
                    </h2>
                    <div className="td-cases-list">
                      {cards.map((item) => {
                        const isActive = item.status === 'active';
                        return (
                          <article className="td-case-card" data-pt="case-card" key={item.encryptedId}>
                            <div className="td-case-card-main">
                              <div className="td-case-title-row">
                                <h3 className="td-case-title" data-pt="case-title" dir="auto">
                                  {item.title ?? t('patient.therapist_detail_page.untitled_case')}
                                </h3>
                                <span className={`td-status-badge td-status-badge--${isActive ? 'active' : 'closed'}`} data-pt="status-badge">
                                  {isActive ? t('patient.therapist_detail_page.active') : t('patient.therapist_detail_page.closed')}
                                </span>
                              </div>
                              <p className="td-case-meta" data-pt="case-meta">
                                {isActive
                                  ? t('patient.therapist_detail_page.since_value', { value: day(item.injuryDate) })
                                  : t('patient.therapist_detail_page.closed_value', { value: day(item.endDate) })}
                                {' '}
                                <span className="td-case-meta-sep" aria-hidden="true">·</span>
                                {' '}
                                {tChoice('patient.therapist_detail_page.sessions_count', item.sessionCount)}
                              </p>
                              {item.latestSessionDate ? (
                                <p className="td-case-meta" data-pt="case-meta">
                                  {t('patient.therapist_detail_page.latest_session_value', { value: formatServerDay(item.latestSessionDate, locale) })}
                                </p>
                              ) : null}
                            </div>
                            <Link className="td-case-btn" data-pt="case-btn" to={`/patient-dashboard/case/${encodeURIComponent(item.encryptedId)}`}>
                              {t('patient.therapist_detail_page.view_sessions_progress')}
                            </Link>
                          </article>
                        );
                      })}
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
