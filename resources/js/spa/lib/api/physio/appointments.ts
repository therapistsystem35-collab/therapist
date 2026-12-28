import type { EventInput } from '@fullcalendar/react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl, physioPatientUrl } from '../url';
import type { Created, Deleted, NamedOption, Option, Saved } from '../types';

/**
 * Physio appointments: the calendar and its booking requests drawer (/api/physio/calendar/*,
 * /api/physio/booking-requests/*; PhysioCalendarController, PhysioAppointmentStatusController) and one
 * patient's visits (/api/physio/patients/{patient}/appointments; PhysioAppointmentsChainController).
 * Resources in app/Http/Resources/Physio/Appointments. Every write refreshes the whole area; a
 * write on one patient's visits also refreshes that patient (`queryKeys.physio.patientRoot`).
 *
 * A clinic time over the booking capacity answers 422 on `confirm_capacity`; repeat the write with
 * `confirm_capacity: true` once the therapist agrees.
 */

/** BookingFormOptionsResource: the pickers of a booking modal. */
export type BookingFormOptions = {
  locations: NamedOption[];
  default_location_id: string;
  requires_clinic_location: boolean;
  durations: Record<string, string>;
  types: Record<string, string>;
};

/** The detail modal of a calendar event (AppointmentDetailPayload, trimmed by CalendarFeedResource). */
export type CalendarAppointmentDetail = {
  id: string;
  patientName: string;
  isGuest: boolean;
  date: string;
  dateLabel: string;
  /** The booking form's time boxes: hour 1-12, minute 00-59, AM or PM. */
  timeHour: string;
  timeMinute: string;
  timePeriod: string;
  timeLabel: string;
  durationMinutes: number;
  timezoneFriendlyName: string | null;
  timezoneMismatchNote: string | null;
  /** AppointmentType value. */
  type: string;
  typeLabel: string;
  typeClass: string;
  locationType: string;
  /** The clinic location's id (as in the booking form's location options); '' for a private visit. */
  therapistLocationId: string;
  locationLabel: string;
  isPrivateLocation: boolean;
  statusLabel: string;
  statusValue: string;
  displayStatusValue: string;
  canRevertToScheduled: boolean;
  /** The start time has passed: Completed and Missed can be chosen. */
  hasStarted: boolean;
  phone: string | null;
  phoneDisplay: string | null;
  notes: string | null;
  remindersEnabled: boolean;
  /** Read-only booking metadata; the calendar feed never includes booking codes or request secrets. */
  isOnlineBooked: boolean;
  onlineBookedAt: string | null;
  onlinePatientType: 'new' | 'returning' | null;
  /** The patient's encrypted id; null for a walk-in. */
  patientKey: string | null;
};

export type CalendarEvent = EventInput & {
  extendedProps?: {
    appointment_id?: string;
    request_id?: string;
    /** Equals the `key` of the request's card; `request_id` is encrypted anew in every answer. */
    request_key?: string;
    pending_request?: boolean;
    /** A proposed time, held until the patient answers. */
    held?: boolean;
    detail?: CalendarAppointmentDetail;
    duration_minutes?: number;
  };
};

export type CalendarFeed = BookingFormOptions & {
  events: CalendarEvent[];
  labels: { onlineBooked: string; requestStatus: string; requestHeld?: string; requestOpen: string };
  now: string;
  stats: { today: number; remaining_week: number; missed_week: number };
  booking_enabled: boolean;
};

export type CalendarFilters = { status: string; location: string; source: string; patient: string; guest: string };

export type CalendarView = 'day' | 'week' | 'month';

export type CalendarSearchHit = { key: string; kind: 'patient' | 'guest'; id: string; name: string; phone: string | null };

export type BookingRequestChoice = { value: string; label: string; hint: string; needsName: boolean; needsRelationship: boolean; needsGuardianName: boolean };

