import { Text } from '../../../components/ui/Text';
import { Textarea } from '../../../components/form/Textarea';
import { Select } from '../../../components/form/Select';
import { Input } from '../../../components/form/Input';
import { Field } from '../../../components/form/Field';
import { Fieldset } from '../../../components/form/Fieldset';
import { MonthGrid } from '../../../components/calendar/MonthGrid';
import { Avatar } from '../../../components/ui/Avatar';
import { InlineLink } from '../../../components/ui/InlineLink';
import { LegendGroup } from '../../../components/ui/LegendGroup';
import { MetaItem } from '../../../components/ui/MetaItem';
import { PopoverAnchor, PopoverPanel } from '../../../components/ui/Popover';
import { Button } from '../../../components/ui/Button';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { BuildingOffice2Icon, CalendarDaysIcon, ClockIcon, DocumentTextIcon, HomeIcon, Icon, InformationCircleIcon } from '../../../components/icons';
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { FormModal } from '../../../components/modal/FormModal';
import { Alert } from '../../../components/ui/Alert';
import { Badge } from '../../../components/ui/Badge';
import { Card } from '../../../components/ui/Card';
import { DescriptionList } from '../../../components/ui/DescriptionList';
import { EmptyState } from '../../../components/ui/EmptyState';
import { api } from '../../../lib/api/client';
import { queryKeys } from '../../../lib/api/queryKeys';
import { Page } from '../../../components/ui/Page';
import { PageHeader } from '../../../components/ui/PageHeader';
import { Timeline } from '../../../components/ui/Timeline';
import { Cluster, Grid, Stack } from '../../../components/ui/layout';
import { PatientRecordNav } from './PatientRecordNav';
import { usePageMeta } from '../../../lib/shell/pageMeta';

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
    title: 'Appointments',
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: 'Patients' },
      { url: patientId === '' ? null : `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`, label: 'Patient' },
      { url: null, label: 'Appointments' },
    ],
  });
  const queryClient = useQueryClient();
  const query = useQuery({
    queryKey: queryKeys.physio.appointments(patientId),
    enabled: patientId !== '',
    queryFn: async () => (await api.get<ChainPayload>(`/physio/patients/${encodeURIComponent(patientId)}/appointments`)).data,
  });
  const [filterOpen, setFilterOpen] = useState(false);
  const [legendOpen, setLegendOpen] = useState(false);
  const [filterDate, setFilterDate] = useState<string | null>(null);
  const [cal, setCal] = useState<{ year: number; month: number } | null>(null);
  const [bookingOpen, setBookingOpen] = useState(false);
  const [booking, setBooking] = useState<BookingForm | null>(null);
  const [detail, setDetail] = useState<ChainAppointment | null>(null);
  const [pendingDelete, setPendingDelete] = useState<ChainAppointment | null>(null);
  const [error, setError] = useState('');
  const filterRef = useRef<HTMLDivElement>(null);
  const legendRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!filterOpen && !legendOpen) return;
    const onPointer = (event: MouseEvent): void => {
      const target = event.target as Node;
      if (filterOpen && filterRef.current && !filterRef.current.contains(target)) setFilterOpen(false);
      if (legendOpen && legendRef.current && !legendRef.current.contains(target)) setLegendOpen(false);
    };
    document.addEventListener('mousedown', onPointer);
    return () => document.removeEventListener('mousedown', onPointer);
  }, [filterOpen, legendOpen]);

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
        <EmptyState title="Choose a patient" description="Open visits from a patient profile." size="compact" icon={CalendarDaysIcon} />
      </Page>
    );
  }

  if (query.isPending) {
    return <Page><Text tone="muted">Loading appointments…</Text></Page>;
  }

  if (!query.data) {
    return (
      <Page>
        <EmptyState title="No record" description="This patient is not on your list." size="compact" icon={CalendarDaysIcon} />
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
          title="Appointments"
          subtitle={data.name}
          meta={(
            <Text as="span" tone="muted">
              {data.appointments.length} {data.appointments.length === 1 ? 'visit' : 'visits'}
              {data.file_no ? ` · File No ${data.file_no}` : ''}
            </Text>
          )}
          actions={(
            <Cluster>
              {data.appointments.length > 0 ? (
                <PopoverAnchor ref={filterRef}>
                  <Cluster>
                    <Button
                      variant="secondary"
                      type="button"
                      aria-expanded={filterOpen}
                      aria-controls="chain-filter-calendar"
                      onClick={() => { setLegendOpen(false); setFilterOpen((open) => !open); }}
                    >
                      <Icon icon={CalendarDaysIcon} />
                      {filterLabel}
                      {filterDate && filteredCount > 0 ? ` (${filteredCount})` : ''}
                    </Button>
                    {filterDate ? (
                      <Button variant="secondary" type="button" onClick={() => setFilterDate(null)}>Clear</Button>
                    ) : null}
                  </Cluster>
                  {filterOpen ? (
                    <PopoverPanel id="chain-filter-calendar" width="md">
                      <div role="dialog" aria-label="Filter appointments by date">
                        <MonthGrid
                          title={`${MONTHS[month - 1]} ${year}`}
                          cells={cells}
                          cellLabel={(cell) => `${cell.count > 0 ? `${cell.count} appointment${cell.count === 1 ? '' : 's'} on ` : 'No appointments on '}${cell.key}`}
                          onPrevious={() => shiftMonth(-1)}
                          onNext={() => shiftMonth(1)}
                          onPick={(key) => { setFilterDate(key); setFilterOpen(false); }}
                          hint="Days with visits show a count. Pick a day to filter the timeline."
                        />
                      </div>
                    </PopoverPanel>
                  ) : null}
                </PopoverAnchor>
              ) : null}

              <PopoverAnchor ref={legendRef}>
                <Button variant="secondary" type="button" aria-expanded={legendOpen} aria-controls="chain-legend-panel" aria-label="Appointment legends" onClick={() => { setFilterOpen(false); setLegendOpen((open) => !open); }}>
                  <Icon icon={InformationCircleIcon} />
                </Button>
                {legendOpen ? (
                  <PopoverPanel id="chain-legend-panel" role="dialog" label="Appointment legends">
                    <Stack gap="3">
                      <LegendGroup
                        title="Status"
                        items={['Scheduled', 'Completed', 'Missed', 'Cancelled'].map((label) => ({ key: label, label }))}
                      />
                      <LegendGroup
                        title="Type"
                        items={['Initial', 'Follow-up', 'Re-assessment', 'Discharge'].map((label) => ({ key: label, label }))}
                      />
                      <LegendGroup
                        title="Location"
                        items={[
                          { key: 'clinic', label: <><Icon icon={BuildingOffice2Icon} /> Clinic</> },
                          { key: 'private', label: <><Icon icon={HomeIcon} /> Private</> },
                        ]}
                      />
                    </Stack>
                  </PopoverPanel>
                ) : null}
              </PopoverAnchor>

              <Button variant="primary" type="button" onClick={openBooking}>
                <Icon icon={CalendarDaysIcon} />
                Schedule
              </Button>
            </Cluster>
          )}
        />

        {error !== '' && !bookingOpen ? <Alert tone="danger">{error}</Alert> : null}

        {data.appointments.length === 0 ? (
          <EmptyState
            title="No appointments yet"
            description="Scheduled visits for this patient will appear here as a timeline."
            icon={CalendarDaysIcon}
            actions={(
              <Button variant="primary" type="button" onClick={openBooking}>
                <Icon icon={CalendarDaysIcon} />
                Schedule first visit
              </Button>
            )}
          />
        ) : null}

        {filterDate && visible.length === 0 ? (
          <EmptyState title="No visits on this day" description="Try another date, or clear the filter to see the full chain." icon={CalendarDaysIcon} />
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
                    {appointment.is_today ? <Badge>Today</Badge> : null}
                    {appointment.is_upcoming && !appointment.is_today ? <Badge tone="success">Upcoming</Badge> : null}
                  </Cluster>
                )}
                subtitle={(
                  <Cluster>
                    <Badge tone={statusTone(appointment.status_value)}>{appointment.status_label}</Badge>
                    <span>{appointment.type_label}</span>
                  </Cluster>
                )}
                actions={(
                  <Button variant="secondary" type="button" onClick={() => setDetail(appointment)}>Manage</Button>
                )}
              >
                <Stack gap="2">
                  <Cluster>
                    {appointment.duration ? <MetaItem icon={ClockIcon}>{appointment.duration} min</MetaItem> : null}
                    <MetaItem icon={appointment.is_private ? HomeIcon : BuildingOffice2Icon}>{appointment.location_label}</MetaItem>
                    {appointment.injury_title ? <MetaItem icon={DocumentTextIcon}>{appointment.injury_title}</MetaItem> : null}
                  </Cluster>
                  {appointment.notes ? <Text>{appointment.notes}</Text> : null}
                </Stack>
              </Card>
            )}
          />
        ) : null}

        <FormModal
          title="New appointment"
          subtitle="Schedule a session for this patient."
          dialogId="patient-booking-appointment"
          open={bookingOpen}
          locked={save.isPending}
          onClose={() => setBookingOpen(false)}
          size="wide"
        >
          <form onSubmit={submitBooking}>
            <Fieldset disabled={save.isPending}>
              <Stack gap="4">
                <Card title="Patient" subtitle="Patient is pre-filled for this visit.">
                  <Stack gap="3">
                    <Cluster>
                      <Avatar size="md" tone="primary" fallback={data.initials} />
                      <div className="min-w-0">
                        <Text weight="medium" truncate>{data.name}</Text>
                        {data.file_no ? <Text tone="muted">{data.file_no}</Text> : null}
                      </div>
                    </Cluster>
                    {!data.reminders_enabled ? <Alert tone="warning">Reminders are off for this patient.</Alert> : null}
                  </Stack>
                </Card>

                <Grid>
                  <Field id="booking-date" label="Date" required>
                    <Input id="booking-date" type="date" required value={form.bookingDate} onChange={(event) => setBooking({ ...form, bookingDate: event.target.value })} />
                  </Field>
                  <Field id="booking-time" label="Time" required>
                    <Cluster>
                      <Input id="booking-time-hour" type="text" inputMode="numeric" maxLength={2} placeholder="9" required aria-label="Hour" value={form.bookingTimeHour} onChange={(event) => setBooking({ ...form, bookingTimeHour: event.target.value })} />
                      <span aria-hidden="true">:</span>
                      <Input id="booking-time-minute" type="text" inputMode="numeric" maxLength={2} placeholder="00" required aria-label="Minute" value={form.bookingTimeMinute} onChange={(event) => setBooking({ ...form, bookingTimeMinute: event.target.value })} />
                      <div role="group" aria-label="AM or PM" className="flex gap-1">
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
                  <Field id="booking-dur" label="Duration" required>
                    <Select id="booking-dur" required value={form.bookingDuration} onChange={(event) => setBooking({ ...form, bookingDuration: event.target.value })}>
                      {Object.entries(data.durations).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                    </Select>
                  </Field>
                  <Field id="booking-location" label="Location" required>
                    <Stack gap="2">
                      <div role="group" aria-label="Location" className="flex flex-wrap gap-2">
                        <Button variant={form.bookingLocationType === 'clinic' ? 'primary' : 'secondary'} type="button" onClick={() => setBooking({ ...form, bookingLocationType: 'clinic' })}>Clinic</Button>
                        <Button variant={form.bookingLocationType === 'private' ? 'primary' : 'secondary'} type="button" onClick={() => setBooking({ ...form, bookingLocationType: 'private', bookingTherapistLocationId: '' })}>Private</Button>
                      </div>
                      {form.bookingLocationType === 'clinic' && (data.locations.length > 1 || data.requires_clinic_location) ? (
                        <Select id="booking-location-id" aria-label="Clinic location" value={form.bookingTherapistLocationId} onChange={(event) => setBooking({ ...form, bookingTherapistLocationId: event.target.value })}>
                          <option value="">— Select —</option>
                          {data.locations.map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}
                        </Select>
                      ) : null}
                    </Stack>
                  </Field>
                  <Field id="booking-type" label="Appointment type" full>
                    <div role="radiogroup" aria-label="Appointment type" className="flex flex-wrap gap-2">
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
                  <Field id="booking-notes" label="Pre-session notes" full>
                    <Textarea id="booking-notes" rows={3} maxLength={5000} placeholder="Pre-session notes or reminders…" value={form.bookingNotes} onChange={(event) => setBooking({ ...form, bookingNotes: event.target.value })} />
                  </Field>
                </Grid>

                {error !== '' ? <Alert tone="danger">{error}</Alert> : null}

                <Cluster>
                  <Button variant="secondary" type="button" disabled={save.isPending} onClick={() => setBookingOpen(false)}>Cancel</Button>
                  <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">Save appointment</Button>
                </Cluster>
              </Stack>
            </Fieldset>
          </form>
        </FormModal>

        <FormModal
          title={detail?.detail.patient_name || 'Appointment'}
          subtitle={detail ? `${detail.detail.date_label} — ${detail.detail.time_label} · ${detail.detail.duration_minutes} min` : ''}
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
                    label: 'Time zone',
                    value: (
                      <Stack gap="2">
                        <span>{detail.detail.timezone_name}</span>
                        {detail.detail.timezone_note ? <Text as="span" tone="muted" weight="regular">{detail.detail.timezone_note}</Text> : null}
                      </Stack>
                    ),
                  }] : []),
                  { label: 'Type', value: detail.detail.type_label },
                  { label: 'Location', value: detail.detail.location_label },
                  { label: 'Status', value: <Badge tone={statusTone(detail.detail.status_value)}>{detail.detail.status_label}</Badge> },
                  ...(detail.detail.phone_display ? [{
                    label: 'Phone',
                    value: <InlineLink href={`tel:${detail.detail.phone ?? ''}`}>{detail.detail.phone_display}</InlineLink>,
                  }] : []),
                  ...(detail.detail.notes ? [{ label: 'Notes', value: detail.detail.notes }] : []),
                ]}
              />
              {!detail.detail.reminders_enabled ? <Alert tone="warning">Reminders are off for this patient</Alert> : null}
              <Cluster>
                <Button variant="danger" type="button" onClick={() => setPendingDelete(detail)}>Delete</Button>
              </Cluster>
            </Stack>
          ) : null}
        </FormModal>

        <ConfirmModal
          title="Delete appointment"
          subtitle="This action cannot be undone."
          dialogId="patient-chain-appointment-delete"
          open={pendingDelete !== null}
          locked={remove.isPending}
          onClose={() => setPendingDelete(null)}
          onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id)}
          confirmLabel="Delete"
          busy={remove.isPending}
          busyLabel="Deleting…"
          confirmDisabled={remove.isPending || pendingDelete === null}
          variant="danger"
        >
          <Text>
            Are you sure you want to delete the appointment for <strong>{pendingDelete?.detail.patient_name || 'this patient'}</strong>?
          </Text>
        </ConfirmModal>
      </Stack>
    </Page>
  );
}
