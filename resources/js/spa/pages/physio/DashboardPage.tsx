import { useQuery } from '@tanstack/react-query';
import {
  BellIcon,
  CalendarDaysIcon,
  CalendarIcon,
  CheckCircleIcon,
  ChevronRightIcon,
  ClockIcon,
  ExclamationCircleIcon,
  UserPlusIcon,
  UsersIcon,
} from '@heroicons/react/24/outline';
import { EmptyState } from '../../components/ui/EmptyState';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { physioBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';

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
  usePageStyles({ bundles: physioBundleStyles('Dashboard') });
  const dashboard = useQuery({
    queryKey: queryKeys.physio.dashboard,
    queryFn: async () => (await api.get<DashboardPayload>('/physio/dashboard')).data,
  });
  const data = dashboard.data;

  return (
    <div className="physio-dashboard">
      <header className="physio-dashboard__hero">
        <div className="physio-dashboard__hero-copy">
          <h1 className="physio-dashboard__title">{data?.greeting ?? 'Welcome back'}</h1>
          <p className="physio-dashboard__subtitle">Ready to help your patients today?</p>
        </div>
      </header>

      <div className="physio-dashboard__workspace physio-dashboard__mid">
        <div className="physio-dashboard__main">
          <section className="physio-section-card physio-dashboard__panel physio-dashboard__schedule" aria-labelledby="physio-dashboard-schedule-heading">
            <div className="physio-dashboard__panel-head">
              <div className="physio-section-card__head">
                <h2 id="physio-dashboard-schedule-heading" className="physio-section-card__title">Today&apos;s schedule</h2>
                <p className="physio-section-card__subtitle">Appointments for today.</p>
              </div>
              {data?.schedule.has_more && (
                <PanelLink to="/physio-dashboard/appointments" className="physio-dashboard__panel-link">
                  View all
                  <ChevronRightIcon className="physio-dashboard__panel-link-icon" />
                </PanelLink>
              )}
            </div>
            <div className="physio-dashboard__panel-body">
              {data?.schedule.next && (
                <div className="physio-dashboard__next">
                  <span className="physio-dashboard__next-label">Next appointment today</span>
                  <strong>{data.schedule.next.time} · {data.schedule.next.name}</strong>
                </div>
              )}
              {data?.schedule.done_for_today && <p className="physio-dashboard__next-note">No upcoming appointments left today.</p>}
              {data && data.schedule.rows.length === 0 && (
                <EmptyState title="No appointments today" description="Your schedule is clear for today." size="compact" icon={CalendarDaysIcon} />
              )}
              {data?.schedule.rows.map((row) => (
                <div className="physio-dashboard__schedule-item" key={row.id}>
                  <span className="physio-dashboard__schedule-time">{row.time}</span>
                  <div className="physio-dashboard__schedule-body">
                    <span className="physio-dashboard__schedule-patient" title={row.name}>{row.name}</span>
                    <span className={`physio-dashboard__badge physio-dashboard__badge--${row.status}`}>
                      {row.type_label} · {row.status_label}
                    </span>
                  </div>
                </div>
              ))}
            </div>
          </section>

          <section className="physio-section-card physio-dashboard__panel physio-dashboard__follow-ups" aria-labelledby="physio-dashboard-follow-ups-heading">
            <div className="physio-section-card__head">
              <h2 id="physio-dashboard-follow-ups-heading" className="physio-section-card__title">Pending follow-ups</h2>
              <p className="physio-section-card__subtitle">Open cases without a session in more than 30 days.</p>
            </div>
            <div className="physio-dashboard__panel-body">
              {data && data.follow_ups.length === 0 && (
                <EmptyState title="No pending follow-ups" description="Every open case has a recent session." size="compact" icon={CheckCircleIcon} />
              )}
              {data?.follow_ups.map((followUp) => (
                <article className="physio-dashboard__follow-up-item" key={followUp.case_id}>
                  <div className="physio-dashboard__follow-up-main">
                    <span className="physio-dashboard__patient-avatar" aria-hidden="true">{followUp.initials.toUpperCase()}</span>
                    <div className="physio-dashboard__follow-up-content">
                      <span className="physio-dashboard__follow-up-patient" title={followUp.patient_name}>{followUp.patient_name}</span>
                      <span className="physio-dashboard__follow-up-case" title={followUp.case_title}>{followUp.case_title}</span>
                    </div>
                  </div>
                  <div className="physio-dashboard__follow-up-meta">
                    {followUp.last_session_date === null ? (
                      <>
                        <span className="physio-dashboard__follow-up-badge physio-dashboard__follow-up-badge--critical">
                          <ExclamationCircleIcon className="size-3.5" />
                          Never
                        </span>
                        <span className="physio-dashboard__follow-up-detail">No sessions recorded</span>
                      </>
                    ) : (
                      <>
                        <span className="physio-dashboard__follow-up-badge physio-dashboard__follow-up-badge--warning">
                          <ClockIcon className="size-3.5" />
                          {followUp.days_since_last_session} days ago
                        </span>
                        <span className="physio-dashboard__follow-up-detail">Last session {followUp.last_session_date}</span>
                      </>
                    )}
                  </div>
                  <PanelLink
                    to={`/physio-dashboard/patients/case?patient_id=${encodeURIComponent(followUp.patient_id)}&case_id=${encodeURIComponent(followUp.case_id)}`}
                    className="physio-dashboard__patient-link"
                  >
                    View case
                  </PanelLink>
                </article>
              ))}
            </div>
          </section>
        </div>

        <section className="physio-dashboard__metrics" aria-labelledby="physio-dashboard-stats-heading">
          <h2 id="physio-dashboard-stats-heading" className="physio-dashboard__section-label">Key metrics</h2>
          <div className="physio-dashboard__stats">
            <article className="physio-dashboard__stat">
              <div className="physio-dashboard__stat-head">
                <p className="physio-dashboard__stat-label">Today&apos;s appointments</p>
                <span className="physio-dashboard__stat-icon" aria-hidden="true"><CalendarDaysIcon className="size-4" /></span>
              </div>
              <p className="physio-dashboard__stat-value">{(data?.stats.today ?? 0).toLocaleString()}</p>
              <p className="physio-dashboard__stat-meta">All statuses</p>
            </article>
            <article className="physio-dashboard__stat">
              <div className="physio-dashboard__stat-head">
                <p className="physio-dashboard__stat-label">Upcoming sessions</p>
                <span className="physio-dashboard__stat-icon physio-dashboard__stat-icon--success" aria-hidden="true"><ClockIcon className="size-4" /></span>
              </div>
              <p className="physio-dashboard__stat-value">{(data?.stats.remaining_week ?? 0).toLocaleString()}</p>
              <p className="physio-dashboard__stat-meta">This week</p>
            </article>
            <article className="physio-dashboard__stat">
              <div className="physio-dashboard__stat-head">
                <p className="physio-dashboard__stat-label">Open cases</p>
                <span className="physio-dashboard__stat-icon" aria-hidden="true"><UsersIcon className="size-4" /></span>
              </div>
              <p className="physio-dashboard__stat-value">{(data?.stats.open_cases ?? 0).toLocaleString()}</p>
              <p className="physio-dashboard__stat-meta">Under your care</p>
            </article>
          </div>
        </section>

        <aside className="physio-dashboard__rail physio-dashboard__actions">
          <section className="physio-section-card physio-dashboard__panel physio-dashboard__quick-panel" aria-labelledby="physio-dashboard-quick-heading">
            <div className="physio-section-card__head">
              <h2 id="physio-dashboard-quick-heading" className="physio-section-card__title">Quick actions</h2>
              <p className="physio-section-card__subtitle">Jump to common tasks.</p>
            </div>
            <nav className="physio-dashboard__quick-grid" aria-label="Quick actions">
              <PanelLink to="/physio-dashboard/patients" className="physio-dashboard__quick-link physio-dashboard__quick-link--patient">
                <span className="physio-dashboard__quick-icon" aria-hidden="true"><UserPlusIcon /></span>
                <span className="physio-dashboard__quick-label">Add patient</span>
                <span className="physio-dashboard__quick-chevron" aria-hidden="true"><ChevronRightIcon /></span>
              </PanelLink>
              <PanelLink to="/physio-dashboard/appointments" className="physio-dashboard__quick-link physio-dashboard__quick-link--schedule">
                <span className="physio-dashboard__quick-icon" aria-hidden="true"><CalendarIcon /></span>
                <span className="physio-dashboard__quick-label">Schedule appointment</span>
                <span className="physio-dashboard__quick-chevron" aria-hidden="true"><ChevronRightIcon /></span>
              </PanelLink>
              <PanelLink to="/physio-dashboard/notifications" className="physio-dashboard__quick-link physio-dashboard__quick-link--notifications">
                <span className="physio-dashboard__quick-icon" aria-hidden="true"><BellIcon /></span>
                <span className="physio-dashboard__quick-label">Notifications</span>
                <span className="physio-dashboard__quick-chevron" aria-hidden="true"><ChevronRightIcon /></span>
              </PanelLink>
            </nav>
          </section>

          <section className="physio-section-card physio-dashboard__panel physio-dashboard__recent-panel" aria-labelledby="physio-dashboard-patients-heading">
            <div className="physio-dashboard__panel-head">
              <div className="physio-section-card__head">
                <h2 id="physio-dashboard-patients-heading" className="physio-section-card__title">Recent patients</h2>
                <p className="physio-section-card__subtitle">Patients you&apos;ve seen recently.</p>
              </div>
              {data?.recent_patients.has_more && (
                <PanelLink to="/physio-dashboard/patients" className="physio-dashboard__panel-link">
                  View all
                  <ChevronRightIcon className="physio-dashboard__panel-link-icon" />
                </PanelLink>
              )}
            </div>
            <div className="physio-dashboard__panel-body">
              {data && data.recent_patients.rows.length === 0 && (
                <EmptyState
                  title="No patients yet"
                  description="Add your first patient to get started."
                  size="compact"
                  icon={UsersIcon}
                  actions={<PanelLink to="/physio-dashboard/patients">Add your first patient</PanelLink>}
                />
              )}
              {data?.recent_patients.rows.map((patient) => (
                <div className="physio-dashboard__patient-item" key={patient.id}>
                  <span className="physio-dashboard__patient-avatar" aria-hidden="true">{patient.initials}</span>
                  <span className="physio-dashboard__patient-name" title={patient.name}>{patient.name}</span>
                  <PanelLink
                    to={`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patient.id)}`}
                    className="physio-dashboard__patient-link"
                  >
                    View
                  </PanelLink>
                </div>
              ))}
            </div>
          </section>
        </aside>
      </div>
    </div>
  );
}
