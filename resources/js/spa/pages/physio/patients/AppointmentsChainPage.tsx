import { Textarea } from '../../../components/form/Textarea';
import { Select } from '../../../components/form/Select';
import { Input } from '../../../components/form/Input';
import { Button } from '../../../components/ui/Button';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import {
  BuildingOffice2Icon,
  CalendarDaysIcon,
  ChevronLeftIcon,
  ChevronRightIcon,
  ClockIcon,
  DocumentTextIcon,
  HomeIcon,
  InformationCircleIcon,
} from '@heroicons/react/24/outline';
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { FormModal } from '../../../components/modal/FormModal';
import { EmptyState } from '../../../components/ui/EmptyState';
import { api } from '../../../lib/api/client';
import { queryKeys } from '../../../lib/api/queryKeys';
import { Page } from '../../../components/ui/Page';
import { PageHeader } from '../../../components/ui/PageHeader';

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
const WEEKDAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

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

  if (patientId === '' || query.isPending || !query.data) {
    return <h1>Appointment chain</h1>;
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

  return (
    <Page>
      <PageHeader title="Appointments" />

    <div>
      <div>
        <div>
          <p>Patient</p>
          <h1>Appointment chain</h1>
          <p>
            {data.name}
            <span aria-hidden="true">·</span>
            {data.appointments.length} {data.appointments.length === 1 ? 'visit' : 'visits'}
          </p>
        </div>
        <div>
          {data.appointments.length > 0 ? (
            <div ref={filterRef}>
              <div>
                <Button variant="secondary"
                  type="button"

                  aria-expanded={filterOpen}
                  aria-controls="pac-filter-calendar"
                  onClick={() => { setLegendOpen(false); setFilterOpen((open) => !open); }}
                >
                  <CalendarDaysIcon aria-hidden="true" />
                  <span>{filterLabel}</span>
                  {filterDate && filteredCount > 0 ? <span>{filteredCount}</span> : null}
                </Button>
                {filterDate ? (
                  <Button variant="secondary" type="button" onClick={() => setFilterDate(null)}>Clear</Button>
                ) : null}
              </div>
              {filterOpen ? (
                <div id="pac-filter-calendar">
                  <div role="dialog" aria-label="Filter appointments by date">
                    <div>
                      <Button variant="secondary" type="button" aria-label="Previous month" onClick={() => shiftMonth(-1)}>
                        <ChevronLeftIcon aria-hidden="true" />
                      </Button>
                      <p>{MONTHS[month - 1]} {year}</p>
                      <Button variant="secondary" type="button" aria-label="Next month" onClick={() => shiftMonth(1)}>
                        <ChevronRightIcon aria-hidden="true" />
                      </Button>
                    </div>
                    <div aria-hidden="true">
                      {WEEKDAYS.map((label) => <span key={label}>{label}</span>)}
                    </div>
                    <div role="grid" aria-label="Month days">
                      {cells.map((cell) => (
                        <Button variant="secondary"
                          key={`${cell.key}-${cell.inMonth ? 'in' : 'out'}`}
                          type="button"
                          role="gridcell"

                          aria-pressed={cell.isSelected}
                          aria-label={`${cell.count > 0 ? `${cell.count} appointment${cell.count === 1 ? '' : 's'} on ` : 'No appointments on '}${cell.key}`}
                          onClick={() => { setFilterDate(cell.key); setFilterOpen(false); }}
                        >
                          <span>{cell.day}</span>
                          {cell.count > 0 ? <span>{cell.count}</span> : null}
                        </Button>
                      ))}
                    </div>
                    <p>Days with visits show a count. Pick a day to filter the timeline.</p>
                  </div>
                </div>
              ) : null}
            </div>
          ) : null}

          <div ref={legendRef}>
            <Button variant="secondary" type="button" aria-expanded={legendOpen} aria-controls="pac-legend-panel" aria-label="Appointment legends" onClick={() => { setFilterOpen(false); setLegendOpen((open) => !open); }}>
              <InformationCircleIcon aria-hidden="true" />
            </Button>
            {legendOpen ? (
              <div id="pac-legend-panel" role="dialog" aria-label="Appointment legends">
                <p>Status</p>
                <ul>
                  <li><span aria-hidden="true" /> Scheduled</li>
                  <li><span aria-hidden="true" /> Completed</li>
                  <li><span aria-hidden="true" /> Missed</li>
                  <li><span aria-hidden="true" /> Cancelled</li>
                </ul>
                <p>Type</p>
                <ul>
                  <li><span aria-hidden="true" /> Initial</li>
                  <li><span aria-hidden="true" /> Follow-up</li>
                  <li><span aria-hidden="true" /> Re-assessment</li>
                  <li><span aria-hidden="true" /> Discharge</li>
                </ul>
                <p>Location</p>
                <ul>
                  <li><BuildingOffice2Icon aria-hidden="true" /> Clinic</li>
                  <li><HomeIcon aria-hidden="true" /> Private</li>
                </ul>
              </div>
            ) : null}
          </div>

          <Button variant="secondary" type="button" onClick={openBooking}>
            <CalendarDaysIcon aria-hidden="true" />
            Schedule
          </Button>
        </div>
      </div>

      {error !== '' && !bookingOpen ? <p>{error}</p> : null}

      {data.appointments.length === 0 ? (
        <EmptyState
          title="No appointments yet"
          description="Scheduled visits for this patient will appear here as a timeline."
          icon={CalendarDaysIcon}
          actions={(
            <Button variant="secondary" type="button" onClick={openBooking}>
              <CalendarDaysIcon aria-hidden="true" />
              Schedule first visit
            </Button>
          )}
        />
      ) : null}

      {filterDate && visible.length === 0 ? (
        <EmptyState title="No visits on this day" description="Try another date, or clear the filter to see the full chain." icon={CalendarDaysIcon} />
      ) : null}

      {visible.length > 0 ? (
        <ol aria-label="Appointment timeline">
          {visible.map((appointment) => (
            <li
              key={appointment.id}
              className={[
                `pac-node pac-node--${appointment.status_value}`,
                appointment.is_today ? 'pac-node--today' : '',
                appointment.is_upcoming ? 'pac-node--upcoming' : '',
                appointment.is_past ? 'pac-node--past' : '',
              ].filter(Boolean).join(' ')}
              data-date={appointment.date}
            >
              <div aria-hidden="true">
                <span />
              </div>
              <article>
                <div>
                  <div>
                    <time dateTime={appointment.date}>{appointment.date_label}</time>
                    {appointment.time_label ? <span>{appointment.time_label}</span> : null}
                    {appointment.is_today ? <span>Today</span> : null}
                    {appointment.is_upcoming ? <span>Upcoming</span> : null}
                  </div>
                  <div>
                    <span>{appointment.status_label}</span>
                    <span>{appointment.type_label}</span>
                  </div>
                </div>
                <div>
                  <div>
                    {appointment.duration ? (
                      <span>
                        <ClockIcon aria-hidden="true" />
                        {appointment.duration} min
                      </span>
                    ) : null}
                    <span>
                      {appointment.is_private
                        ? <HomeIcon aria-hidden="true" />
                        : <BuildingOffice2Icon aria-hidden="true" />}
                      {appointment.location_label}
                    </span>
                    {appointment.injury_title ? (
                      <span>
                        <DocumentTextIcon aria-hidden="true" />
                        {appointment.injury_title}
                      </span>
                    ) : null}
                  </div>
                  <Button variant="secondary" type="button" onClick={() => setDetail(appointment)}>
                    Manage
                  </Button>
                </div>
                {appointment.notes ? <p>{appointment.notes}</p> : null}
              </article>
            </li>
          ))}
        </ol>
      ) : null}

      <FormModal
        title="New appointment"
        subtitle="Schedule a session for this patient."
        dialogId="patient-booking-appointment"
        open={bookingOpen}
        locked={save.isPending}
        onClose={() => setBookingOpen(false)}
      >
        <form onSubmit={submitBooking}>
          <fieldset disabled={save.isPending}>
            <div>
              <p>Patient</p>
              <div>
                <div>
                  <div aria-hidden="true">{data.initials}</div>
                  <div>
                    <div>{data.name}</div>
                    {data.file_no ? <div>{data.file_no}</div> : null}
                  </div>
                </div>
                <p>Patient is pre-filled for this visit.</p>
                {!data.reminders_enabled ? <p>Reminders are off for this patient.</p> : null}
              </div>
            </div>
            <div />
            <div>
              <p>Schedule</p>
              <div>
                <div>
                  <label htmlFor="booking-date">Date <span>*</span></label>
                  <Input id="booking-date" type="date" required value={form.bookingDate} onChange={(event) => setBooking({ ...form, bookingDate: event.target.value })} />
                </div>
                <div>
                  <span>Time <span>*</span></span>
                  <div>
                    <Input id="booking-time-hour" type="text" inputMode="numeric" maxLength={2} placeholder="9" required aria-label="Hour" value={form.bookingTimeHour} onChange={(event) => setBooking({ ...form, bookingTimeHour: event.target.value })} />
                    <span aria-hidden="true">:</span>
                    <Input id="booking-time-minute" type="text" inputMode="numeric" maxLength={2} placeholder="00" required aria-label="Minute" value={form.bookingTimeMinute} onChange={(event) => setBooking({ ...form, bookingTimeMinute: event.target.value })} />
                    <div role="group" aria-label="AM or PM">
                      {(['AM', 'PM'] as const).map((period) => (
                        <Button variant="secondary" key={period} type="button" onClick={() => setBooking({ ...form, bookingTimePeriod: period })}>{period}</Button>
                      ))}
                    </div>
                  </div>
                </div>
                <div>
                  <label htmlFor="booking-dur">Duration <span>*</span></label>
                  <Select id="booking-dur" required value={form.bookingDuration} onChange={(event) => setBooking({ ...form, bookingDuration: event.target.value })}>
                    {Object.entries(data.durations).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                  </Select>
                </div>
                <div>
                  <span>Location <span>*</span></span>
                  <div role="group" aria-label="Location">
                    <Button variant="secondary" type="button" onClick={() => setBooking({ ...form, bookingLocationType: 'clinic' })}>Clinic</Button>
                    <Button variant="secondary" type="button" onClick={() => setBooking({ ...form, bookingLocationType: 'private', bookingTherapistLocationId: '' })}>Private</Button>
                  </div>
                  {form.bookingLocationType === 'clinic' && (data.locations.length > 1 || data.requires_clinic_location) ? (
                    <Select id="booking-location-id" aria-label="Clinic location" value={form.bookingTherapistLocationId} onChange={(event) => setBooking({ ...form, bookingTherapistLocationId: event.target.value })}>
                      <option value="">— Select —</option>
                      {data.locations.map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}
                    </Select>
                  ) : null}
                </div>
              </div>
            </div>
            <div />
            <div>
              <p>Appointment type</p>
              <div>
                <div role="radiogroup" aria-label="Appointment type">
                  {Object.entries(data.types).map(([value, label]) => (
                    <Button variant="secondary" key={value} type="button" role="radio" aria-checked={form.bookingType === value} onClick={() => setBooking({ ...form, bookingType: value })}>{label}</Button>
                  ))}
                </div>
              </div>
            </div>
            <div />
            <div>
              <p>Notes</p>
              <div>
                <label htmlFor="booking-notes">Pre-session notes</label>
                <Textarea id="booking-notes" rows={3} maxLength={5000} placeholder="Pre-session notes or reminders…" value={form.bookingNotes} onChange={(event) => setBooking({ ...form, bookingNotes: event.target.value })} />
              </div>
            </div>
          </fieldset>
          {error !== '' ? <p>{error}</p> : null}
          <div>
            <Button variant="secondary" type="button" disabled={save.isPending} onClick={() => setBookingOpen(false)}>Cancel</Button>
            <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">Save appointment</Button>
          </div>
        </form>
      </FormModal>

      <FormModal
        title={detail?.detail.patient_name || 'Appointment'}
        subtitle={detail ? `${detail.detail.date_label} — ${detail.detail.time_label} · ${detail.detail.duration_minutes} min` : ''}
        dialogId="appt-detail" size="wide"
        open={detail !== null}
        onClose={() => setDetail(null)}
        teleport
      >
        {detail ? (
          <>
            <div>
              <table>
                <tbody>
                  {detail.detail.timezone_name ? (
                    <tr>
                      <th scope="row">Time zone</th>
                      <td>
                        <span>{detail.detail.timezone_name}</span>
                        {detail.detail.timezone_note ? <p>{detail.detail.timezone_note}</p> : null}
                      </td>
                    </tr>
                  ) : null}
                  <tr>
                    <th scope="row">Type</th>
                    <td><span>{detail.detail.type_label}</span></td>
                  </tr>
                  <tr>
                    <th scope="row">Location</th>
                    <td><span>{detail.detail.location_label}</span></td>
                  </tr>
                  <tr>
                    <th scope="row">Status</th>
                    <td><span>{detail.detail.status_label}</span></td>
                  </tr>
                  {detail.detail.phone_display ? (
                    <tr>
                      <th scope="row">Phone</th>
                      <td><a href={`tel:${detail.detail.phone ?? ''}`}>{detail.detail.phone_display}</a></td>
                    </tr>
                  ) : null}
                  {detail.detail.notes ? (
                    <tr>
                      <th scope="row">Notes</th>
                      <td><span>{detail.detail.notes}</span></td>
                    </tr>
                  ) : null}
                </tbody>
              </table>
              {!detail.detail.reminders_enabled ? <p>Reminders are off for this patient</p> : null}
            </div>
            <div>
              <Button variant="danger" type="button" onClick={() => setPendingDelete(detail)}>Delete</Button>
            </div>
          </>
        ) : null}
      </FormModal>

      <ConfirmModal
        title="Delete appointment"
        subtitle="This action cannot be undone."
        dialogId="patient-chain-appointment-delete"
        open={pendingDelete !== null}
        locked={remove.isPending}
        onClose={() => setPendingDelete(null)}
         onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id)} confirmLabel="Delete" busy={remove.isPending} busyLabel="Deleting…" confirmDisabled={remove.isPending || pendingDelete === null} variant="danger"
      >
        <p>
          Are you sure you want to delete the appointment for <strong>{pendingDelete?.detail.patient_name || 'this patient'}</strong>?
        </p>
      </ConfirmModal>
    </div>
  
  
    </Page>
  );
}
