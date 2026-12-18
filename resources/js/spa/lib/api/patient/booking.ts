import { useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { NamedOption } from '../types';

/**
 * Patient "Book appointment": /api/patient/booking/* (PatientBookingController; Resources in
 * app/Http/Resources/Patient/Booking). Copy comes from the server (booking_portal lang). Days and slots
 * follow the therapist's availability and horizon; a location the viewer can't book answers none.
 * Booking and cancelling refresh the whole area.
 */

export type BookingCopy = {
  title: string;
  home: string;
  back: string;
  noneTitle: string;
  noneLead: string;
  heading: string;
  therapist: string;
  with: string;
  who: string;
  fileNumber: string;
  location: string;
  at: string;
  day: string;
  noDays: string;
  pickDay: string;
  lengthZone: string;
  consent: string;
  confirm: string;
  bookingsTitle: string;
  forName: string;
  startsSoon: string;
  cancelRequest: string;
  cancelRequestConfirm: string;
  cancelAppointment: string;
  cancelAppointmentConfirm: string;
  savedTitle: string;
  savedLink: string;
  savedCopy: string;
  savedCopied: string;
  savedWhatsApp: string;
  savedDone: string;
};

export type BookingPatientChoice = NamedOption & { key?: string; personKey?: string; fileNo: string; label: string };
export type BookingTherapistOption = NamedOption & { key?: string; cutoffHours?: number; patients: BookingPatientChoice[]; locations: (NamedOption & { key?: string })[] };
/** BookingOptionsResource. */
export type BookingOptions = { therapists: BookingTherapistOption[]; copy: BookingCopy };
export type BookingDay = { date: string; label: string };
/** BookingSlotsResource. */
export type BookingSlots = { zone: string; duration: number; slots: { start: string; label: string }[] };
export type BookingOutcome = { status: 'ok' | 'warn' | 'error'; message: string };
/** What the page clears after a booking attempt. */
export type BookingResult = BookingOutcome & {
  clearTime: boolean;
  clearConsent: boolean;
  /** Set for a confirmed booking: the success popup. */
  saved?: { when: string; location: string; url: string; whatsAppUrl: string } | null;
};
/** A row of BookingRowsResource. */
export type BookingRow = {
  personKey?: string | null;
  patientName?: string | null;
  therapistName?: string;
  location?: string;
  zone?: string;
  zoneLabel?: string;
  duration?: number;
  start?: number | null;
  cutoffHours?: number;
  requestId: string;
  when: string | null;
  forName: string | null;
  meta: string;
  state: string;
  statusText: string;
  insideCutoff: boolean;
  canCancelRequest: boolean;
  canCancelAppointment: boolean;
  /** "Change time" is offered (manage link rules: before the cutoff, returning, within the change limit). */
  canChange: boolean;
  /** It would be offered, but the change limit is used up. */
  changeLimitReached: boolean;
  /** What the change picker looks up, set only when `canChange`. */
  change: { therapistId: string; locationId: string; date: string; time: string } | null;
};

export type BookingChangeResult = { title: string; status: 'success' | 'warning'; retry: boolean };

export type BookingFields = {
  therapistId: string;
  locationId: string;
  patientId: string | null;
  date: string;
  time: string;
  consent: boolean;
  idempotencyKey: string;
};

const BOOKING = '/patient/booking';

export function useBookingOptions() {
  return useQuery({
    queryKey: queryKeys.patient.bookingOptions,
    queryFn: async () => (await api.get<{ data: BookingOptions }>(`${BOOKING}/options`)).data.data,
  });
}

export function useBookingDays(therapistId: string | null, locationId: string | null) {
  return useQuery({
    queryKey: queryKeys.patient.bookingDays(therapistId ?? '', locationId ?? ''),
    enabled: therapistId !== null && locationId !== null,
    queryFn: async () =>
      (await api.get<{ data: { days: BookingDay[] } }>(`${BOOKING}/days`, { params: { therapistId, locationId } })).data.data.days,
  });
}

export function useBookingSlots(therapistId: string | null, locationId: string | null, date: string) {
  return useQuery({
    queryKey: queryKeys.patient.bookingSlots(therapistId ?? '', locationId ?? '', date),
    enabled: therapistId !== null && locationId !== null && date !== '',
    queryFn: async () =>
      (await api.get<{ data: BookingSlots }>(`${BOOKING}/slots`, { params: { therapistId, locationId, date } })).data.data,
  });
}

export function useMyBookings(enabled = true) {
  return useQuery({
    enabled,
    queryKey: queryKeys.patient.bookingMine,
    queryFn: async () => (await api.get<{ data: { rows: BookingRow[] } }>(`${BOOKING}/mine`)).data.data.rows,
  });
}

const refreshArea = [queryKeys.patient.bookingRoot] as const;

/**
 * Sends a booking. The answer is the outcome the page shows inline (a full slot or a limit is a 200 with
 * `warn` / `error`), so there is no success toast.
 */
export function useBookAppointment() {
  return useApiMutation({
    mutationFn: async (fields: BookingFields) => (await api.post<{ data: BookingResult }>(BOOKING, fields)).data.data,
    invalidates: refreshArea,
    success: null,
    failure: t('patient.book_appointment_page.could_not_book'),
  });
}

/**
 * Cancels a waiting request, or the appointment it became (`appointment`). The server answers the toast,
 * a warning when the clinic cancelled first or it can no longer be cancelled.
 */
export function useCancelBooking() {
  return useApiMutation({
    mutationFn: async ({ requestId, appointment }: { requestId: string; appointment: boolean }) =>
      (await api.post<{ data: { title: string; status: 'success' | 'warning' } }>(
        apiUrl(`${BOOKING}/requests`, requestId, appointment ? 'cancel-appointment' : 'cancel'),
      )).data.data,
    invalidates: refreshArea,
    success: (_variables, { title, status }) => ({ title, status: status === 'success' ? 'success' : 'warning' }),
    failure: t('patient.book_appointment_page.could_not_cancel'),
  });
}

/**
 * Moves a confirmed appointment to a new day and time at the same place. The server answers the toast; on
 * `retry` the old time is kept and the patient picks another.
 */
export function useChangeBooking() {
  return useApiMutation({
    mutationFn: async ({ requestId, locationId, date, time }: { requestId: string; locationId: string; date: string; time: string }) =>
      (await api.post<{ data: BookingChangeResult }>(apiUrl(`${BOOKING}/requests`, requestId, 'change'), { locationId, date, time })).data.data,
    invalidates: refreshArea,
    success: (_variables, { title, status }) => ({ title, status: status === 'success' ? 'success' : 'warning' }),
    failure: t('patient.book_appointment_page.could_not_change'),
  });
}
