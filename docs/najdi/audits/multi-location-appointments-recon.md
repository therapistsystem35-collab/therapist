# TheraLink Multi-Location Appointments & Reminders Recon

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

Date: 2026-08-30
Scope: Recon only. No application code, migrations, or config were changed.

## Executive Summary

Current code supports only a binary appointment `location_type` enum (`clinic` or `private`). There is no `therapist_locations` table, no `therapist_location_id` on `appointment_schedules`, and no existing per-location address/phone model anywhere in the current schema.

The current therapist contact model is singleton:

- Therapist phone lives on `users.phone`.
- Therapist clinic address lives on `therapist_profiles.clinic_address`.
- Physio Settings updates only the auth `users` row, not `therapist_profiles.clinic_address`.

The current WhatsApp appointment reminder send path does not populate Twilio template variables `{{4}}` or `{{5}}` at all. It sends only variables `1`-`3` and chooses between the clinic/private template SIDs using `appointment_schedules.location_type`.

## 1. Settings Panel (Physio)

### File / class map

- `app/Filament/Physio/Pages/Settings.php`
  - Custom Filament page class: `App\Filament\Physio\Pages\Settings`
- `resources/views/filament/physio/pages/settings.blade.php`
  - Blade view that renders the tabs and forms
- `app/Providers/Filament/PhysioPanelProvider.php`
  - Registers/discovers the page in the Physio panel
  - User menu links to `Settings::getUrl(['section' => 'account'], panel: 'physio')`
- `app/Domains/Users/Actions/UpdateAuthenticatedUserProfileAction.php`
  - Persists Profile-tab edits to the auth `users` row

### Current structure

This is a single Filament `Page`, not multiple resources/pages.

- `Settings.php` extends `Filament\Pages\Page`.
- The page uses one Blade view with Alpine-controlled tab state.
- Tabs are not registered as Filament tabs/components; they are a local Blade array:
  - `profile`
  - `security`

### How tabs are registered today

Inside `resources/views/filament/physio/pages/settings.blade.php`, tabs are defined inline:

- `$tabs = ['profile' => 'Profile', 'security' => 'Security']`
- `activeTab` defaults to `'profile'`
- Content sections are conditionally shown with `x-show`

### Implication for a future "Appointment" tab

Following the current pattern, a new Appointment tab would mean:

- Add a new key to the `$tabs` array in the Blade view.
- Add a new `x-show="activeTab === 'appointment'"` panel.
- Add matching public properties / save methods to `Settings.php` if the tab is editable.

There is no existing tab abstraction layer to extend.

### Important note

`PhysioPanelProvider` links to `Settings::getUrl(['section' => 'account'], panel: 'physio')`, but the current `Settings` page does not read or apply any `section` query parameter. The page always boots with `activeTab: 'profile'`.

## 2. Appointment Creation Flow

### File / class map

Main appointments page flow:

- `app/Filament/Physio/Pages/Appointments.php`
  - Main Physio appointments page
  - `saveAppointment()` validates and dispatches create/update actions
- `resources/views/filament/physio/pages/appointments.blade.php`
  - Page shell
- `resources/views/filament/physio/pages/partials/appointment-form-modal.blade.php`
  - "New appointment" / "Edit appointment" modal

Patient-profile inline booking flow:

- `app/Filament/Physio/Patients/Pages/PatientProfile.php`
  - Uses booking concern
- `app/Filament/Physio/Patients/Concerns/ManagesPatientAppointmentBooking.php`
  - `saveBooking()` validates and creates appointment for the current patient
- `resources/views/filament/physio/patients/partials/booking-appointment-form-modal.blade.php`
  - Patient-profile "New appointment" modal

Persistence flow:

- `app/Domains/Appointments/Actions/CreateAppointmentAction.php`
- `app/Domains/Appointments/Services/AppointmentService.php`
- `app/Domains/Appointments/Repositories/AppointmentRepository.php`
- `app/Providers/AppointmentServiceProvider.php`

### Current UI shape

There are two create flows:

1. Main `/physio-dashboard/appointments` modal
   - Can create either:
     - linked patient appointment (`selectedPatientId`)
     - walk-in appointment (`guest_patient_name`)
2. Patient profile inline modal
   - Patient is pre-filled
   - No walk-in path

Both expose a Clinic/Private toggle only. Neither flow has any location picker or location record lookup.

### Current validation rules for Clinic/Private toggle

Main appointments page:

- `Appointments::saveAppointment()` validates:
  - `'newLocationType' => ['required', 'in:' . implode(',', AppointmentLocationType::values())]`

Patient profile booking:

