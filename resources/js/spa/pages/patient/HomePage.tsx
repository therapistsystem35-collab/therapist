import { useState } from 'react';
import { DocumentTextIcon, EnvelopeIcon, PhoneIcon, UserGroupIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { Alert } from '../../components/ui/Alert';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { Card } from '../../components/ui/Card';
import { EmptyState } from '../../components/ui/EmptyState';
import { List, ListRow } from '../../components/ui/List';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { StatCard, StatGrid } from '../../components/ui/StatCard';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';

/**
 * Patient home — resources/views/filament/patient/pages/reports.blade.php
 * ("Your treatment"). Kit components own the look.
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
  const navigate = useNavigate();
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
    <Page>
      {home?.guardian ? (
        <Alert tone="neutral" title="Viewing:">
          {home.guardian.firstName}&rsquo;s account
        </Alert>
      ) : null}

      {home && home.notices.length > 0 ? (
        <List label="Care team notices">
          {home.notices.map((notice) => (
            <ListRow
              key={notice.patientId}
              title={notice.title}
              meta={notice.message}
              trailing={
                <Button
                  variant="secondary"
                  size="sm"
                  busy={pendingAction === `dismiss:${notice.patientId}`}
                  aria-label="Dismiss notice"
                  onClick={() => run(`dismiss:${notice.patientId}`, () => dismiss.mutate(notice.patientId))}
                >
                  Got it
                </Button>
              }
            />
          ))}
        </List>
      ) : null}

      <PageHeader
        title="Your treatment"
        subtitle="Follow your care, review your sessions, and find your exercises."
        actions={
          home?.canBook ? (
            <Button variant="secondary" data-book-appointment-link onClick={() => navigate('/patient-dashboard/book-appointment')}>
              Book an appointment
            </Button>
          ) : undefined
        }
      />

      {home ? (
        <StatGrid>
          <StatCard
            label={home.stats.therapists === 1 ? 'Therapist' : 'Therapists'}
            value={home.stats.therapists}
          />
          <StatCard label="With active care" value={home.stats.active} />
          <StatCard label="Files" value={home.stats.files} />
        </StatGrid>
      ) : null}

      {home && home.relationships.length > 0 ? (
        <div className="flex flex-col gap-4">
          <h2>
            <UserGroupIcon aria-hidden="true" /> Your care team
          </h2>
          <div className="grid gap-4 md:grid-cols-2">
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
        </div>
      ) : null}

      {home && home.relationships.length === 0 ? (
        <EmptyState
          title="No reports yet"
          description="Your therapist hasn't shared any reports with you yet. Reports will appear here once they're available."
          icon={DocumentTextIcon}
          actions={<Badge tone="warning">Waiting for therapist</Badge>}
        />
      ) : null}
    </Page>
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
  const navigate = useNavigate();
  const { therapist, status, isActive, caseCount, countdown, expired } = relationship;
  const recordUrl = `/patient-dashboard/therapist/${encodeURIComponent(relationship.encryptedId)}`;

  const statusBadges = (
    <div className="flex flex-wrap gap-2">
      {isActive ? <Badge tone="success">Active</Badge> : <Badge tone="neutral">Inactive</Badge>}
      {status === 'approved' ? <Badge tone="success">Access approved</Badge> : null}
      {status === 'pending' ? <Badge tone="warning">Pending approval</Badge> : null}
      {status === 'pending' && countdown ? <Badge tone={expired ? 'danger' : 'warning'}>{countdown}</Badge> : null}
      {status === 'not_applicable' ? <Badge tone="warning">Waiting for therapist</Badge> : null}
      {status === 'declined' ? <Badge tone="neutral">Access declined</Badge> : null}
    </div>
  );

  const contact = (
    <div className="flex flex-col gap-2">
      {therapist.phone ? (
        <a href={`tel:${therapist.phone}`}>
          <span className="sr-only">Phone: </span>
          <PhoneIcon aria-hidden="true" /> {therapist.phoneDisplay || therapist.phone}
        </a>
      ) : null}
      {therapist.email ? (
        <a href={`mailto:${therapist.email}`}>
          <span className="sr-only">Email: </span>
          <EnvelopeIcon aria-hidden="true" /> {therapist.email}
        </a>
      ) : null}
    </div>
  );

  if (status === 'approved') {
    return (
      <Card
        title={therapist.name}
        subtitle={therapist.type ?? 'Therapist'}
        actions={
          caseCount === 0 ? undefined : (
            <Button
              variant="primary"
              aria-label={isActive ? `View treatment cases with ${therapist.name}` : `View past record for ${therapist.name}`}
              onClick={() => navigate(recordUrl)}
            >
              {isActive ? 'View treatment' : 'View past record'}
            </Button>
          )
        }
      >
        <div className="flex flex-col gap-3">
          {statusBadges}
          {contact}
          {caseCount === 0 ? (
            <EmptyState title="No records yet" description="Cases and shared reports will appear here once your therapist adds them." size="compact" />
          ) : (
            <p>
              {caseCount === 1 ? '1 case on record' : `${caseCount} cases on record`}
            </p>
          )}
        </div>
      </Card>
    );
  }

  return (
    <Card
      title={therapist.name}
      subtitle={therapist.type ?? 'Therapist'}
      actions={
        status === 'pending' && !expired ? (
          <>
            <Button variant="ghost" busy={busy} onClick={onDecline}>
              Decline
            </Button>
            <Button variant="primary" busy={busy} onClick={onApprove}>
              Approve
            </Button>
          </>
        ) : status === 'pending' && expired ? (
          <Button variant="ghost" disabled>
            Expired
          </Button>
        ) : status === 'not_applicable' ? (
          <Button variant="ghost" disabled>
            Awaiting access
          </Button>
        ) : (
          <Button variant="ghost" disabled>
            Unavailable
          </Button>
        )
      }
    >
      <div className="flex flex-col gap-3">
        {statusBadges}
        {contact}
      </div>
    </Card>
  );
}
