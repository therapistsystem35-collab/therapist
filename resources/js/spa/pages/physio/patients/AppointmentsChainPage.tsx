import { ErrorState } from '@/components/common/ErrorState';
import { Text } from '@/components/common/Text';
import { isNotFound } from '@/lib/api/errors';
import { Fieldset } from '@/components/common/Fieldset';
import { MonthGrid } from '@/components/common/canvas/calendar/MonthGrid';
import { InlineLink } from '@/components/common/InlineLink';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { Popover } from '@/components/common/Popover';
import { Button } from '@/components/common/Button';
import { AppointmentBookingFields, fromBookingPatch, toBookingErrors, toBookingFields } from '../../shared/appointments/AppointmentBookingFields';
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
  AppointmentStatusPill,
  AppointmentTypeBadge,
} from '@/components/common/AppointmentChain';
import { AppointmentLegend } from '@/components/common/AppointmentLegend';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { FilterPill, FilterPillGroup } from '@/components/common/FilterPill';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import {
  useBookPatientAppointment,
  useDeletePatientAppointment,
  usePatientAppointments,
  type PatientAppointment,
  type PatientBookingFields,
} from '@/lib/api/physio/appointments';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { Page } from '@/components/common/layout/Page';
import { ToolbarHeader } from '@/components/common/layout/ToolbarHeader';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { PatientRecordNav } from './PatientRecordNav';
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

/** AppointmentStatus values → the legend's labels; an unknown value keeps the label the server sent. */
const STATUS_KEYS: Record<string, string> = {
  scheduled: 'legend_scheduled',
  completed: 'legend_completed',
  missed: 'legend_missed',
  cancelled: 'legend_cancelled',
};
/** AppointmentDetailPayload::typeClass values → the legend's labels; an unknown class keeps the server label. */
const TYPE_KEYS: Record<string, string> = {
  initial: 'legend_initial',
  'follow-up': 'legend_follow_up',
  followup: 'legend_follow_up',
  're-assessment': 'legend_re_assessment',
  reassessment: 'legend_re_assessment',
  discharge: 'legend_discharge',
};
const chainText = (keys: Record<string, string>, value: string, fallback: string): string =>
  (keys[value] ? t(`physio.patients_appointments_chain_page.${keys[value]}`) : fallback);
