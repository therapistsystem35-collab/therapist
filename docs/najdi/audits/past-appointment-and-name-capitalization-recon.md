## Part A — Past-Date Appointment Bug

- Entry point 1 (Calendar slide-over):
  `Appointments::saveAppointment()` validates create-mode `newDate` with `after_or_equal:today` before building `CreateAppointmentData`. The create path is `app/Filament/Physio/Pages/Appointments.php` -> `CreateAppointmentAction::execute()` -> `AppointmentService::create()` -> `AppointmentFieldGuard::assertValidForCreate()` -> `assertCreateDateNotInPast()`. The Blade form is `resources/views/filament/physio/pages/partials/appointment-form-modal.blade.php`.
  Client-side, the date input is plain `type="date"` with `wire:model.blur="newDate"` and no `min` attribute. So the browser still lets a therapist pick or type a past date, then the Livewire submit rejects it. Same-day is allowed: the Livewire rule is `after_or_equal:today`, and the guard rejects only `date < today`.
  Current submit UX is not a silent save. Validation failure stays in the modal with an inline `@error('newDate')` message; non-validation exceptions are surfaced through a Filament danger toast via `notifyError()`.

- Entry point 2 (Patient profile inline modal):
  `ManagesPatientAppointmentBooking::saveBooking()` validates `bookingDate` with `after_or_equal:today`, then builds `CreateAppointmentData` and calls `CreateAppointmentAction`, which reaches the same `AppointmentService::create()` and `AppointmentFieldGuard::assertValidForCreate()` path as the calendar slide-over.
  The Blade form is `resources/views/filament/physio/patients/partials/booking-appointment-form-modal.blade.php`. Its date input is also plain `type="date"` with `wire:model.blur="bookingDate"` and no `min` attribute.
  Current submit UX is similar but slightly different: on any caught exception it sends a danger toast, `Could not book appointment: ...`. Pure validation failures still bind field errors onto `bookingDate`.

- Entry point 3 (FullCalendar date-click):
  `resources/js/filament/appointments-calendar.js` handles `dateClick` by calling `$wire.openSlideoverForDate(dateStr)` and then dispatching `open-appointment-modal`. `openSlideoverForDate()` only pre-fills `newDate`; persistence still goes through the same create-mode `saveAppointment()` -> `CreateAppointmentAction` -> `AppointmentService::create()` -> `AppointmentFieldGuard` chain as entry point 1.
  There is no FullCalendar-side past-date block such as `validRange`, `dateClickAllow`, or equivalent. So month/day clicks on past dates still open the create slide-over and only fail on submit.

- Root cause:
  I did not find a missing server-side guard in the current code. Both create entry points enforce "today or later" twice: once in Livewire validation and again in `AppointmentFieldGuard`.
  The actual gap is UX/client-side: neither create form sets a date `min`, and FullCalendar date-click does not block past-day opens. That means a therapist can still begin the flow with a past date and only learn about the rule after submitting.
  There is also a documentation/expectation mismatch around "bug" vs "current code". As of Thursday, August 20, 2026, the codebase already contains explicit tests for rejecting past create dates in both paths: `tests/Feature/Domains/Batch4ValidationFixesTest.php` covers calendar create, month-cell create, and profile booking create.

- Calendar slide-over vs patient-profile inline modal discrepancy:
  No service-layer discrepancy found. Both create paths route through `CreateAppointmentData` and `AppointmentService::create()`.
  The difference is only the immediate UI wrapper:
  Calendar slide-over supports either selected patient or walk-in text and catches broad `Throwable`, showing inline validation plus Filament toast for thrown exceptions.
  Patient profile inline booking is patient-only, no walk-in name, and catches `Exception` with a prefixed toast message.

- Current wording / threshold of `AppointmentFieldGuard`:
  `AppointmentFieldGuard::assertCreateDateNotInPast()` parses `Y-m-d`, converts to `startOfDay()`, and throws `InvalidAppointmentDataException('Appointment date cannot be in the past.')` if the appointment date is `< Carbon::today()->startOfDay()`.
  That means:
  "Today" is allowed.
  Time-of-day is ignored for create-date validation.
  A same-day booking earlier than the current clock time is still allowed by this specific rule.

