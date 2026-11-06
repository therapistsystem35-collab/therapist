import { ErrorState } from '@/components/common/ErrorState';
import { Textarea } from '@/components/common/Textarea';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';
import { useRef, useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import type { EventClickArg, EventDropArg, EventInput } from '@fullcalendar/core';
import type { DateClickArg, EventResizeDoneArg } from '@fullcalendar/interaction';
import { ChevronLeftIcon, ChevronRightIcon, FunnelIcon, InboxIcon, InfoIcon } from '@/components/common/icons';
import { Calendar } from '@/components/common/canvas/calendar/Calendar';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Alert } from '@/components/common/Alert';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Drawer } from '@/components/common/Drawer';
import { EmptyState } from '@/components/common/EmptyState';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { toast } from '../../lib/toast/toast';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { DatePicker } from '@/components/common/DatePicker';
import { Combobox, ComboboxOption } from '@/components/common/Combobox';
import { t } from '@/lib/i18n/t';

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
  statusValue: string;
  displayStatusValue: string;
  canRevertToScheduled: boolean;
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
  strikes: number;
  strikesLabel: string;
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

type AppointmentStatusChoice = 'completed' | 'missed' | 'cancelled' | 'scheduled';

const STATUS_ACTIONS: { status: AppointmentStatusChoice; label: string }[] = [
  { status: 'completed', label: 'complete' },
  { status: 'missed', label: 'missed' },
  { status: 'cancelled', label: 'cancel' },
  { status: 'scheduled', label: 'scheduled' },
];