export type BookingRequestRow = {
  id: string;
  /** Equals `request_key` of the calendar entry. */
  key: string;
  name: string;
  typeLabel: string;
  dateLabel: string;
  timeLabel: string;
  durationLabel: string;
  locationName: string;
  phone: string;
  whatsAppUrl: string | null;
  callUrl: string | null;
  ownerPatientName: string | null;
  conflictText: string | null;
  blocked: boolean;
  strikes: number;
  strikesLabel: string;
  canAccept: boolean;
  needsChoice: boolean;
  /** One-click accept works, and the dialog offers another way (add as a dependent). */
  canChoose: boolean;
  /** "Edit time" is offered: a new patient, while proposal messages are left. */
  canPropose: boolean;
  /** Accept is shown disabled with `acceptBlockedText` (the time asked for was taken while a proposal was open). */
  acceptBlockedReason: string | null;
  acceptBlockedText: string | null;
  proposalsSent: number;
  proposalsMax: number;
  proposalLimitReached: boolean;
  proposalLimitText: string | null;
  /** A time was proposed and the patient has not answered yet; `dateLabel`/`timeLabel` stay the time asked for. */
  proposal: {
    timeLabel: string;
    expiresLabel: string;
    sent: boolean;
    whatsAppUrl: string | null;
    /** ISO time the message goes out; null once sent. */
    dispatchAt: string | null;
    sentAt: string | null;
    expiresAt: string | null;
    sentTimeLabel: string | null;
    canSendNow: boolean;
    canCancel: boolean;
  } | null;
  /** Who the patient said the booking is for, when it is not for themself. */
  forText: string | null;
  /**
   * The edit form. `fullName`/`bookingFor` are null for a returning patient, `date`/`time` while a proposed time waits.
   * `guardianName` is null when an account on the number is the guardian.
   */
  editDetails: {
    fullName: string | null;
    bookingFor: string | null;
    options: { value: string; label: string }[];
    date: string | null;
    time: string | null;
    guardianName: string | null;
    guardianNote: string | null;
  };
  limitWarning: string | null;
  blockedText: string | null;
  timeLeft: string;
  expiresSoon: boolean;
  accept: { lead: string; choices: BookingRequestChoice[]; name: string; guardianName: string; relationships: Option[] };
  messagesPatient: boolean;
};

export type RecentBooking = { name: string; returning: boolean; typeLabel: string; dateLabel: string; timeLabel: string; locationName: string };

export type BookingRequestSheet = { rows: BookingRequestRow[]; recent?: RecentBooking[]; reasons: Option[] };

/** The calendar booking modal; the field names are the 422 keys. */
export type CalendarBookingFields = {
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

export type AppointmentStatusChoice = 'completed' | 'missed' | 'cancelled' | 'scheduled';

/** PatientAppointmentsResource: the detail modal of one visit. */
export type PatientAppointmentDetail = {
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
  can_revert_to_scheduled: boolean;
  has_started: boolean;
  is_online: boolean;
  phone: string | null;
  phone_display: string | null;
  notes: string | null;
  reminders_enabled: boolean;
};

export type PatientAppointment = {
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
  detail: PatientAppointmentDetail;
};

/** AppointmentDetailContextResource: what the detail modal loads when it opens. */
export type AppointmentDetailContext = {
  last_session: { date: string; date_label: string } | null;
  day_sessions: { id: string; case_title: string | null }[];
  day_paid: boolean;
  day_paid_total_label: string | null;
};

export type PatientAppointments = BookingFormOptions & {
  patient_id: string;
  name: string;
  file_no: string | null;
  initials: string;
  reminders_enabled: boolean;
  today: string;
  seed: { year: number; month: number };
  /** Visits per `yyyy-MM-dd`. */
  counts: Record<string, number>;
  appointments: PatientAppointment[];
};

/** The patient chain booking modal; the field names are the 422 keys. */
export type PatientBookingFields = {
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

const CALENDAR = '/physio/calendar';
const REQUESTS = '/physio/booking-requests';
const appointmentUrl = (id: string) => apiUrl(`${CALENDAR}/appointments`, id);
const requestUrl = (id: string) => apiUrl(REQUESTS, id);
const patientUrl = (patientId: string) => `${physioPatientUrl(patientId)}/appointments`;
const refreshArea = [queryKeys.physio.appointmentsRoot] as const;

/**
 * One visible range of the calendar. FullCalendar owns the event cache and asks again on every
 * navigation, filter change and `refetchEvents()`, so this is a plain request, not a query.
 */
export async function fetchCalendarFeed(range: { start: string; end: string }, filters: CalendarFilters): Promise<CalendarFeed> {
  return (await api.get<{ data: CalendarFeed }>(CALENDAR, { params: { ...range, ...filters } })).data.data;
}

export function useCalendarPatientSearch(term: string) {
  return useQuery({
    queryKey: queryKeys.physio.calendarPatients(term),
    enabled: term.trim().length >= 2,
    queryFn: async () => (await api.get<{ data: { results: CalendarSearchHit[] } }>(`${CALENDAR}/patients`, { params: { q: term } })).data.data.results,
  });
}

export function useBookingRequests(enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.physio.bookingRequests,
    enabled,
    queryFn: async () => (await api.get<{ data: BookingRequestSheet }>(REQUESTS)).data.data,
  });
}