- Reschedule/drag-resize:
  `RescheduleAppointmentAction` delegates to `AppointmentService::update()`, whose guard currently checks duration only. It does not call any "date not in past" rule.
  FullCalendar drag/resize goes through `Appointments::persistCalendarReschedule()` -> `RescheduleAppointmentAction::execute()` -> `AppointmentService::update()`. The only calendar-side restriction there is `eventAllow: draggedEvent.extendedProps.status === 'scheduled'`, so only scheduled appointments can be moved, but they can be moved into the past.
  The codebase also intentionally allows past dates when editing an existing appointment through the slide-over; there is a dedicated regression test asserting that behavior.
  Recommendation: treat reschedule-to-past as an explicit scope question, not as an automatic bug. The current code and tests suggest "creating in the past" and "editing/rescheduling into the past" are intentionally different rules.

- Recommended fix approach:
  Keep the existing server-side enforcement in place; it is correct defense-in-depth and should remain authoritative.
  Add client-side guidance so therapists are blocked earlier:
  set `min="{{ now()->toDateString() }}"` or equivalent on both create-mode date inputs;
  prevent FullCalendar past-date create opens, either by ignoring `dateClick` for dates before today or configuring a calendar-side range rule;
  keep edit/reschedule behavior unchanged until Najdi confirms whether moving existing appointments into the past should also be blocked.

## Part B — Name Auto-Capitalization

- Field inventory table:

| Panel | Component | Field | Binding type | Current formatting | Notes |
| --- | --- | --- | --- | --- | --- |
| Physio | `app/Filament/Physio/Pages/PatientsList.php` | `addForm_firstName` | plain `wire:model.blur` | trimmed in `buildCreatePatientData()`; no casing normalization | Quick Add modal |
| Physio | `app/Filament/Physio/Pages/PatientsList.php` | `addForm_middleName` | plain `wire:model.blur` | trimmed; empty becomes `null`; no casing normalization | optional |
| Physio | `app/Filament/Physio/Pages/PatientsList.php` | `addForm_lastName` | plain `wire:model.blur` | trimmed; no casing normalization | Quick Add modal |
| Physio | `app/Filament/Physio/Pages/PatientsList.php` | `addForm_guardianFirstName` | plain `wire:model.blur` | trimmed only when guardian is enabled; no casing normalization | guardian create field present |
| Physio | `app/Filament/Physio/Pages/PatientsList.php` | `addForm_guardianLastName` | plain `wire:model.blur` | trimmed only when guardian is enabled; no casing normalization | guardian create field present |
| Physio | `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php` | `profileForm_first_name` | plain Livewire property, rendered with `wire:model.blur` in profile UI | passed through `portalFieldPayload()` / `UpdateSharedPatientIdentityData`; no casing normalization | Patient Profile identity edit |
| Physio | `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php` | `profileForm_middle_name` | plain Livewire property, rendered with `wire:model.blur` | same as above; no casing normalization | optional |
| Physio | `app/Filament/Physio/Patients/Concerns/ManagesPatientSubjectiveSections.php` | `profileForm_last_name` | plain Livewire property, rendered with `wire:model.blur` | same as above; no casing normalization | Patient Profile identity edit |
| Physio | `app/Filament/Physio/Pages/Appointments.php` | `newPatient` when used as walk-in name -> `guestPatientName` | mixed: `wire:model.live.debounce.300ms` plus Alpine `draft` mirror | trimmed in component before DTO build and in service before save; no casing normalization | same input also searches existing patients |
| Admin | `app/Filament/Admin/Pages/Patients.php` | `addForm_firstName` | plain `wire:model` | passed through `buildAdminCreatePatientData()` mostly as typed; no casing normalization | Add Patient direct-create and existing-user flow |
| Admin | `app/Filament/Admin/Pages/Patients.php` | `addForm_middleName` | plain `wire:model` | trimmed; empty becomes `null`; no casing normalization | optional |
| Admin | `app/Filament/Admin/Pages/Patients.php` | `addForm_lastName` | plain `wire:model` | passed through as typed; no casing normalization | Add Patient |
| Admin | `app/Filament/Admin/Pages/Patients.php` | `addForm_guardianFirstName` | plain `wire:model` | trimmed only when building guardian payload; no casing normalization | guardian create field present |
| Admin | `app/Filament/Admin/Pages/Patients.php` | `addForm_guardianLastName` | plain `wire:model` | trimmed only when building guardian payload; no casing normalization | guardian create field present |
| Admin | `app/Filament/Admin/Pages/PatientDetail.php` | `editFirstName` | plain `wire:model` | saved through `AdminUpdatePatientIdentityData`; no casing normalization | Patient Detail identity edit |
| Admin | `app/Filament/Admin/Pages/PatientDetail.php` | `editMiddleName` | plain `wire:model` | empty becomes `null`; no casing normalization | optional |
| Admin | `app/Filament/Admin/Pages/PatientDetail.php` | `editLastName` | plain `wire:model` | saved through service as typed; no casing normalization | Patient Detail identity edit |
| Admin | `app/Filament/Admin/Pages/Therapist/Therapists.php` | `createData.first_name` | `wire:model` plus Alpine validator hooks `x-on:input` / `x-on:blur` | DTO trims; no casing normalization | therapist create, scope should be confirmed |
| Admin | `app/Filament/Admin/Pages/Therapist/Therapists.php` | `createData.middle_name` | `wire:model` plus Alpine validator hooks | DTO trims optional string; no casing normalization | therapist create, optional |
| Admin | `app/Filament/Admin/Pages/Therapist/Therapists.php` | `createData.last_name` | `wire:model` plus Alpine validator hooks | DTO trims; no casing normalization | therapist create, scope should be confirmed |
| Admin | `resources/views/filament/admin/TherapistPage/EditTherapist.blade.php` backed by `editData` on `Therapists` page | `editData.first_name` | plain `wire:model.blur` | `UpdateTherapistDTO` trims; no casing normalization | therapist edit, scope should be confirmed |
| Admin | `resources/views/filament/admin/TherapistPage/EditTherapist.blade.php` backed by `editData` on `Therapists` page | `editData.middle_name` | plain `wire:model.blur` | `UpdateTherapistDTO` trims optional string; no casing normalization | therapist edit, optional |
| Admin | `resources/views/filament/admin/TherapistPage/EditTherapist.blade.php` backed by `editData` on `Therapists` page | `editData.last_name` | plain `wire:model.blur` | `UpdateTherapistDTO` trims; no casing normalization | therapist edit, scope should be confirmed |

