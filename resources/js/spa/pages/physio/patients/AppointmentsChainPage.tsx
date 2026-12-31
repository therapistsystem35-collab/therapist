import { ErrorState } from '@/components/common/ErrorState';
import { Text } from '@/components/common/Text';
import { isNotFound } from '@/lib/api/errors';
import { MonthGrid } from '@/components/common/canvas/calendar/MonthGrid';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { Popover } from '@/components/common/Popover';
import { Button } from '@/components/common/Button';
import { PatientBookingModal } from './PatientBookingModal';
import { useState, type ReactNode } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Building2Icon, CalendarDaysIcon, ClockIcon, FileTextIcon, HouseIcon, Icon, SettingsIcon } from '@/components/common/icons';
import {
  AppointmentChain,
  AppointmentChainNode,
  AppointmentCountChip,
  AppointmentCounts,
  AppointmentFlag,
  AppointmentManageButton,
  AppointmentMeta,
} from '@/components/common/AppointmentChain';
import { AppointmentStatusPill, AppointmentTypeBadge } from '@/components/common/Pill';
import { AppointmentLegend } from '@/components/common/AppointmentLegend';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { FilterPill, FilterPillGroup } from '@/components/common/FilterPill';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { EmptyState } from '@/components/common/EmptyState';
import {
  useDeletePatientAppointment,
  usePatientAppointments,
  type PatientAppointment,
} from '@/lib/api/physio/appointments';
import { Page } from '@/components/common/layout/Page';
import { ToolbarHeader } from '@/components/common/layout/ToolbarHeader';
import { Stack } from '@/components/common/layout/layout';
import { PatientRecordNav } from './PatientRecordNav';
import { AppointmentDetailModal } from '../appointments/AppointmentDetailModal';
import { chainText, fromPatientAppointment, STATUS_KEYS, TYPE_KEYS } from '../appointments/appointmentDetail';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { formatClockLabel, formatDay, formatMonthYear, formatWeekdayDay } from '@/lib/dates/format';
import { useMediaQuery } from '@/lib/hooks/useMediaQuery';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t, tChoice } from '@/lib/i18n/t';

const PATIENTS_URL = '/physio-dashboard/patients';
/** Production's record header and tabs switch at 1024px (Filament mobile-flow.css). */
const WIDE = '(min-width: 1024px)';
/** The header counts, in production's order (PatientAppointmentsChain::CHAIN_STATUSES); a zero count is not shown. */
const COUNTED = ['completed', 'cancelled', 'missed'] as const;
const countLabel = (status: (typeof COUNTED)[number], count: number): string => {
  if (status === 'completed') return t('physio.patients_appointments_chain_page.count_completed', { count });
  if (status === 'cancelled') return t('physio.patients_appointments_chain_page.count_cancelled', { count });
  return t('physio.patients_appointments_chain_page.count_missed', { count });
};

