import { useState } from 'react';
import { FileTextIcon, MailIcon, PhoneIcon, UsersRoundIcon } from '@/components/common/icons';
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
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { SummaryStrip } from '@/components/common/SummaryStrip';
import {
  useApproveReportsAccess,
  useDeclineReportsAccess,
  useDismissCareTeamNotice,
  usePatientHome,
  type HomeRelationship,
} from '../../lib/api/patient/home';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

/**
 * Patient home ("Your treatment"). Kit components own the look.
 */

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
                  onClick={() => run(`dismiss:${notice.patientId}`, () => dismiss.mutate(notice.patientId, settled))}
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

      {homeQuery.isPending ? <PageSkeleton variant="detail" /> : null}

      {home ? (
        <SummaryStrip
          label={t('patient.home_page.your_treatment')}
          items={[
            { label: home.stats.therapists === 1 ? t('patient.home_page.therapist') : t('patient.home_page.therapists'), value: home.stats.therapists },
            { label: t('patient.home_page.with_active_care'), value: home.stats.active },
            { label: t('patient.home_page.files'), value: home.stats.files },
          ]}
        />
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
                onApprove={() => run(`approve:${relationship.encryptedId}`, () => approve.mutate(relationship.encryptedId, settled))}
                onDecline={() => run(`decline:${relationship.encryptedId}`, () => decline.mutate(relationship.encryptedId, settled))}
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
          action={<Badge tone="warning">{t('patient.home_page.waiting_for_therapist')}</Badge>}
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
  relationship: HomeRelationship;
  busy: boolean;
  onApprove: () => void;
  onDecline: () => void;
}) {
  const navigate = useNavigate();
  const { therapist, status, isActive, caseCount, countdown, expired } = relationship;
  const therapistName = therapist.name ?? t('patient.home_page.your_therapist');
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
        title={therapistName}
        subtitle={therapist.type ?? t('patient.home_page.therapist')}
        actions={
          caseCount === 0 ? undefined : (
            <Button
              variant="primary"
              aria-label={isActive ? t('patient.home_page.view_treatment_cases_with_name', { name: therapistName }) : t('patient.home_page.view_past_record_for_name', { name: therapistName })}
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
      title={therapistName}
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
