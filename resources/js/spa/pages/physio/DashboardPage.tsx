import { useQuery } from '@tanstack/react-query';
import {
  BellIcon,
  CalendarDaysIcon,
  CalendarIcon,
  CheckCircleIcon,
  ClockIcon,
  ExclamationCircleIcon,
  UserPlusIcon,
  UsersIcon,
} from '@/components/common/icons';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { List, ListRow } from '@/components/common/List';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';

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
  const dashboard = useQuery({
    queryKey: queryKeys.physio.dashboard,
    queryFn: async () => (await api.get<DashboardPayload>('/physio/dashboard')).data,
  });
  const data = dashboard.data;

  return (
    <Page>
      <PageHeader title={data?.greeting ?? 'Welcome back'} subtitle="Ready to help your patients today?" />
      <StatGrid>
        <StatCard label="Today's appointments" value={(data?.stats.today ?? 0).toLocaleString()} delta="All statuses" icon={<CalendarDaysIcon />} />
        <StatCard label="Upcoming sessions" value={(data?.stats.remaining_week ?? 0).toLocaleString()} delta="This week" tone="success" icon={<ClockIcon />} />
        <StatCard label="Open cases" value={(data?.stats.open_cases ?? 0).toLocaleString()} delta="Under your care" icon={<UsersIcon />} />
      </StatGrid>
      <div className="grid gap-4 lg:grid-cols-2">
        <Card
          title="Today's schedule"
          subtitle="Appointments for today."
          actions={data?.schedule.has_more ? <PanelLink to="/physio-dashboard/appointments">View all</PanelLink> : undefined}
        >
          {data?.schedule.next ? <p>Next: <strong>{data.schedule.next.time} · {data.schedule.next.name}</strong></p> : null}
          {data?.schedule.done_for_today ? <p>No upcoming appointments left today.</p> : null}
          {data && data.schedule.rows.length === 0 ? (
            <EmptyState title="No appointments today" description="Your schedule is clear for today." size="compact" icon={CalendarDaysIcon} />
          ) : (
            <List label="Today's appointments">
              {data?.schedule.rows.map((row) => (
                <ListRow key={row.id} title={row.name} meta={`${row.time} · ${row.type_label}`} trailing={<Badge>{row.status_label}</Badge>} />
              ))}
            </List>
          )}
        </Card>
        <Card title="Pending follow-ups" subtitle="Open cases without a session in more than 30 days.">
          {data && data.follow_ups.length === 0 ? (
            <EmptyState title="No pending follow-ups" description="Every open case has a recent session." size="compact" icon={CheckCircleIcon} />
          ) : (
            <List label="Pending follow-ups">
              {data?.follow_ups.map((followUp) => (
                <ListRow
                  key={followUp.case_id}
                  leading={<Avatar fallback={followUp.initials.toUpperCase()} />}
                  title={<PanelLink to={`/physio-dashboard/patients/case?patient_id=${encodeURIComponent(followUp.patient_id)}&case_id=${encodeURIComponent(followUp.case_id)}`}>{followUp.patient_name}</PanelLink>}
                  meta={`${followUp.case_title} · ${followUp.last_session_date ? `Last session ${followUp.last_session_date}` : 'No sessions recorded'}`}
                  trailing={<Badge tone={followUp.last_session_date === null ? 'danger' : 'warning'}>{followUp.last_session_date === null ? <><ExclamationCircleIcon /> Never</> : `${followUp.days_since_last_session} days ago`}</Badge>}
                />
              ))}
            </List>
          )}
        </Card>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <Card title="Quick actions" subtitle="Jump to common tasks.">
          <List label="Quick actions">
            <ListRow leading={<UserPlusIcon />} title={<PanelLink to="/physio-dashboard/patients">Add patient</PanelLink>} />
            <ListRow leading={<CalendarIcon />} title={<PanelLink to="/physio-dashboard/appointments">Schedule appointment</PanelLink>} />
            <ListRow leading={<BellIcon />} title={<PanelLink to="/physio-dashboard/notifications">Notifications</PanelLink>} />
          </List>
        </Card>
        <Card
          title="Recent patients"
          subtitle="Patients you've seen recently."
          actions={data?.recent_patients.has_more ? <PanelLink to="/physio-dashboard/patients">View all</PanelLink> : undefined}
        >
          {data && data.recent_patients.rows.length === 0 ? (
            <EmptyState title="No patients yet" description="Add your first patient to get started." size="compact" icon={UsersIcon} actions={<PanelLink to="/physio-dashboard/patients">Add your first patient</PanelLink>} />
          ) : (
            <List label="Recent patients">
              {data?.recent_patients.rows.map((patient) => (
                <ListRow
                  key={patient.id}
                  leading={<Avatar fallback={patient.initials} />}
                  title={patient.name}
                  trailing={<PanelLink to={`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patient.id)}`}>View</PanelLink>}
                />
              ))}
            </List>
          )}
        </Card>
      </div>
    </Page>
  );
}
