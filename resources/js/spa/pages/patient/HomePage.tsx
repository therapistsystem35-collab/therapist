import { useState } from 'react';
import { DocumentTextIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import { cn } from '../../lib/cn';

/**
 * Patient home — resources/views/filament/patient/pages/reports.blade.php
 * ("Your treatment"). CSS: Patient/Pages/reports.css + dark-overrides.css.
 */

type Relationship = {
  encryptedId: string;
  status: 'approved' | 'pending' | 'declined' | 'not_applicable';
  therapist: {
    name: string;
    type: string | null;
    phone: string | null;
    phoneDisplay: string;
    email: string | null;
  };
  isActive: boolean;
  caseCount: number;
  countdown: string | null;
  expired: boolean;
};

type Notice = { patientId: string; title: string; message: string };

type HomePayload = {
  guardian: { firstName: string } | null;
  notices: Notice[];
  canBook: boolean;
  stats: { therapists: number; active: number; files: number };
  relationships: Relationship[];
};

export function HomePage() {
  usePageMeta({ title: 'Home' });
  usePageStyles({
    page: ['css/filament/Patient/Pages/reports.css', 'css/filament/Patient/Pages/dark-overrides.css'],
  });

  const queryClient = useQueryClient();
  const homeQuery = useQuery({
    queryKey: queryKeys.patient.home,
    queryFn: async () => (await api.get<{ data: HomePayload }>('/patient/home')).data.data,
  });
  const home = homeQuery.data;
  const [pendingAction, setPendingAction] = useState<string | null>(null);

  const approve = useMutation({
    mutationFn: async (id: string) => (await api.post<{ data: HomePayload }>(`/patient/relationships/${encodeURIComponent(id)}/approve`)).data.data,
    onSuccess: (data) => {
      queryClient.setQueryData(queryKeys.patient.home, data);
      toast({ title: 'Reports access approved', status: 'success' });
    },
    onSettled: () => setPendingAction(null),
  });

  const decline = useMutation({
    mutationFn: async (id: string) => {
      await api.post(`/patient/relationships/${encodeURIComponent(id)}/decline`);
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: queryKeys.patient.home });
      toast({
        title: 'Reports access declined',
        body: 'Reports from this therapist will not appear in your portal.',
        status: 'warning',
      });
    },
    onSettled: () => setPendingAction(null),
  });

  const dismiss = useMutation({
    mutationFn: async (id: string) => {
      await api.post(`/patient/relationships/${encodeURIComponent(id)}/dismiss-notice`);
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: queryKeys.patient.home });
    },
    onSettled: () => setPendingAction(null),
  });

  const run = (key: string, action: () => void) => {
    setPendingAction(key);
    action();
  };

  return (
    <PageFrame>
      {home?.guardian && (
        <div className="pt-guardian-banner">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
            <path strokeLinecap="round" strokeLinejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
          </svg>
          Viewing: {home.guardian.firstName}&rsquo;s account
        </div>
      )}

      {home && home.notices.length > 0 && (
        <div className="pt-care-team-notices" role="status" aria-live="polite">
          {home.notices.map((notice) => (
            <article key={notice.patientId} className="pt-care-team-notice">
              <div className="pt-care-team-notice-body">
                <p className="pt-care-team-notice-title">{notice.title}</p>
                <p className="pt-care-team-notice-message">{notice.message}</p>
              </div>
              <button
                type="button"
                className="pt-care-team-notice-dismiss"
                disabled={pendingAction === `dismiss:${notice.patientId}`}
                aria-label="Dismiss notice"
                onClick={() => run(`dismiss:${notice.patientId}`, () => dismiss.mutate(notice.patientId))}
              >
                Got it
              </button>
            </article>
          ))}
        </div>
      )}

      {home?.canBook && (
        <p>
          <PanelLink className="pt-back-link" to="/patient-dashboard/book-appointment" data-book-appointment-link>
            Book an appointment
          </PanelLink>
        </p>
      )}

      <div className="pt-page">
        <AdminPageHeader title="Your treatment" subtitle="Follow your care, review your sessions, and find your exercises." />

        {home && (
          <div className="pt-home-stats" role="group" aria-label="Care team summary">
            <Stat value={home.stats.therapists} label={home.stats.therapists === 1 ? 'Therapist' : 'Therapists'} ariaLabel={`${home.stats.therapists} connected therapists`} />
            <Stat value={home.stats.active} label="With active care" ariaLabel={`${home.stats.active} active ${home.stats.active === 1 ? 'therapist' : 'therapists'}`} />
            <Stat value={home.stats.files} label="Files" ariaLabel={`${home.stats.files} total files`} />
          </div>
        )}

        {home && home.relationships.length > 0 && (
          <section className="pt-section therapists-section">
            <p className="pt-section-label">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
                <path strokeLinecap="round" strokeLinejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
              </svg>
              Your care team
            </p>
            <div className="pt-therapist-grid">
              {home.relationships.map((relationship) => (
                <TherapistCard
                  key={relationship.encryptedId}
                  relationship={relationship}
                  busy={pendingAction === `approve:${relationship.encryptedId}` || pendingAction === `decline:${relationship.encryptedId}`}
                  onApprove={() => run(`approve:${relationship.encryptedId}`, () => approve.mutate(relationship.encryptedId))}
                  onDecline={() => run(`decline:${relationship.encryptedId}`, () => decline.mutate(relationship.encryptedId))}
                />
              ))}
            </div>
          </section>
        )}

        {home && home.relationships.length === 0 && (
          <section className="pt-section">
            <EmptyState
              title="No reports yet"
              description="Your therapist hasn't shared any reports with you yet. Reports will appear here once they're available."
              icon={DocumentTextIcon}
              actions={
                <span className="pt-badge pt-badge--amber">
                  <span className="pt-badge-dot pt-badge-dot--amber" />
                  Waiting for therapist
                </span>
              }
            />
          </section>
        )}
      </div>
    </PageFrame>
  );
}

