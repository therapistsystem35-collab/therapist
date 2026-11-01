import { useParams } from 'react-router-dom';
import { FolderIcon } from '@heroicons/react/24/outline';
import { useQuery } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { Breadcrumb } from '../../components/ui/Breadcrumb';
import { EmptyState } from '../../components/ui/EmptyState';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { cn } from '../../lib/cn';

/**
 * Patient therapist detail — resources/views/filament/patient/pages/therapist-detail.blade.php.
 * CSS: Patient/Pages/therapist-detail.css + dark-overrides.css.
 */

type CaseCard = {
  encryptedId: string;
  title: string;
  status: 'active' | 'closed';
  injuryDate: string | null;
  endDate: string | null;
  sessionCount: number;
  latestSessionDate: string | null;
};

type TherapistDetail = {
  pageTitle: string;
  therapist: {
    name: string;
    type: string;
    phone: string | null;
    phoneDisplay: string | null;
    email: string | null;
  };
  fileNo: string | null;
  isActive: boolean;
  cases: CaseCard[];
};

function sessionLabel(count: number): string {
  if (count === 0) {
    return 'No sessions';
  }
  return `${count} ${count === 1 ? 'session' : 'sessions'}`;
}

export function TherapistDetailPage() {
  const { encryptedPatientId = '' } = useParams();
  usePageStyles({
    page: ['css/filament/Patient/Pages/therapist-detail.css', 'css/filament/Patient/Pages/dark-overrides.css'],
  });

  const detailQuery = useQuery({
    queryKey: queryKeys.patient.therapist(encryptedPatientId),
    enabled: encryptedPatientId !== '',
    queryFn: async () =>
      (await api.get<{ data: TherapistDetail }>(`/patient/relationships/${encodeURIComponent(encryptedPatientId)}`)).data.data,
  });
  const detail = detailQuery.data;

  usePageMeta({
    title: detail?.pageTitle ?? 'Therapist',
    breadcrumbs: [
      { url: '/patient-dashboard', label: 'Home' },
      { url: null, label: detail?.pageTitle ?? 'Therapist' },
    ],
  });

  const groups: Array<{ key: 'active' | 'closed'; label: string }> = [
    { key: 'active', label: 'Active treatment' },
    { key: 'closed', label: 'Past treatment' },
  ];

  return (
    <PageFrame>
      <div className="td-page">
        <PanelLink className="pt-back-link" to="/patient-dashboard">
          ← Back to your treatment
        </PanelLink>
        <Breadcrumb
          className="pt-desktop-breadcrumb"
          truncate
          items={[
            { label: 'Home', url: '/patient-dashboard' },
            { label: detail?.pageTitle ?? 'Therapist' },
          ]}
        />

        {detail && (
          <>
            <AdminPageHeader
              title={detail.therapist.name}
              subtitle={detail.therapist.type}
              meta={
                <>
                  <span
                    className={cn(
                      'admin-page-header__badge',
                      detail.isActive ? 'admin-page-header__badge--success' : 'admin-page-header__badge--muted',
                    )}
                  >
                    {detail.isActive ? 'Active' : 'Inactive'}
                  </span>
                  <span className="admin-page-header__badge admin-page-header__badge--muted">Access approved</span>
                  {detail.fileNo && (
                    <span className="admin-page-header__badge admin-page-header__badge--muted td-file-no" data-file-no>
                      File number <span dir="ltr">{detail.fileNo}</span>
                    </span>
                  )}
                </>
              }
            />

            <details className="pt-contact-details td-contact-details">
              <summary>Contact therapist</summary>
              <div className="pt-contact-links">
                {detail.therapist.phone && (
                  <a className="contact-link" href={`tel:${detail.therapist.phone}`}>
                    Call {detail.therapist.phoneDisplay}
                  </a>
                )}
                {detail.therapist.email && (
                  <a className="contact-link" href={`mailto:${detail.therapist.email}`}>
                    Email {detail.therapist.email}
                  </a>
                )}
              </div>
            </details>

            <section className="td-cases-section">
              <p className="td-section-label">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
                  <path strokeLinecap="round" strokeLinejoin="round" d="M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-6.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z" />
                </svg>
                Treatment cases
              </p>

              {detail.cases.length === 0 ? (
                <EmptyState title="No cases yet" description="Cases opened by your therapist will appear here." icon={FolderIcon} />
              ) : (
                groups.map((group) => {
                  const cards = detail.cases.filter((item) => item.status === group.key);
                  if (cards.length === 0) {
                    return null;
                  }
                  return (
                    <div key={group.key}>
                      <h2 className="pt-group-heading">
                        {group.label} <span>{cards.length}</span>
                      </h2>
                      <div className="td-cases-list">
                        {cards.map((item) => (
                          <article key={item.encryptedId} className="td-case-card">
                            <div className="td-case-card-main">
                              <div className="td-case-title-row">
                                <h3 className="td-case-title">{item.title}</h3>
                                <span
                                  className={cn(
                                    'td-status-badge',
                                    item.status === 'active' ? 'td-status-badge--active' : 'td-status-badge--closed',
                                  )}
                                >
                                  {item.status === 'active' ? 'Active' : 'Closed'}
                                </span>
                              </div>
                              <p className="td-case-meta">
                                {item.status === 'active' ? `Since ${item.injuryDate ?? '—'}` : `Closed ${item.endDate ?? '—'}`}
                                <span className="td-case-meta-sep" aria-hidden="true">
                                  ·
                                </span>
                                {sessionLabel(item.sessionCount)}
                              </p>
                              {item.latestSessionDate && <p className="td-case-meta">Latest session: {item.latestSessionDate}</p>}
                            </div>
                            <PanelLink
                              className="tm-btn tm-btn--ghost td-case-btn"
                              to={`/patient-dashboard/case/${encodeURIComponent(item.encryptedId)}`}
                            >
                              View sessions &amp; progress
                            </PanelLink>
                          </article>
                        ))}
                      </div>
                    </div>
                  );
                })
              )}
            </section>
          </>
        )}
      </div>
    </PageFrame>
  );
}
