import type { AppointmentStatusChoice, CalendarAppointmentDetail, CalendarBookingFields, PatientAppointment } from '@/lib/api/physio/appointments';
import { t } from '@/lib/i18n/t';

export { chainText, STATUS_KEYS, TYPE_KEYS } from '@/components/common/appointments/appointmentText';

/** The server prints AppointmentLocationType::label() ("Private", or "Clinic" when the clinic has no name). */
export const locationText = (view: { isPrivate: boolean; locationLabel: string }): string => {
  if (view.isPrivate) return t('physio.patients_appointments_chain_page.legend_private');
  return view.locationLabel === 'Clinic' ? t('physio.patients_appointments_chain_page.legend_clinic') : view.locationLabel;
};

/** One appointment as the shared detail modal shows it, whichever page it came from. */
export type AppointmentDetailView = {
  id: string;
  patientName: string;
  /** `yyyy-MM-dd`. */
  date: string;
  dateLabel: string;
  timeLabel: string;
  durationMinutes: number;
  timezoneName: string | null;
  timezoneNote: string | null;
  typeClass: string;
  typeLabel: string;
  isPrivate: boolean;
  locationLabel: string;
  statusValue: string;
  /** What the status pill is drawn as (Filament `displayStatusValue || statusValue`). */
  displayStatusValue: string;
  statusLabel: string;
  canRevertToScheduled: boolean;
  hasStarted: boolean;
  phone: string | null;
  phoneDisplay: string | null;
  notes: string | null;
  remindersEnabled: boolean;
  isOnlineBooked: boolean;
  onlineBookedAt: string | null;
  onlinePatientType: 'new' | 'returning' | null;
  /** The patient's file; null for a walk-in and on the chain (already on the patient's own pages). */
  patientProfileUrl: string | null;
};

export function fromCalendarDetail(d: CalendarAppointmentDetail): AppointmentDetailView {
  return {
    id: d.id,
    patientName: d.patientName,
    date: d.date,
    dateLabel: d.dateLabel,
    timeLabel: d.timeLabel,
    durationMinutes: d.durationMinutes,
    timezoneName: d.timezoneFriendlyName,
    timezoneNote: d.timezoneMismatchNote,
    typeClass: d.typeClass,
    typeLabel: d.typeLabel,
    isPrivate: d.isPrivateLocation,
    locationLabel: d.locationLabel,
    statusValue: d.statusValue,
    displayStatusValue: d.displayStatusValue || d.statusValue,
    statusLabel: d.statusLabel,
    canRevertToScheduled: d.canRevertToScheduled,
    hasStarted: d.hasStarted,
    phone: d.phone,
    phoneDisplay: d.phoneDisplay,
    notes: d.notes,
    remindersEnabled: d.remindersEnabled,
    isOnlineBooked: d.isOnlineBooked,
    onlineBookedAt: d.onlineBookedAt,
    onlinePatientType: d.onlinePatientType,
    patientProfileUrl: d.patientKey ? `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(d.patientKey)}` : null,
  };
}

export function fromPatientAppointment(a: PatientAppointment): AppointmentDetailView {
  const d = a.detail;

  return {
    id: a.id,
    patientName: d.patient_name,
    date: a.date,
    dateLabel: d.date_label,
    timeLabel: d.time_label,
    durationMinutes: d.duration_minutes,
    timezoneName: d.timezone_name,
    timezoneNote: d.timezone_note,
    typeClass: d.type_class,
    typeLabel: d.type_label,
    isPrivate: d.is_private,
    locationLabel: d.location_label,
    statusValue: d.status_value,
    displayStatusValue: d.status_value,
    statusLabel: d.status_label,
    canRevertToScheduled: d.can_revert_to_scheduled,
    hasStarted: d.has_started,
    phone: d.phone,
    phoneDisplay: d.phone_display,
    notes: d.notes,
    remindersEnabled: d.reminders_enabled,
    isOnlineBooked: d.is_online,
    onlineBookedAt: null,
    onlinePatientType: null,
    patientProfileUrl: null,
  };
}

/**
 * The status buttons of the footer, in Filament's order: every status but the current one. Completed and Missed only
 * once the appointment has started; Scheduled only when it can be reverted to (it has not ended).
 */
export function detailActions(status: string, canRevert: boolean, hasStarted: boolean): AppointmentStatusChoice[] {
  const actions: AppointmentStatusChoice[] = [];
  if (status !== 'completed' && hasStarted) actions.push('completed');
  if (status !== 'missed' && hasStarted) actions.push('missed');
  if (status !== 'cancelled') actions.push('cancelled');
  if (status !== 'scheduled' && canRevert) actions.push('scheduled');

  return actions;
}

/** The calendar booking form filled with one appointment, for its Edit. A walk-in keeps its name and no patient file. */
export function editBookingFields(d: CalendarAppointmentDetail): CalendarBookingFields {
  return {
    newDate: d.date,
    newTimeHour: d.timeHour,
    newTimeMinute: d.timeMinute,
    newTimePeriod: d.timePeriod === 'PM' ? 'PM' : 'AM',
    newDuration: String(d.durationMinutes),
    newType: d.type,
    newLocationType: d.locationType === 'private' ? 'private' : 'clinic',
    newTherapistLocationId: d.therapistLocationId,
    newNotes: d.notes ?? '',
    selectedPatientId: d.isGuest ? '' : (d.patientKey ?? ''),
    newPatient: d.patientName,
  };
}

/**
 * The session lengths offered, with the edited appointment's own added when it is not a preset (a resize on the
 * calendar can make any length), so opening Edit never changes it by itself.
 */
export function durationsWith(durations: Record<string, string>, current: string): Record<string, string> {
  if (current === '' || current in durations) {
    return durations;
  }

  return Object.fromEntries(Object.entries({ ...durations, [current]: `${current} min` }).sort(([a], [b]) => Number(a) - Number(b)));
}
