import { useReadOnly } from '@/components/common/readOnly';
import { BookingRequestCard } from '@/components/common/appointments/BookingRequestCard';
import { RecentlyBooked } from '@/components/common/appointments/RecentlyBooked';
import { Text } from '@/components/common/Text';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { Badge } from '@/components/common/Badge';
import { BoxList } from '@/components/common/BoxList';
import { axiosFieldErrors } from '@/lib/api/errors';
import { ErrorState } from '@/components/common/ErrorState';
import { Textarea } from '@/components/common/Textarea';
import { FilterBar } from '@/components/common/FilterBar';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Select } from '@/components/common/Select';
import { Checkbox } from '@/components/common/Checkbox';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';
import { Field } from '@/components/common/Field';
import { Fieldset } from '@/components/common/Fieldset';
import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { useSearchParams } from 'react-router-dom';
import type { DateClickInfo, DateSelectInfo, EventClickInfo, EventDropInfo, EventResizeDoneInfo, EventSourceFuncInfo, EventInput } from '@fullcalendar/react';
import { Building2Icon, GlobeIcon, HouseIcon, Icon, InboxIcon } from '@/components/common/icons';
import { Calendar, type AppointmentsCalendarRef } from '@/components/common/canvas/calendar/Calendar';
import { CalendarFrame, CalendarFrameGrid } from '@/components/common/canvas/calendar/CalendarFrame';
import { useCalendarFrameSize } from '@/components/common/canvas/calendar/useCalendarFrameSize';
import { useMe } from '@/lib/auth/useMe';
import { listenCalendar } from '@/lib/realtime/echo';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Drawer } from '@/components/common/Drawer';
import { EmptyState } from '@/components/common/EmptyState';
import { Cluster, Stack } from '@/components/common/layout/layout';
import {
  fetchCalendarFeed,
  useAcceptBookingRequest,
  useBookingRequests,
  useCalendarPatientSearch,
  useCreateCalendarAppointment,
  useDeleteCalendarAppointment,
  useMoveCalendarAppointment,
  useRejectBookingRequests,
  useRememberCalendarView,
  useUpdateCalendarAppointment,
  useResetRequestStrikes,
  useSendProposalNow,
  useWithdrawTimeProposal,
  type BookingRequestRow,
  type CalendarAppointmentDetail,
  type CalendarBookingFields,
  type CalendarFeed,
  type CalendarFilters,
  type CalendarView,
} from '@/lib/api/physio/appointments';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { useMediaQuery } from '@/lib/hooks/useMediaQuery';
import { LegendGroup } from '@/components/common/LegendGroup';
import { Page } from '@/components/common/layout/Page';
import { AppointmentBookingFields, fromBookingPatch, toBookingErrors, toBookingFields } from './appointments/CalendarBookingFields';
import { AppointmentDetailModal } from './appointments/AppointmentDetailModal';
import { EditRequestDetailsDrawer } from './appointments/EditRequestDetailsDrawer';
import { ProposeTimeModal } from './appointments/ProposeTimeModal';
import { BookingPatientPicker } from './appointments/BookingPatientPicker';
import { AppointmentsHeader } from '@/components/common/appointments/AppointmentsHeader';
import { AppointmentsToolbar } from '@/components/common/appointments/AppointmentsToolbar';
import { MonthAgenda } from '@/components/common/appointments/MonthAgenda';
import { WeekAgenda, WeekLayoutSwitch, type WeekLayout } from '@/components/common/appointments/WeekAgenda';
import { effectiveDay, monthDays, toAgendaItems, weekDays, type AgendaItem } from '@/components/common/appointments/agendaModel';
import { periodLabel, type CalendarPeriod } from './appointments/periodLabel';
import { isSameDayRange, slotBooking, type SlotBooking } from './appointments/slotBooking';
import { durationsWith, editBookingFields, fromCalendarDetail } from './appointments/appointmentDetail';
import { useMutation } from '@tanstack/react-query';
import { queuePanelExport } from '@/lib/api/queuePanelExport';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

const VIEWS = { day: 'timeGridDay', week: 'timeGridWeek', month: 'dayGridMonth' } as const;
const APPOINTMENT_TYPE_COLORS: Record<string, string> = {
  initial: '#1a6b9e',
  followup: '#155a7f',
  reassessment: '#d97706',
  discharge: '#64748b',
};

function wall(date: Date): { date: string; time: string } {
  const month = String(date.getUTCMonth() + 1).padStart(2, '0');
  const day = String(date.getUTCDate()).padStart(2, '0');
  const hour = String(date.getUTCHours()).padStart(2, '0');
  const minute = String(date.getUTCMinutes()).padStart(2, '0');
  return { date: `${date.getUTCFullYear()}-${month}-${day}`, time: `${hour}:${minute}` };
}

