import type { AppointmentStatusChoice, CalendarAppointmentDetail, PatientAppointment } from '@/lib/api/physio/appointments';
import { t } from '@/lib/i18n/t';

/** AppointmentStatus values → the legend's labels; an unknown value keeps the label the server sent. */
export const STATUS_KEYS: Record<string, string> = {
  scheduled: 'legend_scheduled',
  completed: 'legend_completed',
  missed: 'legend_missed',
  cancelled: 'legend_cancelled',
};
/** AppointmentDetailPayload::typeClass values → the legend's labels; an unknown class keeps the server label. */
export const TYPE_KEYS: Record<string, string> = {
  initial: 'legend_initial',
  'follow-up': 'legend_follow_up',
  followup: 'legend_follow_up',
  're-assessment': 'legend_re_assessment',
  reassessment: 'legend_re_assessment',
  discharge: 'legend_discharge',
};
export const chainText = (keys: Record<string, string>, value: string, fallback: string): string =>
  (keys[value] ? t(`physio.patients_appointments_chain_page.${keys[value]}`) : fallback);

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
  phone: string | null;
  phoneDisplay: string | null;
  notes: string | null;
  remindersEnabled: boolean;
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
    phone: d.phone,
    phoneDisplay: d.phoneDisplay,
    notes: d.notes,
    remindersEnabled: d.remindersEnabled,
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
    phone: d.phone,
    phoneDisplay: d.phone_display,
    notes: d.notes,
    remindersEnabled: d.reminders_enabled,
    patientProfileUrl: null,
  };
}

/** The status buttons of the footer, in Filament's order: every status but the current one; Scheduled only when it can be reverted to. */
export function detailActions(status: string, canRevert: boolean): AppointmentStatusChoice[] {
  const actions: AppointmentStatusChoice[] = [];
  if (status !== 'completed') actions.push('completed');
  if (status !== 'missed') actions.push('missed');
  if (status !== 'cancelled') actions.push('cancelled');
  if (status !== 'scheduled' && canRevert) actions.push('scheduled');

  return actions;
}
