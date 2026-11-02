import { useNavigate, useParams } from 'react-router-dom';
import { FolderIcon } from '@heroicons/react/24/outline';
import { useQuery } from '@tanstack/react-query';
import { Badge } from '../../components/ui/Badge';
import { Breadcrumb } from '../../components/ui/Breadcrumb';
import { Button } from '../../components/ui/Button';
import { Card } from '../../components/ui/Card';
import { DescriptionList } from '../../components/ui/DescriptionList';
import { DetailHeader } from '../../components/ui/DetailHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { Page } from '../../components/ui/Page';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';

/**
 * Patient therapist detail — resources/views/filament/patient/pages/therapist-detail.blade.php.
 * Kit components own the look.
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

  const contactItems = detail
    ? [
        ...(detail.therapist.phone
          ? [{ label: 'Phone', value: <a href={`tel:${detail.therapist.phone}`}>{detail.therapist.phoneDisplay}</a> }]
          : []),
        ...(detail.therapist.email
          ? [{ label: 'Email', value: <a href={`mailto:${detail.therapist.email}`}>{detail.therapist.email}</a> }]
          : []),
      ]
    : [];

  return (
    <Page>
      <Button variant="ghost" type="button" onClick={() => navigate('/patient-dashboard')}>
        ← Back to your treatment
      </Button>
      <Breadcrumb
        truncate
        items={[
          { label: 'Home', url: '/patient-dashboard' },
          { label: detail?.pageTitle ?? 'Therapist' },
        ]}
      />

      {detail ? (
        <>
          <DetailHeader
            title={detail.therapist.name}
            meta={detail.therapist.type}
            badges={
              <>
                <Badge tone={detail.isActive ? 'success' : 'neutral'}>{detail.isActive ? 'Active' : 'Inactive'}</Badge>
                <Badge tone="neutral">Access approved</Badge>
                {detail.fileNo ? (
                  <Badge tone="neutral">
                    File number <span dir="ltr">{detail.fileNo}</span>
                  </Badge>
                ) : null}
              </>
            }
          />

          {contactItems.length > 0 ? (
            <Card title="Contact therapist">
              <DescriptionList items={contactItems} columns={2} />
            </Card>
          ) : null}

          <div className="flex flex-col gap-4">
            <h2>Treatment cases</h2>

            {detail.cases.length === 0 ? (
              <EmptyState title="No cases yet" description="Cases opened by your therapist will appear here." icon={FolderIcon} />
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
                            >
                              View sessions &amp; progress
                            </Button>
                          }
                        >
                          <div className="flex flex-col gap-2">
                            <Badge tone={item.status === 'active' ? 'success' : 'neutral'}>{item.status === 'active' ? 'Active' : 'Closed'}</Badge>
                            <p>
                              {item.status === 'active' ? `Since ${item.injuryDate ?? '—'}` : `Closed ${item.endDate ?? '—'}`} · {sessionLabel(item.sessionCount)}
                            </p>
                            {item.latestSessionDate ? <p>Latest session: {item.latestSessionDate}</p> : null}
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
