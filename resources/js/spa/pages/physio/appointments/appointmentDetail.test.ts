import { describe, expect, it } from 'vitest';
import type { CalendarAppointmentDetail, PatientAppointment } from '@/lib/api/physio/appointments';
import { detailActions, durationsWith, editBookingFields, fromCalendarDetail, fromPatientAppointment, locationText } from './appointmentDetail';

const calendar: CalendarAppointmentDetail = {
  id: 'a1',
  patientName: 'Ali Haddad',
  isGuest: false,
  date: '2026-06-10',
  dateLabel: 'Wed, Jun 10',
  timeHour: '9',
  timeMinute: '00',
  timePeriod: 'AM',
  timeLabel: '9:00 AM',
  timezoneAbbreviation: 'EET',
  timezoneLabel: 'Beirut (EET)',
  timezoneIana: 'Asia/Beirut',
  durationMinutes: 45,
  timezoneFriendlyName: 'Beirut',
  timezoneMismatchNote: 'Different zone.',
  type: 'follow_up',
  typeLabel: 'Follow-up',
  typeClass: 'follow-up',
  locationType: 'clinic',
  therapistLocationId: '7',
  locationLabel: 'Hamra Clinic',
  isPrivateLocation: false,
  statusLabel: 'Scheduled',
  statusValue: 'scheduled',
  displayStatusValue: 'missed',
  canRevertToScheduled: true,
  hasStarted: true,
  phone: '+96170123456',
  phoneDisplay: '+961 70 123 456',
  notes: 'Bring the MRI',
  remindersEnabled: false,
  isOnlineBooked: false,
  onlineBookedAt: null,
  onlinePatientType: null,
  patientKey: 'enc/p+1=',
};

const visit = {
  id: 'a2',
  date: '2026-11-09',
  detail: {
    patient_name: 'Rana Haddad',
    date_label: 'Mon, Nov 9',
    time_label: '10:00 AM',
    duration_minutes: 30,
    timezone_name: null,
    timezone_note: null,
    type_label: 'Initial',
    type_class: 'initial',
    location_label: 'Private',
    is_private: true,
    status_label: 'Completed',
    status_value: 'completed',
    can_revert_to_scheduled: true,
    has_started: true,
    is_online: false,
    phone: null,
    phone_display: null,
    notes: null,
    reminders_enabled: true,
  },
} as PatientAppointment;

describe('appointment detail adapters', () => {
  it('reads a calendar event, with the patient file link built from the patient key', () => {
    const view = fromCalendarDetail(calendar);

    expect(view).toMatchObject({
      id: 'a1',
      patientName: 'Ali Haddad',
      date: '2026-06-10',
      timezoneName: 'Beirut',
      timezoneNote: 'Different zone.',
      isPrivate: false,
      statusValue: 'scheduled',
      displayStatusValue: 'missed',
      canRevertToScheduled: true,
      hasStarted: true,
      remindersEnabled: false,
    });
    expect(view.patientProfileUrl).toBe('/physio-dashboard/patients/profile?patient_id=enc%2Fp%2B1%3D');
  });

  it('has no patient file link for a walk-in', () => {
    expect(fromCalendarDetail({ ...calendar, patientKey: null }).patientProfileUrl).toBeNull();
  });

  it('reads a chain visit, dated from the visit and without a patient link', () => {
    const view = fromPatientAppointment(visit);

    expect(view).toMatchObject({
      id: 'a2',
      patientName: 'Rana Haddad',
      date: '2026-11-09',
      dateLabel: 'Mon, Nov 9',
      timeLabel: '10:00 AM',
      durationMinutes: 30,
      typeClass: 'initial',
      isPrivate: true,
      statusValue: 'completed',
      displayStatusValue: 'completed',
      canRevertToScheduled: true,
      hasStarted: true,
      patientProfileUrl: null,
    });
  });

  it('prints the clinic name as sent, and "Clinic" and "Private" from the legend', () => {
    expect(locationText({ isPrivate: false, locationLabel: 'Hamra Clinic' })).toBe('Hamra Clinic');
    expect(locationText({ isPrivate: false, locationLabel: 'Clinic' })).toBe('Clinic');
    expect(locationText({ isPrivate: true, locationLabel: 'Private' })).toBe('Private');
  });
});

describe('detailActions', () => {
  it('offers every status but the current one, in Filament order', () => {
    expect(detailActions('scheduled', false, true)).toEqual(['completed', 'missed', 'cancelled']);
    expect(detailActions('completed', false, true)).toEqual(['missed', 'cancelled']);
    expect(detailActions('missed', false, true)).toEqual(['completed', 'cancelled']);
    expect(detailActions('cancelled', false, true)).toEqual(['completed', 'missed']);
  });

  it('offers Completed and Missed only once the visit has started, Cancelled always', () => {
    expect(detailActions('scheduled', true, false)).toEqual(['cancelled']);
    expect(detailActions('cancelled', true, false)).toEqual(['scheduled']);
  });

  it('adds Scheduled last, only when the visit can revert and is not scheduled', () => {
    expect(detailActions('scheduled', true, true)).toEqual(['completed', 'missed', 'cancelled']);
    expect(detailActions('completed', true, true)).toEqual(['missed', 'cancelled', 'scheduled']);
    expect(detailActions('missed', true, true)).toEqual(['completed', 'cancelled', 'scheduled']);
    expect(detailActions('cancelled', true, true)).toEqual(['completed', 'missed', 'scheduled']);
  });
});

describe('editBookingFields', () => {
  it('fills the booking form with a patient file\'s appointment', () => {
    expect(editBookingFields({ ...calendar, timeHour: '2', timeMinute: '30', timePeriod: 'PM', durationMinutes: 75 })).toEqual({
      newDate: '2026-06-10',
      newTimeHour: '2',
      newTimeMinute: '30',
      newTimePeriod: 'PM',
      newDuration: '75',
      newType: 'follow_up',
      newLocationType: 'clinic',
      newTherapistLocationId: '7',
      newNotes: 'Bring the MRI',
      selectedPatientId: 'enc/p+1=',
      newPatient: 'Ali Haddad',
    });
  });

  it('keeps a walk-in as a name, with no patient file, at a private place', () => {
    const fields = editBookingFields({ ...calendar, isGuest: true, patientKey: null, patientName: 'Walk In', locationType: 'private', therapistLocationId: '' });
    expect([fields.selectedPatientId, fields.newPatient, fields.newLocationType, fields.newTherapistLocationId]).toEqual(['', 'Walk In', 'private', '']);
  });
});

describe('durationsWith', () => {
  const presets = { '30': '30 min', '45': '45 min', '60': '60 min', '90': '90 min' };

  it('leaves the presets alone for a preset length', () => {
    expect(durationsWith(presets, '45')).toBe(presets);
  });

  it('adds a resized length in its place among the presets', () => {
    expect(Object.keys(durationsWith(presets, '75'))).toEqual(['30', '45', '60', '75', '90']);
    expect(durationsWith(presets, '75')['75']).toBe('75 min');
  });
});
