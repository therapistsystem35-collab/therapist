import { ErrorState } from '@/components/common/ErrorState';
import { Textarea } from '@/components/common/Textarea';
import { FilterBar } from '@/components/common/FilterBar';
import { FilterSelect } from '@/components/common/FilterSelect';
import { SummaryStrip } from '@/components/common/SummaryStrip';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Field } from '@/components/common/Field';
import { Fieldset } from '@/components/common/Fieldset';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { useSearchParams } from 'react-router-dom';
import type { EventClickArg, EventDropArg, EventSourceFuncArg, EventInput } from '@fullcalendar/core';
import type { DateClickArg, EventResizeDoneArg } from '@fullcalendar/interaction';
import { Building2Icon, HouseIcon, Icon, InboxIcon, InfoIcon, PlusIcon } from '@/components/common/icons';
import { Calendar } from '@/components/common/canvas/calendar/Calendar';
import { CalendarFrame } from '@/components/common/canvas/calendar/CalendarFrame';
import { Badge } from '@/components/common/Badge';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Alert } from '@/components/common/Alert';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Drawer } from '@/components/common/Drawer';
import { EmptyState } from '@/components/common/EmptyState';
import { Cluster, Grid, Stack } from '@/components/common/layout/layout';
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
  useResetRequestStrikes,
  useSetAppointmentStatus,
  type AppointmentStatusChoice,
  type BookingRequestRow,
  type CalendarAppointmentDetail,
  type CalendarBookingFields,
  type CalendarFeed,
  type CalendarFilters,
  type CalendarView,
} from '@/lib/api/physio/appointments';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { LegendGroup } from '@/components/common/LegendGroup';
import { Popover } from '@/components/common/Popover';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { DatePicker } from '@/components/common/DatePicker';
import { Combobox, ComboboxOption } from '@/components/common/Combobox';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

const STATUS_ACTIONS: { status: AppointmentStatusChoice; label: string }[] = [
  { status: 'completed', label: 'complete' },
  { status: 'missed', label: 'missed' },
  { status: 'cancelled', label: 'cancel' },
  { status: 'scheduled', label: 'scheduled' },
];

const VIEWS = { day: 'timeGridDay', week: 'timeGridWeek', month: 'dayGridMonth' } as const;