- `ManagesPatientAppointmentBooking::saveBooking()` validates:
  - `'bookingLocationType' => ['required', 'in:' . implode(',', AppointmentLocationType::values())]`

Enum source:

- `app/Domains/Appointments/Enums/AppointmentLocationType.php`
  - `clinic`
  - `private`

### Underlying persistence path

Create path:

1. Livewire page/concern builds `CreateAppointmentData`
2. `CreateAppointmentAction::execute()`
3. `AppointmentService::create()`
4. `AppointmentRepository::create()`
5. Insert into `appointment_schedules`
6. `AppointmentReminderService::arm()` is called after persistence

### What is persisted today

`AppointmentService::create()` writes:

- `therapist_id`
- `patient_id`
- `guest_patient_name`
- `injury_id`
- `date`
- `time`
- `duration`
- `type`
- `location_type`
- `notes`

No `therapist_location_id` is written because none exists in the DTO, service, repository, or schema.

## 3. Current Exact Schema

### `appointment_schedules`

Current schema comes from:

- `database/migrations/2026_04_29_000033_create_appointment_schedules_table.php`
- `database/migrations/2026_07_22_000001_add_reminder_state_to_appointment_schedules_table.php`
- `database/migrations/2026_07_27_000003_add_location_type_to_appointment_schedules_table.php`

Current columns:

- `id`
- `therapist_id` FK -> `users.id`
- `patient_id` nullable FK -> `patients.id`
- `guest_patient_name` nullable
- `injury_id` nullable FK -> `injuries.id`
- `date`
- `time`
- `duration`
- `type`
- `location_type` default `'clinic'`
- `status` default `'scheduled'`
- `notes` nullable
- `workout_session_id` nullable FK -> `workout_sessions.id`
- `close_job_id` nullable
- `reminder_job_id` nullable
- `reminder_sent_at` nullable timestamp
- `created_at`
- `updated_at`

Indexes:

- `(therapist_id, date)`
- `(therapist_id, status)`
- `(date, time, status)`
- `(patient_id)`

Confirmed absent:

- No `therapist_location_id`
- No address field
- No phone field

### Therapist contact/location-related schema

`users` table:

- `phone` exists on `users`
- `address` exists on `users`

`therapist_profiles` current schema comes from:

- `database/migrations/2026_04_29_000001_create_therapist_profiles_table.php`
- `database/migrations/2026_07_23_120001_add_expiry_popup_tracking_to_therapist_profiles.php`
- `database/migrations/2026_07_23_180001_add_referral_gift_popup_tracking_to_therapist_profiles.php`
- `database/migrations/2026_08_23_120002_add_panel_theme_to_therapist_profiles_table.php`

Current columns:

- `id`
- `user_id` unique FK -> `users.id`
- `type`
- `license_nb` nullable
- `clinic_address` nullable
- `storage_used_bytes`
- `currency`
- `lbp_rate`
- `panel_theme`
- `subscription_ends_at` nullable
- `plan_expiry_popup_acknowledged_at` nullable
- `referral_gift_granted_at` nullable
- `referral_gift_popup_acknowledged_at` nullable
- `max_patients` nullable
- `max_storage` nullable
- `created_at`
- `updated_at`

Confirmed absent:

- No `phone` column on `therapist_profiles`
- No location name field
- No second clinic address field
- No `therapist_locations` table

### Phone ownership answer

Confirmed from code: contact phone currently belongs once per therapist, not per location.

Evidence:

- `users.phone` is the therapist phone field in schema.
- `therapist_profiles` has no phone column.
- `tests/Unit/Domains/Users/UserPhoneTest.php` explicitly asserts `therapist_profiles` does not contain a `phone` column.
- Physio Settings `saveProfile()` writes to the authenticated `users` row only.

So the current codebase precedent is:

- one therapist phone
- one therapist clinic address
- no per-location phone/address model

## 4. Therapist Location Data Model Status

### Current state

No `therapist_locations` table exists in the current codebase.

I found no:

- migration
- model
- repository
- relation
- Filament page
- enum
- FK reference

for `therapist_locations` or `therapist_location_id`.

### Default location semantics today

Current code assumes a singleton clinic concept in two ways:

1. Appointment location is only a binary enum (`clinic` vs `private`)
2. Therapist clinic address is a single scalar field: `therapist_profiles.clinic_address`

There is no existing concept of:

- default clinic record
- selected clinic per appointment
- shared clinic entity across therapists

So introducing `is_default` would be new behavior rather than extending an existing default-record concept.

### Proposed schema options for Phase 2

Option A, recommended:

- New table `therapist_locations`
  - `id`
  - `therapist_profile_id` FK -> `therapist_profiles.id`
  - `name` or `label`
  - `address`
  - `phone` nullable
  - `is_default` boolean
  - timestamps