- Fields not found / scope notes:
  I did not find a separate guest-name field in the patient-profile inline booking modal; that flow is always patient-linked and has no `guest_patient_name` input.
  I did not find guardian edit fields in the admin or physio identity-edit screens I reviewed; guardian name fields appear on patient creation flows, not on the investigated identity-edit pages.

- Current behavior and normalization summary:
  Across patient create, patient identity edit, admin patient identity edit, appointment walk-in name, and therapist create/edit, the backend mostly trims whitespace and normalizes phone/email/date fields.
  I did not find any server-side `ucwords()`, `Str::title()`, `mb_convert_case()`, or equivalent write-path normalization for patient names, guardian names, walk-in names, or therapist names.
  There are a few display-only `Str::title()` uses for therapist names in patient-facing views, but they do not normalize stored data and do not give live UI feedback while typing.

- Existing live-formatting patterns found (if any):
  There is an established Alpine live-formatting pattern in the codebase.
  `x-phone-country-input` uses Alpine state plus `@input="onLocalInput()"` to normalize/sync the visible local number into a hidden E.164 Livewire field as the user types.
  Finance/settings screens also use Alpine `x-on:input` formatters for amount and LBP-rate display.
  That means a live name-capitalization behavior would fit existing project patterns better as a client-side Alpine input transform than as a save-only backend formatter.

- Recommended approach:
  For fields that should "feel instant", the right primary layer is client-side input transformation, not save-time-only normalization.
  For plain inputs, use an Alpine `x-on:input` transform that updates the visible value immediately and keeps the Livewire-bound property in sync.
  For the appointment walk-in/search input, apply the transform to the Alpine `draft` value and mirror the transformed text back through the existing `wire:model.live` flow so the therapist sees capitalization as they type.
  Keep backend trimming in place, but do not rely on backend-only title-casing if the requirement is immediate visual feedback.

- Edge cases to handle:
  Hyphenated names: `jean-luc` -> `Jean-Luc`.
  Apostrophes: `o'brien` -> `O'Brien`.
  Empty optional middle name: remain empty, no error, no forced placeholder text.
  Paste events: transformed consistently, not just keypresses.
  Deliberate mixed-case input: confirm desired behavior before implementation. A strict title-case transform will rewrite `McDonald`, `van der Waals`, `de la Cruz`, `al-Hassan`, and acronym-like inputs unless exceptions are designed.

- Open questions for Phase 2:
  Should name auto-capitalization apply only to patient and walk-in fields, or also to therapist create/edit?
  Should guardian first/last name fields be included? They exist on both physio and admin patient creation flows.
  For the walk-in/search field, is it acceptable that typed search text is auto-capitalized while still searching case-insensitively?
  Should the behavior be strict title case on every word boundary, or only "capitalize the first letter the therapist starts with" and otherwise preserve their later casing edits?
