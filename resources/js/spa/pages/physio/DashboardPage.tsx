import { useState, type ReactNode } from 'react';
import {
  BellIcon,
  CalendarDaysIcon,
  CalendarIcon,
  ChevronRightIcon,
  CircleAlertIcon,
  CircleCheckIcon,
  ClockIcon,
  FolderIcon,
  Icon,
  PlusIcon,
  UserPlusIcon,
  UsersIcon,
} from '@/components/common/icons';
import type { IconComponent } from '@/components/common/icons/registry';
import { Avatar } from '@/components/common/Avatar';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { ButtonLink } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Skeleton } from '@/components/common/Skeleton';
import { Skeleton as UiSkeleton } from '@/components/ui/skeleton';
import { useWriteLock } from '@/components/common/readOnly';
import {
  usePhysioDashboard,
  type DashboardFollowUp,
  type DashboardRecentPatient,
  type DashboardScheduleRow,
} from '@/lib/api/physio/dashboard';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { chainText, STATUS_KEYS } from './appointments/appointmentDetail';
import { Page } from '@/components/common/layout/Page';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { formatNumber } from '@/lib/format';
import { intlLocale } from '@/lib/dates/format';
import { cn } from '@/lib/cn';
import { Ltr } from '@/components/common/Ltr';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t, tChoice } from '@/lib/i18n/t';
import type { Locale } from '@/lib/i18n/translator';

const PATIENTS = '/physio-dashboard/patients';
const APPOINTMENTS = '/physio-dashboard/appointments';
const NOTIFICATIONS = '/physio-dashboard/notifications';
/** Bump ?v= whenever the art changes: /Images is served with a 7-day cache. */
const HERO_ART = '/Images/theralink-hero.svg?v=4';
const HERO_ART_AR = '/Images/theralink-hero-ar.svg?v=2';

/** The server caps follow-ups at five and sends no total, so five means "at least five". */
const FOLLOW_UP_CAP = 5;
const FOLLOW_UPS_PREVIEW = 3;

/** Badge tone per appointment status (scheduled reads as the clinical accent, as on the Filament dashboard). */
const STATUS_TONE: Record<string, BadgeTone> = {
  scheduled: 'primary',
  completed: 'success',
  cancelled: 'neutral',
  missed: 'danger',
};

/** Icon tile tint per key number: appointments = primary, sessions = success, cases = navy. */
type KeyTone = 'appointments' | 'sessions' | 'cases';
const KEY_TONE: Record<KeyTone, string> = {
  appointments: 'bg-primary/12 text-primary',
  sessions: 'bg-success/12 text-success',
  cases: 'bg-primary-ink/12 text-primary-ink',
};
const KEY_ACCENT: Record<KeyTone, string> = {
  appointments: 'border-s-primary',
  sessions: 'border-s-success',
  cases: 'border-s-primary-ink',
};

/** One row style for every linked person row (follow-ups, recent patients). */
const LINK_ROW_CLASS =
  'flex min-h-11 items-center gap-3 rounded-md px-3 py-2 no-underline transition-colors hover:bg-muted/60 focus-visible:shadow-focus focus-visible:outline-none motion-reduce:transition-none';

function caseHref(followUp: DashboardFollowUp): string {
  return `/physio-dashboard/patients/case?patient_id=${encodeURIComponent(followUp.patient_id)}&case_id=${encodeURIComponent(followUp.case_id)}`;
}

function profileHref(patient: DashboardRecentPatient): string {
  return `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patient.id)}`;
}

/** First letters of the first two words of a name, uppercase. */
function initialsOf(name: string): string {
  return name
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((word) => Array.from(word)[0] ?? '')
    .join('')
    .toUpperCase();
}

/** The accent "View all" link in a panel header. */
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

/** Placeholder rows (avatar circle + bar) while the dashboard loads; nothing a person could read as a result. */
function RowsPlaceholder() {
  return (
    <div aria-hidden="true" className="-mx-3 flex flex-col gap-1">
      {[0, 1, 2].map((index) => (
        <div key={index} className="flex min-h-11 items-center gap-3 px-3 py-2">
          <UiSkeleton className="size-8 shrink-0 rounded-full" />
          <div className="min-w-0 flex-1">
            <Skeleton width="lg" />
          </div>
        </div>
      ))}
    </div>
  );
}