/** The grid's slot length (calendarDefaults `slotDuration`). */
const SLOT_MINUTES = 30;

function blankBooking(date: string, locationId: string): CalendarBookingFields {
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
  usePageMeta({ title: t('physio.appointments_page.appointments') });
  const [params] = useSearchParams();
  const calendarRef = useRef<AppointmentsCalendarRef | null>(null);
  const frameRef = useRef<HTMLDivElement | null>(null);
  const filters = useRef<CalendarFilters>({ status: 'all', location: 'all', source: 'all', patient: '', guest: '' });
  const { data: me } = useMe();
  const readOnly = useReadOnly();
  useCalendarFrameSize(frameRef, calendarRef);
  const confirmCapacity = useRef(false);
  const [filter, setFilter] = useState<CalendarFilters>(filters.current);
  const [view, setView] = useState<CalendarView>('month');
  const [period, setPeriod] = useState<CalendarPeriod | null>(null);
  const [meta, setMeta] = useState<CalendarFeed | null>(null);
  const [feedFailed, setFeedFailed] = useState(false);
  const [loadingRange, setLoadingRange] = useState(false);
  const [term, setTerm] = useState('');
  const [picked, setPicked] = useState('');
  const [detail, setDetail] = useState<CalendarAppointmentDetail | null>(null);
  const [pendingDelete, setPendingDelete] = useState<CalendarAppointmentDetail | null>(null);
  const [sheetOpen, setSheetOpen] = useState(params.get('booking_requests') === '1');
  // The one request the drawer shows when it was opened from the calendar; null lists them all.
  const [requestKey, setRequestKey] = useState<string | null>(null);
  const openRequests = useCallback((key: string | null): void => {
    setRequestKey(key);
    setSheetOpen(true);
  }, []);
  // Below lg the week opens as a per-day agenda; below md the month is count buttons with the chosen day's list.
  const belowLg = useMediaQuery('(max-width: 1023px)');
  const phone = useMediaQuery('(max-width: 767px)');
  const [weekLayout, setWeekLayout] = useState<WeekLayout>('agenda');
  const [chosenDay, setChosenDay] = useState<string | null>(null);
  const [rejecting, setRejecting] = useState<string[]>([]);
  const [reason, setReason] = useState('time_unavailable');
  const [reasonText, setReasonText] = useState('');
  const [selected, setSelected] = useState<string[]>([]);
  // `?book=yyyy-MM-dd` opens the new-appointment form once the feed (and its defaults) is in.
  const bookParam = params.get('book');
  const bookedFromUrl = useRef(false);

  filters.current = filter;

  const refetch = useCallback((): void => {
    calendarRef.current?.getApi().refetchEvents();
  }, []);

  /*
   * The event source. It must keep one identity for the page's life: FullCalendar treats a new function
   * as a new source, drops the events it has and fetches again, and storing the answer re-renders the
   * page, so an inline function looped (events never settled, and the burst hit the rate limit). The
   * filters are read from a ref; a filter change asks for a refetch below.
   */
  const loadEvents = useCallback((info: EventSourceFuncInfo, success: (events: EventInput[]) => void, failure: (error: Error) => void): void => {
    fetchCalendarFeed({ start: info.startStr, end: info.endStr }, filters.current).then((feed) => {
      // FC7 can invoke the event source while rendering; defer page state updates.
      queueMicrotask(() => {
        setMeta(feed);
        setFeedFailed(false);
      });
      success(feed.events);
    }).catch((reason: unknown) => {
      queueMicrotask(() => setFeedFailed(true));
      failure(reason instanceof Error ? reason : new Error(String(reason)));
    });
  }, []);

  // Other tabs / accept-reject elsewhere: debounced feed refetch when Echo is configured.
  const calendarListenTimer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
  useEffect(() => {
    const channel = me?.inbox_channel;
    if (channel === undefined || channel === '') {
      return;
    }
    const stop = listenCalendar(channel, () => {
      clearTimeout(calendarListenTimer.current);
      calendarListenTimer.current = setTimeout(() => calendarRef.current?.getApi().refetchEvents(), 300);
    });
    return () => {
      clearTimeout(calendarListenTimer.current);
      stop();
    };
  }, [me?.inbox_channel]);

  const filtersChanged = useRef(false);
  useEffect(() => {
    if (!filtersChanged.current) {
      filtersChanged.current = true;
      return;
    }
    refetch();
  }, [filter, refetch]);

  const search = useCalendarPatientSearch(term);
  // Loaded whenever online booking is on, so the header button can count what is waiting.
  const requests = useBookingRequests(meta?.booking_enabled === true);
  const createAppointment = useCreateCalendarAppointment();
  const move = useMoveCalendarAppointment();
  const updateAppointment = useUpdateCalendarAppointment();
  const remove = useDeleteCalendarAppointment();
  const resetStrikes = useResetRequestStrikes();
  const acceptRequest = useAcceptBookingRequest();
  const reject = useRejectBookingRequests();
  const withdrawProposal = useWithdrawTimeProposal();
  const sendProposalNow = useSendProposalNow();
  const [proposing, setProposing] = useState<BookingRequestRow | null>(null);
  const [editing, setEditing] = useState<BookingRequestRow | null>(null);
  const rememberView = useRememberCalendarView();
  const exportPdf = useMutation({
    mutationFn: async (): Promise<boolean> => {
      const start = period?.start ?? calendarRef.current?.getApi().getDate() ?? new Date();
      const path = view === 'week'
        ? '/physio-dashboard/exports/appointments/week'
        : view === 'month'
          ? '/physio-dashboard/exports/appointments/month'
          : '/physio-dashboard/exports/appointments/day';

      return queuePanelExport(path, {
        year: start.getUTCFullYear(),
        month: start.getUTCMonth() + 1,
        day: start.getUTCDate(),
      });
    },
  });

  const booking = useFormModal(createAppointment, {
    empty: () => blankBooking('', ''),
    variables: (fields) => ({ ...fields, confirm_capacity: confirmCapacity.current }),
    onSaved: refetch,
  });
  // Edit of an existing appointment, from the detail modal; the target is the appointment as the feed sent it.
  const editBooking = useFormModal(updateAppointment, {
    empty: () => blankBooking('', ''),
    variables: (fields, target: CalendarAppointmentDetail | null) => ({ ...fields, id: target?.id ?? '', confirm_capacity: confirmCapacity.current }),
    onSaved: refetch,
  });
  const openEdit = (appointment: CalendarAppointmentDetail): void => {
    if (readOnly) return;
    confirmCapacity.current = false;
    setDetail(null);
    editBooking.openWith(editBookingFields(appointment), appointment);
  };
  const editNotesOnly = editBooking.target?.statusValue === 'cancelled';
  const accepting = useFormModal(acceptRequest, {
    empty: () => ({ choice: '', full_name: '', relationship: '', relationship_note: '', guardian_name: '' }),
    variables: (fields, row: BookingRequestRow | null) => ({ id: row?.id ?? '', ...fields }),
    onSaved: refetch,
  });
  const openAccept = (row: BookingRequestRow): void => accepting.openWith(
    { choice: '', full_name: row.accept.name, relationship: '', relationship_note: '', guardian_name: row.accept.guardianName },
    row,
  );
  const acceptChoice = accepting.target?.accept.choices.find((item) => item.value === accepting.fields.choice) ?? null;
  // A refused accept comes on `request`; a rule on a typed field comes on that field and shows under it.
  const acceptErrors = axiosFieldErrors(acceptRequest.error);
  const waiting = requests.data?.rows ?? [];
  // A request answered or gone meanwhile falls back to the list.
  const picks = requestKey === null ? [] : waiting.filter((row) => row.key === requestKey);
  const single = picks.length > 0;
  const shown = single ? picks : waiting;
  const selectable = !single && waiting.length > 1;
  const loadingRequests = requests.isLoading || (meta === null && !feedFailed && !requests.data);
  // Only rows still waiting count as ticked: one answered elsewhere drops out by itself.
  const ticked = waiting.filter((row) => selected.includes(row.id)).map((row) => row.id);
  const tick = (id: string, on: boolean): void => setSelected(on ? [...ticked, id] : ticked.filter((other) => other !== id));

  const capacityFor: 'booking' | 'edit' | 'move' | null = booking.open && booking.errors.confirm_capacity
    ? 'booking'
    : editBooking.open && editBooking.errors.confirm_capacity
      ? 'edit'
      : move.fieldErrors.confirm_capacity && move.variables ? 'move' : null;

  const confirmOverCapacity = (): void => {
    if (capacityFor === 'booking') {
      confirmCapacity.current = true;
      booking.submit();
    } else if (capacityFor === 'edit') {
      confirmCapacity.current = true;
      editBooking.submit();
    } else if (capacityFor === 'move' && move.variables) {
      move.mutate({ ...move.variables, confirm_capacity: true }, { onSuccess: refetch });
    }
  };

  const onMove = (info: EventDropInfo | EventResizeDoneInfo, duration: number | null): void => {
    const id = String(info.event.extendedProps.appointment_id ?? '');
    const start = info.event.start;
    if (id === '' || start === null) {
      info.revert();
      return;
    }
    const parts = wall(start);
    move.mutate({ id, date: parts.date, time: parts.time, duration, confirm_capacity: false }, {
      onSuccess: refetch,
      onError: () => info.revert(),
    });
  };

  /** `slot` is a time picked on the week/day grid: a clicked start, or a dragged start and length. */
  const openBooking = (date: string, slot: SlotBooking | null = null): void => {
    // Clicking an empty slot books too, so the guard sits here and not only on the buttons.
    if (readOnly) return;
    confirmCapacity.current = false;
    booking.openWith({ ...blankBooking(date, meta?.default_location_id ?? ''), ...slot });
  };

  useEffect(() => {
    if (bookedFromUrl.current || meta === null || bookParam === null || bookParam === '') {
      return;
    }
    bookedFromUrl.current = true;
    confirmCapacity.current = false;
    booking.openWith(blankBooking(bookParam, meta.default_location_id ?? ''));
  }, [meta, bookParam, booking]);

  /** The day the calendar is anchored on (the one its title is built from), as a wall date. */
  const anchorDate = (): string => wall(calendarRef.current?.getApi().getDate() ?? new Date()).date;

  const changeView = (next: CalendarView): void => {
    setView(next);
    calendarRef.current?.getApi().changeView(VIEWS[next]);
    rememberView.mutate(next);
  };

  const openItem = (item: AgendaItem): void => {
    if (item.status === 'pending') {
      openRequests(item.requestKey);
    } else if (item.detail) {
      setDetail(item.detail);
    }
  };

  // The agendas list the events the calendar already loaded for the visible range, so the filters apply and nothing is fetched twice.
  const agendaItems = useMemo(() => toAgendaItems(meta?.events ?? [], meta?.labels), [meta]);
  const today = meta?.now.slice(0, 10) ?? '';
  const weekSwitch = view === 'week' && belowLg;
  const agendaWeek = weekSwitch && weekLayout === 'agenda' && period?.view === 'week';
  const countMonth = view === 'month' && phone && period?.view === 'month';
  const monthSelection = period?.view === 'month' ? effectiveDay(chosenDay, monthDays(period.start), today) : '';
  const calendarHidden = (weekSwitch && weekLayout === 'agenda') || (view === 'month' && phone);

  // The calendar keeps its size while hidden; re-apply height when it comes back (FC7 has no updateSize).
  useEffect(() => {
    if (!calendarHidden) {
      const api = calendarRef.current?.getApi();
      if (api !== undefined) {
        api.setOption('height', api.getOption('height'));
      }
    }
  }, [calendarHidden]);

  /**
   * The fields of the new-appointment and the edit forms. `notesOnly` (a cancelled appointment) leaves only the
   * notes open: the server keeps the rest as it is.
   */
  const bookingFormBody = (state: typeof booking | typeof editBooking, prefix: 'new' | 'edit', notesOnly: boolean): ReactNode => (
    <Fieldset disabled={state.pending}>
      <AppointmentBookingFields
        idPrefix={prefix}
        fields={toBookingFields('new', state.fields)}
        onChange={(patch) => state.set(fromBookingPatch('new', patch) as Partial<CalendarBookingFields>)}
        errors={toBookingErrors('new', state.errors)}
        notesOnly={notesOnly}
        options={{
          durations: durationsWith(meta?.durations ?? {}, state.fields.newDuration),
          types: meta?.types ?? {},
          locations: meta?.locations ?? [],
          requiresClinicLocation: meta?.requires_clinic_location ?? false,
        }}
        notesPlaceholder={t('physio.appointments_page.notes_placeholder')}
        leading={(
          <Field id={`${prefix}-patient`} label={t('physio.appointments_page.patient')} required error={state.errors.newPatient ?? state.errors.selectedPatientId}>
            <BookingPatientPicker
              id={`${prefix}-patient`}
              patientId={state.fields.selectedPatientId}
              name={state.fields.newPatient}
              disabled={notesOnly}
              onChange={(fields) => state.set(fields)}
            />
          </Field>
        )}
      />
    </Fieldset>
  );
  const moreCount = (filter.status !== 'all' ? 1 : 0) + (filter.location !== 'all' ? 1 : 0) + (filter.source !== 'all' ? 1 : 0);
  const clearAll = (): void => {
    setPicked('');
    setTerm('');
    setFilter({ status: 'all', location: 'all', source: 'all', patient: '', guest: '' });
  };

  /*
   * The page keeps its form, search and reason fields in state, so it re-renders on every keystroke. The calendar is
   * built once per change of its own inputs: its handlers reach the current openBooking/onMove through a ref, so they
   * keep one identity and FullCalendar is not handed new options (and a new `now`) while someone types.
   */
  const latest = useRef({ openBooking, onMove });
  useLayoutEffect(() => {
    latest.current = { openBooking, onMove };
  });
  const onlineLabel = t('physio.appointments_page.online_booked');
  const initialDate = params.get('date') ?? undefined;
  const calendar = useMemo(() => (
    <Calendar
      ref={calendarRef}
      fill={!belowLg}
      editable={!readOnly}
      eventStartEditable={!readOnly}
      eventDurationEditable={!readOnly}
      onlineLabel={onlineLabel}
      initialView={VIEWS[view]}
      initialDate={initialDate}
      now={meta?.now}
      datesSet={(arg) => {
        const next = {
          view: (arg.view.type === 'dayGridMonth' ? 'month' : arg.view.type === 'timeGridWeek' ? 'week' : 'day') as CalendarView,
          start: arg.view.currentStart,
          end: new Date(arg.view.currentEnd.getTime() - 86_400_000),
        };
        queueMicrotask(() => setPeriod(next));
      }}
      loading={(busy) => queueMicrotask(() => setLoadingRange(busy))}
      events={loadEvents}
      eventClick={(info: EventClickInfo) => {
        if (info.event.extendedProps.pending_request) {
          openRequests((info.event.extendedProps.request_key as string | undefined) ?? null);
          return;
        }
        const payload = info.event.extendedProps.detail as CalendarAppointmentDetail | undefined;
        if (payload) setDetail(payload);
      }}
      dateClick={(info: DateClickInfo) => latest.current.openBooking(wall(info.date).date, info.allDay ? null : slotBooking(info.date))}
      // Drag across empty time (week/day) to book that span. A plain click also makes a one-slot selection: dateClick books that.
      selectable={!readOnly}
      selectAllow={isSameDayRange}
      select={(info: DateSelectInfo) => {
        info.view.calendar.unselect();
        if (info.end.getTime() - info.start.getTime() > SLOT_MINUTES * 60_000) {
          latest.current.openBooking(wall(info.start).date, slotBooking(info.start, info.end));
        }
      }}
      eventDrop={(info) => latest.current.onMove(info, null)}
      eventResize={(info) => {
        const start = info.event.start;
        const end = info.event.end;
        const duration = start && end ? Math.max(1, Math.round((end.getTime() - start.getTime()) / 60000)) : null;
        latest.current.onMove(info, duration);
      }}
    />
  ), [belowLg, readOnly, onlineLabel, view, initialDate, meta?.now, loadEvents, openRequests]);

  return (
    <Page fill>
      <AppointmentsHeader stats={meta?.stats ?? null} />


      <CalendarFrame
        fill
        toolbar={(
          <AppointmentsToolbar
            requests={meta?.booking_enabled === true ? { waiting: requests.data?.rows.length ?? 0, onOpen: () => openRequests(null) } : undefined}
            onAdd={() => openBooking(anchorDate())}
            onExport={() => exportPdf.mutate()}
            exporting={exportPdf.isPending}
            search={{
              term,
              onTerm: setTerm,
              hits: search.data ?? [],
              loading: search.isFetching,
              picked,
              onPick: (hit) => {
                setPicked(hit.name);
                setTerm('');
                setFilter({ ...filter, patient: hit.kind === 'patient' ? hit.id : '', guest: hit.kind === 'guest' ? hit.name : '' });
              },
              onClear: () => {
                setPicked('');
                setTerm('');
                setFilter({ ...filter, patient: '', guest: '' });
              },
            }}
            filters={(
              <FilterBar
                more={(
                  <Stack gap="3">
                    <FilterSelect
                      label={t('physio.appointments_page.filter_by_status')}
                      value={filter.status}
                      onChange={(status) => setFilter({ ...filter, status })}
                      options={[
                        { value: 'all', label: t('physio.appointments_page.all_statuses') },
                        { value: 'scheduled', label: t('physio.appointments_page.scheduled') },
                        { value: 'completed', label: t('physio.appointments_page.completed') },
                        { value: 'cancelled', label: t('physio.appointments_page.cancelled') },
                        { value: 'missed', label: t('physio.appointments_page.missed') },
                      ]}
                    />
                    <FilterSelect
                      label={t('physio.appointments_page.filter_by_location')}
                      value={filter.location}
                      onChange={(location) => setFilter({ ...filter, location })}
                      options={[
                        { value: 'all', label: t('physio.appointments_page.all_locations') },
                        { value: 'clinic', label: t('physio.appointments_page.clinic') },
                        { value: 'private', label: t('physio.appointments_page.private') },
                      ]}
                    />
                    {meta?.booking_enabled ? (
                      <FilterSelect
                        label={t('physio.appointments_page.source')}
                        value={filter.source}
                        onChange={(source) => setFilter({ ...filter, source })}
                        options={[
                          { value: 'all', label: t('physio.appointments_page.all_sources') },
                          { value: 'online', label: t('physio.appointments_page.online_booked') },
                        ]}
                      />
                    ) : null}
                  </Stack>
                )}
                moreCount={moreCount}
                moreIconOnly
                moreLook="calendar"
                active={moreCount > 0 || picked !== ''}
                onClear={clearAll}
              />
            )}
            legend={(
              <Stack gap="3">
                <LegendGroup
                  title={t('physio.appointments_page.status')}
                  items={['scheduled', 'completed', 'missed', 'cancelled'].map((key) => ({
                    key,
                    label: <><span aria-hidden="true" className={`appt-legend-dot appt-legend-dot--${key}`} />{t(`physio.appointments_page.${key}`)}</>,
                  }))}
                />
                <LegendGroup
                  title={t('physio.patients_appointments_chain_page.type')}
                  items={Object.entries(meta?.types ?? {}).map(([key, label]) => ({
                    key,
                    label: <><span aria-hidden="true" className="size-2.5 rounded-full" style={{ backgroundColor: APPOINTMENT_TYPE_COLORS[key] ?? '#64748b' }} />{label}</>,
                  }))}
                />
                <LegendGroup
                  title={t('physio.appointments_page.location')}
                  items={[
                    { key: 'clinic', label: <><Icon icon={Building2Icon} />{t('physio.appointments_page.clinic')}</> },
                    { key: 'private', label: <><Icon icon={HouseIcon} />{t('physio.appointments_page.private')}</> },
                  ]}
                />
                {meta?.booking_enabled ? (
                  <LegendGroup
                    title={t('physio.appointments_page.source')}
                    items={[{ key: 'online', label: <><span className="text-brand"><Icon icon={GlobeIcon} /></span>{t('physio.appointments_page.online')}</> }]}
                  />
                ) : null}
              </Stack>
            )}
            onPrevious={() => calendarRef.current?.getApi().prev()}
            onNext={() => calendarRef.current?.getApi().next()}
            onToday={() => calendarRef.current?.getApi().today()}
            period={period === null ? { label: '', full: '' } : periodLabel(period)}
            busy={loadingRange}
            view={view}
            onView={changeView}
          />
        )}
      >
        {feedFailed ? <ErrorState size="compact" onRetry={refetch} /> : null}

        {weekSwitch ? <WeekLayoutSwitch layout={weekLayout} onChange={setWeekLayout} /> : null}
        {agendaWeek && period ? (
          <WeekAgenda days={weekDays(period.start)} items={agendaItems} today={today} onOpen={openItem} onlineLabel={t('physio.appointments_page.online_booked')} />
        ) : null}
        {countMonth && period ? (
          <MonthAgenda
            days={monthDays(period.start)}
            items={agendaItems}
            selectedDay={monthSelection}
            today={today}
            onSelect={setChosenDay}
            onOpen={openItem}
            onAdd={() => openBooking(monthSelection)}
            onlineLabel={t('physio.appointments_page.online_booked')}
          />
        ) : null}

        <CalendarFrameGrid id="appointments-calendar" hidden={calendarHidden} fill frameRef={frameRef}>
          {calendar}
        </CalendarFrameGrid>
      </CalendarFrame>

      <FormModal
        title={t('physio.appointments_page.new_appointment')}
        subtitle={t('physio.appointments_page.schedule_a_session')}
        dialogId="appointment-booking"
        size="md"
        submitLabel={t('physio.appointments_page.save_appointment')}
        cancelLabel={t('physio.appointments_page.cancel')}
        busyLabel={t('physio.appointments_page.saving')}
        {...booking.modal}
      >
        {bookingFormBody(booking, 'new', false)}
      </FormModal>

      <FormModal
        title={t('physio.appointments_page.edit_appointment')}
        subtitle={editNotesOnly ? t('physio.appointments_page.cancelled_notes_only') : t('physio.appointments_page.change_this_visit')}
        dialogId="appointment-edit"
        size="md"
        submitLabel={t('physio.appointments_page.save_appointment')}
        cancelLabel={t('physio.appointments_page.cancel')}
        busyLabel={t('physio.appointments_page.saving')}
        {...editBooking.modal}
      >
        {bookingFormBody(editBooking, 'edit', editNotesOnly)}
      </FormModal>

      <AppointmentDetailModal
        variant="calendar"
        detail={detail ? fromCalendarDetail(detail) : null}
        onClose={() => setDetail(null)}
        onEdit={readOnly ? undefined : () => detail && openEdit(detail)}
        onDelete={() => setPendingDelete(detail)}
        deleting={remove.isPending}
        onStatusChanged={refetch}
      />

      {sheetOpen ? (
        <Drawer
          title={<span className="flex items-center gap-2"><Icon icon={InboxIcon} size="md" />{t('physio.appointments_page.booking_requests')}</span>}
          open={sheetOpen}
          onClose={() => setSheetOpen(false)}
          contentClassName="bg-muted [&_[data-slot=sheet-header]]:bg-card"
        >
          <Stack gap="6">
            {feedFailed && meta === null && !requests.data ? (
              <ErrorState size="compact" onRetry={refetch} />
            ) : requests.isError && requests.data === undefined ? (
              <ErrorState size="compact" onRetry={() => void requests.refetch()} retrying={requests.isFetching} />
            ) : loadingRequests ? (
              <PageSkeleton variant="detail" />
            ) : waiting.length === 0 ? (
              <EmptyState size="compact" title={t('physio.appointments_page.no_requests_waiting')} description={t('physio.appointments_page.new_online_booking_requests_show_up_here')} icon={InboxIcon} />
            ) : (
              <section className="flex flex-col gap-3" aria-label={t('physio.appointments_page.pending_requests')}>
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <Cluster>
                    <Text as="h3" weight="semibold">{t('physio.appointments_page.pending_requests')}</Text>
                    <Badge tone="warning">{waiting.length}</Badge>
                  </Cluster>
                  {single && waiting.length > 1 ? (
                    <Button touch variant="secondary" size="sm" onClick={() => setRequestKey(null)}>{t('physio.appointments_page.all_requests')}</Button>
                  ) : null}
                  {selectable ? (
                    <Cluster>
                      <Checkbox id="requests-all" label={t('physio.appointments_page.select_all')} checked={ticked.length === waiting.length} onCheckedChange={(on) => setSelected(on ? waiting.map((row) => row.id) : [])} />
                      {ticked.length > 0 ? (
                        <Button writes touch variant="danger-outline" size="sm" onClick={() => setRejecting(ticked)}>
                          {t('physio.appointments_page.reject_selected', { count: ticked.length })}
                        </Button>
                      ) : null}
                    </Cluster>
                  ) : null}
                </div>
                <BoxList label={t('physio.appointments_page.booking_requests')}>
                  {shown.map((row) => (
                    <BookingRequestCard
                      key={row.id}
                      row={row}
                      selected={selectable && ticked.includes(row.id)}
                      onSelect={selectable ? (on) => tick(row.id, on) : undefined}
                      acceptingId={acceptRequest.isPending ? acceptRequest.variables.id : undefined}
                      withdrawing={withdrawProposal.isPending || sendProposalNow.isPending}
                      resetting={resetStrikes.isPending}
                      onAccept={() => (row.needsChoice
                        ? openAccept(row)
                        : acceptRequest.mutate({ id: row.id, choice: '', full_name: row.accept.name }, { onSuccess: refetch }))}
                      onOptions={() => openAccept(row)}
                      onEdit={() => setEditing(row)}
                      onPropose={() => setProposing(row)}
                      onWithdraw={() => withdrawProposal.mutate(row.id, { onSuccess: refetch })}
                      onSendNow={() => sendProposalNow.mutate(row.id, { onSuccess: refetch })}
                      onReject={() => setRejecting([row.id])}
                      onReset={() => resetStrikes.mutate(row.id)}
                    />
                  ))}
                </BoxList>
              </section>
            )}
            {single ? null : <RecentlyBooked title={t('physio.appointments_page.recently_booked')} rows={requests.data?.recent ?? []} />}
          </Stack>
        </Drawer>
      ) : null}

      <EditRequestDetailsDrawer
        row={editing}
        onClose={() => setEditing(null)}
        onSaved={refetch}
        onPropose={(row) => {
          setEditing(null);
          setProposing(row);
        }}
      />

      <ProposeTimeModal row={proposing} onClose={() => setProposing(null)} onProposed={refetch} />

      <FormModal
        title={t('physio.appointments_page.accept_request')}
        subtitle={accepting.target?.accept.lead}
        dialogId="brs-accept"
        submitLabel={t('physio.appointments_page.accept')}
        busyLabel={t('physio.appointments_page.accepting')}
        {...accepting.modal}
      >
        <Cluster>
          {(accepting.target?.accept.choices ?? []).map((item) => (
            <Button
              variant={accepting.fields.choice === item.value ? 'primary' : 'secondary'}
              key={item.value}
              type="button"
              aria-pressed={accepting.fields.choice === item.value}
              onClick={() => accepting.set({ choice: item.value })}
            >{item.label}</Button>
          ))}
        </Cluster>
        {acceptChoice ? <Text>{acceptChoice.hint}</Text> : null}
        {acceptChoice?.needsName ? (
          <Field id="accept-name" label={t('physio.appointments_page.patient_name')} required error={acceptErrors.full_name}>
            <Input id="accept-name" value={accepting.fields.full_name} maxLength={150} onChange={(event) => accepting.set({ full_name: event.target.value })} />
          </Field>
        ) : null}
        {acceptChoice?.needsGuardianName ? (
          <Field id="accept-guardian" label={t('physio.appointments_page.guardian_name')} required error={acceptErrors.guardian_name}>
            <Input id="accept-guardian" value={accepting.fields.guardian_name} maxLength={150} onChange={(event) => accepting.set({ guardian_name: event.target.value })} />
          </Field>
        ) : null}
        {acceptChoice?.needsRelationship ? (
          <>
            <Field id="accept-relationship" label={t('physio.appointments_page.relationship')} required error={acceptErrors.relationship}>
              <Select id="accept-relationship" value={accepting.fields.relationship} onChange={(event) => accepting.set({ relationship: event.target.value })}>
                <option value="">{t('physio.appointments_page.relationship_pick')}</option>
                {(accepting.target?.accept.relationships ?? []).map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
              </Select>
            </Field>
            <Field id="accept-note" label={t('physio.appointments_page.relationship_note')} error={acceptErrors.relationship_note}>
              <Input id="accept-note" value={accepting.fields.relationship_note} maxLength={100} onChange={(event) => accepting.set({ relationship_note: event.target.value })} />
            </Field>
          </>
        ) : null}
        {acceptErrors.request ? <Text role="alert" tone="danger" weight="semibold">{acceptErrors.request}</Text> : null}
      </FormModal>

      <ConfirmModal writes
        title={t('physio.appointments_page.reject_request')}
        subtitle={(requests.data?.rows ?? []).some((row) => row.messagesPatient)
          ? t('physio.appointments_page.the_patient_is_sent_the_reason_on_whatsapp')
          : t('physio.appointments_page.the_patient_is_not_notified_from_this_step')}
        dialogId="brs-reject"
        open={rejecting.length > 0}
        locked={reject.isPending}
        onClose={() => setRejecting([])}
        onConfirm={() => reject.mutate({ ids: rejecting, reason, text: reasonText }, {
          onSuccess: () => {
            setRejecting([]);
            setSelected([]);
            setReasonText('');
            refetch();
          },
        })}
        confirmLabel={t('physio.appointments_page.reject')}
        busy={reject.isPending}
        busyLabel={t('physio.appointments_page.rejecting')}
        confirmDisabled={reject.isPending}
        variant="danger"
      >
        <Field id="reject-reason" label={t('physio.appointments_page.reason')}>
          <Select id="reject-reason" value={reason} onChange={(event) => setReason(event.target.value)}>
            {(requests.data?.reasons ?? [{ value: 'time_unavailable', label: t('physio.appointments_page.time_no_longer_available') }]).map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
          </Select>
        </Field>
        {reason === 'other' ? <Textarea aria-label={t('physio.appointments_page.other_reason')} placeholder={t('physio.appointments_page.other_reason_placeholder')} maxLength={200} value={reasonText} onChange={(event) => setReasonText(event.target.value)} /> : null}
      </ConfirmModal>

      <ConfirmModal writes
        title={t('physio.appointments_page.save_this_time')}
        subtitle={t('physio.appointments_page.this_time_is_over_the_clinic_booking_capacity')}
        dialogId="appointment-capacity"
        open={capacityFor !== null}
        locked={createAppointment.isPending || updateAppointment.isPending || move.isPending}
        busy={createAppointment.isPending || updateAppointment.isPending || move.isPending}
        onClose={() => (capacityFor === 'booking' ? createAppointment.reset() : capacityFor === 'edit' ? updateAppointment.reset() : move.reset())}
        onConfirm={confirmOverCapacity}
      />

      <ConfirmModal writes
        title={t('physio.appointments_page.delete_appointment')}
        subtitle={t('physio.appointments_page.this_action_cannot_be_undone')}
        dialogId="appointment-delete"
        open={pendingDelete !== null}
        locked={remove.isPending}
        onClose={() => setPendingDelete(null)}
        onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id, {
          onSuccess: () => {
            setPendingDelete(null);
            setDetail(null);
            refetch();
          },
        })}
        confirmLabel={t('physio.appointments_page.delete')}
        busy={remove.isPending}
        busyLabel={t('physio.appointments_page.deleting')}
        confirmDisabled={remove.isPending || pendingDelete === null}
        variant="danger"
      >
        <p>{t('physio.appointments_page.delete_the_appointment_for')}<strong>{pendingDelete?.patientName || t('physio.appointments_page.this_patient')}</strong>?</p>
      </ConfirmModal>
    </Page>
  );
}
