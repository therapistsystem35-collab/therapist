import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import type { EventClickArg, EventDropArg, EventInput } from '@fullcalendar/core';
import type { DateClickArg, EventResizeDoneArg } from '@fullcalendar/interaction';
import { ChevronLeftIcon, ChevronRightIcon, FunnelIcon, InboxIcon, InformationCircleIcon } from '@heroicons/react/24/outline';
import { Calendar } from '../../components/calendar/Calendar';
import { BusyButton } from '../../components/loading/BusyButton';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { EmptyState } from '../../components/ui/EmptyState';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { physioBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';

type Detail = {
  id: string;
  patientName: string;
  dateLabel: string;
  timeLabel: string;
  durationMinutes: number;
  timezoneFriendlyName: string | null;
  timezoneMismatchNote: string | null;
  typeLabel: string;
  typeClass: string;
  locationLabel: string;
  statusLabel: string;
  displayStatusValue: string;
  phone: string | null;
  phoneDisplay: string | null;
  notes: string | null;
  remindersEnabled: boolean;
};

type CalendarEvent = EventInput & {
  extendedProps?: {
    appointment_id?: string;
    pending_request?: boolean;
    detail?: Detail;
    duration_minutes?: number;
  };
};

type CalendarPayload = {
  events: CalendarEvent[];
  now: string;
  stats: { today: number; remaining_week: number; missed_week: number };
  booking_enabled: boolean;
  locations: { id: string; name: string }[];
  default_location_id: string;
  requires_clinic_location: boolean;
  durations: Record<string, string>;
  types: Record<string, string>;
};

type SearchHit = { key: string; kind: 'patient' | 'guest'; id: string; name: string; phone: string | null };

type RequestChoice = { value: string; label: string; hint: string; needsName: boolean; needsRelationship: boolean };

type RequestRow = {
  id: string;
  name: string;
  typeLabel: string;
  dateLabel: string;
  timeLabel: string;
  durationLabel: string;
  locationName: string;
  phone: string;
  conflictText: string | null;
  canAccept: boolean;
  needsChoice: boolean;
  timeLeft: string;
  accept: { lead: string; choices: RequestChoice[]; name: string };
};

type BookingForm = {
  newDate: string;
  newTimeHour: string;
  newTimeMinute: string;
  newTimePeriod: 'AM' | 'PM';
  newDuration: string;
  newType: string;
  newLocationType: 'clinic' | 'private';
  newTherapistLocationId: string;
  newNotes: string;
  selectedPatientId: string;
  newPatient: string;
};

type Filters = { status: string; location: string; source: string; patient: string; guest: string };

const PAGE_CSS = [
  'css/filament/Physio/Pages/appointments-fullcalendar.css',
  'css/filament/Physio/Pages/appointments.css',
  'css/filament/Physio/Pages/booking-requests.css',
];

const VIEWS = { day: 'timeGridDay', week: 'timeGridWeek', month: 'dayGridMonth' } as const;

function firstError(error: unknown): string {
  const body = (error as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } }).response?.data;
  const first = body?.errors ? Object.values(body.errors)[0]?.[0] : undefined;
  return first ?? body?.message ?? 'Could not save.';
}

function wall(date: Date): { date: string; time: string } {
  const month = String(date.getUTCMonth() + 1).padStart(2, '0');
  const day = String(date.getUTCDate()).padStart(2, '0');
  const hour = String(date.getUTCHours()).padStart(2, '0');
  const minute = String(date.getUTCMinutes()).padStart(2, '0');
  return { date: `${date.getUTCFullYear()}-${month}-${day}`, time: `${hour}:${minute}` };
}

function blankBooking(date: string, locationId: string): BookingForm {
  return {
    newDate: date,
    newTimeHour: '9',
    newTimeMinute: '00',
    newTimePeriod: 'AM',
    newDuration: '45',
    newType: 'followup',
    newLocationType: 'clinic',
    newTherapistLocationId: locationId,
    newNotes: '',
    selectedPatientId: '',
    newPatient: '',
  };
}

