import type { ReactNode } from 'react';
import {
  BellIcon,
  CalendarDaysIcon,
  CalendarIcon,
  ChevronRightIcon,
  CircleAlertIcon,
  CircleCheckIcon,
  ClockIcon,
  Icon,
  UserPlusIcon,
  UsersIcon,
} from '@/components/common/icons';
import { ArtCard } from '@/components/common/ArtCard';
import { Avatar } from '@/components/common/Avatar';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { BoxList, BoxRow } from '@/components/common/BoxList';
import { ButtonLink } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { IconTile } from '@/components/common/IconTile';
import { Skeleton } from '@/components/common/Skeleton';
import { Stack } from '@/components/common/layout/layout';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import {
  usePhysioDashboard,
  type DashboardFollowUp,
  type DashboardRecentPatient,
  type DashboardScheduleRow,
  type PhysioDashboard,
} from '@/lib/api/physio/dashboard';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { Page } from '@/components/common/layout/Page';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

const PATIENTS = '/physio-dashboard/patients';
const APPOINTMENTS = '/physio-dashboard/appointments';
const NOTIFICATIONS = '/physio-dashboard/notifications';

/** Badge tone per appointment status (scheduled reads as the clinical accent, as on the Filament dashboard). */
const STATUS_TONE: Record<string, BadgeTone> = {
  scheduled: 'primary',
  completed: 'success',
  cancelled: 'neutral',
  missed: 'danger',
};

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

function profileHref(patient: DashboardRecentPatient): string {
  return `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patient.id)}`;
}

/** The accent "View all" link in a panel header, shown only when the panel holds a preview of a longer list. */
function ViewAllLink({ to }: { to: string }) {
  return (
    <PanelLink
      to={to}
      className="inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-sm px-2 py-1.5 text-xs font-semibold text-primary-ink transition-colors hover:bg-primary/12 focus-visible:shadow-focus focus-visible:outline-none motion-reduce:transition-none max-lg:min-h-11"
    >
      {t('physio.dashboard_page.view_all')}
      <Icon icon={ChevronRightIcon} mirrored />
    </PanelLink>
  );
}

function ScheduleRow({ row }: { row: DashboardScheduleRow }) {
  return (
    <BoxRow variant="rail">
      <span className="grid grid-cols-[3.25rem_minmax(0,1fr)] gap-3">
        <span className="text-[0.8125rem] font-bold leading-snug tabular-nums text-primary-ink">{row.time}</span>
        <span className="flex min-w-0 flex-col items-start gap-1.5">
          <span className="w-full truncate font-semibold text-foreground max-md:whitespace-normal max-md:[overflow-wrap:anywhere]" title={row.name}>
            {row.name}
          </span>
          <Badge tone={STATUS_TONE[row.status] ?? 'neutral'}>
            {row.type_label} · {row.status_label}
          </Badge>
        </span>
      </span>
    </BoxRow>
  );
}

/** Phones only (as on the Filament dashboard): the next scheduled visit, or a note that none are left today. */
function NextAppointment({ schedule }: { schedule: PhysioDashboard['schedule'] }) {
  if (schedule.next !== null) {
    return (
      <div className="hidden flex-col gap-1 rounded-sm border-s-[3px] border-s-primary bg-primary/12 p-3 text-[15px] text-foreground [overflow-wrap:anywhere] max-md:flex">
        <span className="text-xs font-semibold">{t('physio.dashboard_page.next_appointment_today')}</span>
        <strong>
          {schedule.next.time} · {schedule.next.name}
        </strong>
      </div>
    );
  }

  return schedule.done_for_today ? (
    <p className="mb-1 hidden text-sm text-muted-foreground max-md:block">{t('physio.dashboard_page.no_upcoming_appointments_left_today')}</p>
  ) : null;
}

