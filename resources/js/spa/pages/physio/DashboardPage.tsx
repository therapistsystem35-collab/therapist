import {
  BellIcon,
  CalendarDaysIcon,
  CalendarIcon,
  CircleAlertIcon,
  CircleCheckIcon,
  ClockIcon,
  UserPlusIcon,
  UsersIcon,
} from '@/components/common/icons';
import { ArtCard } from '@/components/common/ArtCard';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { IdentityCell } from '@/components/common/IdentityCell';
import { List, ListRow } from '@/components/common/List';
import { Skeleton } from '@/components/common/Skeleton';
import { Stack } from '@/components/common/layout/layout';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Subsection } from '@/components/common/Subsection';
import { usePhysioDashboard, type DashboardFollowUp } from '@/lib/api/physio/dashboard';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { Page } from '@/components/common/layout/Page';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

/** What a card holds while the dashboard loads: two quiet bars, nothing a person could read as a result. */
function CardPlaceholder() {
  return (
    <div aria-hidden="true">
      <Stack gap="2">
        <Skeleton width="lg" />
        <Skeleton width="lg" />
      </Stack>
    </div>
  );
}

function caseHref(followUp: DashboardFollowUp): string {
  return `/physio-dashboard/patients/case?patient_id=${encodeURIComponent(followUp.patient_id)}&case_id=${encodeURIComponent(followUp.case_id)}`;
}

export function PhysioDashboardPage() {
  usePageMeta({ title: t('physio.dashboard_page.dashboard') });
  const dashboard = usePhysioDashboard();
  const data = dashboard.data;

  const followUpColumns: DataTableColumn<DashboardFollowUp>[] = [
    {
      key: 'patient_name',
      header: t('physio.dashboard_page.patient'),
      render: (row) => (
        <IdentityCell
          name={row.patient_name}
          initials={row.initials.toUpperCase()}
          to={caseHref(row)}
        />
      ),
    },
    { key: 'case_title', header: t('physio.dashboard_page.case') },
    {
      key: 'last_session_date',
      header: t('physio.dashboard_page.last_session'),
      render: (row) => row.last_session_date ?? t('physio.dashboard_page.no_sessions_recorded'),
    },
    {
      key: 'days_since_last_session',
      header: t('physio.dashboard_page.inactivity'),
      render: (row) => (
        <Badge tone={row.last_session_date === null ? 'danger' : 'warning'}>
          {row.last_session_date === null
            ? <><CircleAlertIcon />{t('physio.dashboard_page.never')}</>
            : t('physio.dashboard_page.days_ago', { count: row.days_since_last_session ?? 0 })}
        </Badge>
      ),
    },
  ];

  if (dashboard.isError && data === undefined) {
    return (
      <Page>
        <ErrorState onRetry={() => void dashboard.refetch()} retrying={dashboard.isFetching} />
      </Page>
    );
  }

  return (
    <Page>
      <StatGrid>
        <StatCard variant="split" loading={dashboard.isPending} label={t('physio.dashboard_page.today_s_appointments')} value={(data?.stats.today ?? 0).toLocaleString()} hint={t('physio.dashboard_page.all_statuses')} icon={<CalendarDaysIcon />} />
        <StatCard variant="split" loading={dashboard.isPending} label={t('physio.dashboard_page.upcoming_sessions')} value={(data?.stats.remaining_week ?? 0).toLocaleString()} hint={t('physio.dashboard_page.this_week')} tone="success" icon={<ClockIcon />} />
        <StatCard variant="split" loading={dashboard.isPending} label={t('physio.dashboard_page.open_cases')} value={(data?.stats.open_cases ?? 0).toLocaleString()} hint={t('physio.dashboard_page.under_your_care')} icon={<UsersIcon />} />
      </StatGrid>

      <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <div className="flex flex-col gap-4 min-w-0">
          <Subsection title={t('physio.dashboard_page.pending_follow_ups')}>
            {dashboard.isPending ? (
              <CardPlaceholder />
            ) : data && data.follow_ups.length === 0 ? (
              <EmptyState title={t('physio.dashboard_page.no_pending_follow_ups')} description={t('physio.dashboard_page.every_open_case_has_a_recent_session')} size="compact" icon={CircleCheckIcon} />
            ) : (
              <DataTable
                columns={followUpColumns}
                rows={data?.follow_ups ?? []}
                rowKey={(row) => row.case_id}
                loading={dashboard.isPending}
              />
            )}
          </Subsection>
        </div>

        <aside className="flex flex-col gap-4 min-w-0">
          <ArtCard
            title={t('physio.dashboard_page.care_in_motion')}
            subtitle={t('physio.dashboard_page.care_in_motion_body')}
          />

          <Card title={t('physio.dashboard_page.quick_actions')} subtitle={t('physio.dashboard_page.jump_to_common_tasks')}>
            <List label={t('physio.dashboard_page.quick_actions')}>
              <ListRow leading={<UserPlusIcon />} title={<PanelLink to="/physio-dashboard/patients">{t('physio.dashboard_page.add_patient')}</PanelLink>} />
              <ListRow leading={<CalendarIcon />} title={<PanelLink to="/physio-dashboard/appointments">{t('physio.dashboard_page.schedule_appointment')}</PanelLink>} />
              <ListRow leading={<BellIcon />} title={<PanelLink to="/physio-dashboard/notifications">{t('physio.dashboard_page.notifications')}</PanelLink>} />
            </List>
          </Card>
        </aside>
      </div>
    </Page>
  );
}