function ScheduleItem({ row, isNext }: { row: DashboardScheduleRow; isNext: boolean }) {
  const quiet = row.status === 'completed' || row.status === 'cancelled';

  return (
    <li
      aria-current={isNext ? 'true' : undefined}
      className={cn('flex min-h-11 items-center gap-3 rounded-md px-3 py-2', isNext && 'bg-primary/8 ring-1 ring-inset ring-primary/30')}
    >
      <span className={cn('w-11 shrink-0 sm:w-12 text-sm font-semibold tabular-nums', quiet ? 'text-muted-foreground' : 'text-foreground')}>
        <Ltr>{row.time}</Ltr>
      </span>
      <span className="max-sm:hidden"><Avatar size="sm" tone="auto" seed={row.name} fallback={initialsOf(row.name)} /></span>
      <span className="flex min-w-0 flex-1 flex-col">
        <span dir="auto" className={cn('truncate font-medium', quiet && 'text-muted-foreground')} title={row.name}>
          {row.name}
        </span>
        <span dir="auto" className="truncate text-xs text-muted-foreground">
          {row.type_label}
        </span>
      </span>
      <span className="flex shrink-0 flex-col items-end gap-1 sm:flex-row sm:items-center sm:gap-2">
        {isNext ? <Badge tone="primary">{t('physio.dashboard_page.up_next')}</Badge> : null}
        <Badge tone={STATUS_TONE[row.status] ?? 'neutral'}>{chainText(STATUS_KEYS, row.status, row.status_label)}</Badge>
      </span>
    </li>
  );
}

function FollowUpItem({ row }: { row: DashboardFollowUp }) {
  const never = row.last_session_date === null;
  const untitledCase = t('physio.patients_patient_profile_page.untitled_case');

  return (
    <li>
      <PanelLink to={caseHref(row)} className={LINK_ROW_CLASS}>
        <Avatar size="sm" tone="auto" seed={row.patient_name} fallback={row.initials.toUpperCase()} />
        <span className="flex min-w-0 flex-1 flex-col">
          <span dir="auto" className="truncate font-medium text-foreground" title={row.patient_name}>
            {row.patient_name}
          </span>
          <span className="flex items-center gap-2">
            <span dir="auto" className="min-w-0 flex-1 truncate text-xs text-muted-foreground" title={row.case_title ?? untitledCase}>
              {row.case_title ?? untitledCase}
            </span>
            <span className="shrink-0">
              <Badge tone="warning">
                {never ? <CircleAlertIcon aria-hidden="true" /> : <ClockIcon aria-hidden="true" />}
                {never ? t('physio.dashboard_page.never') : tChoice('physio.dashboard_page.days_ago', row.days_since_last_session ?? 0)}
              </Badge>
            </span>
          </span>
        </span>
        <span className="inline-flex shrink-0 text-muted-foreground">
          <Icon icon={ChevronRightIcon} mirrored />
        </span>
      </PanelLink>
    </li>
  );
}

function RecentPatientItem({ patient }: { patient: DashboardRecentPatient }) {
  return (
    <li>
      <PanelLink to={profileHref(patient)} className={LINK_ROW_CLASS}>
        <Avatar size="sm" tone="auto" seed={patient.name} fallback={patient.initials} />
        <span dir="auto" className="min-w-0 flex-1 truncate font-medium text-foreground" title={patient.name}>
          {patient.name}
        </span>
        <span className="inline-flex shrink-0 text-muted-foreground">
          <Icon icon={ChevronRightIcon} mirrored />
        </span>
      </PanelLink>
    </li>
  );
}

/** Today's date for the hero eyebrow, in the app locale ("Monday, November 16" / "الاثنين، ١٦ نوفمبر"), and its ISO day for `<time>`. */
function today(locale: Locale): { label: string; iso: string } {
  const now = new Date();
  const pad = (value: number) => String(value).padStart(2, '0');

  return {
    label: new Intl.DateTimeFormat(intlLocale(locale), { weekday: 'long', day: 'numeric', month: 'long' }).format(now),
    iso: `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`,
  };
}

/** The API's greeting is English for compatibility; translate its stable prefix while preserving the therapist's name. */
function localizedGreeting(greeting: string, locale: Locale): string {
  if (locale === 'en') return greeting;
  const doctor = greeting.match(/^Welcome back, Dr\.\s+(.+)$/i);
  if (doctor) return t('physio.dashboard_page.welcome_back_dr', { name: doctor[1] });
  const named = greeting.match(/^Welcome back,\s+(.+)$/i);
  if (named) return t('physio.dashboard_page.welcome_back_name', { name: named[1] });
  return greeting === 'Welcome back' ? t('physio.dashboard_page.welcome_back') : greeting;
}

