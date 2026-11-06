import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { mutationFailure } from '../mutation';
import { queryKeys } from '../queryKeys';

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
};

export type BookingChoice = { id: string; name: string };
export type BookingPatientChoice = BookingChoice & { fileNo: string; label: string };
export type BookingTherapistOption = { id: string; name: string; patients: BookingPatientChoice[]; locations: BookingChoice[] };
/** BookingOptionsResource. */
export type BookingOptions = { therapists: BookingTherapistOption[]; copy: BookingCopy };
export type BookingDay = { date: string; label: string };
/** BookingSlotsResource. */
export type BookingSlots = { zone: string; duration: number; slots: { start: string; label: string }[] };
export type BookingOutcome = { status: 'ok' | 'warn' | 'error'; message: string };
/** What the page clears after a booking attempt. */
export type BookingResult = BookingOutcome & { clearTime: boolean; clearConsent: boolean };
/** A row of BookingRowsResource. */
export type BookingRow = {
  requestId: string;
  when: string | null;
  forName: string | null;
  meta: string;
  state: string;
  statusText: string;
  insideCutoff: boolean;
  canCancelRequest: boolean;
  canCancelAppointment: boolean;
};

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

export function useMyBookings() {
  return useQuery({
    queryKey: queryKeys.patient.bookingMine,
    queryFn: async () => (await api.get<{ data: { rows: BookingRow[] } }>(`${BOOKING}/mine`)).data.data.rows,
  });
}

/**
 * Sends a booking. Not `useApiMutation`: the answer is the outcome the page shows inline (a full slot or a
 * limit is a 200 with `warn` / `error`), so there is no success toast.
 */
export function useBookAppointment() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (fields: BookingFields) => (await api.post<{ data: BookingResult }>(BOOKING, fields)).data.data,
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: queryKeys.patient.bookingRoot }),
    onError: (error) => {
      const shown = mutationFailure(error, t('patient.book_appointment_page.could_not_book'), false);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
  });
}

/**
 * Cancels a waiting request, or the appointment it became (`appointment`). Not `useApiMutation`: the
 * server answers the toast, a warning when the clinic cancelled first or it can no longer be cancelled.
 */
export function useCancelBooking() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ requestId, appointment }: { requestId: string; appointment: boolean }) =>
      (await api.post<{ data: { title: string; status: 'success' | 'warning' } }>(
        `${BOOKING}/requests/${encodeURIComponent(requestId)}/${appointment ? 'cancel-appointment' : 'cancel'}`,
      )).data.data,
    onSuccess: ({ title, status }) => {
      toast({ title, status: status === 'success' ? 'success' : 'warning' });
      void queryClient.invalidateQueries({ queryKey: queryKeys.patient.bookingRoot });
    },
    onError: (error) => {
      const shown = mutationFailure(error, t('patient.book_appointment_page.could_not_cancel'), false);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
  });
}