type Filters = { status: string; location: string; source: string; patient: string; guest: string };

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
  const [params] = useSearchParams();
  const queryClient = useQueryClient();
  const calendarRef = useRef<import('@fullcalendar/react').default>(null);
  const filters = useRef<Filters>({ status: 'all', location: 'all', source: 'all', patient: '', guest: '' });
  const [filter, setFilter] = useState<Filters>(filters.current);
  const [view, setView] = useState<'day' | 'week' | 'month'>(params.get('date') ? 'day' : 'day');
  const [title, setTitle] = useState('');
  const [meta, setMeta] = useState<CalendarPayload | null>(null);
  const [feedFailed, setFeedFailed] = useState(false);
  const [term, setTerm] = useState('');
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
    enabled: term.trim().length >= 2,
    queryFn: async () => (await api.get<{ results: SearchHit[] }>('/physio/calendar/patients', { params: { q: term } })).data.results,
  });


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
        message: t('physio.appointments_page.this_time_is_over_the_clinic_booking_capacity'),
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
          message: t('physio.appointments_page.this_time_is_over_the_clinic_booking_capacity'),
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

  const setStatus = useMutation({
    mutationFn: async ({ id, status }: { id: string; status: AppointmentStatusChoice }) => {
      await api.post(`/physio/calendar/appointments/${encodeURIComponent(id)}/status`, { status });
      return status;
    },
    onSuccess: (status) => {
      setDetail(null);
      toast({ title: t(`physio.appointment_status.done_${status}`), status: 'success' });
      refetch();
    },
    onError: (reason: unknown) => toast({ title: firstError(reason), status: 'danger' }),
  });

  const resetStrikes = useMutation({
    mutationFn: async (id: string) => (await api.post<{ message: string }>(`/physio/booking-requests/${encodeURIComponent(id)}/reset-strikes`)).data,
    onSuccess: async (result) => {
      toast({ title: result.message, status: 'success' });
      await queryClient.invalidateQueries({ queryKey: queryKeys.physio.bookingRequests });
    },
    onError: (reason: unknown) => toast({ title: firstError(reason), status: 'danger' }),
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
    <Page>
      <PageHeader title={t('physio.appointments_page.appointments')} subtitle={t('physio.appointments_page.calendar_and_booking_requests')} />

    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-3" role="group" aria-label={t('physio.appointments_page.appointment_summary')}>
          <span><span>{t('physio.appointments_page.today')}</span><span>{meta?.stats.today ?? '—'}</span></span>
          <span aria-hidden="true">·</span>
          <span><span>{t('physio.appointments_page.remaining')}<span>{t('physio.appointments_page.this_week')}</span></span><span>{meta?.stats.remaining_week ?? '—'}</span></span>
          <span aria-hidden="true">·</span>
          <span><span>{t('physio.appointments_page.missed')}<span>{t('physio.appointments_page.this_week')}</span></span><span>{meta?.stats.missed_week ?? '—'}</span></span>
      </div>

      <div className="flex flex-wrap items-center gap-2">
          <Button variant="secondary" type="button" onClick={() => {
            const today = new Date();
            const month = String(today.getMonth() + 1).padStart(2, '0');
            const day = String(today.getDate()).padStart(2, '0');
            openBooking(`${today.getFullYear()}-${month}-${day}`);
          }}>{t('physio.appointments_page.new_appointment')}</Button>
          <div className="flex items-center gap-2">
            <Combobox
                width="md"
                options={term.trim().length >= 2 ? (search.data ?? []) : []}
                getKey={(hit) => hit.key}
                value={picked === '' ? '' : `picked:${picked}`}
                valueLabel={picked}
                onChange={(hit) => {
                  setPicked(hit.name);
                  setTerm('');
                  setFilter({ ...filter, patient: hit.kind === 'patient' ? hit.id : '', guest: hit.kind === 'guest' ? hit.name : '' });
                }}
                onQueryChange={setTerm}
                loading={search.isFetching}
                renderValue={(hit) => hit.name}
                renderOption={(hit) => <ComboboxOption title={hit.name} meta={hit.kind === 'guest' ? t('physio.appointments_page.walk_in') : hit.phone} />}
                placeholder={t('physio.appointments_page.search_patients')}
                searchPlaceholder="Name or phone…"
                emptyText={term.trim().length < 2 ? t('physio.appointments_page.type_at_least_2_characters') : t('physio.appointments_page.no_patients_found')}
                aria-label={t('physio.appointments_page.search_patients')}
              />
            {picked !== '' ? (
              <Button variant="secondary" type="button" onClick={() => { setPicked(''); setTerm(''); setFilter({ ...filter, patient: '', guest: '' }); }}>{t('physio.appointments_page.clear')}</Button>
            ) : null}
          </div>
          <Button variant={filtersActive ? 'primary' : 'secondary'} type="button" aria-pressed={filtersActive} aria-label={t('physio.appointments_page.filters')} onClick={() => setFiltersOpen((open) => !open)}>
            <FunnelIcon aria-hidden="true" />
          </Button>
          {meta?.booking_enabled ? (
            <Button variant="secondary" type="button" aria-label={t('physio.appointments_page.booking_requests')} onClick={() => setSheetOpen(true)}>
              <InboxIcon aria-hidden="true" />
              <span>{t('physio.appointments_page.requests')}</span>
              {(requests.data?.rows.length ?? 0) > 0 ? <span>{requests.data?.rows.length}</span> : null}
            </Button>
          ) : null}
          <Button variant="secondary" type="button" aria-label={t('physio.appointments_page.view_legends')} title={t('physio.appointments_page.view_legends')}>
            <InfoIcon aria-hidden="true" />
          </Button>
        </div>
        <div>
          <div role="group" aria-label={t('physio.appointments_page.calendar_navigation')}>
            <Button variant="secondary" type="button" aria-label={t('physio.appointments_page.previous')} onClick={() => calendarRef.current?.getApi().prev()}><ChevronLeftIcon aria-hidden="true" /></Button>
            <Button variant="secondary" type="button" aria-label={t('physio.appointments_page.next')} onClick={() => calendarRef.current?.getApi().next()}><ChevronRightIcon aria-hidden="true" /></Button>
            <Button variant="secondary" type="button" onClick={() => calendarRef.current?.getApi().today()}>{t('physio.appointments_page.today')}</Button>
            <span>{title}</span>
          </div>
          <div>
            <div role="tablist" aria-label={t('physio.appointments_page.calendar_view')}>
              {(['month', 'week', 'day'] as const).map((item) => (
                <Button variant="secondary" key={item} type="button" role="tab" aria-selected={view === item} onClick={() => changeView(item)}>
                  {item[0].toUpperCase() + item.slice(1)}
                </Button>
              ))}
            </div>
          </div>
        </div>
      </div>

      {filtersOpen ? (
        <div>
          <label htmlFor="appointment-status-filter">{t('physio.appointments_page.status')}</label>
          <Select id="appointment-status-filter" aria-label={t('physio.appointments_page.filter_by_status')} value={filter.status} onChange={(event) => setFilter({ ...filter, status: event.target.value })}>
            <option value="all">{t('physio.appointments_page.all_statuses')}</option>
            <option value="scheduled">{t('physio.appointments_page.scheduled')}</option>
            <option value="completed">{t('physio.appointments_page.completed')}</option>
            <option value="cancelled">{t('physio.appointments_page.cancelled')}</option>
            <option value="missed">{t('physio.appointments_page.missed')}</option>
          </Select>
          <label htmlFor="appointment-location-filter">{t('physio.appointments_page.location')}</label>
          <Select id="appointment-location-filter" aria-label={t('physio.appointments_page.filter_by_location')} value={filter.location} onChange={(event) => setFilter({ ...filter, location: event.target.value })}>
            <option value="all">{t('physio.appointments_page.all_locations')}</option>
            <option value="clinic">{t('physio.appointments_page.clinic')}</option>
            <option value="private">{t('physio.appointments_page.private')}</option>
          </Select>
          {meta?.booking_enabled ? (
            <>
              <label htmlFor="appointment-source-filter">{t('physio.appointments_page.source')}</label>
              <Select id="appointment-source-filter" value={filter.source} onChange={(event) => setFilter({ ...filter, source: event.target.value })}>
                <option value="all">{t('physio.appointments_page.all_sources')}</option>
                <option value="online">{t('physio.appointments_page.online_booked')}</option>
              </Select>
            </>
          ) : null}
        </div>
      ) : null}

      {error !== '' ? <Alert tone="danger">{error}</Alert> : null}
      {feedFailed ? <ErrorState size="compact" onRetry={() => calendarRef.current?.getApi().refetchEvents()} /> : null}

      <div id="appointments-calendar">
        <Calendar
          ref={calendarRef}
          onlineLabel={t('physio.appointments_page.online_booked')}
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
              setFeedFailed(false);
              success(response.data.events);
            }).catch((reason: unknown) => {
              setFeedFailed(true);
              failure(reason as Error);
            });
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

      <FormModal title={t('physio.appointments_page.new_appointment')} subtitle={t('physio.appointments_page.schedule_a_session')} dialogId="appointment-booking" open={bookingOpen} locked={save.isPending} onClose={() => setBookingOpen(false)}>
        {form ? (
          <form onSubmit={(event: FormEvent) => { event.preventDefault(); save.mutate(form); }}>
            <fieldset disabled={save.isPending}>
              <div>
                <label htmlFor="new-patient">{t('physio.appointments_page.patient')}<span>*</span></label>
                <Input id="new-patient" value={form.newPatient} placeholder={t('physio.appointments_page.walk_in_name_or_pick_a_patient_below')} onChange={(event) => setBooking({ ...form, newPatient: event.target.value, selectedPatientId: '' })} />
              </div>
              <div>
                <div>
                  <label htmlFor="new-date">{t('physio.appointments_page.date')}<span>*</span></label>
                  <DatePicker id="new-date" required value={form.newDate} onChange={(value) => setBooking({ ...form, newDate: value })} />
                </div>
                <div>
                  <span>{t('physio.appointments_page.time')}<span>*</span></span>
                  <div>
                    <Input aria-label={t('physio.appointments_page.hour')} value={form.newTimeHour} onChange={(event) => setBooking({ ...form, newTimeHour: event.target.value })} />
                    <span>:</span>
                    <Input aria-label={t('physio.appointments_page.minute')} value={form.newTimeMinute} onChange={(event) => setBooking({ ...form, newTimeMinute: event.target.value })} />
                    {(['AM', 'PM'] as const).map((period) => (
                      <Button variant="secondary" key={period} type="button" onClick={() => setBooking({ ...form, newTimePeriod: period })}>{period}</Button>
                    ))}
                  </div>
                </div>
                <div>
                  <label htmlFor="new-dur">{t('physio.appointments_page.duration')}</label>
                  <Select id="new-dur" value={form.newDuration} onChange={(event) => setBooking({ ...form, newDuration: event.target.value })}>
                    {Object.entries(meta?.durations ?? {}).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                  </Select>
                </div>
                <div>
                  <div role="radiogroup" aria-label={t('physio.appointments_page.appointment_type')}>
                    {Object.entries(meta?.types ?? {}).map(([value, label]) => (
                      <Button variant="secondary" key={value} type="button" role="radio" aria-checked={form.newType === value} onClick={() => setBooking({ ...form, newType: value })}>{label}</Button>
                    ))}
                  </div>
                  <div role="group" aria-label={t('physio.appointments_page.location')}>
                    <Button variant="secondary" type="button" onClick={() => setBooking({ ...form, newLocationType: 'clinic' })}>{t('physio.appointments_page.clinic')}</Button>
                    <Button variant="secondary" type="button" onClick={() => setBooking({ ...form, newLocationType: 'private', newTherapistLocationId: '' })}>{t('physio.appointments_page.private')}</Button>
                  </div>
                </div>
                <div>
                  <label htmlFor="new-notes">{t('physio.appointments_page.notes')}</label>
                  <Textarea id="new-notes" rows={3} value={form.newNotes} onChange={(event) => setBooking({ ...form, newNotes: event.target.value })} />
                </div>
              </div>
            </fieldset>
            <div>
              <Button variant="secondary" type="button" onClick={() => setBookingOpen(false)}>{t('physio.appointments_page.cancel')}</Button>
              <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('physio.appointments_page.saving')}>{t('physio.appointments_page.save_appointment')}</Button>
            </div>
          </form>
        ) : null}
      </FormModal>

      <FormModal
        title={detail?.patientName || t('physio.appointments_page.appointment')}
        subtitle={detail ? t('physio.appointments_page.date_label_time_label_duration_minutes_min', { date_label: detail.dateLabel, time_label: detail.timeLabel, duration_minutes: detail.durationMinutes }) : ''}
        dialogId="appointment-detail" size="wide"
        open={detail !== null}
        onClose={() => setDetail(null)}
      >
        {detail ? (
          <Stack gap="4">
            <DescriptionList
              columns={2}
              items={[
                { label: t('physio.appointments_page.type'), value: detail.typeLabel },
                { label: t('physio.appointments_page.location'), value: detail.locationLabel },
                { label: t('physio.appointments_page.status'), value: detail.statusLabel },
                ...(detail.notes ? [{ label: t('physio.appointments_page.notes'), value: detail.notes }] : []),
                ...(detail.timezoneFriendlyName ? [{ label: t('physio.appointments_page.time_zone'), value: detail.timezoneFriendlyName }] : []),
              ]}
            />
            {detail.timezoneMismatchNote ? <Alert tone="warning">{detail.timezoneMismatchNote}</Alert> : null}
            <Cluster>
              {STATUS_ACTIONS
                .filter((action) => detail.statusValue !== action.status && (action.status !== 'scheduled' || detail.canRevertToScheduled))
                .map((action) => (
                  <Button
                    key={action.status}
                    variant={action.status === 'completed' ? 'primary' : 'secondary'}
                    type="button"
                    disabled={setStatus.isPending}
                    busy={setStatus.isPending && setStatus.variables?.status === action.status}
                    busyLabel={t('physio.appointment_status.updating')}
                    onClick={() => setStatus.mutate({ id: detail.id, status: action.status })}
                  >{t(`physio.appointment_status.${action.label}`)}</Button>
                ))}
              <Button variant="danger" type="button" disabled={setStatus.isPending} onClick={() => setPendingDelete(detail)}>{t('physio.appointments_page.delete')}</Button>
            </Cluster>
          </Stack>
        ) : null}
      </FormModal>

      {sheetOpen ? (
        <Drawer title={t('physio.appointments_page.booking_requests')} open={sheetOpen} onClose={() => setSheetOpen(false)}>
          <Stack gap="3">
            {requests.isError && requests.data === undefined ? (
              <ErrorState size="compact" onRetry={() => void requests.refetch()} retrying={requests.isFetching} />
            ) : (requests.data?.rows.length ?? 0) === 0 ? (
              <EmptyState size="compact" title={t('physio.appointments_page.no_requests_waiting')} description={t('physio.appointments_page.new_online_booking_requests_show_up_here')} icon={InboxIcon} />
            ) : requests.data?.rows.map((row) => (
              <div key={row.id} className="flex flex-col gap-2">
                <p>{row.name}</p>
                <p>{row.typeLabel} · {row.dateLabel} · {row.timeLabel} · {row.durationLabel}</p>
                {row.locationName ? <p>{row.locationName}</p> : null}
                {row.conflictText ? <p>{row.conflictText}</p> : null}
                <Cluster>
                  <p>{t('physio.appointment_status.missed_bookings')}: {row.strikesLabel}</p>
                  {row.strikes > 0 ? <Button variant="secondary" size="sm" type="button" disabled={resetStrikes.isPending} onClick={() => resetStrikes.mutate(row.id)}>{t('physio.appointment_status.reset')}</Button> : null}
                </Cluster>
                <p>{row.timeLeft}</p>
                <div className="flex flex-wrap items-center gap-2">
                  {row.canAccept ? <Button variant="primary" type="button" onClick={() => (row.needsChoice ? setAccepting(row) : accept.mutate(row))}>{t('physio.appointments_page.accept')}</Button> : null}
                  <Button variant="danger" type="button" onClick={() => setRejecting([row.id])}>{t('physio.appointments_page.reject')}</Button>
                </div>
              </div>
            ))}
          </Stack>
        </Drawer>
      ) : null}

      <FormModal title={t('physio.appointments_page.accept_request')} subtitle={accepting?.accept.lead} dialogId="brs-accept" open={accepting !== null} onClose={() => setAccepting(null)}>
        {accepting ? (
          <div>
            {accepting.accept.choices.map((item) => (
              <Button variant="secondary" key={item.value} type="button" onClick={() => setChoice(item.value)}>{item.label}</Button>
            ))}
            <div>
              <Button variant="primary" type="button" disabled={choice === '' || accept.isPending} onClick={() => accept.mutate(accepting)} busy={accept.isPending} busyLabel={t('physio.appointments_page.accepting')}>{t('physio.appointments_page.accept')}</Button>
            </div>
          </div>
        ) : null}
      </FormModal>

      <ConfirmModal title={t('physio.appointments_page.reject_request')} subtitle={t('physio.appointments_page.the_patient_is_not_notified_from_this_step')} dialogId="brs-reject" open={rejecting.length > 0} locked={reject.isPending} onClose={() => setRejecting([])}  onConfirm={() => reject.mutate()} confirmLabel={t('physio.appointments_page.reject')} busy={reject.isPending} busyLabel={t('physio.appointments_page.rejecting')} confirmDisabled={reject.isPending} variant="danger">
        <label htmlFor="reject-reason">{t('physio.appointments_page.reason')}</label>
        <Select id="reject-reason" value={reason} onChange={(event) => setReason(event.target.value)}>
          {(requests.data?.reasons ?? [{ value: 'time_unavailable', label: t('physio.appointments_page.time_no_longer_available') }]).map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
        </Select>
        {reason === 'other' ? <Textarea maxLength={200} value={reasonText} onChange={(event) => setReasonText(event.target.value)} /> : null}
      </ConfirmModal>

      <ConfirmModal title={t('physio.appointments_page.save_this_time')} subtitle={capacity?.message} dialogId="appointment-capacity" open={capacity !== null} onClose={() => setCapacity(null)}  onConfirm={() => { void capacity?.retry(); }} />

      <ConfirmModal title={t('physio.appointments_page.delete_appointment')} subtitle={t('physio.appointments_page.this_action_cannot_be_undone')} dialogId="appointment-delete" open={pendingDelete !== null} locked={remove.isPending} onClose={() => setPendingDelete(null)}  onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id)} confirmLabel={t('physio.appointments_page.delete')} busy={remove.isPending} busyLabel={t('physio.appointments_page.deleting')} confirmDisabled={remove.isPending || pendingDelete === null} variant="danger">
        <p>{t('physio.appointments_page.delete_the_appointment_for')}<strong>{pendingDelete?.patientName || t('physio.appointments_page.this_patient')}</strong>?</p>
      </ConfirmModal>
    </Page>
  );
}