- New nullable FK on `appointment_schedules`
  - `therapist_location_id`

Behavior:

- Required only when `location_type = clinic`
- Must be null when `location_type = private`
- One default location per therapist profile

Option B, not recommended:

- Keep single `users.phone`
- Move only addresses into `therapist_locations`

Why weaker:

- Conflicts with the request that each clinic can have its own phone
- Leaves reminder `{{5}}` sourcing half-singleton, half-per-location

Option C, transitional compatibility note:

- Backfill first location from existing singleton data:
  - address from `therapist_profiles.clinic_address`
  - phone from `users.phone`

This looks like the cleanest migration path because it preserves the current therapist-wide defaults as the initial default location.

## 5. Twilio Reminder Send Path

### File / class map

- `app/Domains/Appointments/Services/AppointmentReminderService.php`
  - Main arming/sending logic
- `app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php`
  - Resolves clinic/private Content Template SID
- `app/Domains/Appointments/Repositories/AppointmentReminderRepository.php`
  - Loads appointment/patient/guardian context
- `app/Domains/Appointments/Services/AppointmentReminderRecipientResolver.php`
  - Resolves patient/guardian phone recipient
- `app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php`
  - Queue job with retries/backoff
- `app/Domains/Appointments/Actions/SendAppointmentReminderAction.php`
- `app/Domains/Appointments/Actions/RecordAppointmentReminderFinalFailureAction.php`
- `app/Domains/Automation/Channels/WhatsAppChannel.php`
  - Twilio API send wrapper
- `config/services.php`
  - Twilio Content Template config keys

### How template choice works

`AppointmentReminderTemplateResolver::resolveMetadata()` uses `appointment->location_type`:

- `clinic` -> config key `services.twilio.whatsapp_appointment_reminder_template`
  - template name `theralink_appointment_reminder`
- `private` -> config key `services.twilio.whatsapp_appointment_reminder_private_template`
  - template name `theralink_appointment_reminder_private`

So the template decision is driven directly by `appointment_schedules.location_type`.

### Confirmed Content Template SIDs in current code/tests

The code reads from env/config, but test fixtures document the expected SIDs:

- Clinic template `theralink_appointment_reminder`
  - SID `HXfea8bae2f376b88e6c789c5d7b207e7a`
- Private template `theralink_appointment_reminder_private`
  - SID `HX9d4f143b8247ede750a24492396b45ab`

Config keys:

- `services.twilio.whatsapp_appointment_reminder_template`
  - env `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID`
- `services.twilio.whatsapp_appointment_reminder_private_template`
  - env `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID`

### How variables are sourced today

Current send call in `AppointmentReminderService::send()` sends only:

- `1` => recipient name
- `2` => appointment time
- `3` => therapist full name, fallback `'Therapist'`

It does not send `4` or `5`.

So:

- `{{4}}` location is not dynamically sourced in current application code
- `{{5}}` phone is not dynamically sourced in current application code
- they are also not hardcoded in the current send payload

This means either:

- the active Twilio template now only uses `{{1}}-{{3}}`, or
- Twilio-side template placeholders `{{4}}/{{5}}` exist but are not being populated by current code

From the codebase alone, there is no application-side source for `{{4}}/{{5}}` today.

### Where recipient phone comes from

Reminder recipient phone is not therapist/location phone. It is the destination patient/guardian phone:

- patient `users.phone` if present and valid
- otherwise first active guardian `users.phone`

This is resolved in `AppointmentReminderRecipientResolver`.

### PHI / logging / redaction touchpoints

Audit log path:

- `AppointmentReminderService` writes audit events:
  - `reminder.skipped_feature_gate`
  - `reminder.skipped_subscription_lockout`
  - `reminder.skipped_less_than_24h`
  - `reminder.armed`
  - `reminder.skipped_no_contact`
  - `reminder.skipped_whatsapp_reminders_disabled`
  - `reminder.sent`
  - `reminder.failed_final`

Current audit payloads include operational metadata such as:

- `appointment_id`
- `trigger`
- `template`
- `content_sid`
- `location_type`
- `attempt`
- `recipient_kind`

They do not log raw patient phone or patient name in these reminder audit payloads.

Redaction touchpoints:

- `AppointmentReminderService::recordFinalFailure()`
  - masks exception text via `LogRedactor::maskSensitiveSubstrings()`
- `SendAppointmentReminderJob::writeLog()`
  - masks failure text before framework logging
- `WhatsAppChannel::send()`
  - on Twilio failure writes `whatsapp.send_failed` to LogBull
  - masks Twilio exception message via `LogRedactor::maskSensitiveSubstrings()`

LogBull touchpoint:

