import { useQuery } from '@tanstack/react-query';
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
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { List, ListRow } from '@/components/common/List';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

type ScheduleRow = {
  id: string;
  time: string;
  name: string;
  type_label: string;
  status: string;
  status_label: string;
};

type FollowUp = {
  patient_id: string;
  case_id: string;
  patient_name: string;
  initials: string;
  case_title: string;
  last_session_date: string | null;
  days_since_last_session: number | null;
};

type DashboardPayload = {
  greeting: string;
  stats: { today: number; remaining_week: number; open_cases: number };
  schedule: {
    has_more: boolean;
    next: { time: string; name: string } | null;
    done_for_today: boolean;
    rows: ScheduleRow[];
  };
  follow_ups: FollowUp[];
  recent_patients: { has_more: boolean; rows: { id: string; name: string; initials: string }[] };
};

export function PhysioDashboardPage() {
  usePageMeta({ title: t('physio.dashboard_page.dashboard') });
  const dashboard = useQuery({
    queryKey: queryKeys.physio.dashboard,
    queryFn: async () => (await api.get<DashboardPayload>('/physio/dashboard')).data,
  });
  const data = dashboard.data;
  const header = <PageHeader title={data?.greeting ?? t('physio.dashboard_page.welcome_back')} subtitle={t('physio.dashboard_page.ready_to_help_your_patients_today')} />;

  if (dashboard.isError && data === undefined) {
    return (
      <Page>
        {header}
        <ErrorState onRetry={() => void dashboard.refetch()} retrying={dashboard.isFetching} />
      </Page>
    );
  }

  return (
    <Page>
      {header}
      <StatGrid>
        <StatCard loading={dashboard.isPending} label={t('physio.dashboard_page.today_s_appointments')} value={(data?.stats.today ?? 0).toLocaleString()} delta={t('physio.dashboard_page.all_statuses')} icon={<CalendarDaysIcon />} />
        <StatCard loading={dashboard.isPending} label={t('physio.dashboard_page.upcoming_sessions')} value={(data?.stats.remaining_week ?? 0).toLocaleString()} delta={t('physio.dashboard_page.this_week')} tone="success" icon={<ClockIcon />} />
        <StatCard loading={dashboard.isPending} label={t('physio.dashboard_page.open_cases')} value={(data?.stats.open_cases ?? 0).toLocaleString()} delta={t('physio.dashboard_page.under_your_care')} icon={<UsersIcon />} />
      </StatGrid>
      <div className="grid gap-4 lg:grid-cols-2">
        <Card
          title={t('physio.dashboard_page.today_s_schedule')}
          subtitle={t('physio.dashboard_page.appointments_for_today')}
          actions={data?.schedule.has_more ? <PanelLink to="/physio-dashboard/appointments">{t('physio.dashboard_page.view_all')}</PanelLink> : undefined}
        >
          {data?.schedule.next ? <p>{t('physio.dashboard_page.next')}<strong>{data.schedule.next.time} · {data.schedule.next.name}</strong></p> : null}
          {data?.schedule.done_for_today ? <p>{t('physio.dashboard_page.no_upcoming_appointments_left_today')}</p> : null}
          {data && data.schedule.rows.length === 0 ? (
            <EmptyState title={t('physio.dashboard_page.no_appointments_today')} description={t('physio.dashboard_page.your_schedule_is_clear_for_today')} size="compact" icon={CalendarDaysIcon} />
          ) : (
            <List label={t('physio.dashboard_page.today_s_appointments')}>
              {data?.schedule.rows.map((row) => (
                <ListRow key={row.id} title={row.name} meta={`${row.time} · ${row.type_label}`} trailing={<Badge>{row.status_label}</Badge>} />
              ))}
            </List>
          )}
        </Card>
        <Card title={t('physio.dashboard_page.pending_follow_ups')} subtitle={t('physio.dashboard_page.open_cases_without_a_session_in_more_than')}>
          {data && data.follow_ups.length === 0 ? (
            <EmptyState title={t('physio.dashboard_page.no_pending_follow_ups')} description={t('physio.dashboard_page.every_open_case_has_a_recent_session')} size="compact" icon={CircleCheckIcon} />
          ) : (
            <List label={t('physio.dashboard_page.pending_follow_ups')}>
              {data?.follow_ups.map((followUp) => (
                <ListRow
                  key={followUp.case_id}
                  leading={<Avatar fallback={followUp.initials.toUpperCase()} />}
                  title={<PanelLink to={`/physio-dashboard/patients/case?patient_id=${encodeURIComponent(followUp.patient_id)}&case_id=${encodeURIComponent(followUp.case_id)}`}>{followUp.patient_name}</PanelLink>}
                  meta={`${followUp.case_title} · ${followUp.last_session_date ? `Last session ${followUp.last_session_date}` : 'No sessions recorded'}`}
                  trailing={<Badge tone={followUp.last_session_date === null ? 'danger' : 'warning'}>{followUp.last_session_date === null ? <><CircleAlertIcon />{t('physio.dashboard_page.never')}</> : `${followUp.days_since_last_session} days ago`}</Badge>}
                />
              ))}
            </List>
          )}
        </Card>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <Card title={t('physio.dashboard_page.quick_actions')} subtitle={t('physio.dashboard_page.jump_to_common_tasks')}>
          <List label={t('physio.dashboard_page.quick_actions')}>
            <ListRow leading={<UserPlusIcon />} title={<PanelLink to="/physio-dashboard/patients">{t('physio.dashboard_page.add_patient')}</PanelLink>} />
            <ListRow leading={<CalendarIcon />} title={<PanelLink to="/physio-dashboard/appointments">{t('physio.dashboard_page.schedule_appointment')}</PanelLink>} />
            <ListRow leading={<BellIcon />} title={<PanelLink to="/physio-dashboard/notifications">{t('physio.dashboard_page.notifications')}</PanelLink>} />
          </List>
        </Card>
        <Card
          title={t('physio.dashboard_page.recent_patients')}
          subtitle={t('physio.dashboard_page.patients_you_ve_seen_recently')}
          actions={data?.recent_patients.has_more ? <PanelLink to="/physio-dashboard/patients">{t('physio.dashboard_page.view_all')}</PanelLink> : undefined}
        >
          {data && data.recent_patients.rows.length === 0 ? (
            <EmptyState title={t('physio.dashboard_page.no_patients_yet')} description={t('physio.dashboard_page.add_your_first_patient_to_get_started')} size="compact" icon={UsersIcon} actions={<PanelLink to="/physio-dashboard/patients">{t('physio.dashboard_page.add_your_first_patient')}</PanelLink>} />
          ) : (
            <List label={t('physio.dashboard_page.recent_patients')}>
              {data?.recent_patients.rows.map((patient) => (
                <ListRow
                  key={patient.id}
                  leading={<Avatar fallback={patient.initials} />}
                  title={patient.name}
                  trailing={<PanelLink to={`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patient.id)}`}>{t('physio.dashboard_page.view')}</PanelLink>}
                />
              ))}
            </List>
          )}
        </Card>
      </div>
    </Page>
  );
}