function FollowUpRow({ row }: { row: DashboardFollowUp }) {
  const never = row.last_session_date === null;

  return (
    <BoxRow variant="muted">
      <span className="grid gap-3 @xl:grid-cols-[minmax(0,1fr)_auto_auto] @xl:items-center @xl:gap-4">
        <span className="flex min-w-0 items-center gap-3">
          <Avatar fallback={row.initials.toUpperCase()} tone="primary" />
          <span className="flex min-w-0 flex-1 flex-col gap-0.5">
            <span className="truncate font-semibold leading-snug text-foreground" title={row.patient_name}>
              {row.patient_name}
            </span>
            <span className="truncate text-xs text-muted-foreground" title={row.case_title}>
              {row.case_title}
            </span>
          </span>
        </span>
        <span className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5 @xl:flex-col @xl:flex-nowrap @xl:items-end @xl:gap-1">
          <Badge tone={never ? 'danger' : 'warning'}>
            {never ? <CircleAlertIcon aria-hidden="true" /> : <ClockIcon aria-hidden="true" />}
            {never ? t('physio.dashboard_page.never') : t('physio.dashboard_page.days_ago', { count: row.days_since_last_session ?? 0 })}
          </Badge>
          <span className="truncate text-xs text-muted-foreground @xl:text-end">
            {never ? t('physio.dashboard_page.no_sessions_recorded') : t('physio.dashboard_page.last_session_on', { date: row.last_session_date ?? '' })}
          </span>
        </span>
        <span className="grid @xl:justify-self-end">
          <ButtonLink to={caseHref(row)} variant="soft" size="sm">
            {t('physio.dashboard_page.view_case')}
          </ButtonLink>
        </span>
      </span>
    </BoxRow>
  );
}

function RecentPatientRow({ patient }: { patient: DashboardRecentPatient }) {
  return (
    <BoxRow variant="muted" leading={<Avatar fallback={patient.initials} tone="primary" />} trailing={<ButtonLink to={profileHref(patient)} variant="soft" size="sm">{t('physio.dashboard_page.view')}</ButtonLink>}>
      <span className="block truncate text-base font-semibold text-foreground" title={patient.name}>
        {patient.name}
      </span>
    </BoxRow>
  );
}

/** One slot of the dashboard grid; `order` is the phone reading order, when the two columns dissolve into one. */
function Slot({ order, className = '', children }: { order: string; className?: string; children: ReactNode }) {
  return <div className={`min-w-0 ${order} ${className}`}>{children}</div>;
}