/** Welcome banner: date, greeting, one supporting line, and the appointment art at the end. */
function DashboardHero({ greeting }: { greeting: ReactNode }) {
  const { locale } = useLocale();
  const date = today(locale);
  const heading = typeof greeting === 'string' ? localizedGreeting(greeting, locale) : greeting;

  return (
    <Card variant="hero">
      <div className="relative z-10 flex w-full items-stretch sm:h-[160px] lg:h-[200px]">
        <header className="flex min-w-0 flex-1 flex-col justify-center gap-1.5 px-4 py-3 md:px-6 md:py-4">
          <time dateTime={date.iso} className="text-xs font-semibold uppercase tracking-wider text-white/85">
            {date.label}
          </time>
          <h1 dir="auto" className="text-page-title font-semibold text-white">{heading}</h1>
          <p className="text-sm text-white/90">{t('physio.dashboard_page.ready_to_help_your_patients_today')}</p>
        </header>
        <div data-slot="hero-art" className="relative ms-auto hidden shrink-0 self-stretch sm:block">
          <img
            src={locale === 'ar' ? HERO_ART_AR : HERO_ART}
            alt=""
            aria-hidden="true"
            decoding="async"
            width={520}
            height={300}
            className="block h-full w-auto max-w-none object-contain py-2 pe-2"
          />
        </div>
      </div>
    </Card>
  );
}

/** One key number: the whole card links to where the number lives. */
function KeyNumber({ to, tone, icon, label, value, caption, loading }: { to: string; tone: KeyTone; icon: IconComponent; label: string; value: string; caption: string; loading: boolean }) {
  return (
    <PanelLink
      to={to}
      aria-busy={loading ? 'true' : undefined}
      className={cn('flex min-h-[100px] items-center gap-3 rounded-lg border border-s-[3px] bg-card p-4 text-card-foreground no-underline shadow-card transition-[border-color,box-shadow] hover:border-primary/40 hover:shadow-md focus-visible:shadow-focus focus-visible:outline-none motion-reduce:transition-none', KEY_ACCENT[tone])}
    >
      <span className={cn('grid size-10 shrink-0 place-items-center rounded-md', KEY_TONE[tone])}>
        <Icon icon={icon} size="md" />
      </span>
      <span className="flex min-w-0 flex-col">
        <span className="text-sm font-medium text-muted-foreground">{label}</span>
        {loading ? (
          <span aria-hidden="true" className="my-0.5 block">
            <Skeleton width="sm" />
          </span>
        ) : (
          <span className="text-3xl font-semibold leading-tight tabular-nums text-foreground">{value}</span>
        )}
        <span className="text-xs text-muted-foreground">{caption}</span>
      </span>
    </PanelLink>
  );
}

const TILE_CLASS =
  'flex min-h-[76px] flex-col items-center justify-center gap-2 rounded-md border px-2 py-3 text-center text-sm font-medium no-underline transition-colors focus-visible:shadow-focus focus-visible:outline-none motion-reduce:transition-none';
const TILE_PRIMARY = 'border-primary bg-primary text-primary-foreground hover:bg-primary-hover';
const TILE_PLAIN = 'bg-card text-foreground hover:border-primary/40 hover:bg-primary/5';

function QuickTile({ to, icon, label, primary = false, writes = false }: { to: string; icon: IconComponent; label: string; primary?: boolean; writes?: boolean }) {
  const lock = useWriteLock(writes);
  const body = (
    <>
      <Icon icon={icon} size="md" />
      <span>{label}</span>
    </>
  );

  // Once read only, a create shortcut stays visible but dimmed, with the reason as its tooltip.
  if (lock.disabled) {
    return (
      <span aria-disabled="true" title={lock.title} className={cn(TILE_CLASS, primary ? TILE_PRIMARY : TILE_PLAIN, 'cursor-not-allowed opacity-55')}>
        {body}
      </span>
    );
  }

  return (
    <PanelLink to={to} className={cn(TILE_CLASS, primary ? TILE_PRIMARY : TILE_PLAIN, !primary && '[&_svg]:text-primary')}>
      {body}
    </PanelLink>
  );
}

/** One dashboard panel wrapper; it carries the order classes (see the layout note in the page). */
function Slot({ name, className, children }: { name: string; className?: string; children: ReactNode }) {
  return (
    <div data-slot={name} className={cn('min-w-0', className)}>
      {children}
    </div>
  );
}

