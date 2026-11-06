import { ErrorState } from '@/components/common/ErrorState';
import { Text } from '@/components/common/Text';
import { isNotFound } from '@/lib/api/errors';
import { Textarea } from '@/components/common/Textarea';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { Field } from '@/components/common/Field';
import { Fieldset } from '@/components/common/Fieldset';
import { MonthGrid } from '@/components/common/canvas/calendar/MonthGrid';
import { Avatar } from '@/components/common/Avatar';
import { InlineLink } from '@/components/common/InlineLink';
import { LegendGroup } from '@/components/common/LegendGroup';
import { MetaItem } from '@/components/common/MetaItem';
import { Popover } from '@/components/common/Popover';
import { Button } from '@/components/common/Button';
import { useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { Building2Icon, CalendarDaysIcon, ClockIcon, FileTextIcon, HouseIcon, Icon, InfoIcon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { api } from '../../../lib/api/client';
import { queryKeys } from '../../../lib/api/queryKeys';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Timeline } from '@/components/common/Timeline';
import { Cluster, Grid, Stack } from '@/components/common/layout/layout';
import { PatientRecordNav } from './PatientRecordNav';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

type AppointmentDetail = {
  patient_name: string;
  date_label: string;
  time_label: string;
  duration_minutes: number;
  timezone_name: string | null;
  timezone_note: string | null;
  type_label: string;
  type_class: string;
  location_label: string;
  is_private: boolean;
  status_label: string;
  status_value: string;
  is_online: boolean;
  phone: string | null;
  phone_display: string | null;
  notes: string | null;
  reminders_enabled: boolean;
};

type ChainAppointment = {
  id: string;
  date: string;
  date_label: string;
  time_label: string | null;
  status_value: string;
  status_label: string;
  type_label: string;
  type_class: string;
  duration: number;
  location_label: string;
  is_private: boolean;
  injury_title: string | null;
  notes: string | null;
  is_today: boolean;
  is_upcoming: boolean;
  is_past: boolean;
  detail: AppointmentDetail;
};

type ChainPayload = {
  name: string;
  file_no: string | null;
  initials: string;
  reminders_enabled: boolean;
  today: string;
  seed: { year: number; month: number };
  counts: Record<string, number>;
  appointments: ChainAppointment[];
  locations: { id: string; name: string }[];
  default_location_id: string;
  requires_clinic_location: boolean;
  durations: Record<string, string>;
  types: Record<string, string>;
};

type BookingForm = {
  bookingDate: string;
  bookingTimeHour: string;
  bookingTimeMinute: string;
  bookingTimePeriod: 'AM' | 'PM';
  bookingDuration: string;
  bookingType: string;
  bookingLocationType: 'clinic' | 'private';
  bookingTherapistLocationId: string;
  bookingNotes: string;
};

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

function firstError(error: unknown): string {
  const body = (error as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } }).response?.data;
  const first = body?.errors ? Object.values(body.errors)[0]?.[0] : undefined;
  return first ?? body?.message ?? 'Could not save.';
}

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