function Stat({ value, label, ariaLabel }: { value: number; label: string; ariaLabel: string }) {
  return (
    <div className="pt-home-stat" role="img" aria-label={ariaLabel}>
      <p className="pt-home-stat-value" aria-hidden="true">{value}</p>
      <p className="pt-home-stat-label" aria-hidden="true">{label}</p>
    </div>
  );
}

function TherapistCard({
  relationship,
  busy,
  onApprove,
  onDecline,
}: {
  relationship: Relationship;
  busy: boolean;
  onApprove: () => void;
  onDecline: () => void;
}) {
  const { therapist, status, isActive, caseCount, countdown, expired } = relationship;
  const recordUrl = `/patient-dashboard/therapist/${encodeURIComponent(relationship.encryptedId)}`;

  return (
    <article
      className={cn(
        'pt-therapist-card',
        status === 'approved' && 'pt-therapist-card--approved',
        status === 'pending' && 'pt-therapist-card--pending',
        status === 'declined' && 'pt-therapist-card--declined',
        status === 'not_applicable' && 'pt-therapist-card--waiting',
      )}
    >
      <div className="pt-therapist-card-panel">
        <div className="pt-therapist-card-identity">
          <div className="pt-therapist-card-title-row">
            <h3 className="pt-therapist-card-name">{therapist.name}</h3>
            {isActive ? <span className="badge-active">Active</span> : <span className="badge-inactive">Inactive</span>}
          </div>
          <p className="pt-therapist-card-type">{therapist.type ?? 'Therapist'}</p>
          <details className="pt-contact-details">
            <summary>Contact therapist</summary>
            <ul className="pt-therapist-card-contact">
              {therapist.phone && (
                <li>
                  <a href={`tel:${therapist.phone}`} className="contact-link">
                    <PhoneIcon />
                    {therapist.phoneDisplay || therapist.phone}
                  </a>
                </li>
              )}
              {therapist.email && (
                <li>
                  <a href={`mailto:${therapist.email}`} className="contact-link">
                    <MailIcon />
                    {therapist.email}
                  </a>
                </li>
              )}
            </ul>
          </details>
          <div className="pt-therapist-card-tags">
            {status === 'approved' && <span className="pt-therapist-tag pt-therapist-tag--sky">Access approved</span>}
            {status === 'pending' && (
              <>
                <span className="pt-therapist-tag pt-therapist-tag--amber">Pending approval</span>
                {countdown && <span className={cn('pt-therapist-tag pt-therapist-tag--countdown', expired && 'pt-therapist-tag--expired')}>{countdown}</span>}
              </>
            )}
            {status === 'not_applicable' && <span className="pt-therapist-tag pt-therapist-tag--amber">Waiting for therapist</span>}
            {status === 'declined' && <span className="pt-therapist-tag pt-therapist-tag--muted">Access declined</span>}
          </div>
        </div>

        {status === 'approved' ? (
          <>
            <div className="mf-case-count">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
                <path strokeLinecap="round" strokeLinejoin="round" d="M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-6.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z" />
              </svg>
              {caseCount === 0 ? 'No cases yet' : `${caseCount} ${caseCount === 1 ? 'case' : 'cases'} on record`}
            </div>
            <div className="pt-therapist-card-actions">
              {caseCount === 0 ? (
                <EmptyState title="No records yet" description="Cases and shared reports will appear here once your therapist adds them." size="compact" />
              ) : isActive ? (
                <PanelLink to={recordUrl} className="tm-btn tm-btn--primary" aria-label={`View treatment cases with ${therapist.name}`}>
                  View treatment
                </PanelLink>
              ) : (
                <PanelLink to={recordUrl} className="tm-btn tm-btn--cancel" aria-label={`View past record for ${therapist.name}`}>
                  View past record
                </PanelLink>
              )}
            </div>
          </>
        ) : (
          <div className="pt-therapist-card-actions">
            {status === 'pending' && !expired && (
              <>
                <button type="button" className="tm-btn tm-btn--ghost" disabled={busy} onClick={onDecline}>Decline</button>
                <button type="button" className="tm-btn tm-btn--primary" disabled={busy} onClick={onApprove}>Approve</button>
              </>
            )}
            {status === 'pending' && expired && <button type="button" className="tm-btn tm-btn--ghost" disabled>Expired</button>}
            {status === 'not_applicable' && <button type="button" className="tm-btn tm-btn--ghost" disabled>Awaiting access</button>}
            {status !== 'pending' && status !== 'not_applicable' && <button type="button" className="tm-btn tm-btn--ghost" disabled>Unavailable</button>}
          </div>
        )}
      </div>
    </article>
  );
}

function PhoneIcon() {
  return (
    <svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
      <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 13.5 19.79 19.79 0 0 1 1.61 4.93 2 2 0 0 1 3.59 3h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 10.91a16 16 0 0 0 6 6l1.06-1.06a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z" />
    </svg>
  );
}

function MailIcon() {
  return (
    <svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
      <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z" />
      <polyline points="22,6 12,12 2,6" />
    </svg>
  );
}