function dateKey(date: Date): string {
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${date.getFullYear()}-${month}-${day}`;
}

function monthCells(year: number, month: number, counts: Record<string, number>, selected: string | null, today: string) {
  const monthIndex = month - 1;
  const startPad = new Date(year, monthIndex, 1).getDay();
  const daysInMonth = new Date(year, monthIndex + 1, 0).getDate();
  const total = Math.ceil((startPad + daysInMonth) / 7) * 7;
  return Array.from({ length: total }, (_, index) => {
    const date = new Date(year, monthIndex, index - startPad + 1);
    const key = dateKey(date);
    return {
      key,
      day: date.getDate(),
      inMonth: date.getMonth() === monthIndex,
      count: counts[key] ?? 0,
      isToday: key === today,
      isSelected: key === selected,
    };
  });
}

export function AppointmentsChainPage(): ReactNode {
  const [params] = useSearchParams();
  const { locale } = useLocale();
  const wide = useMediaQuery(WIDE);
  const patientId = params.get('patient_id') ?? '';
  const query = usePatientAppointments(patientId);
  // The trail is drawn in the page body, so the top bar keeps the panel label ("Physio"), as on the Filament page.
  usePageMeta({ title: t('physio.patients_appointments_chain_page.appointments'), header: 'panel' });
  const [filterOpen, setFilterOpen] = useState(false);
  const [filterDate, setFilterDate] = useState<string | null>(null);
  const [cal, setCal] = useState<{ year: number; month: number } | null>(null);
  const [detail, setDetail] = useState<PatientAppointment | null>(null);
  const [pendingDelete, setPendingDelete] = useState<PatientAppointment | null>(null);
  const [bookingOpen, setBookingOpen] = useState(false);
  const remove = useDeletePatientAppointment(patientId);

  if (patientId === '') {
    return (
      <Page>
        <EmptyState title={t('physio.patients_appointments_chain_page.choose_a_patient')} description={t('physio.patients_appointments_chain_page.open_visits_from_a_patient_profile')} size="compact" icon={CalendarDaysIcon} />
      </Page>
    );
  }

  const profileUrl = `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`;
  const name = query.data?.name || t('physio.patients_appointments_chain_page.patient');
  const trail = (
    <Breadcrumb
      appearance="page"
      truncate
      items={[
        { url: PATIENTS_URL, label: t('physio.patients_appointments_chain_page.patients') },
        { url: profileUrl, label: name },
        { url: null, label: t('physio.patients_appointments_chain_page.appointments') },
      ]}
    />
  );

  if (!query.data) {
    return (
      <Page>
        <Stack gap="3">
          {trail}
          <PatientRecordNav patientId={patientId} current="visits" compactOnly />
          {query.isPending ? (
            <PageSkeleton variant="list" />
          ) : query.isError && !isNotFound(query.error) ? (
            <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />
          ) : (
            <EmptyState title={t('physio.patients_appointments_chain_page.no_record')} description={t('physio.patients_appointments_chain_page.this_patient_is_not_on_your_list')} size="compact" icon={CalendarDaysIcon} />
          )}
        </Stack>
      </Page>
    );
  }

  const data = query.data;
  const year = cal?.year ?? data.seed.year;
  const month = cal?.month ?? data.seed.month;
  const cells = monthCells(year, month, data.counts, filterDate, data.today);
  const visible = data.appointments.filter((appointment) => filterDate === null || appointment.date === filterDate);
  const filterLabel = filterDate === null
    ? t('physio.patients_appointments_chain_page.filter_by_date')
    : formatWeekdayDay(filterDate, locale) ?? filterDate;
  const filteredCount = filterDate === null ? 0 : (data.counts[filterDate] ?? 0);
  const monthTitle = formatMonthYear(`${year}-${String(month).padStart(2, '0')}-01`, locale) ?? '';
  // Production counts the visits the date filter shows: the total, then each counted status that is not zero.
  const counts = COUNTED.map((status) => ({ status, count: visible.filter((appointment) => appointment.status_value === status).length }))
    .filter((part) => part.count > 0);

  /** The day buttons' names keep the ISO day in English; Arabic reads the day in Arabic. */
  const cellDay = (key: string): string => (locale === 'en' ? key : (formatDay(key, locale) ?? key));

  const shiftMonth = (step: number): void => {
    const next = new Date(year, month - 1 + step, 1);
    setCal({ year: next.getFullYear(), month: next.getMonth() + 1 });
  };

  const openBooking = (): void => setBookingOpen(true);

  return (
    <Page>
      <Stack gap="3">
        {trail}
        {/* Below 1024px the record header names the patient above the tabs; the count line then leaves the name out. */}
        {wide ? null : <Text size="base" weight="semibold">{data.name}</Text>}
        <PatientRecordNav patientId={patientId} current="visits" patientName={query.data?.name} compactOnly />
        <ToolbarHeader
          eyebrow={t('physio.patients_appointments_chain_page.eyebrow_patient')}
          title={t('physio.patients_appointments_chain_page.appointment_chain')}
          subtitle={(
            <AppointmentCounts name={data.name}>
              <AppointmentCountChip status="all">
                {visible.length === 1 ? t('physio.patients_appointments_chain_page.one_visit') : t('physio.patients_appointments_chain_page.many_visits', { count: visible.length })}
              </AppointmentCountChip>
              {counts.map((part) => (
                <AppointmentCountChip key={part.status} status={part.status}>
                  {countLabel(part.status, part.count)}
                </AppointmentCountChip>
              ))}
            </AppointmentCounts>
          )}
          tool={data.appointments.length > 0 ? (
            <FilterPillGroup clear={filterDate ? { label: t('physio.patients_appointments_chain_page.clear'), onClick: () => { setFilterDate(null); setFilterOpen(false); } } : undefined}>
              <Popover
                id="chain-filter-calendar"
                open={filterOpen}
                onOpenChange={setFilterOpen}
                align={wide ? 'center' : 'start'}
                width="md"
                label={t('physio.patients_appointments_chain_page.filter_appointments_by_date')}
                trigger={(
                  <FilterPill icon={CalendarDaysIcon} active={filterDate !== null} count={filteredCount}>
                    {filterLabel}
                  </FilterPill>
                )}
              >
                <MonthGrid
                  title={monthTitle}
                  cells={cells}
                  cellLabel={(cell) => (cell.count === 0
                    ? t('physio.patients_appointments_chain_page.no_appointments_on', { date: cellDay(cell.key) })
                    : cell.count === 1
                      ? t('physio.patients_appointments_chain_page.one_appointment_on', { date: cellDay(cell.key) })
                      : t('physio.patients_appointments_chain_page.many_appointments_on', { count: cell.count, date: cellDay(cell.key) }))}
                  onPrevious={() => shiftMonth(-1)}
                  onNext={() => shiftMonth(1)}
                  onPick={(key) => { setFilterDate(key); setFilterOpen(false); }}
                  hint={t('physio.patients_appointments_chain_page.days_with_visits_show_a_count_pick_a')}
                />
              </Popover>
            </FilterPillGroup>
          ) : undefined}
          actions={(
            <>
              <AppointmentLegend
                label={t('physio.patients_appointments_chain_page.appointment_legends')}
                headings={{
                  status: t('physio.patients_appointments_chain_page.status'),
                  type: t('physio.patients_appointments_chain_page.type'),
                  location: t('physio.patients_appointments_chain_page.location'),
                }}
                statuses={[
                  { status: 'scheduled', label: t('physio.patients_appointments_chain_page.legend_scheduled') },
                  { status: 'completed', label: t('physio.patients_appointments_chain_page.legend_completed') },
                  { status: 'missed', label: t('physio.patients_appointments_chain_page.legend_missed') },
                  { status: 'cancelled', label: t('physio.patients_appointments_chain_page.legend_cancelled') },
                ]}
                types={[
                  { type: 'initial', label: t('physio.patients_appointments_chain_page.legend_initial') },
                  { type: 'followup', label: t('physio.patients_appointments_chain_page.legend_follow_up') },
                  { type: 'reassessment', label: t('physio.patients_appointments_chain_page.legend_re_assessment') },
                  { type: 'discharge', label: t('physio.patients_appointments_chain_page.legend_discharge') },
                ]}
                locations={[
                  { location: 'clinic', label: t('physio.patients_appointments_chain_page.legend_clinic') },
                  { location: 'private', label: t('physio.patients_appointments_chain_page.legend_private') },
                ]}
              />
              <Button variant="tinted" size="record" type="button" onClick={openBooking} icon={<Icon icon={CalendarDaysIcon} />}>
                {t('physio.patients_appointments_chain_page.schedule')}
              </Button>
            </>
          )}
        />
      </Stack>

      {data.appointments.length === 0 ? (
        <EmptyState
          title={t('physio.patients_appointments_chain_page.no_appointments_yet')}
          description={t('physio.patients_appointments_chain_page.scheduled_visits_for_this_patient_will')}
          icon={CalendarDaysIcon}
          action={(
            <Button variant="tinted" size="record" type="button" onClick={openBooking} icon={<Icon icon={CalendarDaysIcon} />}>
              {t('physio.patients_appointments_chain_page.schedule_first_visit')}
            </Button>
          )}
        />
      ) : null}

      {filterDate && visible.length === 0 ? (
        <EmptyState title={t('physio.patients_appointments_chain_page.no_visits_on_this_day')} description={t('physio.patients_appointments_chain_page.try_another_date_or_clear_the_filter_to_see')} icon={CalendarDaysIcon} />
      ) : null}

      {visible.length > 0 ? (
        <AppointmentChain label={t('physio.patients_appointments_chain_page.appointment_timeline')}>
          {visible.map((appointment) => (
            <AppointmentChainNode
              key={appointment.id}
              status={appointment.status_value}
              today={appointment.is_today}
              past={appointment.is_past}
              date={<time dateTime={appointment.date}>{formatWeekdayDay(appointment.date, locale) ?? appointment.date_label}</time>}
              time={appointment.time_label ? formatClockLabel(appointment.time_label, locale) : undefined}
              flag={appointment.is_today
                ? <AppointmentFlag tone="today">{t('physio.patients_appointments_chain_page.today')}</AppointmentFlag>
                : appointment.is_upcoming && appointment.status_value === 'scheduled'
                  ? <AppointmentFlag tone="upcoming">{t('physio.patients_appointments_chain_page.upcoming')}</AppointmentFlag>
                  : undefined}
              badges={(
                <>
                  <AppointmentStatusPill status={appointment.status_value}>{chainText(STATUS_KEYS, appointment.status_value, appointment.status_label)}</AppointmentStatusPill>
                  <AppointmentTypeBadge type={appointment.type_class}>{chainText(TYPE_KEYS, appointment.type_class, appointment.type_label)}</AppointmentTypeBadge>
                </>
              )}
              meta={(
                <>
                  {appointment.duration ? <AppointmentMeta icon={ClockIcon}>{tChoice('physio.patients_appointments_chain_page.duration_minutes', appointment.duration, { count: appointment.duration })}</AppointmentMeta> : null}
                  <AppointmentMeta icon={appointment.is_private ? HouseIcon : Building2Icon}>
                    {appointment.is_private ? t('physio.patients_appointments_chain_page.legend_private') : t('physio.patients_appointments_chain_page.legend_clinic')}
                  </AppointmentMeta>
                  {appointment.injury_title ? <AppointmentMeta icon={FileTextIcon} emphasis>{appointment.injury_title}</AppointmentMeta> : null}
                </>
              )}
              action={(
                <AppointmentManageButton icon={SettingsIcon} onClick={() => setDetail(appointment)}>
                  {t('physio.patients_appointments_chain_page.manage')}
                </AppointmentManageButton>
              )}
              notes={appointment.notes}
            />
          ))}
        </AppointmentChain>
      ) : null}

        <PatientBookingModal patientId={patientId} open={bookingOpen} onClose={() => setBookingOpen(false)} />

        <AppointmentDetailModal
          variant="chain"
          detail={detail ? fromPatientAppointment(detail) : null}
          onClose={() => setDetail(null)}
          onDelete={() => setPendingDelete(detail)}
          deleting={remove.isPending}
        />

        <ConfirmModal
          title={t('physio.patients_appointments_chain_page.delete_appointment')}
          subtitle={t('physio.patients_appointments_chain_page.this_action_cannot_be_undone')}
          dialogId="patient-chain-appointment-delete"
          open={pendingDelete !== null}
          locked={remove.isPending}
          onClose={() => setPendingDelete(null)}
          onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id, {
            onSuccess: () => {
              setPendingDelete(null);
              setDetail(null);
            },
          })}
          confirmLabel={t('physio.patients_appointments_chain_page.delete')}
          busy={remove.isPending}
          busyLabel={t('physio.patients_appointments_chain_page.deleting')}
          confirmDisabled={remove.isPending || pendingDelete === null}
          variant="danger"
        >
          <Text>{t('physio.patients_appointments_chain_page.are_you_sure_you_want_to_delete_the')}<Text as="strong" weight="semibold">{pendingDelete?.detail.patient_name || t('physio.patients_appointments_chain_page.this_patient')}</Text>{t('physio.patients_appointments_chain_page.delete_question_end')}
          </Text>
        </ConfirmModal>
    </Page>
  );
}