export function PhysioDashboardPage() {
  usePageMeta({ title: t('physio.dashboard_page.dashboard') });
  const dashboard = usePhysioDashboard();
  const data = dashboard.data;
  const loading = dashboard.isPending;

  if (dashboard.isError && data === undefined) {
    return (
      <Page>
        <ErrorState onRetry={() => void dashboard.refetch()} retrying={dashboard.isFetching} />
      </Page>
    );
  }

  return (
    <Page>
      {/*
        Desktop: hero and metrics across, then the schedule and follow-ups beside the rail (art, quick actions, recent patients).
        Phones (below md): the columns dissolve (display: contents) and `order` sets one reading order:
        hero, schedule, Care in motion, quick actions, follow-ups, metrics, recent patients.
      */}
      <div className="grid grid-cols-1 gap-6 max-md:gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(17.5rem,21rem)] lg:gap-x-5">
        <Slot order="max-md:order-1" className="lg:col-span-2">
          <PageHeader
            heading={loading || data === undefined ? <span className="inline-block w-64 max-w-full align-middle" aria-hidden="true"><Skeleton width="lg" /></span> : data.greeting}
            subtitle={t('physio.dashboard_page.ready_to_help_your_patients_today')}
          />
        </Slot>

        <Slot order="max-md:order-6" className="lg:col-span-2">
          <section className="flex flex-col gap-3" aria-labelledby="physio-dashboard-stats-heading">
            <h2 id="physio-dashboard-stats-heading" className="m-0 text-[0.72rem] font-bold uppercase tracking-[0.08em] text-muted-foreground">
              {t('physio.dashboard_page.key_metrics')}
            </h2>
            <StatGrid variant="strip">
              <StatCard variant="plain" loading={loading} label={t('physio.dashboard_page.today_s_appointments')} value={(data?.stats.today ?? 0).toLocaleString()} hint={t('physio.dashboard_page.all_statuses')} icon={<CalendarDaysIcon />} />
              <StatCard variant="plain" loading={loading} label={t('physio.dashboard_page.upcoming_sessions')} value={(data?.stats.remaining_week ?? 0).toLocaleString()} hint={t('physio.dashboard_page.this_week')} icon={<ClockIcon />} />
              <StatCard variant="plain" loading={loading} label={t('physio.dashboard_page.open_cases')} value={(data?.stats.open_cases ?? 0).toLocaleString()} hint={t('physio.dashboard_page.under_your_care')} icon={<UsersIcon />} />
            </StatGrid>
          </section>
        </Slot>

        <div className="flex min-w-0 flex-col gap-5 max-md:contents">
          <Slot order="max-md:order-2">
            <Card
              divided={false}
              title={t('physio.dashboard_page.today_s_schedule')}
              subtitle={t('physio.dashboard_page.appointments_for_today')}
              headerActions={data?.schedule.has_more ? <ViewAllLink to={APPOINTMENTS} /> : undefined}
            >
              {loading || data === undefined ? (
                <CardPlaceholder />
              ) : (
                <div className="flex flex-col gap-2">
                  <NextAppointment schedule={data.schedule} />
                  {data.schedule.rows.length === 0 ? (
                    <EmptyState title={t('physio.dashboard_page.no_appointments_today')} description={t('physio.dashboard_page.your_schedule_is_clear_for_today')} size="compact" icon={CalendarDaysIcon} />
                  ) : (
                    <BoxList label={t('physio.dashboard_page.today_s_schedule')}>
                      {data.schedule.rows.map((row) => (
                        <ScheduleRow key={row.id} row={row} />
                      ))}
                    </BoxList>
                  )}
                </div>
              )}
            </Card>
          </Slot>

          <Slot order="max-md:order-5">
            <Card divided={false} title={t('physio.dashboard_page.pending_follow_ups')} subtitle={t('physio.dashboard_page.open_cases_without_a_session_in_more_than')}>
              {loading || data === undefined ? (
                <CardPlaceholder />
              ) : data.follow_ups.length === 0 ? (
                <EmptyState title={t('physio.dashboard_page.no_pending_follow_ups')} description={t('physio.dashboard_page.every_open_case_has_a_recent_session')} size="compact" icon={CircleCheckIcon} />
              ) : (
                <div className="@container">
                  <BoxList label={t('physio.dashboard_page.pending_follow_ups')}>
                    {data.follow_ups.map((row) => (
                      <FollowUpRow key={row.case_id} row={row} />
                    ))}
                  </BoxList>
                </div>
              )}
            </Card>
          </Slot>
        </div>

        <aside className="flex min-w-0 flex-col gap-5 max-md:contents">
          <Slot order="max-md:order-3">
            <ArtCard title={t('physio.dashboard_page.care_in_motion')} subtitle={t('physio.dashboard_page.care_in_motion_body')} />
          </Slot>

          <Slot order="max-md:order-4">
            <Card divided={false} title={t('physio.dashboard_page.quick_actions')} subtitle={t('physio.dashboard_page.jump_to_common_tasks')}>
              <nav aria-label={t('physio.dashboard_page.quick_actions')}>
                <BoxList>
                  <BoxRow variant="muted" to={PATIENTS} tone="accent" chevron leading={<IconTile variant="outline"><UserPlusIcon /></IconTile>}>
                    {t('physio.dashboard_page.add_patient')}
                  </BoxRow>
                  <BoxRow variant="muted" to={APPOINTMENTS} chevron leading={<IconTile variant="outline"><CalendarIcon /></IconTile>}>
                    {t('physio.dashboard_page.schedule_appointment')}
                  </BoxRow>
                  <BoxRow variant="muted" to={NOTIFICATIONS} chevron leading={<IconTile variant="outline"><BellIcon /></IconTile>}>
                    {t('physio.dashboard_page.notifications')}
                  </BoxRow>
                </BoxList>
              </nav>
            </Card>
          </Slot>

          <Slot order="max-md:order-7">
            <Card
              divided={false}
              title={t('physio.dashboard_page.recent_patients')}
              subtitle={t('physio.dashboard_page.patients_you_ve_seen_recently')}
              headerActions={data?.recent_patients.has_more ? <ViewAllLink to={PATIENTS} /> : undefined}
            >
              {loading || data === undefined ? (
                <CardPlaceholder />
              ) : data.recent_patients.rows.length === 0 ? (
                <EmptyState
                  title={t('physio.dashboard_page.no_patients_yet')}
                  description={t('physio.dashboard_page.add_your_first_patient_to_get_started')}
                  size="compact"
                  icon={UsersIcon}
                  action={<ButtonLink to={PATIENTS} size="sm">{t('physio.dashboard_page.add_your_first_patient')}</ButtonLink>}
                />
              ) : (
                <BoxList label={t('physio.dashboard_page.recent_patients')}>
                  {data.recent_patients.rows.map((patient) => (
                    <RecentPatientRow key={patient.id} patient={patient} />
                  ))}
                </BoxList>
              )}
            </Card>
          </Slot>
        </aside>
      </div>
    </Page>
  );
}