export function usePatientAppointments(patientId: string, enabled = true) {
  return useQuery({
    queryKey: queryKeys.physio.patientAppointments(patientId),
    enabled: enabled && patientId !== '',
    queryFn: async () => (await api.get<{ data: PatientAppointments }>(patientUrl(patientId))).data.data,
  });
}

/** The sessions of the visit's day and the last session, loaded when the detail modal opens. A failure leaves those rows out. */
export function useAppointmentDetailContext(id: string | null) {
  return useQuery({
    queryKey: queryKeys.physio.appointmentContext(id ?? ''),
    enabled: id !== null && id !== '',
    retry: false,
    queryFn: async () => (await api.get<{ data: AppointmentDetailContext }>(`${appointmentUrl(id ?? '')}/context`)).data.data,
  });
}

export function useCreateCalendarAppointment() {
  return useApiMutation({
    mutationFn: async (fields: CalendarBookingFields & { confirm_capacity: boolean }) => (await api.post<Saved>(`${CALENDAR}/appointments`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.appointments_page.toasts.appointment_saved'),
    failure: t('physio.appointments_page.toasts.could_not_save'),
    form: true,
  });
}

/**
 * The Edit form of the detail modal: the booking modal's fields over an existing appointment. A cancelled one
 * saves its notes only; the server keeps everything else as it is.
 */
export function useUpdateCalendarAppointment() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: CalendarBookingFields & { id: string; confirm_capacity: boolean }) =>
      (await api.put<Saved>(appointmentUrl(id), fields)).data,
    invalidates: refreshArea,
    success: t('physio.appointments_page.toasts.appointment_saved'),
    failure: t('physio.appointments_page.toasts.could_not_save'),
    form: true,
  });
}

/** Drag or resize; `duration` stays null on a drag. */
export function useMoveCalendarAppointment() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: { id: string; date: string; time: string; duration: number | null; confirm_capacity: boolean }) =>
      (await api.post<Saved>(`${appointmentUrl(id)}/move`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.appointments_page.toasts.appointment_moved'),
    failure: t('physio.appointments_page.toasts.could_not_move'),
    form: true,
  });
}

export function useDeleteCalendarAppointment() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(appointmentUrl(id))).data,
    invalidates: refreshArea,
    success: t('physio.appointments_page.toasts.appointment_deleted'),
    failure: t('physio.appointments_page.toasts.could_not_delete'),
  });
}

export function useSetAppointmentStatus() {
  return useApiMutation({
    mutationFn: async ({ id, status }: { id: string; status: AppointmentStatusChoice }) => (await api.post<Saved>(`${appointmentUrl(id)}/status`, { status })).data,
    invalidates: refreshArea,
    success: ({ status }) => t(`physio.appointment_status.done_${status}`),
    failure: t('physio.appointments_page.toasts.could_not_update_status'),
  });
}

/**
 * Remembers the day / week / month choice for the next visit. A preference, not an edit: no toast
 * either way, and nothing to refresh.
 */
export function useRememberCalendarView() {
  return useMutation({
    mutationFn: async (view: CalendarView) => (await api.post<Saved>(`${CALENDAR}/view`, { view })).data,
    onError: () => undefined,
  });
}

/** Resets the no-shows of a request's phone number (PhysioBookingStrikesController). */
export function useResetRequestStrikes() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.post<{ data: { removed: number } }>(`${requestUrl(id)}/reset-strikes`)).data,
    invalidates: refreshArea,
    success: t('physio.appointments_page.toasts.no_shows_reset'),
    failure: t('physio.appointments_page.toasts.could_not_reset_no_shows'),
  });
}