function wall(date: Date): { date: string; time: string } {
  const month = String(date.getUTCMonth() + 1).padStart(2, '0');
  const day = String(date.getUTCDate()).padStart(2, '0');
  const hour = String(date.getUTCHours()).padStart(2, '0');
  const minute = String(date.getUTCMinutes()).padStart(2, '0');
  return { date: `${date.getUTCFullYear()}-${month}-${day}`, time: `${hour}:${minute}` };
}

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
  const calendarRef = useRef<import('@fullcalendar/react').default>(null);
  const filters = useRef<CalendarFilters>({ status: 'all', location: 'all', source: 'all', patient: '', guest: '' });
  const confirmCapacity = useRef(false);
  const [filter, setFilter] = useState<CalendarFilters>(filters.current);
  const [view, setView] = useState<CalendarView>('day');
  const [title, setTitle] = useState('');
  const [meta, setMeta] = useState<CalendarFeed | null>(null);
  const [feedFailed, setFeedFailed] = useState(false);
  const [loadingRange, setLoadingRange] = useState(false);
  const [term, setTerm] = useState('');
  const [picked, setPicked] = useState('');
  const [detail, setDetail] = useState<CalendarAppointmentDetail | null>(null);
  const [pendingDelete, setPendingDelete] = useState<CalendarAppointmentDetail | null>(null);
  const [sheetOpen, setSheetOpen] = useState(params.get('booking_requests') === '1');
  const [rejecting, setRejecting] = useState<string[]>([]);
  const [reason, setReason] = useState('time_unavailable');
  const [reasonText, setReasonText] = useState('');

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
  const loadEvents = useCallback((info: EventSourceFuncArg, success: (events: EventInput[]) => void, failure: (error: Error) => void): void => {
    fetchCalendarFeed({ start: info.startStr, end: info.endStr }, filters.current).then((feed) => {
      setMeta(feed);
      setFeedFailed(false);
      success(feed.events);
    }).catch((reason: unknown) => {
      setFeedFailed(true);
      failure(reason instanceof Error ? reason : new Error(String(reason)));
    });
  }, []);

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
  const remove = useDeleteCalendarAppointment();
  const setStatus = useSetAppointmentStatus();
  const resetStrikes = useResetRequestStrikes();
  const acceptRequest = useAcceptBookingRequest();
  const reject = useRejectBookingRequests();
  const rememberView = useRememberCalendarView();

  const booking = useFormModal(createAppointment, {
    empty: () => blankBooking('', ''),
    variables: (fields) => ({ ...fields, confirm_capacity: confirmCapacity.current }),
    onSaved: refetch,
  });
  const accepting = useFormModal(acceptRequest, {
    empty: () => ({ choice: '' }),
    variables: (fields, row: BookingRequestRow | null) => ({ id: row?.id ?? '', choice: fields.choice, full_name: row?.accept.name ?? '' }),
    onSaved: refetch,
  });

  const capacityFor: 'booking' | 'move' | null = booking.open && booking.errors.confirm_capacity
    ? 'booking'
    : move.fieldErrors.confirm_capacity && move.variables ? 'move' : null;

  const confirmOverCapacity = (): void => {
    if (capacityFor === 'booking') {
      confirmCapacity.current = true;
      booking.submit();
    } else if (capacityFor === 'move' && move.variables) {
      move.mutate({ ...move.variables, confirm_capacity: true }, { onSuccess: refetch });
    }
  };

  const onMove = (info: EventDropArg | EventResizeDoneArg, duration: number | null): void => {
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

  const openBooking = (date: string): void => {
    confirmCapacity.current = false;
    booking.openWith(blankBooking(date, meta?.default_location_id ?? ''));
  };

  const changeView = (next: CalendarView): void => {
    setView(next);
    calendarRef.current?.getApi().changeView(VIEWS[next]);
    rememberView.mutate(next);
  };

  const form = booking.fields;
  const errors = booking.errors;
  const moreCount = (filter.status !== 'all' ? 1 : 0) + (filter.location !== 'all' ? 1 : 0) + (filter.source !== 'all' ? 1 : 0);
  const clearAll = (): void => {
    setPicked('');
    setTerm('');
    setFilter({ status: 'all', location: 'all', source: 'all', patient: '', guest: '' });
  };
  const openNewAppointment = (): void => {
    const today = new Date();
    const month = String(today.getMonth() + 1).padStart(2, '0');
    const day = String(today.getDate()).padStart(2, '0');
    openBooking(`${today.getFullYear()}-${month}-${day}`);
  };

  return (
    <Page>
      <PageHeader
        title={t('physio.appointments_page.appointments')}
        subtitle={t('physio.appointments_page.calendar_and_booking_requests')}
        actions={(
          <>
            {meta?.booking_enabled ? (
              <Button variant="secondary" type="button" icon={<Icon icon={InboxIcon} />} onClick={() => setSheetOpen(true)}>
                {t('physio.appointments_page.booking_requests')}
                {(requests.data?.rows.length ?? 0) > 0 ? <Badge tone="warning">{requests.data?.rows.length}</Badge> : null}
              </Button>
            ) : null}
            <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={openNewAppointment}>{t('physio.appointments_page.new_appointment')}</Button>
          </>
        )}
      />

      <SummaryStrip
        label={t('physio.appointments_page.appointment_summary')}
        loading={meta === null && !feedFailed}
        items={[
          { label: t('physio.appointments_page.today'), value: meta?.stats.today ?? '—' },
          { label: `${t('physio.appointments_page.remaining')} ${t('physio.appointments_page.this_week')}`, value: meta?.stats.remaining_week ?? '—' },
          { label: `${t('physio.appointments_page.missed')} ${t('physio.appointments_page.this_week')}`, value: meta?.stats.missed_week ?? '—' },
        ]}
      />

      <CalendarFrame
        title={title}
        navigationLabel={t('physio.appointments_page.calendar_navigation')}
        todayLabel={t('physio.appointments_page.today')}
        previousLabel={t('physio.appointments_page.previous')}
        nextLabel={t('physio.appointments_page.next')}
        onToday={() => calendarRef.current?.getApi().today()}
        onPrevious={() => calendarRef.current?.getApi().prev()}
        onNext={() => calendarRef.current?.getApi().next()}
        busy={loadingRange}
        views={(
          <SegmentedControl
            label={t('physio.appointments_page.calendar_view')}
            value={view}
            onChange={(next) => changeView(next as CalendarView)}
            options={[
              { value: 'month', label: t('physio.appointments_page.month') },
              { value: 'week', label: t('physio.appointments_page.week') },
              { value: 'day', label: t('physio.appointments_page.day') },
            ]}
          />
        )}
        tools={(
          <FilterBar
            filters={(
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
            )}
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
            active={moreCount > 0 || picked !== ''}
            onClear={clearAll}
            actions={(
              <>
                <Popover
                  id="appointments-legend-panel"
                  align="end"
                  width="sm"
                  label={t('physio.appointments_page.view_legends')}
                  trigger={(
                    <Button variant="ghost" type="button" iconOnly icon={<Icon icon={InfoIcon} />} title={t('physio.appointments_page.view_legends')}>
                      {t('physio.appointments_page.view_legends')}
                    </Button>
                  )}
                >
                  <Stack gap="3">
                    <LegendGroup
                      title={t('physio.appointments_page.status')}
                      items={['scheduled', 'completed', 'cancelled', 'missed'].map((key) => ({ key, label: t(`physio.appointments_page.${key}`) }))}
                    />
                    <LegendGroup
                      title={t('physio.appointments_page.location')}
                      items={[
                        { key: 'clinic', label: <><Icon icon={Building2Icon} />{t('physio.appointments_page.clinic')}</> },
                        { key: 'private', label: <><Icon icon={HouseIcon} />{t('physio.appointments_page.private')}</> },
                      ]}
                    />
                  </Stack>
                </Popover>
              </>
            )}
          />
        )}
      >
        {feedFailed ? <ErrorState size="compact" onRetry={refetch} /> : null}

        <div id="appointments-calendar">
          <Calendar
            ref={calendarRef}
            onlineLabel={t('physio.appointments_page.online_booked')}
            initialView={VIEWS[view]}
            initialDate={params.get('date') ?? undefined}
            now={meta?.now}
            datesSet={(arg) => setTitle(arg.view.title)}
            loading={setLoadingRange}
            events={loadEvents}
            eventClick={(info: EventClickArg) => {
              if (info.event.extendedProps.pending_request) {
                setSheetOpen(true);
                return;
              }
              const payload = info.event.extendedProps.detail as CalendarAppointmentDetail | undefined;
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
      </CalendarFrame>

      <FormModal
        title={t('physio.appointments_page.new_appointment')}
        subtitle={t('physio.appointments_page.schedule_a_session')}
        dialogId="appointment-booking"
        submitLabel={t('physio.appointments_page.save_appointment')}
        cancelLabel={t('physio.appointments_page.cancel')}
        busyLabel={t('physio.appointments_page.saving')}
        {...booking.modal}
      >
        <Fieldset disabled={booking.pending}>
          <Stack gap="4">
            <Field id="new-patient" label={t('physio.appointments_page.patient')} required error={errors.newPatient ?? errors.selectedPatientId}>
              <Input id="new-patient" value={form.newPatient} placeholder={t('physio.appointments_page.walk_in_name_or_pick_a_patient_below')} onChange={(event) => booking.set({ newPatient: event.target.value, selectedPatientId: '' })} />
            </Field>
            <Grid>
              <Field id="new-date" label={t('physio.appointments_page.date')} required error={errors.newDate}>
                <DatePicker id="new-date" required value={form.newDate} onChange={(value) => booking.set({ newDate: value })} />
              </Field>
              <Field id="new-time" label={t('physio.appointments_page.time')} required error={errors.newTimeHour ?? errors.newTimeMinute ?? errors.newTimePeriod ?? errors.newTime}>
                <Cluster>
                  <Input aria-label={t('physio.appointments_page.hour')} placeholder={t('physio.appointments_page.hour_placeholder')} value={form.newTimeHour} onChange={(event) => booking.set({ newTimeHour: event.target.value })} />
                  <span aria-hidden="true">:</span>
                  <Input aria-label={t('physio.appointments_page.minute')} placeholder={t('physio.appointments_page.minute_placeholder')} value={form.newTimeMinute} onChange={(event) => booking.set({ newTimeMinute: event.target.value })} />
                  <SegmentedControl
                    label={t('physio.appointments_page.am_or_pm')}
                    value={form.newTimePeriod}
                    onChange={(period) => booking.set({ newTimePeriod: period as 'AM' | 'PM' })}
                    options={(['AM', 'PM'] as const).map((period) => ({ value: period, label: period }))}
                  />
                </Cluster>
              </Field>
              <Field id="new-dur" label={t('physio.appointments_page.duration')} error={errors.newDuration}>
                <Select id="new-dur" value={form.newDuration} onChange={(event) => booking.set({ newDuration: event.target.value })}>
                  {Object.entries(meta?.durations ?? {}).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </Select>
              </Field>
              <Field id="new-location" label={t('physio.appointments_page.location')} error={errors.newLocationType ?? errors.newTherapistLocationId}>
                <SegmentedControl
                  label={t('physio.appointments_page.location')}
                  value={form.newLocationType}
                  onChange={(next) => booking.set(next === 'private' ? { newLocationType: 'private', newTherapistLocationId: '' } : { newLocationType: 'clinic' })}
                  options={[
                    { value: 'clinic', label: t('physio.appointments_page.clinic') },
                    { value: 'private', label: t('physio.appointments_page.private') },
                  ]}
                />
              </Field>
              <Field id="new-type" label={t('physio.appointments_page.appointment_type')} full error={errors.newType}>
                <SegmentedControl
                  label={t('physio.appointments_page.appointment_type')}
                  value={form.newType}
                  onChange={(value) => booking.set({ newType: value })}
                  options={Object.entries(meta?.types ?? {}).map(([value, label]) => ({ value, label }))}
                />
              </Field>
              <Field id="new-notes" label={t('physio.appointments_page.notes')} full error={errors.newNotes}>
                <Textarea id="new-notes" rows={3} placeholder={t('physio.appointments_page.notes_placeholder')} value={form.newNotes} onChange={(event) => booking.set({ newNotes: event.target.value })} />
              </Field>
            </Grid>
          </Stack>
        </Fieldset>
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
                    onClick={() => setStatus.mutate({ id: detail.id, status: action.status }, {
                      onSuccess: () => {
                        setDetail(null);
                        refetch();
                      },
                    })}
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
                  {row.canAccept ? (
                    <Button
                      variant="primary"
                      type="button"
                      disabled={acceptRequest.isPending}
                      onClick={() => (row.needsChoice
                        ? accepting.openWith({ choice: '' }, row)
                        : acceptRequest.mutate({ id: row.id, choice: '', full_name: row.accept.name }, { onSuccess: refetch }))}
                    >{t('physio.appointments_page.accept')}</Button>
                  ) : null}
                  <Button variant="danger" type="button" onClick={() => setRejecting([row.id])}>{t('physio.appointments_page.reject')}</Button>
                </div>
              </div>
            ))}
          </Stack>
        </Drawer>
      ) : null}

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
      </FormModal>

      <ConfirmModal
        title={t('physio.appointments_page.reject_request')}
        subtitle={t('physio.appointments_page.the_patient_is_not_notified_from_this_step')}
        dialogId="brs-reject"
        open={rejecting.length > 0}
        locked={reject.isPending}
        onClose={() => setRejecting([])}
        onConfirm={() => reject.mutate({ ids: rejecting, reason, text: reasonText }, {
          onSuccess: () => {
            setRejecting([]);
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

      <ConfirmModal
        title={t('physio.appointments_page.save_this_time')}
        subtitle={t('physio.appointments_page.this_time_is_over_the_clinic_booking_capacity')}
        dialogId="appointment-capacity"
        open={capacityFor !== null}
        locked={createAppointment.isPending || move.isPending}
        busy={createAppointment.isPending || move.isPending}
        onClose={() => (capacityFor === 'booking' ? createAppointment.reset() : move.reset())}
        onConfirm={confirmOverCapacity}
      />

      <ConfirmModal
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