export function PhysioDashboardPage() {
  usePageMeta({ title: t('physio.dashboard_page.dashboard') });
  const dashboard = usePhysioDashboard();
  const data = dashboard.data;
  const loading = dashboard.isPending;
  const failed = dashboard.isError && data === undefined;
  const [showAllFollowUps, setShowAllFollowUps] = useState(false);

  const error = <ErrorState size="compact" onRetry={() => void dashboard.refetch()} retrying={dashboard.isFetching} />;
  const pending = loading || (data === undefined && !failed);
  const count = (value: number | undefined) => (value === undefined ? '—' : formatNumber(value));

  const rows = data?.schedule.rows ?? [];
  const next = data?.schedule.next ?? null;
  const nextIndex = next === null ? -1 : rows.findIndex((row) => row.status === 'scheduled' && row.time === next.time && row.name === next.name);
  const followUps = data?.follow_ups ?? [];
  const visibleFollowUps = showAllFollowUps ? followUps : followUps.slice(0, FOLLOW_UPS_PREVIEW);
  const followUpCount = followUps.length >= FOLLOW_UP_CAP ? `${formatNumber(followUps.length)}+` : formatNumber(followUps.length);

  const scheduleAction = (variant: 'primary' | 'secondary') => (
    <ButtonLink writes to={APPOINTMENTS} size="sm" variant={variant} icon={<PlusIcon aria-hidden="true" />}>
      {t('physio.dashboard_page.schedule_appointment')}
    </ButtonLink>
  );

  return (
    <Page>
      {/*
        DOM order is hero, stats, wide column (schedule, recent), narrow column (follow-ups, quick actions).
        Below lg the column wrappers are `contents`, so each panel is a flex item of this root and the order
        classes set the visual order. Phones read hero, schedule, follow-ups, key numbers, quick actions, recent;
        md to lg stacks hero, key numbers, schedule, follow-ups, quick actions, recent. From lg the two columns
        stack independently inside one grid row.
      */}
      <div data-slot="dashboard" className="flex flex-col gap-4 xl:pt-2">
        <div data-slot="dashboard-hero">
          <DashboardHero
            greeting={failed ? t('physio.dashboard_page.welcome_back') : pending || data === undefined ? <span className="inline-block w-64 max-w-full align-middle" aria-hidden="true"><Skeleton width="lg" /></span> : data.greeting}
          />
        </div>

        <section data-slot="dashboard-stats" aria-labelledby="physio-dashboard-stats-heading" className="order-3 md:order-1">
          <h2 id="physio-dashboard-stats-heading" className="sr-only">
            {t('physio.dashboard_page.key_metrics')}
          </h2>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <KeyNumber to={APPOINTMENTS} tone="appointments" icon={CalendarDaysIcon} label={t('physio.dashboard_page.today_s_appointments')} value={count(data?.stats.today)} caption={t('physio.dashboard_page.all_statuses')} loading={pending} />
            <KeyNumber to={APPOINTMENTS} tone="sessions" icon={ClockIcon} label={t('physio.dashboard_page.upcoming_sessions')} value={count(data?.stats.remaining_week)} caption={t('physio.dashboard_page.this_week')} loading={pending} />
            <KeyNumber to={PATIENTS} tone="cases" icon={FolderIcon} label={t('physio.dashboard_page.open_cases')} value={count(data?.stats.open_cases)} caption={t('physio.dashboard_page.under_your_care')} loading={pending} />
          </div>
        </section>

        <div className="max-xl:contents xl:order-2 xl:grid xl:grid-cols-[minmax(0,1.75fr)_minmax(0,1fr)] xl:items-start xl:gap-4">
          <div className="max-xl:contents xl:flex xl:flex-col xl:gap-4">
            <Slot name="dashboard-schedule" className="order-1 md:order-2">
              <Card divided={false} title={t('physio.dashboard_page.today_s_schedule')} headerActions={<ViewAllLink to={APPOINTMENTS} />}>
                {failed ? (
                  error
                ) : pending ? (
                  <RowsPlaceholder />
                ) : rows.length === 0 ? (
                  <EmptyState
                    title={t('physio.dashboard_page.no_appointments_today')}
                    description={t('physio.dashboard_page.your_schedule_is_clear_for_today')}
                    size="compact"
                    icon={CalendarDaysIcon}
                    action={scheduleAction('primary')}
                  />
                ) : (
                  <div className="flex flex-col gap-2">
                    <ul aria-label={t('physio.dashboard_page.today_s_schedule')} className="-mx-3 flex flex-col gap-1">
                      {rows.map((row, index) => (
                        <ScheduleItem key={row.id} row={row} isNext={index === nextIndex} />
                      ))}
                    </ul>
                    {next === null && data?.schedule.done_for_today ? (
                      <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-dashed px-3 py-2 text-sm text-muted-foreground">
                        <span>{t('physio.dashboard_page.no_upcoming_appointments_left_today')}</span>
                        {scheduleAction('secondary')}
                      </div>
                    ) : null}
                  </div>
                )}
              </Card>
            </Slot>

            <Slot name="dashboard-recent" className="order-5">
              <Card divided={false} title={t('physio.dashboard_page.recent_patients')} headerActions={<ViewAllLink to={PATIENTS} />}>
                {failed ? (
                  error
                ) : pending ? (
                  <RowsPlaceholder />
                ) : (data?.recent_patients.rows.length ?? 0) === 0 ? (
                  <EmptyState
                    title={t('physio.dashboard_page.no_patients_yet')}
                    description={t('physio.dashboard_page.add_your_first_patient_to_get_started')}
                    size="compact"
                    icon={UsersIcon}
                    action={<ButtonLink writes to={PATIENTS} size="sm">{t('physio.dashboard_page.add_your_first_patient')}</ButtonLink>}
                  />
                ) : (
                  <ul aria-label={t('physio.dashboard_page.recent_patients')} className="-mx-3 flex flex-col gap-1">
                    {data?.recent_patients.rows.map((patient) => (
                      <RecentPatientItem key={patient.id} patient={patient} />
                    ))}
                  </ul>
                )}
              </Card>
            </Slot>
          </div>

          <div className="max-xl:contents xl:flex xl:flex-col xl:gap-4">
            <Slot name="dashboard-follow-ups" className="order-2 md:order-3">
              <Card
                divided={false}
                title={
                  <span className="inline-flex items-center gap-2">
                    {t('physio.dashboard_page.pending_follow_ups')}
                    {followUps.length > 0 ? <Badge tone="neutral">{followUpCount}</Badge> : null}
                  </span>
                }
                subtitle={t('physio.dashboard_page.open_cases_without_a_session_in_more_than')}
              >
                {failed ? (
                  error
                ) : pending ? (
                  <RowsPlaceholder />
                ) : followUps.length === 0 ? (
                  <EmptyState title={t('physio.dashboard_page.no_pending_follow_ups')} description={t('physio.dashboard_page.every_open_case_has_a_recent_session')} size="compact" icon={CircleCheckIcon} />
                ) : (
                  <div className="flex flex-col gap-1">
                    <ul aria-label={t('physio.dashboard_page.pending_follow_ups')} className="-mx-3 flex flex-col gap-1">
                      {visibleFollowUps.map((row) => (
                        <FollowUpItem key={row.case_id} row={row} />
                      ))}
                    </ul>
                    {followUps.length > FOLLOW_UPS_PREVIEW ? (
                      <button
                        type="button"
                        aria-expanded={showAllFollowUps}
                        onClick={() => setShowAllFollowUps((value) => !value)}
                        className="-mx-3 w-[calc(100%+1.5rem)] rounded-md py-2 text-sm font-semibold text-primary-ink transition-colors hover:bg-primary/8 focus-visible:shadow-focus focus-visible:outline-none motion-reduce:transition-none"
                      >
                        {showAllFollowUps ? t('physio.dashboard_page.show_fewer') : t('physio.dashboard_page.show_more_count', { count: formatNumber(followUps.length - FOLLOW_UPS_PREVIEW) })}
                      </button>
                    ) : null}
                  </div>
                )}
              </Card>
            </Slot>

            <Slot name="dashboard-quick-actions" className="order-4">
              <Card divided={false} title={t('physio.dashboard_page.quick_actions')}>
                <nav aria-label={t('physio.dashboard_page.quick_actions')} className="grid grid-cols-3 gap-2">
                  <QuickTile writes primary to={PATIENTS} icon={UserPlusIcon} label={t('physio.dashboard_page.add_patient')} />
                  <QuickTile writes to={APPOINTMENTS} icon={CalendarIcon} label={t('physio.dashboard_page.schedule_appointment')} />
                  <QuickTile to={NOTIFICATIONS} icon={BellIcon} label={t('physio.dashboard_page.notifications')} />
                </nav>
              </Card>
            </Slot>
          </div>
        </div>
      </div>
    </Page>
  );
}
