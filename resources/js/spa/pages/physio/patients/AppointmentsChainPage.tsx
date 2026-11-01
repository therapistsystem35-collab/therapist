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
import { BusyButton } from '../../../components/loading/BusyButton';
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { FormModal } from '../../../components/modal/FormModal';
import { EmptyState } from '../../../components/ui/EmptyState';
import { api } from '../../../lib/api/client';
import { queryKeys } from '../../../lib/api/queryKeys';
import { physioBundleStyles } from '../../../lib/styles/registry';
import { usePageStyles } from '../../../lib/styles/usePageStyles';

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

const PAGE_CSS = [
  'css/filament/Physio/Patient/patientDetails.css',
  'css/filament/Physio/Pages/appointments.css',
  'css/filament/Physio/Patient/patientAppointmentsChain.css',
  'css/filament/modal-overlay.css',
];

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
  usePageStyles({ page: PAGE_CSS, bundles: physioBundleStyles('PatientAppointmentsChain') });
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
    return <h1 className="pac-title">Appointment chain</h1>;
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
    <div className="pac-page patients-page page-container pp-page">
      <div className="pac-header">
        <div className="pac-header__titles">
          <p className="pac-eyebrow">Patient</p>
          <h1 className="pac-title">Appointment chain</h1>
          <p className="pac-sub">
            {data.name}
            <span className="pac-sub__sep" aria-hidden="true">·</span>
            {data.appointments.length} {data.appointments.length === 1 ? 'visit' : 'visits'}
          </p>
        </div>
        <div className="pac-header__actions">
          {data.appointments.length > 0 ? (
            <div className="pac-filter" ref={filterRef}>
              <div className="pac-filter__bar">
                <button
                  type="button"
                  className={filterDate || filterOpen ? 'pac-filter__btn pac-filter__btn--active' : 'pac-filter__btn'}
                  aria-expanded={filterOpen}
                  aria-controls="pac-filter-calendar"
                  onClick={() => { setLegendOpen(false); setFilterOpen((open) => !open); }}
                >
                  <CalendarDaysIcon className="pp-icon pp-icon--sm" aria-hidden="true" />
                  <span>{filterLabel}</span>
                  {filterDate && filteredCount > 0 ? <span className="pac-filter__count">{filteredCount}</span> : null}
                </button>
                {filterDate ? (
                  <button type="button" className="pac-filter__clear" onClick={() => setFilterDate(null)}>Clear</button>
                ) : null}
              </div>
              {filterOpen ? (
                <div id="pac-filter-calendar" className="pac-cal-wrap">
                  <div className="pac-cal" role="dialog" aria-label="Filter appointments by date">
                    <div className="pac-cal__nav">
                      <button type="button" className="pac-cal__nav-btn" aria-label="Previous month" onClick={() => shiftMonth(-1)}>
                        <ChevronLeftIcon className="pp-icon pp-icon--sm" aria-hidden="true" />
                      </button>
                      <p className="pac-cal__title">{MONTHS[month - 1]} {year}</p>
                      <button type="button" className="pac-cal__nav-btn" aria-label="Next month" onClick={() => shiftMonth(1)}>
                        <ChevronRightIcon className="pp-icon pp-icon--sm" aria-hidden="true" />
                      </button>
                    </div>
                    <div className="pac-cal__weekdays" aria-hidden="true">
                      {WEEKDAYS.map((label) => <span key={label}>{label}</span>)}
                    </div>
                    <div className="pac-cal__grid" role="grid" aria-label="Month days">
                      {cells.map((cell) => (
                        <button
                          key={`${cell.key}-${cell.inMonth ? 'in' : 'out'}`}
                          type="button"
                          role="gridcell"
                          className={[
                            'pac-cal__day',
                            cell.inMonth ? '' : 'pac-cal__day--muted',
                            cell.isToday ? 'pac-cal__day--today' : '',
                            cell.count > 0 ? 'pac-cal__day--has' : '',
                            cell.isSelected ? 'pac-cal__day--selected' : '',
                          ].filter(Boolean).join(' ')}
                          aria-pressed={cell.isSelected}
                          aria-label={`${cell.count > 0 ? `${cell.count} appointment${cell.count === 1 ? '' : 's'} on ` : 'No appointments on '}${cell.key}`}
                          onClick={() => { setFilterDate(cell.key); setFilterOpen(false); }}
                        >
                          <span className="pac-cal__day-num">{cell.day}</span>
                          {cell.count > 0 ? <span className="pac-cal__day-badge">{cell.count}</span> : null}
                        </button>
                      ))}
                    </div>
                    <p className="pac-cal__hint">Days with visits show a count. Pick a day to filter the timeline.</p>
                  </div>
                </div>
              ) : null}
            </div>
          ) : null}

          <div className="pac-legend" ref={legendRef}>
            <button type="button" className="pac-legend__btn" aria-expanded={legendOpen} aria-controls="pac-legend-panel" aria-label="Appointment legends" onClick={() => { setFilterOpen(false); setLegendOpen((open) => !open); }}>
              <InformationCircleIcon className="pp-icon pp-icon--sm" aria-hidden="true" />
            </button>
            {legendOpen ? (
              <div id="pac-legend-panel" className="pac-legend__card" role="dialog" aria-label="Appointment legends">
                <p className="pac-legend__heading">Status</p>
                <ul className="pac-legend__list">
                  <li><span className="leg-dot leg-dot--scheduled" aria-hidden="true" /> Scheduled</li>
                  <li><span className="leg-dot leg-dot--completed" aria-hidden="true" /> Completed</li>
                  <li><span className="leg-dot leg-dot--missed" aria-hidden="true" /> Missed</li>
                  <li><span className="leg-dot leg-dot--cancelled" aria-hidden="true" /> Cancelled</li>
                </ul>
                <p className="pac-legend__heading">Type</p>
                <ul className="pac-legend__list">
                  <li><span className="leg-dot leg-dot--square leg-dot--type-initial" aria-hidden="true" /> Initial</li>
                  <li><span className="leg-dot leg-dot--square leg-dot--type-followup" aria-hidden="true" /> Follow-up</li>
                  <li><span className="leg-dot leg-dot--square leg-dot--type-reassessment" aria-hidden="true" /> Re-assessment</li>
                  <li><span className="leg-dot leg-dot--square leg-dot--type-discharge" aria-hidden="true" /> Discharge</li>
                </ul>
                <p className="pac-legend__heading">Location</p>
                <ul className="pac-legend__list">
                  <li><BuildingOffice2Icon className="pp-icon pp-icon--sm pac-legend__loc-icon" aria-hidden="true" /> Clinic</li>
                  <li><HomeIcon className="pp-icon pp-icon--sm pac-legend__loc-icon" aria-hidden="true" /> Private</li>
                </ul>
              </div>
            ) : null}
          </div>

          <button type="button" className="pp-btn-secondary" onClick={openBooking}>
            <CalendarDaysIcon className="pp-icon pp-icon--sm" aria-hidden="true" />
            Schedule
          </button>
        </div>
      </div>

      {error !== '' && !bookingOpen ? <p className="pcd-field-error">{error}</p> : null}

      {data.appointments.length === 0 ? (
        <EmptyState
          title="No appointments yet"
          description="Scheduled visits for this patient will appear here as a timeline."
          icon={CalendarDaysIcon}
          actions={(
            <button type="button" className="pp-btn-secondary" onClick={openBooking}>
              <CalendarDaysIcon className="pp-icon pp-icon--sm" aria-hidden="true" />
              Schedule first visit
            </button>
          )}
        />
      ) : null}

      {filterDate && visible.length === 0 ? (
        <EmptyState title="No visits on this day" description="Try another date, or clear the filter to see the full chain." icon={CalendarDaysIcon} />
      ) : null}

      {visible.length > 0 ? (
        <ol className="pac-chain" aria-label="Appointment timeline">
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
              <div className="pac-node__rail" aria-hidden="true">
                <span className={`pac-node__dot pac-node__dot--${appointment.status_value}`} />
              </div>
              <article className="pac-card">
                <div className="pac-card__top">
                  <div className="pac-card__when">
                    <time dateTime={appointment.date}>{appointment.date_label}</time>
                    {appointment.time_label ? <span className="pac-card__time">{appointment.time_label}</span> : null}
                    {appointment.is_today ? <span className="pac-card__flag">Today</span> : null}
                    {appointment.is_upcoming ? <span className="pac-card__flag pac-card__flag--upcoming">Upcoming</span> : null}
                  </div>
                  <div className="pac-card__badges">
                    <span className={`d-status-pill ${appointment.status_value}`}>{appointment.status_label}</span>
                    <span className={`d-type-badge ${appointment.type_class}`}>{appointment.type_label}</span>
                  </div>
                </div>
                <div className="pac-card__meta">
                  <div className="pac-card__meta-items">
                    {appointment.duration ? (
                      <span className="pac-card__meta-item">
                        <ClockIcon className="pp-icon pp-icon--sm" aria-hidden="true" />
                        {appointment.duration} min
                      </span>
                    ) : null}
                    <span className="pac-card__meta-item">
                      {appointment.is_private
                        ? <HomeIcon className="pp-icon pp-icon--sm" aria-hidden="true" />
                        : <BuildingOffice2Icon className="pp-icon pp-icon--sm" aria-hidden="true" />}
                      {appointment.location_label}
                    </span>
                    {appointment.injury_title ? (
                      <span className="pac-card__meta-item pac-card__meta-item--case">
                        <DocumentTextIcon className="pp-icon pp-icon--sm" aria-hidden="true" />
                        {appointment.injury_title}
                      </span>
                    ) : null}
                  </div>
                  <button type="button" className="pac-card__manage" onClick={() => setDetail(appointment)}>
                    Manage
                  </button>
                </div>
                {appointment.notes ? <p className="pac-card__notes">{appointment.notes}</p> : null}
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
          <fieldset className="tm-form-body" disabled={save.isPending}>
            <div className="tm-section">
              <p className="tm-section__title">Patient</p>
              <div className="tm-field tm-field--full">
                <div className="tm-prefill-card">
                  <div className="tm-prefill-card__avatar" aria-hidden="true">{data.initials}</div>
                  <div className="tm-prefill-card__body">
                    <div className="tm-prefill-card__name">{data.name}</div>
                    {data.file_no ? <div className="tm-prefill-card__meta">{data.file_no}</div> : null}
                  </div>
                </div>
                <p className="tm-hint mt-1.5 text-xs">Patient is pre-filled for this visit.</p>
                {!data.reminders_enabled ? <p className="tm-hint mt-1.5 text-xs">Reminders are off for this patient.</p> : null}
              </div>
            </div>
            <div className="tm-divider" />
            <div className="tm-section">
              <p className="tm-section__title">Schedule</p>
              <div className="tm-grid">
                <div className="tm-field">
                  <label htmlFor="booking-date" className="tm-label">Date <span className="tm-required">*</span></label>
                  <input id="booking-date" type="date" required className="tm-input" value={form.bookingDate} onChange={(event) => setBooking({ ...form, bookingDate: event.target.value })} />
                </div>
                <div className="tm-field">
                  <span className="tm-label">Time <span className="tm-required">*</span></span>
                  <div className="tm-time-row">
                    <input id="booking-time-hour" type="text" inputMode="numeric" maxLength={2} placeholder="9" required aria-label="Hour" className="tm-input" value={form.bookingTimeHour} onChange={(event) => setBooking({ ...form, bookingTimeHour: event.target.value })} />
                    <span className="tm-time-row__sep" aria-hidden="true">:</span>
                    <input id="booking-time-minute" type="text" inputMode="numeric" maxLength={2} placeholder="00" required aria-label="Minute" className="tm-input" value={form.bookingTimeMinute} onChange={(event) => setBooking({ ...form, bookingTimeMinute: event.target.value })} />
                    <div className="tm-type-grid" role="group" aria-label="AM or PM">
                      {(['AM', 'PM'] as const).map((period) => (
                        <button key={period} type="button" className={form.bookingTimePeriod === period ? 'tm-choice-btn is-selected' : 'tm-choice-btn'} onClick={() => setBooking({ ...form, bookingTimePeriod: period })}>{period}</button>
                      ))}
                    </div>
                  </div>
                </div>
                <div className="tm-field">
                  <label htmlFor="booking-dur" className="tm-label">Duration <span className="tm-required">*</span></label>
                  <select id="booking-dur" required className="tm-input" value={form.bookingDuration} onChange={(event) => setBooking({ ...form, bookingDuration: event.target.value })}>
                    {Object.entries(data.durations).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                  </select>
                </div>
                <div className="tm-field tm-field--full">
                  <span className="tm-label">Location <span className="tm-required">*</span></span>
                  <div className="tm-type-grid" role="group" aria-label="Location">
                    <button type="button" className={form.bookingLocationType === 'clinic' ? 'tm-choice-btn is-selected' : 'tm-choice-btn'} onClick={() => setBooking({ ...form, bookingLocationType: 'clinic' })}>Clinic</button>
                    <button type="button" className={form.bookingLocationType === 'private' ? 'tm-choice-btn is-selected' : 'tm-choice-btn'} onClick={() => setBooking({ ...form, bookingLocationType: 'private', bookingTherapistLocationId: '' })}>Private</button>
                  </div>
                  {form.bookingLocationType === 'clinic' && (data.locations.length > 1 || data.requires_clinic_location) ? (
                    <select id="booking-location-id" className="tm-input" aria-label="Clinic location" value={form.bookingTherapistLocationId} onChange={(event) => setBooking({ ...form, bookingTherapistLocationId: event.target.value })}>
                      <option value="">— Select —</option>
                      {data.locations.map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}
                    </select>
                  ) : null}
                </div>
              </div>
            </div>
            <div className="tm-divider" />
            <div className="tm-section">
              <p className="tm-section__title">Appointment type</p>
              <div className="tm-field tm-field--full">
                <div className="tm-type-grid tm-type-grid--quad" role="radiogroup" aria-label="Appointment type">
                  {Object.entries(data.types).map(([value, label]) => (
                    <button key={value} type="button" role="radio" aria-checked={form.bookingType === value} className={form.bookingType === value ? 'tm-choice-btn is-selected' : 'tm-choice-btn'} onClick={() => setBooking({ ...form, bookingType: value })}>{label}</button>
                  ))}
                </div>
              </div>
            </div>
            <div className="tm-divider" />
            <div className="tm-section pb-1">
              <p className="tm-section__title">Notes</p>
              <div className="tm-field tm-field--full">
                <label htmlFor="booking-notes" className="tm-label">Pre-session notes</label>
                <textarea id="booking-notes" rows={2} maxLength={5000} placeholder="Pre-session notes or reminders…" className="tm-input tm-input--textarea" value={form.bookingNotes} onChange={(event) => setBooking({ ...form, bookingNotes: event.target.value })} />
              </div>
            </div>
          </fieldset>
          {error !== '' ? <p className="tm-error">{error}</p> : null}
          <div className="tm-footer">
            <button type="button" className="tm-btn tm-btn--cancel" disabled={save.isPending} onClick={() => setBookingOpen(false)}>Cancel</button>
            <button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}>
              <BusyButton busy={save.isPending} idleLabel="Save appointment" busyLabel="Saving…" />
            </button>
          </div>
        </form>
      </FormModal>

      <FormModal
        title={detail?.detail.patient_name || 'Appointment'}
        subtitle={detail ? `${detail.detail.date_label} — ${detail.detail.time_label} · ${detail.detail.duration_minutes} min` : ''}
        dialogId="appt-detail"
        modalClass="appt-detail-modal"
        open={detail !== null}
        onClose={() => setDetail(null)}
        teleport
      >
        {detail ? (
          <>
            <div className="dc-body">
              <table className="dc-kv-table">
                <tbody>
                  {detail.detail.timezone_name ? (
                    <tr>
                      <th scope="row">Time zone</th>
                      <td>
                        <span className="dc-kv-table__value">{detail.detail.timezone_name}</span>
                        {detail.detail.timezone_note ? <p className="dc-time-zone-note">{detail.detail.timezone_note}</p> : null}
                      </td>
                    </tr>
                  ) : null}
                  <tr>
                    <th scope="row">Type</th>
                    <td><span className={`d-type-badge ${detail.detail.type_class}`}>{detail.detail.type_label}</span></td>
                  </tr>
                  <tr>
                    <th scope="row">Location</th>
                    <td><span className="appt-loc-badge">{detail.detail.location_label}</span></td>
                  </tr>
                  <tr>
                    <th scope="row">Status</th>
                    <td><span className={`d-status-pill ${detail.detail.status_value}`}>{detail.detail.status_label}</span></td>
                  </tr>
                  {detail.detail.phone_display ? (
                    <tr>
                      <th scope="row">Phone</th>
                      <td><a className="dc-row__link" href={`tel:${detail.detail.phone ?? ''}`}>{detail.detail.phone_display}</a></td>
                    </tr>
                  ) : null}
                  {detail.detail.notes ? (
                    <tr>
                      <th scope="row">Notes</th>
                      <td><span className="dc-kv-table__value dc-kv-table__value--muted">{detail.detail.notes}</span></td>
                    </tr>
                  ) : null}
                </tbody>
              </table>
              {!detail.detail.reminders_enabled ? <p className="dc-time-zone-note">Reminders are off for this patient</p> : null}
            </div>
            <div className="dc-actions">
              <button type="button" className="tm-btn tm-btn--danger" onClick={() => setPendingDelete(detail)}>Delete</button>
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
        footer={(
          <>
            <button type="button" className="tm-btn tm-btn--cancel" disabled={remove.isPending} onClick={() => setPendingDelete(null)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending || pendingDelete === null} onClick={() => pendingDelete && remove.mutate(pendingDelete.id)}>
              <BusyButton busy={remove.isPending} idleLabel="Delete" busyLabel="Deleting…" />
            </button>
          </>
        )}
      >
        <p className="tm-confirm-text">
          Are you sure you want to delete the appointment for <strong className="tm-confirm-name">{pendingDelete?.detail.patient_name || 'this patient'}</strong>?
        </p>
      </ConfirmModal>
    </div>
  );
}