export function AppointmentsPage(): ReactNode {
  usePageStyles({ page: PAGE_CSS, bundles: physioBundleStyles('Appointments') });
  const [params] = useSearchParams();
  const queryClient = useQueryClient();
  const calendarRef = useRef<import('@fullcalendar/react').default>(null);
  const filters = useRef<Filters>({ status: 'all', location: 'all', source: 'all', patient: '', guest: '' });
  const [filter, setFilter] = useState<Filters>(filters.current);
  const [view, setView] = useState<'day' | 'week' | 'month'>(params.get('date') ? 'day' : 'day');
  const [title, setTitle] = useState('');
  const [meta, setMeta] = useState<CalendarPayload | null>(null);
  const [term, setTerm] = useState('');
  const [hits, setHits] = useState<SearchHit[]>([]);
  const [picked, setPicked] = useState('');
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [bookingOpen, setBookingOpen] = useState(false);
  const [booking, setBooking] = useState<BookingForm | null>(null);
  const [detail, setDetail] = useState<Detail | null>(null);
  const [pendingDelete, setPendingDelete] = useState<Detail | null>(null);
  const [capacity, setCapacity] = useState<{ message: string; retry: () => Promise<void> } | null>(null);
  const [sheetOpen, setSheetOpen] = useState(params.get('booking_requests') === '1');
  const [accepting, setAccepting] = useState<RequestRow | null>(null);
  const [choice, setChoice] = useState('');
  const [rejecting, setRejecting] = useState<string[]>([]);
  const [reason, setReason] = useState('time_unavailable');
  const [reasonText, setReasonText] = useState('');
  const [error, setError] = useState('');

  filters.current = filter;

  const search = useQuery({
    queryKey: queryKeys.physio.calendarPatients(term),
    enabled: term.trim().length >= 2 && picked === '',
    queryFn: async () => (await api.get<{ results: SearchHit[] }>('/physio/calendar/patients', { params: { q: term } })).data.results,
  });

  useEffect(() => {
    setHits(search.data ?? []);
  }, [search.data]);

  const requests = useQuery({
    queryKey: queryKeys.physio.bookingRequests,
    enabled: sheetOpen && meta?.booking_enabled === true,
    queryFn: async () => (await api.get<{ rows: RequestRow[]; reasons: { value: string; label: string }[] }>('/physio/booking-requests')).data,
  });

  const refetch = (): void => {
    calendarRef.current?.getApi().refetchEvents();
  };

  const move = async (id: string, date: string, time: string, duration: number | null, confirm: boolean): Promise<boolean> => {
    const response = await api.post<{ saved?: boolean; needs_confirm?: boolean; capacity?: { appointments: number; capacity: number } }>(
      `/physio/calendar/appointments/${encodeURIComponent(id)}/move`,
      { date, time, duration, confirm_capacity: confirm },
    );
    if (response.data.needs_confirm) {
      return false;
    }
    return true;
  };

  const onMove = (info: EventDropArg | EventResizeDoneArg, duration: number | null): void => {
    const id = String(info.event.extendedProps.appointment_id ?? '');
    const start = info.event.start;
    if (id === '' || start === null) {
      info.revert();
      return;
    }
    const parts = wall(start);
    move(id, parts.date, parts.time, duration, false).then((saved) => {
      if (saved) {
        refetch();
        return;
      }
      info.revert();
      setCapacity({
        message: 'This time is over the clinic booking capacity.',
        retry: async () => {
          await move(id, parts.date, parts.time, duration, true);
          setCapacity(null);
          refetch();
        },
      });
    }).catch((reason: unknown) => {
      info.revert();
      setError(firstError(reason));
    });
  };

  const save = useMutation({
    mutationFn: async (form: BookingForm & { confirm_capacity?: boolean }) => (
      await api.post<{ saved?: boolean; needs_confirm?: boolean }>('/physio/calendar/appointments', form)
    ).data,
    onSuccess: (result, form) => {
      if (result.needs_confirm) {
        setCapacity({
          message: 'This time is over the clinic booking capacity.',
          retry: async () => {
            await api.post('/physio/calendar/appointments', { ...form, confirm_capacity: true });
            setCapacity(null);
            setBookingOpen(false);
            refetch();
          },
        });
        return;
      }
      setBookingOpen(false);
      setError('');
      refetch();
    },
    onError: (reason: unknown) => setError(firstError(reason)),
  });

  const remove = useMutation({
    mutationFn: async (id: string) => api.delete(`/physio/calendar/appointments/${encodeURIComponent(id)}`),
    onSuccess: () => {
      setPendingDelete(null);
      setDetail(null);
      refetch();
    },
    onError: (reason: unknown) => setError(firstError(reason)),
  });

  const accept = useMutation({
    mutationFn: async (row: RequestRow) => api.post(`/physio/booking-requests/${encodeURIComponent(row.id)}/accept`, {
      choice: row.needsChoice ? choice : '',
      full_name: row.accept.name,
    }),
    onSuccess: async () => {
      setAccepting(null);
      setChoice('');
      await queryClient.invalidateQueries({ queryKey: queryKeys.physio.bookingRequests });
      refetch();
    },
    onError: (reason: unknown) => setError(firstError(reason)),
  });

  const reject = useMutation({
    mutationFn: async () => api.post('/physio/booking-requests/reject', { ids: rejecting, reason, text: reasonText }),
    onSuccess: async () => {
      setRejecting([]);
      setReasonText('');
      await queryClient.invalidateQueries({ queryKey: queryKeys.physio.bookingRequests });
      refetch();
    },
    onError: (reason: unknown) => setError(firstError(reason)),
  });

  const openBooking = (date: string): void => {
    setError('');
    setBooking(blankBooking(date, meta?.default_location_id ?? ''));
    setBookingOpen(true);
  };

  const changeView = (next: 'day' | 'week' | 'month'): void => {
    setView(next);
    calendarRef.current?.getApi().changeView(VIEWS[next]);
    void api.post('/physio/calendar/view', { view: next });
  };

  const form = booking;
  const filtersActive = filter.status !== 'all' || filter.location !== 'all' || filter.source !== 'all';

  return (
    <div className="appointments-page">
      <div className="appt-row1">
        <div className="appt-row1__lead">
          <h1 className="appointments-page__title">Appointments</h1>
        </div>
        <div className="appt-stat-strip" role="group" aria-label="Appointment summary">
          <span className="appt-stat-strip__item"><span className="appt-stat-strip__label">Today</span><span className="appt-stat-strip__value">{meta?.stats.today ?? '—'}</span></span>
          <span className="appt-stat-strip__sep" aria-hidden="true">·</span>
          <span className="appt-stat-strip__item"><span className="appt-stat-strip__label">Remaining<span className="appt-phone-only"> this week</span></span><span className="appt-stat-strip__value">{meta?.stats.remaining_week ?? '—'}</span></span>
          <span className="appt-stat-strip__sep" aria-hidden="true">·</span>
          <span className="appt-stat-strip__item"><span className="appt-stat-strip__label">Missed<span className="appt-phone-only"> this week</span></span><span className="appt-stat-strip__value">{meta?.stats.missed_week ?? '—'}</span></span>
        </div>
      </div>

      <div className="appt-row2">
        <div className="appt-row2__left">
          <button type="button" className="pp-btn-secondary" onClick={() => {
            const today = new Date();
            const month = String(today.getMonth() + 1).padStart(2, '0');
            const day = String(today.getDate()).padStart(2, '0');
            openBooking(`${today.getFullYear()}-${month}-${day}`);
          }}>New appointment</button>
          <div className="search-wrap appt-search appt-search--expanded">
            <input
              className="appt-search__input"
              aria-label="Search patients"
              placeholder="Search patients"
              value={picked || term}
              onChange={(event) => {
                setPicked('');
                setTerm(event.target.value);
                if (filter.patient !== '' || filter.guest !== '') {
                  setFilter({ ...filter, patient: '', guest: '' });
                }
              }}
            />
            {picked !== '' ? (
              <button type="button" className="appt-search__clear" onClick={() => { setPicked(''); setTerm(''); setFilter({ ...filter, patient: '', guest: '' }); }}>Clear</button>
            ) : null}
            {hits.length > 0 && picked === '' ? (
              <div className="appt-toolbar-patient-dropdown" role="listbox">
                {hits.map((hit) => (
                  <button
                    key={hit.key}
                    type="button"
                    role="option"
                    className="appt-toolbar-patient-dropdown__row"
                    onClick={() => {
                      setPicked(hit.name);
                      setHits([]);
                      setFilter({ ...filter, patient: hit.kind === 'patient' ? hit.id : '', guest: hit.kind === 'guest' ? hit.name : '' });
                    }}
                  >
                    <div className="appt-toolbar-patient-dropdown__name">{hit.name}</div>
                    <div className="appt-toolbar-patient-dropdown__phone">{hit.kind === 'guest' ? 'Walk-in' : hit.phone}</div>
                  </button>
                ))}
              </div>
            ) : null}
          </div>
          <button type="button" className={filtersActive ? 'appt-icon-btn appt-icon-btn--active' : 'appt-icon-btn'} aria-label="Filters" onClick={() => setFiltersOpen((open) => !open)}>
            <FunnelIcon className="appt-icon appt-icon--sm" aria-hidden="true" />
          </button>
          {meta?.booking_enabled ? (
            <button type="button" className="appt-icon-btn brs__trigger" aria-label="Booking requests" onClick={() => setSheetOpen(true)}>
              <InboxIcon className="appt-icon appt-icon--sm" aria-hidden="true" />
              <span className="brs__trigger-label">Requests</span>
              {(requests.data?.rows.length ?? 0) > 0 ? <span className="brs__badge">{requests.data?.rows.length}</span> : null}
            </button>
          ) : null}
          <button type="button" className="appt-icon-btn" aria-label="View legends" title="View legends">
            <InformationCircleIcon className="appt-icon appt-icon--sm" aria-hidden="true" />
          </button>
        </div>
        <div className="appt-row2__right">
          <div className="appt-row2__nav" role="group" aria-label="Calendar navigation">
            <button type="button" className="nav-btn" aria-label="Previous" onClick={() => calendarRef.current?.getApi().prev()}><ChevronLeftIcon className="appt-icon appt-icon--md" aria-hidden="true" /></button>
            <button type="button" className="nav-btn" aria-label="Next" onClick={() => calendarRef.current?.getApi().next()}><ChevronRightIcon className="appt-icon appt-icon--md" aria-hidden="true" /></button>
            <button type="button" className="today-btn" onClick={() => calendarRef.current?.getApi().today()}>Today</button>
            <span className="cal-title">{title}</span>
          </div>
          <div className="appt-row2__views">
            <div className="view-tabs" role="tablist" aria-label="Calendar view">
              {(['month', 'week', 'day'] as const).map((item) => (
                <button key={item} type="button" role="tab" aria-selected={view === item} className={view === item ? 'view-tab active' : 'view-tab'} onClick={() => changeView(item)}>
                  {item[0].toUpperCase() + item.slice(1)}
                </button>
              ))}
            </div>
          </div>
        </div>
      </div>

      {filtersOpen ? (
        <div className="appt-filters-popover">
          <label className="appt-filters-popover__label" htmlFor="appt-status-filter">Status</label>
          <select id="appt-status-filter" className="status-select" aria-label="Filter by status" value={filter.status} onChange={(event) => setFilter({ ...filter, status: event.target.value })}>
            <option value="all">All Statuses</option>
            <option value="scheduled">Scheduled</option>
            <option value="completed">Completed</option>
            <option value="cancelled">Cancelled</option>
            <option value="missed">Missed</option>
          </select>
          <label className="appt-filters-popover__label" htmlFor="appt-location-filter">Location</label>
          <select id="appt-location-filter" className="status-select" aria-label="Filter by location" value={filter.location} onChange={(event) => setFilter({ ...filter, location: event.target.value })}>
            <option value="all">All Locations</option>
            <option value="clinic">Clinic</option>
            <option value="private">Private</option>
          </select>
          {meta?.booking_enabled ? (
            <>
              <label className="appt-filters-popover__label" htmlFor="appt-source-filter">Source</label>
              <select id="appt-source-filter" className="status-select" value={filter.source} onChange={(event) => setFilter({ ...filter, source: event.target.value })}>
                <option value="all">All sources</option>
                <option value="online">Online booked</option>
              </select>
            </>
          ) : null}
        </div>
      ) : null}

      {error !== '' ? <p className="tm-error">{error}</p> : null}

      <div id="appt-fullcalendar" className="appt-fc-root">
        <Calendar
          ref={calendarRef}
          initialView={VIEWS[view]}
          initialDate={params.get('date') ?? undefined}
          now={meta?.now}
          height={640}
          datesSet={(arg) => setTitle(arg.view.title)}
          events={(info, success, failure) => {
            const current = filters.current;
            api.get<CalendarPayload>('/physio/calendar', {
              params: {
                start: info.startStr,
                end: info.endStr,
                status: current.status,
                location: current.location,
                source: current.source,
                patient: current.patient,
                guest: current.guest,
              },
            }).then((response) => {
              setMeta(response.data);
              success(response.data.events);
            }).catch((reason: unknown) => failure(reason as Error));
          }}
          eventClick={(info: EventClickArg) => {
            if (info.event.extendedProps.pending_request) {
              setSheetOpen(true);
              return;
            }
            const payload = info.event.extendedProps.detail as Detail | undefined;
            if (payload) setDetail(payload);
          }}
          dateClick={(info: DateClickArg) => openBooking(wall(info.date).date)}
          eventDrop={(info) => onMove(info, null)}
          eventResize={(info) => {
            const start = info.event.start;
            const end = info.event.end;
            const duration = start && end ? Math.max(1, Math.round((end.getTime() - start.getTime()) / 60000)) : null;
            onMove(info, duration);
          }}
        />
      </div>

      <FormModal title="New appointment" subtitle="Schedule a session." dialogId="appointment-booking" open={bookingOpen} locked={save.isPending} onClose={() => setBookingOpen(false)}>
        {form ? (
          <form onSubmit={(event: FormEvent) => { event.preventDefault(); save.mutate(form); }}>
            <fieldset className="tm-form-body" disabled={save.isPending}>
              <div className="tm-field">
                <label className="tm-label" htmlFor="new-patient">Patient <span className="tm-required">*</span></label>
                <input id="new-patient" className="tm-input" value={form.newPatient} placeholder="Walk-in name, or pick a patient below" onChange={(event) => setBooking({ ...form, newPatient: event.target.value, selectedPatientId: '' })} />
              </div>
              <div className="tm-grid">
                <div className="tm-field">
                  <label className="tm-label" htmlFor="new-date">Date <span className="tm-required">*</span></label>
                  <input id="new-date" type="date" required className="tm-input" value={form.newDate} onChange={(event) => setBooking({ ...form, newDate: event.target.value })} />
                </div>
                <div className="tm-field">
                  <span className="tm-label">Time <span className="tm-required">*</span></span>
                  <div className="tm-time-row">
                    <input aria-label="Hour" className="tm-input" value={form.newTimeHour} onChange={(event) => setBooking({ ...form, newTimeHour: event.target.value })} />
                    <span className="tm-time-row__sep">:</span>
                    <input aria-label="Minute" className="tm-input" value={form.newTimeMinute} onChange={(event) => setBooking({ ...form, newTimeMinute: event.target.value })} />
                    {(['AM', 'PM'] as const).map((period) => (
                      <button key={period} type="button" className={form.newTimePeriod === period ? 'tm-choice-btn is-selected' : 'tm-choice-btn'} onClick={() => setBooking({ ...form, newTimePeriod: period })}>{period}</button>
                    ))}
                  </div>
                </div>
                <div className="tm-field">
                  <label className="tm-label" htmlFor="new-dur">Duration</label>
                  <select id="new-dur" className="tm-input" value={form.newDuration} onChange={(event) => setBooking({ ...form, newDuration: event.target.value })}>
                    {Object.entries(meta?.durations ?? {}).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                  </select>
                </div>
                <div className="tm-field tm-field--full">
                  <div className="tm-type-grid tm-type-grid--quad" role="radiogroup" aria-label="Appointment type">
                    {Object.entries(meta?.types ?? {}).map(([value, label]) => (
                      <button key={value} type="button" role="radio" aria-checked={form.newType === value} className={form.newType === value ? 'tm-choice-btn is-selected' : 'tm-choice-btn'} onClick={() => setBooking({ ...form, newType: value })}>{label}</button>
                    ))}
                  </div>
                  <div className="tm-type-grid" role="group" aria-label="Location">
                    <button type="button" className={form.newLocationType === 'clinic' ? 'tm-choice-btn is-selected' : 'tm-choice-btn'} onClick={() => setBooking({ ...form, newLocationType: 'clinic' })}>Clinic</button>
                    <button type="button" className={form.newLocationType === 'private' ? 'tm-choice-btn is-selected' : 'tm-choice-btn'} onClick={() => setBooking({ ...form, newLocationType: 'private', newTherapistLocationId: '' })}>Private</button>
                  </div>
                </div>
                <div className="tm-field tm-field--full">
                  <label className="tm-label" htmlFor="new-notes">Notes</label>
                  <textarea id="new-notes" className="tm-input tm-input--textarea" rows={2} value={form.newNotes} onChange={(event) => setBooking({ ...form, newNotes: event.target.value })} />
                </div>
              </div>
            </fieldset>
            <div className="tm-footer">
              <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setBookingOpen(false)}>Cancel</button>
              <button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}><BusyButton busy={save.isPending} idleLabel="Save appointment" busyLabel="Saving…" /></button>
            </div>
          </form>
        ) : null}
      </FormModal>

      <FormModal
        title={detail?.patientName || 'Appointment'}
        subtitle={detail ? `${detail.dateLabel} — ${detail.timeLabel} · ${detail.durationMinutes} min` : ''}
        dialogId="appt-detail"
        modalClass="appt-detail-modal"
        open={detail !== null}
        onClose={() => setDetail(null)}
        teleport
      >
        {detail ? (
          <div className="dc-body">
            <table className="dc-kv-table">
              <tbody>
                <tr><th scope="row">Type</th><td><span className={`d-type-badge ${detail.typeClass}`}>{detail.typeLabel}</span></td></tr>
                <tr><th scope="row">Location</th><td>{detail.locationLabel}</td></tr>
                <tr><th scope="row">Status</th><td><span className={`d-status-pill ${detail.displayStatusValue}`}>{detail.statusLabel}</span></td></tr>
                {detail.notes ? <tr><th scope="row">Notes</th><td>{detail.notes}</td></tr> : null}
                {detail.timezoneFriendlyName ? <tr><th scope="row">Time zone</th><td>{detail.timezoneFriendlyName}{detail.timezoneMismatchNote ? <p className="dc-time-zone-note">{detail.timezoneMismatchNote}</p> : null}</td></tr> : null}
              </tbody>
            </table>
            <div className="dc-actions">
              <button type="button" className="tm-btn tm-btn--danger" onClick={() => setPendingDelete(detail)}>Delete</button>
            </div>
          </div>
        ) : null}
      </FormModal>

      {sheetOpen ? (
        <>
          <div className="brs__overlay" aria-hidden="true" onClick={() => setSheetOpen(false)} />
          <aside className="brs__sheet" role="dialog" aria-modal="true" aria-labelledby="brs-title">
            <header className="brs__head">
              <h2 id="brs-title" className="brs__title">Booking requests</h2>
              <button type="button" className="brs__close" aria-label="Close" onClick={() => setSheetOpen(false)}>×</button>
            </header>
            {(requests.data?.rows.length ?? 0) === 0 ? (
              <EmptyState size="compact" title="No requests waiting" description="New online booking requests show up here." icon={InboxIcon} />
            ) : requests.data?.rows.map((row) => (
              <article key={row.id} className="brs__row">
                <p className="brs__name">{row.name}</p>
                <p className="brs__meta">{row.typeLabel} · {row.dateLabel} · {row.timeLabel} · {row.durationLabel}</p>
                {row.locationName ? <p className="brs__meta">{row.locationName}</p> : null}
                {row.conflictText ? <p className="brs__meta">{row.conflictText}</p> : null}
                <p className="brs__meta">{row.timeLeft}</p>
                <div className="brs__actions">
                  {row.canAccept ? <button type="button" className="tm-btn tm-btn--primary brs__btn" onClick={() => (row.needsChoice ? setAccepting(row) : accept.mutate(row))}>Accept</button> : null}
                  <button type="button" className="tm-btn tm-btn--danger brs__btn" onClick={() => setRejecting([row.id])}>Reject</button>
                </div>
              </article>
            ))}
          </aside>
        </>
      ) : null}

      <FormModal title="Accept request" subtitle={accepting?.accept.lead} dialogId="brs-accept" open={accepting !== null} onClose={() => setAccepting(null)}>
        {accepting ? (
          <div className="tm-form-body">
            {accepting.accept.choices.map((item) => (
              <button key={item.value} type="button" className={choice === item.value ? 'tm-choice-btn is-selected' : 'tm-choice-btn'} onClick={() => setChoice(item.value)}>{item.label}</button>
            ))}
            <div className="tm-footer">
              <button type="button" className="tm-btn tm-btn--primary" disabled={choice === '' || accept.isPending} onClick={() => accept.mutate(accepting)}>
                <BusyButton busy={accept.isPending} idleLabel="Accept" busyLabel="Accepting…" />
              </button>
            </div>
          </div>
        ) : null}
      </FormModal>

      <ConfirmModal title="Reject request" subtitle="The patient is not notified from this step." dialogId="brs-reject" open={rejecting.length > 0} locked={reject.isPending} onClose={() => setRejecting([])} footer={(
        <>
          <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setRejecting([])}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--danger" disabled={reject.isPending} onClick={() => reject.mutate()}>
            <BusyButton busy={reject.isPending} idleLabel="Reject" busyLabel="Rejecting…" />
          </button>
        </>
      )}>
        <label className="tm-label" htmlFor="reject-reason">Reason</label>
        <select id="reject-reason" className="tm-input" value={reason} onChange={(event) => setReason(event.target.value)}>
          {(requests.data?.reasons ?? [{ value: 'time_unavailable', label: 'Time no longer available' }]).map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
        </select>
        {reason === 'other' ? <textarea className="tm-input tm-input--textarea" maxLength={200} value={reasonText} onChange={(event) => setReasonText(event.target.value)} /> : null}
      </ConfirmModal>

      <ConfirmModal title="Save this time?" subtitle={capacity?.message} dialogId="appt-capacity" open={capacity !== null} onClose={() => setCapacity(null)} footer={(
        <>
          <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setCapacity(null)}>Change the time</button>
          <button type="button" className="tm-btn tm-btn--primary" onClick={() => { void capacity?.retry(); }}>Save anyway</button>
        </>
      )} />

      <ConfirmModal title="Delete appointment" subtitle="This action cannot be undone." dialogId="appt-delete" open={pendingDelete !== null} locked={remove.isPending} onClose={() => setPendingDelete(null)} footer={(
        <>
          <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setPendingDelete(null)}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending || pendingDelete === null} onClick={() => pendingDelete && remove.mutate(pendingDelete.id)}>
            <BusyButton busy={remove.isPending} idleLabel="Delete" busyLabel="Deleting…" />
          </button>
        </>
      )}>
        <p className="tm-confirm-text">Delete the appointment for <strong className="tm-confirm-name">{pendingDelete?.patientName || 'this patient'}</strong>?</p>
      </ConfirmModal>
    </div>
  );
}
