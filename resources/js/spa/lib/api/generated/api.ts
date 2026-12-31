export type ActivationLimitsData = {
activation_sends_per_therapist_per_hour: number,
activation_sends_per_patient_per_15min: number,
};
export type ActivityChangeData = {
label: string,
before: string,
after: string,
};
export type ActivityDetailData = {
label: string,
value: string,
};
export type ActivityOptionsData = {
panels: OptionData[],
actions: OptionData[],
actors: OptionData[],
entities: OptionData[],
};
export type ActivityRowData = {
id: string,
timestamp: string,
actor: string,
actor_role: string,
action: string,
action_label: string,
description: string,
about: string,
category: string,
entity_type: string,
entity_id: string,
entity_url: string | null,
details: ActivityDetailData[],
changes: ActivityChangeData[],
time_ago: string | null,
time_exact: string | null,
time_iso: string | null,
};
export type AddonCatalogData = {
id: string,
name: string,
addon_key: string,
is_active: boolean,
price: string,
price_label: string,
};
export type AdminDashboardAttentionStatsData = {
expired_subscriptions: number,
payment_alerts: number,
high_storage_users: number,
pending_activations: number,
};
export type AdminDashboardData = {
therapist_stats: AdminDashboardTherapistStatsData,
patient_stats: AdminDashboardPatientStatsData,
subscription_stats: AdminDashboardSubscriptionStatsData,
monthly_revenue: AdminDashboardMonthlyRevenueData,
attention_stats: AdminDashboardAttentionStatsData,
whatsapp_stats: AdminDashboardWhatsappStatsData,
storage_labels: AdminDashboardStorageLabelsData,
storage_therapist_count: number,
recent_activity: AdminDashboardRecentActivityItemData[],
};
export type AdminDashboardMonthlyRevenueData = {
current_amount: number,
prior_amount: number,
current_label: string,
prior_label: string,
has_prior_data: boolean,
change_label: any,
change_positive: boolean,
};
export type AdminDashboardPatientStatsData = {
total: number,
active: number,
disabled: number,
open: number,
closed: number,
};
export type AdminDashboardRecentActivityItemData = {
text: string,
meta: string,
time: string,
badge_label: string,
badge_variant: string,
};
export type AdminDashboardStorageLabelsData = {
total: string,
average: string,
};
export type AdminDashboardSubscriptionStatsData = {
active_count: number,
expiring_seven_days: number,
};
export type AdminDashboardTherapistStatsData = {
total: number,
active: number,
expiring_soon: number,
states: AdminDashboardTherapistStatsStatesData,
};
export type AdminDashboardTherapistStatsStatesData = {
active: number,
expiring: number,
grace: number,
read_only: number,
cancelled: number,
};
export type AdminDashboardWhatsappStatsData = {
activation: number,
reminders: number,
total: number,
};
export type AdminExerciseCardData = {
id: string,
name: string,
video_url: string,
target_munscle: string,
body_area: string,
difficulety_klevel: string,
equipment_needed: string,
is_active: boolean,
is_default: boolean,
images_count: number,
documents_count: number,
cover_url: string | null,
can_delete: boolean,
creater_owner_label: string | null,
body_area_label: string | null,
difficulty_label: string | null,
target_muscle_label: string | null,
};
export type AdminExerciseDetailData = {
id: string,
name: string,
video_url: string,
target_munscle: string,
body_area: string,
difficulety_klevel: string,
equipment_needed: string,
is_active: boolean,
is_default: boolean,
images_count: number,
documents_count: number,
cover_url: string | null,
can_delete: boolean,
creater_owner_label: string | null,
body_area_label: string | null,
difficulty_label: string | null,
target_muscle_label: string | null,
exercise_number: number,
desc: string,
instructions: string,
instruction_steps: string[],
created_at: string | null,
updated_at: string | null,
created_at_label: string | null,
updated_at_label: string | null,
owner_label: string | null,
documents: ExerciseDocumentData[],
edit: AdminExerciseEditData,
options: AdminExerciseOptionsData,
};
export type AdminExerciseEditData = {
name: string,
desc: string,
instructions: string,
video_url: string,
target_munscle: string,
body_area: string,
difficulety_klevel: string,
equipment_needed: string,
creater_type: string,
creater_therapist_id: string,
creater_other_label: string,
is_active: boolean,
is_default: boolean,
};
export type AdminExerciseOptionsData = {
therapists: EligibleTherapistData[],
body_areas: OptionData[],
difficulties: OptionData[],
target_muscles: OptionData[],
not_specified: string,
};
export type AdminExerciseUsageData = {
ok: boolean,
rows: AdminExerciseUsageRowData[],
stats: AdminExerciseUsageStatsData,
therapist_filter_options: ExerciseUsageOptionData[],
pagination: ExerciseUsagePaginationData,
};
export type AdminExerciseUsageRowData = {
patient_user_id: number | null,
therapist_name: string,
date: string | null,
};
export type AdminExerciseUsageStatsData = {
total: number,
unique_patients: number,
unique_sessions: number,
earliest_date: string | null,
latest_date: string | null,
earliest_date_label: string | null,
latest_date_label: string | null,
};
export type AdminPatientDetailData = {
id: string,
name: string,
initials: string,
age: string | null,
gender: string | null,
full_name: string,
file_no: string,
is_active: boolean,
has_password: boolean,
date_of_birth: string | null,
phone_display: string,
email: string | null,
nationality: string,
blood_type: string,
address: string,
created_on: string | null,
account: PatientAccountData,
last_login_at: string,
discipline: string | null,
therapist: PatientOwnerData | null,
therapists: PatientTherapistLinkData[],
booking_code: BookingCodeData,
portal: PatientPortalData,
edit: PatientEditData,
guardians: PatientGuardianLinkData[],
guardians_need_phone: boolean,
phone_countries: PhoneCountryData[],
nationalities: NationalityData[],
blood_types: string[],
};
export type AdminPatientRowData = {
id: string | null,
name: string,
initials: string,
file_no: string,
email: string,
phone_display: string,
phone_kind: string | null,
case_status: string,
case_variant: string,
is_active: boolean,
relationship_count: number,
therapist: AdminPatientTherapistData | null,
};
export type AdminPatientSearchData = {
state: string,
results: AdminPatientSearchHitData[],
};
export type AdminPatientSearchHitData = {
id: string,
name: string,
initials: string,
phone: string | null,
email: string | null,
dob: string | null,
};
export type AdminPatientTherapistData = {
id: string | null,
name: string,
type: string | null,
};
export type AdminPlanCardData = {
id: string,
name: string,
desc: string,
price_label: string,
storage_label: string,
max_patients: number,
is_active: boolean,
has_1_month: boolean,
has_12_month: boolean,
edit: PlanEditData,
};
export type AdminProfileData = {
email: string,
phone: string,
};
export type AdminSystemSettingsData = {
general: GeneralSettingsData,
notifications: NotificationSettingsData,
activation_limits: ActivationLimitsData,
profile: AdminProfileData,
phone_countries: PhoneCountryData[],
};
export type AdminTemplateCardData = {
id: string,
name: string,
desc: string,
is_default: boolean,
type: string,
type_label: string,
applies_to: string,
fields_count: number,
owner_label: string,
edit: AdminTemplateEditData,
};
export type AdminTemplateEditData = {
owner_type: string,
therapist_id: string,
name: string,
desc: string,
type: string,
applies_to_case: boolean,
applies_to_session: boolean,
};
export type AdminTemplateOptionsData = {
types: OptionData[],
therapists: EligibleTherapistData[],
field_builder: TemplateFieldBuilderData,
};
export type AdminTherapistDetailData = {
id: string,
name: string,
email: string,
initials: string,
is_active: boolean,
can_edit_patient_identity: boolean,
can_resend_activation: boolean,
has_known_password: boolean,
account_status: string,
subscription_plan: string,
subscription_status: string,
total_patients: number,
max_patients: number | null,
plan_max_patients: number | null,
plan_max_patients_unlimited: boolean,
extra_patients: number,
patient_limit_breakdown: string,
specialty: string,
registration_date: string,
last_login_at: string,
phone: string,
phone_display: string,
license_nb: string,
clinic_address: string,
date_of_birth: string,
reminder_mode: string,
reminder_mode_label: string,
reminder_time_label: string,
renewal_date: string,
subscription_ends_at: string,
subscription_ends_at_human: string,
subscription_days_remaining: number | null,
subscription_ends_state: string,
edit: TherapistEditData,
export: TherapistExportStatusViewData,
storage: TherapistStorageData,
adjust_storage_quota: boolean,
};
export type AdminUserData = {
id: string,
first_name: string,
middle_name: string,
last_name: string,
name: string,
initials: string,
email: string,
phone: string,
phone_display: string,
created_at: string | null,
};
export type AiUsageCacheData = {
seconds: number,
label: string,
};
export type AiUsageChartsData = {
daily_tokens: AiUsageDailyData,
label_split: AiUsageSplitData,
};
export type AiUsageDailyData = {
has_data: boolean,
labels: string[],
prompt: number[],
completion: number[],
total: number[],
requests: number[],
};
export type AiUsageData = {
summary: AiUsageSummaryData,
charts: AiUsageChartsData,
requests: AiUsageRequestData[],
has_any_requests: boolean,
cache: AiUsageCacheData,
filters: AiUsageFiltersData,
period_label: string,
};
export type AiUsageFiltersData = {
period: string,
date_from: string,
date_to: string,
label: string,
status: string,
has_active_filters: boolean,
};
export type AiUsageRequestData = {
id: string,
created_at: string,
created_at_full: string,
therapist_name: string,
label: string,
label_display: string,
status: string,
status_display: string,
model: string,
prompt_tokens: number,
completion_tokens: number,
total_tokens: number,
duration_ms: number,
duration_label: string,
};
export type AiUsageSliceData = {
label: string,
value: number,
color: string,
};
export type AiUsageSplitData = {
has_data: boolean,
donut_data: AiUsageSliceData[],
};
export type AiUsageSummaryData = {
request_count: number,
success_count: number,
failed_count: number,
prompt_tokens: number,
completion_tokens: number,
total_tokens: number,
therapist_count: number,
request_trend: string,
request_trend_up: boolean,
token_trend: string,
token_trend_up: boolean,
};
export type AnalyticsCacheData = {
seconds: number,
label: string,
};
export type AnalyticsMetaData = {
summary: string,
cache: AnalyticsCacheData,
plans: NamedOptionData[],
selected_therapist: string,
sections: string[],
};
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
export type AssessmentCategoryNodeData = {
id: string,
key: string,
name: string,
parent_id: string | null,
parent_key: string | null,
sort_order: number,
files_count: number,
children_count: number,
};
export type AssessmentDocumentData = {
id: string,
category_id: string,
category_key: string,
category_path: string[],
title: string,
description: string | null,
file_name: string,
extension: string,
mime_type: string,
file_size: number,
file_size_label: string,
sort_order: number,
previewable: boolean,
updated_at: string | null,
};
export type AssessmentUploadLimitsData = {
extensions: string[],
max_bytes: number,
};
export type AssignedTemplateData = {
id: string,
name: string,
filled: boolean,
filled_at: string | null,
filled_at_label: string | null,
assigned_at: string | null,
assigned_at_label: string | null,
read_only: boolean,
schema: Record<string, any>,
answers: object,
};
export type BadgeData = {
label: string,
variant: string,
};
export type BlockedAppointmentData = {
date: string,
time: string,
patient: string,
};
export type BlockedNumberData = {
id: string,
number: string,
reason: string,
therapist: string | null,
blocked_by: string,
blocked_at: string,
};
export type BlockedNumbersData = {
numbers: BlockedNumberData[],
therapists: NamedOptionData[],
};
export type BlockedRequestData = {
id: string,
date: string,
time: string,
patient: string,
};
export type BlogAuthorData = {
id: string,
name: string,
slug: string,
job_title: string | null,
credentials: string | null,
bio_en: string | null,
bio_ar: string | null,
bio_fr: string | null,
linkedin_url: string | null,
is_active: boolean,
photo_url: string | null,
posts_count: number,
};
export type BlogCategoryData = {
id: string,
name_en: string,
name_ar: string,
name_fr: string,
slug: string,
description_en: string | null,
description_ar: string | null,
description_fr: string | null,
meta_title: string | null,
meta_description: string | null,
is_active: boolean,
sort_order: number,
posts_count: number,
};
export type BlogCategoryOptionData = {
id: string,
name: string,
slug: string,
};
export type BlogInlineImageData = {
id: string,
uuid: string,
alt: string,
caption: string,
preview: string | null,
};
export type BlogMetaData = {
arabic_enabled: boolean,
delete_blocked?: boolean,
delete_message?: string | null,
};
export type BlogPostFormData = {
id: string,
uuid: string,
blog_category_id: string | null,
translations: Record<string, BlogPostTextFormData>,
languages: string[],
reviewer_name: string | null,
reviewer_credentials: string | null,
reviewed_at: string | null,
blog_author_id: string | null,
canonical_url: string | null,
related_post_ids: string[],
trashed: boolean,
hide_from_search: boolean,
status: string,
published_at: string | null,
content_updated_at: string | null,
featured_existing: boolean,
featured_alt: string,
featured_caption: string,
featured_url: string | null,
inline_images: BlogInlineImageData[],
preview_url: string,
};
export type BlogPostFormOptionsData = {
arabic_enabled: boolean,
blog_locales: string[],
categories: BlogCategoryOptionData[],
authors: NamedOptionData[],
related_posts: BlogRelatedOptionData[],
checklist: KeyLabelData[],
host: string,
limits: Record<string, Record<string, number>>,
media_template: string,
};
export type BlogPostRowData = {
id: string,
title: string,
languages: string[],
category: string,
status: string,
trashed: boolean,
published_at: string | null,
updated_at: string | null,
updated_exact: string | null,
thumbnail: string | null,
view_url: string | null,
preview_url: string,
};
export type BlogPostTextFormData = {
title: string,
slug: string,
excerpt: string,
tldr: string,
body: string,
faqs: Record<string, any>[],
meta_title: string,
meta_description: string,
primary_keyword: string,
slug_redirects: boolean,
view_url: string | null,
};
export type BlogRelatedOptionData = {
id: string,
name: string,
url: string | null,
urls: Record<string, string>,
};
export type BookingAcceptChoiceData = {
value: string,
label: string,
hint: string,
needsName: boolean,
needsRelationship: boolean,
needsGuardianName: boolean,
};
export type BookingAcceptDialogData = {
situation: string,
lead: string,
choices: BookingAcceptChoiceData[],
name: string,
guardianName: string,
relationships: ValueLabelData[],
};
export type BookingBlockData = {
id: string,
label: string,
start_date: string | null,
end_date: string | null,
start_time: string | null,
end_time: string | null,
location_id: string | null,
};
export type BookingBlockImpactData = {
appointments: BlockedAppointmentData[],
requests: BlockedRequestData[],
};
export type BookingBlockedNumberData = {
id: string,
hint: string,
blocked_on: string,
everyone: boolean,
};
export type BookingBlocksData = {
blocks: BookingBlockData[],
};
export type BookingChangeTargetData = {
therapistId: string,
locationId: string,
date: string,
time: string,
};
export type BookingCodeData = {
value: string | null,
can_regenerate: boolean,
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
export type BookingEditDetailsData = {
fullName: string | null,
bookingFor: string | null,
options: ValueLabelData[],
date: string | null,
time: string | null,
guardianName: string | null,
guardianNote: string | null,
};
export type BookingFormOptionsData = {
locations: BookingLocationChoiceData[],
default_location_id: string,
requires_clinic_location: boolean,
durations: Record<string, string>,
types: Record<string, string>,
};
export type BookingLinkData = {
url: string,
display: string,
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
export type BookingMonthSourceData = {
key: string,
visits: number,
};
export type BookingMonthStatsData = {
visits: number,
bookings: number,
waiting: number,
declined: number,
conversion: number | null,
sources: BookingMonthSourceData[],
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
export type BookingPageStatusViewData = {
state: string,
tone: string,
text: string,
link_label: string | null,
month_line: string,
month: BookingMonthStatsData,
paused: boolean,
next_available: string | null,
};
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
export type BookingProposalData = {
timeLabel: string,
expiresLabel: string,
sent: boolean,
dispatchAt: string | null,
sentAt: string | null,
expiresAt: string | null,
sentTimeLabel: string | null,
canSendNow: boolean,
canCancel: boolean,
whatsAppUrl: string | null,
manageUrl: string,
};
export type BookingRequestRowData = {
id: string,
key: string,
name: string,
returning: boolean,
typeLabel: string,
dateLabel: string,
timeLabel: string,
duration: number,
durationLabel: string,
locationName: string,
locationDeleted: boolean,
phone: string,
whatsAppUrl: string | null,
callUrl: string | null,
sameTime: number,
sameTimeText: string | null,
blocked: boolean,
blockedText: string | null,
strikes: number,
strikesLabel: string,
timeLeft: string,
expiresSoon: boolean,
conflict: string | null,
conflictText: string | null,
canAccept: boolean,
acceptBlockedReason: string | null,
acceptBlockedText: string | null,
canPropose: boolean,
proposalsSent: number,
proposalsMax: number,
proposalLimitReached: boolean,
proposalLimitText: string | null,
proposal: BookingProposalData | null,
ownerPatientName: string | null,
ownerFileNo: string | null,
ownerHasAccount: boolean,
needsChoice: boolean,
canChoose: boolean,
forText: string | null,
editDetails: BookingEditDetailsData,
limitWarning: string | null,
unresolvable: boolean,
removedFile: boolean,
accept: BookingAcceptDialogData,
messagesPatient: boolean,
};
export type BookingRequestSheetData = {
rows: BookingRequestRowData[],
recent: RecentBookingData[],
untold: UntoldPatientData[],
reasons: ValueLabelData[],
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
export type BookingSettingsData = {
form: BookingSettingsFormData,
link: BookingLinkData,
locations: BookingSettingsLocationData[],
hours: Record<string, object>,
blocks: BookingBlockData[],
blocked_numbers: BookingBlockedNumberData[],
page_status: BookingPageStatusViewData,
};
export type BookingSettingsFormData = {
enabled: boolean,
new_duration_min: number,
returning_duration_min: number,
buffer_min: number,
min_notice_hours: number,
horizon_days: number,
cancel_cutoff_hours: number,
max_upcoming_per_phone: number,
notify_email: boolean,
max_patient_changes: number,
};
export type BookingSettingsLocationData = {
id: string,
name: string,
address: string,
offered: boolean,
capacity: number,
new_duration_min: number | null,
returning_duration_min: number | null,
min_notice_hours: number | null,
daily_cap: number | null,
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
export type BookingStrikesData = {
available: boolean,
strikes: number,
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
export type BriefDiffData = {
has_snapshot: boolean,
groups: Record<string, Record<string, any>[]>,
};
export type BriefHistoryEntryData = {
id: string,
when: string,
can_delete: boolean,
sections: {
heading: string,
body: string,
lines: string[],
}[],
};
export type BriefHistoryItemData = {
id: string,
when: string,
preview: string,
canDelete: boolean,
};
export type BriefUsageData = {
enabled: boolean,
used: number,
limit: number,
percent: number,
};
export type BriefingAppointmentData = {
time_label: string,
patient_name: string,
type_label: string,
status: string,
};
export type BriefingFollowUpData = {
patient_name: string,
case_title: string,
days_since_last_session: number | null,
case_url: string | null,
};
export type BriefingUrlsData = {
appointments: string,
patients: string,
notifications: string,
analysis: string,
income_statement: string,
};
export type BroadcastOptionsData = {
plans: NamedOptionData[],
};
export type BroadcastPreviewData = {
count: number,
};
export type BroadcastUserData = {
id: string,
name: string,
role: string,
phone: string | null,
phone_display: string,
email: string | null,
};
export type CalendarAppointmentDetailData = {
id: string,
patientName: string,
isGuest: boolean,
date: string,
dateLabel: string,
timeHour: string,
timeMinute: string,
timePeriod: string,
timeLabel: string,
timezoneAbbreviation: string,
timezoneLabel: string,
timezoneIana: string,
timezoneFriendlyName: string,
timezoneMismatchNote: string | null,
durationMinutes: number,
type: string,
typeLabel: string,
typeClass: string,
locationType: string,
therapistLocationId: string,
locationLabel: string,
isPrivateLocation: boolean,
isOnlineBooked: boolean,
onlineBookedAt: string | null,
onlinePatientType: OnlinePatientType | null,
statusValue: string,
displayStatusValue: string,
statusLabel: string,
canRevertToScheduled: boolean,
hasStarted: boolean,
remindersEnabled: boolean,
phone: string | null,
phoneDisplay: string | null,
notes: string,
patientKey: string | null,
};
export type CalendarEventData = {
title: string,
start: string,
end: string,
editable: boolean,
startEditable: boolean,
durationEditable: boolean,
className: string,
extendedProps: CalendarEventPropsData,
};
export type CalendarEventPropsData = {
status: string,
duration_minutes: number,
type?: string,
location_type?: string,
appointment_id?: string,
is_guest?: boolean,
online_booked?: boolean,
blocked_number?: boolean,
continues_next_day?: boolean,
detail?: CalendarAppointmentDetailData,
pending_request?: boolean,
held?: boolean,
request_id?: string,
request_key?: string,
};
export type CalendarFeedData = {
events: CalendarEventData[],
labels: CalendarFeedLabelsData,
now: string,
stats: CalendarStatsData,
booking_enabled: boolean,
locations: BookingLocationChoiceData[],
default_location_id: string,
requires_clinic_location: boolean,
durations: Record<string, string>,
types: Record<string, string>,
};
export type CalendarFeedLabelsData = {
onlineBooked: string,
requestStatus: string,
requestHeld: string,
requestOpen: string,
};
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
export type CalendarStatsData = {
today: number,
remaining_week: number,
missed_week: number,
};
export type CaseActivitiesFormData = {
personal: string | null,
work: string | null,
leisure: string | null,
devices: string | null,
};
export type CaseBriefData = {
status: string,
failed_message: string,
can_generate: boolean,
generate_label: string,
generate_busy_label: string,
has_english: boolean,
has_arabic: boolean,
sections_en: Record<string, any>[],
sections_ar: Record<string, any>[],
step_index: number,
at_limit: boolean,
usage: CaseBriefUsageData,
history: BriefHistoryItemData[],
};
export type CaseBriefLimitFiltersData = {
search: string,
status: string,
has_active_filters: boolean,
};
export type CaseBriefLimitListData = {
rows: CaseBriefLimitRowData[],
eligible_therapists: EligibleTherapistData[],
default_limit: number,
max_limit: number,
filters: CaseBriefLimitFiltersData,
};
export type CaseBriefLimitRowData = {
id: string,
therapist_name: string,
therapist_email: string,
used: number,
request_limit: number,
status: string,
status_label: string,
min_limit: number,
};
export type CaseBriefUsageData = {
used: number,
limit: number,
remaining: number,
percent: number,
enabled: boolean,
};
export type CaseDetailData = {
patient_id: string,
case_id: string,
patient_name: string,
title: string,
closed: boolean,
status: string,
status_label: string,
injury_type: string | null,
cause: string | null,
diagnose: string | null,
severity: string | null,
severity_label: string | null,
body_area: string | null,
injury_date: string | null,
injury_date_label: string | null,
end_date: string | null,
end_date_label: string | null,
notes: string | null,
discharge_summary: string | null,
assessment_completed: boolean,
body_areas: string[],
referral: CaseReferralFieldData[],
referral_form: CaseReferralFormData,
activities: CaseLabelledValueData[],
activities_form: CaseActivitiesFormData,
pain_points: PainPointData[],
sessions: CaseSessionCardData[],
pain_progression: PainProgressionData,
physical_exam: CasePhysicalExamData,
assessments: CaseTemplateEntryData[],
assignable_templates: NamedOptionData[],
links: CaseLinksData,
brief_enabled: boolean,
usage: CaseBriefUsageData,
};
export type CaseDocumentData = {
id: string,
file_name: string,
file_name_preview: string,
file_name_truncated: boolean,
category: string | null,
category_preview: string | null,
category_truncated: boolean,
file_type: string,
size: string,
date: string,
};
export type CaseDocumentsData = {
patient_id: string,
patient_name: string,
case_id: string,
title: string,
closed: boolean,
documents: CaseDocumentData[],
};
export type CaseIcfData = {
closed: boolean,
charts: IcfChartData[],
sources: IcfSourceData[],
saved_id: string | null,
};
export type CaseIsncsciData = {
fits: boolean,
closed: boolean,
examiner_name: string,
exams: IsncsciExamData[],
saved_id: string | null,
};
export type CaseLabelledValueData = {
label: string,
value: string | null,
};
export type CaseLinksData = {
profile: string,
documents: string,
patients: string,
};
export type CasePhysicalExamData = {
inspection: string | null,
palpation: string | null,
rom_strength_recorded: boolean,
has_any_data: boolean,
};
export type CaseReferralFieldData = {
label: string,
value: string,
};
export type CaseReferralFormData = {
reffered_by: string | null,
referred_date: string | null,
note: string | null,
pmh: string | null,
family_history: string | null,
general_health_status: string | null,
referral_medication: string | null,
diagnosis: string | null,
};
export type CaseSessionCardData = {
id: string,
date: string | null,
date_label: string,
duration: number | null,
pain_before: number | null,
pain_after: number | null,
case_ordinal: number | null,
};
export type CaseSessionData = {
id: string,
case_ordinal: number | null,
date: string,
date_label: string,
duration: number | null,
pain_before: number | null,
pain_after: number | null,
progression: string | null,
notes: string | null,
feedback: string | null,
treatment: string | null,
closed: boolean,
exercises_without_dose: number,
exercises: SessionExerciseRowData[],
templates: CaseTemplateEntryData[],
assignable_templates: NamedOptionData[],
payment: SessionPaymentData,
};
export type CaseSuggestionsData = {
titles: string[],
causes: string[],
injury_types: string[],
};
export type CaseTabLayoutData = {
hidden: string[],
};
export type CaseTemplateEntryData = {
id: string,
name: string,
filled: boolean,
assigned_at_label: string | null,
filled_at_label: string | null,
};
export type CatalogSeederData = {
key: string,
label: string,
description: string,
confirm_title: string,
confirm_body: string,
button_label: string,
};
export type ChangeBookingData = {
locationId: string,
date: string,
time: string,
};
export type CompanyExpenseData = {
id: string,
category_id: string,
category_name: string,
payee: string,
description: string | null,
description_short: string | null,
amount: string,
amount_label: string,
paid_at: string,
paid_at_label: string,
};
export type CompanyExpenseFiltersData = {
category: string,
preset: string,
date_from: string,
date_to: string,
has_active_filters: boolean,
};
export type CompanyExpenseListData = {
expenses: CompanyExpenseData[],
categories: ExpenseCategoryData[],
filters: CompanyExpenseFiltersData,
};
export type ContactSubmissionDetailData = {
id: string,
name: string,
email: string,
phone: string,
enquiry_type: string,
enquiry_type_badge_variant: string,
subject: string,
message: string,
ip_address: string,
user_agent: string,
submitted_at: string,
};
export type ContactSubmissionRowData = {
id: string,
name: string,
enquiry_type: string,
enquiry_type_badge_variant: string,
subject: string,
};
export type CursorPageMetaData = {
per_page: number,
next_cursor: string | null,
prev_cursor: string | null,
has_more: boolean,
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
export type DailyBriefingViewData = {
greeting: string,
date_label: string,
today_appointment_count: number,
today_appointments: BriefingAppointmentData[],
follow_ups: BriefingFollowUpData[],
follow_up_total: number,
open_case_count: number,
unread_notification_count: number,
upcoming_week_count: number,
missed_week_count: number,
insight_message: string,
month_revenue_formatted: string,
month_expenses_formatted: string,
month_net_formatted: string,
urls: BriefingUrlsData,
};
export type DashboardFollowUpData = {
patient_id: string,
case_id: string,
patient_name: string,
initials: string,
case_title: string | null,
last_session_date: string | null,
days_since_last_session: number | null,
};
export type DashboardNextVisitData = {
time: string,
name: string,
};
export type DashboardRecentPatientData = {
id: string,
name: string,
initials: string,
};
export type DashboardRecentPatientsData = {
has_more: boolean,
rows: DashboardRecentPatientData[],
};
export type DashboardScheduleData = {
has_more: boolean,
next: DashboardNextVisitData | null,
done_for_today: boolean,
rows: DashboardScheduleRowData[],
};
export type DashboardScheduleRowData = {
id: string,
time: string,
name: string,
type_label: string,
status: string,
status_label: string,
};
export type DashboardStatsData = {
today: number,
remaining_week: number,
open_cases: number,
};
export type DocumentUrlData = {
url: string,
};
export type EligibleTherapistData = {
id: string,
label: string,
};
export type ExerciseCatalogData = {
body_areas: OptionData[],
target_muscles: OptionData[],
difficulties: OptionData[],
legacy: Record<string, string>,
not_specified: string,
};
export type ExerciseDocumentData = {
id: string,
url: string,
file_name: string,
file_type: string,
file_size: string,
category: string,
is_image: boolean,
is_pdf: boolean,
};
export type ExerciseDocumentLinkData = {
id: string,
name: string | null,
isImage: boolean,
};
export type ExerciseImportProgressData = {
active: boolean,
percent: number,
processed: number,
total: number,
label: string,
kind: string,
};
export type ExerciseLibraryImportData = {
progress: ExerciseImportProgressData,
body_areas: OptionData[],
target_muscles: OptionData[],
exercises: NamedOptionData[],
};
export type ExerciseUsageOptionData = {
id: string,
label: string,
};
export type ExerciseUsagePaginationData = {
total: number,
per_page: number,
current_page: number,
last_page: number,
from: number | null,
to: number | null,
capped: boolean,
full_total: number,
};
export type ExerciseWipePreviewData = {
count: number,
};
export type ExpenseCategoryData = {
id: string,
name: string,
is_active: boolean,
};
export type ExpenseShareData = {
category: string,
total: number,
};
export type ExpiryNoticeViewData = {
show_plan_grace: boolean,
plan_grace_days_remaining: number,
subscription_path: string,
};
export type GeneralSettingsData = {
maintenance_mode: boolean,
plans_purchase_enabled: boolean,
whatsapp_reminders_enabled: boolean,
login_turnstile_enabled: boolean,
online_booking_enabled: boolean,
};
export type GuardianEditData = {
first_name: string,
last_name: string,
phone: string,
relationship: string,
};
export type HomeGuardianData = {
firstName: string,
};
export type HomeLatestSessionData = {
date: string,
caseId: string,
sessionId: string,
title: string | null,
};
export type HomeNoticeData = {
personKey: string,
patientId: string,
title: string,
message: string,
};
export type HomePersonData = {
key: string,
name: string,
self: boolean,
patientId: string,
};
export type HomeRelationshipData = {
personKey: string,
therapistKey: string,
patientName: string | null,
latest: HomeLatestSessionData | null,
encryptedId: string,
status: string,
therapist: PortalTherapistData,
isActive: boolean,
caseCount: number,
countdownValue: number | null,
countdownUnit: string | null,
expired: boolean,
};
export type HomeStatsData = {
therapists: number,
active: number,
files: number,
};
export type IcfChartData = {
id: string,
chart_date: string,
title: string | null,
notes: string | null,
items: IcfItemData[],
author_name: string | null,
updated_at: string | null,
};
export type IcfItemData = {
id: string,
box: string,
text: string,
qualifier: number | null,
polarity: string | null,
code: string | null,
source: string | null,
};
export type IcfSourceData = {
key: string,
box: string,
value: string,
count: number | null,
};
export type IncomeSeriesPointData = {
label: string,
income: number,
expense: number,
};
export type IncomeStatementViewData = {
period: string,
date_from: string,
date_to: string,
period_label: string,
currency: string,
symbol: string,
lbp_rate: number,
statement: StatementTotalsData,
transactions: StatementTransactionsData,
};
export type IncomeTransactionData = {
id: string,
type: string,
description: string,
category: string | null,
category_id: string,
date: string,
transaction_date: string,
amount: string,
amount_input: string,
};
export type IsncsciExamData = {
id: string,
exam_date: string,
examiner_name: string,
status: string,
scores: {
right: {
motor: Record<string, string>,
light_touch: Record<string, string>,
pin_prick: Record<string, string>,
},
left: {
motor: Record<string, string>,
light_touch: Record<string, string>,
pin_prick: Record<string, string>,
},
},
voluntary_anal_contraction: string | null,
deep_anal_pressure: string | null,
right_lowest_non_key_muscle: string | null,
left_lowest_non_key_muscle: string | null,
comments: string | null,
results: {
classification: {
ASIAImpairmentScale: string,
neurologicalLevelOfInjury: string,
injuryComplete: string,
neurologicalLevels: {
sensoryRight: string,
sensoryLeft: string,
motorRight: string,
motorLeft: string,
},
zoneOfPartialPreservations: {
sensoryRight: string,
sensoryLeft: string,
motorRight: string,
motorLeft: string,
},
},
totals: {
upperExtremity: string,
lowerExtremity: string,
lightTouch: string,
pinPrick: string,
right: {
upperExtremity: string,
lowerExtremity: string,
lightTouch: string,
pinPrick: string,
motor: string,
},
left: {
upperExtremity: string,
lowerExtremity: string,
lightTouch: string,
pinPrick: string,
motor: string,
},
},
} | null,
calculator_version: string | null,
updated_at: string | null,
};
export type KeyLabelData = {
key: string,
label: string,
};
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
export type LocationCoordinatesData = {
latitude: string,
longitude: string,
};
export type LocationPinData = {
pin: LocationCoordinatesData | null,
};
export type MeData = {
name: string,
first_name: string,
initials: string,
email: string | null,
role: string,
panel: string | null,
theme: string | null,
inbox_channel: string,
subscription: MeSubscriptionData | null,
};
export type MeSubscriptionData = {
locked_out: boolean,
in_grace: boolean,
can_use_panel_features: boolean,
};
export type MedicalConditionData = {
id: string,
name: string,
since: string | null,
since_label: string | null,
notes: string | null,
};
export type MedicalDocumentData = {
id: string,
file_name: string,
stem: string,
category: string | null,
file_type: string | null,
size: string,
date: string | null,
};
export type MedicalHistoryData = {
name: string,
sleep_pattern: string | null,
categories: string[],
chronic: MedicalConditionData[],
allergies: MedicalConditionData[],
rehab: RehabHistoryData[],
surgical: SurgeryHistoryData[],
medications: MedicationHistoryData[],
documents: MedicalDocumentData[],
};
export type MedicationHistoryData = {
id: string,
name: string,
dosage: string | null,
frequency: string | null,
start_date: string | null,
end_date: string | null,
start_label: string | null,
end_label: string | null,
};
export type NamedOptionData = {
id: string,
name: string,
};
export type NationalityData = {
iso: string,
name: string,
label: string,
flag: string,
pinned: boolean,
};
export type NextAppointmentData = {
date: string | null,
time: string | null,
};
export type NotificationCountsData = {
total: number,
unread: number,
system: number,
activity: number,
};
export type NotificationDetailData = {
notification: NotificationSummaryData,
downloadUrl: string | null,
actionUrl: string | null,
actionExpired: boolean,
};
export type NotificationInboxData = {
rows: NotificationRowData[],
counts: NotificationCountsData,
globalUnread: number,
};
export type NotificationRowData = {
id: string,
title: string,
preview: string,
from: string,
type: string,
unread: boolean,
createdAt: string,
dateLabel: string,
fullDate: string,
group: string,
exportReady: boolean,
exportFailed: boolean,
};
export type NotificationSettingsData = {
payment_reminder: boolean,
expiry_reminders: boolean,
};
export type NotificationSummaryData = {
id: string,
title: string,
body: string,
subtitle: string,
type: string,
};
export type OnlineAccountData = {
name: string,
role: string,
is_you: boolean,
};
export type OnlinePatientType = 'new' | 'returning';
export type OptionData = {
value: string,
label: string,
};
export type PaginatedDataCollection<TKey, TValue> = LengthAwarePaginator<TKey, TValue>;
export type PainPointData = {
x: number,
y: number,
severity: string,
};
export type PainProgressionData = {
hasChart: boolean,
points: PainProgressionPointData[],
totalSessions: number,
sessionsWithPainData: number,
};
export type PainProgressionPointData = {
label: string,
ordinal: number,
before: number | null,
after: number | null,
progression: string | null,
};
export type PatientAccountData = {
account_type: string,
created_by: string | null,
};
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
export type PatientCapacityData = {
base: number | null,
extra: number,
effective: number | null,
label: string,
};
export type PatientCaseDetailData = {
patientName: string | null,
case: PortalCaseSummaryData,
therapist: PortalCaseTherapistData,
totalSessions: number,
shownSessions: number,
capped: boolean,
latestSession: string | null,
latestSessionIso: string | null,
sessions: PortalCaseSessionData[],
pain: PainProgressionData,
};
export type PatientDeleteCountsData = {
relationship_count: number,
injuries: number,
sessions: number,
patient_documents: number,
injury_documents: number,
session_documents: number,
exercise_documents: number,
form_entries: number,
appointment_schedules: number,
medical_history: number,
medication_history: number,
surgical_history: number,
previous_rehabilitation: number,
guardian_of_others_count: number,
sole_guardian_of_others_count: number,
reminders: number,
notifications: number,
account_activation_tokens: number,
};
export type PatientDeletionData = {
lines: string[],
requires_guardian_ack: boolean,
summary: PatientDeleteCountsData,
};
export type PatientEditData = {
first_name: string,
last_name: string,
middle_name: string,
date_of_birth: string,
gender: string,
email: string,
phone: string,
nationality: string,
blood_type: string,
address: string,
};
export type PatientGuardianData = {
id: string,
name: string,
first_name: string,
last_name: string,
phone: string,
phone_display: string,
relationship: string,
};
export type PatientGuardianLinkData = {
id: string,
name: string,
phone_display: string | null,
email: string | null,
relationship: string,
active_patient_count: number,
has_claimed_account: boolean,
edit: GuardianEditData,
};
export type PatientHomeViewData = {
bookingEnabled: boolean,
people: HomePersonData[],
guardian: HomeGuardianData | null,
notices: HomeNoticeData[],
canBook: boolean,
stats: HomeStatsData,
relationships: HomeRelationshipData[],
};
export type PatientListStatsData = {
caseload: number,
open_cases: number,
closed_cases: number,
pinned_count: number,
pin_limit: number,
};
export type PatientOwnerData = {
id: string | null,
name: string,
};
export type PatientPortalData = {
badge: string,
can_send: boolean,
phone: string,
recipient_label: string,
uses_guardian_phone: boolean,
has_prior_send: boolean,
last_sent: string | null,
guardian: PortalGuardianData | null,
};
export type PatientProfileData = {
patient_id: string,
name: string,
initials: string,
age: string | null,
gender: string | null,
active_cases: number,
total_cases: number,
next_appointment: NextAppointmentData | null,
age_years: number | null,
gender_key: string | null,
date_of_birth: string | null,
health_profile_count: number,
file_no: string | null,
is_clinic_patient: boolean,
is_private_patient: boolean,
reminders_enabled: boolean,
reminders_locked_by: string | null,
can_remove: boolean,
activation: ProfileActivationData,
phone: string | null,
phone_display: string | null,
email: string | null,
links: ProfileLinksData,
cases: ProfileCaseData[],
body_areas: string[],
};
export type PatientProfileViewData = {
ownerName: string,
personKey: string | null,
identities: ProfileIdentityData[],
selectedPatientId: string | null,
selectedUserId: string | null,
form: ProfileFormData,
isGuardian: boolean,
guardedName: string | null,
showPassword: boolean,
guardianLink: boolean,
canEndGuardianAccess: boolean,
remindersEnabled: boolean,
theme: string,
actorPhone: string,
phoneCountries: PhoneCountryData[],
nationalities: NationalityData[],
bloodTypes: string[],
bookingCode: string | null,
support: SupportContactsData,
};
export type PatientSearchHitData = {
encrypted_user_id: string,
full_name: string,
initials: string,
phone: string | null,
phone_display: string | null,
email: string | null,
dob: string | null,
already_mine: boolean,
profile_url: string | null,
};
export type PatientSearchResultData = {
state: PatientSearchState,
results: PatientSearchHitData[],
too_many: boolean,
};
export type PatientSearchState = 'results' | 'toomany' | 'notfound';
export type PatientSessionExercisesData = {
date: string,
dateIso: string | null,
notes: string | null,
feedback: string | null,
treatment: string | null,
exercises: PortalSessionExerciseData[],
};
export type PatientTherapistLinkData = {
id: string | null,
name: string,
type: string | null,
plan: string | null,
file_no: string,
first_visit: string | null,
};
export type PatientsUsageData = {
used: number,
max: number | null,
is_unlimited: boolean,
used_label: string,
max_label: string,
summary_label: string,
percent: number | null,
};
export type PaymentInProgressData = {
collect_url: string,
};
export type PaymentRowData = {
id: string,
therapist_id: string | null,
therapist_name: string,
therapist_name_title: string,
therapist_name_full: string,
therapist_email: string,
therapist_email_title: string,
therapist_initials: string,
plan_name: string,
plan_name_title: string,
plan_name_full: string,
amount: string,
amount_raw: string,
currency: string,
status_label: string,
status_variant: string,
billing_date: string,
invoice_number: string,
invoice_number_title: string,
amount_verified: boolean | null,
};
export type PaymentStatsData = {
total_paid_formatted: string,
paid_count: number,
failed_count: number,
outstanding_count: number,
};
export type PhoneCountryData = {
iso: string,
name: string,
dial: string,
label: string,
example: string,
flag: string,
};
export type PhysioDashboardData = {
greeting: string,
stats: DashboardStatsData,
schedule: DashboardScheduleData,
follow_ups: DashboardFollowUpData[],
recent_patients: DashboardRecentPatientsData,
};
export type PhysioExerciseCardData = {
id: string,
name: string,
video_url: string,
target_munscle: string,
body_area: string,
difficulety_klevel: string,
equipment_needed: string,
is_default: boolean,
is_active: boolean,
is_own: boolean,
can_toggle_active: boolean,
can_edit: boolean,
can_pin: boolean,
is_pinned: boolean,
can_delete: boolean,
library_label: string | null,
library_label_text: string | null,
cover_url: string | null,
};
export type PhysioExerciseDetailData = {
id: string,
name: string,
video_url: string,
target_munscle: string,
body_area: string,
difficulety_klevel: string,
equipment_needed: string,
is_default: boolean,
is_active: boolean,
is_own: boolean,
can_toggle_active: boolean,
can_edit: boolean,
can_pin: boolean,
is_pinned: boolean,
can_delete: boolean,
library_label: string | null,
library_label_text: string | null,
cover_url: string | null,
desc: string,
instructions: string,
body_area_label: string | null,
difficulty_label: string | null,
target_muscle_label: string | null,
instruction_steps: string[],
documents: ExerciseDocumentData[],
legacy: Record<string, string>,
catalog: ExerciseCatalogData,
edit: PhysioExerciseEditData,
};
export type PhysioExerciseEditData = {
name: string,
desc: string,
instructions: string,
video_url: string,
target_munscle: string,
body_area: string,
difficulety_klevel: string,
equipment_needed: string,
is_active: boolean,
};
export type PhysioExerciseUsageData = {
ok: boolean,
rows: PhysioExerciseUsageRowData[],
stats: PhysioExerciseUsageStatsData,
patient_filter_options: ExerciseUsageOptionData[],
injury_filter_options: ExerciseUsageOptionData[],
pagination: ExerciseUsagePaginationData,
};
export type PhysioExerciseUsageRowData = {
id: string,
injury_title: string | null,
injury_body_area: string | null,
patient_name: string,
date: string | null,
date_iso: string | null,
sets: number | null,
reps: number | null,
weight: number | null,
weight_label: string,
duration_seconds: number | null,
duration_label: string,
notes: string | null,
};
export type PhysioExerciseUsageStatsData = {
total: number,
unique_patients: number,
unique_sessions: number,
date_from: string | null,
date_to: string | null,
};
export type PhysioPatientListData = {
rows: PhysioPatientRowData[],
stats: PatientListStatsData,
pin_sort: boolean,
phone_countries: PhoneCountryData[],
};
export type PhysioPatientRowData = {
id: string,
name: string,
initials: string,
phone: string,
email: string | null,
portal_label: string,
portal_variant: string,
has_open_case: boolean,
is_pinned: boolean,
};
export type PhysioPopupsData = {
referral_gift: boolean,
expiry_notice: ExpiryNoticeViewData | null,
daily_briefing_seen_today: boolean,
};
export type PhysioSettingsData = {
section: string,
tabs: SettingsTabData[],
profile: SettingsProfileData,
photo_url: string | null,
initials: string,
currency: string,
lbp_rate: string,
timezone: string,
timezones: Record<string, string>,
storage: SettingsStorageData | null,
locations: SettingsLocationData[],
devices: SettingsDeviceData[],
library_enabled: boolean,
reminders_enabled: boolean,
reminders: SettingsRemindersData | null,
booking_enabled: boolean,
booking_paused: boolean,
phone_countries: PhoneCountryData[],
};
export type PhysioSubscriptionData = {
plans_purchase_enabled: boolean,
subscribe_locked: boolean,
subscribe_locked_message: string,
account: SubscriptionAccountData,
usage: SubscriptionUsageData,
trends: SubscriptionTrendsData,
patient_capacity: PatientCapacityData,
periods: number[],
plans: SubscriptionPlanCardData[],
maximum_yearly_saving: number,
contact_url: string,
whish_flash: WhishFlashData | null,
checkout_mode: string,
};
export type PhysioTemplateCardData = {
id: string,
name: string,
description: string,
is_system: boolean,
is_active: boolean,
publication: string | null,
publication_label: string | null,
icon: string,
action: string,
can_edit: boolean,
};
export type PlanActiveDiscountData = {
label: string,
expiry_date: string | null,
expiry_label: string,
periods: number[],
periods_label: string,
};
export type PlanDetailsMetaData = {
feature_catalog: PlanFeatureCatalogData,
discount_constraints: Record<string, number>,
discount_total: number,
has_active_discount: boolean,
discount_types: OptionData[],
subscriptions: {
total: number,
per_page: number,
current_page: number,
has_more: boolean,
},
};
export type PlanDiscountRowData = {
id: string,
type: string,
type_label: string,
value: string,
is_active: boolean,
status_label: string,
billing_periods: string,
expiry_date: string,
is_expired: boolean,
created_at: string,
};
export type PlanEditData = {
name: string,
price: string,
max_patients: number,
max_storage_gb: number,
desc: string,
is_active: boolean,
has_1_month: boolean,
has_12_month: boolean,
duration_days: number | null,
is_free_trial: boolean,
features: PlanEditFeaturesData,
};
export type PlanEditFeaturesData = {
automation_enabled: boolean,
analytics_exports_enabled: boolean,
document_exports_enabled: boolean,
online_booking_enabled: boolean,
analytics_metrics: string[],
};
export type PlanFeatureCatalogData = {
metrics: KeyLabelData[],
dependency_pairs: string[][],
defaults: PlanEditFeaturesData,
constraints: Record<string, number>,
};
export type PlanFeatureData = {
text: string,
tone: string,
};
export type PlanOptionData = {
id: string,
name: string,
price: number,
durations: number[],
duration_days: number | null,
allows_custom: boolean,
discount: PlanOptionDiscountData | null,
};
export type PlanOptionDiscountData = {
type: string,
value: number,
label: string,
desc: string,
durations: number[],
durations_label: string,
};
export type PlanPeriodData = {
available: boolean,
months: number,
period_label: string,
has_discount: boolean,
discount: PlanPeriodDiscountData | null,
base_total: number,
base_total_label: string,
discounted_total: number,
discounted_total_label: string,
base_display_total: number,
base_display_label: string,
discounted_display_total: number,
discounted_display_label: string,
supporting_price_label: string,
};
export type PlanPeriodDiscountData = {
label: string,
expiry_date: string | null,
expiry_label: string,
};
export type PlanPreviewCardData = {
id: string,
name: string,
desc: string,
monthly_price: number,
monthly_price_label: string,
max_patients: number,
max_storage_mb: number,
max_storage_label: string,
is_active: boolean,
active_discount: PlanActiveDiscountData | null,
periods: Record<string, PlanPeriodData>,
};
export type PlanStateData = {
state: string,
days: number | null,
};
export type PlanSubscriptionRowData = {
therapist_name: string,
therapist_email: string,
plan_name: string,
total_price: string,
discount: string,
created_at: string,
cancelled_at: string,
notes: string,
};
export type PortalCaseSessionData = {
encryptedId: string,
ordinal: number,
date: string,
dateIso: string | null,
durationMinutes: number | null,
exercises: string[],
paid: boolean,
painDot: string,
viewPath: string,
};
export type PortalCaseSummaryData = {
title: string | null,
status: string,
injuryDate: string | null,
injuryDateIso: string | null,
endDate: string | null,
endDateIso: string | null,
};
export type PortalCaseTherapistData = {
name: string | null,
encryptedPatientId: string,
};
export type PortalGuardianData = {
name: string,
relationship: string | null,
phone_display: string | null,
};
export type PortalSessionExerciseData = {
name: string | null,
sets: number | null,
reps: number | null,
durationSeconds: number | null,
weight: string | null,
equipment: string | null,
notes: string | null,
videoUrl: string | null,
documents: ExerciseDocumentLinkData[],
};
export type PortalTherapistData = {
name: string | null,
type: string | null,
phone: string | null,
phoneDisplay: string | null,
email: string | null,
};
export type ProfileActivationData = {
can_send: boolean,
can_resend: boolean,
phone: string,
};
export type ProfileCaseAssessment = 'done' | 'pending';
export type ProfileCaseData = {
id: string,
title: string,
cause: string | null,
body_area: string | null,
severity: string | null,
status: string,
injury_date: string | null,
end_date: string | null,
diagnose: string | null,
injury_type: string | null,
notes: string | null,
discharge_summary: string | null,
assessment: ProfileCaseAssessment,
closed: boolean,
href: string,
};
export type ProfileFileData = {
id: string,
kind: string,
name: string,
category: string | null,
size: string,
date: string,
can_delete: boolean,
};
export type ProfileFileGroupData = {
key: string,
title: string,
open: boolean,
files: ProfileFileData[],
};
export type ProfileFormData = {
firstName: string,
lastName: string,
middleName: string,
dateOfBirth: string,
gender: string,
phone: string,
email: string,
nationality: string | null,
bloodType: string,
address: string,
};
export type ProfileIdentityData = {
patientId: string,
userId: string,
name: string | null,
initials: string,
personKey: string,
selected: boolean,
isSelf: boolean,
};
export type ProfileLinksData = {
appointments: string,
patients: string,
};
export type RecentBookingData = {
name: string,
returning: boolean,
typeLabel: string,
dateLabel: string,
timeLabel: string,
locationName: string,
};
export type RecentPatientRowData = {
id: string,
name: string,
initials: string,
file_no: string | null,
};
export type RehabHistoryData = {
id: string,
condition: string,
treatment_type: string | null,
duration: string | null,
clinic: string | null,
notes: string | null,
};
export type ReminderFilterData = {
value: string,
count: number | null,
active: boolean,
tone: string | null,
};
export type ReminderPageMetaData = {
current_page: number,
last_page: number,
per_page: number,
total: number,
from: number | null,
to: number | null,
};
export type ReminderPreviewData = {
sample_date: string,
sample_time: string,
sample_date_ar: string,
sample_time_ar: string,
therapist_name: string,
locations: ReminderPreviewLocationData[],
};
export type ReminderPreviewLocationData = {
id: string,
name: string,
location_line: string,
phone_line: string,
};
export type ReminderRangeOptionData = {
value: string,
active: boolean,
};
export type ReminderRowData = {
key: string,
patient_name: string,
patient_id: string | null,
appointment: string,
appointment_time: string,
location: string,
label: string,
hint: string | null,
steps: ReminderStepData[],
progress: number,
latest_event: string | null,
day_key: string | null,
day_label: string | null,
sends_at: string | null,
};
export type ReminderStepData = {
key: string,
label: string,
reached: boolean,
time: string | null,
problem: boolean,
waiting: boolean,
};
export type RemindersLockedData = {
locked: boolean,
upgrade_plan: string | null,
};
export type RemindersPageData = {
locked: boolean,
paused: boolean,
tab: string,
status: string,
range: string | null,
rows: ReminderRowData[],
meta: ReminderPageMetaData,
filters: ReminderFilterData[],
ranges: ReminderRangeOptionData[],
range_limited: boolean,
empty_state: string,
};
export type RowPageData = {
data: Record<string, any>[],
meta: {
total: number,
per_page: number,
current_page: number,
last_page: number,
},
};
export type SessionExerciseRowData = {
id: string,
exercise_id: string | null,
name: string,
body_area: string | null,
sets: number | null,
reps: number | null,
weight: number | null,
duration_seconds: number | null,
times_per_day: number | null,
days_per_week: number | null,
side: string | null,
equipment: string | null,
notes: string | null,
is_homework: boolean,
has_dose: boolean,
};
export type SessionPaymentData = {
total: string,
count: number,
};
export type SettingsDeviceData = {
id: string,
label: string,
is_current: boolean,
is_revocable: boolean,
};
export type SettingsDevicesData = {
devices: SettingsDeviceData[],
};
export type SettingsLocationData = {
id: string,
name: string,
address: string,
phone: string,
maps_url: string,
latitude: string,
longitude: string,
is_default: boolean,
map_url: string | null,
};
export type SettingsLocationsData = {
locations: SettingsLocationData[],
};
export type SettingsProfileData = {
first_name: string,
middle_name: string,
last_name: string,
email: string,
phone: string,
gender: string,
};
export type SettingsRemindersData = {
mode: string,
time: string,
display_name: string,
timezone_label: string,
preview: ReminderPreviewData,
};
export type SettingsStorageData = {
used_label: string,
used_percent: number,
status: string,
used_compact: string,
file_count: number,
remaining_label: string,
};
export type SettingsTabData = {
key: string,
label: string,
hint: string,
};
export type StatementTotalsData = {
totalRevenue: number,
totalExpenses: number,
netProfit: number,
marginPercent: number,
expenseBreakdown: ExpenseShareData[],
series: IncomeSeriesPointData[],
revenue: string,
expenses: string,
profit: string,
};
export type StatementTransactionsData = {
total: number,
meta: CursorPageMetaData,
rows: IncomeTransactionData[],
};
export type StorageOverviewData = {
total_used_label: string,
total_therapists: number,
near_limit_count: number,
at_limit_count: number,
therapists: StorageRowData[],
};
export type StorageRowData = {
id: string,
name: string,
initial: string,
email: string | null,
file_count: number,
used_label: string,
quota_label: string,
used_percent: number,
used_percent_label: string,
status: string,
};
export type StorageUsageData = {
used_bytes: number,
max_mb: number | null,
is_unlimited: boolean,
used_label: string,
max_label: string,
summary_label: string,
percent: number | null,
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
export type SubjectiveFormData = {
first_name: string,
middle_name: string,
last_name: string,
date_of_birth: string,
gender: string,
phone: string,
email: string,
nationality: string,
address: string,
emergency_contact_name: string,
emergency_contact_relation: string,
family_tel: string,
insurance_provider: string,
insurance_holder_name: string,
insurance_phone: string,
profession: string,
educational_level: string,
marital_status: string,
nb_children: number | null,
mother_name: string,
father_name: string,
first_visit_date: string,
workplace: string,
work_phone: string,
clinical_note: string,
};
export type SubjectiveHandoffAnswerData = {
handoff: SubjectiveHandoffData,
saved: boolean,
requires_handoff_confirmation: boolean,
};
export type SubjectiveHandoffData = {
guardian_name: string | null,
relationship: string,
patient_name: string | null,
};
export type SubjectiveInfoData = {
patient_id: string,
reports_access: SubjectiveReportsAccessData,
name: string,
initials: string,
age: string | null,
gender: string | null,
active_cases: number,
total_cases: number,
next_appointment: NextAppointmentData | null,
nationality: string | null,
links: SubjectiveLinksData,
form: SubjectiveFormData,
blood_type: string,
phone_countries: PhoneCountryData[],
nationalities: NationalityData[],
editable: string[],
lock_reason: string,
saved?: boolean,
requires_handoff_confirmation?: boolean,
warning?: string | null,
};
export type SubjectiveLinksData = {
profile: string,
appointments: string,
};
export type SubjectiveReportsAccessData = {
label: string,
can_resend: boolean,
};
export type SubscriptionAccountData = {
has_active_subscription: boolean,
subscription_ends_at: string | null,
subscription_ends_at_label: string | null,
days_remaining: number | null,
can_cancel_subscription: boolean,
is_cancelled_grace_period: boolean,
cancellation_grace_ends_at_label: string,
renewal_opens_at_label: string | null,
renewal_opens_at_time_label: string | null,
admin_granted: boolean,
current_plan_id: string | null,
current_plan_name: string | null,
current_plan: SubscriptionCurrentPlanData | null,
};
export type SubscriptionCheckoutData = {
thank_you: SubscriptionThankYouData,
};
export type SubscriptionCurrentPlanData = {
plan_name: string,
duration_months: number | null,
duration_label: string,
total_price_label: string,
display_price_label: string,
supporting_price_label: string,
status_label: string,
registered_at_label: string,
max_patients: number | null,
max_storage_label: string | null,
};
export type SubscriptionHistoryData = {
rows: SubscriptionHistoryRowData[],
total: number,
history_total: number,
dates: OptionData[],
meta: {
total: number,
per_page: number,
current_page: number,
last_page: number,
},
};
export type SubscriptionHistoryRowData = {
id: string,
record_type: string,
plan_name: TextWithTitleData,
duration: string,
total_price: string,
discount: TextWithTitleData,
cancelled_at?: string,
notes: TextWithTitleData,
status_label: string,
status_variant: string,
has_notes: boolean,
notes_full: string,
created_at: string,
date_label: string | null,
time_label: string | null,
receipt_url: string | null,
};
export type SubscriptionPlanCardData = {
id: string,
name: string,
desc: string,
tier: string,
monthly_price: number,
monthly_price_label: string,
max_patients: number,
max_storage_mb: number,
max_storage_label: string,
is_active: boolean,
is_current: boolean,
new_ends_at: Record<string, string>,
adds_to_current_end: boolean,
periods: Record<string, PlanPeriodData>,
active_discount: PlanActiveDiscountData | null,
features: PlanFeatureData[],
};
export type SubscriptionPlanDetailsData = {
id: string,
name: string,
price_label: string,
is_active: boolean,
max_patients: number,
storage_label: string,
billing_periods: string,
desc: string,
can_delete: boolean,
edit: PlanEditData,
subscriptions: PlanSubscriptionRowData[],
discounts: PlanDiscountRowData[],
meta: PlanDetailsMetaData,
};
export type SubscriptionPlanListMetaData = {
has_any: boolean,
feature_catalog: PlanFeatureCatalogData,
};
export type SubscriptionPlanPreviewData = {
periods: number[],
plans: PlanPreviewCardData[],
};
export type SubscriptionThankYouData = {
planName: string,
periodLabel: string,
totalLabel: string,
endsAtLabel: string,
};
export type SubscriptionTrendsData = {
from: string,
to: string,
patients: UsageTrendData,
storage: UsageTrendData,
};
export type SubscriptionUsageData = {
patients: PatientsUsageData,
storage: StorageUsageData,
};
export type SupportContactsData = {
whatsapp: string | null,
email: string | null,
};
export type SurgeryHistoryData = {
id: string,
name: string,
date: string | null,
date_label: string | null,
hospital: string | null,
surgeon: string | null,
notes: string | null,
};
export type SystemErrorRowData = {
id: string,
datetime_full: string,
url: string,
url_preview: string,
user: string,
message_stack_trace: string,
preview: string,
};
export type TemplateEditorData = {
id: string | null,
read_only: boolean,
can_save_draft: boolean,
status: string,
status_label: string,
newTemplate_name: string,
newTemplate_desc: string | null,
newTemplate_appliesToCase: boolean,
newTemplate_appliesToSession: boolean,
newTemplate_allowsRepeat: boolean,
newTemplate_fields: Record<string, any>[],
locked_field_ids: number[],
empty_field: Record<string, any>,
type_options: OptionData[],
option_types: string[],
scale_type: string,
section_type: string,
scale_min: number,
scale_max: number,
preview: Record<string, any>,
links: TemplateEditorLinksData,
};
export type TemplateEditorLinksData = {
library: string,
};
export type TemplateFieldBuilderData = {
empty_field: Record<string, any>,
type_options: OptionData[],
option_types: string[],
scale_type: string,
section_type: string,
scale_min: number,
scale_max: number,
};
export type TemplateQuestionSummaryViewData = {
number: number,
label: string,
type_label: string,
response_count: number,
deactivated: boolean,
kind: string,
buckets: {
label: string,
count: number,
percent: number,
}[],
average: string | null,
minimum: string | null,
maximum: string | null,
samples: {
patient: string,
value: string,
}[],
sample_total: number,
};
export type TemplateResponsesData = {
collecting: boolean,
total: number,
filled: number,
first_entry_id: string | null,
questions: TemplateQuestionSummaryViewData[],
};
export type TemplateSubmissionData = {
id: string,
patient: string,
context: string,
filled_at: string | null,
index: number | null,
total: number | null,
previous_id: string | null,
next_id: string | null,
lines: TemplateSubmissionLineData[],
};
export type TemplateSubmissionLineData = {
kind: string,
label: string,
value: string,
deactivated: boolean,
};
export type TextWithTitleData = {
text: string,
title: string,
};
export type TherapistActivityData = {
activation: number,
reminders: number,
total: number,
period_label: string,
};
export type TherapistCaseData = {
encryptedId: string,
title: string | null,
status: string,
injuryDate: string | null,
endDate: string | null,
sessionCount: number,
latestSessionDate: string | null,
};
export type TherapistDetailData = {
patientName: string | null,
pageTitle: string | null,
therapist: PortalTherapistData,
fileNo: string | null,
isActive: boolean,
cases: TherapistCaseData[],
};
export type TherapistEditData = {
first_name: string | null,
middle_name: string,
last_name: string | null,
email: string | null,
phone: string | null,
date_of_birth: string | null,
type: string | null,
license_nb: string | null,
clinic_address: string | null,
};
export type TherapistExportStatusViewData = {
status: string | null,
progress_percent: number | null,
current_step: string | null,
patients_processed: number | null,
total_patients: number | null,
eta_seconds: number | null,
};
export type TherapistFormOptionsData = {
plans: PlanOptionData[],
phone_countries: PhoneCountryData[],
};
export type TherapistOptionData = {
id: string,
name: string,
type: string | null,
email: string | null,
phone: string | null,
};
export type TherapistQuotaData = {
total_patients: number,
max_patients: number | null,
plan_max_patients: number | null,
plan_max_patients_unlimited: boolean,
extra_patients: number,
patient_limit_breakdown: string,
remaining_patients_label: string,
limits: RowPageData,
};
export type TherapistRowData = {
id: string,
name: string,
initials: string,
type: string,
phone_display: string,
email: string,
subscription: BadgeData,
plan_state: PlanStateData,
is_active: boolean,
};
export type TherapistStorageData = {
used_bytes: number,
quota_mb: number,
quota_bytes: number,
file_count: number,
used_percent: number,
usage_label: string,
quota_label: string,
used_label: string,
status: string,
remaining_label: string,
};
export type TherapistSubscriptionsData = {
plan: string,
status: string,
renewal_date: string,
ends_at: string,
ends_at_human: string,
days_remaining: number | null,
ends_state: string,
end_date_changes: Record<string, any>[],
history: RowPageData,
validity_days: RowPageData,
};
export type TransactionCategoriesData = {
type: string,
rows: TransactionCategoryRowData[],
};
export type TransactionCategoryRowData = {
id: string,
name: string,
isSystem: boolean,
transactionCount: number,
};
export type UntoldPatientData = {
id: string,
name: string,
kind: string,
dateLabel: string,
timeLabel: string,
locationName: string,
whatsAppUrl: string | null,
};
export type UsageTrendData = {
labels: string[],
values: number[],
has_data: boolean,
};
export type ValueLabelData = {
value: string,
label: string,
};
export type WhishConfigData = {
enabled: boolean,
configured: boolean,
base_url: string,
website_url: string,
public_base_url: string,
currency: string,
success_callback_example: string,
};
export type WhishEventData = {
at: string,
type: string,
payload_json: string,
};
export type WhishFlashData = {
type: string,
message: string,
};
export type WhishIntentData = {
external_id: string,
summary: string,
last_error: string,
};
export type WhishIntentDetailData = {
external_id: string,
status: string,
purpose: string,
amount_label: string,
collect_url: string,
last_error: string,
payer_phone: string,
linked_records: string,
events: WhishEventData[],
amount_verified: boolean | null,
needs_review: boolean,
can_apply: boolean,
provider_response_json: string,
};
export type WhishPayPageData = {
config: WhishConfigData,
flash: WhishFlashData | null,
intents: WhishIntentData[],
review: WhishIntentData[],
selected: WhishIntentDetailData | null,
};
