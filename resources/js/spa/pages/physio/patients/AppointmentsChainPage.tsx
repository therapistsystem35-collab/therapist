import { ErrorState } from '@/components/common/ErrorState';
import { Text } from '@/components/common/Text';
import { isNotFound } from '@/lib/api/errors';
import { Fieldset } from '@/components/common/Fieldset';
import { MonthGrid } from '@/components/common/canvas/calendar/MonthGrid';
import { Drawer } from '@/components/common/Drawer';
import { IdentityCell } from '@/components/common/IdentityCell';
import { InlineLink } from '@/components/common/InlineLink';
import { LegendGroup } from '@/components/common/LegendGroup';
import { MetaItem } from '@/components/common/MetaItem';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { Popover } from '@/components/common/Popover';
import { Button } from '@/components/common/Button';
import { AppointmentBookingFields, fromBookingPatch, toBookingErrors, toBookingFields } from '../../shared/appointments/AppointmentBookingFields';
import { useState, type ReactNode } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Building2Icon, CalendarDaysIcon, ClockIcon, FileTextIcon, HouseIcon, Icon, InfoIcon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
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
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Timeline } from '@/components/common/Timeline';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { PatientRecordNav } from './PatientRecordNav';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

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
  const patientId = params.get('patient_id') ?? '';
  const query = usePatientAppointments(patientId);
  usePageMeta({
    title: t('physio.patients_appointments_chain_page.appointments'),
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: t('physio.patients_appointments_chain_page.patients') },
      { url: patientId === '' ? null : `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`, label: query.data?.name || t('physio.patients_appointments_chain_page.patient') },
      { url: null, label: t('physio.patients_appointments_chain_page.appointments') },
    ],
  });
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

  if (!query.data) {
    return (
      <Page>
        <Stack gap="6">
          <PatientRecordNav patientId={patientId} current="visits" />
          <PageHeader title={t('physio.patients_appointments_chain_page.appointments')} />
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
    : new Date(`${filterDate}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
  const filteredCount = filterDate === null ? 0 : (data.counts[filterDate] ?? 0);
  const monthTitle = new Date(year, month - 1, 1).toLocaleDateString(undefined, { month: 'long', year: 'numeric' });

  const shiftMonth = (step: number): void => {
    const next = new Date(year, month - 1 + step, 1);
    setCal({ year: next.getFullYear(), month: next.getMonth() + 1 });
  };

  const openBooking = (): void => {
    booking.openWith(blankBooking(data.today, data.default_location_id));
  };

  const statusTone = (value: string): 'neutral' | 'success' | 'warning' | 'danger' => {
    if (value === 'completed') return 'success';
    if (value === 'missed') return 'warning';
    if (value === 'cancelled') return 'danger';
    return 'neutral';
  };

  return (
    <Page>
      <Stack gap="6">
        <PatientRecordNav patientId={patientId} current="visits" />
        <PageHeader
          title={t('physio.patients_appointments_chain_page.appointments')}
          subtitle={data.name}
          meta={(
            <Text as="span" tone="muted">
              {data.appointments.length === 1 ? t('physio.patients_appointments_chain_page.one_visit') : t('physio.patients_appointments_chain_page.many_visits', { count: data.appointments.length })}
              {data.file_no ? t('physio.patients_appointments_chain_page.file_no_file_no', { file_no: data.file_no }) : ''}
            </Text>
          )}
          actions={(
            <Cluster>
              {data.appointments.length > 0 ? (
                <Cluster>
                  <Popover
                    id="chain-filter-calendar"
                    open={filterOpen}
                    onOpenChange={setFilterOpen}
                    align="end"
                    width="md"
                    label={t('physio.patients_appointments_chain_page.filter_appointments_by_date')}
                    trigger={(
                      <Button variant="secondary" type="button">
                        <Icon icon={CalendarDaysIcon} />
                        {filterLabel}
                        {filterDate && filteredCount > 0 ? ` (${filteredCount})` : ''}
                      </Button>
                    )}
                  >
                    <MonthGrid
                      title={monthTitle}
                      cells={cells}
                      cellLabel={(cell) => (cell.count === 0
                        ? t('physio.patients_appointments_chain_page.no_appointments_on', { date: cell.key })
                        : cell.count === 1
                          ? t('physio.patients_appointments_chain_page.one_appointment_on', { date: cell.key })
                          : t('physio.patients_appointments_chain_page.many_appointments_on', { count: cell.count, date: cell.key }))}
                      onPrevious={() => shiftMonth(-1)}
                      onNext={() => shiftMonth(1)}
                      onPick={(key) => { setFilterDate(key); setFilterOpen(false); }}
                      hint={t('physio.patients_appointments_chain_page.days_with_visits_show_a_count_pick_a')}
                    />
                  </Popover>
                  {filterDate ? (
                    <Button variant="secondary" type="button" onClick={() => setFilterDate(null)}>{t('physio.patients_appointments_chain_page.clear')}</Button>
                  ) : null}
                </Cluster>
              ) : null}

              <Popover
                id="chain-legend-panel"
                align="end"
                width="sm"
                label={t('physio.patients_appointments_chain_page.appointment_legends')}
                trigger={(
                  <Button variant="secondary" type="button" aria-label={t('physio.patients_appointments_chain_page.appointment_legends')}>
                    <Icon icon={InfoIcon} />
                  </Button>
                )}
              >
                <Stack gap="3">
                  <LegendGroup
                    title={t('physio.patients_appointments_chain_page.status')}
                    items={['scheduled', 'completed', 'missed', 'cancelled'].map((key) => ({ key, label: t(`physio.patients_appointments_chain_page.legend_${key}`) }))}
                  />
                  <LegendGroup
                    title={t('physio.patients_appointments_chain_page.type')}
                    items={['initial', 'follow_up', 're_assessment', 'discharge'].map((key) => ({ key, label: t(`physio.patients_appointments_chain_page.legend_${key}`) }))}
                  />
                  <LegendGroup
                    title={t('physio.patients_appointments_chain_page.location')}
                    items={[
                      { key: 'clinic', label: <><Icon icon={Building2Icon} />{t('physio.patients_appointments_chain_page.clinic')}</> },
                      { key: 'private', label: <><Icon icon={HouseIcon} />{t('physio.patients_appointments_chain_page.private')}</> },
                    ]}
                  />
                </Stack>
              </Popover>

              <Button variant="primary" type="button" onClick={openBooking}>
                <Icon icon={CalendarDaysIcon} />{t('physio.patients_appointments_chain_page.schedule')}</Button>
            </Cluster>
          )}
        />

        {data.appointments.length === 0 ? (
          <EmptyState
            title={t('physio.patients_appointments_chain_page.no_appointments_yet')}
            description={t('physio.patients_appointments_chain_page.scheduled_visits_for_this_patient_will')}
            icon={CalendarDaysIcon}
            action={(
              <Button variant="primary" type="button" onClick={openBooking}>
                <Icon icon={CalendarDaysIcon} />{t('physio.patients_appointments_chain_page.schedule_first_visit')}</Button>
            )}
          />
        ) : null}

        {filterDate && visible.length === 0 ? (
          <EmptyState title={t('physio.patients_appointments_chain_page.no_visits_on_this_day')} description={t('physio.patients_appointments_chain_page.try_another_date_or_clear_the_filter_to_see')} icon={CalendarDaysIcon} />
        ) : null}

        {visible.length > 0 ? (
          <Timeline
            items={visible}
            renderItem={(appointment) => (
              <Card
                title={(
                  <Cluster>
                    <time dateTime={appointment.date}>{appointment.date_label}</time>
                    {appointment.time_label ? <Text as="span" tone="muted" weight="regular">{appointment.time_label}</Text> : null}
                    {appointment.is_today ? <Badge>{t('physio.patients_appointments_chain_page.today')}</Badge> : null}
                    {appointment.is_upcoming && !appointment.is_today ? <Badge tone="success">{t('physio.patients_appointments_chain_page.upcoming')}</Badge> : null}
                  </Cluster>
                )}
                subtitle={(
                  <Cluster>
                    <Badge tone={statusTone(appointment.status_value)}>{appointment.status_label}</Badge>
                    <Text as="span">{appointment.type_label}</Text>
                  </Cluster>
                )}
                actions={(
                  <Button variant="secondary" type="button" onClick={() => setDetail(appointment)}>{t('physio.patients_appointments_chain_page.manage')}</Button>
                )}
              >
                <Stack gap="2">
                  <Cluster>
                    {appointment.duration ? <MetaItem icon={ClockIcon}>{appointment.duration}{t('physio.patients_appointments_chain_page.min')}</MetaItem> : null}
                    <MetaItem icon={appointment.is_private ? HouseIcon : Building2Icon}>{appointment.location_label}</MetaItem>
                    {appointment.injury_title ? <MetaItem icon={FileTextIcon}>{appointment.injury_title}</MetaItem> : null}
                  </Cluster>
                  {appointment.notes ? <Text>{appointment.notes}</Text> : null}
                </Stack>
              </Card>
            )}
          />
        ) : null}

        <FormModal
          title={t('physio.patients_appointments_chain_page.new_appointment')}
          subtitle={t('physio.patients_appointments_chain_page.schedule_a_session_for_this_patient')}
          dialogId="patient-booking-appointment"
          size="wide"
          submitLabel={t('physio.patients_appointments_chain_page.save_appointment')}
          cancelLabel={t('physio.patients_appointments_chain_page.cancel')}
          busyLabel={t('physio.patients_appointments_chain_page.saving')}
          {...booking.modal}
        >
          <Fieldset disabled={booking.pending}>
            <Stack gap="4">
              <Card title={t('physio.patients_appointments_chain_page.patient')} subtitle={t('physio.patients_appointments_chain_page.patient_is_pre_filled_for_this_visit')}>
                <Stack gap="3">
                  <IdentityCell name={data.name} initials={data.initials} subtitle={data.file_no} size="md" />
                  {!data.reminders_enabled ? <Alert tone="warning">{t('physio.patients_appointments_chain_page.reminders_are_off_for_this_patient')}</Alert> : null}
                </Stack>
              </Card>

              <AppointmentBookingFields
                idPrefix="booking"
                fields={toBookingFields('booking', booking.fields)}
                onChange={(patch) => booking.set(fromBookingPatch('booking', patch) as Partial<PatientBookingFields>)}
                errors={toBookingErrors('booking', booking.errors)}
                options={{ durations: data.durations, types: data.types, locations: data.locations, requiresClinicLocation: data.requires_clinic_location }}
                notesLabel={t('physio.patients_appointments_chain_page.pre_session_notes')}
                notesPlaceholder={t('physio.patients_appointments_chain_page.pre_session_notes_or_reminders')}
                notesMaxLength={5000}
              />
            </Stack>
          </Fieldset>
        </FormModal>

        <Drawer
          title={detail?.detail.patient_name || t('physio.patients_appointments_chain_page.appointment')}
          subtitle={detail ? t('physio.patients_appointments_chain_page.date_label_time_label_duration_minutes_min', { date_label: detail.detail.date_label, time_label: detail.detail.time_label, duration_minutes: detail.detail.duration_minutes }) : ''}
          size="lg"
          open={detail !== null}
          locked={remove.isPending}
          onClose={() => setDetail(null)}
          footer={detail ? <Button variant="danger" type="button" onClick={() => setPendingDelete(detail)}>{t('physio.patients_appointments_chain_page.delete')}</Button> : undefined}
        >
          {detail ? (
            <Stack gap="4">
              <DescriptionList
                columns={2}
                items={[
                  ...(detail.detail.timezone_name ? [{
                    label: t('physio.patients_appointments_chain_page.time_zone'),
                    value: (
                      <Stack gap="2">
                        <Text as="span">{detail.detail.timezone_name}</Text>
                        {detail.detail.timezone_note ? <Text as="span" tone="muted" weight="regular">{detail.detail.timezone_note}</Text> : null}
                      </Stack>
                    ),
                  }] : []),
                  { label: t('physio.patients_appointments_chain_page.type'), value: detail.detail.type_label },
                  { label: t('physio.patients_appointments_chain_page.location'), value: detail.detail.location_label },
                  { label: t('physio.patients_appointments_chain_page.status'), value: <Badge tone={statusTone(detail.detail.status_value)}>{detail.detail.status_label}</Badge> },
                  ...(detail.detail.phone_display ? [{
                    label: t('physio.patients_appointments_chain_page.phone'),
                    value: <InlineLink href={`tel:${detail.detail.phone ?? ''}`}>{detail.detail.phone_display}</InlineLink>,
                  }] : []),
                  ...(detail.detail.notes ? [{ label: t('physio.patients_appointments_chain_page.notes'), value: detail.detail.notes }] : []),
                ]}
              />
              {!detail.detail.reminders_enabled ? <Alert tone="warning">{t('physio.patients_appointments_chain_page.reminders_are_off_for_this_patient_2')}</Alert> : null}
            </Stack>
          ) : null}
        </Drawer>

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
          <Text>{t('physio.patients_appointments_chain_page.are_you_sure_you_want_to_delete_the')}<Text as="strong" weight="semibold">{pendingDelete?.detail.patient_name || t('physio.patients_appointments_chain_page.this_patient')}</Text>?
          </Text>
        </ConfirmModal>
      </Stack>
    </Page>
  );
}