export type AcceptRequestFields = {
  choice: string;
  full_name: string;
  relationship?: string;
  relationship_note?: string;
  guardian_name?: string;
};

export function useEditBookingRequestDetails() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: { id: string; full_name?: string; booking_for?: string; guardian_name?: string; date?: string; time?: string }) =>
      (await api.post(`${requestUrl(id)}/details`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.appointments_page.toasts.details_saved'),
    failure: t('physio.appointments_page.toasts.could_not_save_details'),
    form: true,
  });
}

/** A request that cannot be accepted (handled, expired, slot full, …) fails with the reason on `request`. */
export function useAcceptBookingRequest() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: { id: string } & AcceptRequestFields) =>
      (await api.post<{ data: { result: string } }>(`${requestUrl(id)}/accept`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.appointments_page.toasts.request_accepted'),
    failure: t('physio.appointments_page.toasts.could_not_accept'),
  });
}

export function useRejectBookingRequests() {
  return useApiMutation({
    mutationFn: async (fields: { ids: string[]; reason: string; text: string }) =>
      (await api.post<{ data: { rejected: number; skipped: number; expired: number } }>(`${REQUESTS}/reject`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.appointments_page.toasts.request_rejected'),
    failure: t('physio.appointments_page.toasts.could_not_reject'),
  });
}

export type ProposalTimes = { days: Option[]; date: string | null; slots: Option[] };

/** The days and times that can be proposed for one request; `date` empty asks for the day it was asked for. */
export function useProposalTimes(id: string, date: string) {
  return useQuery({
    queryKey: [...queryKeys.physio.bookingRequests, 'times', id, date] as const,
    enabled: id !== '',
    // Keep the day picker in place while loading, without offering slots from the previous day.
    placeholderData: (previous, query) => previous && query?.queryKey.at(-2) === id
      ? { days: previous.days, date, slots: [] }
      : undefined,
    // Times are checked again on submit; a list kept from an earlier opening would only mislead.
    gcTime: 0,
    queryFn: async () => (await api.get<{ data: ProposalTimes }>(`${requestUrl(id)}/times`, { params: date === '' ? {} : { date } })).data.data,
  });
}

type ProposalAnswer = { data: { result: string; message: string } };

/** A time that cannot be offered fails with the reason on `request`. */
export function useProposeBookingTime() {
  return useApiMutation({
    mutationFn: async ({ id, date, time }: { id: string; date: string; time: string }) => (await api.post<ProposalAnswer>(`${requestUrl(id)}/propose`, { date, time })).data,
    invalidates: refreshArea,
    success: (_, answer: ProposalAnswer) => ({ title: answer.data.message, status: 'success' as const }),
    failure: t('physio.appointments_page.toasts.could_not_propose'),
    form: true,
  });
}

export function useWithdrawTimeProposal() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.post<ProposalAnswer>(`${requestUrl(id)}/withdraw-proposal`)).data,
    invalidates: refreshArea,
    success: (_, answer: ProposalAnswer) => ({ title: answer.data.message, status: 'success' as const }),
    failure: t('physio.appointments_page.toasts.could_not_withdraw_proposal'),
  });
}

export function useSendProposalNow() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.post<ProposalAnswer>(`${requestUrl(id)}/send-proposal-now`)).data,
    invalidates: refreshArea,
    success: (_, answer: ProposalAnswer) => ({ title: answer.data.message, status: 'success' as const }),
    failure: t('physio.appointments_page.toasts.could_not_send_proposal'),
  });
}

export function useBookPatientAppointment(patientId: string) {
  return useApiMutation({
    mutationFn: async (fields: PatientBookingFields) => (await api.post<Created>(patientUrl(patientId), fields)).data,
    invalidates: [...refreshArea, queryKeys.physio.patientRoot(patientId)],
    success: t('physio.appointments_page.toasts.appointment_saved'),
    failure: t('physio.appointments_page.toasts.could_not_save'),
    form: true,
  });
}

export function useDeletePatientAppointment(patientId: string) {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(apiUrl(patientUrl(patientId), id))).data,
    invalidates: [...refreshArea, queryKeys.physio.patientRoot(patientId)],
    success: t('physio.appointments_page.toasts.appointment_deleted'),
    failure: t('physio.appointments_page.toasts.could_not_delete'),
  });
}
