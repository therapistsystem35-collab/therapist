import { useNavigate, useParams } from 'react-router-dom';
import { FolderIcon } from '@/components/common/icons';
import { useQuery } from '@tanstack/react-query';
import { Badge } from '@/components/common/Badge';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { DetailHeader } from '@/components/common/layout/DetailHeader';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

/**
 * Patient therapist detail. Kit components own the look.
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
  const navigate = useNavigate();
  const { encryptedPatientId = '' } = useParams();
  const detailQuery = useQuery({
    queryKey: queryKeys.patient.therapist(encryptedPatientId),
    enabled: encryptedPatientId !== '',
    queryFn: async () =>
      (await api.get<{ data: TherapistDetail }>(`/patient/relationships/${encodeURIComponent(encryptedPatientId)}`)).data.data,
  });
  const detail = detailQuery.data;

  usePageMeta({
    title: detail?.pageTitle ?? t('patient.therapist_detail_page.therapist'),
    breadcrumbs: [
      { url: '/patient-dashboard', label: t('patient.therapist_detail_page.home') },
      { url: null, label: detail?.pageTitle ?? t('patient.therapist_detail_page.therapist') },
    ],
  });

  const groups: Array<{ key: 'active' | 'closed'; label: string }> = [
    { key: 'active', label: t('patient.therapist_detail_page.active_treatment') },
    { key: 'closed', label: t('patient.therapist_detail_page.past_treatment') },
  ];

  const contactItems = detail
    ? [
        ...(detail.therapist.phone
          ? [{ label: t('patient.therapist_detail_page.phone'), value: <a href={`tel:${detail.therapist.phone}`}>{detail.therapist.phoneDisplay}</a> }]
          : []),
        ...(detail.therapist.email
          ? [{ label: t('patient.therapist_detail_page.email'), value: <a href={`mailto:${detail.therapist.email}`}>{detail.therapist.email}</a> }]
          : []),
      ]
    : [];

  return (
    <Page>
      <Button variant="ghost" type="button" onClick={() => navigate('/patient-dashboard')}>{t('patient.therapist_detail_page.back_to_your_treatment')}</Button>
      <Breadcrumb
        truncate
        items={[
          { label: t('patient.therapist_detail_page.home'), url: '/patient-dashboard' },
          { label: detail?.pageTitle ?? t('patient.therapist_detail_page.therapist') },
        ]}
      />

      {detailQuery.isError && detail === undefined ? (
        <ErrorState onRetry={() => void detailQuery.refetch()} retrying={detailQuery.isFetching} />
      ) : null}

      {detail ? (
        <>
          <DetailHeader
            title={detail.therapist.name}
            meta={detail.therapist.type}
            badges={
              <>
                <Badge tone={detail.isActive ? 'success' : 'neutral'}>{detail.isActive ? t('patient.therapist_detail_page.active') : t('patient.therapist_detail_page.inactive')}</Badge>
                <Badge tone="neutral">{t('patient.therapist_detail_page.access_approved')}</Badge>
                {detail.fileNo ? (
                  <Badge tone="neutral">{t('patient.therapist_detail_page.file_number')}<span dir="ltr">{detail.fileNo}</span>
                  </Badge>
                ) : null}
              </>
            }
          />

          {contactItems.length > 0 ? (
            <Card title={t('patient.therapist_detail_page.contact_therapist')}>
              <DescriptionList items={contactItems} columns={2} />
            </Card>
          ) : null}

          <div className="flex flex-col gap-4">
            <h2>{t('patient.therapist_detail_page.treatment_cases')}</h2>

            {detail.cases.length === 0 ? (
              <EmptyState title={t('patient.therapist_detail_page.no_cases_yet')} description={t('patient.therapist_detail_page.cases_opened_by_your_therapist_will_appear')} icon={FolderIcon} />
            ) : (
              groups.map((group) => {
                const cards = detail.cases.filter((item) => item.status === group.key);
                if (cards.length === 0) {
                  return null;
                }
                return (
                  <div key={group.key} className="flex flex-col gap-3">
                    <h3>
                      {group.label} ({cards.length})
                    </h3>
                    <div className="grid gap-3">
                      {cards.map((item) => (
                        <Card
                          key={item.encryptedId}
                          title={item.title}
                          actions={
                            <Button
                              variant="secondary"
                              type="button"
                              onClick={() => navigate(`/patient-dashboard/case/${encodeURIComponent(item.encryptedId)}`)}
                            >{t('patient.therapist_detail_page.view_sessions_progress')}</Button>
                          }
                        >
                          <div className="flex flex-col gap-2">
                            <Badge tone={item.status === 'active' ? 'success' : 'neutral'}>{item.status === 'active' ? t('patient.therapist_detail_page.active') : t('patient.therapist_detail_page.closed')}</Badge>
                            <p>
                              {item.status === 'active' ? t('patient.therapist_detail_page.since_value', { value: item.injuryDate ?? '—' }) : t('patient.therapist_detail_page.closed_value', { value: item.endDate ?? '—' })} · {sessionLabel(item.sessionCount)}
                            </p>
                            {item.latestSessionDate ? <p>{t('patient.therapist_detail_page.latest_session')}{item.latestSessionDate}</p> : null}
                          </div>
                        </Card>
                      ))}
                    </div>
                  </div>
                );
              })
            )}
          </div>
        </>
      ) : null}
    </Page>
  );
}