/** The server prints AppointmentLocationType::label() ("Private", or "Clinic" when the clinic has no name). */
const locationText = (detail: PatientAppointment['detail']): string => {
  if (detail.is_private) return t('physio.patients_appointments_chain_page.legend_private');
  return detail.location_label === 'Clinic' ? t('physio.patients_appointments_chain_page.legend_clinic') : detail.location_label;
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

const blankBooking = (today: string, locationId: string): PatientBookingFields => ({
  bookingDate: today,
  bookingTimeHour: '9',
  bookingTimeMinute: '00',
  bookingTimePeriod: 'AM',
  bookingDuration: '45',
  bookingType: 'followup',
  bookingLocationType: 'clinic',
  bookingTherapistLocationId: locationId,
  bookingNotes: '',
});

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
  const booking = useFormModal(useBookPatientAppointment(patientId), {
    empty: () => blankBooking('', ''),
    variables: (fields) => fields,
  });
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
  const cellDay = (key: string): string => (locale === 'ar' ? (formatDay(key, locale) ?? key) : key);

  const shiftMonth = (step: number): void => {
    const next = new Date(year, month - 1 + step, 1);
    setCal({ year: next.getFullYear(), month: next.getMonth() + 1 });
  };

  const openBooking = (): void => {
    booking.openWith(blankBooking(data.today, data.default_location_id));
  };

  /** Badge tones stay on the kit set; cancelled is amber so it reads apart from missed. */
  const statusTone = (value: string): 'neutral' | 'success' | 'warning' | 'danger' => {
    if (value === 'completed') return 'success';
    if (value === 'missed') return 'danger';
    if (value === 'cancelled') return 'warning';
    return 'neutral';
  };

  return (
    <Page>
      <Stack gap="3">
        {trail}
        {/* Below 1024px the record header names the patient above the tabs; the count line then leaves the name out. */}
        {wide ? null : <Text size="base" weight="semibold">{data.name}</Text>}
        <PatientRecordNav patientId={patientId} current="visits" compactOnly />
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

        <FormModal
          title={t('physio.patients_appointments_chain_page.new_appointment')}
          subtitle={t('physio.patients_appointments_chain_page.schedule_a_session')}
          dialogId="patient-booking-appointment"
          size="md"
          submitLabel={t('physio.patients_appointments_chain_page.save_appointment')}
          cancelLabel={t('physio.patients_appointments_chain_page.cancel')}
          busyLabel={t('physio.patients_appointments_chain_page.saving')}
          {...booking.modal}
        >
          <Fieldset disabled={booking.pending}>
            <AppointmentBookingFields
              idPrefix="booking"
              fields={toBookingFields('booking', booking.fields)}
              onChange={(patch) => booking.set(fromBookingPatch('booking', patch) as Partial<PatientBookingFields>)}
              errors={toBookingErrors('booking', booking.errors)}
              options={{ durations: data.durations, types: data.types, locations: data.locations, requiresClinicLocation: data.requires_clinic_location }}
              notesPlaceholder={t('physio.patients_appointments_chain_page.notes_placeholder')}
            />
            {!data.reminders_enabled ? <Alert tone="warning">{t('physio.patients_appointments_chain_page.reminders_are_off_for_this_patient')}</Alert> : null}
          </Fieldset>
        </FormModal>

        <FormModal
          title={detail?.detail.patient_name || t('physio.patients_appointments_chain_page.appointment')}
          subtitle={detail ? t('physio.patients_appointments_chain_page.date_label_time_label_duration_minutes_min', {
            // English keeps the server's "D, M d"; Arabic reprints the day and the clock.
            date_label: locale === 'ar' ? (formatWeekdayDay(detail.date, locale) ?? detail.detail.date_label) : detail.detail.date_label,
            time_label: formatClockLabel(detail.detail.time_label, locale),
            duration_minutes: detail.detail.duration_minutes,
          }) : ''}
          dialogId="patient-chain-appointment-detail"
          size="md"
          open={detail !== null}
          locked={remove.isPending}
          onClose={() => setDetail(null)}
          footer={detail ? (
            <Cluster>
              <Button variant="secondary" type="button" disabled={remove.isPending} onClick={() => setDetail(null)}>
                {t('kit.close')}
              </Button>
              <Button variant="danger" type="button" disabled={remove.isPending} onClick={() => setPendingDelete(detail)}>
                {t('physio.patients_appointments_chain_page.delete')}
              </Button>
            </Cluster>
          ) : null}
        >
          {detail ? (
            <Stack gap="4">
              <Cluster>
                <Badge tone={statusTone(detail.detail.status_value)}>{chainText(STATUS_KEYS, detail.detail.status_value, detail.detail.status_label)}</Badge>
                <Badge>{chainText(TYPE_KEYS, detail.detail.type_class, detail.detail.type_label)}</Badge>
              </Cluster>

              <DescriptionList
                columns={2}
                items={[
                  { label: t('physio.patients_appointments_chain_page.location'), value: locationText(detail.detail) },
                  ...(detail.detail.phone_display ? [{
                    label: t('physio.patients_appointments_chain_page.phone'),
                    value: <InlineLink href={`tel:${detail.detail.phone ?? ''}`}>{detail.detail.phone_display}</InlineLink>,
                  }] : []),
                  ...(detail.detail.timezone_name ? [{
                    label: t('physio.patients_appointments_chain_page.time_zone'),
                    value: detail.detail.timezone_name,
                  }] : []),
                ]}
              />

              {detail.detail.timezone_note ? (
                <Text tone="muted" weight="regular">{detail.detail.timezone_note}</Text>
              ) : null}

              {detail.detail.notes ? (
                <Stack gap="2">
                  <Text as="span" size="label" tone="muted" weight="medium">{t('physio.patients_appointments_chain_page.notes')}</Text>
                  <Text preWrap>{detail.detail.notes}</Text>
                </Stack>
              ) : null}

              {!detail.detail.reminders_enabled ? (
                <Alert tone="warning">{t('physio.patients_appointments_chain_page.reminders_are_off_for_this_patient_2')}</Alert>
              ) : null}
            </Stack>
          ) : null}
        </FormModal>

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