- `WhatsAppChannel` writes directly to `logbull` only on Twilio exception

### Important gap for Phase 2

If location address/phone are added to reminder variables, they will become new PHI/PII-bearing fields in the send path. Current audit/log payloads do not store them, which is good, but any new debugging/auditing added in Phase 2 should avoid logging raw location phone or appointment-rendered message text.

## 6. Message Preview Requirement

### Current state

I found no appointment-reminder-specific preview renderer in the current codebase.

What does exist:

- Generic physio form-template preview infrastructure:
  - `resources/views/filament/physio/templates/partials/template-preview-body.blade.php`
  - related template preview pages/components

What I did not find:

- no Blade partial that renders the WhatsApp appointment reminder body
- no Livewire component shared with Twilio reminder configuration
- no appointment reminder preview page/modal

Conclusion:

The preview visible in the Twilio console appears to be Twilio-side only, not backed by a reusable in-app preview renderer today.

For Phase 2, preview work would be net-new application UI unless the team wants only operational verification in Twilio.

## 7. Multi-Panel / Tenancy Check

### Confirmed user/profile mapping

Current model is effectively 1:1 between Physio panel user and therapist profile:

- `users.role = therapist`
- `users.id` has one `therapist_profiles.user_id`
- `therapist_profiles.user_id` is unique
- `User::therapistProfile()` is a `hasOne`
- `User::isPhysioTherapist()` requires:
  - role `therapist`
  - `therapistProfile.type === Physical Therapist`

### Appointment ownership model

Appointments are owned by therapist user ID, not therapist profile ID:

- `appointment_schedules.therapist_id` -> `users.id`

Patients are also scoped by therapist user ID:

- `patients.therapist_id` -> `users.id`

### Conclusion

Current code does not model "multiple therapists sharing one clinic" anywhere in the appointment/reminder path. The safest interpretation for this feature is exactly the one in the brief:

- one therapist user
- one therapist profile
- many future therapist-owned locations

## 8. Typo-Column / Naming Collision Risk

Confirmed legacy typo-style column nearby:

- `patients.family_tel`
- also legacy spellings like `reffered_by`

But I found no therapist-side typo columns that would collide with proposed multi-location fields such as:

- `therapist_location_id`
- `location_phone`
- `location_address`
- `is_default`

The new fields would be introduced into a clean namespace.

Main naming caution is semantic, not typo-related:

- current singleton `therapist_profiles.clinic_address`
- current singleton `users.phone`

These should be treated as legacy source fields for migration/backfill rather than left as competing long-term sources of truth once multi-location is introduced.

## 9. Phase 2 Concrete Implementation Steps

1. Add a new therapist-owned locations model and table, preferably `therapist_locations` keyed to `therapist_profiles.id`, with name/address/phone/is_default.

2. Add nullable `appointment_schedules.therapist_location_id` and enforce:
   - required when `location_type = clinic`
   - null when `location_type = private`

3. Backfill one default location per therapist from current singleton fields:
   - `therapist_profiles.clinic_address`
   - `users.phone`

4. Extend both appointment create surfaces:
   - main `Appointments` page modal
   - patient-profile booking modal
   so clinic appointments show a location picker only when the therapist has more than one location.

5. Extend appointment edit flow with the same clinic-location selection rule and ensure old appointments without a location remain editable/migratable.

6. Add a new Physio Settings "Appointment" tab on the existing custom Settings page pattern, and manage therapist locations there rather than creating a separate resource unless product wants a larger standalone CRUD surface.

7. Update reminder payload assembly so:
   - clinic template gets dynamic `{{4}}` address/location text
   - clinic template gets dynamic `{{5}}` phone
   - private template either omits location FK or keeps it null by rule

8. Decide and codify fallback behavior for legacy appointments:
   - no location selected
   - therapist has exactly one location
   - therapist deletes or changes default location later

9. Add an in-app preview renderer only if product requires preview inside TheraLink; there is no reusable appointment reminder preview component today.

10. Keep logs/audits free of rendered reminder body text and raw location phone values; continue using metadata-only audit entries plus `LogRedactor` for exception paths.

## Final Findings

- `therapist_location_id` does not exist today.
- `therapist_locations` does not exist today.
- Current phone ownership is therapist-wide via `users.phone`, not per location.
- Current clinic address ownership is therapist-wide via `therapist_profiles.clinic_address`.
- Current appointment reminders are chosen by `location_type` only.
- Current appointment reminder send payload includes only Twilio variables `1`-`3`; there is no code source for `{{4}}/{{5}}` today.
- Current Physio Settings is one custom Filament page with inline Blade tabs, so adding an "Appointment" tab should follow that same pattern.
