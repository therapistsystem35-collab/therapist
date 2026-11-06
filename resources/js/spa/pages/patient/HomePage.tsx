import { useState } from 'react';
import { FileTextIcon, MailIcon, PhoneIcon, UsersRoundIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { List, ListRow } from '@/components/common/List';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

/**
 * Patient home ("Your treatment"). Kit components own the look.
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
  usePageMeta({ title: t('patient.home_page.home') });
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
      toast({ title: t('patient.home_page.reports_access_approved'), status: 'success' });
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
        title: t('patient.home_page.reports_access_declined'),
        body: t('patient.home_page.reports_from_this_therapist_will_not_appear_in'),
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

  if (homeQuery.isError && home === undefined) {
    return (
      <Page>
        <PageHeader title={t('patient.home_page.your_treatment')} subtitle={t('patient.home_page.follow_your_care_review_your_sessions_and_find')} />
        <ErrorState onRetry={() => void homeQuery.refetch()} retrying={homeQuery.isFetching} />
      </Page>
    );
  }

  return (
    <Page>
      {home?.guardian ? (
        <Alert tone="neutral" title={t('patient.home_page.viewing')}>
          {home.guardian.firstName}{t('patient.home_page.s_account')}</Alert>
      ) : null}

      {home && home.notices.length > 0 ? (
        <List label={t('patient.home_page.care_team_notices')}>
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
                  aria-label={t('patient.home_page.dismiss_notice')}
                  onClick={() => run(`dismiss:${notice.patientId}`, () => dismiss.mutate(notice.patientId))}
                >{t('patient.home_page.got_it')}</Button>
              }
            />
          ))}
        </List>
      ) : null}

      <PageHeader
        title={t('patient.home_page.your_treatment')}
        subtitle={t('patient.home_page.follow_your_care_review_your_sessions_and_find')}
        actions={
          home?.canBook ? (
            <Button variant="secondary" data-book-appointment-link onClick={() => navigate('/patient-dashboard/book-appointment')}>{t('patient.home_page.book_an_appointment')}</Button>
          ) : undefined
        }
      />

      {home ? (
        <StatGrid>
          <StatCard
            label={home.stats.therapists === 1 ? t('patient.home_page.therapist') : t('patient.home_page.therapists')}
            value={home.stats.therapists}
          />
          <StatCard label={t('patient.home_page.with_active_care')} value={home.stats.active} />
          <StatCard label={t('patient.home_page.files')} value={home.stats.files} />
        </StatGrid>
      ) : null}

      {home && home.relationships.length > 0 ? (
        <div className="flex flex-col gap-4">
          <h2>
            <UsersRoundIcon aria-hidden="true" />{t('patient.home_page.your_care_team')}</h2>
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
          title={t('patient.home_page.no_reports_yet')}
          description={t('patient.home_page.your_therapist_hasn_t_shared_any_reports')}
          icon={FileTextIcon}
          actions={<Badge tone="warning">{t('patient.home_page.waiting_for_therapist')}</Badge>}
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
      {isActive ? <Badge tone="success">{t('patient.home_page.active')}</Badge> : <Badge tone="neutral">{t('patient.home_page.inactive')}</Badge>}
      {status === 'approved' ? <Badge tone="success">{t('patient.home_page.access_approved')}</Badge> : null}
      {status === 'pending' ? <Badge tone="warning">{t('patient.home_page.pending_approval')}</Badge> : null}
      {status === 'pending' && countdown ? <Badge tone={expired ? 'danger' : 'warning'}>{countdown}</Badge> : null}
      {status === 'not_applicable' ? <Badge tone="warning">{t('patient.home_page.waiting_for_therapist')}</Badge> : null}
      {status === 'declined' ? <Badge tone="neutral">{t('patient.home_page.access_declined')}</Badge> : null}
    </div>
  );

  const contact = (
    <div className="flex flex-col gap-2">
      {therapist.phone ? (
        <a href={`tel:${therapist.phone}`}>
          <span className="sr-only">{t('patient.home_page.phone')}</span>
          <PhoneIcon aria-hidden="true" /> {therapist.phoneDisplay || therapist.phone}
        </a>
      ) : null}
      {therapist.email ? (
        <a href={`mailto:${therapist.email}`}>
          <span className="sr-only">{t('patient.home_page.email')}</span>
          <MailIcon aria-hidden="true" /> {therapist.email}
        </a>
      ) : null}
    </div>
  );

  if (status === 'approved') {
    return (
      <Card
        title={therapist.name}
        subtitle={therapist.type ?? t('patient.home_page.therapist')}
        actions={
          caseCount === 0 ? undefined : (
            <Button
              variant="primary"
              aria-label={isActive ? t('patient.home_page.view_treatment_cases_with_name', { name: therapist.name }) : t('patient.home_page.view_past_record_for_name', { name: therapist.name })}
              onClick={() => navigate(recordUrl)}
            >
              {isActive ? t('patient.home_page.view_treatment') : t('patient.home_page.view_past_record')}
            </Button>
          )
        }
      >
        <div className="flex flex-col gap-3">
          {statusBadges}
          {contact}
          {caseCount === 0 ? (
            <EmptyState title={t('patient.home_page.no_records_yet')} description={t('patient.home_page.cases_and_shared_reports_will_appear_here')} size="compact" />
          ) : (
            <p>
              {caseCount === 1 ? t('patient.home_page.1_case_on_record') : `${caseCount} cases on record`}
            </p>
          )}
        </div>
      </Card>
    );
  }

  return (
    <Card
      title={therapist.name}
      subtitle={therapist.type ?? t('patient.home_page.therapist')}
      actions={
        status === 'pending' && !expired ? (
          <>
            <Button variant="ghost" busy={busy} onClick={onDecline}>{t('patient.home_page.decline')}</Button>
            <Button variant="primary" busy={busy} onClick={onApprove}>{t('patient.home_page.approve')}</Button>
          </>
        ) : status === 'pending' && expired ? (
          <Button variant="ghost" disabled>{t('patient.home_page.expired')}</Button>
        ) : status === 'not_applicable' ? (
          <Button variant="ghost" disabled>{t('patient.home_page.awaiting_access')}</Button>
        ) : (
          <Button variant="ghost" disabled>{t('patient.home_page.unavailable')}</Button>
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
