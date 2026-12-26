export type AppointmentDaySessionData = {
id: string,
case_title: string | null,
};
export type AppointmentLastSessionData = {
date: string,
date_label: string,
};
export type AppointmentModalContextData = {
last_session: AppointmentLastSessionData | null,
day_sessions: AppointmentDaySessionData[],
day_paid: boolean,
day_paid_total_label: string | null,
};
export type BookingChangeTargetData = {
therapistId: string,
locationId: string,
date: string,
time: string,
};
export type BookingDayData = {
date: string,
label: string,
};
export type BookingDaysData = {
days: BookingDayData[],
};
export type BookingDaysQueryData = {
therapistId: string,
locationId: string,
};
export type BookingFormOptionsData = {
locations: BookingLocationChoiceData[],
default_location_id: string,
requires_clinic_location: boolean,
durations: Record<string, string>,
types: Record<string, string>,
};
export type BookingLocationChoiceData = {
id: string,
name: string,
};
export type BookingLocationOptionData = {
key: string,
id: string,
name: string,
};
export type BookingOptionsData = {
therapists: BookingTherapistOptionData[],
copy: BookingPortalCopyData,
};
export type BookingOutcomeData = {
status: BookingOutcomeStatus,
message: string,
clearTime: boolean,
clearConsent: boolean,
saved: BookingSavedData | null,
};
export type BookingOutcomeStatus = 'ok' | 'warn' | 'error';
export type BookingPatientChoiceData = {
personKey: string,
key: string,
id: string,
name: string,
fileNo: string,
label: string,
};
export type BookingPortalCopyData = {
title: string,
home: string,
back: string,
noneTitle: string,
noneLead: string,
heading: string,
therapist: string,
with: string,
who: string,
fileNumber: string,
location: string,
at: string,
day: string,
noDays: string,
pickDay: string,
lengthZone: string,
consent: string,
confirm: string,
bookingsTitle: string,
forName: string,
startsSoon: string,
cancelRequest: string,
cancelRequestConfirm: string,
cancelAppointment: string,
cancelAppointmentConfirm: string,
savedTitle: string,
savedLink: string,
savedCopy: string,
savedCopied: string,
savedWhatsApp: string,
savedDone: string,
};
export type BookingRowData = {
personKey: string | null,
patientName: string | null,
therapistName: string,
location: string | null,
zone: string,
zoneLabel: string | null,
cutoffHours: number,
duration: number,
start: number | null,
requestId: string,
when: string | null,
forName: string | null,
meta: string,
state: string,
statusText: string,
insideCutoff: boolean,
canCancelRequest: boolean,
canCancelAppointment: boolean,
canChange: boolean,
changeLimitReached: boolean,
change: BookingChangeTargetData | null,
};
export type BookingRowsData = {
rows: BookingRowData[],
};
export type BookingSavedData = {
when: string,
location: string,
url: string,
whatsAppUrl: string,
};
export type BookingSlotData = {
start: string,
label: string,
};
export type BookingSlotsData = {
zone: string,
duration: number,
slots: BookingSlotData[],
};
export type BookingSlotsQueryData = {
therapistId: string,
locationId: string,
date: string,
};
export type BookingTherapistOptionData = {
cutoffHours: number,
key: string,
id: string,
name: string,
patients: BookingPatientChoiceData[],
locations: BookingLocationOptionData[],
};
export type BookingToastData = {
title: string,
status: BookingToastStatus,
retry: boolean,
};
export type BookingToastStatus = 'success' | 'warning';
export type CalendarPatientSearchData = {
results: CalendarSearchHitData[],
};
export type CalendarSearchHitData = {
key: string,
kind: CalendarSearchKind,
id: string,
name: string,
phone: string | null,
};
export type CalendarSearchKind = 'patient' | 'guest';
export type CalendarSeedData = {
year: number,
month: number,
};
export type ChangeBookingData = {
locationId: string,
date: string,
time: string,
};
export type CursorPaginatedDataCollection<TKey, TValue> = CursorPaginator<TKey, TValue>;
export type CursorPaginator<TKey, TValue> = {
data: TKey extends string ? Record<TKey, TValue> : TValue[],
links: {
url: string | null,
label: string,
active: boolean,
}[],
meta: {
path: string,
per_page: number,
next_cursor: string | null,
next_page_url: string | null,
prev_cursor: string | null,
prev_page_url: string | null,
},
};
export type CursorPaginatorInterface<TKey, TValue> = CursorPaginator<TKey, TValue>;
export type LengthAwarePaginator<TKey, TValue> = {
data: TKey extends string ? Record<TKey, TValue> : TValue[],
links: {
url: string | null,
label: string,
active: boolean,
}[],
meta: {
total: number,
current_page: number,
first_page_url: string,
from: number | null,
last_page: number,
last_page_url: string,
next_page_url: string | null,
path: string,
per_page: number,
prev_page_url: string | null,
to: number | null,
},
};
export type LengthAwarePaginatorInterface<TKey, TValue> = LengthAwarePaginator<TKey, TValue>;
export type PaginatedDataCollection<TKey, TValue> = LengthAwarePaginator<TKey, TValue>;
export type PatientAppointmentData = {
id: string,
date: string,
date_label: string,
time_label: string,
status_value: string,
status_label: string,
type_label: string,
type_class: string,
duration: number,
location_label: string,
is_private: boolean,
injury_title: string | null,
notes: string | null,
is_today: boolean,
is_upcoming: boolean,
is_past: boolean,
detail: PatientAppointmentDetailData,
};
export type PatientAppointmentDetailData = {
patient_name: string,
date_label: string,
time_label: string,
duration_minutes: number,
timezone_name: string | null,
timezone_note: string | null,
type_label: string,
type_class: string,
location_label: string,
is_private: boolean,
status_label: string,
status_value: string,
is_online: boolean,
phone: string | null,
phone_display: string | null,
notes: string | null,
reminders_enabled: boolean,
can_revert_to_scheduled: boolean,
has_started: boolean,
};
export type PatientAppointmentsData = {
patient_id: string,
name: string,
file_no: string | null,
initials: string,
reminders_enabled: boolean,
today: string,
seed: CalendarSeedData,
counts: Record<string, number>,
appointments: PatientAppointmentData[],
locations: BookingLocationChoiceData[],
default_location_id: string,
requires_clinic_location: boolean,
durations: Record<string, string>,
types: Record<string, string>,
};
export type StoreBookingData = {
therapistId: string,
locationId: string,
patientId: string | null,
date: string,
time: string,
consent: boolean,
idempotencyKey: string,
};