const blankBooking = (today: string, locationId: string): BookingForm => ({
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
  usePageMeta({
    title: t('physio.patients_appointments_chain_page.appointments'),
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: t('physio.patients_appointments_chain_page.patients') },
      { url: patientId === '' ? null : `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`, label: t('physio.patients_appointments_chain_page.patient') },
      { url: null, label: t('physio.patients_appointments_chain_page.appointments') },
    ],
  });
  const queryClient = useQueryClient();
  const query = useQuery({
    queryKey: queryKeys.physio.appointments(patientId),
    enabled: patientId !== '',
    queryFn: async () => (await api.get<ChainPayload>(`/physio/patients/${encodeURIComponent(patientId)}/appointments`)).data,
  });
  const [filterOpen, setFilterOpen] = useState(false);
  const [filterDate, setFilterDate] = useState<string | null>(null);
  const [cal, setCal] = useState<{ year: number; month: number } | null>(null);
  const [bookingOpen, setBookingOpen] = useState(false);
  const [booking, setBooking] = useState<BookingForm | null>(null);
  const [detail, setDetail] = useState<ChainAppointment | null>(null);
  const [pendingDelete, setPendingDelete] = useState<ChainAppointment | null>(null);
  const [error, setError] = useState('');
  const save = useMutation({
    mutationFn: async (form: BookingForm) => (
      await api.post<ChainPayload>(`/physio/patients/${encodeURIComponent(patientId)}/appointments`, form)
    ).data,
    onSuccess: async (payload) => {
      setBookingOpen(false);
      setError('');
      queryClient.setQueryData(queryKeys.physio.appointments(patientId), payload);
    },
    onError: (reason: unknown) => setError(firstError(reason)),
  });

  const remove = useMutation({
    mutationFn: async (id: string) => (
      await api.delete<ChainPayload>(`/physio/patients/${encodeURIComponent(patientId)}/appointments/${encodeURIComponent(id)}`)
    ).data,
    onSuccess: async (payload) => {
      setPendingDelete(null);
      setDetail(null);
      setError('');
      queryClient.setQueryData(queryKeys.physio.appointments(patientId), payload);
    },
    onError: (reason: unknown) => setError(firstError(reason)),
  });

  if (patientId === '') {
    return (
      <Page>
        <EmptyState title={t('physio.patients_appointments_chain_page.choose_a_patient')} description={t('physio.patients_appointments_chain_page.open_visits_from_a_patient_profile')} size="compact" icon={CalendarDaysIcon} />
      </Page>
    );
  }

  if (query.isError && query.data === undefined && !isNotFound(query.error)) {
    return <Page><ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} /></Page>;
  }

  if (query.isPending) {
    return <Page><Text tone="muted">{t('physio.patients_appointments_chain_page.loading_appointments')}</Text></Page>;
  }

  if (!query.data) {
    return (
      <Page>
        <EmptyState title={t('physio.patients_appointments_chain_page.no_record')} description={t('physio.patients_appointments_chain_page.this_patient_is_not_on_your_list')} size="compact" icon={CalendarDaysIcon} />
      </Page>
    );
  }

  const data = query.data;
  const year = cal?.year ?? data.seed.year;
  const month = cal?.month ?? data.seed.month;
  const cells = monthCells(year, month, data.counts, filterDate, data.today);
  const visible = data.appointments.filter((appointment) => filterDate === null || appointment.date === filterDate);
  const filterLabel = filterDate === null
    ? 'Filter by date'
    : new Date(`${filterDate}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
  const filteredCount = filterDate === null ? 0 : (data.counts[filterDate] ?? 0);
  const form = booking ?? blankBooking(data.today, data.default_location_id);

  const shiftMonth = (step: number): void => {
    const next = new Date(year, month - 1 + step, 1);
    setCal({ year: next.getFullYear(), month: next.getMonth() + 1 });
  };

  const openBooking = (): void => {
    setError('');
    setBooking(blankBooking(data.today, data.default_location_id));
    setBookingOpen(true);
  };

  const submitBooking = (event: FormEvent): void => {
    event.preventDefault();
    save.mutate(form);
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
              {data.appointments.length} {data.appointments.length === 1 ? 'visit' : 'visits'}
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
                      title={`${MONTHS[month - 1]} ${year}`}
                      cells={cells}
                      cellLabel={(cell) => `${cell.count > 0 ? `${cell.count} appointment${cell.count === 1 ? '' : 's'} on ` : 'No appointments on '}${cell.key}`}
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
                    items={['Scheduled', 'Completed', 'Missed', 'Cancelled'].map((label) => ({ key: label, label }))}
                  />
                  <LegendGroup
                    title={t('physio.patients_appointments_chain_page.type')}
                    items={['Initial', 'Follow-up', 'Re-assessment', 'Discharge'].map((label) => ({ key: label, label }))}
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

        {error !== '' && !bookingOpen ? <Alert tone="danger">{error}</Alert> : null}

        {data.appointments.length === 0 ? (
          <EmptyState
            title={t('physio.patients_appointments_chain_page.no_appointments_yet')}
            description={t('physio.patients_appointments_chain_page.scheduled_visits_for_this_patient_will')}
            icon={CalendarDaysIcon}
            actions={(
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
                    <span>{appointment.type_label}</span>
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
          open={bookingOpen}
          locked={save.isPending}
          onClose={() => setBookingOpen(false)}
          size="wide"
        >
          <form onSubmit={submitBooking}>
            <Fieldset disabled={save.isPending}>
              <Stack gap="4">
                <Card title={t('physio.patients_appointments_chain_page.patient')} subtitle={t('physio.patients_appointments_chain_page.patient_is_pre_filled_for_this_visit')}>
                  <Stack gap="3">
                    <Cluster>
                      <Avatar size="md" tone="primary" fallback={data.initials} />
                      <div className="min-w-0">
                        <Text weight="medium" truncate>{data.name}</Text>
                        {data.file_no ? <Text tone="muted">{data.file_no}</Text> : null}
                      </div>
                    </Cluster>
                    {!data.reminders_enabled ? <Alert tone="warning">{t('physio.patients_appointments_chain_page.reminders_are_off_for_this_patient')}</Alert> : null}
                  </Stack>
                </Card>

                <Grid>
                  <Field id="booking-date" label={t('physio.patients_appointments_chain_page.date')} required>
                    <DatePicker id="booking-date" required value={form.bookingDate} onChange={(value) => setBooking({ ...form, bookingDate: value })} />
                  </Field>
                  <Field id="booking-time" label={t('physio.patients_appointments_chain_page.time')} required>
                    <Cluster>
                      <Input id="booking-time-hour" type="text" inputMode="numeric" maxLength={2} placeholder="9" required aria-label={t('physio.patients_appointments_chain_page.hour')} value={form.bookingTimeHour} onChange={(event) => setBooking({ ...form, bookingTimeHour: event.target.value })} />
                      <span aria-hidden="true">:</span>
                      <Input id="booking-time-minute" type="text" inputMode="numeric" maxLength={2} placeholder="00" required aria-label={t('physio.patients_appointments_chain_page.minute')} value={form.bookingTimeMinute} onChange={(event) => setBooking({ ...form, bookingTimeMinute: event.target.value })} />
                      <div role="group" aria-label={t('physio.patients_appointments_chain_page.am_or_pm')} className="flex gap-1">
                        {(['AM', 'PM'] as const).map((period) => (
                          <Button
                            key={period}
                            variant={form.bookingTimePeriod === period ? 'primary' : 'secondary'}
                            type="button"
                            onClick={() => setBooking({ ...form, bookingTimePeriod: period })}
                          >
                            {period}
                          </Button>
                        ))}
                      </div>
                    </Cluster>
                  </Field>
                  <Field id="booking-dur" label={t('physio.patients_appointments_chain_page.duration')} required>
                    <Select id="booking-dur" required value={form.bookingDuration} onChange={(event) => setBooking({ ...form, bookingDuration: event.target.value })}>
                      {Object.entries(data.durations).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                    </Select>
                  </Field>
                  <Field id="booking-location" label={t('physio.patients_appointments_chain_page.location')} required>
                    <Stack gap="2">
                      <div role="group" aria-label={t('physio.patients_appointments_chain_page.location')} className="flex flex-wrap gap-2">
                        <Button variant={form.bookingLocationType === 'clinic' ? 'primary' : 'secondary'} type="button" onClick={() => setBooking({ ...form, bookingLocationType: 'clinic' })}>{t('physio.patients_appointments_chain_page.clinic_2')}</Button>
                        <Button variant={form.bookingLocationType === 'private' ? 'primary' : 'secondary'} type="button" onClick={() => setBooking({ ...form, bookingLocationType: 'private', bookingTherapistLocationId: '' })}>{t('physio.patients_appointments_chain_page.private_2')}</Button>
                      </div>
                      {form.bookingLocationType === 'clinic' && (data.locations.length > 1 || data.requires_clinic_location) ? (
                        <Select id="booking-location-id" aria-label={t('physio.patients_appointments_chain_page.clinic_location')} value={form.bookingTherapistLocationId} onChange={(event) => setBooking({ ...form, bookingTherapistLocationId: event.target.value })}>
                          <option value="">{t('physio.patients_appointments_chain_page.select')}</option>
                          {data.locations.map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}
                        </Select>
                      ) : null}
                    </Stack>
                  </Field>
                  <Field id="booking-type" label={t('physio.patients_appointments_chain_page.appointment_type')} full>
                    <div role="radiogroup" aria-label={t('physio.patients_appointments_chain_page.appointment_type')} className="flex flex-wrap gap-2">
                      {Object.entries(data.types).map(([value, label]) => (
                        <Button
                          key={value}
                          variant={form.bookingType === value ? 'primary' : 'secondary'}
                          type="button"
                          role="radio"
                          aria-checked={form.bookingType === value}
                          onClick={() => setBooking({ ...form, bookingType: value })}
                        >
                          {label}
                        </Button>
                      ))}
                    </div>
                  </Field>
                  <Field id="booking-notes" label={t('physio.patients_appointments_chain_page.pre_session_notes')} full>
                    <Textarea id="booking-notes" rows={3} maxLength={5000} placeholder={t('physio.patients_appointments_chain_page.pre_session_notes_or_reminders')} value={form.bookingNotes} onChange={(event) => setBooking({ ...form, bookingNotes: event.target.value })} />
                  </Field>
                </Grid>

                {error !== '' ? <Alert tone="danger">{error}</Alert> : null}

                <Cluster>
                  <Button variant="secondary" type="button" disabled={save.isPending} onClick={() => setBookingOpen(false)}>{t('physio.patients_appointments_chain_page.cancel')}</Button>
                  <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('physio.patients_appointments_chain_page.saving')}>{t('physio.patients_appointments_chain_page.save_appointment')}</Button>
                </Cluster>
              </Stack>
            </Fieldset>
          </form>
        </FormModal>

        <FormModal
          title={detail?.detail.patient_name || t('physio.patients_appointments_chain_page.appointment')}
          subtitle={detail ? t('physio.patients_appointments_chain_page.date_label_time_label_duration_minutes_min', { date_label: detail.detail.date_label, time_label: detail.detail.time_label, duration_minutes: detail.detail.duration_minutes }) : ''}
          dialogId="appointment-detail"
          size="wide"
          open={detail !== null}
          onClose={() => setDetail(null)}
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
                        <span>{detail.detail.timezone_name}</span>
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
              <Cluster>
                <Button variant="danger" type="button" onClick={() => setPendingDelete(detail)}>{t('physio.patients_appointments_chain_page.delete')}</Button>
              </Cluster>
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
          onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id)}
          confirmLabel={t('physio.patients_appointments_chain_page.delete')}
          busy={remove.isPending}
          busyLabel={t('physio.patients_appointments_chain_page.deleting')}
          confirmDisabled={remove.isPending || pendingDelete === null}
          variant="danger"
        >
          <Text>{t('physio.patients_appointments_chain_page.are_you_sure_you_want_to_delete_the')}<strong>{pendingDelete?.detail.patient_name || t('physio.patients_appointments_chain_page.this_patient')}</strong>?
          </Text>
        </ConfirmModal>
      </Stack>
    </Page>
  );
}
